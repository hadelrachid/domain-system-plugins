<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;

/**
 * Bloco de Conversão: Card de Oferta de Produto com rastreamento UTM automático
 * para converter leitores do blog (ex.: blog.rachidd.com) em compradores na loja principal (rachidd.com).
 */
final class ProductOfferCardBlockRenderer implements ContentBlockRendererInterface
{
    public function supports(string $blockType): bool
    {
        return $blockType === 'product_offer';
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $title = trim((string)($block->data['title'] ?? ''));
        $rawUrl = trim((string)($block->data['product_url'] ?? ''));
        if ($title === '' || $rawUrl === '' || (!str_starts_with($rawUrl, '/') && !preg_match('#^https?://#i', $rawUrl))) {
            return '';
        }

        $imageUrl = trim((string)($block->data['image_url'] ?? ''));
        $priceBrl = (float)($block->data['price_brl'] ?? 0.0);
        $wasPriceBrl = (float)($block->data['was_price_brl'] ?? 0.0);
        $ctaLabel = trim((string)($block->data['cta_label'] ?? 'Comprar na Loja Oficial →')) ?: 'Comprar na Loja Oficial →';
        $badge = trim((string)($block->data['badge'] ?? 'Oferta Recomendada'));

        $slug = trim((string)($context['post_slug'] ?? 'artigo'));
        $medium = (($context['post_type'] ?? 'article') === 'landing_page') ? 'landing_page' : 'article';
        $trackedUrl = $this->appendUtm($rawUrl, [
            'utm_source'   => 'blog',
            'utm_medium'   => $medium,
            'utm_campaign' => $slug !== '' ? $slug : 'geral',
        ]);

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $html = '<aside class="dblog-offer-card">';
        if ($imageUrl !== '' && (str_starts_with($imageUrl, '/') || preg_match('#^https?://#i', $imageUrl))) {
            $html .= '<div class="dblog-offer-media"><img src="' . $esc($imageUrl) . '" alt="' . $esc($title) . '" width="220" height="220" loading="lazy" decoding="async"></div>';
        }
        $html .= '<div class="dblog-offer-body">';
        if ($badge !== '') {
            $html .= '<span class="dblog-offer-badge">' . $esc($badge) . '</span>';
        }
        $html .= '<h3 class="dblog-offer-title">' . $esc($title) . '</h3>';
        if ($priceBrl > 0.0) {
            $html .= '<div class="dblog-offer-prices">';
            if ($wasPriceBrl > $priceBrl) {
                $disc = (int)round((1 - ($priceBrl / $wasPriceBrl)) * 100);
                $html .= '<span class="dblog-offer-was">R$ ' . number_format($wasPriceBrl, 2, ',', '.') . '</span>';
                $html .= '<span class="dblog-offer-disc">-' . $disc . '%</span>';
            }
            $html .= '<strong class="dblog-offer-now">R$ ' . number_format($priceBrl, 2, ',', '.') . '</strong>';
            $html .= '</div>';
        }
        $html .= '<a href="' . $esc($trackedUrl) . '" class="dblog-offer-cta" rel="noopener">' . $esc($ctaLabel) . '</a>';
        $html .= '</div></aside>';

        return $html;
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }

    /**
     * @param array<string, string> $utm
     */
    private function appendUtm(string $url, array $utm): string
    {
        $sep = str_contains($url, '?') ? '&' : '?';
        return $url . $sep . http_build_query($utm);
    }
}
