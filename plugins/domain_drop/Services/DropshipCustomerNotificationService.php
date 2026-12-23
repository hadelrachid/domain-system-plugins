<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface;
use Throwable;

/**
 * Serviço de Notificações Transacionais por E-mail para Clientes de Dropshipping (SRP / SOLID).
 */
class DropshipCustomerNotificationService
{
    public function __construct(
        private readonly ?EmailSenderInterface $mailer = null,
        private readonly string $storeName = 'RachidD Store',
        private readonly string $supportEmail = 'contato@rachidd.com',
        private readonly ?CustomerNotificationOutboxService $outbox = null
    ) {}

    /**
     * Envia confirmação de pagamento aprovado do pedido.
     */
    public function notifyOrderPaid(array $order): bool
    {
        $to = trim((string)($order['customer_email'] ?? ''));
        if (!$this->canSend($to)) {
            return false;
        }

        $orderRef = (string)($order['order_ref'] ?? 'N/A');
        $customerName = htmlspecialchars((string)($order['customer_name'] ?? 'Cliente'), ENT_QUOTES, 'UTF-8');
        $productTitle = htmlspecialchars((string)($order['product_title'] ?? 'Item do Catálogo Dropshipping'), ENT_QUOTES, 'UTF-8');
        $totalPaid = number_format((float)($order['total_paid_brl'] ?? 0.0), 2, ',', '.');
        $rawDays = $order['expected_delivery_days'] ?? null;
        $expectedDaysLabel = ($rawDays !== null && (int)$rawDays > 0)
            ? ((int)$rawDays . ' dias úteis')
            : 'A confirmar pelo fornecedor';
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $accountUrl = $baseUrl . '/minha-conta';

        $subject = "✅ Pagamento Confirmado — Pedido #{$orderRef} - {$this->storeName}";
        $progressBar = $this->renderProgressBarHtml(1);
        $timelineCard = $this->renderDeliveryTimelineCardHtml($order, true);

        $message = <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>{$subject}</title>
</head>
<body style="margin: 0; padding: 24px 0; background: #0a0e17; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #f1f5f9;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 600px; margin: 0 auto; background: #111827; border-radius: 12px; border: 1px solid rgba(255,255,255,0.1); overflow: hidden;">
        <!-- Cabeçalho -->
        <tr>
            <td style="padding: 28px 32px; background: linear-gradient(135deg, #1e293b, #0f172a); border-bottom: 2px solid #00d284; text-align: center;">
                <h1 style="margin: 0; font-size: 24px; color: #ffffff; letter-spacing: -0.5px;">🛍️ {$this->storeName}</h1>
                <p style="margin: 6px 0 0; font-size: 13px; color: #00d284; font-weight: 600;">ETAPA 1 DE 4 • PAGAMENTO APROVADO</p>
            </td>
        </tr>
        <!-- Conteúdo -->
        <tr>
            <td style="padding: 32px;">
                {$progressBar}
                <p style="font-size: 16px; margin: 0 0 16px; color: #f8fafc;">Olá, <strong>{$customerName}</strong>!</p>
                <p style="font-size: 14px; line-height: 1.6; color: #cbd5e1; margin: 0 0 24px;">
                    Excelente notícia! Seu pagamento foi <strong>aprovado com sucesso</strong> e seu pedido já está registrado em nossa loja. Em breve enviaremos uma nova atualização assim que o fornecedor confirmar a separação do seu item.
                </p>

                <!-- Caixa do Pedido -->
                <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 20px; margin-bottom: 24px;">
                    <div style="font-size: 12px; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">Detalhes da Compra</div>
                    <div style="font-size: 15px; font-weight: 700; color: #45f3ff; margin-bottom: 6px;">Pedido: #{$orderRef}</div>
                    <div style="font-size: 14px; color: #e2e8f0; margin-bottom: 12px;">{$productTitle}</div>
                    <div style="font-size: 14px; color: #94a3b8;">
                        Total Pago: <strong style="color: #00d284;">R$ {$totalPaid}</strong><br>
                        Prazo Estimado de Entrega: <strong style="color: #ffffff;">{$expectedDaysLabel}</strong>
                    </div>
                </div>

                {$timelineCard}

                <p style="font-size: 14px; line-height: 1.6; color: #cbd5e1; margin: 0 0 28px;">
                    Assim que o produto for postado pela transportadora, nós lhe enviaremos outro e-mail com o seu <strong>Código de Rastreamento</strong> oficial.
                </p>

                <!-- Botão de Ação -->
                <div style="text-align: center; margin-bottom: 28px;">
                    <a href="{$accountUrl}" style="background: #00d284; color: #0a0e17; text-decoration: none; padding: 13px 28px; border-radius: 8px; font-weight: 700; font-size: 14px; display: inline-block;">
                        Acessar Minha Conta & Acompanhar Pedido &rarr;
                    </a>
                </div>

                <hr style="border: none; border-top: 1px solid rgba(255,255,255,0.08); margin: 28px 0;">

                <p style="font-size: 12px; color: #64748b; line-height: 1.5; margin: 0;">
                    Dúvidas ou atendimento? Responda a este e-mail ou entre em contato diretamente pelo canal oficial: <a href="mailto:{$this->supportEmail}" style="color: #38bdf8; text-decoration: none;">{$this->supportEmail}</a>
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;

        return $this->deliverEmail("{$orderRef}:paid", $to, $subject, $message, 'pedido pago');
    }

