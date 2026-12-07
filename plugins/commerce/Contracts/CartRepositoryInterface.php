<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Contracts;

/**
 * Contrato de persistência do carrinho de compras (DIP / SOLID).
 * Agnóstico de fornecedor e gateway de pagamento.
 */
interface CartRepositoryInterface
{
    public function ensureTables(): void;

    /**
     * @return array<string, mixed>|null
     */
    public function findCartById(string $cartId): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function findActiveCartByUser(int $userId, ?string $storeScope = null): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function findActiveCartBySession(string $sessionKey, ?string $storeScope = null): ?array;

    /**
     * @param array<string, mixed> $data
     */
    public function createCart(array $data): string;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getItems(string $cartId): array;

    /**
     * Insere ou soma quantidade de um item no carrinho (preservando snapshot da cotação).
     *
     * @param array<string, mixed> $item
     */
    public function upsertItem(string $cartId, array $item, bool $replaceQuantity = false): void;

    public function removeItem(string $cartId, string $itemType, int $itemId, string $sku = ''): bool;

    public function clearItems(string $cartId): void;

    public function updateCartScope(string $cartId, string $storeScope): bool;

    public function assignCartToUser(string $cartId, int $userId): bool;

    public function updateCartStatus(string $cartId, string $status): bool;

    public function purgeExpiredCarts(?string $now = null): int;
}
