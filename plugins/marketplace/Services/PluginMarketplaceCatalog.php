<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\marketplace\Services;

use DomainSystem\Plugins\marketplace\Contracts\MarketplaceCatalogInterface;
use DomainSystem\Plugins\marketplace\DTO\MarketplaceItem;

/**
 * Catálogo Oficial da Loja de Plugins (SRP).
 * Consome `domain-system-plugins/marketplace.json` com cache local de 12h,
 * degradação graciosa offline e cruzamento automático com `src/Plugins/*`.
 */
class PluginMarketplaceCatalog implements MarketplaceCatalogInterface
{
    public const DEFAULT_MARKETPLACE_URL = 'https://raw.githubusercontent.com/hadelrachid/domain-system-plugins/main/marketplace.json';
    public const CACHE_TTL_SECONDS = 43200; // 12 horas

    /**
     * Metadados oficiais de enriquecimento da Fase 1 (retrocompatível com marketplace.json v1).
     *
     * @var array<string, array<string, mixed>>
     */
    private const OFFICIAL_METADATA = [
        'domain_drop' => [
            'title'        => 'DomainDrop — Dropshipping AliExpress',
            'category'     => 'ecommerce',
            'ring'         => 3,
            'featured'     => true,
            'repository'   => 'https://github.com/hadelrachid/domain_drop',
            'dependencies' => ['commerce'],
            'tags'         => ['dropshipping', 'aliexpress', 'ecommerce', 'automacao'],
        ],
        'commerce' => [
            'title'        => 'DomainCommerce — Loja Virtual & Checkout',
            'category'     => 'ecommerce',
            'ring'         => 3,
            'featured'     => true,
            'repository'   => 'https://github.com/hadelrachid/commerce',
            'dependencies' => [],
            'tags'         => ['ecommerce', 'checkout', 'pix', 'mercado-pago'],
        ],
        'academy' => [
            'title'        => 'DomainAcademy — Plataforma de Cursos (LMS)',
            'category'     => 'education',
            'ring'         => 3,
            'featured'     => true,
            'repository'   => 'https://github.com/hadelrachid/academy',
            'dependencies' => [],
            'tags'         => ['cursos', 'lms', 'educacao', 'certificados'],
        ],
        'seo' => [
            'title'        => 'DomainSEO & Performance Hub',
            'category'     => 'seo',
            'ring'         => 2,
            'featured'     => true,
            'repository'   => 'https://github.com/hadelrachid/seo',
            'dependencies' => [],
            'tags'         => ['seo', 'pagespeed', 'sitemap', 'json-ld', 'redirects'],
        ],
        'flextheme' => [
            'title'        => 'FlexTheme — Motor de Temas & Vitrines',
            'category'     => 'themes',
            'ring'         => 2,
            'featured'     => true,
            'repository'   => 'https://github.com/hadelrachid/flextheme',
            'dependencies' => [],
            'tags'         => ['temas', 'frontend', 'cms', 'vitrine'],
        ],
        'analytics' => [
            'title'        => 'DomainAnalytics — Telemetria & Visitas',
            'category'     => 'utilities',
            'ring'         => 2,
            'featured'     => false,
            'repository'   => 'https://github.com/hadelrachid/analytics',
            'dependencies' => [],
            'tags'         => ['analytics', 'metricas', 'visitas'],
        ],
        'cookie_consent' => [
            'title'        => 'Cookie Consent — Conformidade LGPD/GDPR',
            'category'     => 'security',
            'ring'         => 2,
            'featured'     => false,
            'repository'   => 'https://github.com/hadelrachid/domain-system-plugins',
            'dependencies' => [],
            'tags'         => ['lgpd', 'gdpr', 'cookies', 'privacidade'],
        ],
        'radio_online' => [
            'title'        => 'Rádio Online — Player Streaming',
            'category'     => 'media',
            'ring'         => 3,
            'featured'     => false,
            'repository'   => 'https://github.com/hadelrachid/domain-system-plugins',
            'dependencies' => [],
            'tags'         => ['radio', 'audio', 'streaming'],
        ],
        'clock_widget' => [
            'title'        => 'Clock Widget — Relógio & Fuso Horário',
            'category'     => 'utilities',
            'ring'         => 3,
            'featured'     => false,
            'repository'   => 'https://github.com/hadelrachid/domain-system-plugins',
            'dependencies' => [],
            'tags'         => ['widget', 'relogio'],
        ],
        'marketplace' => [
            'title'        => 'DomainMarketplace — Loja de Plugins & Temas',
            'category'     => 'utilities',
            'ring'         => 2,
            'featured'     => false,
            'repository'   => 'https://github.com/hadelrachid/marketplace',
            'dependencies' => [],
            'tags'         => ['marketplace', 'loja', 'plugins', 'temas'],
        ],
        'multilang' => [
            'title'        => 'DomainMultiLang — Multi-Idioma & Multi-Moeda',
            'category'     => 'ecommerce',
            'ring'         => 3,
            'featured'     => true,
            'repository'   => 'https://github.com/hadelrachid/multilang',
            'dependencies' => [],
            'tags'         => ['i18n', 'idiomas', 'moedas', 'internacional'],
        ],
        'domain_blog' => [
            'title'        => 'DomainBlog — Portal Editorial & Reviews',
            'category'     => 'seo',
            'ring'         => 3,
            'featured'     => true,
            'repository'   => 'https://github.com/hadelrachid/domain_blog',
            'dependencies' => [],
            'tags'         => ['blog', 'reviews', 'seo', 'blocos'],
        ],
        'domain_mail' => [
            'title'        => 'DomainMail — Central SMTP Autenticado',
            'category'     => 'utilities',
            'ring'         => 3,
            'featured'     => true,
            'repository'   => 'https://github.com/hadelrachid/domain-system-plugins',
            'dependencies' => [],
            'tags'         => ['email', 'smtp', 'notificacoes', 'transacional'],
        ],
        'domain_manual' => [
            'title'        => 'DomainManual — Central de Manuais & Tutoriais',
            'category'     => 'education',
            'ring'         => 3,
            'featured'     => true,
            'repository'   => 'https://github.com/hadelrachid/domain_manual',
            'dependencies' => [],
            'tags'         => ['manual', 'tutoriais', 'documentacao', 'youtube'],
        ],
        'store_customizer' => [
            'title'        => 'Store Customizer — Identidade & Paletas',
            'category'     => 'themes',
            'ring'         => 3,
            'featured'     => true,
            'repository'   => 'https://github.com/hadelrachid/store_customizer',
            'dependencies' => [],
            'tags'         => ['white-label', 'logo', 'paletas', 'lgpd', 'institucional'],
        ],
        'domain_media' => [
            'title'        => 'DomainMedia — Otimizador WebP & Mídia',
            'category'     => 'media',
            'ring'         => 3,
            'featured'     => true,
            'repository'   => 'https://github.com/hadelrachid/domain_media',
            'dependencies' => [],
            'tags'         => ['midia', 'webp', 'imagens', 'performance'],
        ],
        'domain_mcp' => [
            'title'        => 'DomainMCP — Servidor de Ferramentas IA',
            'category'     => 'utilities',
            'ring'         => 3,
            'featured'     => true,
            'repository'   => 'https://github.com/hadelrachid/domain_mcp',
            'dependencies' => [],
            'tags'         => ['mcp', 'ia', 'automacao', 'api'],
        ],
        'dropship_sandbox' => [
            'title'        => 'Dropship Sandbox — Homologação & Testes',
            'category'     => 'ecommerce',
            'ring'         => 3,
            'featured'     => false,
            'repository'   => 'https://github.com/hadelrachid/dropship_sandbox',
            'dependencies' => ['domain_drop'],
            'tags'         => ['sandbox', 'testes', 'homologacao', 'dropshipping'],
        ],
    ];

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
        if ($marketplace === null || empty($marketplace['plugins']) || !is_array($marketplace['plugins'])) {
            return [];
        }

