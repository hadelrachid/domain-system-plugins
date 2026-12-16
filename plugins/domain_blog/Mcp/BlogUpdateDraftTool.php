<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Mcp;

use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use DomainSystem\Plugins\domain_blog\Services\BlogBlueprintImporterService;
use DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer;
use DomainSystem\Plugins\domain_blog\Services\ContentBlockValidator;
use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;
use Throwable;

/**
 * Tool MCP para editar um artigo existente em RASCUNHO (`status = 'draft'`).
 * TRAVA DE SEGURANÇA: recusa editar artigos já publicados ou pausados, e mantém sempre `status = 'draft'`.
 * Suporta atualização de campos/blocos completos OU inserção cirúrgica de um bloco (`insert_block`).
 */
final class BlogUpdateDraftTool implements McpToolInterface
{
    public function __construct(
        private readonly BlogPostRepositoryInterface $postRepo,
        private readonly ContentBlockValidator $blockValidator
    ) {
    }

    public function getName(): string
    {
        return 'blog_update_draft';
    }

    public function getDescription(): string
    {
        return 'Atualiza um artigo existente em RASCUNHO (draft): permite alterar título/categoria/capa/blocos ou inserir um novo bloco (ex.: video após image_carousel). Nunca altera artigos publicados.';
    }

    public function getRequiredScope(): string
    {
        return 'blog:draft';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'required'   => ['id'],
            'properties' => [
                'id'               => ['type' => 'integer', 'minimum' => 1],
                'title'            => ['type' => 'string'],
                'excerpt'          => ['type' => 'string'],
                'category'         => ['type' => 'string'],
                'cover_image_url'  => ['type' => 'string'],
                'tags'             => ['type' => 'array', 'items' => ['type' => 'string']],
                'blocks'           => ['type' => 'array', 'description' => 'Lista completa de blocos para substituir os atuais.'],
                'insert_block'     => ['type' => 'object', 'description' => 'Bloco único {"type":"...","data":{...}} para inserir no rascunho.'],
                'after_block_type' => ['type' => 'string', 'description' => 'Insere insert_block logo após o primeiro bloco deste tipo (ex.: image_carousel).'],
                'at_index'         => ['type' => 'integer', 'minimum' => 0, 'description' => 'Posição exata (0-based) para inserir insert_block.'],
            ],
        ];
    }

    public function execute(array $arguments, McpAuthContext $context): array
    {
        $id = isset($arguments['id']) && is_numeric($arguments['id']) ? (int)$arguments['id'] : 0;
        if ($id <= 0) {
            return ['isError' => true, 'message' => 'Informe um "id" inteiro válido do rascunho.'];
        }

        $post = $this->postRepo->findById($id);
        if ($post === null) {
            return ['isError' => true, 'message' => "Artigo #{$id} não encontrado."];
        }

        if ($post->status !== BlogPostDto::STATUS_DRAFT) {
            return [
                'isError' => true,
                'message' => 'Segurança MCP: blog_update_draft só pode editar artigos em rascunho (draft). Artigos publicados exigem edição humana no painel.',
            ];
        }

        $title = is_string($arguments['title'] ?? null) && trim($arguments['title']) !== ''
            ? trim($arguments['title'])
            : $post->title;
        $excerpt = is_string($arguments['excerpt'] ?? null)
            ? trim($arguments['excerpt'])
            : $post->excerpt;
        $category = is_string($arguments['category'] ?? null) && trim($arguments['category']) !== ''
            ? trim($arguments['category'])
            : $post->category;
        $coverImageUrl = is_string($arguments['cover_image_url'] ?? null)
            ? BlogUrlSanitizer::sanitizeHttpOrLocalPath($arguments['cover_image_url'])
            : $post->coverImageUrl;

        $tags = $post->tags;
        if (is_array($arguments['tags'] ?? null)) {
            $cleanTags = [];
            foreach ($arguments['tags'] as $t) {
                if (is_string($t) && trim($t) !== '') {
                    $cleanTags[] = trim($t);
                }
            }
            $tags = array_values(array_unique(array_slice($cleanTags, 0, 8)));
        }

        $rawBlocks = [];
        foreach ($post->blocks as $blk) {
            $rawBlocks[] = $blk->toArray();
        }

        if (is_array($arguments['blocks'] ?? null)) {
            $rawBlocks = $arguments['blocks'];
        } elseif (is_array($arguments['insert_block'] ?? null)) {
            $newBlock = $arguments['insert_block'];
            $newType = strtolower(trim((string)($newBlock['type'] ?? '')));
            if (!in_array($newType, BlogBlueprintImporterService::ALLOWED_BLUEPRINT_TYPES, true)) {
                return ['isError' => true, 'message' => "Tipo de bloco não permitido: {$newType}"];
            }

            $insertIdx = count($rawBlocks);
            if (is_string($arguments['after_block_type'] ?? null) && trim($arguments['after_block_type']) !== '') {
                $targetType = strtolower(trim($arguments['after_block_type']));
                foreach ($rawBlocks as $i => $existing) {
                    if (strtolower((string)($existing['type'] ?? '')) === $targetType) {
                        $insertIdx = $i + 1;
                        break;
                    }
                }
            } elseif (isset($arguments['at_index']) && is_numeric($arguments['at_index'])) {
                $insertIdx = max(0, min(count($rawBlocks), (int)$arguments['at_index']));
            }

            array_splice($rawBlocks, $insertIdx, 0, [$newBlock]);
        }

        // Valida todos os blocos pela allowlist oficial + ContentBlockValidator
        foreach ($rawBlocks as $idx => $blk) {
            if (!is_array($blk)) {
                return ['isError' => true, 'message' => 'Bloco #' . ($idx + 1) . ' inválido.'];
            }
            $bType = strtolower(trim((string)($blk['type'] ?? '')));
            if (!in_array($bType, BlogBlueprintImporterService::ALLOWED_BLUEPRINT_TYPES, true)) {
                return ['isError' => true, 'message' => "Tipo de bloco não permitido no rascunho: {$bType}"];
            }
        }

        try {
            $hydratedBlocks = $this->blockValidator->validateAndHydrate($rawBlocks);
        } catch (Throwable $e) {
            return ['isError' => true, 'message' => 'Falha na validação de blocos: ' . $e->getMessage()];
        }

        if ($hydratedBlocks === []) {
            return ['isError' => true, 'message' => 'O rascunho precisa ter ao menos 1 bloco válido.'];
        }

        $updated = new BlogPostDto(
            title: $title,
            slug: $post->slug,
            type: $post->type,
            excerpt: $excerpt,
            coverImageUrl: $coverImageUrl,
            category: $category,
            tags: $tags,
            blocks: $hydratedBlocks,
            status: BlogPostDto::STATUS_DRAFT,
            publishedAt: null,
            id: $post->id,
            createdAt: $post->createdAt,
            updatedAt: $post->updatedAt
        );

        $this->postRepo->save($updated);

        return [
            'success'      => true,
            'id'           => $post->id,
            'slug'         => $post->slug,
            'status'       => BlogPostDto::STATUS_DRAFT,
            'blocks_count' => count($hydratedBlocks),
            'edit_url'     => '/admin/blog/' . $post->id . '/edit',
            'message'      => 'Rascunho atualizado com sucesso! Revise no editor antes de publicar.',
        ];
    }
}
