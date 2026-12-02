<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\marketplace\Contracts;

use DomainSystem\Plugins\marketplace\DTO\MarketplaceItem;

/**
 * Contrato para consumo, cache e cruzamento de catálogo remoto (Plugins ou Temas) com o estado local (SRP).
 */
interface MarketplaceCatalogInterface
{
    /**
     * Lista todos os itens disponíveis no catálogo remoto já enriquecidos com o status local.
     *
     * @return array<int, MarketplaceItem>
     */
    public function listItems(bool $forceRefresh = false): array;

    /**
     * Busca um item específico do catálogo pelo slug.
     */
    public function findBySlug(string $slug, bool $forceRefresh = false): ?MarketplaceItem;

    /**
     * Invalida o cache local do catálogo.
     */
    public function clearCache(): void;
}
