<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Contracts;

use DomainSystem\Plugins\domain_media\DTO\MediaAssetDto;

/**
 * Contrato de persistência da tabela `domain_media_assets` (armazenamento permanente deduplicado por hash).
 */
interface MediaAssetRepositoryInterface
{
    public function ensureTable(): void;

    public function findBySourceHash(string $sourceHash): ?MediaAssetDto;

    /**
     * Registra uma URL para ingestão de forma idempotente (deduplicação por source_hash).
     */
    public function upsertPending(string $sourceHash, string $sourceUrl, string $productId = ''): MediaAssetDto;

    /**
     * Recupera jobs presos em `processing` há mais de `$staleSeconds` segundos.
     */
    public function recoverStaleProcessing(int $staleSeconds = 300): int;

    /**
     * Seleciona e marca até `$limit` ativos elegíveis (`pending` ou `failed` abaixo de `$maxAttempts`) como `processing`.
     *
     * @return list<MediaAssetDto>
     */
    public function claimNextBatch(int $limit = 10, int $maxAttempts = 3): array;

    public function markReady(
        string $sourceHash,
        string $originalPath,
        string $galleryPath,
        string $thumbPath,
        string $mime
    ): bool;

    public function markFailed(string $sourceHash, string $error, bool $sourceExpired = false): bool;

    /**
     * @return array{total: int, ready: int, pending: int, processing: int, failed: int, source_expired: int}
     */
    public function getStatusCounts(): array;

    /**
     * Retorna todos os product_ids vinculados a um mesmo `source_hash` (relação N:N deduplicada).
     *
     * @return list<string>
     */
    public function getLinkedProductIds(string $sourceHash): array;
}
