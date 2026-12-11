<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Contracts\CurrencyConverterInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductFulfillmentPolicyInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use Throwable;

/**
 * Serviço de sincronização em fila de preços e estoque via API OFICIAL do AliExpress (SRP / DIP).
 * ZERO scraping: consulta exclusivamente `AliExpressApiClientInterface::getProductDetails()`.
 */
final class ProductPriceSyncService
{
    private readonly ProductFulfillmentPolicyInterface $policy;

    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalogRepo,
        private readonly ?AliExpressApiClientInterface $apiClient = null,
        private readonly ?CurrencyConverterInterface $currencyConverter = null,
        ?ProductFulfillmentPolicyInterface $policy = null
    ) {
        $this->policy = $policy ?? new ProductFulfillmentPolicy();
    }

    /**
     * Retorna a fila de produtos publicados elegíveis para verificação de preço/estoque
     * (exclui automaticamente itens de teste SANDBOX_*).
     *
     * @return list<array{id: int, aliexpress_id: string, title: string, current_price_brl: float}>
     */
    public function getPublishedQueue(int $limit = 200): array
    {
        $products = $this->catalogRepo->list(['status' => 'published', 'sort' => 'updated_desc'], max(1, min(500, $limit)), 0);
        $queue = [];

        foreach ($products as $prod) {
            if (!$prod instanceof DropshipProductDto || $prod->id === null) {
                continue;
            }
            if (!$this->policy->allowsAliExpressPriceSync($prod)) {
                continue;
            }
            $numericId = preg_replace('/\D/', '', trim($prod->aliexpressId)) ?: '';
            $queue[] = [
                'id'                => (int)$prod->id,
                'aliexpress_id'     => $numericId,
                'title'             => $prod->title,
                'current_price_brl' => round($prod->salePriceBrl, 2),
            ];
        }

        return $queue;
    }

    /**
     * Consulta o preço e estoque vigentes de 1 produto na API oficial do AliExpress
     * e aplica a regra oficial de markup/margem mínima configurada na loja.
     *
     * @param array<string, mixed> $config
     * @return array{
     *   success: bool,
     *   product_id: int,
     *   title: string,
     *   action: 'updated'|'unchanged'|'paused'|'skipped'|'error',
     *   old_price_brl: float,
     *   new_price_brl: float,
     *   cost_brl: float,
     *   stock: int,
     *   message: string
     * }
     */
    public function syncSingleProduct(int $productId, array $config = []): array
    {
        $prod = $this->catalogRepo->findById($productId);
        if ($prod === null) {
            return $this->result(false, $productId, '', 'error', 0.0, 0.0, 0.0, 0, 'Produto não encontrado no catálogo.');
        }

        if (!$this->policy->allowsAliExpressPriceSync($prod)) {
            $reason = $this->policy->isOwnInventory($prod)
                ? 'Produto de Estoque Próprio (OWN_*) — sincronização AliExpress ignorada.'
                : 'Item Sandbox ignorado.';
            return $this->result(true, $productId, $prod->title, 'skipped', $prod->salePriceBrl, $prod->salePriceBrl, 0.0, 0, $reason);
        }

        $aeId = preg_replace('/\D/', '', trim($prod->aliexpressId)) ?: '';
        if ($aeId === '' || $this->apiClient === null) {
            return $this->result(false, $productId, $prod->title, 'error', $prod->salePriceBrl, $prod->salePriceBrl, 0.0, 0, 'API oficial do AliExpress indisponível ou ID inválido.');
        }

        try {
            $resp = $this->apiClient->getProductDetails($aeId);
            $result = $resp['aliexpress_ds_product_get_response']['result'] ?? ($resp['result'] ?? $resp);
            if (!is_array($result) || empty($result)) {
                return $this->result(false, $productId, $prod->title, 'error', $prod->salePriceBrl, $prod->salePriceBrl, 0.0, 0, 'Sem resposta válida da API oficial do AliExpress.');
            }

            $baseInfo = is_array($result['ae_item_base_info_dto'] ?? null) ? $result['ae_item_base_info_dto'] : [];
            $statusType = strtolower(trim((string)($baseInfo['product_status_type'] ?? ($result['product_status_type'] ?? 'onSelling'))));
            $isActiveOnSupplier = ($statusType === '' || $statusType === 'onselling' || $statusType === 'active');

            $skuList = $result['ae_item_sku_info_dtos']['ae_item_sku_info_d_t_o']
                ?? $result['ae_item_sku_info_dtos']
                ?? [];
            if (!is_array($skuList)) {
                $skuList = [];
            } elseif ($skuList !== [] && !array_is_list($skuList)) {
                $skuList = [$skuList];
            }

            $storeCurrency = \DomainSystem\Plugins\domain_drop\Helpers\StoreRegionResolver::resolveStoreCurrency($this->apiClient);
            $currencySymbol = \DomainSystem\Plugins\domain_drop\Helpers\StoreRegionResolver::currencySymbol($storeCurrency);

            $minPrice = null;
            $detectedSkuCurrency = strtoupper(trim((string)($result['target_sale_price_currency'] ?? ($baseInfo['currency_code'] ?? $storeCurrency))));
            if ($detectedSkuCurrency === 'R$') {
                $detectedSkuCurrency = 'BRL';
            }
            $totalStock = 0;
            foreach ($skuList as $sku) {
                if (!is_array($sku)) {
                    continue;
                }
                $stock = (int)($sku['sku_available_stock'] ?? ($sku['ipm_sku_stock'] ?? 0));
                if ($stock > 0) {
                    $totalStock += $stock;
                }
                $offerPrice = (float)($sku['offer_sale_price'] ?? ($sku['sku_price'] ?? 0.0));
                if ($offerPrice > 0.0 && ($minPrice === null || $offerPrice < $minPrice)) {
                    $minPrice = $offerPrice;
                    if (!empty($sku['currency_code'])) {
                        $detectedSkuCurrency = strtoupper(trim((string)$sku['currency_code']));
                    }
                }
            }

            // Se anúncio foi removido ou estoque zerou no fornecedor -> pausa (draft) automaticamente
            if (!$isActiveOnSupplier || ($skuList !== [] && $totalStock <= 0)) {
                $attrs = $prod->attributes;
                $attrs['auto_paused_at'] = date('Y-m-d H:i:s');
                $attrs['auto_paused_reason'] = !$isActiveOnSupplier ? "supplier_status:{$statusType}" : 'out_of_stock';
                $this->catalogRepo->save($this->cloneWithUpdates($prod, $prod->costPriceUsd, $prod->salePriceBrl, $attrs, 'draft'));

                $reasonMsg = !$isActiveOnSupplier
                    ? "Anúncio indisponível no fornecedor ({$statusType}) — pausado para rascunho."
                    : 'Estoque zerado no fornecedor — pausado para rascunho.';

                return $this->result(true, $productId, $prod->title, 'paused', $prod->salePriceBrl, $prod->salePriceBrl, 0.0, 0, $reasonMsg);
            }

            if ($minPrice === null || $minPrice <= 0.0) {
                return $this->result(true, $productId, $prod->title, 'unchanged', $prod->salePriceBrl, $prod->salePriceBrl, 0.0, $totalStock, 'API não retornou novo preço; mantido valor atual.');
            }

            $markupMultiplier = $this->resolveMarkupMultiplier($config);
            $minMarginLocal = max(0.0, (float)($config['min_profit_margin_brl'] ?? 0.0));

            // Converte apenas se a moeda retornada pelo SKU divergir da moeda base da loja
            if ($detectedSkuCurrency === $storeCurrency) {
                $newCostBrl = round($minPrice, 2);
            } else {
                $fxToStore = ($this->currencyConverter !== null)
                    ? (float)$this->currencyConverter->getExchangeRate($detectedSkuCurrency, $storeCurrency)
                    : 0.0;
                if ($fxToStore <= 0.0) {
                    $fxToStore = ($detectedSkuCurrency === 'USD' && $storeCurrency === 'BRL') ? 5.80 : 1.0;
                }
                $newCostBrl = round($minPrice * $fxToStore, 2);
            }

            if ($detectedSkuCurrency === 'USD') {
                $newCostUsd = round($minPrice, 2);
            } elseif ($storeCurrency === 'USD') {
                $newCostUsd = $newCostBrl;
            } else {
                $usdToStore = ($this->currencyConverter !== null)
                    ? (float)$this->currencyConverter->getExchangeRate('USD', $storeCurrency)
                    : 0.0;
                if ($usdToStore <= 0.0) {
                    $usdToStore = match ($storeCurrency) {
                        'BRL' => 5.80,
                        'EUR' => 0.92,
                        'GBP' => 0.79,
                        default => 1.0,
                    };
                }
                $newCostUsd = round($newCostBrl / $usdToStore, 2);
            }

            $newSaleBrl = round(max($newCostBrl * $markupMultiplier, $newCostBrl + $minMarginLocal), 2);

            if (abs($newSaleBrl - $prod->salePriceBrl) < 0.05 && abs($newCostUsd - $prod->costPriceUsd) < 0.02) {
                return $this->result(
                    true,
                    $productId,
                    $prod->title,
                    'unchanged',
                    $prod->salePriceBrl,
                    $prod->salePriceBrl,
                    $newCostBrl,
                    $totalStock,
                    sprintf('Preço conferido (%s %s) — sem alteração.', $currencySymbol, number_format($prod->salePriceBrl, 2, ',', '.'))
                );
            }

            $attrs = $prod->attributes;
            $attrs['cost_price_brl'] = $newCostBrl;
            $attrs['store_currency'] = $storeCurrency;
            $attrs['price_synced_at'] = date('Y-m-d H:i:s');
            if ($totalStock > 0) {
                $attrs['stock_quantity'] = $totalStock;
            }

            $this->catalogRepo->save($this->cloneWithUpdates($prod, $newCostUsd, $newSaleBrl, $attrs, $prod->status));

            return $this->result(
                true,
                $productId,
                $prod->title,
                'updated',
                $prod->salePriceBrl,
                $newSaleBrl,
                $newCostBrl,
                $totalStock,
                sprintf(
                    'Atualizado: %s %s → %s %s (custo fornecedor %s %s)',
                    $currencySymbol,
                    number_format($prod->salePriceBrl, 2, ',', '.'),
                    $currencySymbol,
                    number_format($newSaleBrl, 2, ',', '.'),
                    $currencySymbol,
                    number_format($newCostBrl, 2, ',', '.')
                )
            );
        } catch (Throwable $e) {
            return $this->result(false, $productId, $prod->title, 'error', $prod->salePriceBrl, $prod->salePriceBrl, 0.0, 0, 'Erro API AliExpress: ' . $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private function resolveMarkupMultiplier(array $config): float
    {
        $raw = (float)($config['default_markup_percent'] ?? $config['markup_percent'] ?? $config['markup'] ?? 100.0);
        if ($raw > 0.0 && $raw < 10.0) {
            return $raw;
        }
        if ($raw >= 10.0) {
            return 1.0 + ($raw / 100.0);
        }
        return 2.0;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function cloneWithUpdates(
        DropshipProductDto $p,
        float $costUsd,
        float $saleBrl,
        array $attributes,
        string $status
    ): DropshipProductDto {
        return new DropshipProductDto(
            aliexpressId: $p->aliexpressId,
            title: $p->title,
            slug: $p->slug,
            costPriceUsd: $costUsd,
            salePriceBrl: $saleBrl,
            mainImageUrl: $p->mainImageUrl,
            images: $p->images,
            category: $p->category,
            description: $p->description,
            rating: $p->rating,
            ordersCount: $p->ordersCount,
            attributes: $attributes,
            status: $status,
            id: $p->id
        );
    }

    /**
     * @return array{success: bool, product_id: int, title: string, action: 'updated'|'unchanged'|'paused'|'skipped'|'error', old_price_brl: float, new_price_brl: float, cost_brl: float, stock: int, message: string}
     */
    private function result(
        bool $success,
        int $productId,
        string $title,
        string $action,
        float $oldPrice,
        float $newPrice,
        float $costBrl,
        int $stock,
        string $message
    ): array {
        return [
            'success'       => $success,
            'product_id'    => $productId,
            'title'         => $title,
            'action'        => $action,
            'old_price_brl' => round($oldPrice, 2),
            'new_price_brl' => round($newPrice, 2),
            'cost_brl'      => round($costBrl, 2),
            'stock'         => $stock,
            'message'       => $message,
        ];
    }
}
