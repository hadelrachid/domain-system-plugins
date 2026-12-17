<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Contracts;

/**
 * Contrato de persistência das configurações do DomainMedia (DIP / SOLID).
 */
interface MediaConfigStoreInterface
{
    /**
     * @return array{enabled: bool, max_cache_mb: int, ttl_days: int, extra_hosts: list<string>}
     */
    public function load(): array;

    /**
     * @param array<string, mixed> $input
     * @return array{enabled: bool, max_cache_mb: int, ttl_days: int, extra_hosts: list<string>}
     */
    public function save(array $input): array;
}
