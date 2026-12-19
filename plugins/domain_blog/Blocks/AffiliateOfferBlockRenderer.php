<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer;

/**
 * Bloco de Conversão Editorial (OCP): Card de Oferta de Afiliado (AliExpress, Amazon, Mercado Livre, etc.).
 *
 * - Usa `rel="sponsored nofollow noopener noreferrer"` conforme diretrizes oficiais do Google Search.
 * - Preserva intacta a URL de afiliado (sem sobrescrever query params de comissão do parceiro).
 * - Exibe aviso transparente de link de afiliado (conformidade Google / CONAR / FTC).
 */
final class AffiliateOfferBlockRenderer implements ContentBlockRendererInterface
{
    public const DEFAULT_DISCLOSURE = 'Link de afiliado: podemos receber uma pequena comissão sem nenhum custo extra para você.';

    public function supports(string $blockType): bool
    {
        return $blockType === 'affiliate_offer';
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $title = trim((string)($block->data['title'] ?? ''));
        $rawUrl = trim((string)($block->data['affiliate_url'] ?? ''));
        $safeUrl = BlogUrlSanitizer::sanitizeHttpOrLocalPath($rawUrl);
        if ($title === '' || $safeUrl === '' || preg_match('#^https?://#i', $safeUrl) !== 1) {
            return '';
        }

        $partnerName = trim((string)($block->data['partner_name'] ?? 'Parceiro Oficial'));
        if ($partnerName === '') {
            $partnerName = 'Parceiro Oficial';
        }
        $imageUrl = BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)($block->data['image_url'] ?? ''));
        $badge = trim((string)($block->data['badge'] ?? ''));
        if ($badge === '') {
            $badge = 'Parceiro • ' . $partnerName;
        }
        $priceLabel = trim((string)($block->data['price_label'] ?? ''));
        $ctaLabel = trim((string)($block->data['cta_label'] ?? ''));
        if ($ctaLabel === '') {
            $ctaLabel = 'Ver Oferta em ' . $partnerName . ' ↗';
        }
        $disclosure = trim((string)($block->data['disclosure'] ?? self::DEFAULT_DISCLOSURE));

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $html = '<aside class="dblog-offer-card dblog-affiliate-card" data-affiliate-partner="' . $esc($partnerName) . '">';
        if ($imageUrl !== '') {
            $html .= '<div class="dblog-offer-media"><img src="' . $esc($imageUrl) . '" alt="' . $esc($title) . '" width="220" height="220" loading="lazy" decoding="async"></div>';
        }
        $html .= '<div class="dblog-offer-body">';
        $html .= '<span class="dblog-offer-badge">' . $esc($badge) . '</span>';
        $html .= '<h3 class="dblog-offer-title">' . $esc($title) . '</h3>';
        if ($priceLabel !== '') {
            $html .= '<div class="dblog-offer-prices"><span class="dblog-offer-now">' . $esc($priceLabel) . '</span></div>';
        }
        $html .= '<a class="dblog-offer-cta" href="' . $esc($safeUrl) . '" target="_blank" rel="sponsored nofollow noopener noreferrer">' . $esc($ctaLabel) . '</a>';
        if ($disclosure !== '') {
            $html .= '<p class="dblog-affiliate-disclosure" style="margin: 10px 0 0; font-size: 11.5px; opacity: 0.78; line-height: 1.45;">ℹ️ ' . $esc($disclosure) . '</p>';
        }
        $html .= '</div></aside>';

        return $html;
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
