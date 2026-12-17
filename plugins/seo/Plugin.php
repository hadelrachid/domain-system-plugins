<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo;

use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Plugins\seo\Contracts\AssetCacheManagerInterface;
use DomainSystem\Plugins\seo\Contracts\AssetMinifierInterface;
use DomainSystem\Plugins\seo\Contracts\HtmlOptimizerInterface;
use DomainSystem\Plugins\seo\Contracts\MerchantFeedGeneratorInterface;
use DomainSystem\Plugins\seo\Contracts\PageSpeedAuditInterface;
use DomainSystem\Plugins\seo\Contracts\PageSpeedAuditRepositoryInterface;
use DomainSystem\Plugins\seo\Contracts\RedirectRepositoryInterface;
use DomainSystem\Plugins\seo\Contracts\RedirectResolverInterface;
use DomainSystem\Plugins\seo\Contracts\RobotsTxtGeneratorInterface;
use DomainSystem\Plugins\seo\Contracts\SeoManagerInterface;
use DomainSystem\Plugins\seo\Contracts\SitemapGeneratorInterface;
use DomainSystem\Plugins\seo\Contracts\SocialCardMetaBuilderInterface;
use DomainSystem\Plugins\seo\Contracts\StructuredDataBuilderInterface;
use DomainSystem\Plugins\seo\Controllers\SeoAdminController;
use DomainSystem\Plugins\seo\Controllers\SeoPublicFeedController;
use DomainSystem\Plugins\seo\Controllers\SeoRedirectAdminController;
use DomainSystem\Plugins\seo\Middlewares\RedirectMiddleware;
use DomainSystem\Plugins\seo\Middlewares\SeoMiddleware;
use DomainSystem\Plugins\seo\Repositories\PdoPageSpeedAuditRepository;
use DomainSystem\Plugins\seo\Repositories\PdoRedirectRepository;
use DomainSystem\Plugins\seo\Services\AssetCacheManager;
use DomainSystem\Plugins\seo\Services\AssetPipeline;
use DomainSystem\Plugins\seo\Services\GoogleMerchantFeedGenerator;
use DomainSystem\Plugins\seo\Services\HtmlOptimizer;
use DomainSystem\Plugins\seo\Services\NativeAssetMinifier;
use DomainSystem\Plugins\seo\Services\PageSpeedAuditService;
use DomainSystem\Plugins\seo\Services\RedirectResolver;
use DomainSystem\Plugins\seo\Services\RobotsTxtGenerator;
use DomainSystem\Plugins\seo\Services\SchemaOrgBuilder;
use DomainSystem\Plugins\seo\Services\SeoManager;
use DomainSystem\Plugins\seo\Services\SocialCardMetaBuilder;
use DomainSystem\Plugins\seo\Services\XmlSitemapGenerator;

class Plugin extends AbstractPlugin implements OsExtensionInterface
{
    public function register(): void {}

    // ==========================================
    // 1. FASE DE NEGOCIAÇÃO (OS 2.0)
    // ==========================================
    public function osRegister(OsConnectorInterface $os): void
    {
        $os->requireLink('core.db');
        $os->requireLink('core.session');
        $os->provideLink('core.seo', SeoManagerInterface::class);
        $os->provideHook('seo.sitemap.collect');
        $os->provideHook('seo.robots.disallow');
        $os->provideHook('seo.merchant_feed.collect');
        $os->provideHook('media.resolve_url');
        $os->provideHook('theme.layout.data');
        $os->listenHook('router.before_dispatch');
        $os->listenHook('router.register');
        $os->listenHook('admin.menu');
    }

