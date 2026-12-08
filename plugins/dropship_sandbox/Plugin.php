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
use DomainSystem\Plugins\dropship_sandbox\Services\SandboxPaymentGateway;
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
        $os->requireLink('core.db');
        $os->requireLink('core.session');
        $os->listenHook('domain_drop.resolve_api_client');
        $os->listenHook('commerce.checkout.before_process');
        $os->listenHook('commerce.resolve_gateway');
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

        $runtime->singleton(SandboxAdminController::class, static function ($c = null) use ($runtime): SandboxAdminController {
            $resolve = static function (string $iface) use ($c, $runtime): mixed {
                try {
                    if (is_object($c) && method_exists($c, 'has') && $c->has($iface)) {
                        return $c->make($iface);
                    }
                    if ($runtime->has($iface)) {
                        return $runtime->make($iface);
                    }
                } catch (Throwable $ignored) {
                }
                return null;
            };

            $trackingContainer = interface_exists(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class)
                ? $resolve(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class)
                : null;
            $shipmentRepo = interface_exists(\DomainSystem\Plugins\domain_drop\Contracts\ShipmentRepositoryInterface::class)
                ? $resolve(\DomainSystem\Plugins\domain_drop\Contracts\ShipmentRepositoryInterface::class)
                : null;
            $catalogRepo = interface_exists(\DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface::class)
                ? $resolve(\DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface::class)
                : null;

            // Fallback seguro via core.db caso o ScopedRuntime isole singletons cross-plugin
            if ($catalogRepo === null && class_exists(\DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipCatalogRepository::class)) {
                try {
                    $db = $runtime->getLink('core.db');
                    if ($db !== null) {
                        $catalogRepo = new \DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipCatalogRepository($db);
                    }
                } catch (Throwable $ignored) {
                }
            }
            if ($shipmentRepo === null && class_exists(\DomainSystem\Plugins\domain_drop\Repositories\PdoShipmentRepository::class)) {
                try {
                    $db = $runtime->getLink('core.db');
                    if ($db !== null) {
                        $shipmentRepo = new \DomainSystem\Plugins\domain_drop\Repositories\PdoShipmentRepository($db);
                    }
                } catch (Throwable $ignored) {
                }
            }

            return new SandboxAdminController(
                session: $runtime->getLink('core.session'),
                storage: $runtime->make(SandboxGateStorage::class),
                trackingContainer: $trackingContainer instanceof \DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface ? $trackingContainer : null,
                shipmentRepo: $shipmentRepo instanceof \DomainSystem\Plugins\domain_drop\Contracts\ShipmentRepositoryInterface ? $shipmentRepo : null,
                catalogRepo: $catalogRepo instanceof \DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface ? $catalogRepo : null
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

        // Porteira Financeira: no modo SANDBOX_FULL substitui o gateway por SandboxPaymentGateway (ZERO cobrança real!)
        $runtime->onHook('commerce.resolve_gateway', static function ($currentGateway) use ($runtime) {
            /** @var SandboxGateStorage $storage */
            $storage = $runtime->make(SandboxGateStorage::class);
            if ($storage->isBreakerOn() && $storage->getSandboxMode() === SandboxGateStorage::MODE_SANDBOX_FULL) {
                if (interface_exists(\DomainSystem\Plugins\commerce\Contracts\PaymentGatewayInterface::class)) {
                    return new SandboxPaymentGateway();
                }
            }
            return $currentGateway;
        });

        // Trava de Segurança em Modo LIVE_PAYMENT_TEST: bloqueia cobranças reais acima de R$ 5,00 enquanto o Disjuntor estiver ON
        $runtime->onHook('commerce.checkout.before_process', static function ($decision, $context = []) use ($runtime) {
            /** @var SandboxGateStorage $storage */
            $storage = $runtime->make(SandboxGateStorage::class);
            if (!$storage->isBreakerOn()) {
                return $decision;
            }
            // No modo SANDBOX_FULL não há cobrança real (gateway simulado), então libera o fluxo de homologação
            if ($storage->getSandboxMode() === SandboxGateStorage::MODE_SANDBOX_FULL) {
                return $decision;
            }
            $total = is_array($context) ? (float)($context['total'] ?? 0.0) : 0.0;
            $maxSandboxBrl = 5.00;
            if ($total > $maxSandboxBrl) {
                return [
                    'allowed' => false,
                    'message' => sprintf(
                        '🛑 TRAVA DE SEGURANÇA (LIVE_PAYMENT_TEST ATIVO): o total de R$ %s excede o teto de teste real (R$ %s). Abra /carrinho, limpe os produtos reais e deixe apenas o item de teste (ex.: R$ 1,00) ou mude para SANDBOX_FULL!',
                        number_format($total, 2, ',', '.'),
                        number_format($maxSandboxBrl, 2, ',', '.')
                    ),
                ];
            }
            return $decision;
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
