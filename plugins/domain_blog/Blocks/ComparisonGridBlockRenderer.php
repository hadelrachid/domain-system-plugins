<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer;

/**
 * Bloco Comparativo Lado a Lado (`comparison_grid`).
 * Ideal para artigos "Produto A vs Produto B" ou "Top 3 Melhores".
 */
final class ComparisonGridBlockRenderer implements ContentBlockRendererInterface
{
    public function supports(string $blockType): bool
    {
        return $blockType === 'comparison_grid';
    }

    /**
     * @param mixed $raw
     * @return list<array{name: string, badge: string, image_url: string, price_label: string, highlights: list<string>, cta_label: string, cta_url: string}>
     */
    public static function parseItems(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $name = trim((string)($entry['name'] ?? ($entry['title'] ?? '')));
            if ($name === '') {
                continue;
            }

            $rawHl = $entry['highlights'] ?? [];
            $highlights = [];
            if (is_string($rawHl)) {
                foreach (preg_split('/\r?\n/', $rawHl) ?: [] as $line) {
                    $clean = trim((string)preg_replace('/^[\*\-•]\s+/', '', trim($line)));
                    if ($clean !== '') {
                        $highlights[] = $clean;
                    }
                }
            } elseif (is_array($rawHl)) {
                foreach ($rawHl as $h) {
                    $clean = trim((string)$h);
                    if ($clean !== '') {
                        $highlights[] = $clean;
                    }
                }
            }

            $out[] = [
                'name'        => $name,
                'badge'       => trim((string)($entry['badge'] ?? '')),
                'image_url'   => BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)($entry['image_url'] ?? '')),
                'price_label' => trim((string)($entry['price_label'] ?? ($entry['price'] ?? ''))),
                'highlights'  => array_slice($highlights, 0, 6),
                'cta_label'   => trim((string)($entry['cta_label'] ?? 'Ver Oferta')) ?: 'Ver Oferta',
                'cta_url'     => BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)($entry['cta_url'] ?? '')),
            ];
        }

        return array_slice($out, 0, 4);
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $items = self::parseItems($block->data['items'] ?? []);
        if ($items === []) {
            return '';
        }

        $title = trim((string)($block->data['title'] ?? ''));
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $cardsHtml = '';
        foreach ($items as $item) {
            $badgeHtml = $item['badge'] !== ''
                ? '<span class="dblog-compare-badge">' . $esc($item['badge']) . '</span>'
                : '';

            $imgHtml = $item['image_url'] !== ''
                ? '<div class="dblog-compare-media"><img src="' . $esc($item['image_url']) . '" alt="' . $esc($item['name']) . '" loading="lazy" decoding="async"></div>'
                : '';

            $priceHtml = $item['price_label'] !== ''
                ? '<div class="dblog-compare-price">' . $esc($item['price_label']) . '</div>'
                : '';

            $hlHtml = '';
            if ($item['highlights'] !== []) {
                $lis = '';
                foreach ($item['highlights'] as $h) {
                    $lis .= '<li>✓ ' . $esc($h) . '</li>';
                }
                $hlHtml = '<ul class="dblog-compare-list">' . $lis . '</ul>';
            }

            $ctaHtml = '';
            if ($item['cta_url'] !== '') {
                $isExternal = preg_match('#^https?://#i', $item['cta_url']) === 1;
                $linkAttrs = $isExternal
                    ? ' target="_blank" rel="sponsored nofollow noopener noreferrer"'
                    : '';
                $ctaHtml = '<a href="' . $esc($item['cta_url']) . '" class="dblog-compare-cta"' . $linkAttrs . '>' . $esc($item['cta_label']) . ' →</a>';
            }

            $cardsHtml .= '<article class="dblog-compare-card">'
                . $badgeHtml
                . $imgHtml
                . '<h4 class="dblog-compare-name">' . $esc($item['name']) . '</h4>'
                . $priceHtml
                . $hlHtml
                . $ctaHtml
                . '</article>';
        }

        $titleHtml = $title !== ''
            ? '<h3 class="dblog-compare-title">⚔️ ' . $esc($title) . '</h3>'
            : '';

        return '<section class="dblog-compare-wrap" aria-label="Comparativo de produtos">'
            . $titleHtml
            . '<div class="dblog-compare-grid">' . $cardsHtml . '</div>'
            . '</section>';
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
