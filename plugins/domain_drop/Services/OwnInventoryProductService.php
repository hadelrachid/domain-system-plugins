<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Plugins\domain_drop\Contracts\CurrencyConverterInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\OwnInventoryServiceInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductFulfillmentPolicyInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use DomainSystem\Plugins\domain_drop\DTO\OwnProductInputDto;
use DomainSystem\Plugins\domain_drop\DTO\StockAdjustmentResultDto;
use InvalidArgumentException;
use RuntimeException;

/**
 * Serviço de cadastro, edição e controle de estoque de produtos físicos próprios (OWN_*) (SRP / DIP).
 */
final class OwnInventoryProductService implements OwnInventoryServiceInterface
{
    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalogRepo,
        private readonly ProductFulfillmentPolicyInterface $policy,
        private readonly ?CurrencyConverterInterface $currencyConverter = null
    ) {
    }

    public function createOwnProduct(OwnProductInputDto $input): DropshipProductDto
    {
        $this->validateInput($input);

        $externalId = 'OWN_' . strtoupper(bin2hex(random_bytes(5)));
        $slug = $this->buildUniqueSlug($input->title, $externalId);
        $costUsd = $this->convertCostBrlToUsd($input->costPriceBrl);

        $attributes = $this->buildAttributes($input, []);
        $status = ($input->stockQuantity <= 0) ? 'draft' : $input->status;

        $dto = new DropshipProductDto(
            aliexpressId: $externalId,
            title: $input->title,
            slug: $slug,
            costPriceUsd: $costUsd,
            salePriceBrl: round($input->salePriceBrl, 2),
            mainImageUrl: $input->mainImageUrl,
            images: $input->images,
            category: $input->category,
            description: $input->description,
            rating: 5.0,
            ordersCount: 0,
            attributes: $attributes,
            status: $status
        );

        $savedId = $this->catalogRepo->save($dto);
        $persisted = $this->catalogRepo->findById($savedId);

        if ($persisted !== null) {
            return $persisted;
        }

        return new DropshipProductDto(
            aliexpressId: $dto->aliexpressId,
            title: $dto->title,
            slug: $dto->slug,
            costPriceUsd: $dto->costPriceUsd,
            salePriceBrl: $dto->salePriceBrl,
            mainImageUrl: $dto->mainImageUrl,
            images: $dto->images,
            category: $dto->category,
            description: $dto->description,
            rating: $dto->rating,
            ordersCount: $dto->ordersCount,
            attributes: $dto->attributes,
            status: $dto->status,
            id: $savedId
        );
    }

    public function updateOwnProduct(int $id, OwnProductInputDto $input): DropshipProductDto
    {
        $this->validateInput($input);

        $existing = $this->catalogRepo->findById($id);
        if ($existing === null) {
            throw new RuntimeException("Produto próprio #{$id} não encontrado.");
        }
        if (!$this->policy->isOwnInventory($existing)) {
            throw new InvalidArgumentException("Produto #{$id} não é um item de Estoque Próprio (OWN_*).");
        }

        $costUsd = $this->convertCostBrlToUsd($input->costPriceBrl);
        $attributes = $this->buildAttributes($input, $existing->attributes);
        $status = ($input->stockQuantity <= 0) ? 'draft' : $input->status;

        $updated = new DropshipProductDto(
            aliexpressId: $existing->aliexpressId,
            title: $input->title,
            slug: $existing->slug,
            costPriceUsd: $costUsd,
            salePriceBrl: round($input->salePriceBrl, 2),
            mainImageUrl: $input->mainImageUrl !== '' ? $input->mainImageUrl : $existing->mainImageUrl,
            images: $input->images !== [] ? $input->images : $existing->images,
            category: $input->category,
            description: $input->description !== '' ? $input->description : $existing->description,
            rating: $existing->rating,
            ordersCount: $existing->ordersCount,
            attributes: $attributes,
            status: $status,
            id: $existing->id,
            updatedAt: $existing->updatedAt,
            createdAt: $existing->createdAt
        );

        $this->catalogRepo->save($updated);

        return $this->catalogRepo->findById($id) ?? $updated;
    }

    public function decrementStockOnPayment(
        int $productId,
        int $qty,
        ?string $variantSku = null,
        ?string $orderRef = null
    ): StockAdjustmentResultDto {
        $qty = max(1, $qty);
        $lockHandle = $this->acquireProductStockLock($productId);

        try {
            $product = $this->catalogRepo->findById($productId);

            if ($product === null) {
                return new StockAdjustmentResultDto(false, $productId, 0, 0, false, 'Produto não encontrado.');
            }

            if (!$this->policy->isOwnInventory($product)) {
                return new StockAdjustmentResultDto(false, $productId, 0, 0, false, 'Produto não é de estoque próprio (OWN_*).');
            }

            $attrs = $product->attributes;
            $previousStock = max(0, (int)($attrs['stock_quantity'] ?? 0));
            $skuNormalized = trim((string)($variantSku ?? ''));
            $cleanOrderRef = trim((string)($orderRef ?? ''));
            $idempotencyKey = $cleanOrderRef !== '' ? ($cleanOrderRef . '|' . strtolower($skuNormalized)) : '';

            // Idempotência: evita dupla baixa se o evento payment.approved for reentregue
            $appliedLedger = is_array($attrs['stock_decrements'] ?? null) ? $attrs['stock_decrements'] : [];
            if ($idempotencyKey !== '' && isset($appliedLedger[$idempotencyKey])) {
                return new StockAdjustmentResultDto(
                    true,
                    $productId,
                    $previousStock,
                    $previousStock,
                    false,
                    'Baixa já aplicada anteriormente para este pedido (idempotente).'
                );
            }

            // Atualiza estoque da variação correspondente, se existir
            if ($skuNormalized !== '' && !empty($attrs['variants']) && is_array($attrs['variants'])) {
                $variantTotal = 0;
                $matched = false;
                foreach ($attrs['variants'] as $idx => $variant) {
                    if (!is_array($variant)) {
                        continue;
                    }
                    $vSku = trim((string)($variant['sku'] ?? ($variant['id'] ?? '')));
                    $vStock = max(0, (int)($variant['stock'] ?? 0));
                    if (!$matched && $vSku !== '' && strcasecmp($vSku, $skuNormalized) === 0) {
                        $vStock = max(0, $vStock - $qty);
                        $attrs['variants'][$idx]['stock'] = $vStock;
                        $matched = true;
                    }
                    $variantTotal += $vStock;
                }
                if ($matched) {
                    $newStock = $variantTotal;
                } else {
                    $newStock = max(0, $previousStock - $qty);
                }
            } else {
                $newStock = max(0, $previousStock - $qty);
            }

            $attrs['stock_quantity'] = $newStock;
            $attrs['last_stock_decrement_at'] = date('Y-m-d H:i:s');
            if ($idempotencyKey !== '') {
                $appliedLedger[$idempotencyKey] = [
                    'qty' => $qty,
                    'at'  => date('c'),
                ];
                if (count($appliedLedger) > 200) {
                    $appliedLedger = array_slice($appliedLedger, -200, null, true);
                }
                $attrs['stock_decrements'] = $appliedLedger;
            }

            $autoPaused = false;
            $newStatus = $product->status;
            if ($newStock <= 0 && $product->status === 'published') {
                $newStatus = 'draft';
                $autoPaused = true;
                $attrs['auto_paused_at'] = date('Y-m-d H:i:s');
                $attrs['auto_paused_reason'] = 'own_stock_depleted';
            }

            $updated = new DropshipProductDto(
                aliexpressId: $product->aliexpressId,
                title: $product->title,
                slug: $product->slug,
                costPriceUsd: $product->costPriceUsd,
                salePriceBrl: $product->salePriceBrl,
                mainImageUrl: $product->mainImageUrl,
                images: $product->images,
                category: $product->category,
                description: $product->description,
                rating: $product->rating,
                ordersCount: $product->ordersCount + $qty,
                attributes: $attrs,
                status: $newStatus,
                id: $product->id,
                updatedAt: $product->updatedAt,
                createdAt: $product->createdAt
            );

            $this->catalogRepo->save($updated);

            $msg = $autoPaused
                ? "Estoque próprio zerado ({$previousStock} → 0). Produto pausado automaticamente para rascunho."
                : "Estoque próprio atualizado ({$previousStock} → {$newStock}).";

            return new StockAdjustmentResultDto(true, $productId, $previousStock, $newStock, $autoPaused, $msg);
        } finally {
            $this->releaseProductStockLock($lockHandle);
        }
    }

    /**
     * @return resource|null
     */
    private function acquireProductStockLock(int $productId)
    {
        $root = defined('DOMAIN_SYSTEM_ROOT') ? rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') : sys_get_temp_dir();
        $dir = $root . '/storage/cache/own_stock_locks';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $fp = @fopen($dir . '/product_' . $productId . '.lock', 'c+');
        if ($fp === false) {
            return null;
        }
        @flock($fp, LOCK_EX);
        return $fp;
    }

    /**
     * @param resource|null $fp
     */
    private function releaseProductStockLock($fp): void
    {
        if (is_resource($fp)) {
            @flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    private function validateInput(OwnProductInputDto $input): void
    {
        if (mb_strlen(trim($input->title)) < 3) {
            throw new InvalidArgumentException('Informe um título com pelo menos 3 caracteres para o produto próprio.');
        }
        if ($input->salePriceBrl <= 0.0) {
            throw new InvalidArgumentException('O preço de venda (R$) deve ser maior que zero.');
        }
        if ($input->stockQuantity < 0) {
            throw new InvalidArgumentException('A quantidade em estoque não pode ser negativa.');
        }
    }

    private function convertCostBrlToUsd(float $costBrl): float
    {
        if ($costBrl <= 0.0) {
            return 0.0;
        }
        $rate = $this->currencyConverter !== null ? (float)$this->currencyConverter->getExchangeRate('USD', 'BRL') : 0.0;
        if ($rate <= 0.0) {
            $rate = 5.80;
        }
        return round($costBrl / $rate, 2);
    }

    private function buildUniqueSlug(string $title, string $externalId): string
    {
        $slug = mb_strtolower($title, 'UTF-8');
        $trans = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $slug);
        if (is_string($trans) && $trans !== '') {
            $slug = $trans;
        }
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?: 'produto-proprio';
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = 'produto-proprio';
        }
        $suffix = strtolower(substr(preg_replace('/[^A-Za-z0-9]/', '', $externalId) ?: 'own', -6));
        return substr($slug, 0, 70) . '-' . $suffix;
    }

    /**
     * @param array<string, mixed> $existingAttrs
     * @return array<string, mixed>
     */
    private function buildAttributes(OwnProductInputDto $input, array $existingAttrs): array
    {
        $attrs = $existingAttrs;
        $attrs['fulfillment_mode'] = ProductFulfillmentPolicyInterface::ORIGIN_OWN_INVENTORY;
        $attrs['ship_from'] = 'BR';
        $attrs['origem_brasil'] = true;
        $attrs['origem_china'] = false;
        $attrs['manual_price_override'] = true;
        $attrs['stock_quantity'] = $input->stockQuantity;
        $attrs['supplier_cost_brl'] = round($input->costPriceBrl, 2);
        $attrs['seller_name'] = $input->sellerName;
        $attrs['store_name'] = $input->sellerName;
        $attrs['store_country'] = 'BR';
        $attrs['free_shipping'] = $input->freeShipping;
        $attrs['shipping_brl'] = $input->freeShipping ? 0.0 : round($input->shippingBrl, 2);

        if ($input->eanCode !== '') {
            $attrs['ean_code'] = $input->eanCode;
        }

        if ($input->compareAtPriceBrl > $input->salePriceBrl) {
            $attrs['compare_at_price_brl'] = round($input->compareAtPriceBrl, 2);
            $attrs['promo_discount_pct'] = (int)round((1 - ($input->salePriceBrl / $input->compareAtPriceBrl)) * 100);
        } else {
            unset($attrs['compare_at_price_brl'], $attrs['promo_discount_pct']);
        }

        if ($input->variants !== []) {
            $attrs['variants'] = $input->variants;
        }

        if ($input->stockQuantity > 0 && ($attrs['auto_paused_reason'] ?? '') === 'own_stock_depleted') {
            unset($attrs['auto_paused_reason'], $attrs['auto_paused_at']);
        }

        return $attrs;
    }
}
