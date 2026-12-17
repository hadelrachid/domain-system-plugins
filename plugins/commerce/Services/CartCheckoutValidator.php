<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Services;

use DomainSystem\Plugins\commerce\Contracts\CartCheckoutValidatorInterface;
use DomainSystem\Plugins\commerce\Contracts\PurchasableItemResolverInterface;
use DomainSystem\Plugins\commerce\Contracts\StockAvailabilityGuardInterface;

/**
 * Validador de carrinho pré-checkout (SRP / DIP).
 *
 * Não altera preços silenciosamente: qualquer diferença > R$ 0,01 entre o snapshot do carrinho
 * e o preço atual do catálogo é devolvida em `divergences[]` para ciência explícita do cliente.
 */
final class CartCheckoutValidator implements CartCheckoutValidatorInterface
{
    /** @var array<int, StockAvailabilityGuardInterface> */
    private array $stockGuards;

    /**
     * @param array<int, StockAvailabilityGuardInterface> $stockGuards
     */
    public function __construct(
        private readonly PurchasableItemResolverInterface $itemResolver,
        array $stockGuards = []
    ) {
        $this->stockGuards = array_values(array_filter(
            $stockGuards,
            static fn ($g): bool => $g instanceof StockAvailabilityGuardInterface
        ));
    }

