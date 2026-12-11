<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Contracts;

use DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto;

/**
 * Contrato de persistência das Categorias Editoriais do DomainBlog (DIP).
 */
interface BlogCategoryRepositoryInterface
{
    public function save(BlogCategoryDto $category): int;

    public function findById(int $id): ?BlogCategoryDto;

    public function findBySlug(string $slug): ?BlogCategoryDto;

    public function findByName(string $name): ?BlogCategoryDto;

    /**
     * @return list<BlogCategoryDto>
     */
    public function listAll(): array;

    public function delete(int $id): bool;
}
