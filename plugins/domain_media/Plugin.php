<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media;

use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Plugins\domain_media\Contracts\MediaAssetRepositoryInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaCacheServiceInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaConfigStoreInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaHostPolicyInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaIngestionServiceInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaUrlIndexInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaVariantGeneratorInterface;
use DomainSystem\Plugins\domain_media\Controllers\MediaAdminController;
use DomainSystem\Plugins\domain_media\Controllers\MediaProxyController;
use DomainSystem\Plugins\domain_media\Repositories\PdoMediaAssetRepository;
use DomainSystem\Plugins\domain_media\Services\GdMediaVariantGenerator;
use DomainSystem\Plugins\domain_media\Services\MediaCacheService;
use DomainSystem\Plugins\domain_media\Services\MediaConfigStore;
use DomainSystem\Plugins\domain_media\Services\MediaHostPolicy;
use DomainSystem\Plugins\domain_media\Services\MediaIngestionService;
use DomainSystem\Plugins\domain_media\Services\MediaUrlIndex;
use Throwable;

/**
 * Plugin DomainMedia v2.0 — Ingestão Antecipada, Variantes WebP (thumb/gallery/original)
 * e Entrega Estática Direta pelo LiteSpeed (`/assets/media/products/...`).
 *
 * 100% plugável e desativável: se pausado ou desativado, retorna imediatamente as URLs originais HTTPS.
 */
class Plugin extends AbstractPlugin implements OsExtensionInterface
{
    public function register(): void {}

    public function osRegister(OsConnectorInterface $os): void
    {
        $os->requireLink('core.session');
        if (method_exists($os, 'optionalLink')) {
            $os->optionalLink('core.db');
        }
        $os->provideHook('domain_media.collect_catalog_urls');
        $os->listenHook('router.register');
        $os->listenHook('admin.menu');
        $os->listenHook('media.resolve_url');
        $os->listenHook('media.ingest.enqueue');
        $os->listenHook('media.ingest.tick');
    }

