<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

/**
 * Lista de Bloqueio de Produtos Excluídos pelo Lojista (SRP / Atomic Flock).
 *
 * Impede o loop de re-importação automática: sempre que um produto fora do ar ou indesejado
 * é excluído (manual, em lote ou via Sentinela), seu `aliexpress_id` é gravado aqui para que
 * a mineração automática pule definitivamente esse item.
 */
final class DeletedProductBlocklist
{
    private string $storagePath;

    public function __construct(?string $storagePath = null)
    {
        if ($storagePath !== null && trim($storagePath) !== '') {
            $this->storagePath = $storagePath;
        } else {
            $root = defined('DOMAIN_SYSTEM_ROOT') ? rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') : dirname(__DIR__, 4);
            $this->storagePath = $root . '/storage/cache/domain_drop_deleted_ids.json';
        }
    }

    public function block(string $aliexpressId): void
    {
        $this->blockMany([$aliexpressId]);
    }

    /**
     * @param array<int, string> $aliexpressIds
     */
    public function blockMany(array $aliexpressIds): void
    {
        $cleanIds = [];
        foreach ($aliexpressIds as $id) {
            $clean = trim((string)$id);
            if ($clean !== '' && !str_starts_with(strtoupper($clean), 'OWN_')) {
                $cleanIds[$clean] = true;
            }
        }
        if ($cleanIds === []) {
            return;
        }

        $this->withLockedState(static function (array &$state) use ($cleanIds): void {
            $now = time();
            foreach (array_keys($cleanIds) as $cid) {
                $state[$cid] = $now;
            }
            if (count($state) > 5000) {
                asort($state);
                $state = array_slice($state, -5000, null, true);
            }
        });
    }

    public function unblock(string $aliexpressId): void
    {
        $clean = trim($aliexpressId);
        if ($clean === '') {
            return;
        }

        $this->withLockedState(static function (array &$state) use ($clean): void {
            unset($state[$clean]);
        });
    }

    public function isBlocked(string $aliexpressId): bool
    {
        $clean = trim($aliexpressId);
        if ($clean === '' || !is_file($this->storagePath)) {
            return false;
        }
        $decoded = @json_decode((string)@file_get_contents($this->storagePath), true);
        return is_array($decoded) && isset($decoded[$clean]);
    }

    public function count(): int
    {
        if (!is_file($this->storagePath)) {
            return 0;
        }
        $decoded = @json_decode((string)@file_get_contents($this->storagePath), true);
        return is_array($decoded) ? count($decoded) : 0;
    }

    /**
     * @param callable(array<string, int>&): void $callback
     */
    private function withLockedState(callable $callback): void
    {
        $dir = dirname($this->storagePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $fp = @fopen($this->storagePath . '.lock', 'c+');
        if ($fp !== false) {
            @flock($fp, LOCK_EX);
        }

        try {
            $state = [];
            if (is_file($this->storagePath)) {
                $decoded = @json_decode((string)@file_get_contents($this->storagePath), true);
                if (is_array($decoded)) {
                    $state = $decoded;
                }
            }

            $callback($state);

            $encoded = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (is_string($encoded)) {
                $tmp = $this->storagePath . '.tmp.' . bin2hex(random_bytes(4));
                if (@file_put_contents($tmp, $encoded, LOCK_EX) !== false) {
                    if (!@rename($tmp, $this->storagePath)) {
                        @unlink($tmp);
                        @file_put_contents($this->storagePath, $encoded, LOCK_EX);
                    }
                }
            }
        } finally {
            if ($fp !== false) {
                @flock($fp, LOCK_UN);
                fclose($fp);
            }
        }
    }
}
