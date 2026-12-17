<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Controllers;

use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Plugins\seo\Contracts\MerchantFeedGeneratorInterface;
use DomainSystem\Plugins\seo\Contracts\RobotsTxtGeneratorInterface;
use DomainSystem\Plugins\seo\Contracts\SitemapGeneratorInterface;
use DomainSystem\Plugins\seo\Services\GoogleMerchantFeedGenerator;

/**
 * Controlador Público de Feeds SEO (SRP):
 * Serve /sitemap.xml, /robots.txt e /feed/google-shopping.xml consumidos por Googlebot e Google Merchant Center.
 */
class SeoPublicFeedController
{
    private MerchantFeedGeneratorInterface $merchantFeedGenerator;
    private ?string $cacheDir;
    private int $cacheTtlSeconds;

    public function __construct(
        private readonly SitemapGeneratorInterface $sitemapGenerator,
        private readonly RobotsTxtGeneratorInterface $robotsGenerator,
        private readonly ?OsRuntimeInterface $runtime = null,
        ?MerchantFeedGeneratorInterface $merchantFeedGenerator = null,
        ?string $cacheDir = null,
        int $cacheTtlSeconds = 900
    ) {
        $this->merchantFeedGenerator = $merchantFeedGenerator ?? new GoogleMerchantFeedGenerator();
        if ($cacheDir !== null) {
            $this->cacheDir = rtrim($cacheDir, '/\\');
        } elseif (PHP_SAPI !== 'cli' && defined('DOMAIN_SYSTEM_ROOT')) {
            $this->cacheDir = rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') . '/temp/seo_cache';
        } else {
            $this->cacheDir = null;
        }
        $this->cacheTtlSeconds = max(60, $cacheTtlSeconds);
    }

    public function sitemap(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl($request);
        $cacheKey = 'sitemap.xml';
        $cached = $this->readCache($cacheKey);

        if ($cached !== null) {
            return $this->buildCachedResponse($request, $cached['body'], 'application/xml; charset=UTF-8', $this->cacheTtlSeconds, $cached['mtime']);
        }

        // Lock exclusivo contra cache-stampede: 100 requisições simultâneas reconstroem o XML apenas 1 vez
        $lock = $this->acquireCacheLock($cacheKey);
        try {
            $cached = $this->readCache($cacheKey);
            if ($cached !== null) {
                return $this->buildCachedResponse($request, $cached['body'], 'application/xml; charset=UTF-8', $this->cacheTtlSeconds, $cached['mtime']);
            }

            $entries = [
                [
                    'loc'        => $baseUrl . '/',
                    'lastmod'    => gmdate('Y-m-d'),
                    'changefreq' => 'daily',
                    'priority'   => '1.0',
                ],
            ];

            if ($this->runtime !== null) {
                $collected = $this->runtime->applyFilter('seo.sitemap.collect', $entries, $baseUrl);
                if (is_array($collected)) {
                    $entries = $collected;
                }
            }

            $xml = $this->sitemapGenerator->generateXml($entries);
            $mtime = $this->writeCache($cacheKey, $xml);
        } finally {
            $this->releaseCacheLock($lock);
        }

        return $this->buildCachedResponse($request, $xml, 'application/xml; charset=UTF-8', $this->cacheTtlSeconds, $mtime);
    }

    public function robots(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl($request);
        $extraDisallows = [];

        if ($this->runtime !== null) {
            $filtered = $this->runtime->applyFilter('seo.robots.disallow', $extraDisallows, $baseUrl);
            if (is_array($filtered)) {
                $extraDisallows = $filtered;
            }
        }

        $txt = $this->robotsGenerator->generate($baseUrl, $extraDisallows);

        return $this->buildCachedResponse($request, $txt, 'text/plain; charset=UTF-8', 3600, time());
    }

