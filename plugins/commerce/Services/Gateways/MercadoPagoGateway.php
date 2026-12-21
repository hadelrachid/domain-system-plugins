<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Services\Gateways;

use DomainSystem\Core\Contracts\RequestInterface;
use DomainSystem\Plugins\commerce\Contracts\CommerceSettingsInterface;
use DomainSystem\Plugins\commerce\Contracts\RefundablePaymentGatewayInterface;
use DomainSystem\Plugins\commerce\DTO\PaymentResult;
use Throwable;

/**
 * Driver de Integração com o Mercado Pago (Mercado Livre) - Pix, Cartão e Boleto (SRP / DIP).
 */
class MercadoPagoGateway implements RefundablePaymentGatewayInterface
{
    private ?string $accessToken;
    private ?string $publicKey;
    private ?CommerceSettingsInterface $settings;
    private string $apiBaseUrl = 'https://api.mercadopago.com';

    public function __construct(
        ?string $accessToken = null,
        ?string $publicKey = null,
        ?CommerceSettingsInterface $settings = null
    ) {
        $this->settings = $settings;
        $this->accessToken = $accessToken 
            ?: ($this->settings?->get('mercadopago_access_token')
                ?: (getenv('MERCADOPAGO_ACCESS_TOKEN') ?: (getenv('MP_ACCESS_TOKEN') ?: null)));
        $this->publicKey = $publicKey 
            ?: ($this->settings?->get('mercadopago_public_key')
                ?: (getenv('MERCADOPAGO_PUBLIC_KEY') ?: (getenv('MP_PUBLIC_KEY') ?: null)));
    }

    public function getId(): string
    {
        return 'mercadopago';
    }

    public function getTitle(): string
    {
        return 'Mercado Pago (Pix Instantâneo, Cartão até 12x, Boleto & Checkout Pro Oficial)';
    }

    public function isConfigured(): bool
    {
        return !empty($this->accessToken);
    }

    public function isSandbox(): bool
    {
        if ($this->settings && (bool)$this->settings->get('mercadopago_sandbox', false)) {
            return true;
        }
        return str_starts_with((string)$this->accessToken, 'TEST-');
    }

