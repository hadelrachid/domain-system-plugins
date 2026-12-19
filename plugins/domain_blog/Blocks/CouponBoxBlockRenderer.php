<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer;

/**
 * Bloco de Cupom de Desconto com cópia em 1 clique (`coupon_box`).
 */
final class CouponBoxBlockRenderer implements ContentBlockRendererInterface
{
    public function supports(string $blockType): bool
    {
        return $blockType === 'coupon_box';
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $d = $block->data;
        $code = trim((string)($d['code'] ?? ''));
        $title = trim((string)($d['title'] ?? ''));
        if ($code === '' && $title === '') {
            return '';
        }

        $displayTitle = $title !== '' ? $title : 'Cupom de Desconto';
        $description = trim((string)($d['description'] ?? ''));
        $expiresLabel = trim((string)($d['expires_label'] ?? ''));
        $ctaLabel = trim((string)($d['cta_label'] ?? 'Usar Cupom')) ?: 'Usar Cupom';
        $ctaUrl = BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)($d['cta_url'] ?? ''));

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $codeHtml = '';
        if ($code !== '') {
            $codeHtml = '<div class="dblog-coupon-code-wrap">'
                . '<code class="dblog-coupon-code">' . $esc($code) . '</code>'
                . '<button type="button" class="dblog-coupon-copy" data-dblog-copy="' . $esc($code) . '">📋 Copiar</button>'
                . '</div>';
        }

        $ctaHtml = '';
        if ($ctaUrl !== '') {
            $isExternal = preg_match('#^https?://#i', $ctaUrl) === 1;
            $attrs = $isExternal
                ? ' target="_blank" rel="sponsored nofollow noopener noreferrer"'
                : '';
            $ctaHtml = '<a href="' . $esc($ctaUrl) . '" class="dblog-coupon-cta"' . $attrs . '>' . $esc($ctaLabel) . ' →</a>';
        }

        return '<div class="dblog-coupon-box" role="region" aria-label="Cupom de desconto">'
            . '<div class="dblog-coupon-info">'
            . '<span class="dblog-coupon-tag">🎟️ Cupom</span>'
            . '<h4 class="dblog-coupon-title">' . $esc($displayTitle) . '</h4>'
            . ($description !== '' ? '<p class="dblog-coupon-desc">' . $esc($description) . '</p>' : '')
            . ($expiresLabel !== '' ? '<span class="dblog-coupon-exp">⏳ ' . $esc($expiresLabel) . '</span>' : '')
            . '</div>'
            . '<div class="dblog-coupon-actions">'
            . $codeHtml
            . $ctaHtml
            . '</div>'
            . '</div>';
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
