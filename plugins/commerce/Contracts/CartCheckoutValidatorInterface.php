<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Contracts;

/**
 * Contrato de validação de carrinho antes da criação do pedido/pagamento (DIP / SOLID).
 *
 * Verifica disponibilidade, divergência de preço em relação ao snapshot exibido ao cliente
 * e estoque por linha via StockAvailabilityGuardInterface[].
 */
interface CartCheckoutValidatorInterface
{
    /**
     * @param array<string, mixed> $cart Carrinho hidratado retornado por ShoppingCartServiceInterface::getCart().
     * @return array{
     *     valid: bool,
     *     items: array<int, array<string, mixed>>,
     *     divergences: array<int, array<string, mixed>>,
     *     subtotal: float
     * }
     */
    public function validate(array $cart): array;
}
