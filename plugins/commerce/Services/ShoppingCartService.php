<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Services;

use DomainException;
use DomainSystem\Plugins\commerce\Contracts\CartRepositoryInterface;
use DomainSystem\Plugins\commerce\Contracts\ShoppingCartServiceInterface;
use InvalidArgumentException;

/**
 * Serviço síncrono de carrinho de compras (SRP / DIP).
 *
 * Regras de domínio:
 * - Operações imediatas e persistidas (nunca em fila assíncrona).
 * - Escopo único por carrinho ativo (estilo iFood: não mistura tipos/lojas incompatíveis no mesmo carrinho).
 * - Preserva snapshot de preço/título/SKU/cotação de cada item para detecção de divergência no checkout.
 */
final class ShoppingCartService implements ShoppingCartServiceInterface
{
    public function __construct(
        private readonly CartRepositoryInterface $cartRepo
    ) {
    }

    public function getOrCreateCart(?int $userId = null, ?string $sessionKey = null, string $storeScope = 'default'): array
    {
        $scope = trim($storeScope) ?: 'default';
        $lookupScope = $scope === 'default' ? null : $scope;

        if ($userId !== null && $userId > 0) {
            $existing = $this->cartRepo->findActiveCartByUser($userId, $lookupScope);
            if ($existing !== null) {
                return $this->hydrateCart($existing);
            }
        }

        if ($sessionKey !== null && trim($sessionKey) !== '') {
            $existing = $this->cartRepo->findActiveCartBySession($sessionKey, $lookupScope);
            if ($existing !== null) {
                return $this->hydrateCart($existing);
            }
        }

        $cartId = $this->cartRepo->createCart([
            'user_id'     => $userId,
            'session_key' => $sessionKey,
            'store_scope' => $scope,
        ]);

        $created = $this->cartRepo->findCartById($cartId);
        return $this->hydrateCart($created ?? [
            'id'          => $cartId,
            'user_id'     => $userId,
            'session_key' => $sessionKey,
            'store_scope' => $scope,
            'currency'    => 'BRL',
            'status'      => 'active',
        ]);
    }

    public function addItem(
        string $cartId,
        string $itemType,
        int $itemId,
        string $sku = '',
        int $quantity = 1,
        array $snapshot = []
    ): array {
        if ($itemId <= 0) {
            throw new InvalidArgumentException('ID do item inválido para o carrinho.');
        }
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Quantidade deve ser maior que zero.');
        }

        $cart = $this->requireActiveCart($cartId);
        $cleanType = trim($itemType) ?: 'course';
        $itemScope = trim((string)($snapshot['store_scope'] ?? $cleanType)) ?: $cleanType;
        $existingItems = $this->cartRepo->getItems($cartId);

        // Regra de escopo único por loja/tipo (estilo iFood):
        // Se o carrinho já possui itens de outro escopo, recusa misturar sem limpar antes.
        $currentScope = trim((string)($cart['store_scope'] ?? 'default'));
        if ($existingItems !== [] && $currentScope !== 'default' && $currentScope !== $itemScope) {
            throw new DomainException(sprintf(
                'O carrinho atual pertence ao escopo "%s" e não pode ser misturado com "%s". Limpe o carrinho antes de trocar de loja/tipo.',
                $currentScope,
                $itemScope
            ));
        }

        if ($existingItems === [] && $currentScope !== $itemScope) {
            $this->cartRepo->updateCartScope($cartId, $itemScope);
            $cart['store_scope'] = $itemScope;
        }

        $this->cartRepo->upsertItem($cartId, [
            'item_type'  => $cleanType,
            'item_id'    => $itemId,
            'sku'        => trim($sku),
            'title'      => (string)($snapshot['title'] ?? ''),
            'unit_price' => round((float)($snapshot['unit_price'] ?? 0.0), 2),
            'quantity'   => $quantity,
            'currency'   => (string)($snapshot['currency'] ?? ($cart['currency'] ?? 'BRL')),
            'quoted_at'  => (string)($snapshot['quoted_at'] ?? date('Y-m-d H:i:s')),
            'metadata'   => is_array($snapshot['metadata'] ?? null) ? $snapshot['metadata'] : [],
        ], false);

