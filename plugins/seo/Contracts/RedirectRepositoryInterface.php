<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Contracts;

/**
 * Contrato de persistência de regras de redirecionamento 301/302 (DIP).
 */
interface RedirectRepositoryInterface
{
    /**
     * Busca uma regra de redirecionamento pelo caminho de origem normalizado.
     *
     * @return array{id: int, source_path: string, target_url: string, status_code: int, hits: int, created_at: string, updated_at: string}|null
     */
    public function findBySourcePath(string $sourcePath): ?array;

    /**
     * Cria ou atualiza uma regra de redirecionamento 301/302.
     */
    public function save(string $sourcePath, string $targetUrl, int $statusCode = 301): bool;

    /**
     * Remove uma regra pelo ID.
     */
    public function delete(int $id): bool;

    /**
     * Incrementa o contador de hits da regra.
     */
    public function recordHit(int $id): void;

    /**
     * Lista todas as regras cadastradas ordenadas por hits/data.
     *
     * @return array<int, array{id: int, source_path: string, target_url: string, status_code: int, hits: int, created_at: string, updated_at: string}>
     */
    public function listAll(int $limit = 200): array;
}
