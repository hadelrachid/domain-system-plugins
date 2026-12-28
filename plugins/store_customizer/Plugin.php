<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\store_customizer;

use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Core\Contracts\SiteStateInterface;
use DomainSystem\Core\Contracts\ThemePathResolverInterface;
use DomainSystem\Plugins\store_customizer\Contracts\StoreBrandContextProviderInterface;
use DomainSystem\Plugins\store_customizer\Contracts\StoreBrandRepositoryInterface;
use DomainSystem\Plugins\store_customizer\Controllers\StoreCustomizerAdminController;
use DomainSystem\Plugins\store_customizer\Controllers\StoreCustomizerPageController;
use DomainSystem\Plugins\store_customizer\Repositories\AtomicJsonStoreBrandRepository;
use DomainSystem\Plugins\store_customizer\Services\StoreBrandContextProvider;
use DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface;
use Throwable;

/**
 * Plugin Ring 3: Store Customizer (Identidade Visual White-Label para FlexTheme + DomainDrop).
 * Zero acoplamento direto com outros plugins: conecta-se via Container DI e hooks `theme.layout.data` / `theme.home.data`.
 */
final class Plugin extends AbstractPlugin implements OsExtensionInterface
{
    public function register(): void
    {
    }

    public function osRegister(OsConnectorInterface $os): void
    {
        $os->requireLink('core.session');
        $os->listenHook('admin.menu');
        $os->listenHook('router.register');
        $os->listenHook('theme.layout.data');
        $os->listenHook('theme.home.data');
        $os->listenHook('seo.sitemap.collect');
    }

    public function osBoot(OsRuntimeInterface $runtime): void
    {
        $root = defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 3);
        $configPath = $root . '/config/plugins/store_customizer.json';

        $runtime->singleton(StoreBrandRepositoryInterface::class, static function () use ($configPath): StoreBrandRepositoryInterface {
            return new AtomicJsonStoreBrandRepository($configPath);
        });

        $runtime->singleton(StoreBrandContextProviderInterface::class, static function () use ($runtime): StoreBrandContextProviderInterface {
            return new StoreBrandContextProvider(
                $runtime->make(StoreBrandRepositoryInterface::class)
            );
        });

        $runtime->singleton(StoreCustomizerAdminController::class, static function () use ($runtime): StoreCustomizerAdminController {
            return new StoreCustomizerAdminController(
                brandRepo: $runtime->make(StoreBrandRepositoryInterface::class),
                session: $runtime->getLink('core.session')
            );
        });

        $runtime->singleton(StoreCustomizerPageController::class, static function () use ($runtime): StoreCustomizerPageController {
            $siteState = null;
            $themeResolver = null;
            $emailSender = null;
            try {
                $siteState = $runtime->make(SiteStateInterface::class);
            } catch (Throwable) {
            }
            try {
                $themeResolver = $runtime->make(ThemePathResolverInterface::class);
            } catch (Throwable) {
            }
            try {
                if (interface_exists(EmailSenderInterface::class)) {
                    $emailSender = $runtime->make(EmailSenderInterface::class);
                }
            } catch (Throwable) {
            }
            return new StoreCustomizerPageController(
                brandProvider: $runtime->make(StoreBrandContextProviderInterface::class),
                session: $runtime->getLink('core.session'),
                siteState: $siteState,
                themeResolver: $themeResolver,
                emailSender: $emailSender
            );
        });

        $runtime->onHook('admin.menu', static function (array $menus, string $role = 'guest'): array {
            if ($role === 'admin') {
                $menus[] = [
                    'title' => 'Identidade da Loja',
                    'url'   => '/admin/store-customizer',
                    'icon'  => '🎨',
                ];
            }
            return $menus;
        });

        $runtime->onHook('router.register', static function (Router $router): void {
            $router->addRoute('GET', '/admin/store-customizer', [StoreCustomizerAdminController::class, 'index'], 'store_customizer', ['admin']);
            $router->addRoute('POST', '/admin/store-customizer', [StoreCustomizerAdminController::class, 'save'], 'store_customizer', ['admin']);

            // Páginas institucionais White-Label prontas out-of-the-box (editáveis no Store Customizer)
            $router->addRoute('GET', '/sobre', [StoreCustomizerPageController::class, 'about']);
            $router->addRoute('GET', '/privacidade', [StoreCustomizerPageController::class, 'privacy']);
            $router->addRoute('GET', '/termos', [StoreCustomizerPageController::class, 'terms']);
            $router->addRoute('GET', '/contato', [StoreCustomizerPageController::class, 'contact']);
            $router->addRoute('POST', '/contato', [StoreCustomizerPageController::class, 'submitContact']);
        });

        $runtime->onHook('seo.sitemap.collect', static function (array $entries, string $baseUrl = ''): array {
            $base = rtrim($baseUrl, '/');
            if ($base === '') {
                return $entries;
            }
            foreach (['/sobre', '/privacidade', '/termos', '/contato'] as $path) {
                $entries[] = [
                    'loc'        => $base . $path,
                    'changefreq' => 'monthly',
                    'priority'   => '0.5',
                ];
            }
            return $entries;
        });

        $injectBrand = static function (array $data, string $themeName = '', mixed $context = '') use ($runtime): array {
            try {
                $baseUrl = is_string($context)
                    ? $context
                    : (defined('BASE_URL') ? (string)BASE_URL : '');
                /** @var StoreBrandContextProviderInterface $provider */
                $provider = $runtime->make(StoreBrandContextProviderInterface::class);
                $data['brand'] = $provider->buildThemePayload($baseUrl);
            } catch (Throwable $e) {
                error_log('[StoreCustomizer] Falha ao injetar identidade visual: ' . $e->getMessage());
            }
            return $data;
        };

        $runtime->onHook('theme.layout.data', $injectBrand);
        $runtime->onHook('theme.home.data', $injectBrand);
    }
}