    /**
     * Serve `/llms.txt` dinâmico no padrão llmstxt.org para descoberta por agentes de IA.
     */
    public function llmsTxt(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl($request);
        $cacheKey = 'llms.txt';
        $cached = $this->readCache($cacheKey);

        if ($cached !== null) {
            return $this->buildCachedResponse($request, $cached['body'], 'text/markdown; charset=UTF-8', $this->cacheTtlSeconds, $cached['mtime']);
        }

        $lock = $this->acquireCacheLock($cacheKey);
        try {
            $cached = $this->readCache($cacheKey);
            if ($cached !== null) {
                return $this->buildCachedResponse($request, $cached['body'], 'text/markdown; charset=UTF-8', $this->cacheTtlSeconds, $cached['mtime']);
            }

            $entries = [];
            if ($this->runtime !== null) {
                $collected = $this->runtime->applyFilter('seo.sitemap.collect', [], $baseUrl);
                if (is_array($collected)) {
                    $entries = $collected;
                }
            }

            $host = parse_url($baseUrl, PHP_URL_HOST) ?: 'DomainSystem';
            $products = [];
            $articles = [];
            $otherPages = [];

            foreach ($entries as $entry) {
                $loc = is_array($entry) ? trim((string)($entry['loc'] ?? '')) : '';
                if ($loc === '' || !preg_match('#^https?://#i', $loc)) {
                    continue;
                }
                $path = (string)(parse_url($loc, PHP_URL_PATH) ?? '/');
                $label = trim(str_replace(['-', '_'], ' ', basename(rtrim($path, '/'))));
                $label = $label !== '' ? ucfirst($label) : $path;

                if (str_contains($path, '/produto/') && count($products) < 30) {
                    $products[] = "- [{$label}]({$loc})";
                } elseif (str_contains($path, '/blog/') && $path !== '/blog' && count($articles) < 20) {
                    $articles[] = "- [{$label}]({$loc})";
                } elseif ($path !== '/' && count($otherPages) < 15) {
                    $otherPages[] = "- [{$label}]({$loc})";
                }
            }

            $lines = [
                "# {$host}",
                '',
                "> Official storefront, product catalog, and editorial hub powered by DomainSystem OS.",
                '',
                '## Core Endpoints',
                "- [Home]({$baseUrl}/)",
                "- [XML Sitemap]({$baseUrl}/sitemap.xml)",
                "- [Google Shopping Feed]({$baseUrl}/feed/google-shopping.xml)",
                "- [Robots Policy]({$baseUrl}/robots.txt)",
                "- [MCP Server Card]({$baseUrl}/.well-known/mcp/server-card.json)",
            ];

            if ($otherPages !== []) {
                $lines[] = '';
                $lines[] = '## Storefront & Navigation';
                $lines = array_merge($lines, $otherPages);
            }

            if ($products !== []) {
                $lines[] = '';
                $lines[] = '## Featured Products';
                $lines = array_merge($lines, $products);
            }

            if ($articles !== []) {
                $lines[] = '';
                $lines[] = '## Blog & Guides';
                $lines = array_merge($lines, $articles);
            }

            $md = implode("\n", $lines) . "\n";
            $mtime = $this->writeCache($cacheKey, $md);
        } finally {
            $this->releaseCacheLock($lock);
        }

        return $this->buildCachedResponse($request, $md, 'text/markdown; charset=UTF-8', $this->cacheTtlSeconds, $mtime);
    }

    public function googleShoppingFeed(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl($request);
        $cacheKey = 'merchant_feed.xml';
        $cached = $this->readCache($cacheKey);

        if ($cached !== null) {
            return $this->buildCachedResponse($request, $cached['body'], 'application/xml; charset=UTF-8', $this->cacheTtlSeconds, $cached['mtime']);
        }

        $items = [];

        if ($this->runtime !== null) {
            $collected = $this->runtime->applyFilter('seo.merchant_feed.collect', $items, $baseUrl);
            if (is_array($collected)) {
                $items = $collected;
            }

            // Plugue opcional de mídia (`media.resolve_url`): permite plugins como `domain_media`
            // reescreverem URLs externas para cache local sob o domínio da loja sem acoplamento.
            foreach ($items as &$item) {
                if (!is_array($item)) {
                    continue;
                }
                if (!empty($item['image_link']) && is_string($item['image_link'])) {
                    $resolved = $this->runtime->applyFilter(
                        'media.resolve_url',
                        $item['image_link'],
                        $baseUrl,
                        ['context' => 'google_merchant_feed', 'item_id' => (string)($item['id'] ?? '')]
                    );
                    if (is_string($resolved) && trim($resolved) !== '') {
                        $item['image_link'] = trim($resolved);
                    }
                }
                if (!empty($item['additional_image_links']) && is_array($item['additional_image_links'])) {
                    $resolvedExtras = [];
                    foreach ($item['additional_image_links'] as $extraImg) {
                        if (!is_string($extraImg) || trim($extraImg) === '') {
                            continue;
                        }
                        $resExtra = $this->runtime->applyFilter(
                            'media.resolve_url',
                            trim($extraImg),
                            $baseUrl,
                            ['context' => 'google_merchant_feed', 'item_id' => (string)($item['id'] ?? '')]
                        );
                        $resolvedExtras[] = (is_string($resExtra) && trim($resExtra) !== '') ? trim($resExtra) : trim($extraImg);
                    }
                    $item['additional_image_links'] = $resolvedExtras;
                }
            }
            unset($item);
        }

        $xml = $this->merchantFeedGenerator->generateGoogleShoppingXml($items, [
            'title'       => 'Catálogo Oficial — Google Shopping',
            'link'        => $baseUrl,
            'description' => 'Feed automatizado de produtos ativos para Google Merchant Center.',
        ]);

        $mtime = $this->writeCache($cacheKey, $xml);

        return $this->buildCachedResponse($request, $xml, 'application/xml; charset=UTF-8', $this->cacheTtlSeconds, $mtime);
    }

