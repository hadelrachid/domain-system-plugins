<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Mcp;

use DomainSystem\Plugins\domain_blog\Contracts\BlogBlueprintImporterInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogCategoryRepositoryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\ProductContextProviderInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use DomainSystem\Plugins\domain_blog\Services\ContentBlockValidator;
use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;
use Throwable;

/**
 * Tool MCP para criar um artigo no DomainBlog a partir de um Blueprint JSON validado.
 * TRAVA DE SEGURANÇA: salva OBRIGATORIAMENTE como `status = 'draft'` (nunca publica direto).
 */
final class BlogCreateDraftTool implements McpToolInterface
{
    public function __construct(
        private readonly BlogPostRepositoryInterface $postRepo,
        private readonly BlogCategoryRepositoryInterface $categoryRepo,
        private readonly BlogBlueprintImporterInterface $blueprintImporter,
        private readonly ContentBlockValidator $blockValidator,
        private readonly ?ProductContextProviderInterface $productContextProvider = null
    ) {
    }

    public function getName(): string
    {
        return 'blog_create_draft';
    }

    public function getDescription(): string
    {
        return 'Valida um Blueprint JSON (domain_blog.blueprint.v1), blinda preço/URL real do produto quando informado e salva o artigo ESTRITAMENTE como rascunho (draft).';
    }

    public function getRequiredScope(): string
    {
        return 'blog:draft';
    }

    public function getInputSchema(): array
    {
        return [
            'type'       => 'object',
            'required'   => ['blueprint'],
            'properties' => [
                'blueprint' => [
                    'description' => 'Objeto JSON ou string JSON no formato domain_blog.blueprint.v1 (title, excerpt, category, tags, blocks).',
                ],
                'product_url' => [
                    'type'        => 'string',
                    'description' => 'URL ou caminho (/produto/...) do produto real para blindar preço e link nos cards de oferta.',
                ],
            ],
        ];
    }

    public function execute(array $arguments, McpAuthContext $context): array
    {
        $rawBlueprint = $arguments['blueprint'] ?? null;
        if (is_array($rawBlueprint)) {
            $rawPayload = json_encode($rawBlueprint, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        } elseif (is_string($rawBlueprint)) {
            $rawPayload = $rawBlueprint;
        } else {
            return ['isError' => true, 'message' => 'Parâmetro obrigatório "blueprint" deve ser objeto ou string JSON.'];
        }

        $productUrl = is_string($arguments['product_url'] ?? null) ? trim($arguments['product_url']) : '';
        $referenceProduct = null;
        if ($productUrl !== '' && $this->productContextProvider !== null) {
            try {
                $referenceProduct = $this->productContextProvider->extract($productUrl);
            } catch (Throwable) {
                $referenceProduct = null;
            }
        }

        $availableCategories = [];
        foreach ($this->categoryRepo->listAll() as $cat) {
            $availableCategories[] = $cat->name;
        }

        $imported = $this->blueprintImporter->importRawPayload($rawPayload, $referenceProduct, $availableCategories);
        if (empty($imported['success']) || empty($imported['draft']) || !is_array($imported['draft'])) {
            return [
                'isError'          => true,
                'message'          => (string)($imported['message'] ?? 'Falha ao validar Blueprint.'),
                'blocks_accepted'  => (int)($imported['blocks_accepted'] ?? 0),
                'blocks_discarded' => (int)($imported['blocks_discarded'] ?? 0),
            ];
        }

        $draft = $imported['draft'];
        $title = trim((string)($draft['title'] ?? ''));
        if ($title === '') {
            return ['isError' => true, 'message' => 'Blueprint inválido: campo "title" ausente ou vazio.'];
        }
        $baseSlug = trim((string)($draft['slug'] ?? ''));
        if ($baseSlug === '') {
            $baseSlug = BlogPostDto::generateSlug($title);
        }
        $slug = $this->ensureUniqueSlug($baseSlug);

        $rawBlocks = is_array($draft['blocks'] ?? null) ? $draft['blocks'] : [];
        $hydratedBlocks = $this->blockValidator->validateAndHydrate($rawBlocks);
        if ($hydratedBlocks === []) {
            return ['isError' => true, 'message' => 'Blueprint inválido: nenhum bloco válido restou após validação.'];
        }

        // TRAVA ABSOLUTA DE SEGURANÇA: todo post criado via MCP nasce estritamente como 'draft'
        $postDto = new BlogPostDto(
            title: $title,
            slug: $slug,
            type: BlogPostDto::TYPE_ARTICLE,
            excerpt: (string)($draft['excerpt'] ?? ''),
            coverImageUrl: (string)($draft['cover_image_url'] ?? ''),
            category: (string)($draft['category'] ?? 'Geral'),
            tags: is_array($draft['tags'] ?? null) ? array_values(array_map('strval', $draft['tags'])) : [],
            blocks: $hydratedBlocks,
            status: BlogPostDto::STATUS_DRAFT,
            publishedAt: null
        );

        $savedId = $this->postRepo->save($postDto);

        return [
            'success'          => true,
            'id'               => $savedId,
            'slug'             => $slug,
            'status'           => BlogPostDto::STATUS_DRAFT,
            'edit_url'         => '/admin/blog/' . $savedId . '/edit',
            'blocks_accepted'  => (int)($imported['blocks_accepted'] ?? count($hydratedBlocks)),
            'blocks_discarded' => (int)($imported['blocks_discarded'] ?? 0),
            'message'          => 'Rascunho criado com sucesso! Revise e publique manualmente no painel do Blog.',
        ];
    }

    private function ensureUniqueSlug(string $baseSlug): string
    {
        $slug = $baseSlug;
        $attempt = 1;
        while ($this->postRepo->findBySlug($slug) !== null && $attempt <= 20) {
            $attempt++;
            $slug = substr($baseSlug, 0, 82) . '-' . $attempt;
        }
        if ($this->postRepo->findBySlug($slug) !== null) {
            $slug = substr($baseSlug, 0, 80) . '-' . bin2hex(random_bytes(3));
        }
        return $slug;
    }
}