        return $this->hydrateCart($this->cartRepo->findCartById($cartId) ?? $cart);
    }

    public function updateQuantity(
        string $cartId,
        string $itemType,
        int $itemId,
        string $sku,
        int $quantity
    ): array {
        $cart = $this->requireActiveCart($cartId);

        if ($quantity <= 0) {
            $this->cartRepo->removeItem($cartId, $itemType, $itemId, $sku);
            return $this->hydrateCart($this->cartRepo->findCartById($cartId) ?? $cart);
        }

        $this->cartRepo->upsertItem($cartId, [
            'item_type' => trim($itemType) ?: 'course',
            'item_id'   => $itemId,
            'sku'       => trim($sku),
            'quantity'  => $quantity,
            'quoted_at' => date('Y-m-d H:i:s'),
        ], true);

        return $this->hydrateCart($this->cartRepo->findCartById($cartId) ?? $cart);
    }

    public function removeItem(string $cartId, string $itemType, int $itemId, string $sku = ''): array
    {
        $cart = $this->requireActiveCart($cartId);
        $this->cartRepo->removeItem($cartId, $itemType, $itemId, $sku);

        return $this->hydrateCart($this->cartRepo->findCartById($cartId) ?? $cart);
    }

    public function getCart(string $cartId): ?array
    {
        $cart = $this->cartRepo->findCartById($cartId);
        if ($cart === null) {
            return null;
        }
        return $this->hydrateCart($cart);
    }

    public function clear(string $cartId): void
    {
        $this->requireActiveCart($cartId);
        $this->cartRepo->clearItems($cartId);
    }

    public function mergeGuestCartIntoUser(string $guestCartId, int $userId): ?array
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('ID do usuário inválido para associação do carrinho.');
        }

        $guestCart = $this->cartRepo->findCartById($guestCartId);
        if ($guestCart === null || ($guestCart['status'] ?? '') !== 'active') {
            return null;
        }

        // Se o carrinho já pertence ao mesmo usuário, apenas retorna hidratado
        if ((int)($guestCart['user_id'] ?? 0) === $userId) {
            return $this->hydrateCart($guestCart);
        }

        // Impede sequestro de carrinho de outro usuário autenticado
        if (!empty($guestCart['user_id']) && (int)$guestCart['user_id'] !== $userId) {
            throw new DomainException('Carrinho pertence a outro usuário e não pode ser mesclado.');
        }

        $scope = (string)($guestCart['store_scope'] ?? 'default');
        $userCart = $this->cartRepo->findActiveCartByUser($userId, $scope);

        if ($userCart === null) {
            $this->cartRepo->assignCartToUser($guestCartId, $userId);
            return $this->hydrateCart($this->cartRepo->findCartById($guestCartId) ?? $guestCart);
        }

        // Mescla itens do carrinho anônimo no carrinho ativo do usuário sem duplicar
        $guestItems = $this->cartRepo->getItems($guestCartId);
        $targetId = (string)$userCart['id'];
        foreach ($guestItems as $item) {
            $this->cartRepo->upsertItem($targetId, $item, false);
        }

        $this->cartRepo->clearItems($guestCartId);
        $this->cartRepo->updateCartStatus($guestCartId, 'abandoned');

        return $this->hydrateCart($this->cartRepo->findCartById($targetId) ?? $userCart);
    }

    public function markConverted(string $cartId): void
    {
        $this->cartRepo->updateCartStatus($cartId, 'converted');
    }

    /**
     * @return array<string, mixed>
     */
    private function requireActiveCart(string $cartId): array
    {
        $cart = $this->cartRepo->findCartById($cartId);
        if ($cart === null) {
            throw new DomainException('Carrinho não encontrado.');
        }
        if (($cart['status'] ?? '') !== 'active') {
            throw new DomainException('Carrinho não está mais ativo para edição.');
        }
        return $cart;
    }

    /**
     * @param array<string, mixed> $cart
     * @return array<string, mixed>
     */
    private function hydrateCart(array $cart): array
    {
        $items = $this->cartRepo->getItems((string)$cart['id']);
        $subtotal = 0.0;
        $totalQty = 0;

        foreach ($items as $item) {
            $subtotal += (float)($item['subtotal'] ?? 0.0);
            $totalQty += (int)($item['quantity'] ?? 0);
        }

        $cart['items'] = $items;
        $cart['items_count'] = count($items);
        $cart['total_quantity'] = $totalQty;
        $cart['subtotal'] = round($subtotal, 2);

        return $cart;
    }
}
