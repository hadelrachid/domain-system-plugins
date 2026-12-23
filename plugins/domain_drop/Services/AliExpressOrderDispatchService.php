<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Contracts\AliExpressOrderCreatorInterface;
use DomainSystem\Plugins\domain_drop\Contracts\AliExpressOrderDispatchServiceInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipOrderRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductFulfillmentPolicyInterface;
use DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface;
use Throwable;

/**
 * Serviço especializado no despacho controlado de pedidos pagos para o AliExpress
 * via API oficial `aliexpress.ds.order.create` com suporte a Auto Pay (`try_to_pay`).
 *
 * Regras de segurança:
 * - Reserva atomicamente o pedido (`paid` -> `dispatching`) antes de chamar a API (impede duplicidade concorrente).
 * - Em falha de rede/timeout, marca como `dispatch_unknown` para conferência manual no AliExpress.
 * - Exige `aliexpress_product_id`, endereço de entrega e CPF (para destino BR).
 * - Persiste imediatamente o `aliexpress_order_id` retornado para travar reenvios.
 */
final class AliExpressOrderDispatchService implements AliExpressOrderDispatchServiceInterface
{
    /** @var array<string, string> */
    private const BR_STATES = [
        'AC' => 'Acre',
        'AL' => 'Alagoas',
        'AP' => 'Amapa',
        'AM' => 'Amazonas',
        'BA' => 'Bahia',
        'CE' => 'Ceara',
        'DF' => 'Distrito Federal',
        'ES' => 'Espirito Santo',
        'GO' => 'Goias',
        'MA' => 'Maranhao',
        'MT' => 'Mato Grosso',
        'MS' => 'Mato Grosso do Sul',
        'MG' => 'Minas Gerais',
        'PA' => 'Para',
        'PB' => 'Paraiba',
        'PR' => 'Parana',
        'PE' => 'Pernambuco',
        'PI' => 'Piaui',
        'RJ' => 'Rio de Janeiro',
        'RN' => 'Rio Grande do Norte',
        'RS' => 'Rio Grande do Sul',
        'RO' => 'Rondonia',
        'RR' => 'Roraima',
        'SC' => 'Santa Catarina',
        'SP' => 'Sao Paulo',
        'SE' => 'Sergipe',
        'TO' => 'Tocantins',
    ];

    private readonly ProductFulfillmentPolicyInterface $policy;

    public function __construct(
        private readonly AliExpressApiClientInterface $apiClient,
        private readonly DropshipOrderRepositoryInterface $orderRepo,
        private readonly ?DropshipCatalogRepositoryInterface $catalogRepo = null,
        private readonly ?TrackingContainerInterface $trackingContainer = null,
        ?ProductFulfillmentPolicyInterface $policy = null,
        private readonly ?DropshipCustomerNotificationService $notificationService = null
    ) {
        $this->policy = $policy ?? new ProductFulfillmentPolicy();
    }

    /**
     * Despacha um pedido local pago para o AliExpress com Auto Pay opcional.
     *
     * @return array{
     *   success: bool,
     *   message: string,
     *   aliexpress_order_id?: string,
     *   order_list?: array<int, string>,
     *   error_code?: string
     * }
     */
    private const COUNTRY_PHONE_CODES = [
        'BR' => '+55',
        'ES' => '+34',
        'GB' => '+44',
        'US' => '+1',
        'CA' => '+1',
        'PT' => '+351',
        'FR' => '+33',
        'DE' => '+49',
        'IT' => '+39',
        'MX' => '+52',
        'AR' => '+54',
    ];