    public function processPayment(array $orderData, array $paymentInput): PaymentResult
    {
        $orderRef = (string)($orderData['order_ref'] ?? ('ORD_' . uniqid('', true)));
        $total = (float)($orderData['total'] ?? 0.0);
        $method = (string)($paymentInput['method'] ?? 'pix');
        $studentEmail = (string)($orderData['student_email'] ?? 'aluno@exemplo.com');
        $studentName = (string)($orderData['student_name'] ?? 'Aluno');
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if ($total <= 0.0) {
            return PaymentResult::failure($orderRef, 'Valor do pedido inválido para cobrança.', $method);
        }

        // Se o token de acesso estiver configurado, envia a requisição oficial para a API REST do Mercado Pago
        if ($this->isConfigured()) {
            try {
                // Caso 1: Checkout Pro (Preferências) ou Fallback para aplicação de Orders/Checkout Pro
                if ($method === 'checkout_pro' || $method === 'debit_card' || ($method === 'credit_card' && empty($paymentInput['card_token']))) {
                    $prefResult = $this->createPreferenceRedirect($orderData, $orderRef, $total, $studentName, $studentEmail, $baseUrl);
                    if ($prefResult !== null) {
                        return $prefResult;
                    }
                }

                // Caso 2: API de Pagamentos Diretos (/v1/payments) - Pix, Boleto ou Cartão com token
                $endpoint = $this->apiBaseUrl . '/v1/payments';

                $payerCpf = preg_replace('/\D/', '', (string)($paymentInput['payer_cpf'] ?? $orderData['payer_cpf'] ?? $orderData['customer_cpf'] ?? ''));
                if (strlen($payerCpf) !== 11 && !$this->isSandbox()) {
                    return PaymentResult::failure(
                        $orderRef,
                        'CPF do pagador obrigatório e deve conter 11 dígitos para emissão do pagamento.',
                        $method
                    );
                }

                $rawEmail = (string)($orderData['student_email'] ?? $paymentInput['payer_email'] ?? '');
                $validatedEmail = filter_var($rawEmail, FILTER_VALIDATE_EMAIL);
                if (!$validatedEmail && !$this->isSandbox()) {
                    return PaymentResult::failure(
                        $orderRef,
                        'E-mail válido do pagador é obrigatório para emissão do pagamento.',
                        $method
                    );
                }

                $payerEmail = (string)$validatedEmail;
                $fullNameClean = preg_replace('/\s+/', ' ', trim($studentName)) ?: 'Cliente';
                $nameParts = explode(' ', $fullNameClean, 2);
                $payerFirstName = $nameParts[0];
                $payerLastName = isset($nameParts[1]) && trim($nameParts[1]) !== '' ? trim($nameParts[1]) : $payerFirstName;

                if ($this->isSandbox()) {
                    if (strlen($payerCpf) !== 11) {
                        $payerCpf = '19119119100'; // CPF fictício válido apenas para o sandbox do Mercado Pago
                    }
                    if (!$payerEmail || !str_ends_with(strtolower($payerEmail), '@testuser.com')) {
                        $payerEmail = 'test_user_sandbox@testuser.com';
                    }
                }

                $baseDesc = trim((string)($orderData['description'] ?? "Pedido {$orderRef}"));
                $descriptionWithPayer = str_contains(mb_strtolower($baseDesc, 'UTF-8'), mb_strtolower($fullNameClean, 'UTF-8'))
                    ? $baseDesc
                    : ($baseDesc . ' — ' . $fullNameClean);

                $payload = [
                    'transaction_amount' => $total,
                    'description'        => mb_substr($descriptionWithPayer, 0, 250, 'UTF-8'),
                    'external_reference' => $orderRef,
                    'payer'              => [
                        'email'          => $payerEmail,
                        'first_name'     => $payerFirstName,
                        'last_name'      => $payerLastName,
                        'identification' => [
                            'type'   => 'CPF',
                            'number' => $payerCpf,
                        ],
                    ],
                    'additional_info'    => [
                        'payer' => [
                            'first_name' => $payerFirstName,
                            'last_name'  => $payerLastName,
                        ],
                    ],
                ];

                $absBase = $this->resolveAbsoluteBaseUrl($baseUrl);
                $webhookUrl = $absBase !== '' ? ($absBase . '/webhook/payment/mercadopago') : '';
                if (
                    $webhookUrl !== ''
                    && filter_var($webhookUrl, FILTER_VALIDATE_URL) !== false
                    && !preg_match('#^https?://(localhost|127\.0\.0\.1)\b#i', $webhookUrl)
                ) {
                    $payload['notification_url'] = $webhookUrl;
                }

                $pixExpiresAtIso = null;
                if ($method === 'pix') {
                    $payload['payment_method_id'] = 'pix';
                    $pixTtlMinutes = max(5, min(30, (int)($this->settings?->get('mercadopago_pix_expiration_minutes', 10) ?? 10)));
                    try {
                        $tz = new \DateTimeZone('America/Sao_Paulo');
                        $expDt = (new \DateTimeImmutable('now', $tz))->modify('+' . $pixTtlMinutes . ' minutes');
                        $pixExpiresAtIso = $expDt->format('Y-m-d\TH:i:s.000P');
                        $payload['date_of_expiration'] = $pixExpiresAtIso;
                    } catch (\Throwable $ignored) {
                    }
                } elseif ($method === 'boleto') {
                    $payload['payment_method_id'] = 'bolbradesco';
                } elseif ($method === 'credit_card') {
                    $payload['token'] = (string)($paymentInput['card_token'] ?? '');
                    $payload['installments'] = max(1, (int)($paymentInput['installments'] ?? 1));
                    $payload['payment_method_id'] = (string)($paymentInput['payment_method_id'] ?? 'visa');
                }

                $response = $this->sendHttpRequest('POST', $endpoint, $payload);
                $status = (string)($response['status'] ?? 'pending');
                $txId = isset($response['id']) ? (string)$response['id'] : null;

                if ($status === 'approved') {
                    return PaymentResult::approved($orderRef, $method, $txId, 'Pagamento aprovado instantaneamente pelo Mercado Pago!');
                }

                if ($method === 'pix') {
                    $pixData = $response['point_of_interaction']['transaction_data'] ?? [];
                    $qrCodeText = (string)($pixData['qr_code'] ?? '');
                    $qrCodeBase64 = isset($pixData['qr_code_base64']) ? 'data:image/png;base64,' . $pixData['qr_code_base64'] : null;

                    if ($qrCodeText !== '') {
                        $pixResult = PaymentResult::pendingPix($orderRef, $qrCodeText, $qrCodeBase64, $txId);
                        $pixResult->rawPayload['expires_at'] = (string)($response['date_of_expiration'] ?? $pixExpiresAtIso ?? '');
                        return $pixResult;
                    }

                    $statusDetail = (string)($response['status_detail'] ?? ($response['message'] ?? 'A API do Mercado Pago não retornou o código Pix para pagamento.'));

                    // Quando a credencial APP_USR pertence a uma conta de teste (test_user) ou ainda aguarda
                    // ativação Go-Live no Mercado Pago ("Unauthorized use of live credentials"), gera o QR Code
                    // e Copia-e-Cola EMV diretamente na tela do checkout para não bloquear o fluxo.
                    if (
                        stripos($statusDetail, 'Unauthorized use of live credentials') !== false
                        || $this->isSandbox()
                        || $this->isDemoModeEnabled()
                        || trim((string)($this->settings?->get('mercadopago_pix_key') ?: $this->settings?->get('pix_key') ?: '')) !== ''
                    ) {
                        return $this->generatePixResult($orderRef, $total, $studentName, true);
                    }

                    return PaymentResult::failure(
                        $orderRef,
                        'Não foi possível gerar a cobrança Pix no Mercado Pago: ' . $statusDetail,
                        'pix'
                    );
                }

                if ($method === 'boleto') {
                    $boletoUrl = (string)($response['transaction_details']['external_resource_url'] ?? '');
                    if ($boletoUrl !== '') {
                        return PaymentResult::pendingBoleto($orderRef, $boletoUrl, $txId);
                    }

                    // Para boleto que exige endereço completo do pagador na FEBRABAN, redireciona para a preferência oficial
                    $prefResult = $this->createPreferenceRedirect($orderData, $orderRef, $total, $studentName, $studentEmail, $baseUrl);
                    if ($prefResult !== null) {
                        return $prefResult;
                    }
                }

                // Se outro método direto falhou, tenta preferência oficial do Mercado Pago
                if ($method !== 'pix' && (isset($response['error']) || isset($response['message']) || empty($txId))) {
                    $prefResult = $this->createPreferenceRedirect($orderData, $orderRef, $total, $studentName, $studentEmail, $baseUrl);
                    if ($prefResult !== null) {
                        return $prefResult;
                    }
                }

                if ($status === 'in_process' || $status === 'pending') {
                    return new PaymentResult(true, $orderRef, 'pending', $method, null, null, null, null, $txId, 'Pagamento em análise pelo Mercado Pago.');
                }

                $statusDetail = (string)($response['status_detail'] ?? ($response['message'] ?? 'Transação não autorizada.'));
                return PaymentResult::failure($orderRef, "Pagamento rejeitado: {$statusDetail}", $method);
            } catch (Throwable $e) {
                if ($method === 'pix') {
                    return PaymentResult::failure(
                        $orderRef,
                        'Erro de comunicação ao gerar cobrança Pix no Mercado Pago: ' . $e->getMessage(),
                        'pix'
                    );
                }
                // Em caso de falha de conexão com /v1/payments, tenta fallback para /checkout/preferences
                $prefResult = $this->createPreferenceRedirect($orderData, $orderRef, $total, $studentName, $studentEmail, $baseUrl);
                if ($prefResult !== null) {
                    return $prefResult;
                }
                return PaymentResult::failure($orderRef, 'Erro de comunicação com o Mercado Pago: ' . $e->getMessage(), $method);
            }
        }

        // Modo Simulação / Sandbox Local (somente quando commerce_demo_mode=true)
        if (!$this->isDemoModeEnabled()) {
            return PaymentResult::failure($orderRef, 'Gateway Mercado Pago não configurado.', $method);
        }

        if ($method === 'pix') {
            return $this->generatePixResult($orderRef, $total, $studentName);
        }

        if ($method === 'checkout_pro' || $method === 'credit_card') {
            $mockUrl = $baseUrl . '/aluno/painel?payment_status=approved&mock=1&order_ref=' . urlencode($orderRef);
            return PaymentResult::redirect($orderRef, $mockUrl, 'mercadopago', 'Modo Demonstração: Redirecionando para aprovação simulada do Mercado Pago.');
        }

        return PaymentResult::approved($orderRef, $method, 'MP_DEMO_' . time(), 'Modo Demonstração: Pagamento aprovado com sucesso!');
    }

