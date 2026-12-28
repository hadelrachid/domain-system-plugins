<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Core\Support\OperationalNotification;

/**
 * Tradutor de Eventos Operacionais do DomainDrop (SRP).
 *
 * Converte respostas técnicas de API/rastreamento/SMTP em notificações claras,
 * humanas e acionáveis para quem opera a loja, isolando dados técnicos no bloco `technical`.
 * 100% retrocompatível mesmo se o Core OS ainda não estiver na v2.9.21+.
 */
final class OperationalMessageTranslator
{
    /**
     * @return array{level: string, title: string, message: string, hint: string, technical: string, action: ?array{label: string, url: string}, summary: string}
     */
    public static function trackingDiscovered(string $orderRef, string $trackingCode, string $status): array
    {
        $humanStatus = self::humanizeTrackingStatus($status);
        return self::build(
            level: 'success',
            title: 'Código de rastreio localizado!',
            message: "A transportadora liberou o código {$trackingCode} para o pedido #{$orderRef} ({$humanStatus}).",
            hint: 'O cliente recebe automaticamente o e-mail da Etapa 3/4 com a barra "A Caminho".',
            technical: "order_ref={$orderRef} | tracking={$trackingCode} | status={$status} | source=aliexpress.ds.order.tracking.get"
        );
    }

    /**
     * @return array{level: string, title: string, message: string, hint: string, technical: string, action: ?array{label: string, url: string}, summary: string}
     */
    public static function trackingAwaitingCode(string $orderRef, string $aeOrderId, string $status): array
    {
        return self::build(
            level: 'info',
            title: 'Aguardando postagem do fornecedor',
            message: "O pedido #{$orderRef} já está confirmado no fornecedor, mas a transportadora ainda não liberou o código de rastreio.",
            hint: 'Prazo habitual de separação e postagem: 1 a 3 dias úteis. O sistema continua consultando automaticamente.',
            technical: "order_ref={$orderRef} | ae_order_id={$aeOrderId} | status={$status}"
        );
    }

    /**
     * @return array{level: string, title: string, message: string, hint: string, technical: string, action: ?array{label: string, url: string}, summary: string}
     */
    public static function trackingInTransit(
        string $orderRef,
        string $trackingCode,
        string $lastEvent = '',
        string $statusCode = ''
    ): array {
        $cleanEvent = trim($lastEvent);
        $isReadableEvent = $cleanEvent !== ''
            && preg_match('/^[A-Z0-9_\-\s]+$/', $cleanEvent) !== 1;

        $msg = $isReadableEvent
            ? "O pacote {$trackingCode} segue em transporte. Última atualização da transportadora: \"{$cleanEvent}\"."
            : "O pacote {$trackingCode} segue normalmente a caminho do destinatário.";

        $techParts = ["order_ref={$orderRef}", "tracking={$trackingCode}"];
        if ($statusCode !== '') {
            $techParts[] = 'status_code=' . $statusCode;
        }
        if ($cleanEvent !== '') {
            $techParts[] = 'last_event=' . $cleanEvent;
        }

        return self::build(
            level: 'info',
            title: 'Encomenda em trânsito',
            message: $msg,
            hint: 'Nenhuma ação necessária agora — avisaremos automaticamente quando a entrega for confirmada.',
            technical: implode(' | ', $techParts)
        );
    }

    /**
     * @return array{level: string, title: string, message: string, hint: string, technical: string, action: ?array{label: string, url: string}, summary: string}
     */
    public static function trackingDelivered(string $orderRef, string $trackingCode): array
    {
        return self::build(
            level: 'success',
            title: 'Entrega confirmada pela transportadora!',
            message: "O pedido #{$orderRef} ({$trackingCode}) foi entregue no destino e atualizado para \"Entregue\".",
            hint: 'O e-mail final da Etapa 4/4 é disparado automaticamente para o comprador.',
            technical: "order_ref={$orderRef} | tracking={$trackingCode} | status=delivered"
        );
    }

    /**
     * @return array{level: string, title: string, message: string, hint: string, technical: string, action: ?array{label: string, url: string}, summary: string}
     */
    public static function trackingLookupError(string $orderRef, string $rawError): array
    {
        return self::build(
            level: 'error',
            title: 'Não foi possível consultar o rastreio agora',
            message: 'A API do fornecedor não respondeu dentro do tempo esperado ou retornou uma instabilidade momentânea.',
            hint: 'Aguarde alguns instantes e tente consultar novamente.',
            technical: "order_ref={$orderRef} | error={$rawError}"
        );
    }

