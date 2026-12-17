<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp;

use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Plugins\domain_mcp\Contracts\McpAuditLoggerInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpRateLimiterInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpRegistryInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpTokenStoreInterface;
use DomainSystem\Plugins\domain_mcp\Controllers\McpAdminController;
use DomainSystem\Plugins\domain_mcp\Controllers\McpEndpointController;
use DomainSystem\Plugins\domain_mcp\Resources\EcosystemPlugsResource;
use DomainSystem\Plugins\domain_mcp\Services\McpAuditLogger;
use DomainSystem\Plugins\domain_mcp\Services\McpJsonRpcDispatcher;
use DomainSystem\Plugins\domain_mcp\Services\McpRateLimiter;
use DomainSystem\Plugins\domain_mcp\Services\McpRegistry;
use DomainSystem\Plugins\domain_mcp\Services\McpTokenStore;
use DomainSystem\Plugins\domain_mcp\Services\McpViewRenderer;

/**
 * Plugin Ring 3: DomainMCP — Servidor MCP (Model Context Protocol) oficial do DomainSystem.
 * Expõe POST /api/mcp (JSON-RPC 2.0) e o hook `domain_mcp.register` para que outros plugins
 * conectem suas Tools, Resources e Prompts sem acoplamento rígido.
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
        $os->provideHook('domain_mcp.register');
    }

    public function osBoot(OsRuntimeInterface $runtime): void
    {
        $runtime->singleton(McpTokenStoreInterface::class, static function (): McpTokenStoreInterface {
            return new McpTokenStore();
        });

        $runtime->singleton(McpRateLimiterInterface::class, static function (): McpRateLimiterInterface {
            return new McpRateLimiter();
        });

        $runtime->singleton(McpAuditLoggerInterface::class, static function (): McpAuditLoggerInterface {
            return new McpAuditLogger();
        });

        $runtime->singleton(McpViewRenderer::class, static function (): McpViewRenderer {
            return new McpViewRenderer();
        });

        $runtime->singleton(McpRegistryInterface::class, static function () use ($runtime): McpRegistryInterface {
            $registry = new McpRegistry();
            $registry->registerResource(new EcosystemPlugsResource($registry), 'domain_mcp');
            $runtime->dispatchHook('domain_mcp.register', $registry);
            return $registry;
        });

        $runtime->singleton(McpJsonRpcDispatcher::class, static function () use ($runtime): McpJsonRpcDispatcher {
            return new McpJsonRpcDispatcher(
                registry: $runtime->make(McpRegistryInterface::class),
                auditLogger: $runtime->make(McpAuditLoggerInterface::class)
            );
        });

        $runtime->singleton(McpEndpointController::class, static function () use ($runtime): McpEndpointController {
            return new McpEndpointController(
                tokenStore: $runtime->make(McpTokenStoreInterface::class),
                rateLimiter: $runtime->make(McpRateLimiterInterface::class),
                dispatcher: $runtime->make(McpJsonRpcDispatcher::class),
                auditLogger: $runtime->make(McpAuditLoggerInterface::class)
            );
        });

        $runtime->singleton(McpAdminController::class, static function () use ($runtime): McpAdminController {
            return new McpAdminController(
                tokenStore: $runtime->make(McpTokenStoreInterface::class),
                registry: $runtime->make(McpRegistryInterface::class),
                auditLogger: $runtime->make(McpAuditLoggerInterface::class),
                session: $runtime->getLink('core.session'),
                viewRenderer: $runtime->make(McpViewRenderer::class)
            );
        });

        $runtime->onHook('admin.menu', static function (array $menus, string $role = 'guest'): array {
            if ($role === 'admin') {
                $menus[] = [
                    'title'   => 'MCP (IA)',
                    'url'     => '/admin/mcp',
                    'icon'    => '🔌',
                    'submenu' => [],
                ];
            }
            return $menus;
        });

        $runtime->onHook('router.register', static function (Router $router): void {
            $router->addRoute('POST', '/api/mcp', [McpEndpointController::class, 'handle'], 'domain_mcp');
            $router->addRoute('GET', '/api/mcp', [McpEndpointController::class, 'methodNotAllowed'], 'domain_mcp');
            $router->addRoute('DELETE', '/api/mcp', [McpEndpointController::class, 'methodNotAllowed'], 'domain_mcp');
            $router->addRoute('GET', '/.well-known/mcp/server-card.json', [McpEndpointController::class, 'serverCard'], 'domain_mcp');

            $router->addRoute('GET', '/admin/mcp', [McpAdminController::class, 'index'], 'domain_mcp', ['admin']);
            $router->addRoute('POST', '/admin/mcp/tokens/create', [McpAdminController::class, 'createToken'], 'domain_mcp', ['admin']);
            $router->addRoute('POST', '/admin/mcp/tokens/{id}/revoke', [McpAdminController::class, 'revokeToken'], 'domain_mcp', ['admin']);
        });
    }
}
