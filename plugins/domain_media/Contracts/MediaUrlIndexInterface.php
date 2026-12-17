<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Contracts;

/**
 * Contrato de índice determinístico `hash24 -> url` para impedir uso como open proxy.
 */
interface MediaUrlIndexInterface
{
    /**
     * Registra uma URL externa autorizada e retorna o identificador determinístico (24 hex chars + extensão).
     *
     * @return array{hash: string, ext: string, filename: string}
     */
    public function registerUrl(string $url): array;

    /**
     * Resolve um hash previamente registrado de volta para sua URL original.
     */
    public function resolveHash(string $hash): ?string;

    public function countEntries(): int;

    public function clear(): void;
}
