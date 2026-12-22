<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services\Storefront;

use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;

/**
 * Construtor SRP de itens compatíveis com o Google Merchant Center a partir de um DropshipProductDto.
 * Garante descrição 100% limpa (zero URLs do AliExpress, zero metadados técnicos/internos),
 * galeria HTTPS adicional, frete factual e `identifier_exists`.
 */
final class MerchantFeedItemBuilder
{
    /**
     * @return array<string, mixed>|null
     */
    public function build(DropshipProductDto $product, string $baseUrl): ?array
    {
        $base = rtrim(trim($baseUrl), '/');
        $price = (float)($product->salePriceBrl ?? 0.0);
        $slug = trim((string)($product->slug ?? ''), '/');

        $mainImage = trim((string)($product->mainImageUrl ?? ''));
        $image = ($mainImage !== '' && preg_match('#^https://#i', $mainImage)) ? $mainImage : '';
        if ($image === '' && is_array($product->images ?? null)) {
            foreach ($product->images as $img) {
                $clean = trim((string)$img);
                if ($clean !== '' && preg_match('#^https://#i', $clean)) {
                    $image = $clean;
                    break;
                }
            }
        }
        if ($base === '' || $price <= 0.0 || $slug === '' || $image === '') {
            return null;
        }

        $productId = trim((string)($product->aliexpressId ?? ''));
        if ($productId === '') {
            $productId = (string)($product->id ?? '');
        }
        if ($productId === '') {
            return null;
        }

        $attrs = is_array($product->attributes ?? null) ? $product->attributes : [];
        $feedBrand = trim((string)($attrs['brand'] ?? ($attrs['real_store_name'] ?? '')));
        if ($feedBrand === '' || stripos($feedBrand, 'aliexpress') !== false) {
            $feedBrand = 'RachidD';
        }

        $title = trim((string)($product->title ?? ''));
        $category = trim((string)($product->category ?? ''));
        $cleanDescription = self::sanitizeDescription((string)($product->description ?? ''), $title, $category);

        $compareAt = (float)($attrs['preco_original_brl'] ?? ($attrs['original_price_brl'] ?? 0.0));
        $hasPromo = ($compareAt > $price + 0.01);

        // Envia apenas a foto de capa limpa por padrão (evita que o Google Merchant reprove o item
        // por textos/selos promocionais nas miniaturas secundárias do fornecedor). Permite 1 extra
        // somente se explicitamente curada em attributes['merchant_additional_images'].
        $additionalImages = [];
        if (is_array($attrs['merchant_additional_images'] ?? null)) {
            foreach ($attrs['merchant_additional_images'] as $extraImg) {
                $cleanExtra = trim((string)$extraImg);
                if ($cleanExtra !== '' && $cleanExtra !== $image && preg_match('#^https://#i', $cleanExtra) && !in_array($cleanExtra, $additionalImages, true)) {
                    $additionalImages[] = $cleanExtra;
                    if (count($additionalImages) >= 1) {
                        break;
                    }
                }
            }
        }

        $item = [
            'id'                     => $productId,
            'title'                  => $title,
            'description'            => $cleanDescription,
            'link'                   => $base . '/produto/' . rawurlencode($slug),
            'image_link'             => $image,
            'additional_image_links' => $additionalImages,
            'availability'           => 'in_stock',
            'price'                  => round($hasPromo ? $compareAt : $price, 2),
            'currency'               => 'BRL',
            'condition'              => 'new',
            'brand'                  => $feedBrand,
            'product_type'           => $category,
        ];
        if ($hasPromo) {
            $item['sale_price'] = round($price, 2);
        }

        $gtin = trim((string)($attrs['gtin'] ?? ($attrs['ean'] ?? '')));
        if ($gtin !== '' && preg_match('/^\d{8,14}$/', $gtin)) {
            $item['gtin'] = $gtin;
            $item['identifier_exists'] = 'yes';
        } else {
            $item['identifier_exists'] = 'no';
        }

        // Frete factual: só declara frete quando há dado explícito no catálogo
        $freteTipo = strtolower(trim((string)($attrs['frete_tipo'] ?? '')));
        $shipVal = max(0.0, (float)($attrs['frete_valor'] ?? 0.0));
        if ($shipVal > 0.0) {
            $item['shipping_country'] = 'BR';
            $item['shipping_service'] = $freteTipo === 'expresso' ? 'Envio Expresso' : 'Envio Padrão';
            $item['shipping_price'] = round($shipVal, 2);
        } elseif (!in_array($freteTipo, ['pago', 'expresso'], true) && !empty($attrs['frete_gratis'])) {
            $item['shipping_country'] = 'BR';
            $item['shipping_service'] = 'Envio Padrão';
            $item['shipping_price'] = 0.0;
        }

        return $item;
    }

    /**
     * Remove HTML, blocos técnicos/internos do catálogo, URLs do AliExpress e textos promocionais
     * proibidos pela política do Google Merchant Center.
     */
    public static function sanitizeDescription(string $rawDescription, string $fallbackTitle, string $category = ''): string
    {
        // Converte quebras de bloco HTML em espaços antes do strip_tags
        $text = preg_replace('#<(?:br|/?p|/?div|/?li|/?h[1-6]|/?tr)\b[^>]*>#i', ' ', $rawDescription) ?? $rawDescription;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Corta tudo a partir de marcadores internos de metadados/blocos automáticos do DomainDrop
        $cutMarkers = [
            '📐 Especificações Técnicas',
            'Especificações Técnicas',
            '✨ Qualidade Comprovada',
            '🚚 Envio com Rastreio',
            'entreposto_brasil:',
            'despacho_nacional:',
            'store_id:',
            'store_url:',
            'aliexpress_url:',
            'frete_gratis:',
            'frete_padrao:',
            'frete_expresso:',
        ];
        foreach ($cutMarkers as $marker) {
            $pos = mb_stripos($text, $marker, 0, 'UTF-8');
            if ($pos !== false) {
                $text = mb_substr($text, 0, $pos, 'UTF-8');
            }
        }

        // Remove marcações literais de Markdown (**, __, ###, listas, links [texto](url)) para meta description e Google Shopping
        $text = preg_replace('/\[([^\]]+)\]\([^)]+\)/u', '$1', $text) ?? $text;
        $text = preg_replace('/(?:^|\s)#{1,6}\s+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\*\*([^*]+)\*\*/u', '$1', $text) ?? $text;
        $text = preg_replace('/__([^_]+)__/u', '$1', $text) ?? $text;
        $text = str_replace(['`', '***', '**'], '', $text);

        // Remove qualquer URL externa residual e menções a AliExpress/WhatsApp/Sedex
        $text = preg_replace('#https?://\S+#i', '', $text) ?? $text;
        $text = preg_replace('/\b(?:aliexpress|whatsapp|sedex)\b/iu', '', $text) ?? $text;
        // Normaliza espaços e remove pontuação duplicada residual
        $text = trim((string)preg_replace('/\s+/', ' ', $text));
        $text = trim($text, " \t\n\r\0\x0B•|-:");

        if (mb_strlen($text, 'UTF-8') < 15) {
            $fallback = trim($fallbackTitle);
            if ($category !== '') {
                $fallback .= ' — ' . trim($category);
            }
            return $fallback;
        }

        return mb_substr($text, 0, 4500, 'UTF-8');
    }
}