    public function dispatchOrder(string $orderRef, bool $tryToPay = true, ?string $payCurrency = null): array
    {
        $orderRef = trim($orderRef);
        if ($orderRef === '') {
            return ['success' => false, 'message' => 'Referência do pedido não informada.'];
        }

        $order = $this->orderRepo->findByOrderRef($orderRef);
        if (!is_array($order)) {
            return ['success' => false, 'message' => "Pedido {$orderRef} não encontrado no DomainDrop."];
        }

        $existingAeId = trim((string)($order['aliexpress_order_id'] ?? ''));
        if ($existingAeId !== '') {
            return [
                'success'             => false,
                'message'             => "Este pedido já foi enviado ao AliExpress anteriormente (ID: {$existingAeId}). Envio duplicado bloqueado.",
                'aliexpress_order_id' => $existingAeId,
            ];
        }

        $status = strtolower(trim((string)($order['status'] ?? '')));
        if ($status !== 'paid') {
            return [
                'success' => false,
                'message' => "Apenas pedidos com status 'paid' podem ser despachados via API (status atual: {$status}).",
            ];
        }

        $rawAeProductId = trim((string)($order['aliexpress_product_id'] ?? ''));
        if (!$this->policy->allowsAliExpressDispatchByExternalId($rawAeProductId)) {
            $origin = $this->policy->classifyByExternalId($rawAeProductId);
            if ($origin === ProductFulfillmentPolicyInterface::ORIGIN_OWN_INVENTORY) {
                return [
                    'success' => false,
                    'message' => 'Este pedido é de Estoque Próprio (OWN_*). Despacho na API AliExpress bloqueado — realize o envio nacional (Correios/Transportadora) e informe o código de rastreio no pedido.',
                ];
            }
            return [
                'success' => false,
                'message' => 'ID numérico do produto no AliExpress ausente ou não elegível para despacho via API neste pedido.',
            ];
        }

        $aeProductId = preg_replace('/\D/', '', $rawAeProductId) ?: '';

        $shipAddr = $this->normalizeShippingAddress($order['shipping_address'] ?? []);
        $country = $this->resolveOrderCountry($order, $shipAddr);
        $validationError = $this->validateShippingAddress($order, $shipAddr, $country);
        if ($validationError !== null) {
            return ['success' => false, 'message' => $validationError];
        }

        $resolvedPayCurrency = ($payCurrency !== null && trim($payCurrency) !== '')
            ? strtoupper(trim($payCurrency))
            : \DomainSystem\Plugins\domain_drop\Helpers\StoreRegionResolver::resolveStoreCurrency($this->apiClient);

        $logisticsAddress = $this->buildLogisticsAddress($order, $shipAddr);
        $productItems = $this->buildProductItems($order, $aeProductId);

        if (!$this->orderRepo->claimForDispatch($orderRef)) {
            return [
                'success' => false,
                'message' => "Pedido {$orderRef} já está em despacho ou já foi enviado ao AliExpress. Duplicidade bloqueada.",
            ];
        }

        $birthday = $this->extractAliExpressBirthday($order, $shipAddr);

        try {
            if ($this->apiClient instanceof AliExpressOrderCreatorInterface) {
                $addressForCreator = $logisticsAddress;
                if ($birthday !== null) {
                    $addressForCreator['_trade_birthday'] = $birthday;
                }
                $response = $this->apiClient->createDropshipOrder($addressForCreator, $productItems, $tryToPay, $resolvedPayCurrency);
            } else {
                $extendPayload = [
                    'payment' => [
                        'pay_currency' => $resolvedPayCurrency,
                        'try_to_pay'   => $tryToPay ? 'true' : 'false',
                    ],
                ];
                if ($birthday !== null) {
                    $extendPayload['trade_extra_param'] = ['birthday' => $birthday];
                }
                $raw = $this->apiClient->execute('aliexpress.ds.order.create', [
                    'param_place_order_request4_open_api_d_t_o' => json_encode([
                        'logistics_address' => $logisticsAddress,
                        'product_items'     => $productItems,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'ds_extend_request' => json_encode($extendPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
                $response = $raw['aliexpress_ds_order_create_response'] ?? $raw;
            }
        } catch (Throwable $e) {
            // Diferencia recusa formal da API (token expirado / assinatura / parâmetro inválido — seguro liberar para 'paid')
            // de falha incerta de rede/timeout/HTTP 5xx (onde o AliExpress pode já ter criado/cobrado o pedido -> 'dispatch_unknown').
            if ($this->isDefinitePreOrderApiRejection($e)) {
                $this->orderRepo->releaseDispatchClaim($orderRef, 'paid');
                return [
                    'success' => false,
                    'message' => 'AliExpress rejeitou a requisição antes de criar o pedido (seguro tentar novamente após corrigir): ' . $e->getMessage(),
                ];
            }

            $this->orderRepo->releaseDispatchClaim($orderRef, 'dispatch_unknown');
            return [
                'success'                      => false,
                'supplier_status'              => 'dispatch_unknown',
                'requires_manual_intervention' => true,
                'message'                      => 'Falha de comunicação com a API AliExpress (status marcado como dispatch_unknown). Confira no painel do AliExpress antes de tentar novamente: ' . $e->getMessage(),
            ];
        }

        if ($response === []) {
            // Resposta vazia sem recusa explícita da API pode indicar queda/timeout: trava como dispatch_unknown
            $this->orderRepo->releaseDispatchClaim($orderRef, 'dispatch_unknown');
            $lastErr = $this->apiClient->getLastError() ?: 'Resposta vazia/timeout da API AliExpress.';
            return [
                'success'                      => false,
                'supplier_status'              => 'dispatch_unknown',
                'requires_manual_intervention' => true,
                'message'                      => "Falha incerta na API AliExpress (status marcado como dispatch_unknown para evitar duplicidade): {$lastErr}",
            ];
        }

        $result = is_array($response['result'] ?? null) ? $response['result'] : $response;
        $isSuccess = filter_var($result['is_success'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $orderList = $this->extractOrderList($result);

        if (!$isSuccess || empty($orderList)) {
            $errCode = (string)($result['error_code'] ?? ($response['error_response']['code'] ?? 'UNKNOWN'));
            $errMsg = (string)($result['error_msg'] ?? ($response['error_response']['msg'] ?? ($this->apiClient->getLastError() ?: 'Erro desconhecido ao criar pedido no AliExpress.')));

            $isStockRejection = (bool)preg_match(
                '/INVENTORY_HOLD_ERROR|OUT_OF_STOCK|INSUFFICIENT_STOCK|SKU_NOT_EXIST|ITEM_NOT_FOUND|PRODUCT_OFFLINE|NO_INVENTORY|STOCK/i',
                $errCode . ' ' . $errMsg
            );

            if ($isStockRejection) {
                // Conflito de estoque após pagamento aprovado (ex.: corrida na última unidade):
                // move para estado explícito `stock_conflict` para intervenção (reembolso ou substituição autorizada) sem retry infinito.
                $this->orderRepo->releaseDispatchClaim($orderRef, 'stock_conflict');
                if (method_exists($this->orderRepo, 'updateOrderDossier')) {
                    try {
                        $existingDossier = is_array($order['fulfillment_dossier'] ?? null)
                            ? $order['fulfillment_dossier']
                            : (is_string($order['fulfillment_dossier'] ?? null) ? (json_decode($order['fulfillment_dossier'], true) ?: []) : []);
                        $existingDossier['stock_conflict'] = [
                            'error_code'      => $errCode,
                            'error_msg'       => $errMsg,
                            'action_required' => 'refund_or_customer_replacement',
                            'detected_at'     => gmdate('c'),
                        ];
                        $this->orderRepo->updateOrderDossier($orderRef, ['fulfillment_dossier' => $existingDossier]);
                    } catch (Throwable) {
                    }
                }
                return [
                    'success'                      => false,
                    'supplier_status'              => 'stock_conflict',
                    'stock_conflict'               => true,
                    'requires_manual_intervention' => true,
                    'message'                      => "Conflito de estoque no fornecedor ({$errCode}): {$errMsg}. Pedido movido para intervenção (reembolso ou substituição autorizada pelo cliente).",
                    'error_code'                   => $errCode,
                ];
            }

            // Recusa explícita não-estoque da API AliExpress: seguro liberar a trava para permitir correção e nova tentativa.
            $this->orderRepo->releaseDispatchClaim($orderRef, 'paid');
            $friendlyMessage = "AliExpress recusou o pedido ({$errCode}): {$errMsg}";
            if (stripos($errCode, 'CPF_BIRTHDAY_NO_MATCH') !== false || stripos($errCode, 'DELIVERY_ADDRESS_CPF') !== false) {
                $friendlyMessage .= ' — Verifique se o Nome Completo está idêntico ao cadastro do CPF na Receita Federal (sem abreviações) usando o botão "Editar Nome / CPF / Endereço" e confira também a data de nascimento na sua conta AliExpress.';
            }
            return [
                'success'    => false,
                'message'    => $friendlyMessage,
                'error_code' => $errCode,
            ];
        }

        $primaryAeOrderId = $orderList[0];
        $marked = $this->orderRepo->markDispatched(
            $orderRef,
            $primaryAeOrderId,
            !empty($order['tracking_code']) ? (string)$order['tracking_code'] : null
        );

        if (!$marked) {
            error_log("[AliExpressOrderDispatchService] CRÍTICO: markDispatched() falhou para {$orderRef} após criar pedido #{$primaryAeOrderId} no AliExpress.");
            // Transita explicitamente de 'dispatching' para 'dispatch_unknown' para nunca deixar o pedido preso em 'dispatching'
            try {
                $this->orderRepo->releaseDispatchClaim($orderRef, 'dispatch_unknown');
            } catch (Throwable $relErr) {
                error_log("[AliExpressOrderDispatchService] Falha ao marcar dispatch_unknown para {$orderRef}: " . $relErr->getMessage());
            }
            return [
                'success'                        => false,
                'message'                        => "CRÍTICO: Pedido criado no AliExpress (#{$primaryAeOrderId}), mas falhou ao vincular no banco local. Status movido para dispatch_unknown para reconciliação segura sem reenviar.",
                'aliexpress_order_id'            => $primaryAeOrderId,
                'order_list'                     => $orderList,
                'supplier_status'                => \DomainSystem\Plugins\domain_drop\Contracts\SupplierOrderStatus::DISPATCH_UNKNOWN->value,
                'requires_manual_reconciliation' => true,
            ];
        }

        // Registra automaticamente na Esteira (Container) de Rastreios com o ID do pedido retornado pelo vendedor/AliExpress
        if ($this->trackingContainer !== null) {
            try {
                $this->trackingContainer->enqueueShipment([
                    'order_ref'         => $orderRef,
                    'customer_email'    => (string)($order['customer_email'] ?? ''),
                    'seller_name'       => (string)($order['seller_name'] ?? 'Fornecedor AliExpress'),
                    'product_title'     => (string)($order['product_title'] ?? ''),
                    'provider'          => 'aliexpress_cainiao',
                    'provider_order_id' => $primaryAeOrderId,
                    'tracking_code'     => (string)($order['tracking_code'] ?? ''),
                ]);
            } catch (Throwable $e) {
                error_log("[AliExpressOrderDispatchService] Falha ao enfileirar rastreio de {$orderRef}: " . $e->getMessage());
            }
        }

        $payUrl = 'https://www.aliexpress.com/p/order/detail.html?orderId=' . urlencode($primaryAeOrderId);
        $remoteOrderStatus = strtoupper(trim((string)($result['order_status'] ?? '')));
        $resultErrCode = strtoupper(trim((string)($result['error_code'] ?? '')));
        $payStatusRaw = strtoupper(trim((string)($result['pay_status'] ?? '')));
        $confirmedRemoteStatuses = ['WAIT_SELLER_SEND_GOODS', 'SELLER_PART_SEND_GOODS', 'WAIT_BUYER_ACCEPT_GOODS', 'FINISH', 'FUND_PROCESSING'];
        $warningRemoteStatuses = ['WAIT_BUYER_PAY', 'IN_ISSUE', 'RISK_CONTROL', 'CLOSED'];

        $supplierStatus = \DomainSystem\Plugins\domain_drop\Contracts\SupplierOrderStatus::PAYMENT_PENDING;
        $paymentStatus = 'awaiting_payment';

        if ($tryToPay) {
            $hasPaymentWarning = in_array($remoteOrderStatus, $warningRemoteStatuses, true)
                || $payStatusRaw === 'UNPAID'
                || (bool)preg_match('/PAY|FUND|BALANCE|RISK|CSC_7200015|3DS|AUTH/i', $resultErrCode);

            if (!$hasPaymentWarning && method_exists($this->apiClient, 'getDropshipOrder')) {
                try {
                    $verifyResp = $this->apiClient->getDropshipOrder($primaryAeOrderId);
                    $verifyResult = is_array($verifyResp['result'] ?? null) ? $verifyResp['result'] : $verifyResp;
                    $verifiedStatus = strtoupper(trim((string)($verifyResult['order_status'] ?? '')));
                    if ($verifiedStatus !== '') {
                        $remoteOrderStatus = $verifiedStatus;
                    }
                    if (in_array($verifiedStatus, $warningRemoteStatuses, true)) {
                        $hasPaymentWarning = true;
                    }
                } catch (Throwable) {
                    // Mantém estado conservador (CREATED) quando a consulta auxiliar oscilar
                }
            }

            if ($hasPaymentWarning) {
                $supplierStatus = \DomainSystem\Plugins\domain_drop\Contracts\SupplierOrderStatus::PAYMENT_PENDING;
                $paymentStatus = 'awaiting_payment';
            } elseif (in_array($remoteOrderStatus, $confirmedRemoteStatuses, true)) {
                // Evidência positiva de pagamento efetivado no fornecedor
                $supplierStatus = \DomainSystem\Plugins\domain_drop\Contracts\SupplierOrderStatus::PAYMENT_CONFIRMED;
                $paymentStatus = 'auto_pay_confirmed';
            } else {
                // Pedido criado, mas sem confirmação positiva final do pagamento remoto
                $supplierStatus = \DomainSystem\Plugins\domain_drop\Contracts\SupplierOrderStatus::CREATED;
                $paymentStatus = 'auto_pay_pending_verification';
            }
        }

        // Persiste metadados do Auto Pay / link manual dentro do dossiê do pedido (sobrevive a recarregamentos da UI)
        if (method_exists($this->orderRepo, 'updateOrderDossier')) {
            try {
                $existingDossier = is_array($order['fulfillment_dossier'] ?? null)
                    ? $order['fulfillment_dossier']
                    : (is_string($order['fulfillment_dossier'] ?? null) ? (json_decode($order['fulfillment_dossier'], true) ?: []) : []);
                $existingDossier['aliexpress_dispatch'] = [
                    'aliexpress_order_id' => $primaryAeOrderId,
                    'supplier_status'     => $supplierStatus->value,
                    'payment_status'      => $paymentStatus,
                    'remote_order_status' => $remoteOrderStatus,
                    'aliexpress_pay_url'  => $payUrl,
                    'try_to_pay'          => $tryToPay,
                    'updated_at'          => date('Y-m-d H:i:s'),
                ];
                $this->orderRepo->updateOrderDossier($orderRef, ['fulfillment_dossier' => $existingDossier]);
            } catch (Throwable) {
                // Não interrompe retorno de sucesso após pedido criado no AliExpress
            }
        }

        // Etapa 2 de 4: notifica o cliente somente quando o fornecedor confirma efetivamente o pedido/Auto Pay
        if (
            $this->notificationService !== null
            && $supplierStatus === \DomainSystem\Plugins\domain_drop\Contracts\SupplierOrderStatus::PAYMENT_CONFIRMED
        ) {
            try {
                $this->notificationService->notifyOrderConfirmedBySupplier($order);
            } catch (Throwable $e) {
                error_log("[AliExpressOrderDispatchService] Falha ao notificar confirmação do fornecedor para {$orderRef}: " . $e->getMessage());
            }
        }

        $msg = match ($supplierStatus) {
            \DomainSystem\Plugins\domain_drop\Contracts\SupplierOrderStatus::PAYMENT_CONFIRMED =>
                "Pedido criado e pagamento confirmado no AliExpress ({$remoteOrderStatus})! ID AliExpress: {$primaryAeOrderId}",
            \DomainSystem\Plugins\domain_drop\Contracts\SupplierOrderStatus::CREATED =>
                "Pedido criado no AliExpress (#{$primaryAeOrderId}) e enviado ao Auto Pay (aguardando confirmação remota). Conferir em: {$payUrl}",
            default => $tryToPay
                ? "⚠️ Pedido criado no AliExpress (#{$primaryAeOrderId}), mas o Auto Pay não foi concluído (status: Aguardando Pagamento). Pague manualmente no AliExpress: {$payUrl}"
                : "Pedido criado no AliExpress em modo manual (aguardando pagamento). ID AliExpress: {$primaryAeOrderId} — Pague em: {$payUrl}",
        };

        return [
            'success'             => true,
            'message'             => $msg,
            'aliexpress_order_id' => $primaryAeOrderId,
            'order_list'          => $orderList,
            'supplier_status'     => $supplierStatus->value,
            'payment_status'      => $paymentStatus,
            'aliexpress_pay_url'  => $payUrl,
            'remote_order_status' => $remoteOrderStatus,
        ];
    }

    /**
     * Reconcilia um pedido travado em `dispatch_unknown`:
     * - Com `$aliexpressOrderId`: consulta `getDropshipOrder()` na API AliExpress e vincula com segurança.
     * - Com `$confirmNotCreated = true`: libera de volta para `'paid'` após conferência manual no AliExpress.
     *
     * @return array{success: bool, message: string, aliexpress_order_id?: string, remote_order_status?: string}
     */
    public function reconcileUnknownDispatch(
        string $orderRef,
        ?string $aliexpressOrderId = null,
        bool $confirmNotCreated = false
    ): array {
        $orderRef = trim($orderRef);
        if ($orderRef === '') {
            return ['success' => false, 'message' => 'Referência do pedido não informada.'];
        }

        $order = $this->orderRepo->findByOrderRef($orderRef);
        if (!is_array($order)) {
            return ['success' => false, 'message' => "Pedido {$orderRef} não encontrado."];
        }

        $cleanAeId = preg_replace('/\D/', '', trim((string)($aliexpressOrderId ?? ''))) ?: '';
        if ($cleanAeId !== '') {
            $remoteStatus = '';
            $trackingCode = !empty($order['tracking_code']) ? (string)$order['tracking_code'] : null;

            if (method_exists($this->apiClient, 'getDropshipOrder')) {
                $verify = $this->apiClient->getDropshipOrder($cleanAeId);
                $vResult = is_array($verify['result'] ?? null) ? $verify['result'] : $verify;
                if (!empty($vResult['order_status'])) {
                    $remoteStatus = strtoupper(trim((string)$vResult['order_status']));
                }
                if (empty($trackingCode) && !empty($vResult['logistics_info_list']['ae_order_logistics_info'][0]['logistics_no'])) {
                    $trackingCode = (string)$vResult['logistics_info_list']['ae_order_logistics_info'][0]['logistics_no'];
                }
            }

            $marked = $this->orderRepo->markDispatched($orderRef, $cleanAeId, $trackingCode);
            if (!$marked) {
                return [
                    'success' => false,
                    'message' => "Não foi possível vincular o ID #{$cleanAeId} ao pedido {$orderRef} (status atual incompatível).",
                ];
            }

            if ($this->trackingContainer !== null) {
                try {
                    $this->trackingContainer->enqueueShipment([
                        'order_ref'         => $orderRef,
                        'customer_email'    => (string)($order['customer_email'] ?? ''),
                        'seller_name'       => (string)($order['seller_name'] ?? 'Fornecedor AliExpress'),
                        'product_title'     => (string)($order['product_title'] ?? ''),
                        'provider'          => 'aliexpress_cainiao',
                        'provider_order_id' => $cleanAeId,
                        'tracking_code'     => (string)($trackingCode ?? ''),
                    ]);
                } catch (Throwable $e) {
                    error_log("[AliExpressOrderDispatchService] Falha ao enfileirar rastreio pós-reconciliação de {$orderRef}: " . $e->getMessage());
                }
            }

            $statusNote = $remoteStatus !== '' ? " (status AliExpress: {$remoteStatus})" : '';
            return [
                'success'             => true,
                'message'             => "✅ Pedido {$orderRef} reconciliado e vinculado ao AliExpress #{$cleanAeId}{$statusNote}.",
                'aliexpress_order_id' => $cleanAeId,
                'remote_order_status' => $remoteStatus,
            ];
        }

        if ($confirmNotCreated) {
            $released = $this->orderRepo->releaseDispatchClaim($orderRef, 'paid');
            if (!$released) {
                return [
                    'success' => false,
                    'message' => "Não foi possível liberar a trava de {$orderRef} (verifique se o pedido ainda está em dispatch_unknown).",
                ];
            }
            return [
                'success' => true,
                'message' => "🔓 Trava dispatch_unknown liberada para {$orderRef}. O pedido voltou para 'paid' e está pronto para envio ao AliExpress.",
            ];
        }

        return [
            'success' => false,
            'message' => 'Informe o ID do pedido no AliExpress para vincular ou confirme que o pedido não foi criado no AliExpress.',
        ];
    }

    private function isDefinitePreOrderApiRejection(Throwable $e): bool
    {
        $msg = $e->getMessage();
        // Timeout, erro de cURL/rede ou HTTP 5xx/429 são incertos (podem ter criado o pedido)
        if (preg_match('/cURL|timed?\s*out|connection|CONNECTION_ERROR|HTTP\s*5\d\d|HTTP\s*408|HTTP\s*429/i', $msg)) {
            return false;
        }
        // Recusas formais conhecidas antes da criação do pedido
        if (preg_match('/IllegalAccessToken|InvalidAccessToken|InvalidSession|InvalidSignature|MissingParameter|isv\.invalid-parameter|AppKey ou AppSecret/i', $msg)) {
            return true;
        }
        return false;
    }

    /**
     * @param mixed $raw
     * @return array<string, mixed>
     */
    private function normalizeShippingAddress(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return [];
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $shipAddr
     */
    private function resolveOrderCountry(array $order, array $shipAddr): string
    {
        $candidate = strtoupper(trim((string)(
            $shipAddr['country']
            ?? ($shipAddr['country_code']
            ?? ($order['shipping_country']
            ?? ($order['country'] ?? '')))
        )));
        if (strlen($candidate) === 2 && ctype_alpha($candidate)) {
            return $candidate;
        }
        return \DomainSystem\Plugins\domain_drop\Helpers\StoreRegionResolver::resolveStoreCountry($this->apiClient);
    }

    /**
     * Valida o endereço conforme as regras logísticas do país de destino (BR exige CPF + CEP 8 dígitos;
     * ES/GB/US/internacional aceitam códigos postais locais alfanuméricos e não exigem CPF).
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $shipAddr
     */
    private function validateShippingAddress(array $order, array $shipAddr, string $country): ?string
    {
        $street = trim((string)($shipAddr['street'] ?? ''));
        $city = trim((string)($shipAddr['city'] ?? ''));
        $state = trim((string)($shipAddr['state'] ?? ($shipAddr['province'] ?? '')));
        $rawZip = trim((string)($shipAddr['zip'] ?? ($shipAddr['postal_code'] ?? '')));
        $dossierPhone = '';
        if (is_array($shipAddr['dossier']['customer'] ?? null)) {
            $dossierPhone = (string)($shipAddr['dossier']['customer']['phone'] ?? '');
        }
        $rawPhone = preg_replace('/\D/', '', (string)($shipAddr['phone'] ?? ($order['customer_phone'] ?? $dossierPhone))) ?: '';

        if ($country === 'BR') {
            $zip = preg_replace('/\D/', '', $rawZip) ?: '';
            $cpf = preg_replace('/\D/', '', (string)($order['customer_document'] ?? ($shipAddr['cpf'] ?? ''))) ?: '';

            if ($street === '' || $city === '' || $state === '' || strlen($zip) < 8) {
                return 'Endereço de entrega incompleto (rua, cidade, estado e CEP de 8 dígitos são obrigatórios para enviar ao AliExpress).';
            }

            if (strlen($cpf) !== 11 && strlen($cpf) !== 14) {
                return 'CPF (11 dígitos) ou CNPJ (14 dígitos) do comprador é obrigatório pela Receita Federal para pedidos AliExpress no Brasil.';
            }

            if (strlen($rawPhone) < 8) {
                return 'Telefone de contato do comprador (mínimo 8 dígitos) é obrigatório para envio à transportadora do AliExpress.';
            }

            return null;
        }

        // Destinos internacionais (ES, GB, US, etc.)
        $cleanZip = trim((string)preg_replace('/[^A-Za-z0-9 -]/', '', $rawZip));
        if ($street === '' || $city === '' || strlen($cleanZip) < 3 || strlen($cleanZip) > 12) {
            return "Endereço de entrega incompleto para {$country} (rua, cidade e código postal válido são obrigatórios para enviar ao AliExpress).";
        }
        if ($country !== 'GB' && $state === '') {
            return "Província/Estado de entrega é obrigatório para envios AliExpress em {$country}.";
        }
        if (strlen($rawPhone) < 8) {
            return 'Telefone de contato do comprador (mínimo 8 dígitos) é obrigatório para envio à transportadora do AliExpress.';
        }

        return null;
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $shipAddr
     * @return array<string, mixed>
     */
    public function buildLogisticsAddress(array $order, array $shipAddr): array
    {
        $country = $this->resolveOrderCountry($order, $shipAddr);
        $name = trim((string)($order['customer_name'] ?? 'Cliente'));
        $street = trim((string)($shipAddr['street'] ?? ''));
        $number = trim((string)($shipAddr['number'] ?? ''));
        $complement = trim((string)($shipAddr['complement'] ?? ''));
        $neighborhood = trim((string)($shipAddr['neighborhood'] ?? ''));
        $city = trim((string)($shipAddr['city'] ?? ''));
        $rawState = trim((string)($shipAddr['state'] ?? ($shipAddr['province'] ?? '')));
        $rawZip = trim((string)($shipAddr['zip'] ?? ($shipAddr['postal_code'] ?? '')));
        $cpf = preg_replace('/\D/', '', (string)($order['customer_document'] ?? ($shipAddr['cpf'] ?? ''))) ?: '';
        $dossierPhone = '';
        if (is_array($shipAddr['dossier']['customer'] ?? null)) {
            $dossierPhone = (string)($shipAddr['dossier']['customer']['phone'] ?? '');
        }
        $rawPhone = preg_replace('/\D/', '', (string)($shipAddr['phone'] ?? ($order['customer_phone'] ?? $dossierPhone))) ?: '';

        $phoneCountry = self::COUNTRY_PHONE_CODES[$country] ?? '+1';
        $dialDigits = ltrim($phoneCountry, '+');
        $minLengthWithDial = ($country === 'BR') ? 12 : (strlen($dialDigits) + 9);
        if ($dialDigits !== '' && str_starts_with($rawPhone, $dialDigits) && strlen($rawPhone) >= $minLengthWithDial) {
            $rawPhone = substr($rawPhone, strlen($dialDigits));
        }

        if ($country === 'BR') {
            $stateKey = strtoupper($rawState);
            $province = self::BR_STATES[$stateKey] ?? ($rawState !== '' ? $rawState : 'Sao Paulo');
            $zip = preg_replace('/\D/', '', $rawZip) ?: '';
            $phone = $rawPhone;
        } else {
            $province = $rawState !== '' ? $rawState : $city;
            $zip = trim((string)preg_replace('/[^A-Za-z0-9 -]/', '', $rawZip));
            $phone = $rawPhone;
        }

        $addressLine1 = $this->toAliExpressAscii($number !== '' ? "{$street}, {$number}" : $street, false);
        $addressLine2Parts = array_values(array_filter([$neighborhood, $complement]));
        $addressLine2 = $this->toAliExpressAscii(implode(' - ', $addressLine2Parts), false);
        $cleanName = $this->toAliExpressAscii($name, true);
        $cleanCity = $this->toAliExpressAscii($city, false);
        $cleanProvince = $this->toAliExpressAscii($province, false);

        $payload = [
            'address'        => $addressLine1,
            'address2'       => $addressLine2,
            'city'           => $cleanCity,
            'contact_person' => $cleanName,
            'country'        => $country,
            'full_name'      => $cleanName,
            'mobile_no'      => $phone,
            'phone_country'  => $phoneCountry,
            'province'       => $cleanProvince,
            'zip'            => $zip,
        ];

        if ($country === 'BR' || $cpf !== '') {
            $payload['cpf'] = $cpf;
        }

        return $payload;
    }

    /**
     * Extrai e normaliza a data de nascimento do destinatário no formato oficial
     * exigido em `ds_extend_request.trade_extra_param.birthday` (`DDMMYYYY`, 8 dígitos).
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $shipAddr
     */
    private function extractAliExpressBirthday(array $order, array $shipAddr): ?string
    {
        $candidates = [
            $shipAddr['birth_date'] ?? null,
            $shipAddr['birthday'] ?? null,
            $order['customer_birth_date'] ?? null,
            $order['birth_date'] ?? null,
            is_array($shipAddr['dossier']['customer'] ?? null) ? ($shipAddr['dossier']['customer']['birth_date'] ?? null) : null,
        ];
        foreach ($candidates as $raw) {
            $val = trim((string)$raw);
            if ($val === '') {
                continue;
            }
            // Formato ISO YYYY-MM-DD (ex: 1985-08-25 -> 25081985)
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $val, $m) === 1) {
                if (checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
                    return $m[3] . $m[2] . $m[1];
                }
            }
            // Formato BR DD/MM/YYYY (ex: 25/08/1985 -> 25081985)
            if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $val, $m) === 1) {
                if (checkdate((int)$m[2], (int)$m[1], (int)$m[3])) {
                    return $m[1] . $m[2] . $m[3];
                }
            }
            // Já em 8 dígitos DDMMYYYY
            $digits = preg_replace('/\D/', '', $val) ?: '';
            if (strlen($digits) === 8) {
                $d = (int)substr($digits, 0, 2);
                $mo = (int)substr($digits, 2, 2);
                $y = (int)substr($digits, 4, 4);
                if (checkdate($mo, $d, $y)) {
                    return $digits;
                }
            }
        }
        return null;
    }

    /**
     * Remove acentos e caracteres problemáticos para a tabela estrita de endereços/cidades
     * da API `aliexpress.ds.order.create` (ex: "São José dos Campos" -> "Sao Jose dos Campos").
     * Quando $uppercase=true, converte para MAIÚSCULAS (padrão Receita Federal para Nome Completo).
     */
    public function toAliExpressAscii(string $value, bool $uppercase = false): string
    {
        $clean = trim($value);
        if ($clean === '') {
            return '';
        }

        $transMap = [
            'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A',
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
            'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'Ç' => 'C', 'ç' => 'c', 'Ñ' => 'N', 'ñ' => 'n',
            'Ý' => 'Y', 'ý' => 'y', 'ÿ' => 'y',
            'º' => '', 'ª' => '', '°' => '', '#' => '',
        ];
        $clean = strtr($clean, $transMap);
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $clean);
            if (is_string($converted) && trim($converted) !== '') {
                $clean = $converted;
            }
        }
        $clean = preg_replace('/[^A-Za-z0-9\s,.\-\/()]/', '', $clean) ?? $clean;
        $clean = trim((string)preg_replace('/\s+/', ' ', $clean));

        return $uppercase ? strtoupper($clean) : $clean;
    }

    /**
     * @param array<string, mixed> $order
     * @return array<int, array<string, mixed>>
     */
    private function buildProductItems(array $order, string $aeProductId): array
    {
        $qty = max(1, (int)($order['quantity'] ?? 1));
        $skuAttr = $this->resolveSkuAttr($order, $aeProductId);

        $item = [
            'product_count' => $qty,
            'product_id'    => (int)$aeProductId,
            'order_memo'    => 'Dropshipping order: please do not include invoice, price tag or promotional flyers.',
        ];

        if ($skuAttr !== '') {
            $item['sku_attr'] = $skuAttr;
        }

        // Envia logistics_service_name oficial quando conhecido (ex: CAINIAO_STANDARD, AE_STANDARD, EMS)
        $logisticsService = trim((string)($order['logistics_service_name'] ?? ''));
        if ($logisticsService === '') {
            $rawShipType = trim((string)($order['shipping_type'] ?? ''));
            if ($rawShipType !== '' && preg_match('/^[A-Z0-9][A-Z0-9_-]{2,48}$/', $rawShipType)) {
                $logisticsService = $rawShipType;
            }
        }
        if ($logisticsService !== '') {
            $item['logistics_service_name'] = $logisticsService;
        }

        return [$item];
    }

    /**
     * Resolve o `sku_attr` oficial do AliExpress (`propId:valId`, ex: `14:200000182;5:100014064`).
     * Nunca envia `sku_id` numérico ou slug sintético no campo `sku_attr`.
     *
     * @param array<string, mixed> $order
     */
    private function resolveSkuAttr(array $order, string $aeProductId): string
    {
        $shipAddr = $this->normalizeShippingAddress($order['shipping_address'] ?? []);
        $rawDossier = $order['fulfillment_dossier'] ?? null;
        if (is_string($rawDossier) && trim($rawDossier) !== '') {
            $decodedDossier = json_decode($rawDossier, true);
            $rawDossier = is_array($decodedDossier) ? $decodedDossier : null;
        }
        $dossier = is_array($rawDossier)
            ? $rawDossier
            : (is_array($shipAddr['dossier'] ?? null) ? $shipAddr['dossier'] : []);

        foreach ([
            $order['selected_sku_attr'] ?? '',
            $dossier['selected_sku_attr'] ?? '',
            $shipAddr['selected_sku_attr'] ?? '',
        ] as $candidate) {
            $c = trim((string)$candidate);
            if ($c !== '' && str_contains($c, ':')) {
                return $c;
            }
        }

        $rawSku = trim((string)($order['selected_sku'] ?? ''));
        if ($rawSku !== '' && str_contains($rawSku, ':')) {
            return $rawSku;
        }

        if ($rawSku !== '' && $this->catalogRepo !== null && method_exists($this->catalogRepo, 'findByAliExpressId')) {
            try {
                $product = $this->catalogRepo->findByAliExpressId($aeProductId);
                $variant = $product?->findVariantBySku($rawSku);
                if ($variant !== null && !empty($variant->skuAttr) && str_contains((string)$variant->skuAttr, ':')) {
                    return trim((string)$variant->skuAttr);
                }
            } catch (Throwable $e) {
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $result
     * @return array<int, string>
     */
    private function extractOrderList(array $result): array
    {
        $rawList = $result['order_list'] ?? [];
        if (isset($rawList['number']) && is_array($rawList['number'])) {
            $rawList = $rawList['number'];
        }
        if (!is_array($rawList)) {
            return [];
        }

        $ids = [];
        foreach ($rawList as $id) {
            $clean = preg_replace('/\D/', '', (string)$id) ?: '';
            if ($clean !== '') {
                $ids[] = $clean;
            }
        }
        return $ids;
    }
}
