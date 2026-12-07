<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\dropship_sandbox;

use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Plugins\dropship_sandbox\Controllers\SandboxAdminController;
use DomainSystem\Plugins\dropship_sandbox\Services\SandboxAliExpressApiClient;
use DomainSystem\Plugins\dropship_sandbox\Services\SandboxGateStorage;
use Throwable;

/**
 * Plugin Paralelo de Homologação & Disjuntor AliExpress (ON/OFF).
 * Desligado ou desabilitado = 0 interferência na API real do AliExpress.
 */
class Plugin extends AbstractPlugin implements OsExtensionInterface
{
    public function register(): void {}

    public function osRegister(OsConnectorInterface $os): void
    {
        $os->requireLink('core.session');
        $os->listenHook('domain_drop.resolve_api_client');
        $os->listenHook('router.register');
        $os->listenHook('admin.menu');
    }

    public function osBoot(OsRuntimeInterface $runtime): void
    {
        $root = defined('BASE_PATH') ? (string)BASE_PATH : dirname(__DIR__, 3);

        $runtime->singleton(SandboxGateStorage::class, static function () use ($root): SandboxGateStorage {
            return new SandboxGateStorage($root);
        });

        $runtime->singleton(SandboxAliExpressApiClient::class, static function () use ($runtime): SandboxAliExpressApiClient {
            return new SandboxAliExpressApiClient($runtime->make(SandboxGateStorage::class));
        });

        $runtime->singleton(SandboxAdminController::class, static function () use ($runtime): SandboxAdminController {
            $trackingContainer = null;
            $shipmentRepo = null;
            $catalogRepo = null;
            try {
                if (interface_exists(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class)
                    && $runtime->has(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class)
                ) {
                    $trackingContainer = $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class);
                }
                if (interface_exists(\DomainSystem\Plugins\domain_drop\Contracts\ShipmentRepositoryInterface::class)
                    && $runtime->has(\DomainSystem\Plugins\domain_drop\Contracts\ShipmentRepositoryInterface::class)
                ) {
                    $shipmentRepo = $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\ShipmentRepositoryInterface::class);
                }
                if (interface_exists(\DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface::class)
                    && $runtime->has(\DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface::class)
                ) {
                    $catalogRepo = $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface::class);
                }
            } catch (Throwable $ignored) {
            }

            return new SandboxAdminController(
                session: $runtime->getLink('core.session'),
                storage: $runtime->make(SandboxGateStorage::class),
                trackingContainer: $trackingContainer,
                shipmentRepo: $shipmentRepo,
                catalogRepo: $catalogRepo
            );
        });

        // Porteira DI: SOMENTE substitui o cliente AliExpress quando o Disjuntor de Teste estiver ON
        $runtime->onHook('domain_drop.resolve_api_client', static function ($current) use ($runtime) {
            /** @var SandboxGateStorage $storage */
            $storage = $runtime->make(SandboxGateStorage::class);
            if ($storage->isBreakerOn()) {
                return $runtime->make(SandboxAliExpressApiClient::class);
            }
            return $current;
        });

        $runtime->onHook('admin.menu', static function ($menus, $role = 'guest') {
            if ($role === 'admin') {
                $menus[] = [
                    'title'   => 'Sandbox AliExpress',
                    'url'     => '/admin/dropship-sandbox',
                    'icon'    => '🧪',
                ];
            }
            return $menus;
        });

        $runtime->onHook('router.register', static function (Router $router): void {
            $router->addRoute('GET', '/admin/dropship-sandbox', [SandboxAdminController::class, 'index'], 'dropship_sandbox', ['admin']);
            $router->addRoute('POST', '/admin/dropship-sandbox/toggle', [SandboxAdminController::class, 'toggleBreaker'], 'dropship_sandbox', ['admin']);
            $router->addRoute('POST', '/admin/dropship-sandbox/advance', [SandboxAdminController::class, 'advanceShipment'], 'dropship_sandbox', ['admin']);
            $router->addRoute('POST', '/admin/dropship-sandbox/product/create', [SandboxAdminController::class, 'createTestProduct'], 'dropship_sandbox', ['admin']);
            $router->addRoute('POST', '/admin/dropship-sandbox/product/delete', [SandboxAdminController::class, 'deleteTestProduct'], 'dropship_sandbox', ['admin']);
        });
    }
}
