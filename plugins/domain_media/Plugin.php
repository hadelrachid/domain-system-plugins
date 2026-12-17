<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media;

use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Plugins\domain_media\Contracts\MediaCacheServiceInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaConfigStoreInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaHostPolicyInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaUrlIndexInterface;
use DomainSystem\Plugins\domain_media\Controllers\MediaAdminController;
use DomainSystem\Plugins\domain_media\Controllers\MediaProxyController;
use DomainSystem\Plugins\domain_media\Services\MediaCacheService;
use DomainSystem\Plugins\domain_media\Services\MediaConfigStore;
use DomainSystem\Plugins\domain_media\Services\MediaHostPolicy;
use DomainSystem\Plugins\domain_media\Services\MediaUrlIndex;
use Throwable;

/**
 * Plugin DomainMedia — Container de Cache de Imagens sob Demanda (Ring 3, 100% plugável).
 *
 * Conecta-se ao hook `media.resolve_url` (fornecido pelo `seo` e consumível por qualquer plugin).
 * Quando desativado ou pausado, retorna instantaneamente a URL HTTPS original sem quebrar imagens.
 */
class Plugin extends AbstractPlugin implements OsExtensionInterface
{
    public function register(): void {}

    public function osRegister(OsConnectorInterface $os): void
    {
        $os->requireLink('core.session');
        $os->listenHook('router.register');
        $os->listenHook('admin.menu');
        $os->listenHook('media.resolve_url');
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

        $runtime->singleton(MediaProxyController::class, static function () use ($runtime): MediaProxyController {
            return new MediaProxyController(
                cacheService: $runtime->make(MediaCacheServiceInterface::class)
            );
        });

        $runtime->singleton(MediaAdminController::class, static function () use ($runtime): MediaAdminController {
            return new MediaAdminController(
                configStore: $runtime->make(MediaConfigStoreInterface::class),
                cacheService: $runtime->make(MediaCacheServiceInterface::class),
                urlIndex: $runtime->make(MediaUrlIndexInterface::class),
                hostPolicy: $runtime->make(MediaHostPolicyInterface::class),
                session: $runtime->getLink('core.session')
            );
        });

        // 1. Plugue `media.resolve_url`: transforma URLs de CDNs confiáveis em `/media/cache/{hash}`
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

                /** @var MediaUrlIndexInterface $index */
                $index = $runtime->make(MediaUrlIndexInterface::class);
                $entry = $index->registerUrl($cleanUrl);
                // Usa /api/media/{hash} para bypass garantido de wrappers HTML (SeoMiddleware / SeoFallbackLayoutGuard) em qualquer versão do Core OS
                return $cleanBase . '/api/media/' . $entry['filename'];
            } catch (Throwable) {
                return $url; // Fallback gracioso para URL original
            }
        });

        // 2. Rotas públicas e administrativas
        $runtime->onHook('router.register', static function (Router $router): void {
            $router->addRoute('GET', '/api/media/{file}', [MediaProxyController::class, 'serve'], 'domain_media');
            $router->addRoute('GET', '/media/cache/{file}', [MediaProxyController::class, 'serve'], 'domain_media');
            $router->addRoute('GET', '/admin/media', [MediaAdminController::class, 'index'], 'domain_media', ['admin']);
            $router->addRoute('POST', '/admin/media/settings', [MediaAdminController::class, 'saveSettings'], 'domain_media', ['admin']);
            $router->addRoute('POST', '/admin/media/purge', [MediaAdminController::class, 'purgeCache'], 'domain_media', ['admin']);
        });

        // 3. Menu Administrativo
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
