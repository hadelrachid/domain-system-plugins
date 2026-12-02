<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\marketplace\Contracts;

use DomainSystem\Plugins\marketplace\DTO\MarketplaceItem;

/**
 * Contrato para detecção e ordenação topológica de dependências entre plugins (SRP).
 */
interface DependencyResolverInterface
{
    /**
     * Retorna os slugs de dependências declaradas que ainda não estão instalados localmente.
     *
     * @param array<int, string> $installedSlugs
     * @return array<int, string>
     */
    public function findMissingDependencies(MarketplaceItem $item, array $installedSlugs): array;

    /**
     * Retorna a ordem segura de instalação (dependências primeiro, alvo por último),
     * prevenindo ciclos infinitos.
     *
     * @param array<string, MarketplaceItem> $catalogBySlug
     * @param array<int, string> $installedSlugs
     * @return array<int, string>
     */
    public function resolveInstallOrder(string $slug, array $catalogBySlug, array $installedSlugs): array;
}
