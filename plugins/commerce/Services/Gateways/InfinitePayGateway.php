<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Services\Gateways;

use DomainSystem\Core\Contracts\RequestInterface;
use DomainSystem\Plugins\commerce\Contracts\CommerceSettingsInterface;
use DomainSystem\Plugins\commerce\Contracts\PaymentGatewayInterface;
use DomainSystem\Plugins\commerce\DTO\PaymentResult;
use Throwable;

/**
 * Driver de Integração com a InfinitePay (Checkout Integrado Oficial: PIX Taxa Zero e Cartão até 12x).
 * Compatível com SOLID / DIP e testável sem chamadas externas via transporte HTTP injetável.
 *
 * Documentação oficial: https://api.checkout.infinitepay.io/links e /payment_check
 */
class InfinitePayGateway implements PaymentGatewayInterface
{
    private const API_BASE_URL = 'https://api.checkout.infinitepay.io';

    private string $handle;
    private ?string $apiKey;
    private ?CommerceSettingsInterface $settings;
    /** @var callable|null */
    private $httpClient;

    /**
     * @param callable|null $httpClient Assinatura: fn(string $url, array $headers, array $payload): array{status: int, body: string, error: ?string}
     */
    public function __construct(
        ?string $handle = null,
        ?string $apiKey = null,
        ?CommerceSettingsInterface $settings = null,
        ?callable $httpClient = null
    ) {
        $this->settings = $settings;
        $this->httpClient = $httpClient;

        $rawHandle = $handle
            ?: ($this->settings?->get('infinitepay_handle')
                ?: (getenv('INFINITEPAY_HANDLE') ?: ''));
        $this->handle = ltrim(trim((string)$rawHandle), '$');

        $rawKey = $apiKey
            ?: ($this->settings?->get('infinitepay_api_key')
                ?: (getenv('INFINITEPAY_API_KEY') ?: null));
        $trimmedKey = trim((string)($rawKey ?? ''));
        $this->apiKey = $trimmedKey !== '' ? $trimmedKey : null;
    }

    public function getId(): string
    {
        return 'infinitepay';
    }

    public function getTitle(): string
    {
        return 'InfinitePay (PIX Taxa Zero & Cartão de Crédito até 12x)';
    }

    public function isConfigured(): bool
    {
        return $this->handle !== '';
    }

    public function getHandle(): string
    {
        return $this->handle;
    }

