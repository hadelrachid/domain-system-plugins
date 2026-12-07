<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Contracts;

/**
 * Contrato de operações síncronas do carrinho de compras (DIP / SOLID).
 *
 * O carrinho é sempre síncrono e imediato (nunca enfileirado); a fila assíncrona
 * atua apenas no pós-pagamento (fulfillment).
 */
interface ShoppingCartServiceInterface
{
    /**
     * Obtém o carrinho ativo do usuário/sessão ou cria um novo.
     *
     * @return array<string, mixed>
     */
    public function getOrCreateCart(?int $userId = null, ?string $sessionKey = null, string $storeScope = 'default'): array;

    /**
     * Adiciona um item ao carrinho (somando quantidade se já existir o mesmo item+SKU).
     *
     * @param array<string, mixed> $snapshot Dados opcionais de snapshot (title, unit_price, currency, store_scope, metadata).
     * @return array<string, mixed>
     */
    public function addItem(
        string $cartId,
        string $itemType,
        int $itemId,
        string $sku = '',
        int $quantity = 1,
        array $snapshot = []
    ): array;

    /**
     * Atualiza a quantidade exata de um item (quantidade <= 0 remove o item).
     *
     * @return array<string, mixed>
     */
    public function updateQuantity(
        string $cartId,
        string $itemType,
        int $itemId,
        string $sku,
        int $quantity
    ): array;

    /**
     * Remove um item específico do carrinho.
     *
     * @return array<string, mixed>
     */
    public function removeItem(string $cartId, string $itemType, int $itemId, string $sku = ''): array;

    /**
     * Cancela explicitamente um item do carrinho registrando o motivo no histórico comportamental.
     *
     * @return array<string, mixed>
     */
    public function cancelItem(string $cartId, string $itemType, int $itemId, string $sku = '', string $reason = ''): array;

    /**
     * Retorna o histórico de eventos comportamentais do carrinho (adição, remoção, cancelamento, conversão).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getHistory(string $cartId, int $limit = 50): array;

    /**
     * Retorna o histórico comportamental de compras/intenções de um cliente autenticado.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getUserHistory(int $userId, int $limit = 100): array;

    /**
     * Retorna o carrinho hidratado com itens e totais calculados.
     *
     * @return array<string, mixed>|null
     */
    public function getCart(string $cartId): ?array;

    /**
     * Remove todos os itens do carrinho mantendo o registro ativo.
     */
    public function clear(string $cartId): void;

    /**
     * Associa ou mescla um carrinho anônimo à conta do usuário autenticado sem duplicar itens.
     *
     * @return array<string, mixed>|null
     */
    public function mergeGuestCartIntoUser(string $guestCartId, int $userId): ?array;

    /**
     * Marca o carrinho como convertido em pedido após o checkout.
     */
    public function markConverted(string $cartId): void;
}
