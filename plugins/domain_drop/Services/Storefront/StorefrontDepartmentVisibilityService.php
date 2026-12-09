<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services\Storefront;

use DomainSystem\Plugins\domain_drop\Contracts\CategoryRegistryInterface;
use DomainSystem\Plugins\domain_drop\DTO\DepartmentDto;
use DomainSystem\Plugins\domain_drop\Services\AtomicConfigStorage;
use DomainSystem\Plugins\domain_drop\Services\CategoryTaxonomyService;

/**
 * Gerencia quais departamentos/categorias estão habilitados na vitrine (menus, gaveta, rodapé e catálogo).
 *
 * Se nenhuma restrição estiver salva em `config/plugins/domain_drop.json`, todos os departamentos
 * permanecem habilitados por padrão (compatibilidade retroativa total).
 */
final class StorefrontDepartmentVisibilityService
{
    private CategoryRegistryInterface $registry;
    private string $configFile;

    public function __construct(
        ?CategoryRegistryInterface $registry = null,
        ?string $configFile = null
    ) {
        $this->registry = $registry ?? new CategoryTaxonomyService();
        $this->configFile = $configFile ?? (dirname(__DIR__, 5) . '/config/plugins/domain_drop.json');
    }

    /**
     * Retorna todos os departamentos oficiais em ordem amigável para a vitrine.
     *
     * @return array<string, DepartmentDto>
     */
    public function getAllDepartments(): array
    {
        $all = $this->registry->getAllDepartments();
        $preferredOrder = [
            'tech',
            'smartwatch',
            'home',
            'tools',
            'beauty',
            'pets',
            'auto',
            'fashion',
            'fitness',
            'lingerie',
            'mobile_tv',
        ];

        $ordered = [];
        foreach ($preferredOrder as $code) {
            if (isset($all[$code])) {
                $ordered[$code] = $all[$code];
            }
        }
        foreach ($all as $code => $dto) {
            if (!isset($ordered[$code])) {
                $ordered[$code] = $dto;
            }
        }

        return $ordered;
    }

    /**
     * Retorna os códigos dos departamentos habilitados.
     * Se `enabled_departments` não estiver configurado ou estiver vazio, retorna todos.
     *
     * @param array<string, mixed>|null $configOverride
     * @return array<int, string>
     */
    public function getEnabledDepartmentCodes(?array $configOverride = null): array
    {
        $all = $this->getAllDepartments();
        $allCodes = array_keys($all);
        $config = $configOverride ?? $this->loadConfig();

        if (!isset($config['enabled_departments']) || !is_array($config['enabled_departments'])) {
            return $allCodes;
        }

        $valid = [];
        foreach ($config['enabled_departments'] as $rawCode) {
            $code = strtolower(trim((string)$rawCode));
            if ($code !== '' && isset($all[$code]) && !in_array($code, $valid, true)) {
                $valid[] = $code;
            }
        }

        return $valid !== [] ? $valid : $allCodes;
    }

    /**
     * Retorna a lista de departamentos visíveis formatados para os menus do tema (header, gaveta, rodapé).
     *
     * @param array<string, mixed>|null $configOverride
     * @return array<int, array{code: string, name: string, icon: string}>
     */
    public function getVisibleDepartments(?array $configOverride = null): array
    {
        $all = $this->getAllDepartments();
        $enabledCodes = $this->getEnabledDepartmentCodes($configOverride);

        $visible = [];
        foreach ($enabledCodes as $code) {
            if (!isset($all[$code])) {
                continue;
            }
            $dto = $all[$code];
            $visible[] = [
                'code' => $dto->code,
                'name' => $dto->name,
                'icon' => $dto->icon,
            ];
        }

        return $visible;
    }

    /**
     * Retorna os nomes canônicos das categorias habilitadas.
     *
     * @param array<string, mixed>|null $configOverride
     * @return array<int, string>
     */
    public function getEnabledCategoryNames(?array $configOverride = null): array
    {
        return array_values(array_map(
            static fn(array $d): string => $d['name'],
            $this->getVisibleDepartments($configOverride)
        ));
    }

    /**
     * Indica se o catálogo da Home e de /loja também deve filtrar produtos pelas categorias habilitadas.
     *
     * @param array<string, mixed>|null $configOverride
     */
    public function shouldFilterCatalogProducts(?array $configOverride = null): bool
    {
        $config = $configOverride ?? $this->loadConfig();
        return !empty($config['filter_catalog_by_enabled_departments']);
    }

    /**
     * Verifica se a categoria de um produto pertence a um dos departamentos habilitados.
     *
     * @param array<string, mixed>|null $configOverride
     */
    public function isProductCategoryAllowed(string $category, ?array $configOverride = null): bool
    {
        $all = $this->getAllDepartments();
        $enabledCodes = $this->getEnabledDepartmentCodes($configOverride);

        if (count($enabledCodes) >= count($all)) {
            return true;
        }

        $taxonomy = $this->registry instanceof CategoryTaxonomyService
            ? $this->registry
            : new CategoryTaxonomyService();

        $normalized = $taxonomy->normalizeCategory($category);
        foreach ($enabledCodes as $code) {
            if (isset($all[$code]) && strcasecmp($all[$code]->name, $normalized) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadConfig(): array
    {
        if (!is_file($this->configFile)) {
            return [];
        }
        return AtomicConfigStorage::read($this->configFile);
    }
}
