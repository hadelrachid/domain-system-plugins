<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Services;

use DomainSystem\Plugins\seo\Contracts\AssetCacheManagerInterface;

/**
 * Gerenciador seguro do cache de assets minificados (SRP).
 * Impede Path Traversal e restringe exclusões estritamente a extensões de cache válidas.
 */
class AssetCacheManager implements AssetCacheManagerInterface
{
    private const ALLOWED_EXTENSIONS = ['css', 'js', 'map', 'gz', 'br'];

    private string $cacheDir;

    public function __construct(string $cacheDir)
    {
        $this->cacheDir = rtrim(str_replace('\\', '/', $cacheDir), '/');
    }

    public function getStats(): array
    {
        $realDir = $this->resolveSafeDirectory();
        if ($realDir === null) {
            return [
                'directory'      => $this->cacheDir,
                'exists'         => false,
                'file_count'     => 0,
                'total_bytes'    => 0,
                'formatted_size' => '0 B',
            ];
        }

        $count = 0;
        $bytes = 0;

        foreach ($this->listSafeCacheFiles($realDir) as $filePath) {
            $size = @filesize($filePath);
            if ($size !== false) {
                $count++;
                $bytes += (int)$size;
            }
        }

        return [
            'directory'      => $realDir,
            'exists'         => true,
            'file_count'     => $count,
            'total_bytes'    => $bytes,
            'formatted_size' => self::formatBytes($bytes),
        ];
    }

    public function clearAll(): int
    {
        $realDir = $this->resolveSafeDirectory();
        if ($realDir === null) {
            return 0;
        }

        $deleted = 0;
        foreach ($this->listSafeCacheFiles($realDir) as $filePath) {
            if (@unlink($filePath)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    private function resolveSafeDirectory(): ?string
    {
        if ($this->cacheDir === '' || str_contains($this->cacheDir, "\0")) {
            return null;
        }

        $realDir = realpath($this->cacheDir);
        if ($realDir === false || !is_dir($realDir)) {
            return null;
        }

        return rtrim(str_replace('\\', '/', $realDir), '/');
    }

    /**
     * @return array<int, string>
     */
    private function listSafeCacheFiles(string $realDir): array
    {
        $entries = @scandir($realDir);
        if (!is_array($entries)) {
            return [];
        }

        $prefix = $realDir . '/';
        $files = [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $candidate = $prefix . $entry;
            if (is_link($candidate) || !is_file($candidate)) {
                continue;
            }

            $realFile = realpath($candidate);
            if ($realFile === false) {
                continue;
            }

            $normalizedFile = str_replace('\\', '/', $realFile);
            if (!str_starts_with($normalizedFile, $prefix)) {
                continue;
            }

            $ext = strtolower(pathinfo($normalizedFile, PATHINFO_EXTENSION));
            if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                continue;
            }

            $files[] = $normalizedFile;
        }

        return $files;
    }

    private static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1, ',', '.') . ' KB';
        }
        return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
    }
}
