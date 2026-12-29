<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_blog\Contracts\BlockRendererRegistryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogCategoryRepositoryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPostMetricsRepositoryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use DomainSystem\Plugins\domain_blog\Services\BlogDateFormatter;
use DomainSystem\Plugins\domain_blog\Services\BlogReadingTimeCalculator;
use DomainSystem\Plugins\domain_blog\Services\BlogTrafficBotFilter;
use DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer;
use DomainSystem\Plugins\domain_blog\Services\BlogViewRenderer;

/**
 * Controlador Público Editorial do DomainBlog (`/blog`, `/blog/categoria/{slug}`, `/blog/{slug}`, `/lp/{slug}`).
 */
final class BlogFrontController
{
    private readonly BlogReadingTimeCalculator $readingTime;
    private readonly BlogDateFormatter $dateFormatter;
    private readonly BlogViewRenderer $viewRenderer;

    public function __construct(
        private readonly BlogPostRepositoryInterface $repo,
        private readonly BlockRendererRegistryInterface $renderer,
        private readonly ?BlogCategoryRepositoryInterface $categoryRepo = null,
        ?BlogReadingTimeCalculator $readingTime = null,
        ?BlogDateFormatter $dateFormatter = null,
        ?BlogViewRenderer $viewRenderer = null,
        private readonly ?SessionManagerInterface $session = null
    ) {
        $this->readingTime = $readingTime ?? new BlogReadingTimeCalculator();
        $this->dateFormatter = $dateFormatter ?? new BlogDateFormatter();
        $this->viewRenderer = $viewRenderer ?? new BlogViewRenderer();
    }

    public function index(Request $request): ResponseInterface
    {
        $categoryParam = trim((string)$request->input('cat', ''));
        return $this->renderListing($request, $categoryParam, null);
    }

    public function byCategory(Request $request, string $slug): ResponseInterface
    {
        $activeCatDto = $this->categoryRepo?->findBySlug($slug);
        if ($activeCatDto === null) {
            return new Response('<h1>404 — Categoria não encontrada</h1>', 404);
        }
        return $this->renderListing($request, $activeCatDto->name, $activeCatDto);
    }

    public function showPost(Request $request, string $slug): ResponseInterface
    {
        return $this->renderEntry($request, $slug, BlogPostDto::TYPE_ARTICLE);
    }

    public function showLandingPage(Request $request, string $slug): ResponseInterface
    {
        return $this->renderEntry($request, $slug, BlogPostDto::TYPE_LANDING_PAGE);
    }

