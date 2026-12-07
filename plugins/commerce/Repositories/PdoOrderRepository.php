<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Repositories;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface;
use PDO;
use Throwable;

/**
 * Repositório PDO para persistência de pedidos financeiros (ANSI SQL compatível com SQLite e MySQL).
 */
class PdoOrderRepository implements OrderRepositoryInterface
{
    private PDO $pdo;
    /** @var \WeakMap<PDO, bool>|null */
    private static ?\WeakMap $ensuredConnections = null;
    private bool $autoEnsureSchema;

    public function __construct(DatabaseConnectionInterface|PDO $connection, bool $autoEnsureSchema = true)
    {
        $this->pdo = $connection instanceof DatabaseConnectionInterface
            ? $connection->getPdo()
            : $connection;
        $this->autoEnsureSchema = $autoEnsureSchema;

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

        $sql = "
            CREATE TABLE IF NOT EXISTS commerce_orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                item_type VARCHAR(32) NOT NULL DEFAULT 'course',
                item_id INTEGER NOT NULL,
                total DECIMAL(10,2) NOT NULL,
                status VARCHAR(32) NOT NULL DEFAULT 'pending',
                gateway VARCHAR(32) NOT NULL,
                payment_method VARCHAR(32) NOT NULL,
                order_ref VARCHAR(64) NOT NULL,
                transaction_id VARCHAR(128) NULL,
                metadata_json TEXT NULL,
                fulfillment_status VARCHAR(20) NOT NULL DEFAULT 'pending',
                fulfillment_attempts INTEGER NOT NULL DEFAULT 0,
                fulfillment_error VARCHAR(500) NULL,
                fulfillment_locked_until DATETIME NULL,
                fulfillment_next_attempt_at DATETIME NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ";

        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'mysql') {
            $sql = "
                CREATE TABLE IF NOT EXISTS commerce_orders (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    item_type VARCHAR(32) NOT NULL DEFAULT 'course',
                    item_id INT NOT NULL,
                    total DECIMAL(10,2) NOT NULL,
                    status VARCHAR(32) NOT NULL DEFAULT 'pending',
                    gateway VARCHAR(32) NOT NULL,
                    payment_method VARCHAR(32) NOT NULL,
                    order_ref VARCHAR(64) NOT NULL UNIQUE,
                    transaction_id VARCHAR(128) NULL,
                    metadata_json LONGTEXT NULL,
                    fulfillment_status VARCHAR(20) NOT NULL DEFAULT 'pending',
                    fulfillment_attempts INT NOT NULL DEFAULT 0,
                    fulfillment_error VARCHAR(500) NULL,
                    fulfillment_locked_until DATETIME NULL,
                    fulfillment_next_attempt_at DATETIME NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_commerce_user (user_id),
                    INDEX idx_commerce_status (status),
                    INDEX idx_commerce_created (created_at),
                    INDEX idx_commerce_fulfillment (status, fulfillment_status, fulfillment_locked_until)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ";
        }

        try {
            $this->pdo->exec($sql);
            if ($driver === 'sqlite') {
                $this->pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_commerce_order_ref ON commerce_orders(order_ref)");
                $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_commerce_user ON commerce_orders(user_id)");
                $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_commerce_status ON commerce_orders(status)");
                $this->pdo->exec("CREATE INDEX IF NOT EXISTS idx_commerce_created ON commerce_orders(created_at)");
            }
            // Migração idempotente para bases existentes adicionando metadata_json e colunas de fulfillment/lease
            $existingCols = [];
            try {
                if ($driver === 'mysql') {
                    $colStmt = $this->pdo->query('SHOW COLUMNS FROM commerce_orders');
                    $existingCols = $colStmt ? array_column($colStmt->fetchAll(PDO::FETCH_ASSOC), 'Field') : [];
                } else {
                    $colStmt = $this->pdo->query('PRAGMA table_info(commerce_orders)');
                    $existingCols = $colStmt ? array_column($colStmt->fetchAll(PDO::FETCH_ASSOC), 'name') : [];
                }
            } catch (Throwable $e) {
                $existingCols = [];
            }

            $hadFulfillmentStatus = in_array('fulfillment_status', $existingCols, true);

            $alterColumns = [
                'metadata_json'               => $driver === 'mysql' ? 'LONGTEXT NULL' : 'TEXT NULL',
                'fulfillment_status'          => "VARCHAR(20) NOT NULL DEFAULT 'pending'",
                'fulfillment_attempts'        => ($driver === 'mysql' ? 'INT' : 'INTEGER') . ' NOT NULL DEFAULT 0',
                'fulfillment_error'           => 'VARCHAR(500) NULL',
                'fulfillment_locked_until'    => 'DATETIME NULL',
                'fulfillment_next_attempt_at' => 'DATETIME NULL',
            ];
            foreach ($alterColumns as $colName => $colDef) {
                if ($existingCols !== [] && in_array($colName, $existingCols, true)) {
                    continue;
                }
                try {
                    $this->pdo->exec("ALTER TABLE commerce_orders ADD COLUMN {$colName} {$colDef}");
                } catch (Throwable $e) {
                    // Coluna já existe
                }
            }

            // N1: se a tabela já existia sem `fulfillment_status`, marca todo histórico já pago como `done`
            // para evitar que o reconciliador reenvie pedidos antigos.
            if ($existingCols !== [] && !$hadFulfillmentStatus) {
                $this->pdo->exec("UPDATE commerce_orders SET fulfillment_status = 'done' WHERE status = 'paid'");
            }

            // Índice composto para acelerar o reconciliador (status, fulfillment_status, fulfillment_locked_until)
            try {
                if ($driver === 'mysql') {
                    $idxStmt = $this->pdo->query('SHOW INDEX FROM commerce_orders');
                    $existingIdx = $idxStmt ? array_column($idxStmt->fetchAll(PDO::FETCH_ASSOC), 'Key_name') : [];
                    if (!in_array('idx_commerce_fulfillment', $existingIdx, true)) {
                        $this->pdo->exec('ALTER TABLE commerce_orders ADD INDEX idx_commerce_fulfillment (status, fulfillment_status, fulfillment_locked_until)');
                    }
                } else {
                    $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_fulfillment ON commerce_orders (status, fulfillment_status, fulfillment_locked_until)');
                }
            } catch (Throwable $e) {
                // Índice já existe ou banco sem suporte
            }
            // Tabela de linhas de pedido multi-item (commerce_order_items)
            if ($driver === 'mysql') {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS commerce_order_items (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        order_id INT NOT NULL,
                        line_no INT NOT NULL DEFAULT 1,
                        item_type VARCHAR(32) NOT NULL DEFAULT 'course',
                        item_id INT NOT NULL,
                        sku VARCHAR(100) NULL,
                        title VARCHAR(255) NOT NULL DEFAULT '',
                        quantity INT NOT NULL DEFAULT 1,
                        unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                        subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                        currency VARCHAR(8) NOT NULL DEFAULT 'BRL',
                        metadata_json LONGTEXT NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        UNIQUE KEY uq_commerce_order_line (order_id, line_no),
                        INDEX idx_commerce_oi_order (order_id),
                        INDEX idx_commerce_oi_item (item_type, item_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            } else {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS commerce_order_items (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        order_id INTEGER NOT NULL,
                        line_no INTEGER NOT NULL DEFAULT 1,
                        item_type VARCHAR(32) NOT NULL DEFAULT 'course',
                        item_id INTEGER NOT NULL,
                        sku VARCHAR(100) NULL,
                        title VARCHAR(255) NOT NULL DEFAULT '',
                        quantity INTEGER NOT NULL DEFAULT 1,
                        unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                        subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                        currency VARCHAR(8) NOT NULL DEFAULT 'BRL',
                        metadata_json TEXT NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    )
                ");
                $this->pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_commerce_order_line ON commerce_order_items (order_id, line_no)');
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_oi_order ON commerce_order_items (order_id)');
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_oi_item ON commerce_order_items (item_type, item_id)');
            }

            self::$ensuredConnections[$this->pdo] = true;
        } catch (Throwable $e) {
            error_log('[PdoOrderRepository] Falha ao garantir tabela commerce_orders: ' . $e->getMessage());
        }
    }

    public function createOrder(array $data): int
    {
        $this->ensureTable();
        $now = date('Y-m-d H:i:s');
        $orderRef = (string)($data['order_ref'] ?? ('ORD_' . date('YmdHis') . '_' . bin2hex(random_bytes(3))));

        $metadataJson = null;
        if (isset($data['metadata']) && is_array($data['metadata'])) {
            $metadataJson = json_encode($data['metadata'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } elseif (isset($data['metadata_json']) && is_string($data['metadata_json'])) {
            $metadataJson = $data['metadata_json'];
        }

        $ownsTransaction = !$this->pdo->inTransaction();
        if ($ownsTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO commerce_orders (
                    user_id, item_type, item_id, total, status, gateway, payment_method, order_ref, transaction_id, metadata_json, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                (int)($data['user_id'] ?? 0),
                (string)($data['item_type'] ?? 'course'),
                (int)($data['item_id'] ?? 0),
                (float)($data['total'] ?? 0.0),
                (string)($data['status'] ?? 'pending'),
                (string)($data['gateway'] ?? 'mercadopago'),
                (string)($data['payment_method'] ?? 'pix'),
                $orderRef,
                isset($data['transaction_id']) ? (string)$data['transaction_id'] : null,
                $metadataJson,
                $now,
                $now,
            ]);

            $orderId = (int)$this->pdo->lastInsertId();

            if ($orderId > 0 && !empty($data['items']) && is_array($data['items'])) {
                $this->saveOrderItems($orderId, $data['items']);
            }

            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $orderId;
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function saveOrderItems(int $orderId, array $items): void
    {
        if ($orderId <= 0 || $items === []) {
            return;
        }
        $this->ensureTable();
        $now = date('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO commerce_order_items (
                order_id, line_no, item_type, item_id, sku, title, quantity, unit_price, subtotal, currency, metadata_json, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $lineNo = 1;
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $qty = max(1, (int)($item['quantity'] ?? 1));
            $unitPrice = round((float)($item['unit_price'] ?? 0.0), 2);
            $subtotal = isset($item['subtotal'])
                ? round((float)$item['subtotal'], 2)
                : round($unitPrice * $qty, 2);

            $metaJson = null;
            if (isset($item['metadata']) && is_array($item['metadata'])) {
                $metaJson = json_encode($item['metadata'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            } elseif (isset($item['metadata_json']) && is_string($item['metadata_json'])) {
                $metaJson = $item['metadata_json'];
            }

            $stmt->execute([
                $orderId,
                isset($item['line_no']) ? max(1, (int)$item['line_no']) : $lineNo,
                (string)($item['item_type'] ?? 'course'),
                (int)($item['item_id'] ?? 0),
                isset($item['sku']) && $item['sku'] !== '' ? (string)$item['sku'] : null,
                (string)($item['title'] ?? ''),
                $qty,
                $unitPrice,
                $subtotal,
                (string)($item['currency'] ?? 'BRL'),
                $metaJson,
                $now,
            ]);
            $lineNo++;
        }
    }

    public function findOrderItems(int $orderId): array
    {
        if ($orderId <= 0) {
            return [];
        }
        $this->ensureTable();
        $stmt = $this->pdo->prepare('SELECT * FROM commerce_order_items WHERE order_id = ? ORDER BY line_no ASC');
        $stmt->execute([$orderId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($rows as &$row) {
            $row['id'] = (int)($row['id'] ?? 0);
            $row['order_id'] = (int)($row['order_id'] ?? $orderId);
            $row['line_no'] = (int)($row['line_no'] ?? 1);
            $row['item_id'] = (int)($row['item_id'] ?? 0);
            $row['quantity'] = max(1, (int)($row['quantity'] ?? 1));
            $row['unit_price'] = round((float)($row['unit_price'] ?? 0.0), 2);
            $row['subtotal'] = round((float)($row['subtotal'] ?? 0.0), 2);
            $decoded = !empty($row['metadata_json']) && is_string($row['metadata_json'])
                ? json_decode($row['metadata_json'], true)
                : null;
            $row['metadata'] = is_array($decoded) ? $decoded : [];
        }
        unset($row);

        return $rows;
    }

    public function findById(int $orderId): ?array
    {
        $this->ensureTable();
        $stmt = $this->pdo->prepare("SELECT * FROM commerce_orders WHERE id = ? LIMIT 1");
        $stmt->execute([$orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function findByOrderRef(string $orderRef): ?array
    {
        $this->ensureTable();
        $stmt = $this->pdo->prepare("SELECT * FROM commerce_orders WHERE order_ref = ? LIMIT 1");
        $stmt->execute([$orderRef]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function updateStatus(int $orderId, string $status, ?string $transactionId = null): bool
    {
        $this->ensureTable();
        $now = date('Y-m-d H:i:s');

        if ($transactionId !== null) {
            $stmt = $this->pdo->prepare("
                UPDATE commerce_orders 
                SET status = ?, transaction_id = ?, updated_at = ? 
                WHERE id = ?
            ");
            return $stmt->execute([$status, $transactionId, $now, $orderId]);
        }

        $stmt = $this->pdo->prepare("
            UPDATE commerce_orders 
            SET status = ?, updated_at = ? 
            WHERE id = ?
        ");
        return $stmt->execute([$status, $now, $orderId]);
    }

    public function updateMetadata(int $orderId, array $metadataPatch): bool
    {
        if ($orderId <= 0 || $metadataPatch === []) {
            return false;
        }
        $this->ensureTable();
        $row = $this->findById($orderId);
        if ($row === null) {
            return false;
        }

        $current = [];
        if (!empty($row['metadata_json']) && is_string($row['metadata_json'])) {
            $decoded = json_decode($row['metadata_json'], true);
            if (is_array($decoded)) {
                $current = $decoded;
            }
        }

        $merged = array_merge($current, $metadataPatch);
        $json = json_encode($merged, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return false;
        }

        $stmt = $this->pdo->prepare('UPDATE commerce_orders SET metadata_json = ?, updated_at = ? WHERE id = ?');
        return $stmt->execute([$json, date('Y-m-d H:i:s'), $orderId]);
    }

    /**
     * Transição atômica `pending -> paid` (impede corrida entre polling PIX e webhook simultâneo).
     * Retorna true somente se exatamente 1 linha mudou de `pending` para `paid`.
     */
    public function markPaidIfPending(int $orderId, ?string $transactionId = null): bool
    {
        $this->ensureTable();
        $now = date('Y-m-d H:i:s');

        if ($transactionId !== null && $transactionId !== '') {
            $stmt = $this->pdo->prepare("
                UPDATE commerce_orders
                SET status = 'paid', transaction_id = ?, updated_at = ?
                WHERE id = ? AND status = 'pending'
            ");
            return $stmt->execute([$transactionId, $now, $orderId]) && $stmt->rowCount() > 0;
        }

        $stmt = $this->pdo->prepare("
            UPDATE commerce_orders
            SET status = 'paid', updated_at = ?
            WHERE id = ? AND status = 'pending'
        ");
        return $stmt->execute([$now, $orderId]) && $stmt->rowCount() > 0;
    }

    public function setFulfillmentStatus(int $orderId, string $status, ?string $error = null): bool
    {
        $this->ensureTable();
        $allowed = in_array($status, ['pending', 'done', 'failed', 'dead'], true) ? $status : 'failed';
        $cleanError = $error !== null ? mb_substr(trim($error), 0, 500) : null;
        $now = date('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE commerce_orders
            SET fulfillment_status = ?,
                fulfillment_error = ?,
                fulfillment_locked_until = NULL,
                fulfillment_next_attempt_at = NULL,
                updated_at = ?
            WHERE id = ?
        ");

        return $stmt->execute([$allowed, $cleanError, $now, $orderId]);
    }

    public function claimFulfillment(int $orderId, int $leaseSeconds = 120): bool
    {
        $this->ensureTable();
        $safeLease = max(10, $leaseSeconds);
        $nowTs = time();
        $now = date('Y-m-d H:i:s', $nowTs);
        $until = date('Y-m-d H:i:s', $nowTs + $safeLease);

        $stmt = $this->pdo->prepare("
            UPDATE commerce_orders
            SET fulfillment_locked_until = ?
            WHERE id = ?
              AND status = 'paid'
              AND COALESCE(fulfillment_status, 'pending') IN ('pending', 'failed')
              AND (fulfillment_locked_until IS NULL OR fulfillment_locked_until < ?)
        ");
        $stmt->execute([$until, $orderId, $now]);

        return $stmt->rowCount() === 1;
    }

    public function incrementFulfillmentAttempt(
        int $orderId,
        ?string $error = null,
        int $maxAttempts = 10,
        int $backoffSeconds = 0
    ): bool {
        $this->ensureTable();
        $cleanError = $error !== null ? mb_substr(trim($error), 0, 500) : null;
        $safeMax = max(1, $maxAttempts);
        $nowTs = time();
        $now = date('Y-m-d H:i:s', $nowTs);
        $nextAttemptAt = $backoffSeconds > 0
            ? date('Y-m-d H:i:s', $nowTs + $backoffSeconds)
            : null;

        $stmt = $this->pdo->prepare("
            UPDATE commerce_orders
            SET fulfillment_status = CASE
                    WHEN COALESCE(fulfillment_attempts, 0) + 1 >= :max_attempts_status THEN 'dead'
                    ELSE 'failed'
                END,
                fulfillment_attempts = COALESCE(fulfillment_attempts, 0) + 1,
                fulfillment_error = :error,
                fulfillment_locked_until = NULL,
                fulfillment_next_attempt_at = CASE
                    WHEN COALESCE(fulfillment_attempts, 0) + 1 >= :max_attempts_next THEN NULL
                    ELSE :next_attempt_at
                END,
                updated_at = :updated_at
            WHERE id = :id
        ");
        $stmt->bindValue(':max_attempts_status', $safeMax, PDO::PARAM_INT);
        $stmt->bindValue(':max_attempts_next', $safeMax, PDO::PARAM_INT);
        $stmt->bindValue(':error', $cleanError, $cleanError === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':next_attempt_at', $nextAttemptAt, $nextAttemptAt === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':updated_at', $now, PDO::PARAM_STR);
        $stmt->bindValue(':id', $orderId, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function findPaidWithPendingOrFailedFulfillment(
        int $limit = 50,
        int $maxAttempts = 10,
        int $minPendingAgeSeconds = 0,
        bool $respectBackoff = false
    ): array {
        $this->ensureTable();
        $safeLimit = max(1, min(200, $limit));
        $safeMax = max(1, $maxAttempts);
        $nowTs = time();
        $now = date('Y-m-d H:i:s', $nowTs);

        $clauses = [
            "status = 'paid'",
            "COALESCE(fulfillment_status, 'pending') IN ('pending', 'failed')",
            "COALESCE(fulfillment_attempts, 0) < :max_attempts",
            "(fulfillment_locked_until IS NULL OR fulfillment_locked_until < :now_lock)",
        ];

        $cutoff = null;
        if ($minPendingAgeSeconds > 0) {
            $cutoff = date('Y-m-d H:i:s', $nowTs - $minPendingAgeSeconds);
            $clauses[] = "(COALESCE(fulfillment_status, 'pending') <> 'pending' OR updated_at <= :min_pending_cutoff)";
        }

        if ($respectBackoff) {
            $clauses[] = "(fulfillment_next_attempt_at IS NULL OR fulfillment_next_attempt_at <= :now_backoff)";
        }

        $whereSql = implode("\n              AND ", $clauses);
        $stmt = $this->pdo->prepare("
            SELECT * FROM commerce_orders
            WHERE {$whereSql}
            ORDER BY id ASC
            LIMIT {$safeLimit}
        ");
        $stmt->bindValue(':max_attempts', $safeMax, PDO::PARAM_INT);
        $stmt->bindValue(':now_lock', $now, PDO::PARAM_STR);
        if ($cutoff !== null) {
            $stmt->bindValue(':min_pending_cutoff', $cutoff, PDO::PARAM_STR);
        }
        if ($respectBackoff) {
            $stmt->bindValue(':now_backoff', $now, PDO::PARAM_STR);
        }
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function getUserOrders(int $userId): array
    {
        $this->ensureTable();
        $stmt = $this->pdo->prepare("
            SELECT * FROM commerce_orders 
            WHERE user_id = ? 
            ORDER BY id DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function getAllOrders(int $limit = 100, int $offset = 0, ?string $period = null): array
    {
        $this->ensureTable();
        $hasPeriod = ($period !== null && preg_match('/^\d{4}-\d{2}$/', $period));
        $whereSql = $hasPeriod ? "WHERE o.created_at LIKE :periodPattern" : "";

        try {
            $stmt = $this->pdo->prepare("
                SELECT o.*, u.name AS user_name, u.email AS user_email
                FROM commerce_orders o
                LEFT JOIN users u ON u.id = o.user_id
                {$whereSql}
                ORDER BY o.id DESC 
                LIMIT :limit OFFSET :offset
            ");
            if ($hasPeriod) {
                $stmt->bindValue(':periodPattern', $period . '%', PDO::PARAM_STR);
            }
            $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
            $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $fallbackWhere = $hasPeriod ? "WHERE created_at LIKE :periodPattern" : "";
            $stmt = $this->pdo->prepare("
                SELECT * FROM commerce_orders 
                {$fallbackWhere}
                ORDER BY id DESC 
                LIMIT :limit OFFSET :offset
            ");
            if ($hasPeriod) {
                $stmt->bindValue(':periodPattern', $period . '%', PDO::PARAM_STR);
            }
            $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
            $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    }

    public function getMetrics(?string $period = null): array
    {
        $this->ensureTable();
        $metrics = [
            'total_sales'   => 0.0,
            'paid_count'    => 0,
            'pending_count' => 0,
            'total_orders'  => 0,
        ];

        $hasPeriod = ($period !== null && preg_match('/^\d{4}-\d{2}$/', $period));
        $whereSql = $hasPeriod ? "WHERE created_at LIKE :periodPattern" : "";

        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    COUNT(*) as total_orders,
                    SUM(CASE WHEN status = 'paid' THEN total ELSE 0 END) as total_sales,
                    SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid_count,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count
                FROM commerce_orders
                {$whereSql}
            ");
            if ($hasPeriod) {
                $stmt->bindValue(':periodPattern', $period . '%', PDO::PARAM_STR);
            }
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $metrics['total_orders']  = (int)($row['total_orders'] ?? 0);
                $metrics['total_sales']   = (float)($row['total_sales'] ?? 0.0);
                $metrics['paid_count']    = (int)($row['paid_count'] ?? 0);
                $metrics['pending_count'] = (int)($row['pending_count'] ?? 0);
            }
        } catch (Throwable $e) {}

        return $metrics;
    }

    public function getAvailablePeriods(): array
    {
        $this->ensureTable();
        try {
            $stmt = $this->pdo->query("
                SELECT DISTINCT SUBSTR(created_at, 1, 7) AS period 
                FROM commerce_orders 
                WHERE created_at IS NOT NULL
                ORDER BY period DESC
            ");
            $results = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
            $current = date('Y-m');
            if (!in_array($current, $results, true)) {
                array_unshift($results, $current);
            }
            return array_values(array_filter($results));
        } catch (Throwable $e) {
            return [date('Y-m')];
        }
    }

    public function getSalesTimeline(?string $period = null): array
    {
        $this->ensureTable();
        $hasPeriod = ($period !== null && preg_match('/^\d{4}-\d{2}$/', $period));

        if ($hasPeriod) {
            $daysInMonth = (int)date('t', (int)strtotime($period . '-01'));
            $labels = [];
            $totals = [];
            $counts = [];

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $dayStr = str_pad((string)$d, 2, '0', STR_PAD_LEFT);
                $labels[] = $dayStr;
                $totals[$dayStr] = 0.0;
                $counts[$dayStr] = 0;
            }

            try {
                $stmt = $this->pdo->prepare("
                    SELECT 
                        SUBSTR(created_at, 9, 2) as day_key,
                        SUM(CASE WHEN status = 'paid' THEN total ELSE 0 END) as day_total,
                        COUNT(CASE WHEN status = 'paid' THEN 1 END) as day_count
                    FROM commerce_orders
                    WHERE created_at LIKE :periodPattern
                    GROUP BY day_key
                ");
                $stmt->execute([':periodPattern' => $period . '%']);
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $k = (string)($row['day_key'] ?? '');
                    if (isset($totals[$k])) {
                        $totals[$k] = (float)($row['day_total'] ?? 0.0);
                        $counts[$k] = (int)($row['day_count'] ?? 0);
                    }
                }
            } catch (Throwable $e) {}

            return [
                'labels' => $labels,
                'totals' => array_values($totals),
                'counts' => array_values($counts),
                'mode'   => 'days',
            ];
        }

        // Modo geral: agrupa por meses (últimos 12 meses)
        $monthNamesMap = [
            '01' => 'Jan', '02' => 'Fev', '03' => 'Mar', '04' => 'Abr',
            '05' => 'Mai', '06' => 'Jun', '07' => 'Jul', '08' => 'Ago',
            '09' => 'Set', '10' => 'Out', '11' => 'Nov', '12' => 'Dez'
        ];

        $labels = [];
        $totals = [];
        $counts = [];

        try {
            $stmt = $this->pdo->query("
                SELECT * FROM (
                    SELECT 
                        SUBSTR(created_at, 1, 7) as month_key,
                        SUM(CASE WHEN status = 'paid' THEN total ELSE 0 END) as month_total,
                        COUNT(CASE WHEN status = 'paid' THEN 1 END) as month_count
                    FROM commerce_orders
                    WHERE created_at IS NOT NULL
                    GROUP BY month_key
                    ORDER BY month_key DESC
                    LIMIT 12
                ) sub
                ORDER BY month_key ASC
            ");
            if ($stmt) {
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $k = trim((string)($row['month_key'] ?? ''));
                    if ($k === '') {
                        continue;
                    }
                    $parts = explode('-', $k);
                    $label = (count($parts) === 2 && isset($monthNamesMap[$parts[1]]))
                        ? ($monthNamesMap[$parts[1]] . '/' . substr($parts[0], 2))
                        : $k;

                    $labels[] = $label;
                    $totals[] = (float)($row['month_total'] ?? 0.0);
                    $counts[] = (int)($row['month_count'] ?? 0);
                }
            }
        } catch (Throwable $e) {}

        if (empty($labels)) {
            $cur = date('Y-m');
            $parts = explode('-', $cur);
            $curLabel = (count($parts) === 2 && isset($monthNamesMap[$parts[1]]))
                ? ($monthNamesMap[$parts[1]] . '/' . substr($parts[0], 2))
                : $cur;
            $labels = [$curLabel];
            $totals = [0.0];
            $counts = [0];
        }

        return [
            'labels' => $labels,
            'totals' => $totals,
            'counts' => $counts,
            'mode'   => 'months',
        ];
    }

    public function getPaymentMethodBreakdown(?string $period = null): array
    {
        $this->ensureTable();
        $hasPeriod = ($period !== null && preg_match('/^\d{4}-\d{2}$/', $period));
        $whereSql = $hasPeriod ? "AND created_at LIKE :periodPattern" : "";

        $breakdown = [];
        try {
            $stmt = $this->pdo->prepare("
                SELECT 
                    payment_method,
                    SUM(total) as method_total,
                    COUNT(*) as method_count
                FROM commerce_orders
                WHERE status = 'paid' {$whereSql}
                GROUP BY payment_method
            ");
            if ($hasPeriod) {
                $stmt->bindValue(':periodPattern', $period . '%', PDO::PARAM_STR);
            }
            $stmt->execute();
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $method = (string)($row['payment_method'] ?? 'outros');
                $meta = match($method) {
                    'pix'          => ['name' => 'Pix Instantâneo', 'color' => '#00d284'],
                    'credit_card'  => ['name' => 'Cartão de Crédito', 'color' => '#45f3ff'],
                    'boleto'       => ['name' => 'Boleto Bancário', 'color' => '#94a3b8'],
                    'checkout_pro' => ['name' => 'Checkout Pro', 'color' => '#c084fc'],
                    default        => ['name' => ucfirst($method), 'color' => '#f59e0b'],
                };
                $breakdown[$method] = [
                    'label' => $meta['name'],
                    'color' => $meta['color'],
                    'total' => (float)($row['method_total'] ?? 0.0),
                    'count' => (int)($row['method_count'] ?? 0),
                ];
            }
        } catch (Throwable $e) {}

        return $breakdown;
    }

    public function getOrdersForExport(?string $period = null, ?string $year = null): array
    {
        $this->ensureTable();
        $whereSql = "";
        $params = [];

        if ($period !== null && preg_match('/^\d{4}-\d{2}$/', $period)) {
            $whereSql = "WHERE o.created_at LIKE :pattern";
            $params[':pattern'] = $period . '%';
        } elseif ($year !== null && preg_match('/^\d{4}$/', $year)) {
            $whereSql = "WHERE o.created_at LIKE :pattern";
            $params[':pattern'] = $year . '%';
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT o.*, u.name AS user_name, u.email AS user_email
                FROM commerce_orders o
                LEFT JOIN users u ON u.id = o.user_id
                {$whereSql}
                ORDER BY o.id ASC
            ");
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $fallbackWhere = str_replace('o.', '', $whereSql);
            $stmt = $this->pdo->prepare("
                SELECT * FROM commerce_orders 
                {$fallbackWhere}
                ORDER BY id ASC
            ");
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    }
}