        $localPlugins = $this->scanLocalPlugins();
        $items = [];

        foreach ($marketplace['plugins'] as $key => $raw) {
            if (!is_array($raw)) {
                continue;
            }

            $slug = trim((string)($raw['slug'] ?? $key));
            if ($slug === '' || !preg_match('/^[a-z0-9_-]{2,64}$/i', $slug)) {
                continue;
            }

            $official = self::OFFICIAL_METADATA[$slug] ?? [];
            $remoteVersion = trim((string)($raw['version'] ?? '0.0.0'));
            $local = $localPlugins[$slug] ?? null;

            $installedVersion = $local['version'] ?? null;
            if ($local !== null && !empty($local['core'])) {
                $status = MarketplaceItem::STATUS_CORE_PROTECTED;
            } elseif ($installedVersion !== null) {
                $status = version_compare($remoteVersion, $installedVersion, '>')
                    ? MarketplaceItem::STATUS_UPDATE_AVAILABLE
                    : MarketplaceItem::STATUS_INSTALLED;
            } else {
                $status = MarketplaceItem::STATUS_AVAILABLE;
            }

            $title = trim((string)($raw['title'] ?? ''));
            if ($title === '' || strtolower($title) === strtolower($slug)) {
                $title = (string)($official['title'] ?? ucwords(str_replace(['_', '-'], ' ', $slug)));
            }

            $repository = trim((string)($raw['repository'] ?? ($official['repository'] ?? 'https://github.com/hadelrachid/domain-system-plugins')));
            $dependencies = isset($raw['dependencies']) && is_array($raw['dependencies'])
                ? array_values(array_filter(array_map('strval', $raw['dependencies'])))
                : (array)($official['dependencies'] ?? []);
            $tags = isset($raw['tags']) && is_array($raw['tags'])
                ? array_values(array_filter(array_map('strval', $raw['tags'])))
                : (array)($official['tags'] ?? []);

            $verified = isset($raw['verified'])
                ? (bool)$raw['verified']
                : isset(self::OFFICIAL_METADATA[$slug]);

            $previewImage = $this->resolvePreviewImage(
                trim((string)($raw['preview_image'] ?? '')),
                $repository,
                $slug
            );

            $items[] = new MarketplaceItem(
                slug: $slug,
                type: 'plugin',
                title: $title,
                description: trim((string)($raw['description'] ?? '')),
                version: $remoteVersion,
                installedVersion: $installedVersion,
                status: $status,
                author: trim((string)($raw['author'] ?? 'Hadel Rachid')),
                category: trim((string)($raw['category'] ?? ($official['category'] ?? 'utilities'))),
                ring: (int)($raw['ring'] ?? ($official['ring'] ?? 3)),
                verified: $verified,
                featured: isset($raw['featured']) ? (bool)$raw['featured'] : (bool)($official['featured'] ?? false),
                repository: $repository,
                downloadUrl: trim((string)($raw['download_url'] ?? '')),
                sha256: strtolower(trim((string)($raw['sha256'] ?? ''))),
                sizeBytes: (int)($raw['size_bytes'] ?? 0),
                dependencies: $dependencies,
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
        $cacheFile = $this->getCacheFilePath();
        if (is_file($cacheFile)) {
            @unlink($cacheFile);
        }
    }

    /**
     * @return array<int, string>
     */
    public function getInstalledSlugs(): array
    {
        return array_keys($this->scanLocalPlugins());
    }

    /**
     * @return array<string, array{version: string, core: bool}>
     */
    private function scanLocalPlugins(): array
    {
        $pluginsPath = rtrim(str_replace('\\', '/', $this->basePath), '/') . '/src/Plugins';
        if (!is_dir($pluginsPath)) {
            return [];
        }

        $installed = [];
        foreach (glob($pluginsPath . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $manifestFile = $dir . '/plugin.json';
            if (!is_file($manifestFile)) {
                continue;
            }
            $meta = json_decode((string)@file_get_contents($manifestFile), true);
            if (!is_array($meta)) {
                continue;
            }
            $slug = basename($dir);
            $installed[$slug] = [
                'version' => (string)($meta['version'] ?? '0.0.0'),
                'core'    => !empty($meta['core']),
            ];
        }

        return $installed;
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
            if (is_array($decoded) && !empty($decoded['plugins'])) {
                $cacheDir = dirname($cacheFile);
                if (!is_dir($cacheDir)) {
                    @mkdir($cacheDir, 0775, true);
                }
                @file_put_contents($cacheFile, $body, LOCK_EX);
                return $decoded;
            }
        }

        // Degradação graciosa: se GitHub estiver offline, usa último cache válido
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
            if (strtolower($repo) === 'domain-system-plugins') {
                return "https://raw.githubusercontent.com/{$owner}/{$repo}/main/plugins/{$slug}/assets/banner.png";
            }
            return "https://raw.githubusercontent.com/{$owner}/{$repo}/main/assets/banner.png";
        }

        return '';
    }

    private function getCacheFilePath(): string
    {
        return rtrim(str_replace('\\', '/', $this->basePath), '/') . '/temp/cache/marketplace_plugins_catalog.json';
    }
}
