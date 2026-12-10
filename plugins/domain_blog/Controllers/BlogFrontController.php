<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_blog\Blocks\BlockRendererRegistry;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;

/**
 * Controlador Público de Artigos (`/blog`, `/blog/{slug}`) e Landing Pages (`/lp/{slug}`).
 */
final class BlogFrontController
{
    public function __construct(
        private readonly BlogPostRepositoryInterface $repo,
        private readonly BlockRendererRegistry $renderer
    ) {
    }

    public function index(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $category = trim((string)$request->input('cat', ''));
        $filters = ['type' => BlogPostDto::TYPE_ARTICLE];
        if ($category !== '') {
            $filters['category'] = $category;
        }
        $posts = $this->repo->listPublished($filters, 24, 0);

        $html = $this->renderView(dirname(__DIR__) . '/views/front/index.php', [
            'title'    => 'Blog & Guias de Compra',
            'baseUrl'  => $baseUrl,
            'posts'    => $posts,
            'category' => $category,
        ]);

        return new ViewResponse($html, false);
    }

    public function showPost(Request $request, string $slug): ResponseInterface
    {
        return $this->renderEntry($slug, BlogPostDto::TYPE_ARTICLE);
    }

    public function showLandingPage(Request $request, string $slug): ResponseInterface
    {
        return $this->renderEntry($slug, BlogPostDto::TYPE_LANDING_PAGE);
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
