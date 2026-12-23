<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Plugins\commerce\Contracts\StockAvailabilityGuardInterface;
use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductFulfillmentPolicyInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use Throwable;

/**
 * Guarda de Estoque em Tempo Real via API Oficial do AliExpress (`aliexpress.ds.product.get`)
 * e validação direta de Estoque Próprio (`OWN_*`) com recomendação automática de produtos semelhantes (SRP / SOLID).
 */
final class LiveStockGuardService implements StockAvailabilityGuardInterface
{
    /** @var array<string, array{ts: int, data: array<string, mixed>}> */
    private array $memoryCache = [];
    private readonly ProductFulfillmentPolicyInterface $policy;

    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalogRepo,
        private readonly AliExpressApiClientInterface $apiClient,
        private readonly int $cacheTtlSeconds = 180,
        private readonly ?string $cacheDir = null,
        ?ProductFulfillmentPolicyInterface $policy = null
    ) {
        $this->policy = $policy ?? new ProductFulfillmentPolicy();
    }

    public function supports(string $itemType): bool
    {
        return in_array($itemType, ['dropship_product', 'dropship', 'product'], true);
    }

    public function checkAvailability(int $itemId, ?string $sku, int $quantity): array
    {
        $qty = max(1, $quantity);
        $product = $this->catalogRepo->findById($itemId);

        if ($product === null) {
            return [
                'available'        => false,
                'available_stock'  => 0,
                'message'          => 'Este produto não está mais disponível no momento. Gostaria de ver opções semelhantes?',
                'similar_products' => $this->findSimilarProducts(null, 4),
            ];
        }

        if ($product->status !== 'published' || $product->isVisibilityExpired()) {
            if ($product->status === 'published' && $product->isVisibilityExpired()) {
                try {
                    (new ProductVisibilityExpiryService($this->catalogRepo, $this->apiClient))->sweepExpiredProducts();
                } catch (Throwable $e) {
                }
            }
            return [
                'available'        => false,
                'available_stock'  => 0,
                'message'          => 'Este produto não está disponível no momento (em revalidação de preço/estoque). Gostaria de ver outro produto semelhante?',
                'similar_products' => $this->findSimilarProducts($product, 4),
            ];
        }

        // Produtos de Estoque Próprio (OWN_*): valida exclusivamente o estoque físico local (zero chamada AliExpress)
        if ($this->policy->isOwnInventory($product)) {
            $localStock = max(0, (int)($product->attributes['stock_quantity'] ?? 0));
            if ($sku !== null && trim($sku) !== '' && $product->hasVariants()) {
                $variant = $product->findVariantBySku(trim($sku));
                if ($variant !== null) {
                    $localStock = max(0, (int)$variant->stock);
                }
            }

            if ($localStock >= $qty) {
                return [
                    'available'        => true,
                    'available_stock'  => $localStock,
                    'message'          => "Disponível em estoque próprio ({$localStock} un.).",
                    'similar_products' => [],
                ];
            }

            if ($localStock <= 0) {
                try {
                    $this->catalogRepo->updateStatus($itemId, 'draft');
                } catch (Throwable $e) {
                }
            }

            $msg = $localStock > 0
                ? "Temos apenas {$localStock} unidade(s) em estoque próprio no momento. Reduza a quantidade ou veja produtos semelhantes abaixo."
                : 'Este produto de estoque próprio acabou de esgotar. Gostaria de ver opções semelhantes disponíveis agora?';

            return [
                'available'        => false,
                'available_stock'  => $localStock,
                'message'          => $msg,
                'similar_products' => $this->findSimilarProducts($product, 4),
            ];
        }

        $aeProductId = preg_replace('/\D/', '', $product->aliexpressId) ?: '';
        if ($aeProductId === '') {
            return [
                'available'        => true,
                'available_stock'  => null,
                'message'          => 'OK',
                'similar_products' => [],
            ];
        }

        // Consulta API oficial do AliExpress com micro-cache de 3 minutos (política Fail-Closed: sem confirmação = bloqueia)
        $liveData = $this->fetchLiveProductData($aeProductId);
        if ($liveData === null) {
            return [
                'available'        => false,
                'available_stock'  => 0,
                'transient_error'  => true,
                'message'          => 'Não foi possível confirmar a disponibilidade no fornecedor neste momento. Tente novamente em alguns segundos.',
                'similar_products' => [],
            ];
        }

        $evaluation = $this->evaluateLiveStock($liveData, $sku, $qty);
        if ($evaluation['available']) {
            return [
                'available'        => true,
                'available_stock'  => $evaluation['stock'],
                'message'          => 'Disponível em estoque.',
                'similar_products' => [],
            ];
        }

        // Se o anúncio inteiro saiu do ar ou zerou totalmente o estoque, pausa no catálogo local ('draft' = Quarentena/Revisão)
        if ($evaluation['product_offline'] === true) {
            try {
                $this->catalogRepo->updateStatus($itemId, 'draft');
            } catch (Throwable $e) {
                error_log("[DomainDrop][LiveStockGuard] Falha ao pausar produto esgotado #{$itemId}: " . $e->getMessage());
            }
        }

        $stockCount = $evaluation['stock'];
        $msg = ($stockCount !== null && $stockCount > 0 && $stockCount < $qty)
            ? "Temos apenas {$stockCount} unidade(s) disponível(is) desta variação no momento. Você pode reduzir a quantidade ou ver produtos semelhantes abaixo."
            : 'Este produto (ou a variação escolhida) acabou de ficar indisponível no fornecedor. Gostaria de ver outro produto semelhante disponível agora?';

        return [
            'available'        => false,
            'available_stock'  => $stockCount ?? 0,
            'message'          => $msg,
            'similar_products' => $this->findSimilarProducts($product, 4),
        ];
    }

    /**
     * Busca produtos semelhantes publicados e disponíveis no catálogo local da loja.
     *
     * @return array<int, array{id: int, title: string, slug: string, price: float, image: string, url: string}>
     */
    public function findSimilarProducts(?DropshipProductDto $product, int $limit = 4): array
    {
        $excludeId = $product?->id ?? 0;
        $category = $product !== null ? trim($product->category) : '';
        $titleTokens = $product !== null ? $this->extractKeywords($product->title) : [];

        $candidates = [];
        try {
            if ($category !== '') {
                $candidates = $this->catalogRepo->list(['status' => 'published', 'category' => $category], 24, 0);
            }
            if (count($candidates) < $limit + 1) {
                $more = $this->catalogRepo->list(['status' => 'published'], 24, 0);
                $seenIds = [];
                foreach ($candidates as $c) {
                    $seenIds[$c->id] = true;
                }
                foreach ($more as $m) {
                    if (!isset($seenIds[$m->id])) {
                        $candidates[] = $m;
                        $seenIds[$m->id] = true;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[DomainDrop][LiveStockGuard] Falha ao buscar produtos semelhantes: ' . $e->getMessage());
            return [];
        }

        $scored = [];
        foreach ($candidates as $cand) {
            if (!($cand instanceof DropshipProductDto) || $cand->id === $excludeId) {
                continue;
            }
            if (!$this->hasLocalStock($cand)) {
                continue;
            }

            $score = 0;
            if ($category !== '' && strcasecmp($cand->category, $category) === 0) {
                $score += 10;
            }
            if (!empty($titleTokens)) {
                $candTokens = $this->extractKeywords($cand->title);
                $score += count(array_intersect($titleTokens, $candTokens)) * 3;
            }

            $scored[] = ['score' => $score, 'product' => $cand];
        }

        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $result = [];
        foreach (array_slice($scored, 0, $limit) as $item) {
            /** @var DropshipProductDto $p */
            $p = $item['product'];
            $slug = trim($p->slug) !== '' ? $p->slug : (string)$p->id;
            $result[] = [
                'id'    => $p->id,
                'title' => $p->title,
                'slug'  => $slug,
                'price' => round($p->salePriceBrl, 2),
                'image' => $p->mainImageUrl,
                'url'   => $baseUrl . '/produto/' . rawurlencode($slug),
            ];
        }

        return $result;
    }

    /**
     * Consulta `aliexpress.ds.product.get` com micro-cache de curto prazo.
     *
     * @return array<string, mixed>|null
     */
    private function fetchLiveProductData(string $aeProductId): ?array
    {
        $now = time();

        if (isset($this->memoryCache[$aeProductId])) {
            $entry = $this->memoryCache[$aeProductId];
            if (($now - $entry['ts']) < $this->cacheTtlSeconds) {
                return $entry['data'];
            }
        }

        $cacheFile = $this->resolveCacheFile($aeProductId);
        if ($cacheFile !== null && is_file($cacheFile)) {
            $raw = @file_get_contents($cacheFile);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($decoded) && isset($decoded['ts'], $decoded['data']) && ($now - (int)$decoded['ts']) < $this->cacheTtlSeconds) {
                $this->memoryCache[$aeProductId] = ['ts' => (int)$decoded['ts'], 'data' => $decoded['data']];
                return $decoded['data'];
            }
        }

        try {
            $response = $this->apiClient->getProductDetails($aeProductId);
        } catch (Throwable $e) {
            error_log("[DomainDrop][LiveStockGuard] Timeout/erro na API AliExpress (product={$aeProductId}): " . $e->getMessage());
            return null;
        }

        if (empty($response) || isset($response['error_response']) || isset($response['raw_response'])) {
            return null;
        }

        $envelope = is_array($response['aliexpress_ds_product_get_response'] ?? null)
            ? $response['aliexpress_ds_product_get_response']
            : null;
        if ($envelope !== null) {
            $rspCode = trim((string)($envelope['rsp_code'] ?? ''));
            if ($rspCode !== '' && $rspCode !== '200' && $rspCode !== '0') {
                return null;
            }
            $result = $envelope['result'] ?? null;
        } elseif (array_key_exists('result', $response)) {
            $result = $response['result'];
        } elseif (isset($response['ae_item_base_info_dto']) || isset($response['ae_item_sku_info_dtos'])) {
            $result = $response;
        } else {
            return null;
        }
        if (!is_array($result) || empty($result)) {
            return null;
        }

        $this->memoryCache[$aeProductId] = ['ts' => $now, 'data' => $result];
        if ($cacheFile !== null) {
            @file_put_contents($cacheFile, json_encode(['ts' => $now, 'data' => $result], JSON_UNESCAPED_SLASHES));
        }

        return $result;
    }

    /**
     * Avalia status do anúncio e estoque exato do SKU na resposta oficial da API AliExpress.
     *
     * @param array<string, mixed> $result
     * @return array{available: bool, stock: ?int, product_offline: bool}
     */
    private function evaluateLiveStock(array $result, ?string $sku, int $quantity): array
    {
        $baseInfo = is_array($result['ae_item_base_info_dto'] ?? null) ? $result['ae_item_base_info_dto'] : [];
        $statusType = strtolower(trim((string)($baseInfo['product_status_type'] ?? ($result['product_status_type'] ?? 'onSelling'))));

        if ($statusType !== '' && $statusType !== 'onselling' && $statusType !== 'active') {
            return ['available' => false, 'stock' => 0, 'product_offline' => true];
        }

        $rawSkus = $result['ae_item_sku_info_dtos']['ae_item_sku_info_d_t_o']
            ?? ($result['ae_item_sku_info_dtos'] ?? []);
        if (!is_array($rawSkus) || empty($rawSkus)) {
            // Resposta sem lista de SKUs: não bloqueia indevidamente
            return ['available' => true, 'stock' => null, 'product_offline' => false];
        }

        // Normaliza caso a API devolva um único objeto associativo em vez de lista
        if (isset($rawSkus['sku_id']) || isset($rawSkus['sku_available_stock'])) {
            $rawSkus = [$rawSkus];
        }

        $normalizedReqSku = trim((string)($sku ?? ''));
        $totalStock = 0;
        $matchedStock = null;

        foreach ($rawSkus as $skuRow) {
            if (!is_array($skuRow)) {
                continue;
            }
            if (array_key_exists('sku_available_stock', $skuRow)) {
                $rowStock = (int)$skuRow['sku_available_stock'];
            } elseif (array_key_exists('ipm_sku_stock', $skuRow)) {
                $rowStock = (int)$skuRow['ipm_sku_stock'];
            } elseif (array_key_exists('sku_stock', $skuRow)) {
                $rowStock = is_bool($skuRow['sku_stock'])
                    ? ($skuRow['sku_stock'] ? 1 : 0)
                    : (int)$skuRow['sku_stock'];
            } else {
                $rowStock = 0;
            }
            $totalStock += max(0, $rowStock);

            if ($normalizedReqSku !== '') {
                $rowId = trim((string)($skuRow['sku_id'] ?? ($skuRow['id'] ?? '')));
                $rowAttr = trim((string)($skuRow['sku_attr'] ?? ''));
                if ($rowId === $normalizedReqSku || $rowAttr === $normalizedReqSku) {
                    $matchedStock = max(0, $rowStock);
                }
            }
        }

        if ($totalStock <= 0) {
            return ['available' => false, 'stock' => 0, 'product_offline' => true];
        }

        if ($normalizedReqSku !== '') {
            if ($matchedStock !== null) {
                return [
                    'available'       => $matchedStock >= $quantity,
                    'stock'           => $matchedStock,
                    'product_offline' => false,
                ];
            }
            // Se o anúncio possui lista de SKUs e o SKU solicitado não existe mais, bloqueia a variação
            if (!empty($rawSkus)) {
                return [
                    'available'       => false,
                    'stock'           => 0,
                    'product_offline' => false,
                ];
            }
        }

        return [
            'available'       => $totalStock >= $quantity,
            'stock'           => $totalStock,
            'product_offline' => false,
        ];
    }

    private function hasLocalStock(DropshipProductDto $product): bool
    {
        $variants = $product->getVariants();
        if (empty($variants)) {
            return true;
        }
        foreach ($variants as $variant) {
            if ($variant->stock > 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return list<string>
     */
    private function extractKeywords(string $title): array
    {
        $clean = mb_strtolower($title);
        $clean = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $clean) ?: '';
        $parts = preg_split('/\s+/', trim($clean)) ?: [];
        $stopwords = ['para', 'com', 'sem', 'das', 'dos', 'uma', 'uns', 'que', 'por', 'mais', 'novo', 'nova', 'original'];
        $tokens = [];
        foreach ($parts as $p) {
            if (mb_strlen($p) >= 3 && !in_array($p, $stopwords, true)) {
                $tokens[] = $p;
            }
        }
        return array_values(array_unique($tokens));
    }

    private function resolveCacheFile(string $aeProductId): ?string
    {
        $dir = $this->cacheDir;
        if ($dir === null && defined('DOMAIN_SYSTEM_ROOT')) {
            $dir = rtrim(DOMAIN_SYSTEM_ROOT, '/\\') . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'live_stock';
        }
        if ($dir === null || $dir === '') {
            return null;
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'ae_' . $aeProductId . '.json';
    }
}
