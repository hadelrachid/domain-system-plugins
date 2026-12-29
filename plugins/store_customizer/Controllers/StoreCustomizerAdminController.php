<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\store_customizer\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\store_customizer\Contracts\StoreBrandRepositoryInterface;
use DomainSystem\Plugins\store_customizer\DTO\StoreBrandConfigDto;
use Throwable;

/**
 * Controlador Administrativo do Painel White-Label Store Customizer (SRP / DIP).
 */
final class StoreCustomizerAdminController
{
    public function __construct(
        private readonly StoreBrandRepositoryInterface $brandRepo,
        private readonly SessionManagerInterface $session
    ) {
    }

    public function index(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $brand = $this->brandRepo->load();

        $flashSuccess = $this->session->get('flash_success');
        $flashError = $this->session->get('flash_error');
        $this->session->remove('flash_success');
        $this->session->remove('flash_error');

        $viewFile = dirname(__DIR__) . '/views/admin/index.php';
        $csrfToken = $this->session->getCsrfToken();
        $flashSuccess = is_string($flashSuccess) ? $flashSuccess : null;
        $flashError = is_string($flashError) ? $flashError : null;

        ob_start();
        include $viewFile;
        $html = (string)ob_get_clean();

        return new ViewResponse($html, true);
    }

    public function save(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $token = (string)$request->input('csrf_token', (string)$request->input('_csrf', ''));
        $expected = (string)$this->session->getCsrfToken();

        if ($token === '' || !hash_equals($expected, $token)) {
            $this->session->set('flash_error', 'Token de segurança inválido. Recarregue a página e tente novamente.');
            return Response::redirect($baseUrl . '/admin/store-customizer');
        }

        try {
            $previousBrand = $this->brandRepo->load();
            $logoUrl = (string)$request->input('logo_url', '');
            $faviconUrl = (string)$request->input('favicon_url', '');

            $uploadedLogo = $this->handleImageUpload('logo_file', 'logo');
            if ($uploadedLogo !== null) {
                $logoUrl = $uploadedLogo;
            }
            $uploadedFavicon = $this->handleImageUpload('favicon_file', 'favicon');
            if ($uploadedFavicon !== null) {
                $faviconUrl = $uploadedFavicon;
            }

            $config = StoreBrandConfigDto::fromArray([
                'store_name'           => $request->input('store_name', ''),
                'tagline'              => $request->input('tagline', ''),
                'logo_url'             => $logoUrl,
                'favicon_url'          => $faviconUrl,
                'og_image_url'         => $request->input('og_image_url', ''),
                'theme_mode'           => $request->input('theme_mode', 'light'),
                'primary_color'        => $request->input('primary_color', '#111827'),
                'accent_color'         => $request->input('accent_color', '#d97706'),
                'top_bar_text'         => $request->input('top_bar_text', ''),
                'hero_title'           => $request->input('hero_title', ''),
                'hero_subtitle'        => $request->input('hero_subtitle', ''),
                'hero_cta_label'       => $request->input('hero_cta_label', ''),
                'hero_cta_url'         => $request->input('hero_cta_url', '/loja'),
                'support_email'        => $request->input('support_email', ''),
                'whatsapp_number'      => $request->input('whatsapp_number', ''),
                'gtm_id'               => $request->input('gtm_id', ''),
                'social_instagram'       => $request->input('social_instagram', ''),
                'social_tiktok'          => $request->input('social_tiktok', ''),
                'social_facebook'        => $request->input('social_facebook', ''),
                'social_youtube'         => $request->input('social_youtube', ''),
                'social_pinterest'       => $request->input('social_pinterest', ''),
                'social_x'               => $request->input('social_x', ''),
                'social_linkedin'        => $request->input('social_linkedin', ''),
                'social_telegram'        => $request->input('social_telegram', ''),
                'social_network'         => $request->input('social_network', []),
                'social_url'             => $request->input('social_url', []),
                'custom_header_links'  => $request->input('custom_header_links', ''),
                'footer_about'         => $request->input('footer_about', ''),
                'footer_legal_notice'  => $request->input('footer_legal_notice', ''),
                'business_hours'       => $request->input('business_hours', ''),
                'about_page_content'   => $request->input('about_page_content', ''),
                'privacy_page_content' => $request->input('privacy_page_content', ''),
                'terms_page_content'   => $request->input('terms_page_content', ''),
                'contact_page_intro'   => $request->input('contact_page_intro', ''),
                'about_page_format'    => $request->input('about_page_format', 'markdown'),
                'privacy_page_format'  => $request->input('privacy_page_format', 'markdown'),
                'terms_page_format'      => $request->input('terms_page_format', 'markdown'),
                'contact_page_format'    => $request->input('contact_page_format', 'markdown'),
                'enable_card_animations' => (string)$request->input('enable_card_animations', '0') === '1',
            ]);

            $this->brandRepo->save($config);
            $this->cleanupReplacedBrandAsset($previousBrand->logoUrl, $config->logoUrl);
            $this->cleanupReplacedBrandAsset($previousBrand->faviconUrl, $config->faviconUrl);
            $this->session->set('flash_success', '✅ Identidade visual e páginas institucionais salvas! As alterações já estão ativas na vitrine.');
        } catch (Throwable $e) {
            $this->session->set('flash_error', 'Erro ao salvar identidade visual: ' . $e->getMessage());
        }

        return Response::redirect($baseUrl . '/admin/store-customizer');
    }