    /**
     * Etapa 2 de 4: Envia notificação somente quando o fornecedor confirma o pedido remoto e o pagamento (Auto Pay).
     */
    public function notifyOrderConfirmedBySupplier(array $order): bool
    {
        $to = trim((string)($order['customer_email'] ?? ''));
        if (!$this->canSend($to)) {
            return false;
        }

        $orderRef = (string)($order['order_ref'] ?? 'N/A');
        $customerName = htmlspecialchars((string)($order['customer_name'] ?? 'Cliente'), ENT_QUOTES, 'UTF-8');
        $productTitle = htmlspecialchars((string)($order['product_title'] ?? 'Item do Catálogo'), ENT_QUOTES, 'UTF-8');
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $accountUrl = $baseUrl . '/minha-conta';

        $subject = "⚙️ Pedido #{$orderRef} Confirmado e em Separação — {$this->storeName}";
        $progressBar = $this->renderProgressBarHtml(2);
        $timelineCard = $this->renderDeliveryTimelineCardHtml($order, true);

        $message = <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>{$subject}</title>
</head>
<body style="margin: 0; padding: 24px 0; background: #0a0e17; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #f1f5f9;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 600px; margin: 0 auto; background: #111827; border-radius: 12px; border: 1px solid rgba(56,189,248,0.28); overflow: hidden;">
        <tr>
            <td style="padding: 28px 32px; background: linear-gradient(135deg, #1e293b, #0f172a); border-bottom: 2px solid #38bdf8; text-align: center;">
                <h1 style="margin: 0; font-size: 24px; color: #ffffff; letter-spacing: -0.5px;">⚙️ {$this->storeName}</h1>
                <p style="margin: 6px 0 0; font-size: 13px; color: #38bdf8; font-weight: 600;">ETAPA 2 DE 4 • EM SEPARAÇÃO NO FORNECEDOR</p>
            </td>
        </tr>
        <tr>
            <td style="padding: 32px;">
                {$progressBar}
                <p style="font-size: 16px; margin: 0 0 16px; color: #f8fafc;">Olá, <strong>{$customerName}</strong>!</p>
                <p style="font-size: 14px; line-height: 1.6; color: #cbd5e1; margin: 0 0 22px;">
                    Ótima notícia! Seu pedido foi <strong>confirmado pelo centro de distribuição</strong> e já está em preparação e embalagem para envio.
                </p>
                <div style="background: rgba(56,189,248,0.08); border: 1px solid rgba(56,189,248,0.28); border-radius: 8px; padding: 16px 18px; margin-bottom: 24px; font-size: 13px; color: #cbd5e1;">
                    <strong>Pedido:</strong> #{$orderRef}<br>
                    <strong>Produto:</strong> {$productTitle}<br>
                    <strong>Status atual:</strong> Confirmado • Aguardando postagem e etiqueta de rastreio
                </div>
                {$timelineCard}
                <p style="font-size: 13.5px; line-height: 1.6; color: #94a3b8; margin: 0 0 24px;">
                    Nosso sistema monitora automaticamente a postagem. Assim que a transportadora liberar o código de rastreio, você receberá o próximo aviso por e-mail.
                </p>
                <div style="text-align: center; margin-bottom: 24px;">
                    <a href="{$accountUrl}" style="background: #38bdf8; color: #0a0e17; text-decoration: none; padding: 12px 26px; border-radius: 8px; font-weight: 700; font-size: 13.5px; display: inline-block;">
                        Acompanhar em Minha Conta &rarr;
                    </a>
                </div>
                <hr style="border: none; border-top: 1px solid rgba(255,255,255,0.08); margin: 24px 0;">
                <p style="font-size: 12px; color: #64748b; line-height: 1.5; margin: 0;">
                    Atendimento exclusivo: <a href="mailto:{$this->supportEmail}" style="color: #38bdf8; text-decoration: none;">{$this->supportEmail}</a>
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;

        return $this->deliverEmail("{$orderRef}:supplier_confirmed", $to, $subject, $message, 'confirmação do fornecedor');
    }

