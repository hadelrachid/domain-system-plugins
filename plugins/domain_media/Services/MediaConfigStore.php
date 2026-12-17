<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Services;

use DomainSystem\Plugins\domain_media\Contracts\MediaConfigStoreInterface;

/**
 * Armazenamento leve de configurações do DomainMedia (`config/plugins/domain_media.json`).
 */
final class MediaConfigStore implements MediaConfigStoreInterface
{
    public const DEFAULT_MAX_CACHE_MB = 80;
    public const DEFAULT_TTL_DAYS = 30;

    private string $configPath;

    public function __construct(?string $configPath = null)
    {
        if ($configPath !== null && trim($configPath) !== '') {
            $this->configPath = $configPath;
        } else {
            $root = defined('DOMAIN_SYSTEM_ROOT') ? rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') : dirname(__DIR__, 4);
            $this->configPath = $root . '/config/plugins/domain_media.json';
        }
    }

    /**
     * @return array{enabled: bool, max_cache_mb: int, ttl_days: int, extra_hosts: list<string>}
     */
    public function load(): array
    {
        $defaults = [
            'enabled'      => true,
            'max_cache_mb' => self::DEFAULT_MAX_CACHE_MB,
            'ttl_days'     => self::DEFAULT_TTL_DAYS,
            'extra_hosts'  => [],
        ];

        if (!is_file($this->configPath)) {
            return $defaults;
        }

        $raw = @file_get_contents($this->configPath);
        if (!is_string($raw) || trim($raw) === '') {
            return $defaults;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        $extraHosts = [];
        foreach ((array)($decoded['extra_hosts'] ?? []) as $h) {
            $clean = strtolower(trim((string)$h));
            if ($clean !== '' && preg_match('/^[a-z0-9.-]+$/', $clean) && !in_array($clean, $extraHosts, true)) {
                $extraHosts[] = $clean;
            }
        }

        return [
            'enabled'      => !array_key_exists('enabled', $decoded) || (bool)$decoded['enabled'],
            'max_cache_mb' => max(20, min(500, (int)($decoded['max_cache_mb'] ?? self::DEFAULT_MAX_CACHE_MB))),
            'ttl_days'     => max(1, min(180, (int)($decoded['ttl_days'] ?? self::DEFAULT_TTL_DAYS))),
            'extra_hosts'  => $extraHosts,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{enabled: bool, max_cache_mb: int, ttl_days: int, extra_hosts: list<string>}
     */
    public function save(array $input): array
    {
        $extraHosts = [];
        $rawHosts = $input['extra_hosts'] ?? [];
        if (is_string($rawHosts)) {
            $rawHosts = preg_split('/[\r\n,;]+/', $rawHosts) ?: [];
        }
        foreach ((array)$rawHosts as $h) {
            $clean = strtolower(trim((string)$h));
            $clean = preg_replace('#^https?://#i', '', $clean) ?? $clean;
            $clean = explode('/', $clean)[0];
            if ($clean !== '' && preg_match('/^[a-z0-9.-]+$/', $clean) && !in_array($clean, $extraHosts, true)) {
                $extraHosts[] = $clean;
            }
        }

        $config = [
            'enabled'      => !empty($input['enabled']),
            'max_cache_mb' => max(20, min(500, (int)($input['max_cache_mb'] ?? self::DEFAULT_MAX_CACHE_MB))),
            'ttl_days'     => max(1, min(180, (int)($input['ttl_days'] ?? self::DEFAULT_TTL_DAYS))),
            'extra_hosts'  => $extraHosts,
        ];

        $dir = dirname($this->configPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $payload = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($payload)) {
            $tmp = $this->configPath . '.tmp.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, $payload . "\n", LOCK_EX) !== false) {
                @chmod($tmp, 0600);
                if (!@rename($tmp, $this->configPath)) {
                    @unlink($tmp);
                    @file_put_contents($this->configPath, $payload . "\n", LOCK_EX);
                    @chmod($this->configPath, 0600);
                }
            }
        }

        return $config;
    }
}
