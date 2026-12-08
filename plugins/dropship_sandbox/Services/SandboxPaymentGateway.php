<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\dropship_sandbox\Services;

use DomainSystem\Core\Contracts\RequestInterface;
use DomainSystem\Plugins\commerce\Contracts\PaymentGatewayInterface;
use DomainSystem\Plugins\commerce\DTO\PaymentResult;

/**
 * Gateway financeiro 100% simulado para o modo `SANDBOX_FULL`.
 * Nunca realiza cobranças reais em Mercado Pago, PayPal, Stripe ou InfinitePay.
 */
final class SandboxPaymentGateway implements PaymentGatewayInterface
{
    public function getId(): string
    {
        return 'sandbox_sim';
    }

    public function getTitle(): string
    {
        return 'Sandbox Simulado (Zero Cobrança Real)';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function processPayment(array $orderData, array $paymentInput): PaymentResult
    {
        $orderRef = (string)($orderData['order_ref'] ?? ('ORD_SIM_' . time()));
        $method = (string)($paymentInput['method'] ?? 'pix');
        $txId = 'SANDBOX_SIM_' . date('YmdHis') . '_' . substr(md5($orderRef), 0, 6);

        return PaymentResult::approved(
            orderRef: $orderRef,
            paymentMethod: $method,
            transactionId: $txId,
            message: 'SANDBOX_FULL: Pagamento simulado aprovado (nenhuma cobrança real foi efetuada).'
        );
    }

    public function handleWebhook(RequestInterface $request): ?array
    {
        return null;
    }
}