    public function processPayment(array $orderData, array $paymentInput): PaymentResult
    {
        $orderRef = (string)($orderData['order_ref'] ?? ('ORD_' . uniqid('', true)));
        $total = round((float)($orderData['total'] ?? 0.0), 2);
        $method = (string)($paymentInput['method'] ?? 'checkout_link');

        if ($total <= 0.0) {
            return PaymentResult::failure($orderRef, 'Valor do pedido inválido para cobrança na InfinitePay.', $method);
        }

        if (!$this->isConfigured()) {
            return PaymentResult::failure(
                $orderRef,
                'InfinitePay não configurada. Informe sua InfiniteTag (handle) nas configurações do DomainCommerce.',
                $method
            );
        }

        $itemsPayload = $this->buildItemsInCents($orderData, $total);
        $redirectUrl = $this->resolveAbsoluteUrl('/checkout/infinitepay/success?order_ref=' . urlencode($orderRef));
        $webhookUrl = $this->resolveAbsoluteUrl('/webhook/payment/infinitepay');

        $payload = [
            'handle'       => $this->handle,
            'order_nsu'    => $orderRef,
            'items'        => $itemsPayload,
            'redirect_url' => $redirectUrl,
            'webhook_url'  => $webhookUrl,
        ];

        $customerName = trim((string)($orderData['payer_name'] ?? $orderData['student_name'] ?? ''));
        $customerEmail = trim((string)($orderData['payer_email'] ?? $orderData['student_email'] ?? ''));
        $customerPhone = preg_replace('/\D/', '', (string)($orderData['customer_phone'] ?? $orderData['payer_phone'] ?? '')) ?? '';
        $customer = [];
        if ($customerName !== '') {
            $customer['name'] = $customerName;
        }
        if ($customerEmail !== '' && filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
            $customer['email'] = $customerEmail;
        }
        if (strlen($customerPhone) >= 10) {
            $customer['phone_number'] = str_starts_with($customerPhone, '55')
                ? '+' . $customerPhone
                : '+55' . $customerPhone;
        }
        if ($customer !== []) {
            $payload['customer'] = $customer;
        }

        // Recursos avançados habilitados quando API Key está configurada
        if ($this->apiKey !== null) {
            $payload['single_payment'] = true;
            $payload['payment_methods_enabled'] = ['pix', 'credit_card'];
            $payload['webhook'] = [
                'url'    => $webhookUrl,
                'events' => ['paid', 'canceled', 'refunded'],
            ];
        }

        try {
            $res = $this->postJson(self::API_BASE_URL . '/links', $payload);
            $decoded = json_decode($res['body'], true);

            if ($res['status'] >= 200 && $res['status'] < 300 && is_array($decoded)) {
                $checkoutUrl = (string)($decoded['url'] ?? $decoded['checkout_url'] ?? $decoded['link'] ?? '');
                if ($checkoutUrl !== '') {
                    $txId = (string)($decoded['slug'] ?? $decoded['invoice_slug'] ?? $decoded['id'] ?? $orderRef);
                    $result = PaymentResult::redirect(
                        orderRef: $orderRef,
                        redirectUrl: $checkoutUrl,
                        paymentMethod: 'checkout_link',
                        message: 'Redirecionando para o checkout seguro da InfinitePay...'
                    );
                    $result->transactionId = $txId;
                    $result->rawPayload = $decoded;
                    return $result;
                }
            }

            $errMsg = is_array($decoded)
                ? (string)($decoded['message'] ?? $decoded['error'] ?? 'Resposta inválida da InfinitePay.')
                : ($res['error'] ?: ('HTTP ' . $res['status'] . ' ao criar link na InfinitePay.'));

            return PaymentResult::failure($orderRef, 'InfinitePay: ' . $errMsg, $method);
        } catch (Throwable $e) {
            return PaymentResult::failure($orderRef, 'Erro ao comunicar com InfinitePay: ' . $e->getMessage(), $method);
        }
    }

