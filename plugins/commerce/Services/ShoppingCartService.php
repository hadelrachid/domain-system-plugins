<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Services;

use DomainException;

/**
 * Implementação concreta padrão do Container Abstrato de Carrinho de Compras (SRP / OCP / LSP / DIP).
 *
 * Regras de domínio:
 * - Herda todo o ciclo de vida síncrono e a trilha comportamental (`commerce_cart_events` + hook `commerce.cart.activity`)
 *   de `AbstractCartContainer`.
 * - Impõe escopo único por carrinho ativo (estilo iFood: não mistura tipos/lojas incompatíveis no mesmo carrinho).
 */
final class ShoppingCartService extends AbstractCartContainer
{
    /**
     * @param array<string, mixed> $cart
     * @param array<int, array<string, mixed>> $existingItems
     */
    protected function validateScopeRule(array $cart, array $existingItems, string $itemScope): void
    {
        $currentScope = trim((string)($cart['store_scope'] ?? 'default'));
        if ($existingItems !== [] && $currentScope !== 'default' && $currentScope !== $itemScope) {
            throw new DomainException(sprintf(
                'O carrinho atual pertence ao escopo "%s" e não pode ser misturado com "%s". Limpe o carrinho antes de trocar de loja/tipo.',
                $currentScope,
                $itemScope
            ));
        }
    }
}
