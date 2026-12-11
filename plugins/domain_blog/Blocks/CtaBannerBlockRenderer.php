<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer;

final class CtaBannerBlockRenderer implements ContentBlockRendererInterface
{
    public function supports(string $blockType): bool
    {
        return $blockType === 'cta_banner';
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $title = trim((string)($block->data['title'] ?? ''));
        $subtitle = trim((string)($block->data['subtitle'] ?? ''));
        $ctaLabel = trim((string)($block->data['cta_label'] ?? 'Aproveitar Oferta →')) ?: 'Aproveitar Oferta →';
        $safeUrl = BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)($block->data['cta_url'] ?? ''));

        if ($title === '' || $safeUrl === '') {
            return '';
        }

        $slug = trim((string)($context['post_slug'] ?? 'lp'));
        $trackedUrl = BlogUrlSanitizer::appendUtm($safeUrl, [
            'utm_source'   => 'blog',
            'utm_medium'   => 'cta_banner',
            'utm_campaign' => $slug !== '' ? $slug : 'geral',
        ]);

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $html = '<section class="dblog-cta-banner">';
        $html .= '<h3>' . $esc($title) . '</h3>';
        if ($subtitle !== '') {
            $html .= '<p>' . $esc($subtitle) . '</p>';
        }
        $html .= '<a href="' . $esc($trackedUrl) . '" class="dblog-cta-btn">' . $esc($ctaLabel) . '</a>';
        $html .= '</section>';
        return $html;
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
