<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Mcp;

use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Tool MCP para pausar ou reativar um post existente no DomainBlog (ex.: produto sem estoque).
 * Nunca publica um rascunho não revisado (opera apenas entre published <-> paused).
 */
final class BlogTogglePauseTool implements McpToolInterface
{
    public function __construct(
        private readonly BlogPostRepositoryInterface $postRepo
    ) {
    }

    public function getName(): string
    {
        return 'blog_toggle_pause';
    }

    public function getDescription(): string
    {
        return 'Pausa um artigo publicado ou reativa um artigo pausado no DomainBlog (não publica rascunhos).';
    }

    public function getRequiredScope(): string
    {
        return 'blog:manage';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'required'   => ['id'],
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1],
            ],
        ];
    }

    public function execute(array $arguments, McpAuthContext $context): array
    {
        $id = (int)($arguments['id'] ?? 0);
        if ($id <= 0) {
            return ['isError' => true, 'message' => 'Informe um id inteiro válido.'];
        }

        $post = $this->postRepo->findById($id);
        if ($post === null) {
            return ['isError' => true, 'message' => "Artigo #{$id} não encontrado."];
        }

        if ($post->status === BlogPostDto::STATUS_DRAFT) {
            return [
                'isError' => true,
                'message' => 'Artigos em rascunho não podem ser publicados via MCP; publique manualmente pelo painel.',
            ];
        }

        $newStatus = $post->status === BlogPostDto::STATUS_PAUSED
            ? BlogPostDto::STATUS_PUBLISHED
            : BlogPostDto::STATUS_PAUSED;

        $updated = new BlogPostDto(
            title: $post->title,
            slug: $post->slug,
            type: $post->type,
            excerpt: $post->excerpt,
            coverImageUrl: $post->coverImageUrl,
            category: $post->category,
            tags: $post->tags,
            blocks: $post->blocks,
            status: $newStatus,
            publishedAt: $post->publishedAt,
            id: $post->id,
            createdAt: $post->createdAt,
            updatedAt: $post->updatedAt
        );

        $this->postRepo->save($updated);

        return [
            'success'         => true,
            'id'              => $post->id,
            'slug'            => $post->slug,
            'previous_status' => $post->status,
            'status'          => $newStatus,
        ];
    }
}