    /**
     * Envia notificação de despacho do produto com o Código de Rastreio oficial.
     */
    public function notifyOrderShipped(array $order, string $trackingCode): bool
    {
        $to = trim((string)($order['customer_email'] ?? ''));
        $trackingCode = strtoupper(trim($trackingCode));
        if (!$this->canSend($to) || $trackingCode === '') {
            return false;
        }

        $orderRef = (string)($order['order_ref'] ?? 'N/A');
        $customerName = htmlspecialchars((string)($order['customer_name'] ?? 'Cliente'), ENT_QUOTES, 'UTF-8');
        $productTitle = htmlspecialchars((string)($order['product_title'] ?? 'Item do Catálogo Dropshipping'), ENT_QUOTES, 'UTF-8');
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $trackUrl = $baseUrl . '/minha-conta?rastrear=' . urlencode($trackingCode);
        $publicTrackUrl = $baseUrl . '/rastrear?codigo=' . urlencode($trackingCode);

        $subject = "🚚 Seu Pedido #{$orderRef} foi Despachado! Rastreio: {$trackingCode}";
        $progressBar = $this->renderProgressBarHtml(3);
        $timelineCard = $this->renderDeliveryTimelineCardHtml($order, false);

        $message = <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>{$subject}</title>
</head>
<body style="margin: 0; padding: 24px 0; background: #0a0e17; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #f1f5f9;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 600px; margin: 0 auto; background: #111827; border-radius: 12px; border: 1px solid rgba(255,255,255,0.1); overflow: hidden;">
        <!-- Cabeçalho -->
        <tr>
            <td style="padding: 28px 32px; background: linear-gradient(135deg, #1e293b, #0f172a); border-bottom: 2px solid #38bdf8; text-align: center;">
                <h1 style="margin: 0; font-size: 24px; color: #ffffff; letter-spacing: -0.5px;">📦 {$this->storeName}</h1>
                <p style="margin: 6px 0 0; font-size: 13px; color: #38bdf8; font-weight: 600;">ETAPA 3 DE 4 • SEU PACOTE ESTÁ EM TRÂNSITO</p>
            </td>
        </tr>
        <!-- Conteúdo -->
        <tr>
            <td style="padding: 32px;">
                {$progressBar}
                <p style="font-size: 16px; margin: 0 0 16px; color: #f8fafc;">Olá, <strong>{$customerName}</strong>!</p>
                <p style="font-size: 14px; line-height: 1.6; color: #cbd5e1; margin: 0 0 24px;">
                    Seu produto acabou de ser coletado pela transportadora e já está a caminho da sua casa!
                </p>

                <!-- Destaque do Código de Rastreio -->
                <div style="background: rgba(56, 189, 248, 0.08); border: 1px solid rgba(56, 189, 248, 0.35); border-radius: 8px; padding: 22px; text-align: center; margin-bottom: 24px;">
                    <div style="font-size: 12px; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">Código de Rastreamento</div>
                    <div style="font-family: monospace; font-size: 22px; font-weight: 800; color: #45f3ff; letter-spacing: 2px; margin-bottom: 14px;">{$trackingCode}</div>
                    <div>
                        <a href="{$trackUrl}" style="background: #38bdf8; color: #0a0e17; text-decoration: none; padding: 11px 24px; border-radius: 6px; font-weight: 700; font-size: 13px; display: inline-block;">
                            Rastrear Pacote na RachidD Store &rarr;
                        </a>
                    </div>
                </div>

                <!-- Detalhes do Pedido -->
                <div style="background: rgba(0,0,0,0.25); border-radius: 6px; padding: 14px 18px; margin-bottom: 24px; font-size: 13px; color: #94a3b8;">
                    <strong>Pedido:</strong> #{$orderRef}<br>
                    <strong>Produto:</strong> {$productTitle}
                </div>

                {$timelineCard}

                <p style="font-size: 13px; line-height: 1.6; color: #94a3b8; margin: 0 0 24px;">
                    Você também pode consultar o rastreamento público a qualquer momento pelo link:<br>
                    <a href="{$publicTrackUrl}" style="color: #45f3ff; word-break: break-all;">{$publicTrackUrl}</a>
                </p>

                <hr style="border: none; border-top: 1px solid rgba(255,255,255,0.08); margin: 28px 0;">

                <p style="font-size: 12px; color: #64748b; line-height: 1.5; margin: 0;">
                    Atendimento exclusivo: <a href="mailto:{$this->supportEmail}" style="color: #38bdf8; text-decoration: none;">{$this->supportEmail}</a>
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;

        return $this->deliverEmail("{$orderRef}:shipped:{$trackingCode}", $to, $subject, $message, 'despacho');
    }

