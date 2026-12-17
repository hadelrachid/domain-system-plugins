<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Services;

use DomainSystem\Plugins\domain_media\Contracts\MediaUrlIndexInterface;

/**
 * Índice determinístico `hash24 -> url` em disco com flock exclusivo e escrita atômica.
 * Impede o endpoint `/media/cache/{hash}.{ext}` de ser usado como open proxy.
 */
final class MediaUrlIndex implements MediaUrlIndexInterface
{
    public const MAX_ENTRIES = 5000;

    private string $indexPath;
    /** @var array<string, string>|null */
    private ?array $memoryMap = null;

    public function __construct(?string $indexPath = null)
    {
        if ($indexPath !== null && trim($indexPath) !== '') {
            $this->indexPath = $indexPath;
        } else {
            $root = defined('DOMAIN_SYSTEM_ROOT') ? rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') : dirname(__DIR__, 4);
            $this->indexPath = $root . '/storage/cache/domain_media_map.json';
        }
    }

    public function registerUrl(string $url): array
    {
        $cleanUrl = trim($url);
        $hash = substr(hash('sha256', $cleanUrl), 0, 24);
        $ext = $this->detectExtension($cleanUrl);

        // Fast-path em memória: evita lock/escrita se já registrado nesta requisição
        if ($this->memoryMap === null) {
            $this->memoryMap = $this->readMapUnsafe();
        }
        if (isset($this->memoryMap[$hash]) && $this->memoryMap[$hash] === $cleanUrl) {
            return ['hash' => $hash, 'ext' => $ext, 'filename' => $hash . '.' . $ext];
        }

        $this->withLock(function () use ($hash, $cleanUrl): void {
            $map = $this->readMapUnsafe();
            if (isset($map[$hash]) && $map[$hash] === $cleanUrl) {
                $this->memoryMap = $map;
                return;
            }
            $map[$hash] = $cleanUrl;
            if (count($map) > self::MAX_ENTRIES) {
                $map = array_slice($map, -self::MAX_ENTRIES, null, true);
            }
            $this->writeMapAtomic($map);
            $this->memoryMap = $map;
        });

        return ['hash' => $hash, 'ext' => $ext, 'filename' => $hash . '.' . $ext];
    }

    public function resolveHash(string $hash): ?string
    {
        $clean = strtolower(trim($hash));
        if (!preg_match('/^[a-f0-9]{24}$/', $clean)) {
            return null;
        }
        if ($this->memoryMap === null) {
            $this->memoryMap = $this->readMapUnsafe();
        }
        if (isset($this->memoryMap[$clean]) && is_string($this->memoryMap[$clean])) {
            return $this->memoryMap[$clean];
        }

        // Recarrega do disco caso outro processo tenha gravado recentemente
        $map = $this->readMapUnsafe();
        $this->memoryMap = $map;
        return isset($map[$clean]) && is_string($map[$clean]) ? $map[$clean] : null;
    }

    public function countEntries(): int
    {
        return count($this->readMapUnsafe());
    }

    public function clear(): void
    {
        $this->withLock(function (): void {
            $this->writeMapAtomic([]);
            $this->memoryMap = [];
        });
    }

    private function detectExtension(string $url): string
    {
        $path = strtolower((string)(parse_url($url, PHP_URL_PATH) ?? ''));
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return match ($ext) {
            'png'  => 'png',
            'webp' => 'webp',
            'gif'  => 'gif',
            default => 'jpg',
        };
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withLock(callable $callback): mixed
    {
        $dir = dirname($this->indexPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $fp = @fopen($this->indexPath . '.lock', 'c+');
        if ($fp === false) {
            return $callback();
        }
        try {
            @flock($fp, LOCK_EX);
            return $callback();
        } finally {
            @flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /**
     * @return array<string, string>
     */
    private function readMapUnsafe(): array
    {
        if (!is_file($this->indexPath)) {
            return [];
        }
        $raw = @file_get_contents($this->indexPath);
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !is_array($decoded['entries'] ?? null)) {
            return [];
        }
        $out = [];
        foreach ($decoded['entries'] as $k => $v) {
            if (is_string($k) && is_string($v)) {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    /**
     * @param array<string, string> $map
     */
    private function writeMapAtomic(array $map): void
    {
        $payload = json_encode(
            ['schema' => 'domain_media.index.v1', 'entries' => $map],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        if (!is_string($payload)) {
            return;
        }
        $tmp = $this->indexPath . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $payload, LOCK_EX) !== false) {
            if (!@rename($tmp, $this->indexPath)) {
                @unlink($tmp);
                @file_put_contents($this->indexPath, $payload, LOCK_EX);
            }
        }
    }
}
