<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Repositories;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Plugins\commerce\Contracts\CartEventRepositoryInterface;
use PDO;
use Throwable;

/**
 * Repositório PDO do histórico comportamental do Carrinho (`commerce_cart_events`).
 * Compatível com SQLite (local/CI) e MySQL 8+ (Hostinger).
 */
class PdoCartEventRepository implements CartEventRepositoryInterface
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

        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        try {
            if ($driver === 'mysql') {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS commerce_cart_events (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        cart_id VARCHAR(64) NOT NULL,
                        user_id INT NULL,
                        session_key VARCHAR(128) NULL,
                        event_type VARCHAR(40) NOT NULL,
                        item_type VARCHAR(32) NOT NULL DEFAULT '',
                        item_id INT NULL,
                        sku VARCHAR(100) NOT NULL DEFAULT '',
                        title VARCHAR(255) NOT NULL DEFAULT '',
                        quantity INT NOT NULL DEFAULT 0,
                        unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                        metadata_json LONGTEXT NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_cce_cart (cart_id, created_at),
                        INDEX idx_cce_user (user_id, created_at),
                        INDEX idx_cce_session (session_key, created_at),
                        INDEX idx_cce_event (event_type, created_at)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            } else {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS commerce_cart_events (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        cart_id VARCHAR(64) NOT NULL,
                        user_id INTEGER NULL,
                        session_key VARCHAR(128) NULL,
                        event_type VARCHAR(40) NOT NULL,
                        item_type VARCHAR(32) NOT NULL DEFAULT '',
                        item_id INTEGER NULL,
                        sku VARCHAR(100) NOT NULL DEFAULT '',
                        title VARCHAR(255) NOT NULL DEFAULT '',
                        quantity INTEGER NOT NULL DEFAULT 0,
                        unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                        metadata_json TEXT NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    )
                ");
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_cce_cart ON commerce_cart_events (cart_id, created_at)');
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_cce_user ON commerce_cart_events (user_id, created_at)');
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_cce_session ON commerce_cart_events (session_key, created_at)');
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_cce_event ON commerce_cart_events (event_type, created_at)');
            }

            self::$ensuredConnections[$this->pdo] = true;
        } catch (Throwable $e) {
            error_log('[PdoCartEventRepository] Falha ao garantir tabela commerce_cart_events: ' . $e->getMessage());
        }
    }

    public function recordEvent(array $event): int
    {
        $this->ensureTable();

        $metaJson = null;
        if (isset($event['metadata']) && is_array($event['metadata']) && $event['metadata'] !== []) {
            $encoded = json_encode($event['metadata'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($encoded !== false) {
                $metaJson = $encoded;
            }
        }

        $stmt = $this->pdo->prepare('
            INSERT INTO commerce_cart_events (
                cart_id, user_id, session_key, event_type, item_type, item_id, sku, title, quantity, unit_price, metadata_json, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');

        $stmt->execute([
            (string)($event['cart_id'] ?? ''),
            isset($event['user_id']) && (int)$event['user_id'] > 0 ? (int)$event['user_id'] : null,
            isset($event['session_key']) && (string)$event['session_key'] !== '' ? (string)$event['session_key'] : null,
            (string)($event['event_type'] ?? 'unknown'),
            (string)($event['item_type'] ?? ''),
            isset($event['item_id']) && (int)$event['item_id'] > 0 ? (int)$event['item_id'] : null,
            (string)($event['sku'] ?? ''),
            mb_substr((string)($event['title'] ?? ''), 0, 255, 'UTF-8'),
            (int)($event['quantity'] ?? 0),
            round((float)($event['unit_price'] ?? 0.0), 2),
            $metaJson,
            (string)($event['created_at'] ?? date('Y-m-d H:i:s')),
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    public function findByCartId(string $cartId, int $limit = 50): array
    {
        $this->ensureTable();
        $safeLimit = max(1, min(200, $limit));
        $stmt = $this->pdo->prepare('
            SELECT * FROM commerce_cart_events
            WHERE cart_id = ?
            ORDER BY id DESC
            LIMIT ?
        ');
        $stmt->bindValue(1, $cartId, PDO::PARAM_STR);
        $stmt->bindValue(2, $safeLimit, PDO::PARAM_INT);
        $stmt->execute();

        return $this->hydrateRows($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    public function findByUserId(int $userId, int $limit = 100): array
    {
        if ($userId <= 0) {
            return [];
        }
        $this->ensureTable();
        $safeLimit = max(1, min(300, $limit));
        $stmt = $this->pdo->prepare('
            SELECT * FROM commerce_cart_events
            WHERE user_id = ?
            ORDER BY id DESC
            LIMIT ?
        ');
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $safeLimit, PDO::PARAM_INT);
        $stmt->execute();

        return $this->hydrateRows($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    public function findRecentBySession(string $sessionKey, int $limit = 50): array
    {
        if (trim($sessionKey) === '') {
            return [];
        }
        $this->ensureTable();
        $safeLimit = max(1, min(200, $limit));
        $stmt = $this->pdo->prepare('
            SELECT * FROM commerce_cart_events
            WHERE session_key = ?
            ORDER BY id DESC
            LIMIT ?
        ');
        $stmt->bindValue(1, $sessionKey, PDO::PARAM_STR);
        $stmt->bindValue(2, $safeLimit, PDO::PARAM_INT);
        $stmt->execute();

        return $this->hydrateRows($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function hydrateRows(array $rows): array
    {
        foreach ($rows as &$row) {
            $row['id'] = (int)($row['id'] ?? 0);
            $row['user_id'] = isset($row['user_id']) && $row['user_id'] !== null ? (int)$row['user_id'] : null;
            $row['item_id'] = isset($row['item_id']) && $row['item_id'] !== null ? (int)$row['item_id'] : null;
            $row['quantity'] = (int)($row['quantity'] ?? 0);
            $row['unit_price'] = round((float)($row['unit_price'] ?? 0.0), 2);
            $decoded = !empty($row['metadata_json']) && is_string($row['metadata_json'])
                ? json_decode($row['metadata_json'], true)
                : null;
            $row['metadata'] = is_array($decoded) ? $decoded : [];
        }
        unset($row);

        return $rows;
    }
}
