<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\analytics;

use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Plugins\analytics\Controllers\TrackerController;
use DomainSystem\Plugins\analytics\Middlewares\AnalyticsTrackerMiddleware;
use DomainSystem\Plugins\analytics\Widgets\AnalyticsWidgetProvider;

class Plugin extends AbstractPlugin implements OsExtensionInterface
{
    public function register(): void {}

    public function osRegister(OsConnectorInterface $os): void
    {
        $os->requireLink('core.db.schema');
        $os->requireLink('core.dashboard.widgets');
        $os->requireLink('core.db');
        if (method_exists($os, 'optionalLink')) {
            $os->optionalLink('core.session');
        }
        $os->listenHook('router.register');
        $os->listenHook('dashboard.register_widgets');
    }

    public function osBoot(OsRuntimeInterface $runtime): void
    {
        $runtime->singleton(TrackerController::class, static function () use ($runtime): TrackerController {
            return new TrackerController($runtime->getLink('core.db'));
        });

        $runtime->singleton(AnalyticsTrackerMiddleware::class, static function () use ($runtime): AnalyticsTrackerMiddleware {
            $session = null;
            try {
                $resolved = $runtime->getLink('core.session');
                if ($resolved instanceof SessionManagerInterface) {
                    $session = $resolved;
                }
            } catch (\Throwable $e) {
                $session = null;
            }
            return new AnalyticsTrackerMiddleware($session);
        });

        // 1. Registra rota da API de telemetria + Middleware global de injeção nas páginas públicas
        $runtime->onHook('router.register', static function (Router $router): void {
            $router->addRoute('POST', '/api/analytics/track', [TrackerController::class, 'track']);
            $router->addGlobalMiddleware(AnalyticsTrackerMiddleware::class);
        });

        // 2. Adicionar Widgets no Dashboard (conexão DB estritamente lazy)
        $runtime->onHook('dashboard.register_widgets', static function ($registry) use ($runtime): void {
            try {
                $db = $runtime->getLink('core.db')->getPdo();
                $registry->registerProvider(new AnalyticsWidgetProvider($db));
            } catch (\Throwable $e) {
                // Isolamento gracioso
            }
        });
    }

    public function activate(\DomainSystem\Core\Contracts\OsRuntimeInterface $runtime): void
    {
        try {
            $schema = $runtime->getLink('core.db.schema');
            $schema->create('analytics_events', function ($table) {
                $table->id();
                $table->string('event_type', 50);
                $table->string('event_source', 100);
                $table->string('session_hash', 64);
                $table->datetime('created_at')->default('CURRENT_TIMESTAMP');
            });
        } catch (\Throwable $e) {}
    }
}