    /**
     * @return array{body: string, mtime: int}|null
     */
    private function readCache(string $filename): ?array
    {
        if ($this->cacheDir === null) {
            return null;
        }
        $path = $this->cacheDir . '/' . $filename;
        if (!is_file($path)) {
            return null;
        }
        $mtime = (int)@filemtime($path);
        if ($mtime <= 0 || (time() - $mtime) > $this->cacheTtlSeconds) {
            return null;
        }
        $body = @file_get_contents($path);
        if (!is_string($body) || $body === '') {
            return null;
        }
        return ['body' => $body, 'mtime' => $mtime];
    }

    private function writeCache(string $filename, string $body): int
    {
        $now = time();
        if ($this->cacheDir === null || $body === '') {
            return $now;
        }
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0775, true);
        }
        $path = $this->cacheDir . '/' . $filename;
        $tmp = $path . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
        if (@file_put_contents($tmp, $body, LOCK_EX) !== false) {
            @rename($tmp, $path);
        }
        return $now;
    }

    /**
     * @return resource|null
     */
    private function acquireCacheLock(string $filename)
    {
        if ($this->cacheDir === null) {
            return null;
        }
        if (!is_dir($this->cacheDir) && !@mkdir($this->cacheDir, 0775, true) && !is_dir($this->cacheDir)) {
            return null;
        }
        $fp = @fopen($this->cacheDir . '/' . $filename . '.lock', 'c+');
        if ($fp === false) {
            return null;
        }
        @flock($fp, LOCK_EX);
        return $fp;
    }

    /**
     * @param resource|null $lock
     */
    private function releaseCacheLock($lock): void
    {
        if (is_resource($lock)) {
            @flock($lock, LOCK_UN);
            @fclose($lock);
        }
    }

    private function buildCachedResponse(
        Request $request,
        string $body,
        string $contentType,
        int $maxAge,
        int $mtime
    ): ResponseInterface {
        $etag = '"' . md5($body) . '"';
        $lastModified = gmdate('D, d M Y H:i:s', $mtime) . ' GMT';
        $headers = [
            'Content-Type'  => $contentType,
            'Cache-Control' => 'public, max-age=' . $maxAge . ', stale-while-revalidate=300',
            'ETag'          => $etag,
            'Last-Modified' => $lastModified,
        ];

        $ifNoneMatch = trim((string)$request->header('If-None-Match'));
        if ($ifNoneMatch === '' && !empty($_SERVER['HTTP_IF_NONE_MATCH'])) {
            $ifNoneMatch = trim((string)$_SERVER['HTTP_IF_NONE_MATCH']);
        }
        if ($ifNoneMatch !== '' && ($ifNoneMatch === $etag || $ifNoneMatch === 'W/' . $etag)) {
            return new Response('', 304, $headers);
        }

        return new Response($body, 200, $headers);
    }

    public function resolveBaseUrl(?Request $request = null): string
    {
        // Prioridade 1: APP_URL confiável no .env (evita envenenamento de cache via cabeçalho Host forjado)
        $appUrl = rtrim(trim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: '')), '/');
        if ($appUrl !== '' && preg_match('#^https?://#i', $appUrl)) {
            return $appUrl;
        }

        if (defined('BASE_URL') && is_string(BASE_URL)) {
            $base = rtrim(trim(BASE_URL), '/');
            if ($base !== '' && preg_match('#^https?://#i', $base)) {
                return $base;
            }
        }

        $host = '';
        if ($request !== null) {
            $host = trim((string)$request->header('Host'));
        }
        if ($host === '' && !empty($_SERVER['HTTP_HOST'])) {
            $host = trim((string)$_SERVER['HTTP_HOST']);
        }

        if ($host !== '' && preg_match('/^[a-z0-9.\-:\[\]]+$/i', $host)) {
            $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? null) == 443)
                || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
            $scheme = $https ? 'https' : 'http';
            $basePath = defined('BASE_URL') && is_string(BASE_URL) && str_starts_with(BASE_URL, '/')
                ? rtrim(BASE_URL, '/')
                : '';
            return $scheme . '://' . $host . $basePath;
        }

        return 'http://localhost';
    }
}
