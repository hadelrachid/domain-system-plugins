<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Mcp;

use DomainSystem\Plugins\domain_blog\Contracts\BlogCategoryRepositoryInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpResourceInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Resource MCP que expõe as categorias cadastradas no DomainBlog.
 */
final class BlogCategoriesResource implements McpResourceInterface
{
    public const URI = 'domainsystem://blog/categories';

    public function __construct(
        private readonly BlogCategoryRepositoryInterface $categoryRepo
    ) {
    }

    public function getUri(): string
    {
        return self::URI;
    }

    public function getName(): string
    {
        return 'DomainBlog Categories';
    }

    public function getDescription(): string
    {
        return 'Lista as categorias editoriais cadastradas no DomainBlog.';
    }

    public function getMimeType(): string
    {
        return 'application/json';
    }

    public function getRequiredScope(): string
    {
        return 'blog:read';
    }

    public function matchesUri(string $uri): bool
    {
        return trim($uri) === self::URI;
    }

    public function read(string $uri, McpAuthContext $context): string
    {
        $items = [];
        foreach ($this->categoryRepo->listAll() as $cat) {
            $items[] = [
                'id'          => $cat->id,
                'name'        => $cat->name,
                'slug'        => $cat->slug,
                'description' => $cat->description,
            ];
        }

        return (string)json_encode(['categories' => $items], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
