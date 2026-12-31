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
     * Retorna a fila completa da esteira (publicados + rascunhos importados por Link/ID),
     * excluindo automaticamente itens SANDBOX_* e Estoque Próprio OWN_*.
     *
     * @return list<array{id: int, aliexpress_id: string, title: string, status: string, current_price_brl: float}>
     */
    public function getCatalogQueue(int $limit = 200, bool $includeDrafts = true): array
    {
        $filters = ['sort' => 'updated_desc'];
        if (!$includeDrafts) {
            $filters['status'] = 'published';
        }
        $products = $this->catalogRepo->list($filters, max(1, min(500, $limit)), 0);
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
                'status'            => $prod->status,
                'current_price_brl' => round($prod->salePriceBrl, 2),
            ];
        }

        return $queue;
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
            $firstSkuId = '';
            /** @var array<string, int> $skuStockMap */
            $skuStockMap = [];
            /** @var array<string, float> $skuPriceMap */
            $skuPriceMap = [];
            foreach ($skuList as $sku) {
                if (!is_array($sku)) {
                    continue;
                }
                $stock = (int)($sku['sku_available_stock'] ?? ($sku['ipm_sku_stock'] ?? 0));
                $skuIdStr = trim((string)($sku['sku_id'] ?? ($sku['id'] ?? '')));
                if ($skuIdStr !== '' && $firstSkuId === '') {
                    $firstSkuId = $skuIdStr;
                }
                if ($skuIdStr !== '' && $stock >= 0) {
                    $skuStockMap[$skuIdStr] = $stock;
                }
                if ($stock > 0) {
                    $totalStock += $stock;
                }
                $offerPrice = (float)($sku['offer_sale_price'] ?? ($sku['sku_price'] ?? 0.0));
                if ($offerPrice > 0.0) {
                    if ($skuIdStr !== '') {
                        $skuPriceMap[$skuIdStr] = $offerPrice;
                    }
                    if ($minPrice === null || $offerPrice < $minPrice) {
                        $minPrice = $offerPrice;
                        if (!empty($sku['currency_code'])) {
                            $detectedSkuCurrency = strtoupper(trim((string)$sku['currency_code']));
                        }
                    }
                }
            }

            // Extrai prazo estimado de entrega da resposta oficial da API (e fallback via aliexpress.ds.freight.query)
            $logisticsDto = is_array($result['ae_item_logistics_info_dto'] ?? null)
                ? $result['ae_item_logistics_info_dto']
                : (is_array($result['logistics_info_dto'] ?? null) ? $result['logistics_info_dto'] : []);
            $rawDeliveryDays = (int)($logisticsDto['delivery_time'] ?? ($baseInfo['delivery_time'] ?? ($result['delivery_time'] ?? 0)));
            $deliveryEstimate = '';
            if ($rawDeliveryDays > 0 && $rawDeliveryDays <= 120) {
                $deliveryEstimate = $rawDeliveryDays === 1
                    ? 'Entrega estimada em 1 dia útil'
                    : "Entrega estimada em até {$rawDeliveryDays} dias";
            }
            if ($deliveryEstimate === '' && method_exists($this->apiClient, 'queryFreight')) {
                $deliveryEstimate = $this->resolveDeliveryEstimateFromFreight($aeId, $firstSkuId);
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

            $markupInfo = $this->resolveProductMarkup($prod, $config);
            $markupMultiplier = $markupInfo['multiplier'];
            $hasCustomMarkup = $markupInfo['is_custom'];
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

            $prevCostBrl = isset($prod->attributes['cost_price_brl']) ? (float)$prod->attributes['cost_price_brl'] : 0.0;
            $supplierCostChanged = ($prevCostBrl <= 0.0) || (abs($newCostBrl - $prevCostBrl) >= 0.05);

            if ($hasCustomMarkup) {
                // Preserva o percentual individual definido pelo lojista (ex: 30%).
                // Se o custo do fornecedor não mudou, mantém o preço de venda exato sem deriva de centavos.
                $newSaleBrl = $supplierCostChanged
                    ? round($newCostBrl * $markupMultiplier, 2)
                    : round($prod->salePriceBrl, 2);
            } else {
                $newSaleBrl = round(max($newCostBrl * $markupMultiplier, $newCostBrl + $minMarginLocal), 2);
            }

            $priceChanged = (abs($newSaleBrl - $prod->salePriceBrl) >= 0.05 || abs($newCostUsd - $prod->costPriceUsd) >= 0.02 || ($prevCostBrl > 0.0 && abs($newCostBrl - $prevCostBrl) >= 0.05));
            $prevStock = isset($prod->attributes['stock_quantity']) ? (int)$prod->attributes['stock_quantity'] : -1;
            $stockChanged = ($totalStock > 0 && $totalStock !== $prevStock);
            $prevDelivery = trim((string)($prod->attributes['delivery_estimate'] ?? ''));
            $deliveryChanged = ($deliveryEstimate !== '' && $deliveryEstimate !== $prevDelivery);

            if (!$priceChanged && !$stockChanged && !$deliveryChanged) {
                return $this->result(
                    true,
                    $productId,
                    $prod->title,
                    'unchanged',
                    $prod->salePriceBrl,
                    $prod->salePriceBrl,
                    $newCostBrl,
                    $totalStock,
                    sprintf(
                        'Conferido (%s %s | Estoque: %d un.%s) — sem alteração.',
                        $currencySymbol,
                        number_format($prod->salePriceBrl, 2, ',', '.'),
                        $totalStock,
                        $prevDelivery !== '' ? " | {$prevDelivery}" : ''
                    )
                );
            }

            $attrs = $prod->attributes;
            $attrs['cost_price_brl'] = $newCostBrl;
            $attrs['store_currency'] = $storeCurrency;
            $attrs['price_synced_at'] = date('Y-m-d H:i:s');
            if ($hasCustomMarkup) {
                $attrs['custom_markup_multiplier'] = round($markupMultiplier, 4);
                $attrs['custom_markup_percent'] = round(($markupMultiplier - 1.0) * 100.0, 2);
            }
            if ($totalStock > 0) {
                $attrs['stock_quantity'] = $totalStock;
            }
            if ($deliveryEstimate !== '') {
                $attrs['delivery_estimate'] = $deliveryEstimate;
            }
            // Sincroniza estoque e preço individual de cada variação quando casar pelo sku_id
            if (($skuStockMap !== [] || $skuPriceMap !== []) && !empty($attrs['variants']) && is_array($attrs['variants'])) {
                $fxRatio = ($minPrice > 0.0) ? ($newCostBrl / $minPrice) : 1.0;
                foreach ($attrs['variants'] as $vIdx => $vRow) {
                    if (!is_array($vRow)) {
                        continue;
                    }
                    $vSkuId = trim((string)($vRow['sku_id'] ?? ($vRow['id'] ?? '')));
                    if ($vSkuId !== '' && array_key_exists($vSkuId, $skuStockMap)) {
                        $attrs['variants'][$vIdx]['stock'] = $skuStockMap[$vSkuId];
                    }
                    if ($vSkuId !== '' && array_key_exists($vSkuId, $skuPriceMap) && $supplierCostChanged) {
                        $vCostLocal = round($skuPriceMap[$vSkuId] * $fxRatio, 2);
                        $vSaleLocal = $hasCustomMarkup
                            ? round($vCostLocal * $markupMultiplier, 2)
                            : round(max($vCostLocal * $markupMultiplier, $vCostLocal + $minMarginLocal), 2);
                        if (array_key_exists('price_brl', $vRow)) {
                            $attrs['variants'][$vIdx]['price_brl'] = $vSaleLocal;
                        }
                        if (array_key_exists('sale_price_brl', $vRow)) {
                            $attrs['variants'][$vIdx]['sale_price_brl'] = $vSaleLocal;
                        }
                        if (array_key_exists('price', $vRow)) {
                            $attrs['variants'][$vIdx]['price'] = $vSaleLocal;
                        }
                    }
                }
            }

            $finalCostUsd = $priceChanged ? $newCostUsd : $prod->costPriceUsd;
            $finalSaleBrl = $priceChanged ? $newSaleBrl : $prod->salePriceBrl;

            // Se o produto tem desconto promocional (De/Por) e o preço de venda mudou, mantém o percentual de desconto coerente
            $promoPct = isset($attrs['promo_discount_percent']) ? (float)$attrs['promo_discount_percent'] : 0.0;
            if ($promoPct > 0.0 && $promoPct < 90.0 && abs($finalSaleBrl - $prod->salePriceBrl) >= 0.05) {
                $attrs['preco_original_brl'] = round($finalSaleBrl / (1.0 - ($promoPct / 100.0)), 2);
            }

            $this->catalogRepo->save($this->cloneWithUpdates($prod, $finalCostUsd, $finalSaleBrl, $attrs, $prod->status));

            $parts = [];
            if ($priceChanged) {
                $parts[] = sprintf(
                    'Preço: %s %s → %s %s',
                    $currencySymbol,
                    number_format($prod->salePriceBrl, 2, ',', '.'),
                    $currencySymbol,
                    number_format($finalSaleBrl, 2, ',', '.')
                );
            }
            if ($stockChanged) {
                $parts[] = "Estoque: {$totalStock} un.";
            }
            if ($deliveryChanged) {
                $parts[] = $deliveryEstimate;
            }

            return $this->result(
                true,
                $productId,
                $prod->title,
                'updated',
                $prod->salePriceBrl,
                $finalSaleBrl,
                $newCostBrl,
                $totalStock,
                'Atualizado (' . implode(' | ', $parts) . ')'
            );
        } catch (Throwable $e) {
            return $this->result(false, $productId, $prod->title, 'error', $prod->salePriceBrl, $prod->salePriceBrl, 0.0, 0, 'Erro API AliExpress: ' . $e->getMessage());
        }
    }

    /**
     * Consulta `aliexpress.ds.freight.query` para obter o prazo real de entrega ao país da loja
     * quando `aliexpress.ds.product.get` não informar `delivery_time`. Isolado em try/catch.
     */
    private function resolveDeliveryEstimateFromFreight(string $aeId, string $selectedSkuId): string
    {
        try {
            $storeCountry = \DomainSystem\Plugins\domain_drop\Helpers\StoreRegionResolver::resolveStoreCountry($this->apiClient);
            $freightReq = [
                'productId'     => $aeId,
                'shipToCountry' => $storeCountry,
                'quantity'      => 1,
            ];
            if ($selectedSkuId !== '') {
                $freightReq['selectedSkuId'] = $selectedSkuId;
            }

            $freightRes = $this->apiClient->queryFreight($freightReq);
            if (!is_array($freightRes) || $freightRes === []) {
                return '';
            }

            $opts = $freightRes['delivery_options']['delivery_option_d_t_o']
                ?? ($freightRes['delivery_options']
                ?? ($freightRes['aeop_freight_calculate_result_for_buyer_d_t_o_list'] ?? []));
            if (!is_array($opts) || $opts === []) {
                return '';
            }
            if (!array_is_list($opts)) {
                $opts = [$opts];
            }

            foreach ($opts as $opt) {
                if (!is_array($opt)) {
                    continue;
                }
                $minDays = (int)($opt['min_delivery_days'] ?? 0);
                $maxDays = (int)($opt['max_delivery_days'] ?? ($opt['guaranteed_delivery_days'] ?? ($opt['delivery_time'] ?? 0)));

                if ($minDays > 0 && $maxDays > $minDays && $maxDays <= 120) {
                    return "Entrega estimada: {$minDays} a {$maxDays} dias";
                }
                if ($maxDays > 0 && $maxDays <= 120) {
                    return $maxDays === 1
                        ? 'Entrega estimada em 1 dia útil'
                        : "Entrega estimada em até {$maxDays} dias";
                }

                $desc = trim(strip_tags((string)($opt['delivery_date_desc'] ?? ($opt['estimated_delivery_time'] ?? ''))));
                if ($desc !== '') {
                    if (preg_match('/(\d{1,3})\s*[-a–]\s*(\d{1,3})/u', $desc, $m)) {
                        $d1 = (int)$m[1];
                        $d2 = (int)$m[2];
                        if ($d1 > 0 && $d2 > $d1 && $d2 <= 120) {
                            return "Entrega estimada: {$d1} a {$d2} dias";
                        }
                    }
                    if (preg_match('/^(\d{1,3})\s*(?:days?|dias?)/i', $desc, $m)) {
                        $d = (int)$m[1];
                        if ($d > 0 && $d <= 120) {
                            return $d === 1
                                ? 'Entrega estimada em 1 dia útil'
                                : "Entrega estimada em até {$d} dias";
                        }
                    }
                    return mb_substr($desc, 0, 60);
                }
            }
        } catch (Throwable) {
            // Falha silenciosa: preserva o prazo anterior sem interromper a sincronização de preço/estoque
        }

        return '';
    }

    /**
     * Resolve o multiplicador de markup respeitando primeiro o percentual individual do produto:
     * 1) `custom_markup_multiplier` ou `custom_markup_percent` salvo manualmente pelo lojista;
     * 2) Razão existente `salePriceBrl / cost_price_brl` do próprio produto (protege itens já editados);
     * 3) Fallback para o markup global da loja apenas em produtos sem custo local anterior.
     *
     * @param array<string, mixed> $config
     * @return array{multiplier: float, is_custom: bool}
     */
    private function resolveProductMarkup(DropshipProductDto $prod, array $config): array
    {
        $attrs = $prod->attributes;

        if (isset($attrs['custom_markup_multiplier']) && is_numeric($attrs['custom_markup_multiplier'])) {
            $mult = (float)$attrs['custom_markup_multiplier'];
            if ($mult >= 1.0) {
                return ['multiplier' => round($mult, 4), 'is_custom' => true];
            }
        }

        if (isset($attrs['custom_markup_percent']) && is_numeric($attrs['custom_markup_percent'])) {
            $pct = (float)$attrs['custom_markup_percent'];
            if ($pct >= 0.0) {
                return ['multiplier' => round(1.0 + ($pct / 100.0), 4), 'is_custom' => true];
            }
        }

        $prevCostBrl = isset($attrs['cost_price_brl']) && is_numeric($attrs['cost_price_brl'])
            ? (float)$attrs['cost_price_brl']
            : 0.0;
        if ($prevCostBrl > 0.0 && $prod->salePriceBrl > 0.0) {
            $inferred = round($prod->salePriceBrl / $prevCostBrl, 4);
            if ($inferred >= 1.0) {
                return ['multiplier' => $inferred, 'is_custom' => true];
            }
        }

        return [
            'multiplier' => $this->resolveMarkupMultiplier($config),
            'is_custom'  => false,
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function resolveMarkupMultiplier(array $config): float
    {
        if (isset($config['default_markup_percent']) && is_numeric($config['default_markup_percent'])) {
            $pct = (float)$config['default_markup_percent'];
            return $pct >= 0.0 ? round(1.0 + ($pct / 100.0), 4) : 2.0;
        }
        if (isset($config['markup_percent']) && is_numeric($config['markup_percent'])) {
            $pct = (float)$config['markup_percent'];
            return $pct >= 0.0 ? round(1.0 + ($pct / 100.0), 4) : 2.0;
        }
        $raw = (float)($config['markup'] ?? 100.0);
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
