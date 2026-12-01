<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Services;

use DomainSystem\Plugins\seo\Contracts\SitemapGeneratorInterface;

/**
 * Gerador nativo de Sitemap XML 0.9 (Zero Dependências, ENT_XML1, Deduplicado, Limite 50.000).
 */
class XmlSitemapGenerator implements SitemapGeneratorInterface
{
    private const ALLOWED_CHANGEFREQ = [
        'always',
        'hourly',
        'daily',
        'weekly',
        'monthly',
        'yearly',
        'never',
    ];

    public function generateXml(array $entries): string
    {
        $seen = [];
        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        $count = 0;

        foreach ($entries as $entry) {
            if ($count >= self::MAX_URLS) {
                break;
            }
            if (!is_array($entry)) {
                continue;
            }

            $loc = trim((string)($entry['loc'] ?? ''));
            if ($loc === '' || !preg_match('#^https?://#i', $loc)) {
                continue;
            }
            if (isset($seen[$loc])) {
                continue;
            }

            $seen[$loc] = true;
            $count++;

            $xmlLoc = $this->escapeXml($loc);
            $block = "  <url>\n    <loc>{$xmlLoc}</loc>\n";

            $lastmod = trim((string)($entry['lastmod'] ?? ''));
            if ($lastmod !== '') {
                $normalizedDate = $this->normalizeLastMod($lastmod);
                if ($normalizedDate !== null) {
                    $block .= '    <lastmod>' . $this->escapeXml($normalizedDate) . "</lastmod>\n";
                }
            }

            $changefreq = strtolower(trim((string)($entry['changefreq'] ?? '')));
            if ($changefreq !== '' && in_array($changefreq, self::ALLOWED_CHANGEFREQ, true)) {
                $block .= "    <changefreq>{$changefreq}</changefreq>\n";
            }

            if (isset($entry['priority']) && is_numeric($entry['priority'])) {
                $prio = max(0.0, min(1.0, (float)$entry['priority']));
                $block .= '    <priority>' . number_format($prio, 1, '.', '') . "</priority>\n";
            }

            $block .= "  </url>";
            $lines[] = $block;
        }

        $lines[] = '</urlset>';

        return implode("\n", $lines) . "\n";
    }

    private function escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function normalizeLastMod(string $raw): ?string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return $raw;
        }
        $ts = strtotime($raw);
        if ($ts === false) {
            return null;
        }
        return gmdate('Y-m-d', $ts);
    }
}
