<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Contracts;

use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;

/**
 * Contrato de política de classificação e elegibilidade de fulfillment por produto (SRP / OCP).
 * Centraliza a distinção entre Dropshipping AliExpress, Estoque Próprio (OWN_*) e Sandbox (SANDBOX_*).
 */
interface ProductFulfillmentPolicyInterface
{
    public const ORIGIN_DROPSHIP = 'dropship';
    public const ORIGIN_OWN_INVENTORY = 'own_inventory';
    public const ORIGIN_SANDBOX = 'sandbox';

    /**
     * Classifica o produto em uma das constantes ORIGIN_*.
     */
    public function classify(DropshipProductDto $product): string;

    /**
     * Classifica diretamente a partir do identificador externo (`aliexpress_id`).
     */
    public function classifyByExternalId(string $externalId): string;

    public function isDropship(DropshipProductDto $product): bool;

    public function isOwnInventory(DropshipProductDto $product): bool;

    public function isSandbox(DropshipProductDto $product): bool;

    /**
     * Indica se o produto é elegível para sincronização de preço/estoque na API oficial do AliExpress.
     */
    public function allowsAliExpressPriceSync(DropshipProductDto $product): bool;

    /**
     * Indica se o produto pode ser despachado via API oficial do AliExpress (`aliexpress.ds.order.create`).
     */
    public function allowsAliExpressDispatch(DropshipProductDto $product): bool;

    /**
     * Indica se um pedido com o `aliexpress_product_id` informado pode ser despachado via API AliExpress.
     */
    public function allowsAliExpressDispatchByExternalId(string $externalId): bool;
}
