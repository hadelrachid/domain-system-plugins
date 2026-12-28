<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mail\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\JsonResponse;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_mail\Contracts\MailConfigStoreInterface;
use DomainSystem\Plugins\domain_mail\Contracts\MailLogRepositoryInterface;
use DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface;
use Throwable;

/**
 * Controlador Administrativo do DomainMail (`/admin/mail`).
 * Proteção CSRF exercida globalmente pelo CsrfMiddleware + validação explícita de token via SessionManagerInterface.
 */
final class MailAdminController
{
    public function __construct(
        private readonly MailConfigStoreInterface $configStore,
        private readonly MailLogRepositoryInterface $logRepo,
        private readonly SessionManagerInterface $session,
        private readonly ?EmailSenderInterface $mailer = null
    ) {
    }

    public function index(Request $request): ResponseInterface
    {
        $config = $this->configStore->loadForView();
        $isConfigured = $this->configStore->isConfigured();
        $logs = $this->logRepo->recent(50);

        $flashSuccess = (string)($this->session->get('domain_mail_flash_success') ?? '');
        $flashError = (string)($this->session->get('domain_mail_flash_error') ?? '');
        $this->session->remove('domain_mail_flash_success');
        $this->session->remove('domain_mail_flash_error');

        $csrfToken = $this->session->getCsrfToken();
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';

        $viewFile = dirname(__DIR__) . '/views/admin/index.php';
        ob_start();
        require $viewFile;
        $html = (string)ob_get_clean();

        return new ViewResponse($html);
    }

    public function save(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        if (!$this->verifyCsrf($request)) {
            $this->session->set('domain_mail_flash_error', 'Token de segurança expirado. Recarregue a página.');
            return Response::redirect($baseUrl . '/admin/mail');
        }

        $host = trim((string)$request->input('smtp_host', ''));
        $user = trim((string)$request->input('smtp_user', ''));
        if ($host === '' || $user === '') {
            $this->session->set('domain_mail_flash_error', 'Informe o Host SMTP e o Usuário SMTP antes de salvar.');
            return Response::redirect($baseUrl . '/admin/mail');
        }

        $this->configStore->save([
            'enabled'           => $request->input('enabled', '0'),
            'provider'          => $request->input('provider', 'hostinger'),
            'smtp_host'         => $host,
            'smtp_port'         => $request->input('smtp_port', '465'),
            'smtp_encryption'   => $request->input('smtp_encryption', 'ssl'),
            'smtp_user'         => $user,
            'smtp_pass'         => $request->input('smtp_pass', ''),
            'mail_from_name'    => $request->input('mail_from_name', 'RachidD Store'),
            'mail_from_address' => $request->input('mail_from_address', $user),
        ]);

        $this->session->set('domain_mail_flash_success', 'Configurações SMTP salvas com criptografia AES-256-GCM! Use o botão "Enviar E-mail de Teste" para validar a entrega.');
        return Response::redirect($baseUrl . '/admin/mail');
    }

    public function sendTest(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $isAjax = strtolower((string)$request->header('X-Requested-With', '')) === 'xmlhttprequest'
            || str_contains(strtolower((string)$request->header('Accept', '')), 'application/json');

        if (!$this->verifyCsrf($request)) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado. Recarregue a página.'], 403);
            }
            $this->session->set('domain_mail_flash_error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/mail');
        }

        $to = trim((string)$request->input('test_email', ''));
        if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            $msg = 'Informe um endereço de e-mail válido para o teste.';
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => $msg], 422);
            }
            $this->session->set('domain_mail_flash_error', $msg);
            return Response::redirect($baseUrl . '/admin/mail');
        }

        if ($this->mailer === null) {
            $msg = 'Serviço core.mailer indisponível no Kernel.';
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => $msg], 503);
            }
            $this->session->set('domain_mail_flash_error', $msg);
            return Response::redirect($baseUrl . '/admin/mail');
        }

        $cfg = $this->configStore->loadForView();
        $fromName = htmlspecialchars($cfg['mail_from_name'] !== '' ? $cfg['mail_from_name'] : 'DomainSystem', ENT_QUOTES, 'UTF-8');
        $hostSafe = htmlspecialchars($cfg['smtp_host'], ENT_QUOTES, 'UTF-8');
        $portSafe = (int)$cfg['smtp_port'];
        $nowBr = date('d/m/Y H:i:s');

        $subject = "✅ Teste SMTP DomainMail — {$cfg['mail_from_name']}";
        $html = <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="UTF-8"><title>{$subject}</title></head>
