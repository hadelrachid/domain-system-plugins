<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Contracts;

/**
 * Contrato segregado (ISP) para higiene de disco e Garbage Collection de mídias órfãs no DomainMedia.
 */
interface MediaGarbageCollectorInterface
{
    /**
     * Remove arquivos `.lock` ociosos mais antigos que `$maxAgeSeconds` sem interferir em locks ativos.
     */
    public function pruneStaleLocks(int $maxAgeSeconds = 86400): int;

    /**
     * Remove variantes em disco e registros no banco cujas URLs não pertencem mais ao catálogo ativo.
     *
     * @param list<string> $activeUrls
     * @return array{removed_assets: int, removed_files: int, freed_mb: float, removed_locks: int}
     */
    public function pruneOrphans(array $activeUrls): array;
}
