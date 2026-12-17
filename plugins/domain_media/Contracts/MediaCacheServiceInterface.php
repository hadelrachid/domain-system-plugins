<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Contracts;

use DomainSystem\Plugins\domain_media\DTO\MediaCacheResult;

/**
 * Contrato do Container de Cache de Mídia em Disco (sob demanda + GC por teto de MB).
 */
interface MediaCacheServiceInterface
{
    /**
     * Busca ou baixa/armazena em cache a imagem correspondente ao hash registrado.
     */
    public function fetchOrCache(string $hash, string $ext = ''): MediaCacheResult;

    /**
     * @return array{files: int, total_bytes: int, total_mb: float, max_mb: int, ttl_days: int}
     */
    public function getStats(): array;

    /**
     * Remove todos os arquivos de imagem do cache em disco sob lock exclusivo.
     */
    public function purgeAll(): int;
}