    public function osBoot(OsRuntimeInterface $runtime): void
    {
        $runtime->singleton(MediaConfigStoreInterface::class, static fn () => new MediaConfigStore());
        $runtime->singleton(MediaConfigStore::class, static fn () => $runtime->make(MediaConfigStoreInterface::class));

        $runtime->singleton(MediaHostPolicyInterface::class, static function () use ($runtime): MediaHostPolicy {
            /** @var MediaConfigStoreInterface $store */
            $store = $runtime->make(MediaConfigStoreInterface::class);
            $cfg = $store->load();
            return new MediaHostPolicy($cfg['extra_hosts']);
        });

        $runtime->singleton(MediaUrlIndexInterface::class, static fn () => new MediaUrlIndex());

        $runtime->singleton(MediaVariantGeneratorInterface::class, static fn () => new GdMediaVariantGenerator());

        $runtime->singleton(MediaCacheServiceInterface::class, static function () use ($runtime): MediaCacheService {
            /** @var MediaConfigStoreInterface $store */
            $store = $runtime->make(MediaConfigStoreInterface::class);
            $cfg = $store->load();
            return new MediaCacheService(
                urlIndex: $runtime->make(MediaUrlIndexInterface::class),
                hostPolicy: $runtime->make(MediaHostPolicyInterface::class),
                maxCacheMb: $cfg['max_cache_mb'],
                ttlDays: $cfg['ttl_days']
            );
        });

        $runtime->singleton(MediaAssetRepositoryInterface::class, static function () use ($runtime): PdoMediaAssetRepository {
            $db = $runtime->getLink('core.db');
            return new PdoMediaAssetRepository($db);
        });

        $runtime->singleton(MediaIngestionServiceInterface::class, static function () use ($runtime): MediaIngestionService {
            return new MediaIngestionService(
                assetRepo: $runtime->make(MediaAssetRepositoryInterface::class),
                hostPolicy: $runtime->make(MediaHostPolicyInterface::class),
                variantGenerator: $runtime->make(MediaVariantGeneratorInterface::class)
            );
        });

        $runtime->singleton(MediaProxyController::class, static function () use ($runtime): MediaProxyController {
            return new MediaProxyController(
                cacheService: $runtime->make(MediaCacheServiceInterface::class)
            );
        });

        $runtime->singleton(MediaAdminController::class, static function () use ($runtime): MediaAdminController {
            $ingestion = null;
            try {
                if ($runtime->hasLink('core.db')) {
                    $ingestion = $runtime->make(MediaIngestionServiceInterface::class);
                }
            } catch (Throwable) {
                $ingestion = null;
            }

            $catalogCollector = static function () use ($runtime): array {
                try {
                    $urls = $runtime->applyFilter('domain_media.collect_catalog_urls', []);
                    return is_array($urls) ? $urls : [];
                } catch (Throwable) {
                    return [];
                }
            };

            return new MediaAdminController(
                configStore: $runtime->make(MediaConfigStoreInterface::class),
                cacheService: $runtime->make(MediaCacheServiceInterface::class),
                urlIndex: $runtime->make(MediaUrlIndexInterface::class),
                hostPolicy: $runtime->make(MediaHostPolicyInterface::class),
                session: $runtime->getLink('core.session'),
                ingestionService: $ingestion,
                catalogUrlCollector: $catalogCollector
            );
        });

        // 1. Plugue `media.resolve_url`:
        //    - Prioridade 1: arquivo estático permanente em `/assets/media/products/{hash}_{variant}.webp` (2 ms LiteSpeed, zero PHP!)
        //    - Se ainda não ingerido: enfileira em segundo plano; na vitrine devolve URL original (zero lentidão!), no feed Google usa `/api/media/{hash}`.
        $runtime->onHook('media.resolve_url', static function (mixed $url, string $baseUrl = '', array $meta = []) use ($runtime): mixed {
            if (!is_string($url)) {
                return $url;
            }
            $cleanUrl = trim($url);
            $cleanBase = rtrim(trim($baseUrl), '/');
            if ($cleanUrl === '' || $cleanBase === '' || !preg_match('#^https?://#i', $cleanBase)) {
                return $url;
            }

            try {
                /** @var MediaConfigStoreInterface $store */
                $store = $runtime->make(MediaConfigStoreInterface::class);
                $cfg = $store->load();
                if (empty($cfg['enabled'])) {
                    return $url;
                }

                /** @var MediaHostPolicyInterface $policy */
                $policy = $runtime->make(MediaHostPolicyInterface::class);
                if (!$policy->isAllowedUrl($cleanUrl)) {
                    return $url;
                }

                $context = (string)($meta['context'] ?? 'storefront');
                $variant = (string)($meta['variant'] ?? ($context === 'google_merchant_feed' ? 'original' : 'gallery'));
                $itemId = (string)($meta['item_id'] ?? '');

                // Prioridade 1: ativo permanente já materializado em public/assets/media/products/ (zero PHP na entrega!)
                if ($runtime->hasLink('core.db')) {
                    try {
                        /** @var MediaIngestionServiceInterface $ingestion */
                        $ingestion = $runtime->make(MediaIngestionServiceInterface::class);
                        $staticUrl = $ingestion->resolveReadyStaticUrl($cleanUrl, $cleanBase, $variant);
                        if ($staticUrl !== null) {
                            return $staticUrl;
                        }
                        // Ainda não ingerido: enfileira de forma idempotente para o worker em segundo plano
                        $ingestion->enqueue($cleanUrl, $itemId);
                    } catch (Throwable) {
                    }
                }

                // Na vitrine, enquanto a ingestão está pendente, mantém URL original para nunca travar o cliente no PHP
                if ($context !== 'google_merchant_feed') {
                    return $url;
                }

                // No Feed Google Shopping, usa `/api/media/{hash}` como fallback sob domínio próprio
                /** @var MediaUrlIndexInterface $index */
                $index = $runtime->make(MediaUrlIndexInterface::class);
                $entry = $index->registerUrl($cleanUrl);
                return $cleanBase . '/api/media/' . $entry['filename'];
            } catch (Throwable) {
                return $url;
            }
        });

        // 2. Hook desacoplado de enfileiramento antecipado (`media.ingest.enqueue`)
        $runtime->onHook('media.ingest.enqueue', static function (mixed $payload) use ($runtime): void {
            if (!$runtime->hasLink('core.db')) {
                return;
            }
            try {
                /** @var MediaIngestionServiceInterface $ingestion */
                $ingestion = $runtime->make(MediaIngestionServiceInterface::class);
                if (is_string($payload)) {
                    $ingestion->enqueue($payload);
                    return;
                }
                if (is_array($payload)) {
                    $productId = (string)($payload['product_id'] ?? '');
                    $urls = is_array($payload['urls'] ?? null) ? $payload['urls'] : $payload;
                    foreach ($urls as $u) {
                        if (is_string($u) && trim($u) !== '') {
                            $ingestion->enqueue($u, $productId);
                        }
                    }
                }
            } catch (Throwable $e) {
                error_log('[DomainMedia][media.ingest.enqueue] ' . $e->getMessage());
            }
        });

        // 3. Hook de drenagem de lote via cron (`media.ingest.tick`)
        $runtime->onHook('media.ingest.tick', static function (int $limit = 8) use ($runtime): array {
            if (!$runtime->hasLink('core.db')) {
                return ['processed' => 0, 'ready' => 0, 'skipped' => 0, 'failed' => 0, 'recovered' => 0];
            }
            try {
                /** @var MediaIngestionServiceInterface $ingestion */
                $ingestion = $runtime->make(MediaIngestionServiceInterface::class);
                return $ingestion->processBatch(max(1, min(20, $limit)));
            } catch (Throwable $e) {
                error_log('[DomainMedia][media.ingest.tick] ' . $e->getMessage());
                return ['processed' => 0, 'ready' => 0, 'skipped' => 0, 'failed' => 0, 'recovered' => 0];
            }
        });

        // 4. Rotas públicas e administrativas
        $runtime->onHook('router.register', static function (Router $router): void {
            $router->addRoute('GET', '/api/media/{file}', [MediaProxyController::class, 'serve'], 'domain_media');
            $router->addRoute('GET', '/media/cache/{file}', [MediaProxyController::class, 'serve'], 'domain_media');
            $router->addRoute('GET', '/admin/media', [MediaAdminController::class, 'index'], 'domain_media', ['admin']);
            $router->addRoute('POST', '/admin/media/settings', [MediaAdminController::class, 'saveSettings'], 'domain_media', ['admin']);
            $router->addRoute('POST', '/admin/media/purge', [MediaAdminController::class, 'purgeCache'], 'domain_media', ['admin']);
            $router->addRoute('POST', '/admin/media/ingest', [MediaAdminController::class, 'runIngestBatch'], 'domain_media', ['admin']);
            $router->addRoute('POST', '/admin/media/sync-catalog', [MediaAdminController::class, 'syncCatalogAndIngest'], 'domain_media', ['admin']);
            $router->addRoute('POST', '/admin/media/prune-orphans', [MediaAdminController::class, 'pruneOrphans'], 'domain_media', ['admin']);
        });

        // 5. Menu Administrativo
        $runtime->onHook('admin.menu', static function ($menus, $role = 'guest') {
            if ($role === 'admin' && is_array($menus)) {
                $menus[] = [
                    'title' => 'DomainMedia',
                    'url'   => '/admin/media',
                    'icon'  => '🖼️',
                ];
            }
            return $menus;
        });
    }
}
