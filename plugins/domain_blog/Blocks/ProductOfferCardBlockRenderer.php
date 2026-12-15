<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\BlogProductCatalogProviderInterface;
use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer;

/**
 * Bloco de Conversão: Card de Oferta de Produto com rastreamento UTM automático
 * e consulta opcional ao vivo via BlogProductCatalogProviderInterface (DIP).
 */
final class ProductOfferCardBlockRenderer implements ContentBlockRendererInterface
{
    /**
     * @param ?\Closure(float): string $moneyFormatter
     */
    public function __construct(
        private readonly ?BlogProductCatalogProviderInterface $catalogProvider = null,
        private readonly ?\Closure $moneyFormatter = null
    ) {
    }

    public function supports(string $blockType): bool
    {
        return $blockType === 'product_offer';
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $title = trim((string)($block->data['title'] ?? ''));
        $safeUrl = BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)($block->data['product_url'] ?? ''));
        $imageUrl = BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)($block->data['image_url'] ?? ''));
        $priceBrl = (float)($block->data['price_brl'] ?? 0.0);
        $wasPriceBrl = (float)($block->data['was_price_brl'] ?? 0.0);
        $ctaLabel = trim((string)($block->data['cta_label'] ?? 'Comprar na Loja Oficial →')) ?: 'Comprar na Loja Oficial →';
        $badge = trim((string)($block->data['badge'] ?? 'Oferta Recomendada'));
        $isAvailable = true;

        $productRef = trim((string)($block->data['product_ref'] ?? $safeUrl));
        if ($this->catalogProvider !== null && $productRef !== '') {
            try {
                $live = $this->catalogProvider->resolveOffer($productRef);
                if (is_array($live)) {
                    $isAvailable = !array_key_exists('available', $live) || (bool)$live['available'];
                    if (!empty($live['title']) && is_string($live['title'])) {
                        $title = trim($live['title']);
                    }
                    if (!empty($live['product_url']) && is_string($live['product_url'])) {
                        $liveUrl = BlogUrlSanitizer::sanitizeHttpOrLocalPath($live['product_url']);
                        if ($liveUrl !== '') {
                            $safeUrl = $liveUrl;
                        }
                    }
                    if (!empty($live['image_url']) && is_string($live['image_url'])) {
                        $liveImg = BlogUrlSanitizer::sanitizeHttpOrLocalPath($live['image_url']);
                        if ($liveImg !== '') {
                            $imageUrl = $liveImg;
                        }
                    }
                    if (isset($live['price_brl']) && is_numeric($live['price_brl'])) {
                        $priceBrl = max(0.0, (float)$live['price_brl']);
                    }
                    if (isset($live['was_price_brl']) && is_numeric($live['was_price_brl'])) {
                        $wasPriceBrl = max(0.0, (float)$live['was_price_brl']);
                    }
                }
            } catch (\Throwable $e) {
                // Resiliência editorial: falha técnica no catálogo nunca derruba o artigo
                // e preserva os dados já salvos no bloco sem marcar falsamente como indisponível.
                error_log('[DomainBlog][ProductOfferCard] Falha ao consultar catálogo ao vivo: ' . $e->getMessage());
            }
        }

        if ($title === '' || ($isAvailable && $safeUrl === '')) {
            return '';
        }

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $html = '<aside class="dblog-offer-card' . ($isAvailable ? '' : ' dblog-offer-unavailable') . '">';
        if ($imageUrl !== '') {
            $html .= '<div class="dblog-offer-media"><img src="' . $esc($imageUrl) . '" alt="' . $esc($title) . '" width="220" height="220" loading="lazy" decoding="async"></div>';
        }
        $html .= '<div class="dblog-offer-body">';
        if (!$isAvailable) {
            $html .= '<span class="dblog-offer-badge">Indisponível no momento</span>';
            $html .= '<h3 class="dblog-offer-title">' . $esc($title) . '</h3>';
            $html .= '<p class="dblog-offer-unavail-msg">Esta oferta está temporariamente fora de estoque na loja.</p>';
            $html .= '</div></aside>';
            return $html;
        }

        $slug = trim((string)($context['post_slug'] ?? 'artigo'));
        $medium = (($context['post_type'] ?? 'article') === 'landing_page') ? 'landing_page' : 'article';
        $trackedUrl = BlogUrlSanitizer::appendUtm($safeUrl, [
            'utm_source'   => 'blog',
            'utm_medium'   => $medium,
            'utm_campaign' => $slug !== '' ? $slug : 'geral',
        ]);

        if ($badge !== '') {
            $html .= '<span class="dblog-offer-badge">' . $esc($badge) . '</span>';
        }
        $html .= '<h3 class="dblog-offer-title">' . $esc($title) . '</h3>';
        if ($priceBrl > 0.0) {
            $fmt = $this->moneyFormatter ?? static fn (float $v): string => 'R$ ' . number_format($v, 2, ',', '.');
            $html .= '<div class="dblog-offer-prices">';
            if ($wasPriceBrl > $priceBrl) {
                $disc = (int)round((1 - ($priceBrl / $wasPriceBrl)) * 100);
                $html .= '<span class="dblog-offer-was">' . $esc($fmt($wasPriceBrl)) . '</span>';
                $html .= '<span class="dblog-offer-disc">-' . $disc . '%</span>';
            }
            $html .= '<strong class="dblog-offer-now">' . $esc($fmt($priceBrl)) . '</strong>';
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
}
