<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Mcp;

use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Tool MCP para ler um artigo completo (incluindo todos os seus blocos) pelo id ou slug.
 */
final class BlogGetPostTool implements McpToolInterface
{
    public function __construct(
        private readonly BlogPostRepositoryInterface $postRepo
    ) {
    }

    public function getName(): string
    {
        return 'blog_get_post';
    }

    public function getDescription(): string
    {
        return 'Retorna os dados completos e todos os blocos de um artigo do DomainBlog pelo id ou slug.';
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
                'id'   => ['type' => 'integer', 'minimum' => 1],
                'slug' => ['type' => 'string'],
            ],
        ];
    }

    public function execute(array $arguments, McpAuthContext $context): array
    {
        $id = isset($arguments['id']) && is_numeric($arguments['id']) ? (int)$arguments['id'] : 0;
        $slug = is_string($arguments['slug'] ?? null) ? trim($arguments['slug']) : '';

        $post = null;
        if ($id > 0) {
            $post = $this->postRepo->findById($id);
        } elseif ($slug !== '') {
            $post = $this->postRepo->findBySlug($slug);
        } else {
            return ['isError' => true, 'message' => 'Informe "id" ou "slug" do artigo.'];
        }

        if ($post === null) {
            return ['isError' => true, 'message' => 'Artigo não encontrado.'];
        }

        $blocks = [];
        foreach ($post->blocks as $blk) {
            $blocks[] = $blk->toArray();
        }

        return [
            'found' => true,
            'post'  => [
                'id'              => $post->id,
                'title'           => $post->title,
                'slug'            => $post->slug,
                'type'            => $post->type,
                'status'          => $post->status,
                'category'        => $post->category,
                'excerpt'         => $post->excerpt,
                'cover_image_url' => $post->coverImageUrl,
                'tags'            => $post->tags,
                'blocks'          => $blocks,
                'published_at'    => $post->publishedAt,
                'updated_at'      => $post->updatedAt,
            ],
        ];
    }
}
