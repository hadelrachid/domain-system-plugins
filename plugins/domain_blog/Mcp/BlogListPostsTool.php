<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Mcp;

use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Tool MCP para listar artigos/landing pages do DomainBlog com filtros e paginação.
 */
final class BlogListPostsTool implements McpToolInterface
{
    public function __construct(
        private readonly BlogPostRepositoryInterface $postRepo
    ) {
    }

    public function getName(): string
    {
        return 'blog_list_posts';
    }

    public function getDescription(): string
    {
        return 'Lista artigos e landing pages do DomainBlog com filtros opcionais por status, categoria ou termo.';
    }

    public function getRequiredScope(): string
    {
        return 'blog:read';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'status'   => ['type' => 'string', 'enum' => BlogPostDto::ALLOWED_STATUSES],
                'category' => ['type' => 'string'],
                'q'        => ['type' => 'string'],
                'limit'    => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'offset'   => ['type' => 'integer', 'minimum' => 0],
            ],
        ];
    }

    public function execute(array $arguments, McpAuthContext $context): array
    {
        $filters = [];
        $status = trim((string)($arguments['status'] ?? ''));
        if ($status !== '' && in_array($status, BlogPostDto::ALLOWED_STATUSES, true)) {
            $filters['status'] = $status;
        }
        $category = trim((string)($arguments['category'] ?? ''));
        if ($category !== '') {
            $filters['category'] = $category;
        }
        $q = trim((string)($arguments['q'] ?? ''));
        if ($q !== '') {
            $filters['q'] = $q;
        }

        $limit = max(1, min(100, (int)($arguments['limit'] ?? 20)));
        $offset = max(0, (int)($arguments['offset'] ?? 0));

        $posts = $this->postRepo->listAll($filters, $limit, $offset);
        $items = [];
        foreach ($posts as $post) {
            $items[] = [
                'id'           => $post->id,
                'title'        => $post->title,
                'slug'         => $post->slug,
                'type'         => $post->type,
                'status'       => $post->status,
                'category'     => $post->category,
                'excerpt'      => $post->excerpt,
                'blocks_count' => count($post->blocks),
                'published_at' => $post->publishedAt,
                'updated_at'   => $post->updatedAt,
            ];
        }

        return [
            'count'  => count($items),
            'limit'  => $limit,
            'offset' => $offset,
            'posts'  => $items,
        ];
    }
}