    /**
     * Envia notificação ao cliente quando a API de rastreio confirma a entrega (`delivered`).
     */
    public function notifyOrderDelivered(array $order, string $trackingCode = ''): bool
    {
        $to = trim((string)($order['customer_email'] ?? ''));
        if (!$this->canSend($to)) {
            return false;
        }

        $orderRef = (string)($order['order_ref'] ?? 'N/A');
        $customerName = htmlspecialchars((string)($order['customer_name'] ?? 'Cliente'), ENT_QUOTES, 'UTF-8');
        $productTitle = htmlspecialchars((string)($order['product_title'] ?? 'Item do Catálogo Dropshipping'), ENT_QUOTES, 'UTF-8');
        $cleanCode = strtoupper(trim($trackingCode));
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $accountUrl = $baseUrl . '/meus-pedidos#meus-pedidos';

        $subject = "✅ Seu Pedido #{$orderRef} foi Entregue! — {$this->storeName}";
        $progressBar = $this->renderProgressBarHtml(4);
        $trackingRow = $cleanCode !== ''
            ? "<br><strong>Código de Rastreio:</strong> <span style=\"font-family:monospace; color:#45f3ff;\">{$cleanCode}</span>"
            : '';

        $message = <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>{$subject}</title>
</head>
<body style="margin: 0; padding: 24px 0; background: #0a0e17; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #f1f5f9;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 600px; margin: 0 auto; background: #111827; border-radius: 12px; border: 1px solid rgba(0,210,132,0.35); overflow: hidden;">
        <tr>
            <td style="padding: 28px 32px; background: linear-gradient(135deg, #064e3b, #0f172a); border-bottom: 2px solid #00d284; text-align: center;">
                <h1 style="margin: 0; font-size: 24px; color: #ffffff;">🎉 Pedido Entregue!</h1>
                <p style="margin: 6px 0 0; font-size: 13px; color: #6ee7b7; font-weight: 700;">ETAPA 4 DE 4 • {$this->storeName} • ENTREGA CONFIRMADA</p>
            </td>
        </tr>
        <tr>
            <td style="padding: 32px;">
                {$progressBar}
                <p style="font-size: 16px; margin: 0 0 16px; color: #f8fafc;">Olá, <strong>{$customerName}</strong>!</p>
                <p style="font-size: 14px; line-height: 1.6; color: #cbd5e1; margin: 0 0 22px;">
                    A transportadora confirmou a <strong>entrega do seu pedido</strong>! Esperamos que você aproveite muito a sua compra.
                </p>
                <div style="background: rgba(0,210,132,0.08); border: 1px solid rgba(0,210,132,0.3); border-radius: 8px; padding: 16px 18px; margin-bottom: 24px; font-size: 13px; color: #cbd5e1;">
                    <strong>Pedido:</strong> #{$orderRef}<br>
                    <strong>Produto:</strong> {$productTitle}{$trackingRow}
                </div>
                <div style="text-align: center; margin-bottom: 24px;">
                    <a href="{$accountUrl}" style="background: linear-gradient(135deg, #F0D060, #D4AF37); color: #0a0e17; text-decoration: none; padding: 12px 26px; border-radius: 8px; font-weight: 800; font-size: 13.5px; display: inline-block;">
                        Ver Meus Pedidos &rarr;
                    </a>
                </div>
                <hr style="border: none; border-top: 1px solid rgba(255,255,255,0.08); margin: 24px 0;">
                <p style="font-size: 12px; color: #64748b; line-height: 1.5; margin: 0;">
                    Atendimento exclusivo: <a href="mailto:{$this->supportEmail}" style="color: #00d284; text-decoration: none;">{$this->supportEmail}</a>
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;

        return $this->deliverEmail("{$orderRef}:delivered", $to, $subject, $message, 'entrega');
    }

