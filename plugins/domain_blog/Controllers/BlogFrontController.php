<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_blog\Blocks\BlockRendererRegistry;
use DomainSystem\Plugins\domain_blog\Contracts\BlogCategoryRepositoryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use DomainSystem\Plugins\domain_blog\Services\BlogReadingTimeCalculator;

/**
 * Controlador Público Editorial do DomainBlog (`/blog`, `/blog/categoria/{slug}`, `/blog/{slug}`, `/lp/{slug}`).
 */
final class BlogFrontController
{
    private readonly BlogReadingTimeCalculator $readingTime;

    public function __construct(
        private readonly BlogPostRepositoryInterface $repo,
        private readonly BlockRendererRegistry $renderer,
        private readonly ?BlogCategoryRepositoryInterface $categoryRepo = null,
        ?BlogReadingTimeCalculator $readingTime = null
    ) {
        $this->readingTime = $readingTime ?? new BlogReadingTimeCalculator();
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
        return $this->renderEntry($slug, BlogPostDto::TYPE_ARTICLE);
    }

    public function showLandingPage(Request $request, string $slug): ResponseInterface
    {
        return $this->renderEntry($slug, BlogPostDto::TYPE_LANDING_PAGE);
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

        // Seções agrupadas por categoria na Home Editorial (quando sem filtro)
        $categorySections = [];
        if ($page === 1 && $categoryName === '' && $searchQ === '' && $categories !== []) {
            foreach ($categories as $cat) {
                $catPosts = $this->repo->listPublished(['type' => BlogPostDto::TYPE_ARTICLE, 'category' => $cat->name], 3, 0);
                if ($catPosts !== []) {
                    $categorySections[] = [
                        'category' => $cat,
                        'posts'    => $catPosts,
                    ];
                }
            }
        }

        $html = $this->renderView(dirname(__DIR__) . '/views/front/index.php', [
            'title'            => $categoryName !== '' ? "{$categoryName} — Blog" : 'Blog & Guias de Compra',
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
        ]);

        return new ViewResponse($html, false);
    }

    private function renderEntry(string $slug, string $type): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $post = $this->repo->findBySlug($slug, $type);

        if ($post === null || $post->status !== 'published') {
            return new Response('<h1>404 — Conteúdo não encontrado</h1>', 404);
        }

        $renderedBlocks = $this->renderer->renderAll($post->blocks, [
            'post_slug' => $post->slug,
            'post_type' => $post->type,
            'base_url'  => $baseUrl,
        ]);

        $relatedPosts = ($type === BlogPostDto::TYPE_ARTICLE && $post->id !== null)
            ? $this->repo->listRelated((int)$post->id, $post->category, 3)
            : [];
        $categoryDto = $this->categoryRepo?->findByName($post->category);

        $jsonLdList = [
            [
                '@context'      => 'https://schema.org',
                '@type'         => $type === BlogPostDto::TYPE_LANDING_PAGE ? 'WebPage' : 'Article',
                'headline'      => $post->title,
                'description'   => $post->excerpt,
                'datePublished' => $post->publishedAt ?? $post->createdAt ?? date('c'),
                'image'         => $post->coverImageUrl !== '' ? [$post->coverImageUrl] : [],
            ],
        ];
        foreach ($this->renderer->collectJsonLd($post->blocks) as $extraLd) {
            $jsonLdList[] = $extraLd;
        }

        $html = $this->renderView(dirname(__DIR__) . '/views/front/post.php', [
            'title'          => $post->title,
            'baseUrl'        => $baseUrl,
            'post'           => $post,
            'renderedBlocks' => $renderedBlocks,
            'jsonLdList'     => $jsonLdList,
            'relatedPosts'   => $relatedPosts,
            'categoryDto'    => $categoryDto,
            'readingTime'    => $this->readingTime,
        ]);

        return new ViewResponse($html, false);
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function renderView(string $viewFile, array $vars): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        include $viewFile;
        return (string)ob_get_clean();
    }
}
