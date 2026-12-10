<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\store_customizer;

use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Plugins\store_customizer\Contracts\StoreBrandContextProviderInterface;
use DomainSystem\Plugins\store_customizer\Contracts\StoreBrandRepositoryInterface;
use DomainSystem\Plugins\store_customizer\Controllers\StoreCustomizerAdminController;
use DomainSystem\Plugins\store_customizer\Repositories\AtomicJsonStoreBrandRepository;
use DomainSystem\Plugins\store_customizer\Services\StoreBrandContextProvider;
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
