<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Plugins\domain_drop\Contracts\ProductFulfillmentPolicyInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;

/**
 * Implementação padrão da política de fulfillment híbrido (Dropshipping + Estoque Próprio OWN_* + Sandbox).
 */
final class ProductFulfillmentPolicy implements ProductFulfillmentPolicyInterface
{
    public function classify(DropshipProductDto $product): string
    {
        $byId = $this->classifyByExternalId($product->aliexpressId);
        if ($byId !== self::ORIGIN_DROPSHIP) {
            return $byId;
        }

        $mode = strtolower(trim((string)($product->attributes['fulfillment_mode'] ?? '')));
        if ($mode === self::ORIGIN_OWN_INVENTORY) {
            return self::ORIGIN_OWN_INVENTORY;
        }

        return self::ORIGIN_DROPSHIP;
    }

    public function classifyByExternalId(string $externalId): string
    {
        $normalized = strtoupper(trim($externalId));
        if ($normalized !== '') {
            if (str_starts_with($normalized, 'OWN_')) {
                return self::ORIGIN_OWN_INVENTORY;
            }
            if (str_starts_with($normalized, 'SANDBOX_')) {
                return self::ORIGIN_SANDBOX;
            }
        }

        return self::ORIGIN_DROPSHIP;
    }

    public function isDropship(DropshipProductDto $product): bool
    {
        return $this->classify($product) === self::ORIGIN_DROPSHIP;
    }

    public function isOwnInventory(DropshipProductDto $product): bool
    {
        return $this->classify($product) === self::ORIGIN_OWN_INVENTORY;
    }

    public function isSandbox(DropshipProductDto $product): bool
    {
        return $this->classify($product) === self::ORIGIN_SANDBOX;
    }

    public function allowsAliExpressPriceSync(DropshipProductDto $product): bool
    {
        if (!$this->isDropship($product)) {
            return false;
        }

        $numericId = preg_replace('/\D/', '', trim($product->aliexpressId)) ?: '';
        return $numericId !== '';
    }

    public function allowsAliExpressDispatch(DropshipProductDto $product): bool
    {
        if (!$this->isDropship($product)) {
            return false;
        }

        return $this->allowsAliExpressDispatchByExternalId($product->aliexpressId);
    }

    public function allowsAliExpressDispatchByExternalId(string $externalId): bool
    {
        if ($this->classifyByExternalId($externalId) !== self::ORIGIN_DROPSHIP) {
            return false;
        }

        $numericId = preg_replace('/\D/', '', trim($externalId)) ?: '';
        return $numericId !== '';
    }
}
