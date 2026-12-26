<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Repositories;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaAssetRepositoryInterface;
use DomainSystem\Plugins\domain_media\DTO\MediaAssetDto;
use PDO;

/**
 * Repositório PDO da tabela `domain_media_assets` (ANSI SQL compatível com MySQL e SQLite).
 * Mantém caminhos relativos de armazenamento permanente deduplicados por `source_hash`.
 */
final class PdoMediaAssetRepository implements MediaAssetRepositoryInterface
{
    private PDO $pdo;
    /** @var \WeakMap<PDO, bool>|null */
    private static ?\WeakMap $ensuredConnections = null;

    public function __construct(DatabaseConnectionInterface|PDO $connection, bool $autoEnsureSchema = true)
    {
        $this->pdo = $connection instanceof DatabaseConnectionInterface
            ? $connection->getPdo()
            : $connection;

        if ($autoEnsureSchema) {
            $this->ensureTable();
        }
    }

    public function ensureTable(): void
    {
        if (self::$ensuredConnections === null) {
            self::$ensuredConnections = new \WeakMap();
        }
        if (isset(self::$ensuredConnections[$this->pdo])) {
            return;
        }

        $driver = strtolower((string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $this->pdo->exec(<<<'SQL'
                CREATE TABLE IF NOT EXISTS domain_media_assets (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    source_hash VARCHAR(32) NOT NULL UNIQUE,
                    source_url TEXT NOT NULL,
                    product_id VARCHAR(64) NOT NULL DEFAULT '',
                    original_path VARCHAR(255) NULL,
                    gallery_path VARCHAR(255) NULL,
                    thumb_path VARCHAR(255) NULL,
                    mime VARCHAR(64) NOT NULL DEFAULT '',
                    status VARCHAR(32) NOT NULL DEFAULT 'pending',
                    attempts INTEGER NOT NULL DEFAULT 0,
                    last_error TEXT NULL,
                    processed_at DATETIME NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )
            SQL);
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_dma_status_attempts ON domain_media_assets (status, attempts, updated_at)');
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_dma_product_id ON domain_media_assets (product_id)');
            $this->pdo->exec(<<<'SQL'
                CREATE TABLE IF NOT EXISTS domain_media_asset_links (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    source_hash VARCHAR(32) NOT NULL,
                    product_id VARCHAR(64) NOT NULL,
                    created_at DATETIME NOT NULL,
                    UNIQUE (source_hash, product_id)
                )
            SQL);
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_dmal_product_id ON domain_media_asset_links (product_id)');
        } else {
            $this->pdo->exec(<<<'SQL'
                CREATE TABLE IF NOT EXISTS domain_media_assets (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    source_hash VARCHAR(32) NOT NULL,
                    source_url TEXT NOT NULL,
                    product_id VARCHAR(64) NOT NULL DEFAULT '',
                    original_path VARCHAR(255) NULL,
                    gallery_path VARCHAR(255) NULL,
                    thumb_path VARCHAR(255) NULL,
                    mime VARCHAR(64) NOT NULL DEFAULT '',
                    status VARCHAR(32) NOT NULL DEFAULT 'pending',
                    attempts INT NOT NULL DEFAULT 0,
                    last_error TEXT NULL,
                    processed_at DATETIME NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL,
                    UNIQUE KEY uq_dma_source_hash (source_hash),
                    KEY idx_dma_status_attempts (status, attempts, updated_at),
                    KEY idx_dma_product_id (product_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
            $this->pdo->exec(<<<'SQL'
                CREATE TABLE IF NOT EXISTS domain_media_asset_links (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    source_hash VARCHAR(32) NOT NULL,
                    product_id VARCHAR(64) NOT NULL,
                    created_at DATETIME NOT NULL,
                    UNIQUE KEY uq_dmal_hash_product (source_hash, product_id),
                    KEY idx_dmal_product_id (product_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        }

        self::$ensuredConnections[$this->pdo] = true;
    }

    public function findBySourceHash(string $sourceHash): ?MediaAssetDto
    {
        $stmt = $this->pdo->prepare('SELECT * FROM domain_media_assets WHERE source_hash = ? LIMIT 1');
        $stmt->execute([strtolower(trim($sourceHash))]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function upsertPending(string $sourceHash, string $sourceUrl, string $productId = ''): MediaAssetDto
    {
        $cleanHash = strtolower(trim($sourceHash));
        $cleanProductId = mb_substr(trim($productId), 0, 64);
        $now = gmdate('Y-m-d H:i:s');

        $existing = $this->findBySourceHash($cleanHash);
        if ($existing !== null) {
            if ($cleanProductId !== '') {
                $this->linkProduct($cleanHash, $cleanProductId, $now);
            }
            return $existing;
        }

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO domain_media_assets (source_hash, source_url, product_id, status, attempts, created_at, updated_at) VALUES (?, ?, ?, ?, 0, ?, ?)'
            );
            $stmt->execute([$cleanHash, trim($sourceUrl), $cleanProductId, 'pending', $now, $now]);
        } catch (\PDOException) {
            // Corrida concorrente de inserção no mesmo source_hash: lê o registro já inserido
        }

        if ($cleanProductId !== '') {
            $this->linkProduct($cleanHash, $cleanProductId, $now);
        }

        return $this->findBySourceHash($cleanHash) ?? new MediaAssetDto(
            id: 0,
            sourceHash: $cleanHash,
            sourceUrl: trim($sourceUrl),
            productId: trim($productId),
            originalPath: null,
            galleryPath: null,
            thumbPath: null,
            mime: '',
            status: 'pending',
            attempts: 0,
            lastError: null,
            processedAt: null,
            createdAt: $now,
            updatedAt: $now
        );
    }

    public function recoverStaleProcessing(int $staleSeconds = 300): int
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - max(30, $staleSeconds));
        $now = gmdate('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            "UPDATE domain_media_assets SET status = 'pending', updated_at = ? WHERE status = 'processing' AND updated_at <= ?"
        );
        $stmt->execute([$now, $cutoff]);
        return $stmt->rowCount();
    }

    public function claimNextBatch(int $limit = 10, int $maxAttempts = 3): array
    {
        $safeLimit = max(1, min(50, $limit));
        $safeMax = max(1, $maxAttempts);

        $stmt = $this->pdo->prepare(
            "SELECT * FROM domain_media_assets WHERE (status = 'pending' OR (status = 'failed' AND attempts < ?)) ORDER BY id ASC LIMIT {$safeLimit}"
        );
        $stmt->execute([$safeMax]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || $rows === []) {
            return [];
        }

        $now = gmdate('Y-m-d H:i:s');
        $claimed = [];
        $upd = $this->pdo->prepare(
            "UPDATE domain_media_assets SET status = 'processing', updated_at = ? WHERE id = ? AND status IN ('pending', 'failed')"
        );

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $upd->execute([$now, (int)$row['id']]);
            if ($upd->rowCount() > 0) {
                $row['status'] = 'processing';
                $row['updated_at'] = $now;
                $claimed[] = $this->hydrate($row);
            }
        }

        return $claimed;
    }

    public function markReady(
        string $sourceHash,
        string $originalPath,
        string $galleryPath,
        string $thumbPath,
        string $mime
    ): bool {
        $now = gmdate('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            "UPDATE domain_media_assets SET original_path = ?, gallery_path = ?, thumb_path = ?, mime = ?, status = 'ready', last_error = NULL, processed_at = ?, updated_at = ? WHERE source_hash = ?"
        );
        $stmt->execute([$originalPath, $galleryPath, $thumbPath, $mime, $now, $now, strtolower(trim($sourceHash))]);
        return $stmt->rowCount() > 0;
    }

    public function markFailed(string $sourceHash, string $error, bool $sourceExpired = false): bool
    {
        $now = gmdate('Y-m-d H:i:s');
        $status = $sourceExpired ? 'source_expired' : 'failed';
        $cleanErr = mb_substr(trim($error), 0, 500, 'UTF-8');
        $stmt = $this->pdo->prepare(
            "UPDATE domain_media_assets SET status = ?, attempts = attempts + 1, last_error = ?, updated_at = ? WHERE source_hash = ?"
        );
        $stmt->execute([$status, $cleanErr, $now, strtolower(trim($sourceHash))]);
        return $stmt->rowCount() > 0;
    }

    public function getStatusCounts(): array
    {
        $counts = [
            'total'          => 0,
            'ready'          => 0,
            'pending'        => 0,
            'processing'     => 0,
            'failed'         => 0,
            'source_expired' => 0,
        ];

        $stmt = $this->pdo->query('SELECT status, COUNT(*) AS cnt FROM domain_media_assets GROUP BY status');
        if ($stmt !== false) {
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $st = (string)($row['status'] ?? '');
                $cnt = (int)($row['cnt'] ?? 0);
                $counts['total'] += $cnt;
                if (array_key_exists($st, $counts)) {
                    $counts[$st] = $cnt;
                }
            }
        }

        return $counts;
    }

    public function getLinkedProductIds(string $sourceHash): array
    {
        $cleanHash = strtolower(trim($sourceHash));
        if ($cleanHash === '') {
            return [];
        }

        $ids = [];
        $stmt = $this->pdo->prepare('SELECT product_id FROM domain_media_asset_links WHERE source_hash = ? ORDER BY id ASC');
        $stmt->execute([$cleanHash]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $pid) {
            $v = trim((string)$pid);
            if ($v !== '' && !in_array($v, $ids, true)) {
                $ids[] = $v;
            }
        }

        // Compatibilidade retroativa com registros legados anteriores à tabela pivot
        if ($ids === []) {
            $asset = $this->findBySourceHash($cleanHash);
            if ($asset !== null && trim($asset->productId) !== '') {
                $ids[] = trim($asset->productId);
            }
        }

        return $ids;
    }

    /**
     * Lista todos os registros de mídia armazenados para varredura de Garbage Collection.
     *
     * @return list<MediaAssetDto>
     */
    public function listAllAssets(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM domain_media_assets ORDER BY id ASC');
        if ($stmt === false) {
            return [];
        }
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            if (is_array($row)) {
                $out[] = $this->hydrate($row);
            }
        }
        return $out;
    }

    /**
     * Remove em lote os registros de mídia órfãos e seus vínculos de produto.
     *
     * @param list<string> $hashes
     */
    public function deleteBySourceHashes(array $hashes): int
    {
        $clean = array_values(array_unique(array_filter(array_map(
            static fn ($h): string => strtolower(trim((string)$h)),
            $hashes
        ), static fn (string $h): bool => $h !== '')));

        if ($clean === []) {
            return 0;
        }

        $removed = 0;
        foreach (array_chunk($clean, 100) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $delLinks = $this->pdo->prepare("DELETE FROM domain_media_asset_links WHERE source_hash IN ({$placeholders})");
            $delLinks->execute($chunk);

            $delAssets = $this->pdo->prepare("DELETE FROM domain_media_assets WHERE source_hash IN ({$placeholders})");
            $delAssets->execute($chunk);
            $removed += $delAssets->rowCount();
        }

        return $removed;
    }

    private function linkProduct(string $sourceHash, string $productId, string $now): void
    {
        if ($sourceHash === '' || $productId === '') {
            return;
        }
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO domain_media_asset_links (source_hash, product_id, created_at) VALUES (?, ?, ?)'
            );
            $stmt->execute([$sourceHash, $productId, $now]);
        } catch (\PDOException) {
            // Vínculo (source_hash, product_id) já registrado (idempotente)
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): MediaAssetDto
    {
        return new MediaAssetDto(
            id: (int)($row['id'] ?? 0),
            sourceHash: (string)($row['source_hash'] ?? ''),
            sourceUrl: (string)($row['source_url'] ?? ''),
            productId: (string)($row['product_id'] ?? ''),
            originalPath: isset($row['original_path']) && $row['original_path'] !== '' ? (string)$row['original_path'] : null,
            galleryPath: isset($row['gallery_path']) && $row['gallery_path'] !== '' ? (string)$row['gallery_path'] : null,
            thumbPath: isset($row['thumb_path']) && $row['thumb_path'] !== '' ? (string)$row['thumb_path'] : null,
            mime: (string)($row['mime'] ?? ''),
            status: (string)($row['status'] ?? 'pending'),
            attempts: (int)($row['attempts'] ?? 0),
            lastError: isset($row['last_error']) && $row['last_error'] !== '' ? (string)$row['last_error'] : null,
            processedAt: isset($row['processed_at']) && $row['processed_at'] !== '' ? (string)$row['processed_at'] : null,
            createdAt: (string)($row['created_at'] ?? ''),
            updatedAt: (string)($row['updated_at'] ?? '')
        );
    }
}
