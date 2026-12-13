<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Repositories;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ShipmentRepositoryInterface;
use PDO;
use Throwable;

/**
 * Repositório PDO da Esteira de Rastreios (`domain_drop_shipments`).
 * ANSI SQL compatível com SQLite (local/CI) e MySQL 8+ (Hostinger).
 */
class PdoShipmentRepository implements ShipmentRepositoryInterface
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
                    CREATE TABLE IF NOT EXISTS domain_drop_shipments (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        order_ref VARCHAR(80) NOT NULL UNIQUE,
                        parent_order_ref VARCHAR(80) NOT NULL,
                        customer_email VARCHAR(190) NOT NULL DEFAULT '',
                        seller_name VARCHAR(160) NOT NULL DEFAULT '',
                        product_title VARCHAR(255) NOT NULL DEFAULT '',
                        provider VARCHAR(40) NOT NULL DEFAULT 'aliexpress_cainiao',
                        provider_order_id VARCHAR(120) NOT NULL DEFAULT '',
                        tracking_code VARCHAR(120) NOT NULL DEFAULT '',
                        carrier VARCHAR(80) NOT NULL DEFAULT '',
                        status VARCHAR(32) NOT NULL DEFAULT 'awaiting_code',
                        official_url VARCHAR(500) NOT NULL DEFAULT '',
                        events_json LONGTEXT NULL,
                        last_event_text VARCHAR(500) NOT NULL DEFAULT '',
                        last_event_at DATETIME NULL,
                        last_synced_at DATETIME NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        INDEX idx_dds_parent (parent_order_ref),
                        INDEX idx_dds_email (customer_email),
                        INDEX idx_dds_status (status, last_synced_at),
                        INDEX idx_dds_tracking (tracking_code)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            } else {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS domain_drop_shipments (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        order_ref VARCHAR(80) NOT NULL UNIQUE,
                        parent_order_ref VARCHAR(80) NOT NULL,
                        customer_email VARCHAR(190) NOT NULL DEFAULT '',
                        seller_name VARCHAR(160) NOT NULL DEFAULT '',
                        product_title VARCHAR(255) NOT NULL DEFAULT '',
                        provider VARCHAR(40) NOT NULL DEFAULT 'aliexpress_cainiao',
                        provider_order_id VARCHAR(120) NOT NULL DEFAULT '',
                        tracking_code VARCHAR(120) NOT NULL DEFAULT '',
                        carrier VARCHAR(80) NOT NULL DEFAULT '',
                        status VARCHAR(32) NOT NULL DEFAULT 'awaiting_code',
                        official_url VARCHAR(500) NOT NULL DEFAULT '',
                        events_json TEXT NULL,
                        last_event_text VARCHAR(500) NOT NULL DEFAULT '',
                        last_event_at DATETIME NULL,
                        last_synced_at DATETIME NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    )
                ");
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_dds_parent ON domain_drop_shipments (parent_order_ref)');
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_dds_email ON domain_drop_shipments (customer_email)');
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_dds_status ON domain_drop_shipments (status, last_synced_at)');
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_dds_tracking ON domain_drop_shipments (tracking_code)');
            }

            self::$ensuredConnections[$this->pdo] = true;
        } catch (Throwable $e) {
            error_log('[PdoShipmentRepository] Falha ao garantir tabela domain_drop_shipments: ' . $e->getMessage());
        }
    }

    public function upsertShipment(array $data): int
    {
        $this->ensureTable();
        $orderRef = trim((string)($data['order_ref'] ?? ''));
        $existing = $this->findByOrderRef($orderRef);
        $now = date('Y-m-d H:i:s');
        $eventsJson = isset($data['events']) && is_array($data['events'])
            ? json_encode($data['events'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : null;

        if ($existing !== null) {
            $stmt = $this->pdo->prepare('
                UPDATE domain_drop_shipments
                SET parent_order_ref = ?, customer_email = ?, seller_name = ?, product_title = ?,
                    provider = ?, provider_order_id = ?, tracking_code = ?, carrier = ?,
                    status = ?, official_url = ?, updated_at = ?
                WHERE order_ref = ?
            ');
            $stmt->execute([
                (string)($data['parent_order_ref'] ?? $existing['parent_order_ref']),
                (string)($data['customer_email'] ?? $existing['customer_email']),
                (string)($data['seller_name'] ?? $existing['seller_name']),
                (string)($data['product_title'] ?? $existing['product_title']),
                (string)($data['provider'] ?? $existing['provider']),
                (string)($data['provider_order_id'] !== '' ? $data['provider_order_id'] : $existing['provider_order_id']),
                (string)($data['tracking_code'] !== '' ? $data['tracking_code'] : $existing['tracking_code']),
                (string)($data['carrier'] !== '' ? $data['carrier'] : $existing['carrier']),
                (string)($data['status'] ?? $existing['status']),
                (string)($data['official_url'] !== '' ? $data['official_url'] : $existing['official_url']),
                $now,
                $orderRef,
            ]);
            return (int)$existing['id'];
        }

        $stmt = $this->pdo->prepare('
            INSERT INTO domain_drop_shipments (
                order_ref, parent_order_ref, customer_email, seller_name, product_title,
                provider, provider_order_id, tracking_code, carrier, status,
                official_url, events_json, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([
            $orderRef,
            (string)($data['parent_order_ref'] ?? $orderRef),
            strtolower(trim((string)($data['customer_email'] ?? ''))),
            (string)($data['seller_name'] ?? ''),
            mb_substr((string)($data['product_title'] ?? ''), 0, 255, 'UTF-8'),
            (string)($data['provider'] ?? 'aliexpress_cainiao'),
            (string)($data['provider_order_id'] ?? ''),
            (string)($data['tracking_code'] ?? ''),
            (string)($data['carrier'] ?? ''),
            (string)($data['status'] ?? 'awaiting_code'),
            (string)($data['official_url'] ?? ''),
            $eventsJson ?: '[]',
            $now,
            $now,
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    public function findByOrderRef(string $orderRef): ?array
    {
        $this->ensureTable();
        $stmt = $this->pdo->prepare('SELECT * FROM domain_drop_shipments WHERE order_ref = ? LIMIT 1');
        $stmt->execute([$orderRef]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrateRow($row) : null;
    }

    public function findByParentOrderRef(string $parentOrderRef): array
    {
        $this->ensureTable();
        $stmt = $this->pdo->prepare('
            SELECT * FROM domain_drop_shipments
            WHERE parent_order_ref = ? OR order_ref = ?
            ORDER BY id ASC
        ');
        $stmt->execute([$parentOrderRef, $parentOrderRef]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map([$this, 'hydrateRow'], $rows);
    }

    public function findByCustomerEmail(string $email, int $limit = 50): array
    {
        $clean = strtolower(trim($email));
        if ($clean === '') {
            return [];
        }
        $this->ensureTable();
        $safeLimit = max(1, min(200, $limit));
        $stmt = $this->pdo->prepare('
            SELECT * FROM domain_drop_shipments
            WHERE customer_email = ?
            ORDER BY id DESC
            LIMIT ?
        ');
        $stmt->bindValue(1, $clean, PDO::PARAM_STR);
        $stmt->bindValue(2, $safeLimit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map([$this, 'hydrateRow'], $rows);
    }

    public function findActiveForSync(int $limit = 50): array
    {
        $this->ensureTable();
        $safeLimit = max(1, min(200, $limit));
        $stmt = $this->pdo->prepare("
            SELECT * FROM domain_drop_shipments
            WHERE status NOT IN ('delivered', 'cancelled')
              AND (tracking_code != '' OR provider_order_id != '')
            ORDER BY COALESCE(last_synced_at, '1970-01-01 00:00:00') ASC, id ASC
            LIMIT ?
        ");
        $stmt->bindValue(1, $safeLimit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map([$this, 'hydrateRow'], $rows);
    }

    public function updateTrackingState(string $orderRef, array $state): bool
    {
        $this->ensureTable();
        $existing = $this->findByOrderRef($orderRef);
        if ($existing === null) {
            return false;
        }

        $eventsJson = isset($state['events']) && is_array($state['events'])
            ? json_encode($state['events'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : (string)($existing['events_json'] ?? '[]');

        $stmt = $this->pdo->prepare('
            UPDATE domain_drop_shipments
            SET provider = ?,
                provider_order_id = ?,
                tracking_code = ?,
                carrier = ?,
                status = ?,
                official_url = ?,
                events_json = ?,
                last_event_text = ?,
                last_event_at = ?,
                last_synced_at = ?,
                updated_at = ?
            WHERE order_ref = ?
        ');

        return $stmt->execute([
            (string)($state['provider'] ?? $existing['provider']),
            (string)($state['provider_order_id'] ?? $existing['provider_order_id']),
            (string)($state['tracking_code'] ?? $existing['tracking_code']),
            (string)($state['carrier'] ?? $existing['carrier']),
            (string)($state['status'] ?? $existing['status']),
            (string)($state['official_url'] ?? $existing['official_url']),
            $eventsJson ?: '[]',
            mb_substr((string)($state['last_event_text'] ?? $existing['last_event_text']), 0, 500, 'UTF-8'),
            $state['last_event_at'] ?? $existing['last_event_at'],
            $state['last_synced_at'] ?? $existing['last_synced_at'],
            date('Y-m-d H:i:s'),
            $orderRef,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrateRow(array $row): array
    {
        $row['id'] = (int)($row['id'] ?? 0);
        $decoded = !empty($row['events_json']) && is_string($row['events_json'])
            ? json_decode($row['events_json'], true)
            : null;
        $row['events'] = is_array($decoded) ? $decoded : [];
        return $row;
    }
}
