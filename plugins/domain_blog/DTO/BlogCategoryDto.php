<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\DTO;

/**
 * DTO imutável representando uma Categoria Editorial do DomainBlog.
 */
final readonly class BlogCategoryDto
{
    public function __construct(
        public string $name,
        public string $slug,
        public string $description = '',
        public string $color = '#d97706',
        public ?int $id = null,
        public ?string $createdAt = null
    ) {
    }

    public static function generateSlug(string $name): string
    {
        return BlogPostDto::generateSlug($name);
    }

    public static function sanitizeColor(string $color): string
    {
        $color = trim($color);
        return preg_match('/^#([a-f0-9]{3}|[a-f0-9]{6})$/i', $color) ? strtolower($color) : '#d97706';
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            name: trim((string)($row['name'] ?? '')),
            slug: trim((string)($row['slug'] ?? '')),
            description: trim((string)($row['description'] ?? '')),
            color: self::sanitizeColor((string)($row['color'] ?? '#d97706')),
            id: isset($row['id']) ? (int)$row['id'] : null,
            createdAt: !empty($row['created_at']) ? (string)$row['created_at'] : null
        );
    }
}