    /**
     * Consulta ativa de confirmação na API oficial (`POST /payment_check`).
     * Regra de segurança: só retorna `status => 'approved'` quando `paid === true`.
     *
     * @return array<string, mixed>|null
     */
    public function checkPaymentStatus(
        string $orderRef,
        ?string $transactionNsu = null,
        ?string $slug = null
    ): ?array {
        if (!$this->isConfigured() || trim($orderRef) === '') {
            return null;
        }

        $payload = [
            'handle'    => $this->handle,
            'order_nsu' => trim($orderRef),
        ];
        if ($transactionNsu !== null && trim($transactionNsu) !== '') {
            $payload['transaction_nsu'] = trim($transactionNsu);
        }
        if ($slug !== null && trim($slug) !== '') {
            $payload['slug'] = trim($slug);
        }

        try {
            $res = $this->postJson(self::API_BASE_URL . '/payment_check', $payload);
            if ($res['status'] < 200 || $res['status'] >= 300) {
                return null;
            }
            $data = json_decode($res['body'], true);
            if (!is_array($data)) {
                return null;
            }

            $isPaid = !empty($data['paid']) && $data['paid'] === true;
            $rawAmount = $data['paid_amount'] ?? $data['amount'] ?? null;
            $totalReais = is_numeric($rawAmount) ? round(((float)$rawAmount) / 100, 2) : 0.0;
            $txId = (string)($data['transaction_nsu'] ?? $data['slug'] ?? $transactionNsu ?? $orderRef);

            if ($isPaid) {
                return [
                    'status'         => 'approved',
                    'order_ref'      => (string)($data['order_nsu'] ?? $orderRef),
                    'transaction_id' => $txId,
                    'total'          => $totalReais,
                    'capture_method' => (string)($data['capture_method'] ?? 'infinitepay'),
                    'installments'   => (int)($data['installments'] ?? 1),
                    'raw'            => $data,
                ];
            }

            return [
                'status'         => 'pending',
                'order_ref'      => (string)($data['order_nsu'] ?? $orderRef),
                'transaction_id' => $txId,
                'total'          => $totalReais,
                'raw'            => $data,
            ];
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Recebe webhook da InfinitePay e confirma ativamente via `payment_check` antes de aprovar.
     *
     * @return array<string, mixed>|null
     */
    public function handleWebhook(RequestInterface $request): ?array
    {
        if (!$this->isConfigured()) {
            return null;
        }

        $body = $request->all();
        if (empty($body) && method_exists($request, 'getRawBody')) {
            $decoded = json_decode((string)$request->getRawBody(), true);
            if (is_array($decoded)) {
                $body = $decoded;
            }
        }
        if (!is_array($body) || $body === []) {
            return null;
        }

        $orderRef = trim((string)($body['order_nsu'] ?? ($body['data']['order_nsu'] ?? '')));
        if ($orderRef === '') {
            return null;
        }

        $event = strtolower(trim((string)($body['event'] ?? $body['status'] ?? ($body['data']['status'] ?? ''))));
        $transactionNsu = trim((string)($body['transaction_nsu'] ?? ($body['data']['transaction_nsu'] ?? '')));
        $slug = trim((string)($body['invoice_slug'] ?? $body['slug'] ?? ($body['data']['invoice_slug'] ?? '')));

        if (in_array($event, ['refunded', 'chargeback'], true)) {
            return [
                'order_ref'      => $orderRef,
                'status'         => 'refunded',
                'transaction_id' => $transactionNsu !== '' ? $transactionNsu : $orderRef,
                'gateway'        => 'infinitepay',
            ];
        }

        if (in_array($event, ['canceled', 'cancelled'], true)) {
            return [
                'order_ref'      => $orderRef,
                'status'         => 'cancelled',
                'transaction_id' => $transactionNsu !== '' ? $transactionNsu : $orderRef,
                'gateway'        => 'infinitepay',
            ];
        }

        // Regra de ouro: webhook é apenas gatilho — confirma estritamente na API payment_check
        $verified = $this->checkPaymentStatus(
            $orderRef,
            $transactionNsu !== '' ? $transactionNsu : null,
            $slug !== '' ? $slug : null
        );
        if (is_array($verified) && ($verified['status'] ?? '') === 'approved') {
            return [
                'order_ref'      => $orderRef,
                'status'         => 'approved',
                'transaction_id' => (string)($verified['transaction_id'] ?? $orderRef),
                'total'          => (float)($verified['total'] ?? 0.0),
                'gateway'        => 'infinitepay',
            ];
        }

        return null;
    }

    /**
     * Testa conectividade e credenciais da InfinitePay para o painel administrativo.
     *
     * @return array{ok: bool, message: string, http_status?: int}
     */
    public function testCredentials(): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'message' => 'Informe sua InfiniteTag (handle) sem o símbolo $.'];
        }
        if (!preg_match('/^[a-zA-Z0-9._-]{2,64}$/', $this->handle)) {
            return ['ok' => false, 'message' => 'InfiniteTag (handle) contém caracteres inválidos. Use apenas letras, números, ponto, hífen ou underline.'];
        }

        $res = $this->postJson(self::API_BASE_URL . '/payment_check', [
            'handle'    => $this->handle,
            'order_nsu' => 'HEALTHCHECK_' . date('YmdHis'),
        ]);

        if ($res['status'] === 401 || $res['status'] === 403) {
            return [
                'ok'          => false,
                'http_status' => $res['status'],
                'message'     => 'API Key rejeitada pela InfinitePay (HTTP ' . $res['status'] . '). Verifique a chave inchk_ informada.',
            ];
        }

        if ($res['status'] >= 200 && $res['status'] < 500 && $res['error'] === null) {
            return [
                'ok'          => true,
                'http_status' => $res['status'],
                'message'     => sprintf(
                    'Conexão com InfinitePay verificada para @$%s%s.',
                    $this->handle,
                    $this->apiKey !== null ? ' (com API Key autenticada)' : ' (modo handle público)'
                ),
            ];
        }

