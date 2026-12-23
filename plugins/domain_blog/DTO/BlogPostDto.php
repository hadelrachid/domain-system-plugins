<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\DTO;

/**
 * DTO imutável de um Artigo ou Landing Page no DomainBlog.
 */
final readonly class BlogPostDto
{
    public const TYPE_ARTICLE = 'article';
    public const TYPE_LANDING_PAGE = 'landing_page';
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_PAUSED = 'paused';
    public const ALLOWED_STATUSES = [self::STATUS_DRAFT, self::STATUS_PUBLISHED, self::STATUS_PAUSED];

    /**
     * @param list<string> $tags
     * @param list<ContentBlockDto> $blocks
     */
    public function __construct(
        public string $title,
        public string $slug,
        public string $type = self::TYPE_ARTICLE,
        public string $excerpt = '',
        public string $coverImageUrl = '',
        public string $category = 'Geral',
        public array $tags = [],
        public array $blocks = [],
        public string $status = 'draft',
        public ?string $publishedAt = null,
        public ?int $id = null,
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
        public ?int $linkedProductId = null,
        public int $viewsCount = 0,
        public int $offerClicksCount = 0
    ) {
    }

    /**
     * Retorna a taxa de cliques nas ofertas (CTR %) em relação às leituras humanas.
     */
    public function getOfferCtrPercent(): float
    {
        if ($this->viewsCount <= 0) {
            return 0.0;
        }
        return round(($this->offerClicksCount / $this->viewsCount) * 100, 1);
    }

    /**
     * Retorna todos os IDs de produto vinculados a este artigo (campo explícito + blocos `product_offer`).
     *
     * @return list<int>
     */
    public function getAllLinkedProductIds(): array
    {
        $ids = [];
        if ($this->linkedProductId !== null && $this->linkedProductId > 0) {
            $ids[$this->linkedProductId] = true;
        }
        foreach ($this->blocks as $block) {
            if ($block->type === 'product_offer') {
                $pid = (int)($block->data['product_id'] ?? 0);
                if ($pid > 0) {
                    $ids[$pid] = true;
                }
            }
        }
        return array_keys($ids);
    }

    private const PT_TRANSLITERATION = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n', 'ý' => 'y', 'ÿ' => 'y',
    ];

    public static function generateSlug(string $title): string
    {
        $slug = mb_strtolower(trim($title), 'UTF-8');
        $slug = strtr($slug, self::PT_TRANSLITERATION);
        $trans = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $slug);
        if (is_string($trans) && $trans !== '') {
            $slug = $trans;
        }
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?: '';
        $slug = trim($slug, '-');
        return $slug !== '' ? substr($slug, 0, 90) : 'post-' . substr(bin2hex(random_bytes(3)), 0, 6);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $rawTags = $row['tags_json'] ?? '[]';
        $tagsDecoded = is_string($rawTags) ? @json_decode($rawTags, true) : (is_array($rawTags) ? $rawTags : []);
        $tags = [];
        if (is_array($tagsDecoded)) {
            foreach ($tagsDecoded as $t) {
                $v = trim((string)$t);
                if ($v !== '') {
                    $tags[] = $v;
                }
            }
        }

        $rawBlocks = $row['blocks_json'] ?? '[]';
        $blocksDecoded = is_string($rawBlocks) ? @json_decode($rawBlocks, true) : (is_array($rawBlocks) ? $rawBlocks : []);
        $blocks = [];
        if (is_array($blocksDecoded)) {
            foreach ($blocksDecoded as $idx => $b) {
                if ($b instanceof ContentBlockDto) {
                    $blocks[] = $b;
                } elseif (is_array($b)) {
                    $blocks[] = ContentBlockDto::fromArray($b, (int)$idx);
                }
            }
        }

        $type = strtolower(trim((string)($row['type'] ?? self::TYPE_ARTICLE)));
        if (!in_array($type, [self::TYPE_ARTICLE, self::TYPE_LANDING_PAGE], true)) {
            $type = self::TYPE_ARTICLE;
        }

        $status = strtolower(trim((string)($row['status'] ?? self::STATUS_DRAFT)));
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            $status = self::STATUS_DRAFT;
        }

        return new self(
            title: (string)($row['title'] ?? ''),
            slug: (string)($row['slug'] ?? ''),
            type: $type,
            excerpt: (string)($row['excerpt'] ?? ''),
            coverImageUrl: (string)($row['cover_image_url'] ?? ''),
            category: (string)($row['category'] ?? 'Geral'),
            tags: $tags,
            blocks: $blocks,
            status: $status,
            publishedAt: !empty($row['published_at']) ? (string)$row['published_at'] : null,
            id: isset($row['id']) ? (int)$row['id'] : null,
            createdAt: !empty($row['created_at']) ? (string)$row['created_at'] : null,
            updatedAt: !empty($row['updated_at']) ? (string)$row['updated_at'] : null,
            linkedProductId: (isset($row['linked_product_id']) && (int)$row['linked_product_id'] > 0) ? (int)$row['linked_product_id'] : null,
            viewsCount: max(0, (int)($row['views_count'] ?? 0)),
            offerClicksCount: max(0, (int)($row['offer_clicks_count'] ?? 0))
        );
    }
}
