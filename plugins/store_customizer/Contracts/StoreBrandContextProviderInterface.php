<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\store_customizer\Contracts;

use DomainSystem\Plugins\store_customizer\DTO\StoreBrandConfigDto;

/**
 * Contrato provedor de contexto de marca para o motor FlexTheme e temas White-Label (DIP).
 */
interface StoreBrandContextProviderInterface
{
    public function getBrandConfig(): StoreBrandConfigDto;

    /**
     * Constrói o payload pronto para consumo nos templates do tema (incluindo URLs resolvidas).
     *
     * @return array<string, mixed>
     */
    public function buildThemePayload(string $baseUrl = ''): array;
}
