<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\marketplace\Services;

use DomainSystem\Plugins\marketplace\Contracts\MarketplaceCatalogInterface;
use DomainSystem\Plugins\marketplace\DTO\MarketplaceItem;

/**
 * Catálogo Oficial da Loja de Temas (SRP).
 * Consome `domain-system-themes/marketplace.json` com cache local de 12h,
 * degradação graciosa offline e cruzamento automático com `themes/*` e `src/Plugins/flextheme/themes/*`.
 */
class ThemeMarketplaceCatalog implements MarketplaceCatalogInterface
{
    public const DEFAULT_MARKETPLACE_URL = 'https://raw.githubusercontent.com/hadelrachid/domain-system-themes/main/marketplace.json';
    public const CACHE_TTL_SECONDS = 43200; // 12 horas

    /** @var callable|null */
    private $httpFetcher;

    public function __construct(
        private readonly string $basePath,
        private readonly string $marketplaceUrl = self::DEFAULT_MARKETPLACE_URL,
        private readonly int $cacheTtlSeconds = self::CACHE_TTL_SECONDS,
        ?callable $httpFetcher = null
    ) {
        $this->httpFetcher = $httpFetcher;
    }

    public function listItems(bool $forceRefresh = false): array
    {
        $marketplace = $this->fetchMarketplace($forceRefresh);
        if ($marketplace === null || empty($marketplace['themes']) || !is_array($marketplace['themes'])) {
            return [];
        }

        $localThemes = $this->scanLocalThemes();
        $items = [];

        foreach ($marketplace['themes'] as $key => $raw) {
            if (!is_array($raw)) {
                continue;
            }

            $slug = trim((string)($raw['name'] ?? $key));
            if ($slug === '' || !preg_match('/^[a-z0-9_-]{2,64}$/i', $slug)) {
                continue;
            }

            $remoteVersion = trim((string)($raw['version'] ?? '1.0.0'));
            $installedVersion = $localThemes[$slug] ?? null;

            if ($installedVersion !== null) {
                $status = version_compare($remoteVersion, $installedVersion, '>')
                    ? MarketplaceItem::STATUS_UPDATE_AVAILABLE
                    : MarketplaceItem::STATUS_INSTALLED;
            } else {
                $status = MarketplaceItem::STATUS_AVAILABLE;
            }

            $repository = trim((string)($raw['repository'] ?? 'https://github.com/hadelrachid/domain-system-themes'));
            $downloadUrl = trim((string)($raw['download_url'] ?? ''));
            if ($downloadUrl === '' && str_starts_with($repository, 'https://github.com/')) {
                $downloadUrl = rtrim($repository, '/') . '/releases/latest/download/' . $slug . '.zip';
            }

            $tags = isset($raw['tags']) && is_array($raw['tags'])
                ? array_values(array_filter(array_map('strval', $raw['tags'])))
                : ['vitrine', 'tema-oficial'];

            $previewImage = $this->resolvePreviewImage(
                trim((string)($raw['preview_image'] ?? '')),
                $repository,
                $slug
            );

            $items[] = new MarketplaceItem(
                slug: $slug,
                type: 'theme',
                title: trim((string)($raw['title'] ?? ucwords(str_replace(['_', '-'], ' ', $slug)))),
                description: trim((string)($raw['description'] ?? '')),
                version: $remoteVersion,
                installedVersion: $installedVersion,
                status: $status,
                author: trim((string)($raw['author'] ?? 'Hadel Rachid')),
                category: trim((string)($raw['category'] ?? 'storefront')),
                ring: 3,
                verified: isset($raw['verified']) ? (bool)$raw['verified'] : true,
                featured: isset($raw['featured']) ? (bool)$raw['featured'] : true,
                repository: $repository,
                downloadUrl: $downloadUrl,
                sha256: strtolower(trim((string)($raw['sha256'] ?? ''))),
                sizeBytes: (int)($raw['size_bytes'] ?? 0),
                dependencies: [],
                tags: $tags,
                previewImage: $previewImage
            );
        }

        usort($items, static function (MarketplaceItem $a, MarketplaceItem $b): int {
            if ($a->featured !== $b->featured) {
                return $a->featured ? -1 : 1;
            }
            return strcasecmp($a->title, $b->title);
        });

        return $items;
    }

    public function findBySlug(string $slug, bool $forceRefresh = false): ?MarketplaceItem
    {
        $needle = trim($slug);
        foreach ($this->listItems($forceRefresh) as $item) {
            if ($item->slug === $needle) {
                return $item;
            }
        }
        return null;
    }