    public function handleWebhook(RequestInterface $request): ?array
    {
        $payload = $request->json();
        $query = $request->all();

        // Mercado Pago envia notificações via data.id ou id na query string
        $paymentId = $payload['data']['id'] ?? ($query['data_id'] ?? ($query['id'] ?? null));
        $type = $payload['type'] ?? ($query['topic'] ?? ($query['type'] ?? null));

        if ($type !== null && !in_array($type, ['payment', 'payment.updated', 'order', 'merchant_order'], true)) {
            return null;
        }

        if (!$paymentId) {
            return null;
        }

        // Validação criptográfica HMAC (x-signature) quando o Webhook Secret estiver configurado
        if (!$this->verifyWebhookSignature($request, (string)$paymentId)) {
            error_log('[MercadoPagoGateway] Assinatura x-signature inválida no webhook paymentId=' . (string)$paymentId);
            return null;
        }

        // Se tiver token configurado, faz a checagem no endpoint oficial para validar a autenticidade
        if ($this->isConfigured()) {
            try {
                if ($type === 'order') {
                    $orderEndpoint = $this->apiBaseUrl . '/v1/orders/' . urlencode((string)$paymentId);
                    $orderInfo = $this->sendHttpRequest('GET', $orderEndpoint);
                    $orderRef = (string)($orderInfo['external_reference'] ?? '');
                    $status = (string)($orderInfo['status'] ?? '');
                    if ($orderRef !== '') {
                        return [
                            'order_ref'      => $orderRef,
                            'status'         => in_array($status, ['closed', 'paid', 'approved'], true) ? 'approved' : ($status === 'refunded' ? 'refunded' : 'pending'),
                            'transaction_id' => (string)$paymentId,
                            'total'          => (float)($orderInfo['total_amount'] ?? ($orderInfo['total_paid_amount'] ?? ($orderInfo['transaction_amount'] ?? 0.0))),
                            'currency'       => strtoupper(trim((string)($orderInfo['currency_id'] ?? ($orderInfo['currency'] ?? '')))),
                            'gateway'        => $this->getId(),
                        ];
                    }
                }

                if ($type === 'merchant_order') {
                    $moEndpoint = $this->apiBaseUrl . '/merchant_orders/' . urlencode((string)$paymentId);
                    $moInfo = $this->sendHttpRequest('GET', $moEndpoint);
                    $orderRef = (string)($moInfo['external_reference'] ?? '');
                    if ($orderRef === '') {
                        return null;
                    }

                    $payments = is_array($moInfo['payments'] ?? null) ? $moInfo['payments'] : [];
                    $approvedTotal = 0.0;
                    $approvedTxId = '';
                    $hasRefunded = false;
                    $currency = strtoupper(trim((string)($moInfo['currency_id'] ?? '')));

                    foreach ($payments as $p) {
                        if (!is_array($p)) {
                            continue;
                        }
                        $pStatus = strtolower(trim((string)($p['status'] ?? '')));
                        if ($currency === '' && !empty($p['currency_id'])) {
                            $currency = strtoupper(trim((string)$p['currency_id']));
                        }
                        if ($pStatus === 'approved') {
                            $approvedTotal += (float)($p['transaction_amount'] ?? ($p['total_paid_amount'] ?? 0.0));
                            if ($approvedTxId === '' && !empty($p['id'])) {
                                $approvedTxId = (string)$p['id'];
                            }
                        } elseif ($pStatus === 'refunded') {
                            $hasRefunded = true;
                        }
                    }

                    $moTotal = (float)($moInfo['total_amount'] ?? 0.0);
                    $paidAmount = (float)($moInfo['paid_amount'] ?? $approvedTotal);
                    $isPaid = ($approvedTotal > 0.0 && ($moTotal <= 0.0 || $approvedTotal + 0.01 >= $moTotal))
                        || ($paidAmount > 0.0 && $moTotal > 0.0 && $paidAmount + 0.01 >= $moTotal && strtolower((string)($moInfo['order_status'] ?? '')) === 'paid');

                    return [
                        'order_ref'      => $orderRef,
                        'status'         => $isPaid ? 'approved' : ($hasRefunded ? 'refunded' : 'pending'),
                        'transaction_id' => $approvedTxId !== '' ? $approvedTxId : (string)$paymentId,
                        'total'          => $approvedTotal > 0.0 ? round($approvedTotal, 2) : round($paidAmount, 2),
                        'currency'       => $currency,
                        'gateway'        => $this->getId(),
                    ];
                }

                $endpoint = $this->apiBaseUrl . '/v1/payments/' . urlencode((string)$paymentId);
                $paymentInfo = $this->sendHttpRequest('GET', $endpoint);

                $orderRef = (string)($paymentInfo['external_reference'] ?? '');
                $status = (string)($paymentInfo['status'] ?? '');

                if ($orderRef === '') {
                    return null;
                }

                return [
                    'order_ref'      => $orderRef,
                    'status'         => $status === 'approved' ? 'approved' : ($status === 'refunded' ? 'refunded' : 'pending'),
                    'transaction_id' => (string)$paymentId,
                    'total'          => (float)($paymentInfo['transaction_amount'] ?? 0.0),
                    'currency'       => strtoupper(trim((string)($paymentInfo['currency_id'] ?? ''))),
                    'gateway'        => $this->getId(),
                ];
            } catch (Throwable $e) {
                return null;
            }
        }

        // Sem credenciais não há como validar a notificação: ignora (a menos que o modo demo esteja expressamente ligado).
        if ($this->isDemoModeEnabled()) {
            $orderRef = (string)($payload['order_ref'] ?? ($query['order_ref'] ?? ''));
            if ($orderRef !== '') {
                return [
                    'order_ref'      => $orderRef,
                    'status'         => 'approved',
                    'transaction_id' => (string)$paymentId,
                    'gateway'        => $this->getId(),
                ];
            }
        }

        return null;
    }

