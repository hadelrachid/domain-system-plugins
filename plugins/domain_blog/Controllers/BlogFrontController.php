<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_blog\Contracts\BlockRendererRegistryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogCategoryRepositoryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use DomainSystem\Plugins\domain_blog\Services\BlogDateFormatter;
use DomainSystem\Plugins\domain_blog\Services\BlogReadingTimeCalculator;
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
        ?BlogViewRenderer $viewRenderer = null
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

        // Artigo destaque na Home Editorial (página 1 sem filtros)
        $featuredPost = null;
        $gridPosts = $posts;
        if ($page === 1 && $categoryName === '' && $searchQ === '' && count($posts) > 0) {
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

        return new ViewResponse($html, false);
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

        $html = $this->viewRenderer->render(dirname(__DIR__) . '/views/front/post.php', [
            'baseUrl'          => $baseUrl,
            'canonicalUrl'     => $canonicalUrl,
            'safeCoverUrl'     => $safeCoverUrl,
            'absoluteCoverUrl' => $absoluteCoverUrl,
            'post'             => $post,
            'renderedBlocks'   => $renderedBlocks,
            'jsonLdList'       => $jsonLdList,
            'relatedPosts'     => $relatedPosts,
            'categoryDto'      => $categoryDto,
            'readingTime'      => $this->readingTime,
            'dateFormatter'    => $this->dateFormatter,
        ]);

        return new ViewResponse($html, false);
    }
}
