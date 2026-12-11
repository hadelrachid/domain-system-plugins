<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Contracts;

interface ContentTranslationRepositoryInterface
{
    /**
     * @return ?array{id: int, entity_type: string, entity_id: string, locale: string, title: string, subtitle: string, description: string, updated_at: string}
     */
    public function find(string $entityType, string $entityId, string $locale): ?array;

    public function save(string $entityType, string $entityId, string $locale, string $title, string $subtitle = '', string $description = ''): void;

    /**
     * @return list<array{id: int, entity_type: string, entity_id: string, locale: string, title: string, subtitle: string, description: string, updated_at: string}>
     */
    public function listAll(int $limit = 100): array;

    public function delete(int $id): bool;
}
