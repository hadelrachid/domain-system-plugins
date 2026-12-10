<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\store_customizer\Contracts;

use DomainSystem\Plugins\store_customizer\DTO\StoreBrandConfigDto;

/**
 * Contrato de persistência da identidade visual White-Label da loja (DIP).
 */
interface StoreBrandRepositoryInterface
{
    public function load(): StoreBrandConfigDto;

    public function save(StoreBrandConfigDto $config): void;
}