    public function clearCache(): void
    {
        $root = rtrim(str_replace('\\', '/', $this->basePath), '/');
        foreach ([
            $this->getCacheFilePath(),
            $root . '/temp/cache/marketplace_themes.json',
        ] as $cacheFile) {
            if (is_file($cacheFile)) {
                @unlink($cacheFile);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function scanLocalThemes(): array
    {
        $root = rtrim(str_replace('\\', '/', $this->basePath), '/');
        $roots = [
            $root . '/src/Plugins/flextheme/themes',
            $root . '/themes',
        ];

        $found = [];
        foreach ($roots as $themeRoot) {
            if (!is_dir($themeRoot)) {
                continue;
            }
            foreach (glob($themeRoot . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $folder = basename($dir);
                $version = '1.0.0';
                $manifest = $dir . '/theme.json';
                if (is_file($manifest)) {
                    $meta = json_decode((string)@file_get_contents($manifest), true);
                    if (is_array($meta) && !empty($meta['version'])) {
                        $version = (string)$meta['version'];
                    }
                }
                if (!isset($found[$folder]) || version_compare($version, $found[$folder], '>')) {
                    $found[$folder] = $version;
                }
            }
        }

        return $found;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchMarketplace(bool $forceRefresh): ?array
    {
        $cacheFile = $this->getCacheFilePath();
        $staleData = null;

        if (is_file($cacheFile)) {
            $cachedRaw = @file_get_contents($cacheFile);
            $decoded = is_string($cachedRaw) ? json_decode($cachedRaw, true) : null;
            if (is_array($decoded)) {
                $staleData = $decoded;
                if (!$forceRefresh && (time() - (int)@filemtime($cacheFile)) < $this->cacheTtlSeconds) {
                    return $decoded;
                }
            }
        }

        $fetchUrl = $this->marketplaceUrl;
        if ($forceRefresh && $this->httpFetcher === null && preg_match('#^https?://#i', $fetchUrl)) {
            $fetchUrl .= (str_contains($fetchUrl, '?') ? '&' : '?') . 't=' . time();
        }
        $body = $this->downloadJson($fetchUrl);
        if ($body !== null) {
            $decoded = json_decode($body, true);
            if (is_array($decoded) && !empty($decoded['themes'])) {
                $cacheDir = dirname($cacheFile);
                if (!is_dir($cacheDir)) {
                    @mkdir($cacheDir, 0775, true);
                }
                @file_put_contents($cacheFile, $body, LOCK_EX);
                return $decoded;
            }
        }

        return $staleData;
    }

    private function downloadJson(string $url): ?string
    {
        if ($this->httpFetcher !== null) {
            $result = ($this->httpFetcher)($url);
            return is_string($result) && $result !== '' ? $result : null;
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_USERAGENT      => 'DomainSystem-Marketplace/1.0',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $response = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if (is_string($response) && $httpCode === 200) {
                return $response;
            }
            return null;
        }

        $ctx = stream_context_create([
            'http' => [
                'method'     => 'GET',
                'timeout'    => 10,
                'user_agent' => 'DomainSystem-Marketplace/1.0',
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);
        $response = @file_get_contents($url, false, $ctx);
        return is_string($response) && $response !== '' ? $response : null;
    }

    private function resolvePreviewImage(string $rawPreview, string $repository, string $slug): string
    {
        if ($rawPreview !== '' && preg_match('#^https://#i', $rawPreview)) {
            return $rawPreview;
        }

        if (preg_match('#^https://github\.com/([^/]+)/([^/]+?)(?:\.git)?/?$#i', $repository, $m)) {
            $owner = $m[1];
            $repo = $m[2];
            if ($rawPreview !== '') {
                return "https://raw.githubusercontent.com/{$owner}/{$repo}/main/" . ltrim($rawPreview, '/');
            }
            if (strtolower($repo) === 'domain-system-themes') {
                return "https://raw.githubusercontent.com/{$owner}/{$repo}/main/themes/{$slug}/assets/banner.png";
            }
            return "https://raw.githubusercontent.com/{$owner}/{$repo}/main/assets/banner.png";
        }

        return '';
    }

    private function getCacheFilePath(): string
    {
        return rtrim(str_replace('\\', '/', $this->basePath), '/') . '/temp/cache/marketplace_themes_catalog.json';
    }
}