        return [
            'ok'          => false,
            'http_status' => $res['status'],
            'message'     => 'Não foi possível comunicar com a API da InfinitePay: ' . ($res['error'] ?: ('HTTP ' . $res['status'])),
        ];
    }

    /**
     * Monta o array de itens em centavos garantindo soma exata igual ao total do pedido.
     *
     * @param array<string, mixed> $orderData
     * @return list<array{description: string, price: int, quantity: int}>
     */
    private function buildItemsInCents(array $orderData, float $total): array
    {
        $totalCents = (int)round($total * 100);
        $rawItems = is_array($orderData['items'] ?? null) ? $orderData['items'] : [];
        $built = [];
        $sumCents = 0;

        foreach ($rawItems as $it) {
            if (!is_array($it)) {
                continue;
            }
            $qty = max(1, (int)($it['quantity'] ?? 1));
            $unitCents = (int)round(((float)($it['unit_price'] ?? 0.0)) * 100);
            if ($unitCents <= 0) {
                continue;
            }
            $title = trim((string)($it['title'] ?? 'Produto'));
            if (!empty($it['sku'])) {
                $title .= ' (' . trim((string)$it['sku']) . ')';
            }
            $built[] = [
                'description' => mb_substr($title, 0, 120, 'UTF-8'),
                'price'       => $unitCents,
                'quantity'    => $qty,
            ];
            $sumCents += ($unitCents * $qty);
        }

        if ($built === []) {
            $desc = trim((string)($orderData['description'] ?? 'Pedido na Loja'));
            return [[
                'description' => mb_substr($desc !== '' ? $desc : 'Pedido na Loja', 0, 120, 'UTF-8'),
                'price'       => max(1, $totalCents),
                'quantity'    => 1,
            ]];
        }

        $diff = $totalCents - $sumCents;
        if ($diff > 0) {
            $built[] = [
                'description' => 'Frete e Envio',
                'price'       => $diff,
                'quantity'    => 1,
            ];
        } elseif ($diff < 0) {
            // Caso haja desconto global no pedido, envia item consolidado no valor exato do total
            $desc = trim((string)($orderData['description'] ?? 'Pedido na Loja'));
            return [[
                'description' => mb_substr($desc !== '' ? $desc : 'Pedido na Loja', 0, 120, 'UTF-8'),
                'price'       => max(1, $totalCents),
                'quantity'    => 1,
            ]];
        }

        return $built;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{status: int, body: string, error: ?string}
     */
    private function postJson(string $url, array $payload): array
    {
        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
        ];
        if ($this->apiKey !== null) {
            $headers[] = 'X-Api-Key: ' . $this->apiKey;
        }

        if ($this->httpClient !== null) {
            /** @var array{status: int, body: string, error: ?string} $res */
            $res = ($this->httpClient)($url, $headers, $payload);
            return [
                'status' => (int)($res['status'] ?? 0),
                'body'   => (string)($res['body'] ?? ''),
                'error'  => isset($res['error']) && $res['error'] !== '' ? (string)$res['error'] : null,
            ];
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return ['status' => 0, 'body' => '', 'error' => 'Falha ao inicializar cURL'];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        return [
            'status' => $status,
            'body'   => is_string($body) ? $body : '',
            'error'  => $err !== '' ? $err : null,
        ];
    }

    private function resolveAbsoluteUrl(string $path): string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        if (str_starts_with($baseUrl, 'http://') || str_starts_with($baseUrl, 'https://')) {
            return rtrim($baseUrl, '/') . '/' . ltrim($path, '/');
        }

        if (defined('APP_URL') && (str_starts_with(APP_URL, 'http://') || str_starts_with(APP_URL, 'https://'))) {
            return rtrim(APP_URL, '/') . $baseUrl . '/' . ltrim($path, '/');
        }

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $rawHost = (string)($_SERVER['SERVER_NAME'] ?? ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $host = preg_match('/^[a-zA-Z0-9.-]+(?::\d{1,5})?$/', $rawHost) ? $rawHost : 'localhost';

        return $scheme . '://' . $host . $baseUrl . '/' . ltrim($path, '/');
    }
}