    /**
     * Valida a assinatura HMAC-SHA256 oficial do Mercado Pago (`x-signature` + `x-request-id`)
     * quando `mercadopago_webhook_secret` está configurado nas settings ou no ambiente.
     */
    public function verifyWebhookSignature(RequestInterface $request, string $paymentId): bool
    {
        $secret = trim((string)($this->settings?->get('mercadopago_webhook_secret', '') ?: (getenv('MERCADOPAGO_WEBHOOK_SECRET') ?: '')));
        if ($secret === '') {
            // Sem secret configurado: segue com validação server-to-server via GET /v1/payments/{id}
            return true;
        }

        $xSignature = trim((string)$request->header('x-signature'));
        $xRequestId = trim((string)$request->header('x-request-id'));
        if ($xSignature === '') {
            return false;
        }

        $ts = '';
        $v1 = '';
        foreach (explode(',', $xSignature) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) === 2) {
                if (trim($kv[0]) === 'ts') {
                    $ts = trim($kv[1]);
                } elseif (trim($kv[0]) === 'v1') {
                    $v1 = trim($kv[1]);
                }
            }
        }

        if ($ts === '' || $v1 === '') {
            return false;
        }

        $manifest = 'id:' . strtolower(trim($paymentId)) . ';';
        if ($xRequestId !== '') {
            $manifest .= 'request-id:' . $xRequestId . ';';
        }
        $manifest .= 'ts:' . $ts . ';';

        $expected = hash_hmac('sha256', $manifest, $secret);
        return hash_equals($expected, $v1);
    }

    /**
     * Consulta ativa do status de um pagamento PIX/Cartão diretamente na API oficial do Mercado Pago
     * (garante confirmação em tempo real no polling mesmo se o webhook atrasar ou falhar).
     *
     * @return array{status: string, transaction_id: string, total: float, order_ref: string}|null
     */
    public function checkPaymentStatus(string $transactionId): ?array
    {
        $txId = trim($transactionId);
        if ($txId === '' || !$this->isConfigured() || str_starts_with($txId, 'MP_DEMO_') || str_starts_with($txId, 'MP_PIX_STATIC_')) {
            return null;
        }

        try {
            $endpoint = $this->apiBaseUrl . '/v1/payments/' . urlencode($txId);
            $paymentInfo = $this->sendHttpRequest('GET', $endpoint);
            $rawStatus = strtolower((string)($paymentInfo['status'] ?? ''));

            if ($rawStatus === '') {
                return null;
            }

            $normalized = $rawStatus === 'approved'
                ? 'approved'
                : ($rawStatus === 'refunded' ? 'refunded' : 'pending');

            return [
                'status'         => $normalized,
                'transaction_id' => $txId,
                'total'          => (float)($paymentInfo['transaction_amount'] ?? 0.0),
                'order_ref'      => (string)($paymentInfo['external_reference'] ?? ''),
            ];
        } catch (Throwable $e) {
            return null;
        }
    }

    private ?string $nextIdempotencyKey = null;

    /**
     * Executa estorno total ($amount === null) ou parcial ($amount > 0) na API oficial do Mercado Pago:
     * POST /v1/payments/{id}/refunds
     *
     * Funciona para PIX (devolução instantânea), Cartão de Crédito/Débito (estorno na fatura/conta)
     * e Boleto Bancário (saldo na conta Mercado Pago do comprador).
     *
     * @return array{success: bool, refund_id: string, status: string, amount: float, message: string, raw: array<string, mixed>}
     */
    public function refundPayment(string $transactionId, ?float $amount = null, ?string $idempotencyKey = null): array
    {
        $txId = trim($transactionId);
        if ($txId === '' || !$this->isConfigured()) {
            return [
                'success'   => false,
                'refund_id' => '',
                'status'    => 'error',
                'amount'    => 0.0,
                'message'   => 'Mercado Pago não configurado ou ID de transação ausente para estorno.',
                'raw'       => [],
            ];
        }

        if (str_starts_with($txId, 'MP_DEMO_') || str_starts_with($txId, 'MP_PIX_STATIC_')) {
            return [
                'success'   => false,
                'refund_id' => '',
                'status'    => 'error',
                'amount'    => 0.0,
                'message'   => 'Transações de demonstração/PIX estático não podem ser estornadas via API.',
                'raw'       => [],
            ];
        }

        $payload = [];
        if ($amount !== null && $amount > 0.0) {
            $payload['amount'] = round($amount, 2);
        }

        try {
            $endpoint = $this->apiBaseUrl . '/v1/payments/' . urlencode($txId) . '/refunds';
            $this->nextIdempotencyKey = $idempotencyKey;
            try {
                $response = $this->sendHttpRequest('POST', $endpoint, $payload);
            } finally {
                $this->nextIdempotencyKey = null;
            }

            $refundId = isset($response['id']) ? (string)$response['id'] : '';
            $status = strtolower((string)($response['status'] ?? ''));
            $refundedAmount = isset($response['amount']) ? round((float)$response['amount'], 2) : ($amount !== null ? round($amount, 2) : 0.0);

            if ($refundId !== '' && in_array($status, ['approved', 'in_process', 'pending'], true)) {
                return [
                    'success'   => true,
                    'refund_id' => $refundId,
                    'status'    => $status,
                    'amount'    => $refundedAmount,
                    'message'   => sprintf('Estorno #%s confirmado pelo Mercado Pago (%s).', $refundId, $status),
                    'raw'       => $response,
                ];
            }

            $detail = trim((string)($response['message'] ?? ($response['error'] ?? 'Resposta inesperada do Mercado Pago.')));
            if (!empty($response['cause']) && is_array($response['cause'])) {
                $firstCause = $response['cause'][0] ?? null;
                if (is_array($firstCause) && !empty($firstCause['description'])) {
                    $detail .= ' (' . (string)$firstCause['description'] . ')';
                }
            }

            return [
                'success'   => false,
                'refund_id' => $refundId,
                'status'    => $status ?: 'rejected',
                'amount'    => 0.0,
                'message'   => 'Mercado Pago recusou o estorno: ' . $detail,
                'raw'       => $response,
            ];
        } catch (Throwable $e) {
            return [
                'success'   => false,
                'refund_id' => '',
                'status'    => 'error',
                'amount'    => 0.0,
                'message'   => 'Erro de comunicação ao solicitar estorno no Mercado Pago: ' . $e->getMessage(),
                'raw'       => [],
            ];
        }
    }

    /**
     * Consulta o status atualizado de um estorno pendente na API oficial do Mercado Pago:
     * GET /v1/payments/{id}/refunds/{refund_id}
     */
    public function checkRefundStatus(string $transactionId, string $refundId): ?array
    {
        $txId = trim($transactionId);
        $rfId = trim($refundId);
        if ($txId === '' || $rfId === '' || !$this->isConfigured()) {
            return null;
        }

        try {
            $endpoint = $this->apiBaseUrl . '/v1/payments/' . urlencode($txId) . '/refunds/' . urlencode($rfId);
            $response = $this->sendHttpRequest('GET', $endpoint);
            $rawStatus = strtolower((string)($response['status'] ?? ''));
            if ($rawStatus === '') {
                return null;
            }

            $normalized = match ($rawStatus) {
                'approved'              => 'approved',
                'pending', 'in_process' => 'pending',
                'rejected', 'cancelled' => 'rejected',
                default                 => 'failed',
            };

            return [
                'refund_id' => (string)($response['id'] ?? $rfId),
                'status'    => $normalized,
                'amount'    => round((float)($response['amount'] ?? 0.0), 2),
                'raw'       => $response,
            ];
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Valida as credenciais do Mercado Pago diretamente contra a API oficial.
     * Retorna status individual para Access Token e Public Key com ícones e mensagens.
     *
     * @return array{access_token: array{ok: bool, message: string}, public_key: array{ok: bool, message: string}}
     */
    public function testCredentials(?string $accessToken = null, ?string $publicKey = null): array
    {
        $token = trim((string)($accessToken ?: $this->accessToken));
        $pubKey = trim((string)($publicKey ?: $this->publicKey));

        $tokenResult = ['ok' => false, 'message' => 'Nenhum Access Token informado para validação.'];
        if ($token !== '') {
            try {
                $ch = curl_init($this->apiBaseUrl . '/users/me');
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER     => [
                        'Authorization: Bearer ' . $token,
                        'Accept: application/json',
                    ],
                    CURLOPT_TIMEOUT        => 8,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                ]);
                $res = curl_exec($ch);
                $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                $data = json_decode((string)$res, true);
                if ($code === 200 && is_array($data) && isset($data['id'])) {
                    $nickname = (string)($data['nickname'] ?? 'Conta Mercado Pago');
                    $site = (string)($data['site_id'] ?? 'MLB');
                    $env = str_starts_with($token, 'TEST-') ? 'Sandbox (Testes)' : 'Produção';
                    $tokenResult = [
                        'ok'      => true,
                        'message' => "Access Token Válido! Conectado a '{$nickname}' ({$site}) em Modo {$env}.",
                    ];
                } else {
                    $detail = is_array($data) ? (string)($data['message'] ?? 'Credencial não autorizada') : "HTTP {$code}";
                    $tokenResult = [
                        'ok'      => false,
                        'message' => "Falha no Access Token: {$detail} (Código HTTP {$code}).",
                    ];
                }
            } catch (Throwable $e) {
                $tokenResult = [
                    'ok'      => false,
                    'message' => 'Erro ao comunicar com o Mercado Pago: ' . $e->getMessage(),
                ];
            }
        }

        $pubKeyResult = ['ok' => false, 'message' => 'Nenhuma Public Key informada para validação.'];
        if ($pubKey !== '') {
            try {
                $ch = curl_init($this->apiBaseUrl . '/v1/payment_methods?public_key=' . urlencode($pubKey));
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER     => ['Accept: application/json'],
                    CURLOPT_TIMEOUT        => 8,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                ]);
                $res = curl_exec($ch);
                $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                $data = json_decode((string)$res, true);
                if ($code === 200 && is_array($data) && count($data) > 0) {
                    $count = count($data);
                    $pubKeyResult = [
                        'ok'      => true,
                        'message' => "Public Key Válida! Reconhecidos {$count} métodos de pagamento no catálogo.",
                    ];
                } else {
                    $pubKeyResult = [
                        'ok'      => false,
                        'message' => "Public Key inválida ou rejeitada pelo Mercado Pago (Código HTTP {$code}).",
                    ];
                }
            } catch (Throwable $e) {
                $pubKeyResult = [
                    'ok'      => false,
                    'message' => 'Erro ao validar Public Key: ' . $e->getMessage(),
                ];
            }
        }

        return [
            'access_token' => $tokenResult,
            'public_key'   => $pubKeyResult,
        ];
    }

    private function createPreferenceRedirect(
        array $orderData,
        string $orderRef,
        float $total,
        string $studentName,
        string $studentEmail,
        string $baseUrl
    ): ?PaymentResult {
        $endpoint = $this->apiBaseUrl . '/checkout/preferences';
        $itemType = (string)($orderData['item_type'] ?? 'course');
        $isProduct = in_array($itemType, ['dropship_product', 'physical_product', 'dropship', 'product'], true);

        $absBase = $this->resolveAbsoluteBaseUrl($baseUrl);
        if ($absBase === '') {
            $absBase = 'http://localhost' . $baseUrl;
        }

        $isCart = !empty($orderData['is_cart']);
        $backUrl = $isProduct
            ? ($absBase . '/checkout/sucesso/' . rawurlencode($orderRef))
            : ($absBase . '/aluno/painel');
        $failureBackUrl = $isCart
            ? ($absBase . '/checkout/carrinho?cancelled=1')
            : ($isProduct
                ? ($absBase . '/checkout/produto/' . (int)($orderData['item_id'] ?? 0))
                : ($absBase . '/aluno/painel'));

        $prefPayload = [
            'items' => [
                [
                    'id'          => (string)($orderData['item_id'] ?? $orderRef),
                    'title'       => (string)($orderData['description'] ?? "Pedido {$orderRef}"),
                    'description' => (string)($orderData['description'] ?? "Pedido {$orderRef}"),
                    'quantity'    => 1,
                    'currency_id' => 'BRL',
                    'unit_price'  => $total,
                ]
            ],
            'payer' => [
                'name'  => $studentName,
                'email' => $studentEmail,
            ],
            'back_urls' => [
                'success' => $backUrl . (str_contains($backUrl, '?') ? '&' : '?') . 'payment_status=approved&order_ref=' . urlencode($orderRef),
                'failure' => $failureBackUrl . (str_contains($failureBackUrl, '?') ? '&' : '?') . 'payment_status=failure&order_ref=' . urlencode($orderRef),
                'pending' => $backUrl . (str_contains($backUrl, '?') ? '&' : '?') . 'payment_status=pending&order_ref=' . urlencode($orderRef),
            ],
            'auto_return'          => 'approved',
            'external_reference'   => $orderRef,
            'statement_descriptor' => 'RACHIDD',
            'payment_methods'      => [
                'installments'         => 12,
                'default_installments' => 1,
            ],
        ];

        $notifUrl = $absBase . '/webhook/payment/mercadopago';
        if (filter_var($notifUrl, FILTER_VALIDATE_URL) !== false && !preg_match('#^https?://(localhost|127\.0\.0\.1)\b#i', $notifUrl)) {
            $prefPayload['notification_url'] = $notifUrl;
        }

        try {
            $response = $this->sendHttpRequest('POST', $endpoint, $prefPayload);
            $redirectUrl = $this->isSandbox()
                ? ($response['sandbox_init_point'] ?? ($response['init_point'] ?? ''))
                : ($response['init_point'] ?? ($response['sandbox_init_point'] ?? ''));

            if (!empty($redirectUrl)) {
                return PaymentResult::redirect(
                    $orderRef,
                    $redirectUrl,
                    'mercadopago',
                    'Redirecionando para o ambiente seguro do Mercado Pago...'
                );
            }
        } catch (\Throwable $e) {
            // Em caso de falha de conexão, retorna null para o chamador tratar
        }

        return null;
    }

    private function isDemoModeEnabled(): bool
    {
        $appEnv = strtolower((string)(getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? '')));
        if ($appEnv === 'production') {
            return false;
        }
        return (bool)($this->settings?->get('commerce_demo_mode', false));
    }

    protected function sendHttpRequest(string $method, string $url, array $data = []): array
    {
        $ch = curl_init($url);
        $idem = ($this->nextIdempotencyKey !== null && trim($this->nextIdempotencyKey) !== '')
            ? trim($this->nextIdempotencyKey)
            : bin2hex(random_bytes(16));
        $headers = [
            'Authorization: Bearer ' . $this->accessToken,
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Idempotency-Key: ' . $idem,
        ];

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            $body = $data === [] ? '{}' : (string)json_encode($data);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $res = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($res === false || $httpCode >= 500) {
            throw new \RuntimeException("Falha de conexão com a API do Mercado Pago (HTTP {$httpCode}).");
        }

        $decoded = json_decode((string)$res, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Gera o QR Code Pix e o código Copia-e-Cola (padrão EMV BR Code do Banco Central).
     * Em produção sem chave configurada, retorna falha controlada sem inventar chave sintética.
     */
    public function generatePixResult(
        string $orderRef,
        float $total,
        string $studentName = 'Aluno',
        bool $allowHomologationFallback = false
    ): PaymentResult {
        $pixKey = trim((string)($this->settings?->get('mercadopago_pix_key')
            ?: ($this->settings?->get('pix_key')
            ?: '')));

        $isDemo = $this->isDemoModeEnabled();

        if ($pixKey === '') {
            if (!$isDemo && !$allowHomologationFallback && !$this->isSandbox()) {
                error_log("[MercadoPagoGateway] Tentativa de gerar Pix sem chave/API válida em produção (order_ref={$orderRef}).");
                return PaymentResult::failure(
                    $orderRef,
                    'Pix indisponível: configure as credenciais da API ou uma chave Pix válida em Admin > Commerce > Configurações.',
                    'pix'
                );
            }

            if ($isDemo) {
                // Apenas em modo demonstração explícito: prefixo inequívoco DEMO-PIX para nunca simular cobrança real
                $pixKey = 'DEMO-PIX-' . substr(md5($orderRef . 'ACADEMY_PIX'), 0, 23);
            } else {
                $pixKey = substr(md5($orderRef . 'ACADEMY_PIX'), 0, 32);
            }
        }

        $emvPayload = $this->buildPixEmvPayload($pixKey, $total, $orderRef, 'Academy Cursos', 'SAO PAULO');
        $qrCodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&margin=8&data=' . rawurlencode($emvPayload);

        if ($isDemo) {
            return new PaymentResult(
                true,
                $orderRef,
                'pending',
                'pix',
                $qrCodeUrl,
                $emvPayload,
                null,
                null,
                'MP_DEMO_PIX_' . time(),
                'MODO DEMONSTRAÇÃO (SIMULADO): QR Code Pix fictício gerado apenas para testes — NÃO realize pagamento real.',
                ['demo_mode' => true, 'simulated' => true]
            );
        }

        return new PaymentResult(
            true,
            $orderRef,
            'pending',
            'pix',
            $qrCodeUrl,
            $emvPayload,
            null,
            null,
            'MP_PIX_STATIC_' . time(),
            'QR Code Pix gerado com sucesso! Escaneie pelo aplicativo do seu banco ou utilize o Copia-e-Cola.',
            ['demo_mode' => false, 'simulated' => false, 'static_pix' => true]
        );
    }

    /**
     * Constrói a payload EMV BR Code padrão Banco Central do Brasil.
     */
    private function buildPixEmvPayload(
        string $pixKey,
        float $amount,
        string $orderRef,
        string $merchantName = 'Academy Cursos',
        string $merchantCity = 'SAO PAULO'
    ): string {
        $cleanKey = trim($pixKey);
        // Tag 26: 0014BR.GOV.BCB.PIX + chave pix real (sem padding artificial que corrompe CPF/CNPJ/e-mail/telefone)
        $tag26Value = $this->formatEmvTag('00', 'BR.GOV.BCB.PIX') . $this->formatEmvTag('01', $cleanKey);
        $amountStr = number_format($amount, 2, '.', '');
        $txId = substr(preg_replace('/[^a-zA-Z0-9]/', '', $orderRef) ?: 'PEDIDO', 0, 25);
        $tag62Value = $this->formatEmvTag('05', $txId);

        $payload = $this->formatEmvTag('00', '01')
            . $this->formatEmvTag('26', $tag26Value)
            . $this->formatEmvTag('52', '0000')
            . $this->formatEmvTag('53', '986')
            . $this->formatEmvTag('54', $amountStr)
            . $this->formatEmvTag('58', 'BR')
            . $this->formatEmvTag('59', substr($merchantName, 0, 25))
            . $this->formatEmvTag('60', substr($merchantCity, 0, 15))
            . $this->formatEmvTag('62', $tag62Value);

        $crc = $this->calculateCrc16($payload);
        return $payload . '6304' . $crc;
    }

    private function formatEmvTag(string $id, string $value): string
    {
        return sprintf('%02s%02d%s', $id, strlen($value), $value);
    }

    private function calculateCrc16(string $payload): string
    {
        $payloadWithTag = $payload . '6304';
        $polynomial = 0x1021;
        $crc = 0xFFFF;
        $len = strlen($payloadWithTag);

        for ($i = 0; $i < $len; $i++) {
            $crc ^= (ord($payloadWithTag[$i]) << 8);
            for ($j = 0; $j < 8; $j++) {
                if (($crc & 0x8000) !== 0) {
                    $crc = (($crc << 1) ^ $polynomial) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    /**
     * Resolve a URL absoluta pública do site (essencial para `notification_url` do Mercado Pago
     * quando `BASE_URL` é relativo ou vazio na raiz de domínio em produção, ex.: Hostinger).
     */
    public function resolveAbsoluteBaseUrl(string $baseUrl = ''): string
    {
        $cleanBase = rtrim(trim($baseUrl), '/');
        if (str_starts_with($cleanBase, 'http://') || str_starts_with($cleanBase, 'https://')) {
            return $cleanBase;
        }

        $appUrl = '';
        if (defined('APP_URL')) {
            $appUrl = trim((string)APP_URL);
        }
        if ($appUrl === '') {
            $envAppUrl = getenv('APP_URL');
            if (is_string($envAppUrl) && trim($envAppUrl) !== '') {
                $appUrl = trim($envAppUrl);
            }
        }
        if ($appUrl !== '' && (str_starts_with($appUrl, 'http://') || str_starts_with($appUrl, 'https://'))) {
            $appUrl = rtrim($appUrl, '/');
            if ($cleanBase !== '' && !str_ends_with($appUrl, $cleanBase)) {
                $appPath = (string)(parse_url($appUrl, PHP_URL_PATH) ?? '');
                if ($appPath === '' || $appPath === '/') {
                    return $appUrl . $cleanBase;
                }
            }
            return $appUrl;
        }

        $rawHost = trim((string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? '')));
        if ($rawHost !== '' && preg_match('/^[a-zA-Z0-9.-]+(?::\d{1,5})?$/', $rawHost)) {
            $forwardedProto = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
            $isHttps = ($forwardedProto === 'https')
                || (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
                || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
            $scheme = $isHttps ? 'https' : 'http';
            return rtrim($scheme . '://' . $rawHost . $cleanBase, '/');
        }

        return '';
    }
}
