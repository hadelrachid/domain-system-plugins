<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\marketplace\Services;

use DomainSystem\Plugins\marketplace\Contracts\DependencyResolverInterface;
use DomainSystem\Plugins\marketplace\DTO\MarketplaceItem;

/**
 * Resolvedor de dependências entre plugins com ordenação topológica e proteção contra ciclos (SRP).
 */
class PluginDependencyResolver implements DependencyResolverInterface
{
    public function findMissingDependencies(MarketplaceItem $item, array $installedSlugs): array
    {
        $installedMap = array_flip($installedSlugs);
        $missing = [];

        foreach ($item->dependencies as $dep) {
            $clean = trim($dep);
            if ($clean !== '' && !isset($installedMap[$clean])) {
                $missing[] = $clean;
            }
        }

        return array_values(array_unique($missing));
    }

    public function resolveInstallOrder(string $slug, array $catalogBySlug, array $installedSlugs): array
    {
        $installedMap = array_flip($installedSlugs);
        $visiting = [];
        $visited = [];
        $order = [];

        $dfs = function (string $current) use (&$dfs, &$visiting, &$visited, &$order, $catalogBySlug, $installedMap): void {
            if (isset($visited[$current]) || isset($visiting[$current])) {
                return;
            }

            $visiting[$current] = true;

            if (isset($catalogBySlug[$current])) {
                foreach ($catalogBySlug[$current]->dependencies as $dep) {
                    $cleanDep = trim($dep);
                    if ($cleanDep === '' || isset($installedMap[$cleanDep])) {
                        continue;
                    }
                    if (isset($catalogBySlug[$cleanDep])) {
                        $dfs($cleanDep);
                    }
                }
            }

            unset($visiting[$current]);
            $visited[$current] = true;
            $order[] = $current;
        };

        if (isset($catalogBySlug[$slug])) {
            $dfs($slug);
        }

        return $order;
    }
}
