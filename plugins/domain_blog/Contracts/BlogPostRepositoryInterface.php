<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Contracts;

use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;

/**
 * Contrato de persistência de Artigos e Landing Pages do DomainBlog (DIP).
 */
interface BlogPostRepositoryInterface
{
    public function save(BlogPostDto $post): int;

    public function findById(int $id): ?BlogPostDto;

    public function findBySlug(string $slug, ?string $type = null): ?BlogPostDto;

    /**
     * @param array<string, mixed> $filters
     * @return list<BlogPostDto>
     */
    public function listPublished(array $filters = [], int $limit = 20, int $offset = 0): array;

    /**
     * @param array<string, mixed> $filters
     * @return list<BlogPostDto>
     */
    public function listAll(array $filters = [], int $limit = 50, int $offset = 0): array;

    /**
     * @param array<string, mixed> $filters
     */
    public function countPublished(array $filters = []): int;

    /**
     * Conta posts agrupados por categoria (chave em lowercase UTF-8 => total).
     *
     * @return array<string, int>
     */
    public function countByCategories(bool $onlyPublished = false): array;

    /**
     * @return list<BlogPostDto>
     */
    public function listRelated(int $excludeId, string $category, int $limit = 3): array;

    public function delete(int $id): bool;

    /**
     * Propaga a renomeação de uma categoria para todos os artigos vinculados.
     */
    public function renameCategory(string $oldName, string $newName): int;
}
