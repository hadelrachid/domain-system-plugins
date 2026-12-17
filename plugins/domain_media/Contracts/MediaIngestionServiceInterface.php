<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Contracts;

/**
 * Contrato do subsistema de Ingestão Antecipada de Mídia (DomainMedia v2.0).
 */
interface MediaIngestionServiceInterface
{
    /**
     * Enfileira uma URL externa autorizada para ingestão assíncrona (idempotente por hash).
     * Retorna o `source_hash` (24 hex chars) ou string vazia se a URL não for elegível.
     */
    public function enqueue(string $sourceUrl, string $productId = ''): string;

    /**
     * Processa um lote de imagens pendentes com lock exclusivo por hash (compatível com Hostinger).
     *
     * @return array{processed: int, ready: int, skipped: int, failed: int, recovered: int}
     */
    public function processBatch(int $limit = 10): array;

    /**
     * Retorna a URL pública estática se o ativo já estiver materializado no disco permanente, ou null.
     */
    public function resolveReadyStaticUrl(string $sourceUrl, string $baseUrl, string $variant = 'gallery'): ?string;

    /**
     * @return array{
     *   total: int, ready: int, pending: int, processing: int, failed: int, source_expired: int,
     *   permanent_files: int, permanent_mb: float
     * }
     */
    public function getIngestionStats(): array;
}
