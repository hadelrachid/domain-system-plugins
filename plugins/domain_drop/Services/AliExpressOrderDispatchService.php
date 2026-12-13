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
        ?ProductFulfillmentPolicyInterface $policy = null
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

        try {
            if ($this->apiClient instanceof AliExpressOrderCreatorInterface) {
                $response = $this->apiClient->createDropshipOrder($logisticsAddress, $productItems, $tryToPay, $resolvedPayCurrency);
            } else {
                $raw = $this->apiClient->execute('aliexpress.ds.order.create', [
                    'param_place_order_request4_open_api_d_t_o' => json_encode([
                        'logistics_address' => $logisticsAddress,
                        'product_items'     => $productItems,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'ds_extend_request' => json_encode([
                        'payment' => [
                            'pay_currency' => $resolvedPayCurrency,
                            'try_to_pay'   => $tryToPay ? 'true' : 'false',
                        ],
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
                $response = $raw['aliexpress_ds_order_create_response'] ?? $raw;
            }
        } catch (Throwable $e) {
            // A API pode ter criado o pedido antes de cair a conexão: nunca liberar automaticamente para retry.
            $this->orderRepo->releaseDispatchClaim($orderRef, 'dispatch_unknown');
            return [
                'success' => false,
                'message' => 'Falha de comunicação com a API AliExpress (status marcado como dispatch_unknown). Confira no painel do AliExpress antes de tentar novamente: ' . $e->getMessage(),
            ];
        }

        if ($response === []) {
            // Resposta vazia sem recusa explícita da API pode indicar queda/timeout: trava como dispatch_unknown
            $this->orderRepo->releaseDispatchClaim($orderRef, 'dispatch_unknown');
            $lastErr = $this->apiClient->getLastError() ?: 'Resposta vazia/timeout da API AliExpress.';
            return [
                'success' => false,
                'message' => "Falha incerta na API AliExpress (status marcado como dispatch_unknown para evitar duplicidade): {$lastErr}",
            ];
        }

        $result = is_array($response['result'] ?? null) ? $response['result'] : $response;
        $isSuccess = filter_var($result['is_success'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $orderList = $this->extractOrderList($result);

        if (!$isSuccess || empty($orderList)) {
            // Recusa explícita da API AliExpress: seguro liberar a trava para permitir correção e nova tentativa.
            $this->orderRepo->releaseDispatchClaim($orderRef, 'paid');
            $errCode = (string)($result['error_code'] ?? ($response['error_response']['code'] ?? 'UNKNOWN'));
            $errMsg = (string)($result['error_msg'] ?? ($response['error_response']['msg'] ?? ($this->apiClient->getLastError() ?: 'Erro desconhecido ao criar pedido no AliExpress.')));
            return [
                'success'    => false,
                'message'    => "AliExpress recusou o pedido ({$errCode}): {$errMsg}",
                'error_code' => $errCode,
            ];
        }

        $primaryAeOrderId = $orderList[0];
        $this->orderRepo->markDispatched(
            $orderRef,
            $primaryAeOrderId,
            !empty($order['tracking_code']) ? (string)$order['tracking_code'] : null
        );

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

        return [
            'success'             => true,
            'message'             => $tryToPay
                ? "Pedido criado e enviado ao Auto Pay no AliExpress com sucesso! ID AliExpress: {$primaryAeOrderId}"
                : "Pedido criado no AliExpress (aguardando pagamento). ID AliExpress: {$primaryAeOrderId}",
            'aliexpress_order_id' => $primaryAeOrderId,
            'order_list'          => $orderList,
        ];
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

        if ($country === 'BR') {
            $zip = preg_replace('/\D/', '', $rawZip) ?: '';
            $cpf = preg_replace('/\D/', '', (string)($order['customer_document'] ?? ($shipAddr['cpf'] ?? ''))) ?: '';

            if ($street === '' || $city === '' || $state === '' || strlen($zip) < 8) {
                return 'Endereço de entrega incompleto (rua, cidade, estado e CEP de 8 dígitos são obrigatórios para enviar ao AliExpress).';
            }

            if (strlen($cpf) !== 11 && strlen($cpf) !== 14) {
                return 'CPF (11 dígitos) ou CNPJ (14 dígitos) do comprador é obrigatório pela Receita Federal para pedidos AliExpress no Brasil.';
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
        $rawPhone = preg_replace('/\D/', '', (string)($shipAddr['phone'] ?? ($order['customer_phone'] ?? ''))) ?: '';

        if ($country === 'BR') {
            $stateKey = strtoupper($rawState);
            $province = self::BR_STATES[$stateKey] ?? ($rawState !== '' ? $rawState : 'Sao Paulo');
            $zip = preg_replace('/\D/', '', $rawZip) ?: '';
            $phone = $rawPhone !== '' ? $rawPhone : '11999999999';
        } else {
            $province = $rawState !== '' ? $rawState : $city;
            $zip = trim((string)preg_replace('/[^A-Za-z0-9 -]/', '', $rawZip));
            $phone = $rawPhone !== '' ? $rawPhone : '000000000';
        }

        $phoneCountry = self::COUNTRY_PHONE_CODES[$country] ?? '+1';
        $addressLine1 = $number !== '' ? "{$street}, {$number}" : $street;
        $addressLine2Parts = array_values(array_filter([$neighborhood, $complement]));
        $addressLine2 = implode(' - ', $addressLine2Parts);

        $payload = [
            'address'        => $addressLine1,
            'address2'       => $addressLine2,
            'city'           => $city,
            'contact_person' => $name,
            'country'        => $country,
            'full_name'      => $name,
            'mobile_no'      => $phone,
            'phone_country'  => $phoneCountry,
            'province'       => $province,
            'zip'            => $zip,
        ];

        if ($country === 'BR' || $cpf !== '') {
            $payload['cpf'] = $cpf;
        }

        return $payload;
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
        $dossier = is_array($order['fulfillment_dossier'] ?? null)
            ? $order['fulfillment_dossier']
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
