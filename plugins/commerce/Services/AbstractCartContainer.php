<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Services;

use DomainException;
use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Plugins\commerce\Contracts\CartEventRepositoryInterface;
use DomainSystem\Plugins\commerce\Contracts\CartRepositoryInterface;
use DomainSystem\Plugins\commerce\Contracts\ShoppingCartServiceInterface;
use InvalidArgumentException;
use Throwable;

/**
 * Container Abstrato de Carrinho de Compras (Template Method / SOLID: SRP, OCP, LSP, DIP).
 *
 * Base arquitetural de toda jornada de compra da loja:
 * - Gerencia a lista síncrona de itens (adição, ajuste de quantidade, remoção, cancelamento, limpeza e conversão).
 * - Documenta cada ação em `CartEventRepositoryInterface` (`commerce_cart_events`) e emite o hook
 *   `commerce.cart.activity` para consumo desacoplado por futuros módulos (ex.: E-mail Marketing,
 *   recuperação de carrinho abandonado e inteligência de comportamento de compra).
 * - Permite especializações (ex.: Dropshipping, Assinaturas, B2B) sobrescrevendo regras de escopo
 *   e hooks de domínio sem duplicar a persistência ou a trilha comportamental.
 */
abstract class AbstractCartContainer implements ShoppingCartServiceInterface
{
    public const EVENT_ITEM_ADDED = 'item_added';
    public const EVENT_ITEM_QUANTITY_UPDATED = 'item_quantity_updated';
    public const EVENT_ITEM_REMOVED = 'item_removed';
    public const EVENT_ITEM_CANCELLED = 'item_cancelled';
    public const EVENT_CART_CLEARED = 'cart_cleared';
    public const EVENT_CART_MERGED = 'cart_merged';
    public const EVENT_CART_CONVERTED = 'cart_converted';

