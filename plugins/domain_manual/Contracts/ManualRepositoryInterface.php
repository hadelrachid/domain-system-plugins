<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_manual\Contracts;

use DomainSystem\Plugins\domain_manual\DTO\ManualArticleDto;

interface ManualRepositoryInterface
{
    public function ensureSchema(): void;

    /**
     * @return array<int, ManualArticleDto>
     */
    public function findAll(): array;

    public function findBySlug(string $slug): ?ManualArticleDto;

    public function findByPluginSlug(string $pluginSlug): ?ManualArticleDto;

    public function save(ManualArticleDto $article): ManualArticleDto;

    public function deleteBySlug(string $slug): bool;

    public function seedDefaultsIfEmpty(): void;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function exportAll(): array;

    /**
     * @param array<int, array<string, mixed>> $items
     */
    public function importBatch(array $items): int;
}