    public function validate(array $cart): array
    {
        $items = is_array($cart['items'] ?? null) ? $cart['items'] : [];
        if ($items === []) {
            return [
                'valid'          => false,
                'items'          => [],
                'divergences'    => [[
                    'code'    => 'empty_cart',
                    'message' => 'O carrinho está vazio.',
                ]],
                'subtotal'       => 0.0,
                'shipping_total' => 0.0,
                'total'          => 0.0,
            ];
        }

        $validatedItems = [];
        $divergences = [];
        $subtotal = 0.0;
        $shippingTotal = 0.0;
        $lineNo = 1;
        $expectedCurrency = strtoupper(trim((string)($cart['currency'] ?? CommerceCurrencyResolver::resolveActiveCurrency()))) ?: 'BRL';

        foreach ($items as $line) {
            if (!is_array($line)) {
                continue;
            }
            $itemType = trim((string)($line['item_type'] ?? 'course'));
            $itemId = (int)($line['item_id'] ?? 0);
            $sku = trim((string)($line['sku'] ?? ''));
            $quantity = max(1, (int)($line['quantity'] ?? 1));
            $quotedPrice = round((float)($line['unit_price'] ?? 0.0), 2);
            $currency = strtoupper(trim((string)($line['currency'] ?? $expectedCurrency))) ?: $expectedCurrency;
            $meta = is_array($line['metadata'] ?? null) ? $line['metadata'] : [];

            if ($currency !== $expectedCurrency) {
                $divergences[] = [
                    'code'              => 'currency_mismatch',
                    'line_no'           => $lineNo,
                    'item_type'         => $itemType,
                    'item_id'           => $itemId,
                    'sku'               => $sku,
                    'item_currency'     => $currency,
                    'expected_currency' => $expectedCurrency,
                    'message'           => sprintf('Item em moeda incompatível (%s) com a moeda do carrinho (%s).', $currency, $expectedCurrency),
                ];
                $lineNo++;
                continue;
            }

            $context = $sku !== '' ? ['sku' => $sku] : [];
            $resolved = $this->itemResolver->resolve($itemType, $itemId, $context);
            if ($resolved === null || !$resolved->isAvailable()) {
                $divergences[] = [
                    'code'      => 'item_unavailable',
                    'line_no'   => $lineNo,
                    'item_type' => $itemType,
                    'item_id'   => $itemId,
                    'sku'       => $sku,
                    'message'   => 'Produto indisponível ou removido do catálogo.',
                ];
                $lineNo++;
                continue;
            }

            // P0: Validação de variação/SKU obrigatório e SKU válido
            if ($sku === '' && method_exists($resolved, 'requiresVariantSelection') && $resolved->requiresVariantSelection()) {
                $divergences[] = [
                    'code'      => 'variant_required',
                    'line_no'   => $lineNo,
                    'item_type' => $itemType,
                    'item_id'   => $itemId,
                    'sku'       => $sku,
                    'title'     => $resolved->getTitle(),
                    'message'   => sprintf('Selecione a variação (cor/tamanho) de "%s" antes de finalizar.', $resolved->getTitle()),
                ];
            } elseif ($sku !== '' && method_exists($resolved, 'hasInvalidSku') && $resolved->hasInvalidSku()) {
                $divergences[] = [
                    'code'      => 'invalid_sku',
                    'line_no'   => $lineNo,
                    'item_type' => $itemType,
                    'item_id'   => $itemId,
                    'sku'       => $sku,
                    'title'     => $resolved->getTitle(),
                    'message'   => sprintf('A variação selecionada (%s) de "%s" não está mais disponível.', $sku, $resolved->getTitle()),
                ];
            }

            // P0: Validação de estoque local da variação/produto
            if (method_exists($resolved, 'getAvailableStock')) {
                $localStock = $resolved->getAvailableStock();
                if ($localStock !== null && $localStock < $quantity) {
                    $divergences[] = [
                        'code'            => 'out_of_stock',
                        'line_no'         => $lineNo,
                        'item_type'       => $itemType,
                        'item_id'         => $itemId,
                        'sku'             => $sku,
                        'title'           => $resolved->getTitle(),
                        'available_stock' => max(0, (int)$localStock),
                        'message'         => sprintf('Estoque insuficiente para "%s" (disponível: %d).', $resolved->getTitle(), max(0, (int)$localStock)),
                    ];
                }
            }

            $livePrice = round($resolved->getPrice(), 2);
            if ($quotedPrice > 0.0 && abs($livePrice - $quotedPrice) > 0.01) {
                $divergences[] = [
                    'code'         => 'price_changed',
                    'line_no'      => $lineNo,
                    'item_type'    => $itemType,
                    'item_id'      => $itemId,
                    'sku'          => $sku,
                    'title'        => $resolved->getTitle(),
                    'quoted_price' => $quotedPrice,
                    'live_price'   => $livePrice,
                    'message'      => sprintf(
                        'O preço de "%s" mudou de R$ %.2f para R$ %.2f.',
                        $resolved->getTitle(),
                        $quotedPrice,
                        $livePrice
                    ),
                ];
            }

            // Validação de estoque ao vivo via guardas registrados (ex.: LiveStockGuardService do DomainDrop — Fail-Closed)
            foreach ($this->stockGuards as $guard) {
                if (!$guard->supports($resolved->getItemType())) {
                    continue;
                }
                try {
                    $stockCheck = $guard->checkAvailability($resolved->getId(), $sku !== '' ? $sku : null, $quantity);
                } catch (\Throwable $e) {
                    error_log('[Commerce][CartCheckoutValidator] Falha ao consultar guarda de estoque (fail-closed): ' . $e->getMessage());
                    $divergences[] = [
                        'code'             => 'stock_check_unavailable',
                        'line_no'          => $lineNo,
                        'item_type'        => $itemType,
                        'item_id'          => $itemId,
                        'sku'              => $sku,
                        'title'            => $resolved->getTitle(),
                        'available_stock'  => 0,
                        'similar_products' => [],
                        'message'          => 'Não foi possível confirmar a disponibilidade no fornecedor neste momento. Tente novamente em alguns segundos.',
                    ];
                    continue;
                }
                if (!($stockCheck['available'] ?? false)) {
                    $divergences[] = [
                        'code'             => !empty($stockCheck['transient_error']) ? 'stock_check_unavailable' : 'out_of_stock',
                        'line_no'          => $lineNo,
                        'item_type'        => $itemType,
                        'item_id'          => $itemId,
                        'sku'              => $sku,
                        'title'            => $resolved->getTitle(),
                        'available_stock'  => $stockCheck['available_stock'] ?? 0,
                        'similar_products' => $stockCheck['similar_products'] ?? [],
                        'message'          => (string)($stockCheck['message'] ?? 'Estoque insuficiente para a quantidade solicitada.'),
                    ];
                }
            }

            $lineShipping = 0.0;
            if (method_exists($resolved, 'getStandardShippingPrice')) {
                $lineShipping = max(0.0, round((float)$resolved->getStandardShippingPrice($quantity), 2));
            }
            $shippingTotal += $lineShipping;

            $lineSubtotal = round($livePrice * $quantity, 2);
            $subtotal += $lineSubtotal;

            $validatedItems[] = [
                'line_no'        => $lineNo,
                'item_type'      => $resolved->getItemType(),
                'item_id'        => $resolved->getId(),
                'sku'            => $sku,
                'title'          => $resolved->getTitle(),
                'quantity'       => $quantity,
                'unit_price'     => $livePrice,
                'shipping_price' => $lineShipping,
                'subtotal'       => $lineSubtotal,
                'currency'       => $currency,
                'metadata'       => $meta,
            ];
            $lineNo++;
        }

        $roundedSubtotal = round($subtotal, 2);
        $roundedShipping = round($shippingTotal, 2);

        return [
            'valid'          => $divergences === [] && $validatedItems !== [],
            'items'          => $validatedItems,
            'divergences'    => $divergences,
            'subtotal'       => $roundedSubtotal,
            'shipping_total' => $roundedShipping,
            'total'          => round($roundedSubtotal + $roundedShipping, 2),
        ];
    }
}