    public function __construct(
        protected readonly CartRepositoryInterface $cartRepo,
        protected readonly ?CartEventRepositoryInterface $eventRepo = null,
        protected readonly ?EventDispatcherInterface $dispatcher = null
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

        $activeCurrency = CommerceCurrencyResolver::resolveActiveCurrency();
        $cartId = $this->cartRepo->createCart([
            'user_id'     => $userId,
            'session_key' => $sessionKey,
            'store_scope' => $scope,
            'currency'    => $activeCurrency,
        ]);

        $created = $this->cartRepo->findCartById($cartId);
        return $this->hydrateCart($created ?? [
            'id'          => $cartId,
            'user_id'     => $userId,
            'session_key' => $sessionKey,
            'store_scope' => $scope,
            'currency'    => $activeCurrency,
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
        $cleanSku = trim($sku);
        $itemScope = trim((string)($snapshot['store_scope'] ?? $cleanType)) ?: $cleanType;
        $existingItems = $this->cartRepo->getItems($cartId);

        $this->validateScopeRule($cart, $existingItems, $itemScope);

        $currentScope = trim((string)($cart['store_scope'] ?? 'default'));
        if ($existingItems === [] && $currentScope !== $itemScope) {
            $this->cartRepo->updateCartScope($cartId, $itemScope);
            $cart['store_scope'] = $itemScope;
        }

        $unitPrice = round((float)($snapshot['unit_price'] ?? 0.0), 2);
        $title = (string)($snapshot['title'] ?? '');
        $activeCurrency = CommerceCurrencyResolver::resolveActiveCurrency();
        $cartCurrency = strtoupper(trim((string)($cart['currency'] ?? $activeCurrency))) ?: $activeCurrency;
        $itemCurrency = strtoupper(trim((string)($snapshot['currency'] ?? $cartCurrency))) ?: $cartCurrency;
        if ($existingItems !== [] && $itemCurrency !== $cartCurrency) {
            throw new InvalidArgumentException(
                "Não é permitido misturar moedas diferentes no mesmo carrinho ({$itemCurrency} ≠ {$cartCurrency})."
            );
        }

        $this->cartRepo->upsertItem($cartId, [
            'item_type'  => $cleanType,
            'item_id'    => $itemId,
            'sku'        => $cleanSku,
            'title'      => $title,
            'unit_price' => $unitPrice,
            'quantity'   => $quantity,
            'currency'   => $itemCurrency,
            'quoted_at'  => (string)($snapshot['quoted_at'] ?? date('Y-m-d H:i:s')),
            'metadata'   => is_array($snapshot['metadata'] ?? null) ? $snapshot['metadata'] : [],
        ], false);

        $this->recordActivity($cart, self::EVENT_ITEM_ADDED, [
            'item_type'  => $cleanType,
            'item_id'    => $itemId,
            'sku'        => $cleanSku,
            'title'      => $title,
            'quantity'   => $quantity,
            'unit_price' => $unitPrice,
            'metadata'   => is_array($snapshot['metadata'] ?? null) ? $snapshot['metadata'] : [],
        ]);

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
        $cleanType = trim($itemType) ?: 'course';
        $cleanSku = trim($sku);
        $existing = $this->findExistingItemSnapshot($cartId, $cleanType, $itemId, $cleanSku);

        if ($quantity <= 0) {
            $this->cartRepo->removeItem($cartId, $cleanType, $itemId, $cleanSku);
            $this->recordActivity($cart, self::EVENT_ITEM_REMOVED, [
                'item_type'  => $cleanType,
                'item_id'    => $itemId,
                'sku'        => $cleanSku,
                'title'      => (string)($existing['title'] ?? ''),
                'quantity'   => (int)($existing['quantity'] ?? 0),
                'unit_price' => (float)($existing['unit_price'] ?? 0.0),
                'metadata'   => ['via' => 'quantity_zero'],
            ]);
            return $this->hydrateCart($this->cartRepo->findCartById($cartId) ?? $cart);
        }

        $this->cartRepo->upsertItem($cartId, [
            'item_type' => $cleanType,
            'item_id'   => $itemId,
            'sku'       => $cleanSku,
            'quantity'  => $quantity,
            'quoted_at' => date('Y-m-d H:i:s'),
        ], true);

        $this->recordActivity($cart, self::EVENT_ITEM_QUANTITY_UPDATED, [
            'item_type'  => $cleanType,
            'item_id'    => $itemId,
            'sku'        => $cleanSku,
            'title'      => (string)($existing['title'] ?? ''),
            'quantity'   => $quantity,
            'unit_price' => (float)($existing['unit_price'] ?? 0.0),
            'metadata'   => ['previous_quantity' => (int)($existing['quantity'] ?? 0)],
        ]);

        return $this->hydrateCart($this->cartRepo->findCartById($cartId) ?? $cart);
    }

    public function removeItem(string $cartId, string $itemType, int $itemId, string $sku = ''): array
    {
        $cart = $this->requireActiveCart($cartId);
        $cleanType = trim($itemType) ?: 'course';
        $cleanSku = trim($sku);
        $existing = $this->findExistingItemSnapshot($cartId, $cleanType, $itemId, $cleanSku);

        $this->cartRepo->removeItem($cartId, $cleanType, $itemId, $cleanSku);

        $this->recordActivity($cart, self::EVENT_ITEM_REMOVED, [
            'item_type'  => $cleanType,
            'item_id'    => $itemId,
            'sku'        => $cleanSku,
            'title'      => (string)($existing['title'] ?? ''),
            'quantity'   => (int)($existing['quantity'] ?? 0),
            'unit_price' => (float)($existing['unit_price'] ?? 0.0),
        ]);

        return $this->hydrateCart($this->cartRepo->findCartById($cartId) ?? $cart);
    }

    public function cancelItem(
        string $cartId,
        string $itemType,
        int $itemId,
        string $sku = '',
        string $reason = ''
    ): array {
        $cart = $this->requireActiveCart($cartId);
        $cleanType = trim($itemType) ?: 'course';
        $cleanSku = trim($sku);
        $existing = $this->findExistingItemSnapshot($cartId, $cleanType, $itemId, $cleanSku);

        $this->cartRepo->removeItem($cartId, $cleanType, $itemId, $cleanSku);

        $this->recordActivity($cart, self::EVENT_ITEM_CANCELLED, [
            'item_type'  => $cleanType,
            'item_id'    => $itemId,
            'sku'        => $cleanSku,
            'title'      => (string)($existing['title'] ?? ''),
            'quantity'   => (int)($existing['quantity'] ?? 0),
            'unit_price' => (float)($existing['unit_price'] ?? 0.0),
            'metadata'   => ['reason' => trim($reason) !== '' ? trim($reason) : 'cancelado_pelo_cliente'],
        ]);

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
        $cart = $this->requireActiveCart($cartId);
        $itemsBefore = $this->cartRepo->getItems($cartId);
        $this->cartRepo->clearItems($cartId);

        $this->recordActivity($cart, self::EVENT_CART_CLEARED, [
            'quantity' => count($itemsBefore),
            'metadata' => [
                'cleared_items_count' => count($itemsBefore),
                'cleared_item_ids'    => array_values(array_map(static fn (array $i): int => (int)($i['item_id'] ?? 0), $itemsBefore)),
            ],
        ]);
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

        if ((int)($guestCart['user_id'] ?? 0) === $userId) {
            return $this->hydrateCart($guestCart);
        }

        if (!empty($guestCart['user_id']) && (int)$guestCart['user_id'] !== $userId) {
            throw new DomainException('Carrinho pertence a outro usuário e não pode ser mesclado.');
        }

        $scope = (string)($guestCart['store_scope'] ?? 'default');
        $userCart = $this->cartRepo->findActiveCartByUser($userId, $scope);

        if ($userCart === null) {
            $this->cartRepo->assignCartToUser($guestCartId, $userId);
            $updated = $this->cartRepo->findCartById($guestCartId) ?? array_merge($guestCart, ['user_id' => $userId]);
            $this->recordActivity($updated, self::EVENT_CART_MERGED, [
                'metadata' => ['mode' => 'assigned_to_user', 'source_cart_id' => $guestCartId],
            ]);
            return $this->hydrateCart($updated);
        }

        $guestItems = $this->cartRepo->getItems($guestCartId);
        $targetId = (string)$userCart['id'];
        foreach ($guestItems as $item) {
            $this->cartRepo->upsertItem($targetId, $item, false);
        }

        $this->cartRepo->clearItems($guestCartId);
        $this->cartRepo->updateCartStatus($guestCartId, 'abandoned');

        $targetCart = $this->cartRepo->findCartById($targetId) ?? $userCart;
        $this->recordActivity($targetCart, self::EVENT_CART_MERGED, [
            'quantity' => count($guestItems),
            'metadata' => ['mode' => 'merged_into_existing', 'source_cart_id' => $guestCartId],
        ]);

        return $this->hydrateCart($targetCart);
    }

    public function markConverted(string $cartId): void
    {
        $cart = $this->cartRepo->findCartById($cartId);
        $items = $cart !== null ? $this->cartRepo->getItems($cartId) : [];
        $this->cartRepo->updateCartStatus($cartId, 'converted');

        if ($cart !== null) {
            $this->recordActivity($cart, self::EVENT_CART_CONVERTED, [
                'quantity' => count($items),
                'metadata' => ['converted_items_count' => count($items)],
            ]);
        }
    }

    public function getHistory(string $cartId, int $limit = 50): array
    {
        if ($this->eventRepo === null || trim($cartId) === '') {
            return [];
        }
        return $this->eventRepo->findByCartId($cartId, $limit);
    }

    public function getUserHistory(int $userId, int $limit = 100): array
    {
        if ($this->eventRepo === null || $userId <= 0) {
            return [];
        }
        return $this->eventRepo->findByUserId($userId, $limit);
    }

    /**
     * Regra de escopo do container (ponto de extensão OCP para subclasses).
     *
     * @param array<string, mixed> $cart
     * @param array<int, array<string, mixed>> $existingItems
     */
    abstract protected function validateScopeRule(array $cart, array $existingItems, string $itemScope): void;

    /**
     * @return array<string, mixed>
     */
    protected function requireActiveCart(string $cartId): array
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
    protected function hydrateCart(array $cart): array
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

    /**
     * @return array<string, mixed>|null
     */
    private function findExistingItemSnapshot(string $cartId, string $itemType, int $itemId, string $sku): ?array
    {
        foreach ($this->cartRepo->getItems($cartId) as $item) {
            if (
                (string)($item['item_type'] ?? '') === $itemType
                && (int)($item['item_id'] ?? 0) === $itemId
                && (string)($item['sku'] ?? '') === $sku
            ) {
                return $item;
            }
        }
        return null;
    }

    /**
     * Persiste a atividade comportamental e dispara o hook `commerce.cart.activity` (base para E-mail Marketing).
     *
     * @param array<string, mixed> $cart
     * @param array<string, mixed> $details
     */
    protected function recordActivity(array $cart, string $eventType, array $details = []): void
    {
        $payload = [
            'cart_id'     => (string)($cart['id'] ?? ''),
            'user_id'     => isset($cart['user_id']) && (int)$cart['user_id'] > 0 ? (int)$cart['user_id'] : null,
            'session_key' => isset($cart['session_key']) && (string)$cart['session_key'] !== '' ? (string)$cart['session_key'] : null,
            'event_type'  => $eventType,
            'item_type'   => (string)($details['item_type'] ?? ''),
            'item_id'     => isset($details['item_id']) ? (int)$details['item_id'] : null,
            'sku'         => (string)($details['sku'] ?? ''),
            'title'       => (string)($details['title'] ?? ''),
            'quantity'    => (int)($details['quantity'] ?? 0),
            'unit_price'  => round((float)($details['unit_price'] ?? 0.0), 2),
            'metadata'    => is_array($details['metadata'] ?? null) ? $details['metadata'] : [],
            'created_at'  => date('Y-m-d H:i:s'),
        ];

        if ($this->eventRepo !== null) {
            try {
                $this->eventRepo->recordEvent($payload);
            } catch (Throwable $e) {
                error_log('[AbstractCartContainer] Falha ao registrar evento comportamental: ' . $e->getMessage());
            }
        }

        if ($this->dispatcher !== null) {
            try {
                $this->dispatcher->dispatch('commerce.cart.activity', $payload);
            } catch (Throwable $e) {
                error_log('[AbstractCartContainer] Falha ao despachar commerce.cart.activity: ' . $e->getMessage());
            }
        }
    }
}