    /**
     * Drena notificações pendentes da fila persistente (chamado pelo cronTick).
     *
     * @return array{processed: int, sent: int, failed: int, remaining: int}
     */
    public function drainPendingOutbox(int $limit = 10): array
    {
        if ($this->outbox === null) {
            return ['processed' => 0, 'sent' => 0, 'failed' => 0, 'remaining' => 0];
        }
        return $this->outbox->processPending($this->mailer, $limit);
    }

    private function deliverEmail(string $idempotencyKey, string $to, string $subject, string $html, string $label): bool
    {
        if ($this->outbox !== null) {
            $ok = $this->outbox->sendOrQueue($idempotencyKey, $to, $subject, $html, $this->mailer);
            if (!$ok) {
                error_log("Falha ao enviar e-mail de {$label} para {$to} (enfileirado na outbox para retry automático).");
            }
            return $ok;
        }

        if ($this->mailer === null) {
            return false;
        }

        try {
            $this->mailer->send($to, $subject, $html);
            return true;
        } catch (Throwable $e) {
            error_log("Falha ao enviar e-mail de {$label} para {$to}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Renderiza barra visual de progresso (4 etapas) compatível com Gmail, Outlook e Apple Mail.
     */
    private function renderProgressBarHtml(int $activeStep): string
    {
        $steps = [
            1 => 'Pagamento',
            2 => 'Fornecedor',
            3 => 'Enviado',
            4 => 'Entregue',
        ];
        $cells = '';
        foreach ($steps as $num => $label) {
            $isDone = $num < $activeStep;
            $isCurr = $num === $activeStep;
            $barColor = $isDone ? '#00d284' : ($isCurr ? '#38bdf8' : '#1e293b');
            $txtColor = $isDone ? '#6ee7b7' : ($isCurr ? '#38bdf8' : '#64748b');
            $mark = $isDone ? '✓ ' : ($isCurr ? '● ' : '');
            $cells .= '<td width="25%" style="padding: 0 3px; text-align: center; vertical-align: top;">'
                . '<div style="height: 6px; border-radius: 4px; background: ' . $barColor . '; margin-bottom: 6px;"></div>'
                . '<div style="font-size: 11px; font-weight: 700; color: ' . $txtColor . ';">' . $mark . $label . '</div>'
                . '</td>';
        }
        return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin: 0 0 22px 0; border-collapse: collapse;"><tr>' . $cells . '</tr></table>';
    }

    /**
     * Renderiza quadro visual de prazo de postagem e contagem regressiva estimada de entrega (100% compatível com Gmail/Outlook).
     */
    private function renderDeliveryTimelineCardHtml(array $order, bool $includeDispatchWindow = true): string
    {
        $origin = strtoupper(trim((string)($order['seller_origin'] ?? '')));
        $expectedDays = (int)($order['expected_delivery_days'] ?? 0);
        if ($expectedDays <= 0) {
            $expectedDays = $origin === 'BR' ? 7 : ($origin === 'CN' ? 25 : 0);
        }

        $now = time();
        $createdRaw = trim((string)($order['created_at'] ?? ''));
        $baseTs = ($createdRaw !== '' && ($parsed = strtotime($createdRaw)) !== false) ? $parsed : $now;

        $dispatchRow = '';
        if ($includeDispatchWindow) {
            $dispatchWindow = $origin === 'BR' ? '1 a 2 dias úteis' : '1 a 3 dias úteis';
            $dispatchRow = '<tr>'
                . '<td style="padding: 4px 0; font-size: 13px; color: #94a3b8;">⏳ Separação e postagem:</td>'
                . '<td style="padding: 4px 0; font-size: 13px; color: #f8fafc; font-weight: 700; text-align: right;">' . $dispatchWindow . '</td>'
                . '</tr>';
        }

        $deliveryRow = '';
        if ($expectedDays > 0) {
            $estimatedTs = $baseTs + ($expectedDays * 86400);
            $estimatedDate = date('d/m/Y', $estimatedTs);
            $remainingDays = max(0, min($expectedDays, (int)ceil(($estimatedTs - $now) / 86400)));
            $countdownText = $remainingDays === 0
                ? 'previsão para hoje'
                : ($remainingDays === 1 ? 'falta 1 dia' : "faltam {$remainingDays} dias");

            $deliveryRow = '<tr>'
                . '<td style="padding: 4px 0; font-size: 13px; color: #94a3b8;">📅 Previsão de entrega:</td>'
                . '<td style="padding: 4px 0; font-size: 13px; color: #00d284; font-weight: 700; text-align: right;">até ' . $estimatedDate . ' <span style="color: #94a3b8; font-weight: 500;">(' . $countdownText . ')</span></td>'
                . '</tr>';
        }

        if ($dispatchRow === '' && $deliveryRow === '') {
            return '';
        }

        return '<div style="background: rgba(15,23,42,0.75); border: 1px solid rgba(56,189,248,0.25); border-radius: 8px; padding: 14px 16px; margin-bottom: 22px;">'
            . '<div style="font-size: 11px; color: #38bdf8; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px; margin-bottom: 8px;">⏱️ Cronograma &amp; Previsão do Pedido</div>'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse: collapse;">'
            . $dispatchRow
            . $deliveryRow
            . '</table>'
            . '<div style="font-size: 11.5px; color: #64748b; margin-top: 8px; line-height: 1.45;">🛡️ Monitoramos seu pedido automaticamente e avisamos por e-mail a cada avanço.</div>'
            . '</div>';
    }

    private function canSend(string $email): bool
    {
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        return $this->mailer !== null || $this->outbox !== null;
    }
}
