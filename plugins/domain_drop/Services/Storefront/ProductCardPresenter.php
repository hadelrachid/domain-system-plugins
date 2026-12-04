<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services\Storefront;

use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;

/**
 * Apresentador canônico de cards da vitrine (T1 — Zero dados comerciais presumidos).
 *
 * Regra de ouro: somente fatos comprovados do catálogo entram no payload.
 * Chave ausente significa "não exibir" no template do tema.
 */
final class ProductCardPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function present(DropshipProductDto $product, string $baseUrl = ''): array
    {
        $base = rtrim($baseUrl, '/');
        $slugOrId = $product->slug !== '' ? rawurlencode($product->slug) : (string)(int)$product->id;

        $card = [
            'id'           => (int)$product->id,
            'title'        => $product->title,
            'url'          => $base . '/produto/' . $slugOrId,
            'checkout_url' => $base . '/checkout/produto/' . (int)$product->id,
            'image'        => $product->mainImageUrl,
            'category'     => $product->category !== '' ? $product->category : null,
            'price_brl'    => round($product->salePriceBrl, 2),
        ];

        // 1. Preço anterior e desconto: somente se o catálogo registrou preço real > preço atual.
        $rawOriginal = $product->attributes['preco_original_brl']
            ?? ($product->attributes['original_price_brl'] ?? null);
        if (is_numeric($rawOriginal)) {
            $wasPrice = round((float)$rawOriginal, 2);
            if ($wasPrice > $card['price_brl'] && $card['price_brl'] > 0) {
                $discountPct = (int)round((1 - ($card['price_brl'] / $wasPrice)) * 100);
                if ($discountPct > 0 && $discountPct < 100) {
                    $card['was_price_brl'] = $wasPrice;
                    $card['discount_pct']  = $discountPct;
                }
            }
        }

        // 2. Avaliação: somente se houver nota real (> 0). Sem nota = sem estrelas.
        if ($product->rating > 0.0 && ($product->attributes['rating_source'] ?? '') !== 'none') {
            $card['rating'] = round(min(5.0, $product->rating), 1);
            $card['stars']  = (int)max(1, min(5, round($card['rating'])));
        }

        // 3. Provas sociais reais: vendas ou avaliações registradas (nunca texto inventado).
        $salesInformed = strtolower(trim((string)($product->attributes['Vendas_Informadas'] ?? '')));
        $reviewsCount  = max(0, (int)($product->attributes['reviews_count'] ?? 0));
        if ($product->ordersCount > 0 && $salesInformed !== 'nao') {
            $card['orders'] = (int)$product->ordersCount;
        } elseif ($reviewsCount > 0) {
            $card['reviews'] = $reviewsCount;
        }

        // 4. Origem canônica tri-state: BR | CN | UNKNOWN (UNKNOWN nunca vira BR nem CN).
        $sellerInfo = $product->getSellerInfo();
        $origin = strtoupper((string)($sellerInfo['ship_from'] ?? 'UNKNOWN'));
        $card['origin'] = in_array($origin, ['BR', 'CN'], true) ? $origin : 'UNKNOWN';

        // 5. Frete: só afirma "grátis" se o catálogo declarou explicitamente.
        $freteTipo = strtolower(trim((string)($product->attributes['frete_tipo'] ?? '')));
        $shipVal   = max(0.0, (float)($product->attributes['frete_valor'] ?? 0.0));
        if ($shipVal > 0.0) {
            $card['shipping_brl'] = round($shipVal, 2);
        }

        if (in_array($freteTipo, ['pago', 'expresso'], true)) {
            $card['free_shipping'] = false;
        } elseif (array_key_exists('frete_gratis', $product->attributes)) {
            $card['free_shipping'] = (bool)$product->attributes['frete_gratis'] && $shipVal <= 0.0;
        }

        // 6. Prazo editável configurado no produto (quando preenchido no admin).
        $deliveryEstimate = trim((string)($product->attributes['delivery_estimate'] ?? ''));
        if ($deliveryEstimate !== '') {
            $card['delivery_estimate'] = $deliveryEstimate;
        }

        // 7. Oferta Relâmpago (24h) selecionada manualmente no painel DomainDrop.
        if (method_exists($product, 'isFlashDealActive') && $product->isFlashDealActive()) {
            $card['flash_deal_active'] = true;
            $card['flash_deal_remaining_seconds'] = $product->getFlashDealRemainingSeconds();
            $card['flash_deal_expires_at'] = $product->getFlashDealExpiresAt();
        }

        return $card;
    }
}