    /**
     * @return array{level: string, title: string, message: string, hint: string, technical: string, action: ?array{label: string, url: string}, summary: string}
     */
    public static function emailSent(string $stage, string $to, string $trackingCode = ''): array
    {
        $stageName = self::humanizeEmailStage($stage);
        $extra = ($stage === 'shipped' && $trackingCode !== '') ? " com o código {$trackingCode}" : '';
        return self::build(
            level: 'success',
            title: 'Cliente notificado por e-mail',
            message: "Enviamos o aviso de {$stageName}{$extra} para {$to}.",
            hint: 'O disparo também foi registrado no Histórico Global do DomainMail.',
            technical: "stage={$stage} | to={$to}" . ($trackingCode !== '' ? " | tracking={$trackingCode}" : '')
        );
    }

    /**
     * @return array{level: string, title: string, message: string, hint: string, technical: string, action: ?array{label: string, url: string}, summary: string}
     */
    public static function emailFailed(string $stage, string $rawError, string $mailAdminUrl = '/admin/mail'): array
    {
        $stageName = self::humanizeEmailStage($stage);
        $isAuth = stripos($rawError, '535') !== false || stripos($rawError, 'autentica') !== false;
        $isUnconfigured = stripos($rawError, 'não configurado') !== false;

        $msg = match (true) {
            $isUnconfigured => "O servidor de e-mail (SMTP) ainda não está configurado para enviar o aviso de {$stageName}.",
            $isAuth         => "O servidor SMTP recusou o login da conta remetente ao tentar enviar o aviso de {$stageName}.",
            default         => "Não foi possível entregar o e-mail de {$stageName} pelo servidor SMTP neste momento.",
        };

        return self::build(
            level: 'error',
            title: 'Falha no envio do e-mail ao cliente',
            message: $msg,
            hint: 'Confira as credenciais no DomainMail e clique em tentar novamente.',
            technical: "stage={$stage} | smtp_error={$rawError}",
            action: ['label' => 'Abrir DomainMail', 'url' => $mailAdminUrl]
        );
    }

    /**
     * @param array{label: string, url: string}|null $action
     * @return array{level: string, title: string, message: string, hint: string, technical: string, action: ?array{label: string, url: string}, summary: string}
     */
    private static function build(
        string $level,
        string $title,
        string $message,
        string $hint = '',
        string $technical = '',
        ?array $action = null
    ): array {
        if (class_exists(OperationalNotification::class)) {
            $dto = new OperationalNotification($level, $title, $message, $hint, $technical, $action);
            $arr = $dto->toArray();
            $arr['summary'] = $dto->toPlainSummary();
            return $arr;
        }

        $safeAction = null;
        if (is_array($action) && !empty($action['label']) && !empty($action['url'])) {
            $rawUrl = trim((string)$action['url']);
            if (preg_match('#^(/|https?://)#i', $rawUrl) === 1 && !str_starts_with($rawUrl, '//')) {
                $safeAction = ['label' => trim((string)$action['label']), 'url' => $rawUrl];
            }
        }

        return [
            'level'     => in_array($level, ['success', 'info', 'warning', 'error'], true) ? $level : 'info',
            'title'     => trim($title),
            'message'   => trim($message),
            'hint'      => trim($hint),
            'technical' => trim($technical),
            'action'    => $safeAction,
            'summary'   => trim($title) . ' — ' . trim($message),
        ];
    }

    private static function humanizeTrackingStatus(string $status): string
    {
        return match (strtolower(trim($status))) {
            'delivered'        => 'Entregue',
            'out_for_delivery' => 'Saiu para entrega',
            'customs'          => 'Em liberação alfandegária',
            'in_transit'       => 'Em trânsito',
            'label_created'    => 'Etiqueta gerada',
            'exception'        => 'Atenção na transportadora',
            default            => 'Em andamento',
        };
    }

    private static function humanizeEmailStage(string $stage): string
    {
        return match (strtolower(trim($stage))) {
            'paid'               => 'Pagamento Aprovado (Etapa 1/4)',
            'supplier_confirmed' => 'Confirmado e em Separação (Etapa 2/4)',
            'shipped'            => 'Pedido a Caminho / Rastreio (Etapa 3/4)',
            'delivered'          => 'Pedido Entregue (Etapa 4/4)',
            default              => $stage,
        };
    }
}