    /**
     * Endpoint leve first-party (`POST /api/blog/{id}/event`) para contabilizar leituras humanas e cliques em ofertas.
     */
    public function trackEvent(Request $request, string $id): ResponseInterface
    {
        $postId = (int)$id;
        if ($postId <= 0) {
            return new Response('', 204);
        }

        $ua = trim((string)($request->server['HTTP_USER_AGENT'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? '')));
        $ip = trim((string)($request->server['REMOTE_ADDR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '')));
        if (BlogTrafficBotFilter::isBot($ua, $ip)) {
            return new Response('', 204);
        }

        // Ignora visitas de revisão feitas pela equipe logada (admin/manager/editor/support)
        $sessionRole = $this->session !== null
            ? strtolower(trim((string)($this->session->get('role') ?? ($this->session->get('user_role') ?? ''))))
            : '';
        if (in_array($sessionRole, ['admin', 'manager', 'editor', 'support'], true)) {
            return new Response('', 204);
        }

        $type = strtolower(trim((string)$request->input('type', '')));
        if ($type === '') {
            $raw = trim($request->rawBody());
            if ($raw === '') {
                $raw = trim((string)@file_get_contents('php://input'));
            }
            if ($raw !== '') {
                $decoded = @json_decode($raw, true);
                if (is_array($decoded)) {
                    $type = strtolower(trim((string)($decoded['type'] ?? '')));
                } else {
                    parse_str($raw, $parsedForm);
                    if (is_array($parsedForm) && isset($parsedForm['type'])) {
                        $type = strtolower(trim((string)$parsedForm['type']));
                    }
                }
            }
        }

        if (!in_array($type, ['view', 'offer_click'], true)) {
            return new Response('', 400);
        }

        if ($this->repo instanceof BlogPostMetricsRepositoryInterface) {
            try {
                if ($type === 'view') {
                    $this->repo->incrementViews($postId);
                } else {
                    $this->repo->incrementOfferClicks($postId);
                }
            } catch (\Throwable) {
                // Telemetria nunca deve quebrar a experiência do leitor
            }
        }

        return new Response('', 204);
    }

    private function renderListing(Request $request, string $categoryName, ?BlogCategoryDto $activeCatDto): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $searchQ = trim((string)$request->input('q', ''));
        $page = max(1, (int)$request->input('page', 1));
        $perPage = 12;
        $offset = ($page - 1) * $perPage;

        $filters = ['type' => BlogPostDto::TYPE_ARTICLE];
        if ($categoryName !== '') {
            $filters['category'] = $categoryName;
        }
        if ($searchQ !== '') {
            $filters['q'] = $searchQ;
        }

        $totalPosts = $this->repo->countPublished($filters);
        $totalPages = max(1, (int)ceil($totalPosts / $perPage));
        $posts = $this->repo->listPublished($filters, $perPage, $offset);
        $categories = $this->categoryRepo !== null ? $this->categoryRepo->listAll() : [];

        // Artigo destaque na Home Editorial (página 1 sem filtros e com >= 2 artigos, para sempre exibir grid de cards)
        $featuredPost = null;
        $gridPosts = $posts;
        if ($page === 1 && $categoryName === '' && $searchQ === '' && count($posts) >= 2) {
            $featuredPost = array_shift($gridPosts);
        }

        // Seções agrupadas por categoria em 1 única consulta (elimina N+1 queries)
        $categorySections = [];
        if ($page === 1 && $categoryName === '' && $searchQ === '' && $categories !== []) {
            $recentPool = $this->repo->listPublished(['type' => BlogPostDto::TYPE_ARTICLE], 60, 0);
            $grouped = [];
            foreach ($recentPool as $p) {
                $k = mb_strtolower(trim($p->category), 'UTF-8');
                if (!isset($grouped[$k])) {
                    $grouped[$k] = [];
                }
                if (count($grouped[$k]) < 3) {
                    $grouped[$k][] = $p;
                }
            }
            foreach ($categories as $cat) {
                $k = mb_strtolower(trim($cat->name), 'UTF-8');
                if (!empty($grouped[$k])) {
                    $categorySections[] = [
                        'category' => $cat,
                        'posts'    => $grouped[$k],
                    ];
                }
            }
        }

        $pageTitle = $categoryName !== ''
            ? "{$categoryName} — Blog & Guias de Compra"
            : ($searchQ !== '' ? "Busca: {$searchQ} — Blog" : 'Blog & Guias de Compra');
        $metaDesc = $activeCatDto !== null && $activeCatDto->description !== ''
            ? $activeCatDto->description
            : 'Reviews honestos, comparativos detalhados e guias de compra organizados por categoria.';
        $listingPath = $activeCatDto !== null
            ? ('/blog/categoria/' . $activeCatDto->slug)
            : '/blog';
        if ($page > 1 && $searchQ === '') {
            $listingPath .= '?page=' . $page;
        }
        $canonicalUrl = BlogUrlSanitizer::toAbsoluteUrl($listingPath, $baseUrl, $request);

        $this->applySeoMetadata(
            title: $pageTitle,
            description: $metaDesc,
            canonicalUrl: $canonicalUrl,
            ogType: 'website',
            imageUrl: $featuredPost !== null
                ? BlogUrlSanitizer::toAbsoluteUrl($featuredPost->coverImageUrl, $baseUrl, $request)
                : '',
            jsonLdList: []
        );

        $html = $this->viewRenderer->render(dirname(__DIR__) . '/views/front/index.php', [
            'baseUrl'          => $baseUrl,
            'posts'            => $gridPosts,
            'featuredPost'     => $featuredPost,
            'categories'       => $categories,
            'activeCategory'   => $categoryName,
            'activeCatDto'     => $activeCatDto,
            'categorySections' => $categorySections,
            'searchQ'          => $searchQ,
            'page'             => $page,
            'totalPages'       => $totalPages,
            'readingTime'      => $this->readingTime,
            'dateFormatter'    => $this->dateFormatter,
        ]);

        $response = new ViewResponse($html, false);
        if ($searchQ !== '' && method_exists($response, 'withHeader')) {
            return $response->withHeader('X-Robots-Tag', 'noindex, follow');
        }
        return $response;
    }

    private function renderEntry(Request $request, string $slug, string $type): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $post = $this->repo->findBySlug($slug, $type);

        if ($post === null || $post->status !== 'published') {
            return new Response('<h1>404 — Conteúdo não encontrado</h1>', 404);
        }

        $renderedBlocks = $this->renderer->renderAll($post->blocks, [
            'post_slug' => $post->slug,
            'post_type' => $post->type,
        ]);

        $relatedPosts = ($type === BlogPostDto::TYPE_ARTICLE && $post->id !== null)
            ? $this->repo->listRelated((int)$post->id, $post->category, 3)
            : [];
        $categoryDto = $this->categoryRepo?->findByName($post->category);

        $prefix = $post->type === BlogPostDto::TYPE_LANDING_PAGE ? '/lp/' : '/blog/';
        $canonicalUrl = BlogUrlSanitizer::toAbsoluteUrl($prefix . $post->slug, $baseUrl, $request);
        $safeCoverUrl = BlogUrlSanitizer::sanitizeHttpOrLocalPath($post->coverImageUrl);
        $absoluteCoverUrl = $safeCoverUrl !== ''
            ? BlogUrlSanitizer::toAbsoluteUrl($safeCoverUrl, $baseUrl, $request)
            : '';

        $jsonLdList = [
            [
                '@context'      => 'https://schema.org',
                '@type'         => $type === BlogPostDto::TYPE_LANDING_PAGE ? 'WebPage' : 'Article',
                'headline'      => $post->title,
                'description'   => $post->excerpt,
                'datePublished' => $post->publishedAt ?? $post->createdAt ?? date('c'),
                'image'         => $absoluteCoverUrl !== '' ? [$absoluteCoverUrl] : [],
            ],
        ];
        foreach ($this->renderer->collectJsonLd($post->blocks) as $extraLd) {
            $jsonLdList[] = $extraLd;
        }

        if ($type === BlogPostDto::TYPE_ARTICLE) {
            $blogHomeAbs = BlogUrlSanitizer::toAbsoluteUrl('/blog', $baseUrl, $request);
            $breadcrumbItems = [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Início', 'item' => BlogUrlSanitizer::toAbsoluteUrl('/', $baseUrl, $request)],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog', 'item' => $blogHomeAbs],
            ];
            if ($categoryDto !== null) {
                $breadcrumbItems[] = [
                    '@type'    => 'ListItem',
                    'position' => 3,
                    'name'     => $categoryDto->name,
                    'item'     => BlogUrlSanitizer::toAbsoluteUrl('/blog/categoria/' . $categoryDto->slug, $baseUrl, $request),
                ];
                $breadcrumbItems[] = ['@type' => 'ListItem', 'position' => 4, 'name' => $post->title, 'item' => $canonicalUrl];
            } else {
                $breadcrumbItems[] = ['@type' => 'ListItem', 'position' => 3, 'name' => $post->title, 'item' => $canonicalUrl];
            }
            $jsonLdList[] = [
                '@context'        => 'https://schema.org',
                '@type'           => 'BreadcrumbList',
                'itemListElement' => $breadcrumbItems,
            ];
        }

        $seoInjected = $this->applySeoMetadata(
            title: $post->title,
            description: $post->excerpt !== '' ? $post->excerpt : $post->title,
            canonicalUrl: $canonicalUrl,
            ogType: $type === BlogPostDto::TYPE_LANDING_PAGE ? 'website' : 'article',
            imageUrl: $absoluteCoverUrl,
            jsonLdList: $jsonLdList
        );

        $html = $this->viewRenderer->render(dirname(__DIR__) . '/views/front/post.php', [
            'baseUrl'          => $baseUrl,
            'canonicalUrl'     => $canonicalUrl,
            'safeCoverUrl'     => $safeCoverUrl,
            'absoluteCoverUrl' => $absoluteCoverUrl,
            'post'             => $post,
            'renderedBlocks'   => $renderedBlocks,
            'jsonLdList'       => $jsonLdList,
            'seoInjected'      => $seoInjected,
            'relatedPosts'     => $relatedPosts,
            'categoryDto'      => $categoryDto,
            'readingTime'      => $this->readingTime,
            'dateFormatter'    => $this->dateFormatter,
        ]);

        return new ViewResponse($html, false);
    }