    // ==========================================
    // 2. FASE DE EXECUÇÃO (OS 2.0)
    // ==========================================
    public function osBoot(OsRuntimeInterface $runtime): void
    {
        // 1. Registra os serviços Nativos de SEO e Minificação na Injeção de Dependência
        $runtime->singleton(
            AssetMinifierInterface::class,
            NativeAssetMinifier::class
        );

        $runtime->singleton(
            AssetPipeline::class,
            function ($container) {
                $minifier = $container->make(AssetMinifierInterface::class);
                $baseDir = dirname(__DIR__, 3);
                $cacheDir = $baseDir . '/public/assets/cache';
                $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
                return new AssetPipeline($minifier, $cacheDir, $baseUrl . '/assets/cache');
            }
        );

        $runtime->singleton(
            StructuredDataBuilderInterface::class,
            SchemaOrgBuilder::class
        );

        $runtime->singleton(
            SocialCardMetaBuilderInterface::class,
            SocialCardMetaBuilder::class
        );

        $runtime->singleton(
            SeoManagerInterface::class,
            function ($container) {
                $pipeline = $container->make(AssetPipeline::class);
                $schemaBuilder = $container->make(StructuredDataBuilderInterface::class);
                $socialBuilder = $container->make(SocialCardMetaBuilderInterface::class);
                return new SeoManager($pipeline, $schemaBuilder, $socialBuilder);
            }
        );

        $runtime->singleton(
            HtmlOptimizerInterface::class,
            HtmlOptimizer::class
        );

        // 2. Auditoria de Performance Google PageSpeed & Core Web Vitals
        $runtime->singleton(
            PageSpeedAuditInterface::class,
            PageSpeedAuditService::class
        );

        $runtime->singleton(
            AssetCacheManagerInterface::class,
            function () {
                $baseDir = dirname(__DIR__, 3);
                return new AssetCacheManager($baseDir . '/public/assets/cache');
            }
        );

        $runtime->singleton(
            PageSpeedAuditRepositoryInterface::class,
            function () use ($runtime) {
                return new PdoPageSpeedAuditRepository($runtime->getLink('core.db'));
            }
        );

        // Alias retrocompatível para consumers legados da classe concreta
        $runtime->singleton(
            PdoPageSpeedAuditRepository::class,
            function ($container) {
                return $container->make(PageSpeedAuditRepositoryInterface::class);
            }
        );

        $runtime->singleton(
            RedirectRepositoryInterface::class,
            function () use ($runtime) {
                return new PdoRedirectRepository($runtime->getLink('core.db'));
            }
        );

        $runtime->singleton(
            RedirectResolverInterface::class,
            function ($container) {
                return new RedirectResolver($container->make(RedirectRepositoryInterface::class));
            }
        );

        $runtime->singleton(
            RedirectMiddleware::class,
            function ($container) {
                return new RedirectMiddleware(
                    $container->make(RedirectResolverInterface::class),
                    $container->make(RedirectRepositoryInterface::class)
                );
            }
        );

        $runtime->singleton(
            SeoRedirectAdminController::class,
            function ($container) use ($runtime) {
                return new SeoRedirectAdminController(
                    $container->make(RedirectRepositoryInterface::class),
                    $container->make(RedirectResolverInterface::class),
                    $runtime->getLink('core.session')
                );
            }
        );

        $runtime->singleton(
            SeoAdminController::class,
            function ($container) use ($runtime) {
                $auditService = $container->make(PageSpeedAuditInterface::class);
                $auditRepo = $container->make(PageSpeedAuditRepositoryInterface::class);
                $cacheManager = $container->make(AssetCacheManagerInterface::class);
                $redirectRepo = $container->make(RedirectRepositoryInterface::class);
                $session = $runtime->getLink('core.session');
                return new SeoAdminController($auditService, $auditRepo, $session, $cacheManager, $redirectRepo);
            }
        );

        $runtime->singleton(
            SitemapGeneratorInterface::class,
            XmlSitemapGenerator::class
        );

        $runtime->singleton(
            RobotsTxtGeneratorInterface::class,
            RobotsTxtGenerator::class
        );

        $runtime->singleton(
            MerchantFeedGeneratorInterface::class,
            GoogleMerchantFeedGenerator::class
        );

        $runtime->singleton(
            SeoPublicFeedController::class,
            function ($container) use ($runtime) {
                return new SeoPublicFeedController(
                    $container->make(SitemapGeneratorInterface::class),
                    $container->make(RobotsTxtGeneratorInterface::class),
                    $runtime,
                    $container->make(MerchantFeedGeneratorInterface::class)
                );
            }
        );

        // 2.9 Middleware Global de SEO com filtro 'theme.layout.data' via OsRuntime (OS 2.0)
        $runtime->bind(
            SeoMiddleware::class,
            function ($container) use ($runtime) {
                $session = null;
                try {
                    $session = $runtime->getLink('core.session');
                } catch (\Throwable $e) {
                    $session = null;
                }
                return new SeoMiddleware(
                    $container->make(HtmlOptimizerInterface::class),
                    $container->make(SeoManagerInterface::class),
                    static function (array $data, string $themeName, \DomainSystem\Core\Http\Request $request) use ($runtime): array {
                        $filtered = $runtime->applyFilter('theme.layout.data', $data, $themeName, $request);
                        return is_array($filtered) ? $filtered : $data;
                    },
                    $session
                );
            }
        );

        // 3. Intercepta redirecionamentos 301/302 ANTES do dispatch (garante Anti-404 inclusive em URLs multi-segmento)
        // Pula rotas estáticas/sistema/transacionais ANTES de instanciar PdoRedirectRepository (evita abrir MySQL em /, /robots.txt, /sitemap.xml, etc.)
        $runtime->onHook('router.before_dispatch', function (string $uri) use ($runtime): void {
            $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            if ($method !== 'GET' && $method !== 'HEAD') {
                return;
            }
            $cleanPath = '/' . ltrim((string)(strtok($uri, '?') ?: '/'), '/');
            if (
                $cleanPath === '/'
                || $cleanPath === '/robots.txt'
                || $cleanPath === '/sitemap.xml'
                || $cleanPath === '/llms.txt'
                || str_starts_with($cleanPath, '/.well-known/')
                || str_starts_with($cleanPath, '/admin')
                || str_starts_with($cleanPath, '/api')
                || str_starts_with($cleanPath, '/webhook')
                || str_starts_with($cleanPath, '/assets/')
                || str_starts_with($cleanPath, '/feed/')
                || str_starts_with($cleanPath, '/entrar')
                || str_starts_with($cleanPath, '/login')
                || str_starts_with($cleanPath, '/cadastro')
                || str_starts_with($cleanPath, '/checkout')
                || str_starts_with($cleanPath, '/carrinho')
                || str_starts_with($cleanPath, '/i18n')
            ) {
                return;
            }
            /** @var RedirectMiddleware $redirectMw */
            $redirectMw = $runtime->make(RedirectMiddleware::class);
            $response = $redirectMw->resolveRedirectResponse($uri, $method);
            if ($response !== null) {
                throw new \DomainSystem\Core\Exceptions\HttpResponseException($response);
            }
        }, -50);

        // 4. Registra o Middleware Global de SEO e Rotas Administrativas/Públicas no Router
        // (RedirectMiddleware já roda uma única vez em router.before_dispatch, evitando consulta duplicada ao BD)
        $runtime->onHook('router.register', function (Router $router) use ($runtime) {
            $router->addGlobalMiddleware(SeoMiddleware::class);

            // Rotas públicas consumidas por Googlebot, crawlers, agentes de IA e Google Merchant Center
            $router->addRoute('GET', '/sitemap.xml', [SeoPublicFeedController::class, 'sitemap'], 'seo');
            $router->addRoute('GET', '/robots.txt', [SeoPublicFeedController::class, 'robots'], 'seo');
            $router->addRoute('GET', '/llms.txt', [SeoPublicFeedController::class, 'llmsTxt'], 'seo');
            $router->addRoute('GET', '/feed/google-shopping.xml', [SeoPublicFeedController::class, 'googleShoppingFeed'], 'seo');

            $router->addRoute('GET', '/admin/seo', [SeoAdminController::class, 'index'], 'seo', ['admin']);
            $router->addRoute('POST', '/admin/seo/settings', [SeoAdminController::class, 'saveSettings'], 'seo', ['admin']);
            $router->addRoute('POST', '/admin/seo/audit', [SeoAdminController::class, 'runAudit'], 'seo', ['admin']);
            $router->addRoute('POST', '/admin/seo/clear-cache', [SeoAdminController::class, 'clearCache'], 'seo', ['admin']);
            $router->addRoute('GET', '/admin/seo/ai-feed', [SeoAdminController::class, 'getAiFeed'], 'seo', ['admin']);
            $router->addRoute('GET', '/admin/seo/report.md', [SeoAdminController::class, 'downloadMarkdownReport'], 'seo', ['admin']);

            // Gestão de Redirecionamentos 301/302 (Anti-404)
            $router->addRoute('GET', '/admin/seo/redirects', [SeoRedirectAdminController::class, 'index'], 'seo', ['admin']);
            $router->addRoute('POST', '/admin/seo/redirects/save', [SeoRedirectAdminController::class, 'save'], 'seo', ['admin']);
            $router->addRoute('POST', '/admin/seo/redirects/delete', [SeoRedirectAdminController::class, 'delete'], 'seo', ['admin']);
        });

        // 4. Menu Lateral no Cockpit Admin
        $runtime->onHook('admin.menu', function ($menus, $role = 'guest') {
            if ($role === 'admin') {
                $menus[] = [
                    'title' => 'SEO & Performance',
                    'url'   => '/admin/seo',
                    'icon'  => '⚡',
                ];
            }
            return $menus;
        });
    }
}
