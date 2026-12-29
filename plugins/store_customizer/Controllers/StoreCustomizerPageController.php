<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\store_customizer\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Contracts\SiteStateInterface;
use DomainSystem\Core\Contracts\ThemePathResolverInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Plugins\store_customizer\Contracts\StoreBrandContextProviderInterface;
use DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface;
use Throwable;

/**
 * Controlador público das Páginas Institucionais White-Label (/sobre, /privacidade, /termos, /contato).
 * Renderiza templates do tema ativo (ex.: dropstore_theme) com fallback seguro e proteção anti-XSS/CSRF.
 */
final class StoreCustomizerPageController
{
    public function __construct(
        private readonly StoreBrandContextProviderInterface $brandProvider,
        private readonly SessionManagerInterface $session,
        private readonly ?SiteStateInterface $siteState = null,
        private readonly ?ThemePathResolverInterface $themeResolver = null,
        private readonly ?EmailSenderInterface $emailSender = null,
        private readonly ?object $seoManager = null
    ) {
    }

    public function about(Request $request): ResponseInterface
    {
        return $this->renderInstitutionalPage('sobre', 'Sobre Nós');
    }

    public function privacy(Request $request): ResponseInterface
    {
        return $this->renderInstitutionalPage('privacidade', 'Política de Privacidade');
    }

    public function terms(Request $request): ResponseInterface
    {
        return $this->renderInstitutionalPage('termos', 'Termos de Uso');
    }

    public function contact(Request $request): ResponseInterface
    {
        return $this->renderInstitutionalPage('contato', 'Fale Conosco');
    }

    public function submitContact(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $token = (string)$request->input('csrf_token', (string)$request->input('_csrf', ''));
        $expected = (string)$this->session->getCsrfToken();

        if ($token === '' || !hash_equals($expected, $token)) {
            $this->session->set('contact_flash_error', 'Sessão expirada. Recarregue a página e tente novamente.');
            return Response::redirect($baseUrl . '/contato');
        }

        // Honeypot anti-spam silencioso
        if (trim((string)$request->input('website', '')) !== '') {
            $this->session->set('contact_flash_success', 'Mensagem recebida! Responderemos em breve.');
            return Response::redirect($baseUrl . '/contato');
        }

        // Cooldown anti-flood por sessão (30s)
        $lastSentAt = (int)$this->session->get('contact_last_sent_at', 0);
        if ($lastSentAt > 0 && (time() - $lastSentAt) < 30) {
            $this->session->set('contact_flash_error', 'Aguarde alguns segundos antes de enviar outra mensagem.');
            return Response::redirect($baseUrl . '/contato');
        }

        $name = trim((string)preg_replace('/[\r\n]+/', ' ', (string)$request->input('name', '')));
        $email = trim((string)preg_replace('/[\r\n]+/', '', (string)$request->input('email', '')));
        $subject = trim((string)preg_replace('/[\r\n]+/', ' ', (string)$request->input('subject', 'Contato pela Loja')));
        $message = trim((string)$request->input('message', ''));

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($message) < 10) {
            $this->session->set('contact_flash_error', 'Preencha seu nome, um e-mail válido e uma mensagem com pelo menos 10 caracteres.');
            return Response::redirect($baseUrl . '/contato');
        }

        $brand = $this->brandProvider->getBrandConfig();
        $destEmail = $brand->supportEmail;
        if ($destEmail === '' || $this->emailSender === null) {
            $this->session->set('contact_flash_error', 'O formulário de e-mail ainda não foi configurado pelo lojista. Utilize o WhatsApp ou e-mail exibidos na página.');
            return Response::redirect($baseUrl . '/contato');
        }

        try {
            $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
            $safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
            $safeSubject = htmlspecialchars($subject !== '' ? $subject : 'Contato pela Loja', ENT_QUOTES, 'UTF-8');
            $safeBody = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
            $safeStore = htmlspecialchars($brand->storeName, ENT_QUOTES, 'UTF-8');

            $html = "<div style=\"font-family:system-ui,-apple-system,sans-serif;max-width:600px;margin:0 auto;padding:20px;border:1px solid #e2e8f0;border-radius:10px;\">"
                . "<h2 style=\"margin:0 0 12px 0;color:#0f172a;\">Nova mensagem via {$safeStore}</h2>"
                . "<p style=\"margin:4px 0;\"><strong>Nome:</strong> {$safeName}</p>"
                . "<p style=\"margin:4px 0;\"><strong>E-mail:</strong> {$safeEmail}</p>"
                . "<p style=\"margin:4px 0;\"><strong>Assunto:</strong> {$safeSubject}</p>"
                . "<hr style=\"border:none;border-top:1px solid #e2e8f0;margin:14px 0;\">"
                . "<div style=\"line-height:1.6;color:#334155;\">{$safeBody}</div>"
                . "</div>";

            $cleanStoreName = trim((string)preg_replace('/[\r\n]+/', ' ', $brand->storeName));
            $mailSubject = "[{$cleanStoreName}] " . mb_substr($subject !== '' ? $subject : 'Contato', 0, 120);
            $this->emailSender->send($destEmail, $mailSubject, $html);
            $this->session->set('contact_last_sent_at', time());
            $this->session->set('contact_flash_success', '✅ Mensagem enviada com sucesso! Nossa equipe responderá em breve.');
        } catch (Throwable $e) {
            error_log('[StoreCustomizer][Contact] Falha ao enviar e-mail de contato: ' . $e->getMessage());
            $this->session->set('contact_flash_error', 'Não foi possível enviar sua mensagem no momento. Tente pelo WhatsApp ou e-mail direto.');
        }