    /**
     * Faz upload seguro de logotipo ou favicon para `public/assets/uploads/store_brand/`.
     * Valida extensão, tamanho (máx. 2 MB), integridade da imagem e bloqueia XSS em SVG.
     */
    private function handleImageUpload(string $fieldName, string $prefix): ?string
    {
        if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
            return null;
        }
        $file = $_FILES[$fieldName];
        $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($err !== UPLOAD_ERR_OK) {
            throw new \RuntimeException("Falha no upload de {$prefix} (código {$err}).");
        }
        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new \RuntimeException("Arquivo de {$prefix} inválido.");
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > 2 * 1024 * 1024) {
            throw new \RuntimeException("O arquivo de {$prefix} deve ter no máximo 2 MB.");
        }
        $origName = (string)($file['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowed = ['png', 'jpg', 'jpeg', 'webp', 'svg', 'ico'];
        if (!in_array($ext, $allowed, true)) {
            throw new \RuntimeException("Formato de {$prefix} não permitido. Use PNG, JPG, WebP, SVG ou ICO.");
        }

        $root = defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4);
        $targetDir = $root . '/public/assets/uploads/store_brand';
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            throw new \RuntimeException('Não foi possível criar o diretório de uploads da marca.');
        }

        $fileName = $prefix . '_' . gmdate('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destPath = $targetDir . '/' . $fileName;

        if ($ext === 'svg') {
            $svgRaw = (string)@file_get_contents($tmpPath);
            $this->assertSafeSvg($svgRaw, $prefix);
            if (@file_put_contents($destPath, $svgRaw, LOCK_EX) === false) {
                throw new \RuntimeException("Falha ao gravar arquivo SVG de {$prefix}.");
            }
        } else {
            if ($ext === 'ico') {
                $head = (string)@file_get_contents($tmpPath, false, null, 0, 8);
                $isIco = str_starts_with($head, "\x00\x00\x01\x00") || str_starts_with($head, "\x89PNG\r\n\x1a\n");
                if (!$isIco) {
                    throw new \RuntimeException("Arquivo ICO de {$prefix} inválido.");
                }
            } elseif (@getimagesize($tmpPath) === false) {
                throw new \RuntimeException("O arquivo enviado para {$prefix} não é uma imagem válida.");
            }
            if (!@move_uploaded_file($tmpPath, $destPath)) {
                throw new \RuntimeException("Falha ao mover arquivo de {$prefix} para o diretório público.");
            }
        }

        return '/assets/uploads/store_brand/' . $fileName;
    }

    private function assertSafeSvg(string $svgRaw, string $prefix): void
    {
        if ($svgRaw === '' || stripos($svgRaw, '<svg') === false) {
            throw new \RuntimeException("Arquivo SVG de {$prefix} inválido.");
        }
        if (!class_exists(\DOMDocument::class)) {
            throw new \RuntimeException("Validação segura de SVG indisponível no servidor.");
        }
        $prev = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $loaded = $dom->loadXML($svgRaw, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$loaded || $dom->documentElement === null || strtolower($dom->documentElement->localName) !== 'svg') {
            throw new \RuntimeException("Arquivo SVG de {$prefix} malformado.");
        }

        $forbiddenTags = ['script', 'foreignobject', 'iframe', 'object', 'embed', 'animate', 'set', 'handler', 'use'];
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//*') ?: [] as $el) {
            if (!$el instanceof \DOMElement) {
                continue;
            }
            if (in_array(strtolower($el->localName), $forbiddenTags, true)) {
                throw new \RuntimeException("SVG de {$prefix} rejeitado por conter elemento ativo não permitido (<{$el->localName}>).");
            }
            foreach ($el->attributes as $attr) {
                $attrName = strtolower($attr->name);
                $attrVal = trim(html_entity_decode($attr->value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (str_starts_with($attrName, 'on')) {
                    throw new \RuntimeException("SVG de {$prefix} rejeitado por conter handler de evento ({$attrName}).");
                }
                if (in_array($attrName, ['href', 'xlink:href'], true) && !str_starts_with($attrVal, '#')) {
                    throw new \RuntimeException("SVG de {$prefix} rejeitado por referência externa/ativa em {$attrName}.");
                }
                if (preg_match('/javascript:|vbscript:|data:/i', $attrVal) === 1) {
                    throw new \RuntimeException("SVG de {$prefix} rejeitado por protocolo inseguro.");
                }
            }
        }
    }

    private function cleanupReplacedBrandAsset(string $oldUrl, string $newUrl): void
    {
        if ($oldUrl === '' || $oldUrl === $newUrl || !str_starts_with($oldUrl, '/assets/uploads/store_brand/')) {
            return;
        }
        $baseName = basename($oldUrl);
        if ($baseName === '' || str_contains($baseName, '..')) {
            return;
        }
        $root = defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4);
        $path = $root . '/public/assets/uploads/store_brand/' . $baseName;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
