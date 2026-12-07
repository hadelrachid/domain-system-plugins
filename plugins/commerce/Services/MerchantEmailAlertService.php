<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Services;

use DomainSystem\Plugins\commerce\Contracts\CommerceSettingsInterface;
use DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface;
use DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface;
use RuntimeException;
use Throwable;

/**
 * Serviço de Alertas de Vendas por E-mail para o Lojista / Administrador (SRP / SOLID).
 *
 * Dispara notificações em tempo real para qualquer e-mail cadastrado (ex.: Gmail)
 * a cada tentativa de compra (checkout iniciado / aguardando pagamento / recusado)
 * e a cada pagamento aprovado, além de oferecer teste real de envio e recebimento.
 */
class MerchantEmailAlertService
{
    /** @var callable|null */
    private $smtpTransport;

    public function __construct(
        private readonly CommerceSettingsInterface $settings,
        private readonly ?EmailSenderInterface $fallbackMailer = null,
        private readonly ?OrderRepositoryInterface $orderRepo = null,
        ?callable $smtpTransport = null
    ) {
        $this->smtpTransport = $smtpTransport;
    }

    /**
     * Extrai e valida uma lista de e-mails separados por vírgula, ponto e vírgula ou quebra de linha.
     *
     * @return list<string>
     */
    public function parseRecipientEmails(string $raw): array
    {
        $parts = preg_split('/[\s,;]+/', trim($raw)) ?: [];
        $valid = [];
        foreach ($parts as $part) {
            $email = trim($part);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $lower = strtolower($email);
                if (!isset($valid[$lower])) {
                    $valid[$lower] = $email;
                }
            }
        }

