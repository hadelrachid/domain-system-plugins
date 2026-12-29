<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_manual;

use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Plugins\domain_manual\Contracts\ManualRepositoryInterface;
use DomainSystem\Plugins\domain_manual\Controllers\ManualAdminController;
use DomainSystem\Plugins\domain_manual\Repositories\PdoManualRepository;
use DomainSystem\Plugins\domain_manual\Services\InstalledPluginsCatalogService;

/**
 * Plugin Ring 3: DomainManual — Central Profissional de Manuais & Tutoriais em Blocos.
 */
final class Plugin extends AbstractPlugin implements OsExtensionInterface
{
    public function register(): void
    {
    }

    public function osRegister(OsConnectorInterface $os): void
    {
        $os->requireLink('core.db');
        $os->requireLink('core.session');
        $os->listenHook('router.register');
        $os->listenHook('admin.menu');
    }

    public function osBoot(OsRuntimeInterface $runtime): void
    {
        $runtime->singleton(
            ManualRepositoryInterface::class,
            static fn (): ManualRepositoryInterface => new PdoManualRepository($runtime->getLink('core.db'))
        );

        $runtime->singleton(
            InstalledPluginsCatalogService::class,
            static fn (): InstalledPluginsCatalogService => new InstalledPluginsCatalogService()
        );

        $runtime->singleton(
            ManualAdminController::class,
            static fn (): ManualAdminController => new ManualAdminController(
                repository: $runtime->make(ManualRepositoryInterface::class),
                pluginsCatalog: $runtime->make(InstalledPluginsCatalogService::class),
                session: $runtime->getLink('core.session')
            )
        );

        $runtime->onHook('router.register', static function (Router $router): void {
            $router->addRoute('GET', '/admin/manuals', [ManualAdminController::class, 'index'], 'domain_manual', ['admin', 'manager']);
            $router->addRoute('GET', '/admin/manuals/edit', [ManualAdminController::class, 'edit'], 'domain_manual', ['admin']);
            $router->addRoute('POST', '/admin/manuals/save', [ManualAdminController::class, 'save'], 'domain_manual', ['admin']);
            $router->addRoute('POST', '/admin/manuals/delete', [ManualAdminController::class, 'delete'], 'domain_manual', ['admin']);
            $router->addRoute('GET', '/admin/manuals/export', [ManualAdminController::class, 'export'], 'domain_manual', ['admin']);
            $router->addRoute('POST', '/admin/manuals/import', [ManualAdminController::class, 'import'], 'domain_manual', ['admin']);
            $router->addRoute('POST', '/admin/manuals/upload-image', [ManualAdminController::class, 'uploadImage'], 'domain_manual', ['admin']);
        });

        $session = $runtime->getLink('core.session');
        $runtime->onHook('admin.menu', static function (array $menu) use ($session): array {
            $role = strtolower((string)$session->get('user_role', 'admin'));
            if (in_array($role, ['admin', 'manager'], true)) {
                $menu[] = [
                    'title' => 'Central de Manuais',
                    'url'   => '/admin/manuals',
                    'icon'  => '📖',
                ];
            }
            return $menu;
        });
    }
}
