<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_manual\Services;

/**
 * Descobre todos os plugins instalados no DomainSystem lendo apenas seus manifestos `plugin.json`
 * (referência leve — zero acoplamento com código interno de outros plugins).
 */
final class InstalledPluginsCatalogService
{
    private string $rootDir;

    public function __construct(?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?? (defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4)), '/\\');
    }

    /**
     * @return array<string, array{slug: string, manual_slug: string, title: string, version: string, description: string, icon: string, is_active: bool, admin_url: string}>
     */
    public function listInstalledPlugins(): array
    {
        $pluginsDir = $this->rootDir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Plugins';
        $configFile = $this->rootDir . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'plugins.json';

        $activeMap = [];
        if (is_file($configFile)) {
            $decoded = json_decode((string)file_get_contents($configFile), true);
            if (is_array($decoded)) {
                $activeMap = $decoded;
            }
        }

        if (!is_dir($pluginsDir)) {
            return [];
        }

        $knownAdminUrls = [
            'store_customizer' => '/admin/store-customizer',
            'domain_mail'      => '/admin/mail',
            'domain_drop'      => '/admin/dropship',
            'domain_blog'      => '/admin/blog',
            'commerce'         => '/admin/commerce',
            'seo'              => '/admin/seo',
            'academy'          => '/admin/academy',
            'multilang'        => '/admin/multilang',
            'domain_media'     => '/admin/media',
            'domain_mcp'       => '/admin/mcp',
            'domain_manual'    => '/admin/manuals',
            'marketplace'      => '/admin/marketplace',
            'analytics'        => '/admin/analytics',
            'cookie_consent'   => '/admin/cookies',
            'pages'            => '/admin/pages',
            'settings'         => '/admin/settings',
        ];

        $knownIcons = [
            'store_customizer' => '🎨',
            'domain_mail'      => '📧',
            'domain_drop'      => '📦',
            'domain_blog'      => '✍️',
            'commerce'         => '💳',
            'seo'              => '🔍',
            'academy'          => '🎓',
            'multilang'        => '🌍',
            'domain_media'     => '🖼️',
            'domain_mcp'       => '🤖',
            'domain_manual'    => '📖',
            'marketplace'      => '🛍️',
            'analytics'        => '📊',
            'cookie_consent'   => '🍪',
            'flextheme'        => '🧩',
            'pages'            => '📄',
            'settings'         => '⚙️',
        ];

        $dirs = glob($pluginsDir . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [];
        $result = [];

        foreach ($dirs as $dir) {
            $slug = basename($dir);
            $manifestPath = $dir . DIRECTORY_SEPARATOR . 'plugin.json';
            $meta = [];
            if (is_file($manifestPath)) {
                $parsed = json_decode((string)file_get_contents($manifestPath), true);
                if (is_array($parsed)) {
                    $meta = $parsed;
                }
            }

            $title = trim((string)($meta['title'] ?? $meta['name'] ?? ucwords(str_replace('_', ' ', $slug))));
            $version = trim((string)($meta['version'] ?? '1.0.0'));
            $description = trim((string)($meta['description'] ?? ''));
            $manualSlug = trim((string)($meta['manual_slug'] ?? $slug));
            $icon = trim((string)($meta['manual_icon'] ?? ($knownIcons[$slug] ?? '🔌')));
            $adminUrl = trim((string)($meta['admin_url'] ?? ($knownAdminUrls[$slug] ?? '')));
            if ($adminUrl !== '' && !str_starts_with($adminUrl, '/admin/')) {
                $adminUrl = '';
            }

            $isActive = (bool)($activeMap[$slug] ?? false);

            $result[$slug] = [
                'slug'        => $slug,
                'manual_slug' => $manualSlug !== '' ? $manualSlug : $slug,
                'title'       => $title,
                'version'     => $version,
                'description' => $description,
                'icon'        => $icon,
                'is_active'   => $isActive,
                'admin_url'   => $adminUrl,
            ];
        }

        uasort($result, static fn (array $a, array $b): int => strcasecmp($a['title'], $b['title']));
        return $result;
    }
}