        return array_values($valid);
    }

    /**
     * Notifica o lojista sobre uma tentativa de compra (checkout iniciado, aguardando Pix/Boleto ou recusado).
     */
    public function notifyCheckoutAttempted(array $data): int
    {
        if (!$this->isAlertEnabled() || !$this->settings->get('merchant_alert_on_attempt', true)) {
            return 0;
        }

        $recipients = $this->getConfiguredRecipients();
        if (empty($recipients)) {
            return 0;
        }

        $orderRef = trim((string)($data['order_ref'] ?? 'N/A'));
        $status = strtolower(trim((string)($data['status'] ?? 'pending')));
        $isFailed = ($status === 'failed');
        $productTitle = trim((string)($data['product_title'] ?? $data['description'] ?? 'Item do Checkout'));
        $totalBrl = number_format((float)($data['total'] ?? 0.0), 2, ',', '.');
        $customerName = trim((string)($data['customer_name'] ?? 'Cliente'));
        $customerEmail = trim((string)($data['customer_email'] ?? 'Não informado'));
        $customerPhone = trim((string)($data['customer_phone'] ?? ''));
        $gateway = strtoupper(trim((string)($data['gateway'] ?? 'N/A')));
        $method = $this->formatMethodLabel((string)($data['payment_method'] ?? ''));
        $failureReason = trim((string)($data['failure_reason'] ?? ''));
        $storeName = $this->resolveStoreName();

        $badgeText = $isFailed ? 'TENTATIVA RECUSADA' : 'AGUARDANDO PAGAMENTO';
        $accentColor = $isFailed ? '#ef4444' : '#f59e0b';
        $subject = $isFailed
            ? "⚠️ Tentativa de Compra Recusada #{$orderRef} — R$ {$totalBrl}"
            : "⏳ Nova Tentativa de Compra #{$orderRef} — R$ {$totalBrl}";

        $intro = $isFailed
            ? 'Um cliente tentou finalizar uma compra na sua loja, mas o pagamento foi recusado ou falhou no processamento.'
            : 'Um cliente iniciou o checkout na sua loja e o pedido está aguardando a confirmação do pagamento.';

        $extraRows = '';
        if ($customerPhone !== '') {
            $extraRows .= '<tr><td style="padding:6px 0;color:#94a3b8;font-size:13px;">Telefone/WhatsApp:</td><td style="padding:6px 0;color:#f8fafc;font-size:13px;font-weight:600;text-align:right;">'
                . htmlspecialchars($customerPhone, ENT_QUOTES, 'UTF-8') . '</td></tr>';
        }
        if ($isFailed && $failureReason !== '') {
            $extraRows .= '<tr><td style="padding:6px 0;color:#fca5a5;font-size:13px;">Motivo:</td><td style="padding:6px 0;color:#fca5a5;font-size:13px;font-weight:600;text-align:right;">'
                . htmlspecialchars($failureReason, ENT_QUOTES, 'UTF-8') . '</td></tr>';
        }

        $absBase = $this->resolveAbsoluteBaseUrl();
        $adminUrl = $absBase !== '' ? ($absBase . '/admin/commerce') : '';

        $html = $this->buildAlertHtml(
            storeName: $storeName,
            badgeText: $badgeText,
            accentColor: $accentColor,
            headline: $isFailed ? '⚠️ Tentativa de Compra Recusada' : '⏳ Nova Tentativa de Compra',
            intro: $intro,
            orderRef: $orderRef,
            productTitle: $productTitle,
            totalBrl: $totalBrl,
            customerName: $customerName,
            customerEmail: $customerEmail,
            gatewayLabel: trim($gateway . ($method !== '' ? " ({$method})" : '')),
            extraRowsHtml: $extraRows,
            ctaUrl: $adminUrl,
            ctaLabel: 'Abrir Painel de Vendas'
        );

        return $this->dispatchToRecipients($recipients, $subject, $html);
    }

    /**
     * Notifica o lojista sobre um pagamento aprovado / venda concluída.
     */
    public function notifyPaymentApproved(array $payload): int
    {
        if (!$this->isAlertEnabled() || !$this->settings->get('merchant_alert_on_paid', true)) {
            return 0;
        }

        $recipients = $this->getConfiguredRecipients();
        if (empty($recipients)) {
            return 0;
        }

        $orderRef = trim((string)($payload['order_ref'] ?? 'N/A'));
        $order = ($orderRef !== '' && $orderRef !== 'N/A' && $this->orderRepo !== null)
            ? $this->orderRepo->findByOrderRef($orderRef)
            : null;

        $metadata = [];
        if (is_array($order) && !empty($order['metadata_json'])) {
            $decoded = json_decode((string)$order['metadata_json'], true);
            if (is_array($decoded)) {
                $metadata = $decoded;
            }
        }
        if (isset($payload['metadata']) && is_array($payload['metadata'])) {
            $metadata = array_merge($metadata, $payload['metadata']);
        }

        $payloadItems = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        if ($payloadItems === [] && is_array($order) && !empty($order['id']) && $this->orderRepo !== null) {
            try {
                $payloadItems = $this->orderRepo->findOrderItems((int)$order['id']);
            } catch (\Throwable $e) {
                $payloadItems = [];
            }
        }

        $itemType = (string)($payload['item_type'] ?? ($order['item_type'] ?? 'product'));
        $isDropship = in_array($itemType, ['dropship_product', 'dropship', 'product'], true);
        $total = (float)($payload['total'] ?? ($order['total'] ?? 0.0));
        $totalBrl = number_format($total, 2, ',', '.');
        if (count($payloadItems) > 1) {
            $firstTitle = trim((string)($payloadItems[0]['title'] ?? ('Item #' . (int)($payloadItems[0]['item_id'] ?? 0))));
            $productTitle = sprintf('%s (+%d item(ns) no carrinho)', $firstTitle, count($payloadItems) - 1);
        } else {
            $productTitle = trim((string)(
                $payload['product_title']
                ?? ($payloadItems[0]['title'] ?? null)
                ?? $metadata['product_title']
                ?? $metadata['item_title']
                ?? $metadata['description']
                ?? ($isDropship ? 'Produto Dropshipping #' . (int)($payload['item_id'] ?? ($order['item_id'] ?? 0)) : 'Pedido #' . $orderRef)
            ));
        }
        $customerName = trim((string)(
            $payload['customer_name']
            ?? $metadata['customer_name']
            ?? ($order['student_name'] ?? 'Cliente')
        ));
        $customerEmail = trim((string)(
            $payload['customer_email']
            ?? $metadata['customer_email']
            ?? ($order['student_email'] ?? 'Não informado')
        ));
        $customerPhone = trim((string)($payload['customer_phone'] ?? $metadata['customer_phone'] ?? ''));
        $gateway = strtoupper(trim((string)($payload['gateway'] ?? ($order['gateway'] ?? 'GATEWAY'))));
        $method = $this->formatMethodLabel((string)($payload['payment_method'] ?? ($order['payment_method'] ?? '')));
        $storeName = $this->resolveStoreName();

        $subject = "💰 Venda Aprovada! #{$orderRef} — R$ {$totalBrl}";
        $intro = $isDropship
            ? 'Pagamento confirmado com sucesso! O pedido já está pronto para revisão e despacho no painel DomainDrop.'
            : 'Pagamento confirmado com sucesso! O acesso/pedido do cliente já foi liberado automaticamente.';

        $extraRows = '';
        if ($customerPhone !== '') {
            $extraRows .= '<tr><td style="padding:6px 0;color:#94a3b8;font-size:13px;">Telefone/WhatsApp:</td><td style="padding:6px 0;color:#f8fafc;font-size:13px;font-weight:600;text-align:right;">'
                . htmlspecialchars($customerPhone, ENT_QUOTES, 'UTF-8') . '</td></tr>';
        }
        if (count($payloadItems) > 1) {
            $linesHtml = '';
            foreach ($payloadItems as $it) {
                $itQty = max(1, (int)($it['quantity'] ?? 1));
                $itTitle = htmlspecialchars((string)($it['title'] ?? ('Item #' . (int)($it['item_id'] ?? 0))), ENT_QUOTES, 'UTF-8');
                $itSku = trim((string)($it['sku'] ?? ''));
                $itSub = number_format((float)($it['subtotal'] ?? ((float)($it['unit_price'] ?? 0.0) * $itQty)), 2, ',', '.');
                $linesHtml .= '<div style="padding:3px 0;">• <strong>' . $itQty . 'x</strong> ' . $itTitle
                    . ($itSku !== '' ? ' <span style="color:#94a3b8;">[SKU: ' . htmlspecialchars($itSku, ENT_QUOTES, 'UTF-8') . ']</span>' : '')
                    . ' — R$ ' . $itSub . '</div>';
            }
            $extraRows .= '<tr><td colspan="2" style="padding:10px 0 4px;color:#cbd5e1;font-size:12px;border-top:1px solid rgba(255,255,255,0.08);">'
                . '<div style="color:#F0D060;font-weight:700;margin-bottom:4px;">Itens do Carrinho (' . count($payloadItems) . '):</div>'
                . $linesHtml . '</td></tr>';
        } else {
            $qty = (int)($metadata['quantity'] ?? 1);
            if ($qty > 1) {
                $extraRows .= '<tr><td style="padding:6px 0;color:#94a3b8;font-size:13px;">Quantidade:</td><td style="padding:6px 0;color:#f8fafc;font-size:13px;font-weight:600;text-align:right;">'
                    . $qty . ' un.</td></tr>';
            }
        }

        $absBase = $this->resolveAbsoluteBaseUrl();
        $ctaUrl = $absBase !== ''
            ? ($isDropship ? ($absBase . '/admin/dropship/orders') : ($absBase . '/admin/commerce'))
            : '';
        $ctaLabel = $isDropship ? '🚀 Abrir Pedidos & Despacho' : 'Abrir Painel de Vendas';

        $html = $this->buildAlertHtml(
            storeName: $storeName,
            badgeText: 'PAGAMENTO APROVADO',
            accentColor: '#00d284',
            headline: '💰 Nova Venda Aprovada!',
            intro: $intro,
            orderRef: $orderRef,
            productTitle: $productTitle,
            totalBrl: $totalBrl,
            customerName: $customerName,
            customerEmail: $customerEmail,
            gatewayLabel: trim($gateway . ($method !== '' ? " ({$method})" : '')),
            extraRowsHtml: $extraRows,
            ctaUrl: $ctaUrl,
            ctaLabel: $ctaLabel
        );

        return $this->dispatchToRecipients($recipients, $subject, $html);
    }

    /**
     * Envia um e-mail real de teste com código de verificação único para validar envio e recebimento.
     *
     * @param array<string, mixed> $overrides Valores atuais do formulário (testa mesmo antes de salvar).
     * @return array{ok: bool, code: string, recipients: list<string>, transport: string, message: string}
     */
    public function sendTestEmail(array $overrides = []): array
    {
        $rawEmails = array_key_exists('merchant_alert_emails', $overrides)
            ? (string)$overrides['merchant_alert_emails']
            : (string)$this->settings->get('merchant_alert_emails', '');

        $recipients = $this->parseRecipientEmails($rawEmails);
        $code = 'TEST-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

        if (empty($recipients)) {
            return [
                'ok'         => false,
                'code'       => $code,
                'recipients' => [],
                'transport'  => 'none',
                'message'    => 'Informe ao menos um e-mail de destino válido (ex.: seuemail@gmail.com) para testar.',
            ];
        }

        $smtpConfig = $this->resolveSmtpConfig($overrides);
        $storeName = $smtpConfig['from_name'] !== '' ? $smtpConfig['from_name'] : $this->resolveStoreName();
        $now = date('d/m/Y H:i:s');
        $subject = "✅ Teste de Alerta de Vendas ({$code}) — {$storeName}";
        $transportLabel = $smtpConfig['is_configured']
            ? sprintf('SMTP (%s:%d)', $smtpConfig['host'], $smtpConfig['port'])
            : 'Core Mailer (SMTP do servidor/.env)';

        $eTestSubject = htmlspecialchars($subject, ENT_QUOTES, 'UTF-8');
        $eTestStore = htmlspecialchars($storeName, ENT_QUOTES, 'UTF-8');
        $eTestTransport = htmlspecialchars($transportLabel, ENT_QUOTES, 'UTF-8');

        $html = <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="UTF-8"><title>{$eTestSubject}</title></head>
<body style="margin:0;padding:24px 0;background:#0a0e17;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#f1f5f9;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:580px;margin:0 auto;background:#111827;border-radius:12px;border:1px solid rgba(255,255,255,0.12);overflow:hidden;">
    <tr>
      <td style="padding:24px 28px;background:linear-gradient(135deg,#1e293b,#0f172a);border-bottom:2px solid #00d284;text-align:center;">
        <h1 style="margin:0;font-size:20px;color:#fff;">📧 {$eTestStore}</h1>
        <p style="margin:6px 0 0;font-size:12px;color:#00d284;font-weight:700;letter-spacing:0.6px;">TESTE DE ENVIO E RECEBIMENTO</p>
      </td>
    </tr>
    <tr>
      <td style="padding:28px;">
        <p style="margin:0 0 14px;font-size:15px;color:#f8fafc;">Parabéns! Seu sistema de alertas de vendas do <strong>DomainCommerce</strong> está configurado e enviando e-mails corretamente.</p>
        <div style="background:rgba(0,210,132,0.1);border:1px solid rgba(0,210,132,0.35);border-radius:8px;padding:16px;text-align:center;margin:18px 0;">
          <div style="font-size:11px;color:#94a3b8;text-transform:uppercase;letter-spacing:0.8px;">Código de Confirmação</div>
          <div style="font-size:24px;font-weight:800;color:#00d284;font-family:monospace;margin-top:4px;">{$code}</div>
        </div>
        <p style="margin:0;font-size:13px;color:#94a3b8;line-height:1.6;">
          <strong>Data/Hora do disparo:</strong> {$now}<br>
          <strong>Transporte utilizado:</strong> {$eTestTransport}<br>
          Sempre que um cliente iniciar um checkout ou concluir uma compra na sua loja, você receberá um alerta instantâneo neste e-mail.
        </p>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

        try {
            foreach ($recipients as $to) {
                $this->sendEmail($to, $subject, $html, $smtpConfig);
            }

            return [
                'ok'         => true,
                'code'       => $code,
                'recipients' => $recipients,
                'transport'  => $transportLabel,
                'message'    => sprintf(
                    'E-mail de teste [%s] enviado via %s para %s! Verifique sua caixa de entrada (ou Spam) e confirme o código %s.',
                    $code,
                    $transportLabel,
                    implode(', ', $recipients),
                    $code
                ),
            ];
        } catch (Throwable $e) {
            return [
                'ok'         => false,
                'code'       => $code,
                'recipients' => $recipients,
                'transport'  => $transportLabel,
                'message'    => $e->getMessage(),
            ];
        }
    }

    private function isAlertEnabled(): bool
    {
        return (bool)$this->settings->get('merchant_alert_enabled', false);
    }

    /**
     * @return list<string>
     */
    private function getConfiguredRecipients(): array
    {
        return $this->parseRecipientEmails((string)$this->settings->get('merchant_alert_emails', ''));
    }

    private function resolveStoreName(): string
    {
        $fromName = trim((string)$this->settings->get('merchant_smtp_from_name', ''));
        if ($fromName !== '') {
            return $fromName;
        }
        $envName = trim((string)(getenv('MAIL_FROM_NAME') ?: ''));
        return $envName !== '' ? $envName : 'RachidD Store';
    }

    /**
     * @param list<string> $recipients
     */
    private function dispatchToRecipients(array $recipients, string $subject, string $html): int
    {
        $smtpConfig = $this->resolveSmtpConfig();
        $sent = 0;
        foreach ($recipients as $to) {
            try {
                $this->sendEmail($to, $subject, $html, $smtpConfig);
                $sent++;
            } catch (Throwable $e) {
                error_log("[Commerce][MerchantAlert] Falha ao enviar alerta para {$to}: " . $e->getMessage());
            }
        }
        return $sent;
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array{is_configured: bool, host: string, port: int, user: string, pass: string, from_name: string, from_address: string}
     */
    private function resolveSmtpConfig(array $overrides = []): array
    {
        $host = trim((string)(array_key_exists('merchant_smtp_host', $overrides)
            ? $overrides['merchant_smtp_host']
            : $this->settings->get('merchant_smtp_host', '')));
        $port = (int)(array_key_exists('merchant_smtp_port', $overrides)
            ? $overrides['merchant_smtp_port']
            : $this->settings->get('merchant_smtp_port', 465));
        if ($port <= 0) {
            $port = 465;
        }
        $user = trim((string)(array_key_exists('merchant_smtp_user', $overrides)
            ? $overrides['merchant_smtp_user']
            : $this->settings->get('merchant_smtp_user', '')));
        $pass = trim((string)(array_key_exists('merchant_smtp_pass', $overrides)
            ? $overrides['merchant_smtp_pass']
            : $this->settings->get('merchant_smtp_pass', '')));
        $fromName = trim((string)(array_key_exists('merchant_smtp_from_name', $overrides)
            ? $overrides['merchant_smtp_from_name']
            : $this->settings->get('merchant_smtp_from_name', 'RachidD Store')));
        if ($fromName === '') {
            $fromName = 'RachidD Store';
        }

        // Fallback para variáveis de ambiente (.env) caso o usuário não preencha no card do Commerce
        if ($host === '' && $user === '' && $pass === '') {
            $envHost = trim((string)(getenv('SMTP_HOST') ?: ''));
            $envUser = trim((string)(getenv('SMTP_USER') ?: ''));
            $envPass = trim((string)(getenv('SMTP_PASS') ?: ''));
            if ($envHost !== '' && $envUser !== '' && $envPass !== '') {
                $host = $envHost;
                $port = (int)(getenv('SMTP_PORT') ?: 465) ?: 465;
                $user = $envUser;
                $pass = $envPass;
                $envFrom = trim((string)(getenv('MAIL_FROM_ADDRESS') ?: $user));
                return [
                    'is_configured' => true,
                    'host'          => $host,
                    'port'          => $port,
                    'user'          => $user,
                    'pass'          => $pass,
                    'from_name'     => $fromName,
                    'from_address'  => $envFrom !== '' ? $envFrom : $user,
                ];
            }
        }

        return [
            'is_configured' => ($host !== '' && $user !== '' && $pass !== ''),
            'host'          => $host,
            'port'          => $port,
            'user'          => $user,
            'pass'          => $pass,
            'from_name'     => $fromName,
            'from_address'  => $user,
        ];
    }

    /**
     * @param array{is_configured: bool, host: string, port: int, user: string, pass: string, from_name: string, from_address: string} $smtpConfig
     */
    private function sendEmail(string $to, string $subject, string $html, array $smtpConfig): void
    {
        if ($this->smtpTransport !== null) {
            ($this->smtpTransport)($to, $subject, $html, $smtpConfig);
            return;
        }

        if ($smtpConfig['is_configured']) {
            $this->sendSmtpStrict($smtpConfig, $to, $subject, $html);
            return;
        }

        if ($this->fallbackMailer !== null) {
            $this->fallbackMailer->send($to, $subject, $html);
            return;
        }

        throw new RuntimeException(
            'Servidor SMTP não configurado. Preencha Host (ex.: smtp.hostinger.com), Porta (465 ou 587), Usuário e Senha SMTP abaixo para disparar e-mails.'
        );
    }

    /**
     * Envio SMTP nativo com validação estrita de respostas (SSL porta 465 ou STARTTLS porta 587).
     *
     * @param array{host: string, port: int, user: string, pass: string, from_name: string, from_address: string} $cfg
     */
    private function sendSmtpStrict(array $cfg, string $to, string $subject, string $html): void
    {
        $host = $cfg['host'];
        $port = (int)$cfg['port'];
        $protocol = ($port === 465) ? 'ssl://' : '';

        $context = stream_context_create([
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            $protocol . $host . ':' . $port,
            $errno,
            $errstr,
            12,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if (!$socket) {
            throw new RuntimeException("Não foi possível conectar ao SMTP {$host}:{$port} — {$errstr} ({$errno}).");
        }

        stream_set_timeout($socket, 12);

        try {
            $this->expectSmtpCode($socket, [220], 'Saudação SMTP');
            $ehloHost = preg_replace('/[^a-zA-Z0-9.\-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
            $this->writeSmtpCommand($socket, "EHLO {$ehloHost}");
            $this->expectSmtpCode($socket, [250], 'EHLO');

            if ($port === 587 || $port === 25) {
                $this->writeSmtpCommand($socket, 'STARTTLS');
                $this->expectSmtpCode($socket, [220], 'STARTTLS');
                $cryptoOk = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if (!$cryptoOk) {
                    throw new RuntimeException('Falha ao negociar criptografia TLS (STARTTLS) com o servidor SMTP.');
                }
                $this->writeSmtpCommand($socket, "EHLO {$ehloHost}");
                $this->expectSmtpCode($socket, [250], 'EHLO pós-TLS');
            }

            $this->writeSmtpCommand($socket, 'AUTH LOGIN');
            $this->expectSmtpCode($socket, [334], 'AUTH LOGIN');
            $this->writeSmtpCommand($socket, base64_encode($cfg['user']));
            $this->expectSmtpCode($socket, [334], 'Usuário SMTP');
            $this->writeSmtpCommand($socket, base64_encode($cfg['pass']));
            $this->expectSmtpCode($socket, [235], 'Autenticação SMTP (verifique usuário e senha/Senha de App)');

            $fromAddress = trim(str_replace(["\r", "\n"], '', $cfg['from_address'] !== '' ? $cfg['from_address'] : $cfg['user']));
            if (!filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('E-mail remetente SMTP inválido.');
            }
            $cleanTo = trim(str_replace(["\r", "\n"], '', $to));
            if (!filter_var($cleanTo, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('E-mail destinatário inválido.');
            }
            $this->writeSmtpCommand($socket, "MAIL FROM:<{$fromAddress}>");
            $this->expectSmtpCode($socket, [250], 'MAIL FROM');

            $this->writeSmtpCommand($socket, "RCPT TO:<{$cleanTo}>");
            $this->expectSmtpCode($socket, [250, 251], 'RCPT TO');

            $this->writeSmtpCommand($socket, 'DATA');
            $this->expectSmtpCode($socket, [354], 'DATA');

            $encodedFromName = '=?UTF-8?B?' . base64_encode($cfg['from_name']) . '?=';
            $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $encodedBody = rtrim(chunk_split(base64_encode($html), 76, "\r\n"));

            $headers = [
                "Date: " . date('r'),
                "From: {$encodedFromName} <{$fromAddress}>",
                "To: <{$to}>",
                "Subject: {$encodedSubject}",
                "MIME-Version: 1.0",
                "Content-Type: text/html; charset=UTF-8",
                "Content-Transfer-Encoding: base64",
            ];

            $payload = implode("\r\n", $headers) . "\r\n\r\n" . $encodedBody . "\r\n.\r\n";
            fwrite($socket, $payload);
            $this->expectSmtpCode($socket, [250], 'Envio da mensagem');

            $this->writeSmtpCommand($socket, 'QUIT');
        } finally {
            @fclose($socket);
        }
    }

    /**
     * @param resource $socket
     */
    private function writeSmtpCommand($socket, string $command): void
    {
        fwrite($socket, $command . "\r\n");
    }

    /**
     * @param resource $socket
     * @param list<int> $expectedCodes
     */
    private function expectSmtpCode($socket, array $expectedCodes, string $step): string
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (strlen($line) >= 4 && $line[3] === ' ') {
                break;
            }
        }

        $code = (int)substr(trim($response), 0, 3);
        if (!in_array($code, $expectedCodes, true)) {
            $clean = trim(preg_replace('/\s+/', ' ', $response) ?: 'sem resposta');
            throw new RuntimeException("Erro SMTP na etapa '{$step}' (código {$code}): {$clean}");
        }

        return $response;
    }

    private function formatMethodLabel(string $method): string
    {
        return match (strtolower(trim($method))) {
            'pix' => 'Pix Instantâneo',
            'credit_card', 'card' => 'Cartão de Crédito',
            'boleto', 'bolbradesco' => 'Boleto Bancário',
            'checkout_pro' => 'Checkout Pro',
            'stripe_checkout' => 'Stripe Checkout',
            'paypal_checkout' => 'PayPal Checkout',
            default => strtoupper(trim($method)),
        };
    }

    private function buildAlertHtml(
        string $storeName,
        string $badgeText,
        string $accentColor,
        string $headline,
        string $intro,
        string $orderRef,
        string $productTitle,
        string $totalBrl,
        string $customerName,
        string $customerEmail,
        string $gatewayLabel,
        string $extraRowsHtml,
        string $ctaUrl,
        string $ctaLabel
    ): string {
        $eStore = htmlspecialchars($storeName, ENT_QUOTES, 'UTF-8');
        $eBadge = htmlspecialchars($badgeText, ENT_QUOTES, 'UTF-8');
        $eHeadline = htmlspecialchars($headline, ENT_QUOTES, 'UTF-8');
        $eIntro = htmlspecialchars($intro, ENT_QUOTES, 'UTF-8');
        $eOrderRef = htmlspecialchars($orderRef, ENT_QUOTES, 'UTF-8');
        $eProduct = htmlspecialchars($productTitle, ENT_QUOTES, 'UTF-8');
        $eTotal = htmlspecialchars($totalBrl, ENT_QUOTES, 'UTF-8');
        $eCustName = htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8');
        $eCustEmail = htmlspecialchars($customerEmail, ENT_QUOTES, 'UTF-8');
        $eGateway = htmlspecialchars($gatewayLabel, ENT_QUOTES, 'UTF-8');
        $now = date('d/m/Y H:i');

        $ctaHtml = '';
        if ($ctaUrl !== '') {
            $eUrl = htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8');
            $eCtaLabel = htmlspecialchars($ctaLabel, ENT_QUOTES, 'UTF-8');
            $ctaHtml = <<<HTML
        <div style="text-align:center;margin-top:24px;">
          <a href="{$eUrl}" style="display:inline-block;padding:12px 26px;background:{$accentColor};color:#0a0e17;text-decoration:none;border-radius:8px;font-weight:800;font-size:14px;">{$eCtaLabel}</a>
        </div>
HTML;
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="UTF-8"><title>{$eHeadline}</title></head>
<body style="margin:0;padding:24px 0;background:#0a0e17;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#f1f5f9;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#111827;border-radius:12px;border:1px solid rgba(255,255,255,0.12);overflow:hidden;">
    <tr>
      <td style="padding:24px 28px;background:linear-gradient(135deg,#1e293b,#0f172a);border-bottom:2px solid {$accentColor};text-align:center;">
        <h1 style="margin:0;font-size:21px;color:#fff;">🛍️ {$eStore}</h1>
        <p style="margin:6px 0 0;font-size:12px;color:{$accentColor};font-weight:700;letter-spacing:0.7px;">{$eBadge}</p>
      </td>
    </tr>
    <tr>
      <td style="padding:28px;">
        <h2 style="margin:0 0 10px;font-size:18px;color:#fff;">{$eHeadline}</h2>
        <p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#cbd5e1;">{$eIntro}</p>
        <div style="background:rgba(0,0,0,0.32);border:1px solid rgba(255,255,255,0.1);border-radius:8px;padding:16px 18px;">
          <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
            <tr><td style="padding:6px 0;color:#94a3b8;font-size:13px;">Pedido:</td><td style="padding:6px 0;color:#45f3ff;font-size:13px;font-weight:700;text-align:right;font-family:monospace;">#{$eOrderRef}</td></tr>
            <tr><td style="padding:6px 0;color:#94a3b8;font-size:13px;">Produto:</td><td style="padding:6px 0;color:#f8fafc;font-size:13px;font-weight:600;text-align:right;">{$eProduct}</td></tr>
            <tr><td style="padding:6px 0;color:#94a3b8;font-size:13px;">Valor Total:</td><td style="padding:6px 0;color:{$accentColor};font-size:15px;font-weight:800;text-align:right;">R$ {$eTotal}</td></tr>
            <tr><td style="padding:6px 0;color:#94a3b8;font-size:13px;">Cliente:</td><td style="padding:6px 0;color:#f8fafc;font-size:13px;font-weight:600;text-align:right;">{$eCustName}</td></tr>
            <tr><td style="padding:6px 0;color:#94a3b8;font-size:13px;">E-mail do Cliente:</td><td style="padding:6px 0;color:#cbd5e1;font-size:13px;text-align:right;">{$eCustEmail}</td></tr>
            <tr><td style="padding:6px 0;color:#94a3b8;font-size:13px;">Gateway / Meio:</td><td style="padding:6px 0;color:#cbd5e1;font-size:13px;text-align:right;">{$eGateway}</td></tr>
            {$extraRowsHtml}
            <tr><td style="padding:6px 0;color:#94a3b8;font-size:13px;">Horário:</td><td style="padding:6px 0;color:#94a3b8;font-size:12px;text-align:right;">{$now}</td></tr>
          </table>
        </div>
        {$ctaHtml}
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
    }

    private function resolveAbsoluteBaseUrl(): string
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        if (str_starts_with($baseUrl, 'http://') || str_starts_with($baseUrl, 'https://')) {
            return $baseUrl;
        }

        $appUrl = defined('APP_URL') ? trim((string)APP_URL) : '';
        if ($appUrl === '') {
            $envAppUrl = getenv('APP_URL');
            if (is_string($envAppUrl) && trim($envAppUrl) !== '') {
                $appUrl = trim($envAppUrl);
            }
        }
        if ($appUrl !== '' && (str_starts_with($appUrl, 'http://') || str_starts_with($appUrl, 'https://'))) {
            return rtrim($appUrl, '/');
        }

        $rawHost = trim((string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? '')));
        if ($rawHost !== '' && preg_match('/^[a-zA-Z0-9.-]+(?::\d{1,5})?$/', $rawHost)) {
            $forwardedProto = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
            $isHttps = ($forwardedProto === 'https')
                || (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
                || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
            $scheme = $isHttps ? 'https' : 'http';
            return rtrim($scheme . '://' . $rawHost . $baseUrl, '/');
        }

        return $baseUrl;
    }
}
