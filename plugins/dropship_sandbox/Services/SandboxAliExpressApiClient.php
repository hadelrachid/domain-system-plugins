<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\dropship_sandbox\Services;

use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Contracts\AliExpressOrderCreatorInterface;

/**
 * Cliente Genérico de Simulação da API AliExpress (DIP / SOLID).
 *
 * Injetado automaticamente via filtro `domain_drop.resolve_api_client` SOMENTE quando o
 * Disjuntor de Teste está ON (Porteira Fechada — AliExpress Offline).
 * Simula aceitação de pedido do vendedor, geração de ID externo e progressão de rastreio.
 */
final class SandboxAliExpressApiClient implements AliExpressApiClientInterface, AliExpressOrderCreatorInterface
{
    public function __construct(
        private readonly SandboxGateStorage $storage
    ) {
    }

    public function execute(string $apiMethod, array $params = [], ?string $accessToken = null): array
    {
        return [
            'sandbox' => true,
            'method'  => $apiMethod,
            'status'  => 'simulated_ok',
        ];
    }

    public function getLastError(): ?string
    {
        return null;
    }

    public function getProductDetails(string|int $productId, string $targetLanguage = 'pt', string $targetCurrency = 'USD'): array
    {
        return [
            'sandbox'    => true,
            'product_id' => (string)$productId,
            'available'  => true,
            'stock'      => 99,
        ];
    }

    public function searchProducts(array $filters = []): array
    {
        return [];
    }

    public function getFeedItemIds(string $feedName = 'DS bestseller', ?string $categoryId = null, int $pageSize = 50, ?string $searchId = null): array
    {
        return ['products' => [], 'total' => 0, 'search_id' => ''];
    }

    public function getFeedNames(): array
    {
        return ['SANDBOX_FEED'];
    }

    public function textSearch(array $filters = []): array
    {
        return ['products' => [], 'total' => 0];
    }

    public function createDropshipOrder(
        array $logisticsAddress,
        array $productItems,
        bool $tryToPay = true,
        string $payCurrency = 'BRL'
    ): array {
        $fakeOrderId = 'SIM_AE_' . date('YmdHis') . '_' . strtoupper(bin2hex(random_bytes(2)));
        return [
            'is_success' => true,
            'sandbox'    => true,
            'order_list' => [$fakeOrderId],
            'message'    => 'Pedido aceito pelo Vendedor Simulador (API AliExpress em modo OFFLINE/Sandbox).',
        ];
    }

    public function queryTrackingInfo(
        string $logisticsNo,
        string $origin = 'ESCROW',
        string $outRef = '',
        string $serviceName = 'CAINIAO',
        string $toArea = 'BR'
    ): array {
        $code = strtoupper(trim($logisticsNo));
        $step = $this->storage->getTrackingStep($code);
        $now = date('Y-m-d H:i:s');

        $timeline = [
            0 => ['event_desc' => 'Objeto postado pelo vendedor parceiro (Simulação)', 'event_date' => $now],
            1 => ['event_desc' => 'Objeto em trânsito para o centro de distribuição internacional', 'event_date' => $now],
            2 => ['event_desc' => 'Fiscalização aduaneira concluída na alfândega (Curitiba/BR)', 'event_date' => $now],
            3 => ['event_desc' => 'Objeto saiu para entrega ao destinatário', 'event_date' => $now],
            4 => ['event_desc' => 'Objeto entregue ao destinatário com sucesso', 'event_date' => $now],
        ];

        $details = [];
        for ($i = $step; $i >= 0; $i--) {
            $details[] = $timeline[$i];
        }

        return [
            'sandbox'          => true,
            'official_website' => 'https://global.cainiao.com/detail.htm?mailNoList=' . rawurlencode($code),
            'details'          => $details,
        ];
    }

    public function getOfficialCategories(int|string $categoryId = 0, string $language = 'pt', bool $forceRefresh = false): array
    {
        return [];
    }

    public function getSkuAttributes(int|string $categoryId): array
    {
        return [];
    }

    public function getProductEanCode(string $eanCode): array
    {
        return [];
    }

    public function queryFreight(array $deliveryReq): array
    {
        return ['sandbox' => true, 'available' => true];
    }

    public function queryProductInventory(int|string $productId): array
    {
        return ['sandbox' => true, 'stock' => 99];
    }

    public function updateBatchProductPrices(array $priceUpdates): array
    {
        return ['sandbox' => true, 'updated' => count($priceUpdates)];
    }

    public function getOAuthAuthorizeUrl(string $redirectUri, string $state = ''): string
    {
        return $redirectUri;
    }

    public function createAccessToken(string $code): array
    {
        return ['access_token' => 'SANDBOX_TOKEN'];
    }

    public function refreshAccessToken(string $refreshToken): array
    {
        return ['access_token' => 'SANDBOX_TOKEN'];
    }
}