        return Response::redirect($baseUrl . '/contato');
    }

    private function renderInstitutionalPage(string $slug, string $fallbackTitle): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $brand = $this->brandProvider->buildThemePayload($baseUrl);
        $layoutData = ['brand' => $brand];

        $storeName = (string)($brand['store_name'] ?? 'Minha Loja Oficial');
        if ($this->seoManager !== null && method_exists($this->seoManager, 'setTitle')) {
            $this->seoManager->setTitle($fallbackTitle . ' | ' . $storeName);
            if (method_exists($this->seoManager, 'setDescription')) {
                $descSource = match ($slug) {
                    'privacidade' => (string)($brand['privacy_page_content_resolved'] ?? ''),
                    'termos'      => (string)($brand['terms_page_content_resolved'] ?? ''),
                    'contato'     => (string)($brand['contact_page_intro_resolved'] ?? ''),
                    default       => (string)($brand['about_page_content_resolved'] ?? ''),
                };
                $cleanDesc = trim((string)preg_replace('/\s+/', ' ', strip_tags(str_replace(['#', '*', '`'], '', $descSource))));
                if ($cleanDesc !== '') {
                    $this->seoManager->setDescription(mb_substr($cleanDesc, 0, 155));
                }
            }
        }

        $csrfToken = (string)$this->session->getCsrfToken();
        $contactFlashSuccess = $this->session->get('contact_flash_success');
        $contactFlashError = $this->session->get('contact_flash_error');
        if ($slug === 'contato') {
            $this->session->remove('contact_flash_success');
            $this->session->remove('contact_flash_error');
        }
        $contactFlashSuccess = is_string($contactFlashSuccess) ? $contactFlashSuccess : null;
        $contactFlashError = is_string($contactFlashError) ? $contactFlashError : null;

        $templateFile = $this->resolveThemeTemplate($slug);
        if ($templateFile !== null) {
            ob_start();
            require $templateFile;
            $html = (string)ob_get_clean();
            return new Response($html, 200, ['Content-Type' => 'text/html; charset=utf-8']);
        }

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $htmlKey = match ($slug) {
            'privacidade' => 'privacy_page_html',
            'termos'      => 'terms_page_html',
            'contato'     => 'contact_page_html',
            default       => 'about_page_html',
        };
        $bodyHtml = trim((string)($brand[$htmlKey] ?? ''));
        $html = '<section style="max-width:820px;margin:40px auto;padding:0 18px;line-height:1.75;">'
            . '<h1>' . $esc($fallbackTitle . ' — ' . $storeName) . '</h1>'
            . '<div class="ds-prose">' . $bodyHtml . '</div>'
            . '</section>';

        return new Response($html, 200, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    private function resolveThemeTemplate(string $slug): ?string
    {
        if (!preg_match('/^[a-z0-9_-]+$/', $slug)) {
            return null;
        }
        $activeTheme = '';
        if ($this->siteState !== null) {
            $activeTheme = trim($this->siteState->getActiveTheme());
            if ($this->themeResolver !== null && $activeTheme !== '' && $this->themeResolver->themeExists($activeTheme)) {
                $candidate = rtrim($this->themeResolver->resolveThemePath($activeTheme), '/\\') . '/templates/' . $slug . '.php';
                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }
        // Só usa fallback de dropstore_theme se o tema ativo for dropstore_theme ou não estiver definido (evita vazar .ds-* em outros temas)
        if ($activeTheme !== '' && $activeTheme !== 'dropstore_theme') {
            return null;
        }
        $root = defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4);
        foreach ([
            $root . '/themes/dropstore_theme/templates/' . $slug . '.php',
            $root . '/src/Plugins/flextheme/themes/dropstore_theme/templates/' . $slug . '.php',
        ] as $fallback) {
            if (is_file($fallback)) {
                return $fallback;
            }
        }
        return null;
    }
}
