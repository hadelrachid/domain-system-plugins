<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Repositories;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Plugins\seo\Contracts\RedirectRepositoryInterface;
use PDO;
use Throwable;

/**
 * Repositório PDO para regras de redirecionamento 301/302 (ANSI SQL / SQLite / MySQL).
 */
class PdoRedirectRepository implements RedirectRepositoryInterface
{
    private PDO $pdo;
    private bool $ensured = false;

    public function __construct(PDO|DatabaseConnectionInterface $connection)
    {
        $this->pdo = $connection instanceof DatabaseConnectionInterface
            ? $connection->getPdo()
            : $connection;
        $this->ensureTable();
    }

    public function ensureTable(): void
    {
        if ($this->ensured) {
            return;
        }

        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $markerFile = null;
        if ($driver === 'mysql' && PHP_SAPI !== 'cli' && defined('DOMAIN_SYSTEM_ROOT')) {
            $markerFile = rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') . '/temp/schema_seo_redirects_v1.ok';
            if (is_file($markerFile)) {
                $this->ensured = true;
                return;
            }
        }

        if ($driver === 'mysql') {
            $sql = "
                CREATE TABLE IF NOT EXISTS seo_redirects (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    source_path VARCHAR(255) NOT NULL UNIQUE,
                    target_url VARCHAR(1000) NOT NULL,
                    status_code SMALLINT NOT NULL DEFAULT 301,
                    hits INT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL,
                    INDEX idx_seo_redirects_hits (hits)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ";
        } else {
            $sql = "
                CREATE TABLE IF NOT EXISTS seo_redirects (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    source_path TEXT NOT NULL UNIQUE,
                    target_url TEXT NOT NULL,
                    status_code INTEGER NOT NULL DEFAULT 301,
                    hits INTEGER NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )
            ";
        }

        try {
            $this->pdo->exec($sql);
            if ($driver === 'sqlite') {
                $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_seo_redirects_hits ON seo_redirects(hits)");
            }
            $this->ensured = true;
            if ($markerFile !== null) {
                $dir = dirname($markerFile);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0775, true);
                }
                @file_put_contents($markerFile, 'ok');
            }
        } catch (Throwable $e) {
            // Silencia falha se já existir
        }
    }

    public function findBySourcePath(string $sourcePath): ?array
    {
        $this->ensureTable();
        $stmt = $this->pdo->prepare("SELECT * FROM seo_redirects WHERE source_path = :source_path LIMIT 1");
        $stmt->execute([':source_path' => $sourcePath]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function save(string $sourcePath, string $targetUrl, int $statusCode = 301): bool
    {
        $this->ensureTable();
        $code = in_array($statusCode, [301, 302], true) ? $statusCode : 301;
        $now = date('Y-m-d H:i:s');

        $existing = $this->findBySourcePath($sourcePath);
        if ($existing !== null) {
            $stmt = $this->pdo->prepare("
                UPDATE seo_redirects
                SET target_url = :target_url, status_code = :status_code, updated_at = :updated_at
                WHERE id = :id
            ");
            return $stmt->execute([
                ':target_url'  => $targetUrl,
                ':status_code' => $code,
                ':updated_at'  => $now,
                ':id'          => $existing['id'],
            ]);
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO seo_redirects (source_path, target_url, status_code, hits, created_at, updated_at)
            VALUES (:source_path, :target_url, :status_code, 0, :created_at, :updated_at)
        ");

        return $stmt->execute([
            ':source_path' => $sourcePath,
            ':target_url'  => $targetUrl,
            ':status_code' => $code,
            ':created_at'  => $now,
            ':updated_at'  => $now,
        ]);
    }

    public function delete(int $id): bool
    {
        $this->ensureTable();
        $stmt = $this->pdo->prepare("DELETE FROM seo_redirects WHERE id = :id");
        return $stmt->execute([':id' => $id]) && $stmt->rowCount() > 0;
    }

    public function recordHit(int $id): void
    {
        $this->ensureTable();
        $stmt = $this->pdo->prepare("UPDATE seo_redirects SET hits = hits + 1, updated_at = :updated_at WHERE id = :id");
        $stmt->execute([
            ':updated_at' => date('Y-m-d H:i:s'),
            ':id'         => $id,
        ]);
    }

    public function listAll(int $limit = 200): array
    {
        $this->ensureTable();
        $lim = max(1, min(500, $limit));
        $stmt = $this->pdo->query("SELECT * FROM seo_redirects ORDER BY hits DESC, updated_at DESC, id DESC LIMIT {$lim}");
        $rows = $stmt !== false ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

        return array_map([$this, 'hydrate'], $rows);
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, source_path: string, target_url: string, status_code: int, hits: int, created_at: string, updated_at: string}
     */
    private function hydrate(array $row): array
    {
        return [
            'id'          => (int)($row['id'] ?? 0),
            'source_path' => (string)($row['source_path'] ?? ''),
            'target_url'  => (string)($row['target_url'] ?? ''),
            'status_code' => (int)($row['status_code'] ?? 301),
            'hits'        => (int)($row['hits'] ?? 0),
            'created_at'  => (string)($row['created_at'] ?? ''),
            'updated_at'  => (string)($row['updated_at'] ?? ''),
        ];
    }
}