<body style="margin:0;padding:24px 0;background:#0a0e17;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;color:#f1f5f9;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;margin:0 auto;background:#111827;border-radius:12px;border:1px solid rgba(16,185,129,0.35);overflow:hidden;">
    <tr>
      <td style="padding:24px 28px;background:linear-gradient(135deg,#064e3b,#0f172a);border-bottom:2px solid #00d284;text-align:center;">
        <h1 style="margin:0;font-size:22px;color:#fff;">📧 {$fromName}</h1>
        <p style="margin:6px 0 0;font-size:12px;color:#6ee7b7;font-weight:700;">SMTP AUTENTICADO • DOMAINMAIL ATIVO</p>
      </td>
    </tr>
    <tr>
      <td style="padding:26px 28px;font-size:14px;line-height:1.6;color:#cbd5e1;">
        <p style="margin:0 0 14px;">Parabéns! Seu servidor <strong>SMTP ({$hostSafe}:{$portSafe})</strong> autenticou e entregou este e-mail de teste com sucesso.</p>
        <p style="margin:0 0 14px;font-size:13px;color:#94a3b8;">A partir de agora, todas as notificações do <strong>DomainDrop</strong> (Etapas 1 a 4), <strong>DomainCommerce</strong> e <strong>Auth</strong> serão entregues por este canal oficial.</p>
        <div style="background:rgba(0,0,0,0.28);border-radius:8px;padding:12px 14px;font-size:12px;color:#94a3b8;">
          Enviado em: <strong style="color:#fff;">{$nowBr}</strong>
        </div>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

        try {
            $this->mailer->send($to, $subject, $html);
            $notif = [
                'level'     => 'success',
                'title'     => 'E-mail de teste entregue!',
                'message'   => "O servidor SMTP autenticou e enviou o teste para {$to}.",
                'hint'      => 'Confira a caixa de entrada e o Histórico Global abaixo.',
                'technical' => "host={$cfg['smtp_host']}:{$portSafe} | to={$to}",
                'action'    => null,
            ];
            $summary = $notif['title'] . ' — ' . $notif['message'];
            if ($isAjax) {
                return new JsonResponse([
                    'success'      => true,
                    'message'      => $summary,
                    'notification' => $notif,
                ]);
            }
            $this->session->set('domain_mail_flash_success', $summary);
        } catch (Throwable $e) {
            $err = $e->getMessage();
            $notif = [
                'level'     => 'error',
                'title'     => 'Falha na entrega do e-mail de teste',
                'message'   => 'O servidor SMTP recusou a conexão ou as credenciais informadas.',
                'hint'      => 'Confira o host, a porta (465 SSL ou 587 TLS) e a senha da conta remetente.',
                'technical' => "host={$cfg['smtp_host']}:{$portSafe} | error={$err}",
                'action'    => null,
            ];
            $summary = $notif['title'] . ' — ' . $notif['message'];
            if ($isAjax) {
                return new JsonResponse([
                    'success'      => false,
                    'message'      => $summary,
                    'notification' => $notif,
                    'error'        => $err,
                ], 422);
            }
            $this->session->set('domain_mail_flash_error', $summary);
        }

        return Response::redirect($baseUrl . '/admin/mail');
    }

    public function clearLog(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        if (!$this->verifyCsrf($request)) {
            $this->session->set('domain_mail_flash_error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/mail');
        }

        $this->logRepo->clear();
        $this->session->set('domain_mail_flash_success', 'Histórico global de envios limpo.');
        return Response::redirect($baseUrl . '/admin/mail');
    }

    private function verifyCsrf(Request $request): bool
    {
        $token = (string)$request->input('csrf_token', '');
        $expected = $this->session->getCsrfToken();
        return $token !== '' && $expected !== '' && hash_equals($expected, $token);
    }
}