    /**
     * Injeta metadados SEO (Title, Description, Canonical, SocialCard e JSON-LD) no DomainSEO
     * sem acoplamento rígido caso o plugin `seo` esteja desativado.
     *
     * @param list<array<string, mixed>> $jsonLdList
     */
    private function applySeoMetadata(
        string $title,
        string $description,
        string $canonicalUrl,
        string $ogType,
        string $imageUrl,
        array $jsonLdList
    ): bool {
        try {
            if (!isset($GLOBALS['app']) || !method_exists($GLOBALS['app'], 'getContainer')) {
                return false;
            }
            $container = $GLOBALS['app']->getContainer();
            $seoContract = \DomainSystem\Plugins\seo\Contracts\SeoManagerInterface::class;
            if (!interface_exists($seoContract) || !$container->has($seoContract)) {
                return false;
            }
            $seo = $container->make($seoContract);
            if ($title !== '' && method_exists($seo, 'setTitle')) {
                $seo->setTitle($title);
            }
            if ($description !== '' && method_exists($seo, 'setDescription')) {
                $seo->setDescription(mb_substr($description, 0, 160));
            }
            if ($canonicalUrl !== '' && method_exists($seo, 'setCanonical')) {
                $seo->setCanonical($canonicalUrl);
            }
            if (method_exists($seo, 'setSocialCard')) {
                $seo->setSocialCard([
                    'type'        => $ogType,
                    'title'       => $title,
                    'description' => mb_substr($description, 0, 160),
                    'image'       => $imageUrl,
                    'url'         => $canonicalUrl,
                ]);
            }
            if (method_exists($seo, 'addJsonLd')) {
                foreach ($jsonLdList as $ld) {
                    $seo->addJsonLd($ld);
                }
            }
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
