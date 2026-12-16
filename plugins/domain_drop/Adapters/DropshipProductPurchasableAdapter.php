<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Adapters;

use DomainSystem\Plugins\commerce\Contracts\PurchasableItemInterface;
use DomainSystem\Plugins\commerce\Contracts\SellerAwarePurchasableInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use DomainSystem\Plugins\domain_drop\DTO\ProductVariantDto;

/**
 * Adaptador que transforma um Produto do DomainDrop (ou uma SKU específica) em um Item Vendável do Commerce (Padrão Adapter / DIP / ISP).
 */
class DropshipProductPurchasableAdapter implements PurchasableItemInterface, SellerAwarePurchasableInterface
{
    private readonly ?ProductVariantDto $variant;
    private readonly bool $invalidSkuRequested;

    public function __construct(
        private readonly DropshipProductDto $product,
        ProductVariantDto|string|null $variantOrSku = null
    ) {
        if ($variantOrSku instanceof ProductVariantDto) {
            $this->variant = $variantOrSku;
            $this->invalidSkuRequested = false;
        } elseif (is_string($variantOrSku) && trim($variantOrSku) !== '') {
            $this->variant = $this->product->findVariantBySku(trim($variantOrSku));
            $this->invalidSkuRequested = ($this->variant === null);
        } else {
            $this->variant = null;
            $this->invalidSkuRequested = false;
        }
    }

    public function getId(): int
    {
        return (int)($this->product->id ?? 0);
    }

    public function getItemType(): string
    {
        return 'dropship_product';
    }

    public function getTitle(): string
    {
        if ($this->variant !== null) {
            $label = $this->variant->getShortLabel();
            if ($label !== '') {
                return $this->product->title . ' — ' . $label;
            }
        }

        return $this->product->title;
    }

    public function getPrice(): float
    {
        if ($this->variant !== null && $this->variant->priceBrl > 0.0) {
            return $this->variant->priceBrl;
        }

        return $this->product->salePriceBrl;
    }

    public function isAvailable(): bool
    {
        if ($this->invalidSkuRequested) {
            return false;
        }

        if ($this->variant !== null && $this->variant->stock <= 0) {
            return false;
        }

        if ($this->variant === null && !$this->requiresVariantSelection()) {
            $stock = $this->getAvailableStock();
            if ($stock !== null && $stock <= 0) {
                return false;
            }
        }

        return in_array($this->product->status, ['published', 'active'], true);
    }

    /**
     * Garantia contratual estrita para confirmação de compra/checkout:
     * exige SKU válida quando o produto possui variantes.
     */
    public function canConfirmPurchase(): bool
    {
        if (!$this->isAvailable()) {
            return false;
        }
        if ($this->requiresVariantSelection() && $this->variant === null) {
            return false;
        }
        return true;
    }

    /**
     * Indica se uma SKU explícita foi informada no checkout e não existe no produto.
     */
    public function hasInvalidSku(): bool
    {
        return $this->invalidSkuRequested;
    }

    /**
     * Indica se o produto possui variantes e portanto exige seleção de SKU válida.
     */
    public function requiresVariantSelection(): bool
    {
        return count($this->product->getVariants()) > 0;
    }

    /**
     * Retorna o estoque disponível da variante selecionada (ou do produto, se rastreado).
     * Retorna null quando não há controle numérico de estoque para o item sem variante.
     */
    public function getAvailableStock(): ?int
    {
        if ($this->variant !== null) {
            return max(0, (int)$this->variant->stock);
        }

        $attrs = is_array($this->product->attributes) ? $this->product->attributes : [];
        if (isset($attrs['stock']) && is_numeric($attrs['stock'])) {
            return max(0, (int)$attrs['stock']);
        }

        return null;
    }

    /**
     * Retorna o snapshot tri-estado de origem do produto no momento do checkout ('BR', 'CN' ou 'UNKNOWN').
     */
    public function getOriginSnapshot(): string
    {
        $sellerInfo = $this->product->getSellerInfo();
        $attrs = is_array($this->product->attributes) ? $this->product->attributes : [];
        $shipFrom = strtoupper(trim((string)($attrs['ship_from'] ?? ($sellerInfo['ship_from'] ?? ''))));

        if (!empty($sellerInfo['is_brazil']) || !empty($attrs['origem_brasil']) || $shipFrom === 'BR') {
            return 'BR';
        }

        if (!empty($attrs['origem_china']) || $shipFrom === 'CN') {
            return 'CN';
        }

        return 'UNKNOWN';
    }

    public function getDescription(): string
    {
        if ($this->variant !== null) {
            $optionsDesc = $this->variant->getFormattedOptions();
            if ($optionsDesc !== '') {
                return "[Variação: {$optionsDesc}]\n\n" . $this->product->description;
            }
        }

        return $this->product->description;
    }

    public function getThumbnailUrl(): ?string
    {
        if ($this->variant !== null && !empty($this->variant->imageUrl)) {
            return $this->variant->imageUrl;
        }

        return $this->product->mainImageUrl;
    }

    public function getSellerInfo(): array
    {
        return $this->product->getSellerInfo();
    }

    public function getProduct(): DropshipProductDto
    {
        return $this->product;
    }

    public function getVariant(): ?ProductVariantDto
    {
        return $this->variant;
    }

    /**
     * Retorna o peso unitário estimado em gramas para fins de cálculo de frete.
     */
    public function getWeightInGrams(): int
    {
        return $this->product->getEstimatedWeightInGrams();
    }

    /**
     * Indica se o produto possui frete padrão gratuito conforme política configurada no Admin.
     */
    public function isFreeShipping(): bool
    {
        $attrs = is_array($this->product->attributes) ? $this->product->attributes : [];
        if (isset($attrs['frete_tipo']) && in_array($attrs['frete_tipo'], ['pago', 'expresso'], true)) {
            return false;
        }
        return !isset($attrs['frete_gratis']) || (bool)$attrs['frete_gratis'];
    }

    /**
     * Retorna o valor do frete padrão (0.00 quando grátis, ou frete_valor quando pago).
     */
    public function getStandardShippingPrice(): float
    {
        if ($this->isFreeShipping()) {
            return 0.0;
        }
        $attrs = is_array($this->product->attributes) ? $this->product->attributes : [];
        return round(max(0.0, (float)($attrs['frete_valor'] ?? 0.0)), 2);
    }

    /**
     * Calcula o frete expresso conforme faixas de peso dos Correios e quantidade comprada.
     */
    public function getExpressShippingPrice(int $quantity = 1): float
    {
        return $this->product->calculateExpressShippingPrice($quantity);
    }

    /**
     * Retorna o peso formatado (ex: "200g", "1,2 kg").
     */
    public function getFormattedWeight(int $quantity = 1): string
    {
        return $this->product->getFormattedWeight($quantity);
    }
}
