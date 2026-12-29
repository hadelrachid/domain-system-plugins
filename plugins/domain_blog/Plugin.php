<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog;

use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Plugins\domain_blog\Blocks\BlockRendererRegistry;
use DomainSystem\Plugins\domain_blog\Contracts\BlockRendererRegistryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlockStyleRendererInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogCategoryRepositoryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogProductCatalogProviderInterface;
use DomainSystem\Plugins\domain_blog\Controllers\BlogAdminController;
use DomainSystem\Plugins\domain_blog\Controllers\BlogFrontController;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use DomainSystem\Plugins\domain_blog\Repositories\PdoBlogCategoryRepository;
use DomainSystem\Plugins\domain_blog\Repositories\PdoBlogPostRepository;
use DomainSystem\Plugins\domain_blog\Services\BlogBlockStyleRenderer;
use DomainSystem\Plugins\domain_blog\Services\BlogDateFormatter;
use DomainSystem\Plugins\domain_blog\Services\BlogReadingTimeCalculator;
use DomainSystem\Plugins\domain_blog\Services\BlogViewRenderer;
use DomainSystem\Plugins\domain_blog\Services\ContentBlockValidator;
use Throwable;

/**
 * Plugin Ring 3: DomainBlog — Portal Editorial, Categorias, Reviews & Landing Pages em Blocos (OCP / DIP).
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
        if (method_exists($os, 'optionalLink')) {
            $os->optionalLink('core.i18n');
        }
        $os->listenHook('admin.menu');
        $os->listenHook('router.register');
        $os->listenHook('seo.sitemap.collect');
        $os->listenHook('theme.layout.data');
        $os->listenHook('theme.home.data');
        $os->listenHook('domain_mcp.register');
        $os->listenHook('domain_drop.product.unavailable');
        $os->listenHook('domain_drop.product.available');
        $os->listenHook('dashboard.register_widgets');
        $os->provideHook('domain_blog.blocks.register');
    }

    public function osBoot(OsRuntimeInterface $runtime): void
    {
        $runtime->singleton(BlogPostRepositoryInterface::class, static function () use ($runtime): BlogPostRepositoryInterface {
            return new PdoBlogPostRepository($runtime->getLink('core.db'));
        });

        $runtime->singleton(BlogCategoryRepositoryInterface::class, static function () use ($runtime): BlogCategoryRepositoryInterface {
            return new PdoBlogCategoryRepository($runtime->getLink('core.db'));
        });

        $runtime->singleton(BlogReadingTimeCalculator::class, static function (): BlogReadingTimeCalculator {
            return new BlogReadingTimeCalculator();
        });

        $runtime->singleton(BlogDateFormatter::class, static function (): BlogDateFormatter {
            return new BlogDateFormatter();
        });

        $runtime->singleton(BlogViewRenderer::class, static function (): BlogViewRenderer {
            return new BlogViewRenderer();
        });

        $runtime->singleton(ContentBlockValidator::class, static function (): ContentBlockValidator {
            return new ContentBlockValidator();
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_blog\Contracts\ProductContextProviderInterface::class, static function () use ($runtime): \DomainSystem\Plugins\domain_blog\Contracts\ProductContextProviderInterface {
            $pdo = null;
            try {
                $db = $runtime->getLink('core.db');
                if (is_object($db) && method_exists($db, 'getPdo')) {
                    $pdo = $db->getPdo();
                } elseif ($db instanceof \PDO) {
                    $pdo = $db;
                }
            } catch (Throwable) {
                $pdo = null;
            }
            return new \DomainSystem\Plugins\domain_blog\Services\ProductPageContextExtractor($pdo);
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_blog\Contracts\BlogAiConfigurationInterface::class, static function (): \DomainSystem\Plugins\domain_blog\Contracts\BlogAiConfigurationInterface {
            return new \DomainSystem\Plugins\domain_blog\Services\BlogAiConfigStore();
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_blog\Contracts\BlogAiHttpGatewayInterface::class, static function (): \DomainSystem\Plugins\domain_blog\Contracts\BlogAiHttpGatewayInterface {
            return new \DomainSystem\Plugins\domain_blog\Services\BlogAiHttpGateway();
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_blog\Contracts\BlogAiProviderTesterInterface::class, static function () use ($runtime): \DomainSystem\Plugins\domain_blog\Contracts\BlogAiProviderTesterInterface {
            return new \DomainSystem\Plugins\domain_blog\Services\BlogAiProviderTesterService(
                configStore: $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\BlogAiConfigurationInterface::class),
                httpGateway: $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\BlogAiHttpGatewayInterface::class)
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_blog\Contracts\BlogPromptKitBuilderInterface::class, static function (): \DomainSystem\Plugins\domain_blog\Contracts\BlogPromptKitBuilderInterface {
            return new \DomainSystem\Plugins\domain_blog\Services\BlogPromptKitBuilder();
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_blog\Contracts\BlogBlueprintImporterInterface::class, static function () use ($runtime): \DomainSystem\Plugins\domain_blog\Contracts\BlogBlueprintImporterInterface {
            return new \DomainSystem\Plugins\domain_blog\Services\BlogBlueprintImporterService(
                validator: $runtime->make(ContentBlockValidator::class)
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_blog\Contracts\BlogArticleGeneratorInterface::class, static function () use ($runtime): \DomainSystem\Plugins\domain_blog\Contracts\BlogArticleGeneratorInterface {
            return new \DomainSystem\Plugins\domain_blog\Services\BlogArticleGeneratorService(
                extractor: $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\ProductContextProviderInterface::class),
                validator: $runtime->make(ContentBlockValidator::class),
                configStore: $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\BlogAiConfigurationInterface::class),
                httpGateway: $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\BlogAiHttpGatewayInterface::class),
                promptBuilder: $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\BlogPromptKitBuilderInterface::class),
                blueprintImporter: $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\BlogBlueprintImporterInterface::class)
            );
        });

        $runtime->singleton(BlockStyleRendererInterface::class, static function (): BlockStyleRendererInterface {
            return new BlogBlockStyleRenderer();
        });

        $runtime->singleton(BlockRendererRegistryInterface::class, static function () use ($runtime): BlockRendererRegistryInterface {
            $catalogProvider = $runtime->has(BlogProductCatalogProviderInterface::class)
                ? $runtime->make(BlogProductCatalogProviderInterface::class)
                : null;
            $moneyFormatter = null;
            try {
                if (method_exists($runtime, 'getLink')) {
                    $i18n = $runtime->getLink('core.i18n');
                    if (is_object($i18n) && method_exists($i18n, 'formatFromBase')) {
                        $moneyFormatter = static fn (float $v): string => (string)$i18n->formatFromBase($v);
                    }
                }
            } catch (Throwable) {
                $moneyFormatter = null;
            }
            $registry = BlockRendererRegistry::createDefault(
                $catalogProvider instanceof BlogProductCatalogProviderInterface ? $catalogProvider : null,
                $runtime->make(BlockStyleRendererInterface::class),
                $moneyFormatter
            );
            $runtime->dispatchHook('domain_blog.blocks.register', $registry);
            return $registry;
        });

        $runtime->singleton(BlockRendererRegistry::class, static function () use ($runtime): BlockRendererRegistry {
            $registry = $runtime->make(BlockRendererRegistryInterface::class);
            return $registry instanceof BlockRendererRegistry ? $registry : BlockRendererRegistry::createDefault();
        });

        $runtime->singleton(BlogAdminController::class, static function () use ($runtime): BlogAdminController {
            return new BlogAdminController(
                repo: $runtime->make(BlogPostRepositoryInterface::class),
                session: $runtime->getLink('core.session'),
                categoryRepo: $runtime->make(BlogCategoryRepositoryInterface::class),
                readingTime: $runtime->make(BlogReadingTimeCalculator::class),
                dateFormatter: $runtime->make(BlogDateFormatter::class),
                viewRenderer: $runtime->make(BlogViewRenderer::class),
                blockValidator: $runtime->make(ContentBlockValidator::class),
                articleGenerator: $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\BlogArticleGeneratorInterface::class),
                aiConfig: $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\BlogAiConfigurationInterface::class),
                aiTester: $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\BlogAiProviderTesterInterface::class),
                promptKitBuilder: $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\BlogPromptKitBuilderInterface::class),
                blueprintImporter: $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\BlogBlueprintImporterInterface::class),
                productContextProvider: $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\ProductContextProviderInterface::class)
            );
        });

        $runtime->singleton(BlogFrontController::class, static function () use ($runtime): BlogFrontController {
            return new BlogFrontController(
                repo: $runtime->make(BlogPostRepositoryInterface::class),
                renderer: $runtime->make(BlockRendererRegistryInterface::class),
                categoryRepo: $runtime->make(BlogCategoryRepositoryInterface::class),
                readingTime: $runtime->make(BlogReadingTimeCalculator::class),
                dateFormatter: $runtime->make(BlogDateFormatter::class),
                viewRenderer: $runtime->make(BlogViewRenderer::class),
                session: $runtime->getLink('core.session')
            );
        });

        $runtime->onHook('admin.menu', static function (array $menus, string $role = 'guest'): array {
            if ($role === 'admin') {
                $menus[] = [
                    'title'   => 'Blog & Landing Pages',
                    'url'     => '#',
                    'icon'    => '✍️',
                    'submenu' => [
                        ['title' => 'Todos os Artigos', 'url' => '/admin/blog', 'icon' => '📝'],
                        ['title' => 'Novo Artigo', 'url' => '/admin/blog/new?type=article', 'icon' => '➕'],
                        ['title' => 'Categorias', 'url' => '/admin/blog/categories', 'icon' => '🏷️'],
                        ['title' => 'Configurar IA', 'url' => '/admin/blog/ai-settings', 'icon' => '🤖'],
                    ],
                ];
            }
            return $menus;
        });

        $runtime->onHook('router.register', static function (Router $router): void {
            $router->addRoute('GET', '/admin/blog', [BlogAdminController::class, 'index'], 'domain_blog', ['admin']);
            $router->addRoute('GET', '/admin/blog/new', [BlogAdminController::class, 'create'], 'domain_blog', ['admin']);
            $router->addRoute('GET', '/admin/blog/{id}/edit', [BlogAdminController::class, 'edit'], 'domain_blog', ['admin']);
            $router->addRoute('POST', '/admin/blog/save', [BlogAdminController::class, 'save'], 'domain_blog', ['admin']);
            $router->addRoute('POST', '/admin/blog/ai-generate', [BlogAdminController::class, 'aiGenerate'], 'domain_blog', ['admin']);
            $router->addRoute('POST', '/admin/blog/prompt-kit', [BlogAdminController::class, 'buildPromptKit'], 'domain_blog', ['admin']);
            $router->addRoute('POST', '/admin/blog/import-blueprint', [BlogAdminController::class, 'importBlueprint'], 'domain_blog', ['admin']);
            $router->addRoute('GET', '/admin/blog/ai-settings', [BlogAdminController::class, 'aiSettings'], 'domain_blog', ['admin']);
            $router->addRoute('POST', '/admin/blog/ai-settings/save', [BlogAdminController::class, 'saveAiSettings'], 'domain_blog', ['admin']);
            $router->addRoute('POST', '/admin/blog/ai-settings/test', [BlogAdminController::class, 'testAiConnection'], 'domain_blog', ['admin']);
            $router->addRoute('POST', '/admin/blog/{id}/toggle-pause', [BlogAdminController::class, 'togglePause'], 'domain_blog', ['admin']);
            $router->addRoute('POST', '/admin/blog/{id}/delete', [BlogAdminController::class, 'delete'], 'domain_blog', ['admin']);
            $router->addRoute('POST', '/admin/blog/metrics/reset', [BlogAdminController::class, 'resetMetrics'], 'domain_blog', ['admin']);
            $router->addRoute('GET', '/admin/blog/categories', [BlogAdminController::class, 'categories'], 'domain_blog', ['admin']);
            $router->addRoute('POST', '/admin/blog/categories/save', [BlogAdminController::class, 'saveCategory'], 'domain_blog', ['admin']);
            $router->addRoute('POST', '/admin/blog/categories/{id}/delete', [BlogAdminController::class, 'deleteCategory'], 'domain_blog', ['admin']);

            $router->addRoute('GET', '/blog', [BlogFrontController::class, 'index'], 'domain_blog');
            $router->addRoute('GET', '/blog/categoria/{slug}', [BlogFrontController::class, 'byCategory'], 'domain_blog');
            $router->addRoute('GET', '/blog/{slug}', [BlogFrontController::class, 'showPost'], 'domain_blog');
            $router->addRoute('GET', '/lp/{slug}', [BlogFrontController::class, 'showLandingPage'], 'domain_blog');
            $router->addRoute('POST', '/api/blog/{id}/event', [BlogFrontController::class, 'trackEvent'], 'domain_blog');
        });

        $runtime->onHook('seo.sitemap.collect', static function (array $urls, string $baseUrl = '') use ($runtime): array {
            try {
                $cleanBase = rtrim($baseUrl, '/');
                if ($cleanBase === '') {
                    return $urls;
                }
                /** @var BlogPostRepositoryInterface $repo */
                $repo = $runtime->make(BlogPostRepositoryInterface::class);
                $offset = 0;
                $batchSize = 200;
                $hasAnyPublished = false;
                while (true) {
                    $batch = $repo->listPublished([], $batchSize, $offset);
                    if ($batch === []) {
                        break;
                    }
                    if (!$hasAnyPublished) {
                        $hasAnyPublished = true;
                        $urls[] = [
                            'loc'        => $cleanBase . '/blog',
                            'changefreq' => 'daily',
                            'priority'   => '0.8',
                        ];
                    }
                    foreach ($batch as $post) {
                        $prefix = $post->type === BlogPostDto::TYPE_LANDING_PAGE ? '/lp/' : '/blog/';
                        $urls[] = [
                            'loc'        => $cleanBase . $prefix . $post->slug,
                            'lastmod'    => substr((string)($post->updatedAt ?? $post->publishedAt ?? date('Y-m-d')), 0, 10),
                            'changefreq' => 'weekly',
                            'priority'   => $post->type === BlogPostDto::TYPE_LANDING_PAGE ? '0.9' : '0.8',
                        ];
                    }
                    if (count($batch) < $batchSize) {
                        break;
                    }
                    $offset += $batchSize;
                }

                // Inclui no sitemap apenas categorias que possuam ao menos 1 artigo publicado (evita thin content)
                $publishedByCategory = $repo->countByCategories(true);
                /** @var BlogCategoryRepositoryInterface $catRepo */
                $catRepo = $runtime->make(BlogCategoryRepositoryInterface::class);
                foreach ($catRepo->listAll() as $cat) {
                    $catKey = mb_strtolower(trim($cat->name), 'UTF-8');
                    if (($publishedByCategory[$catKey] ?? 0) > 0) {
                        $urls[] = [
                            'loc'        => $cleanBase . '/blog/categoria/' . $cat->slug,
                            'changefreq' => 'weekly',
                            'priority'   => '0.7',
                        ];
                    }
                }
            } catch (Throwable $e) {
                error_log('[DomainBlog][seo.sitemap.collect] ' . $e->getMessage());
            }
            return $urls;
        });

        $resolveBaseUrl = static function (mixed $context): string {
            if (is_string($context)) {
                $trimmed = rtrim(trim($context), '/');
                if ($trimmed !== '' && (str_starts_with($trimmed, '/') || str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://'))) {
                    return $trimmed;
                }
            }
            return defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        };

        $runtime->onHook('theme.layout.data', static function (array $data, mixed $_theme = '', mixed $context = '') use ($resolveBaseUrl): array {
            $baseUrl = $resolveBaseUrl($context);
            $extensions = is_array($data['nav_extensions'] ?? null) ? $data['nav_extensions'] : [];
            $alreadyPresent = false;
            foreach ($extensions as $ext) {
                if (is_array($ext) && ($ext['slug'] ?? '') === 'domain_blog') {
                    $alreadyPresent = true;
                    break;
                }
            }
            if (!$alreadyPresent) {
                $extensions[] = [
                    'slug'  => 'domain_blog',
                    'label' => 'Blog',
                    'icon'  => '✍️',
                    'url'   => $baseUrl . '/blog',
                ];
            }
            $data['nav_extensions'] = $extensions;
            return $data;
        });

        $runtime->onHook('theme.home.data', static function (array $data, mixed $_theme = '', mixed $context = '') use ($runtime, $resolveBaseUrl): array {
            try {
                $baseUrl = $resolveBaseUrl($context);
                /** @var BlogPostRepositoryInterface $repo */
                $repo = $runtime->make(BlogPostRepositoryInterface::class);
                /** @var BlogReadingTimeCalculator $calc */
                $calc = $runtime->make(BlogReadingTimeCalculator::class);
                /** @var BlogDateFormatter $fmt */
                $fmt = $runtime->make(BlogDateFormatter::class);

                $recent = $repo->listPublished(['type' => BlogPostDto::TYPE_ARTICLE], 6, 0);
                $cards = [];
                foreach ($recent as $post) {
                    $cards[] = [
                        'title'        => $post->title,
                        'slug'         => $post->slug,
                        'url'          => $baseUrl . '/blog/' . $post->slug,
                        'category'     => $post->category,
                        'excerpt'      => $post->excerpt,
                        'cover_image'  => \DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer::sanitizeHttpOrLocalPath($post->coverImageUrl),
                        'published_br' => $fmt->formatPublishedBr($post->publishedAt ?? $post->createdAt),
                        'reading_min'  => $calc->estimateMinutes($post),
                    ];
                }
                if ($cards !== []) {
                    $data['blog_recent_posts'] = $cards;
                }
            } catch (Throwable $e) {
                error_log('[DomainBlog][theme.home.data] ' . $e->getMessage());
            }
            return $data;
        });

        $runtime->onHook('domain_mcp.register', static function (mixed $registry) use ($runtime): void {
            if (!interface_exists(\DomainSystem\Plugins\domain_mcp\Contracts\McpRegistryInterface::class)) {
                return;
            }
            if (!$registry instanceof \DomainSystem\Plugins\domain_mcp\Contracts\McpRegistryInterface) {
                return;
            }
            try {
                $registry->registerResource(
                    new \DomainSystem\Plugins\domain_blog\Mcp\BlogBlockSchemaResource(
                        $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\BlogPromptKitBuilderInterface::class)
                    ),
                    'domain_blog'
                );
                $registry->registerResource(
                    new \DomainSystem\Plugins\domain_blog\Mcp\BlogCategoriesResource(
                        $runtime->make(BlogCategoryRepositoryInterface::class)
                    ),
                    'domain_blog'
                );
                $registry->registerTool(
                    new \DomainSystem\Plugins\domain_blog\Mcp\BlogListPostsTool(
                        $runtime->make(BlogPostRepositoryInterface::class)
                    ),
                    'domain_blog'
                );
                $registry->registerTool(
                    new \DomainSystem\Plugins\domain_blog\Mcp\BlogGetPostTool(
                        $runtime->make(BlogPostRepositoryInterface::class)
                    ),
                    'domain_blog'
                );
                $registry->registerTool(
                    new \DomainSystem\Plugins\domain_blog\Mcp\BlogCreateDraftTool(
                        $runtime->make(BlogPostRepositoryInterface::class),
                        $runtime->make(BlogCategoryRepositoryInterface::class),
                        $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\BlogBlueprintImporterInterface::class),
                        $runtime->make(ContentBlockValidator::class),
                        $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\ProductContextProviderInterface::class)
                    ),
                    'domain_blog'
                );
                $registry->registerTool(
                    new \DomainSystem\Plugins\domain_blog\Mcp\BlogUpdateDraftTool(
                        $runtime->make(BlogPostRepositoryInterface::class),
                        $runtime->make(ContentBlockValidator::class)
                    ),
                    'domain_blog'
                );
                $registry->registerTool(
                    new \DomainSystem\Plugins\domain_blog\Mcp\BlogTogglePauseTool(
                        $runtime->make(BlogPostRepositoryInterface::class)
                    ),
                    'domain_blog'
                );
                $registry->registerPrompt(
                    new \DomainSystem\Plugins\domain_blog\Mcp\WriteProductReviewBofuPrompt(),
                    'domain_blog'
                );
            } catch (Throwable $e) {
                error_log('[DomainBlog][domain_mcp.register] ' . $e->getMessage());
            }
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_blog\Services\LinkedProductPostSyncService::class, static function () use ($runtime): \DomainSystem\Plugins\domain_blog\Services\LinkedProductPostSyncService {
            return new \DomainSystem\Plugins\domain_blog\Services\LinkedProductPostSyncService(
                repo: $runtime->make(BlogPostRepositoryInterface::class),
                config: $runtime->make(\DomainSystem\Plugins\domain_blog\Contracts\BlogAiConfigurationInterface::class)
            );
        });

        // Ponte desacoplada DomainDrop -> DomainBlog (pausa/reativa artigos vinculados via eventos do Core OS)
        $runtime->onHook('domain_drop.product.unavailable', static function ($payload) use ($runtime): void {
            $productId = is_array($payload) ? (int)($payload['product_id'] ?? 0) : 0;
            if ($productId <= 0) {
                return;
            }
            try {
                /** @var \DomainSystem\Plugins\domain_blog\Services\LinkedProductPostSyncService $sync */
                $sync = $runtime->make(\DomainSystem\Plugins\domain_blog\Services\LinkedProductPostSyncService::class);
                $sync->handleProductUnavailable($productId, (string)($payload['reason'] ?? ''));
            } catch (Throwable $e) {
                error_log('[DomainBlog][product.unavailable] ' . $e->getMessage());
            }
        });

        $runtime->onHook('domain_drop.product.available', static function ($payload) use ($runtime): void {
            $productId = is_array($payload) ? (int)($payload['product_id'] ?? 0) : 0;
            if ($productId <= 0) {
                return;
            }
            try {
                /** @var \DomainSystem\Plugins\domain_blog\Services\LinkedProductPostSyncService $sync */
                $sync = $runtime->make(\DomainSystem\Plugins\domain_blog\Services\LinkedProductPostSyncService::class);
                $sync->handleProductAvailable($productId);
            } catch (Throwable $e) {
                error_log('[DomainBlog][product.available] ' . $e->getMessage());
            }
        });

        $runtime->onHook('dashboard.register_widgets', static function ($registry) use ($runtime): void {
            try {
                $pdo = $runtime->getLink('core.db')->getPdo();
                $registry->registerProvider(new \DomainSystem\Plugins\domain_blog\Widgets\BlogWidgetProvider($pdo));
            } catch (Throwable) {
            }
        });
    }
}
