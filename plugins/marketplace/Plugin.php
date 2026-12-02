<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\marketplace;

use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Plugins\marketplace\Contracts\DependencyResolverInterface;
use DomainSystem\Plugins\marketplace\Contracts\PackageInstallerInterface;
use DomainSystem\Plugins\marketplace\Controllers\MarketplaceController;
use DomainSystem\Plugins\marketplace\Services\PluginDependencyResolver;
use DomainSystem\Plugins\marketplace\Services\PluginMarketplaceCatalog;
use DomainSystem\Plugins\marketplace\Services\RemotePackageInstaller;
use DomainSystem\Plugins\marketplace\Services\ThemeMarketplaceCatalog;

/**
 * Plugin Oficial DomainMarketplace (Loja de Plugins & Loja de Temas no CockPit).
 */
class Plugin extends AbstractPlugin implements OsExtensionInterface
{
    public function register(): void {}

    public function osRegister(OsConnectorInterface $os): void
    {
        $os->requireLink('core.session');
        $os->listenHook('router.register');
        $os->listenHook('admin.menu');
    }

    public function osBoot(OsRuntimeInterface $runtime): void
    {
        $basePath = defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 3);

        $runtime->singleton(
            PluginMarketplaceCatalog::class,
            static fn (): PluginMarketplaceCatalog => new PluginMarketplaceCatalog($basePath)
        );

        $runtime->singleton(
            ThemeMarketplaceCatalog::class,
            static fn (): ThemeMarketplaceCatalog => new ThemeMarketplaceCatalog($basePath)
        );

        $runtime->singleton(
            PackageInstallerInterface::class,
            static fn (): RemotePackageInstaller => new RemotePackageInstaller($basePath)
        );

        $runtime->singleton(
            DependencyResolverInterface::class,
            PluginDependencyResolver::class
        );

        $runtime->singleton(
            MarketplaceController::class,
            static function ($container) use ($runtime, $basePath): MarketplaceController {
                return new MarketplaceController(
                    $container->make(PluginMarketplaceCatalog::class),
                    $container->make(ThemeMarketplaceCatalog::class),
                    $container->make(PackageInstallerInterface::class),
                    $container->make(DependencyResolverInterface::class),
                    $basePath,
                    $runtime->getLink('core.session')
                );
            }
        );

        $runtime->onHook('router.register', static function (Router $router): void {
            // Loja de Plugins
            $router->addRoute('GET', '/admin/plugins/store', [MarketplaceController::class, 'pluginsStore'], 'marketplace', ['admin']);
            $router->addRoute('POST', '/admin/plugins/store/install', [MarketplaceController::class, 'installPlugin'], 'marketplace', ['admin']);
            $router->addRoute('POST', '/admin/plugins/store/refresh', [MarketplaceController::class, 'refreshPlugins'], 'marketplace', ['admin']);

            // Loja de Temas
            $router->addRoute('GET', '/admin/themes/store', [MarketplaceController::class, 'themesStore'], 'marketplace', ['admin']);
            $router->addRoute('POST', '/admin/themes/store/install', [MarketplaceController::class, 'installTheme'], 'marketplace', ['admin']);
            $router->addRoute('POST', '/admin/themes/store/refresh', [MarketplaceController::class, 'refreshThemes'], 'marketplace', ['admin']);
        });

        $runtime->onHook('admin.menu', static function ($menus, $role = 'guest') {
            if ($role === 'admin') {
                $menus[] = [
                    'title' => 'Loja de Plugins',
                    'url'   => '/admin/plugins/store',
                    'icon'  => '🛒',
                ];
                $menus[] = [
                    'title' => 'Loja de Temas',
                    'url'   => '/admin/themes/store',
                    'icon'  => '🎨',
                ];
            }
            return $menus;
        });
    }
}
