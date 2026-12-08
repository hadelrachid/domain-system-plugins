<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Repositories;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Plugins\commerce\Contracts\RefundRepositoryInterface;
use PDO;
use Throwable;

/**
 * Repositório PDO do Livro-Razão de Reembolsos (`commerce_refunds`).
 * Suporta MySQL 8+ (com SELECT ... FOR UPDATE) e SQLite (com transação atômica).
 */
class PdoRefundRepository implements RefundRepositoryInterface
{
    private PDO $pdo;

    /** @var \WeakMap<PDO, bool>|null */
    private static ?\WeakMap $ensuredConnections = null;

    public function __construct(PDO|DatabaseConnectionInterface $db)
    {
        $this->pdo = $db instanceof DatabaseConnectionInterface ? $db->getPdo() : $db;
    }

    public function ensureTable(): void
    {
        if (self::$ensuredConnections === null) {
            self::$ensuredConnections = new \WeakMap();
        }
        if (isset(self::$ensuredConnections[$this->pdo])) {
            return;
        }

        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'mysql') {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS commerce_refunds (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        order_id INT NOT NULL,
                        order_ref VARCHAR(100) NOT NULL,
                        line_ref VARCHAR(120) NULL,
                        gateway VARCHAR(40) NOT NULL,
                        gateway_refund_id VARCHAR(120) NULL,
                        idempotency_key VARCHAR(100) NOT NULL,
                        amount DECIMAL(10,2) NOT NULL,
                        status VARCHAR(32) NOT NULL DEFAULT 'requested',
                        reason VARCHAR(255) NULL,
                        raw_response LONGTEXT NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        UNIQUE KEY uq_commerce_refund_idem (idempotency_key),
                        INDEX idx_commerce_refund_order (order_id, status),
                        INDEX idx_commerce_refund_line (order_id, line_ref, status),
                        INDEX idx_commerce_refund_status (status)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            } else {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS commerce_refunds (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        order_id INTEGER NOT NULL,
                        order_ref TEXT NOT NULL,
                        line_ref TEXT NULL,
                        gateway TEXT NOT NULL,
                        gateway_refund_id TEXT NULL,
                        idempotency_key TEXT NOT NULL UNIQUE,
                        amount REAL NOT NULL,
                        status TEXT NOT NULL DEFAULT 'requested',
                        reason TEXT NULL,
                        raw_response TEXT NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                    )
                ");
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_refund_order ON commerce_refunds (order_id, status)');
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_refund_line ON commerce_refunds (order_id, line_ref, status)');
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_refund_status ON commerce_refunds (status)');
            }
            self::$ensuredConnections[$this->pdo] = true;
        } catch (Throwable $e) {
            error_log('[PdoRefundRepository] Falha ao garantir tabela commerce_refunds: ' . $e->getMessage());
        }
    }

    public function findByIdempotencyKey(string $idempotencyKey): ?array
    {
        $this->ensureTable();
        $stmt = $this->pdo->prepare('SELECT * FROM commerce_refunds WHERE idempotency_key = ? LIMIT 1');
        $stmt->execute([trim($idempotencyKey)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function findByOrderId(int $orderId): array
    {
        $this->ensureTable();
        $stmt = $this->pdo->prepare('SELECT * FROM commerce_refunds WHERE order_id = ? ORDER BY id DESC');
        $stmt->execute([$orderId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function findPending(int $limit = 20): array
    {
        $this->ensureTable();
        $lim = max(1, min(100, $limit));
        $stmt = $this->pdo->query("SELECT * FROM commerce_refunds WHERE status = 'pending' ORDER BY id ASC LIMIT {$lim}");
        return $stmt !== false ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    public function sumCommittedByOrder(int $orderId): float
    {
        $this->ensureTable();
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(amount), 0) FROM commerce_refunds
            WHERE order_id = ? AND status IN ('requested', 'pending', 'approved')
        ");
        $stmt->execute([$orderId]);
        return round((float)$stmt->fetchColumn(), 2);
    }

    public function sumApprovedByOrder(int $orderId): float
    {
        $this->ensureTable();
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(amount), 0) FROM commerce_refunds
            WHERE order_id = ? AND status = 'approved'
        ");
        $stmt->execute([$orderId]);
        return round((float)$stmt->fetchColumn(), 2);
    }

    public function sumCommittedByLine(int $orderId, string $lineRef): float
    {
        $this->ensureTable();
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(amount), 0) FROM commerce_refunds
            WHERE order_id = ? AND line_ref = ? AND status IN ('requested', 'pending', 'approved')
        ");
        $stmt->execute([$orderId, trim($lineRef)]);
        return round((float)$stmt->fetchColumn(), 2);
    }

    public function reserveRefund(array $data, float $orderLimit, ?float $lineLimit = null): array
    {
        $this->ensureTable();
        $orderId = (int)($data['order_id'] ?? 0);
        $orderRef = trim((string)($data['order_ref'] ?? ''));
        $lineRef = isset($data['line_ref']) && trim((string)$data['line_ref']) !== '' ? trim((string)$data['line_ref']) : null;
        $gateway = strtolower(trim((string)($data['gateway'] ?? 'mercadopago')));
        $idempotencyKey = trim((string)($data['idempotency_key'] ?? ''));
        $amount = round((float)($data['amount'] ?? 0.0), 2);
        $reason = mb_substr(trim((string)($data['reason'] ?? '')), 0, 255);

        if ($orderId <= 0 || $amount <= 0.0 || $idempotencyKey === '') {
            return [
                'reserved'                => false,
                'duplicate'               => false,
                'refund_row'              => null,
                'refund_id'               => 0,
                'available_order_balance' => 0.0,
                'available_line_balance'  => $lineLimit,
                'error'                   => 'Dados inválidos para reserva de reembolso.',
            ];
        }

        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $ownsTx = !$this->pdo->inTransaction();
        if ($ownsTx) {
            $this->pdo->beginTransaction();
        }

        try {
            // Bloqueio pessimista de linha do pedido no MySQL (evita corrida entre 2 cliques concorrentes)
            if ($driver === 'mysql') {
                $lockStmt = $this->pdo->prepare('SELECT id FROM commerce_orders WHERE id = ? FOR UPDATE');
                $lockStmt->execute([$orderId]);
                $lockStmt->fetchColumn();
            }

            // 1. Checagem idempotente (duplo clique / retry)
            $existing = $this->findByIdempotencyKey($idempotencyKey);
            if ($existing !== null) {
                $existingStatus = strtolower((string)($existing['status'] ?? ''));
                if (in_array($existingStatus, [self::STATUS_REQUESTED, self::STATUS_PENDING, self::STATUS_APPROVED], true)) {
                    if ($ownsTx && $this->pdo->inTransaction()) {
                        $this->pdo->commit();
                    }
                    return [
                        'reserved'                => false,
                        'duplicate'               => true,
                        'refund_row'              => $existing,
                        'refund_id'               => (int)($existing['id'] ?? 0),
                        'available_order_balance' => max(0.0, round($orderLimit - $this->sumCommittedByOrder($orderId), 2)),
                        'available_line_balance'  => $lineRef !== null && $lineLimit !== null
                            ? max(0.0, round($lineLimit - $this->sumCommittedByLine($orderId, $lineRef), 2))
                            : null,
                        'error'                   => null,
                    ];
                }
            }

            // 2. Saldo disponível do pedido-mãe
            $committedOrder = $this->sumCommittedByOrder($orderId);
            $availableOrder = round(max(0.0, $orderLimit - $committedOrder), 2);
            if ($amount > $availableOrder + 0.01) {
                if ($ownsTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                return [
                    'reserved'                => false,
                    'duplicate'               => false,
                    'refund_row'              => null,
                    'refund_id'               => 0,
                    'available_order_balance' => $availableOrder,
                    'available_line_balance'  => $lineRef !== null && $lineLimit !== null
                        ? round(max(0.0, $lineLimit - $this->sumCommittedByLine($orderId, $lineRef)), 2)
                        : null,
                    'error'                   => sprintf(
                        'Saldo insuficiente para estorno: solicitado R$ %s, disponível no pedido R$ %s.',
                        number_format($amount, 2, ',', '.'),
                        number_format($availableOrder, 2, ',', '.')
                    ),
                ];
            }

            // 3. Saldo disponível da linha afetada (carrinho multi-item)
            $availableLine = null;
            if ($lineRef !== null && $lineLimit !== null) {
                $committedLine = $this->sumCommittedByLine($orderId, $lineRef);
                $availableLine = round(max(0.0, $lineLimit - $committedLine), 2);
                if ($amount > $availableLine + 0.01) {
                    if ($ownsTx && $this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    return [
                        'reserved'                => false,
                        'duplicate'               => false,
                        'refund_row'              => null,
                        'refund_id'               => 0,
                        'available_order_balance' => $availableOrder,
                        'available_line_balance'  => $availableLine,
                        'error'                   => sprintf(
                            'Valor solicitado (R$ %s) excede o saldo reembolsável do item %s (R$ %s).',
                            number_format($amount, 2, ',', '.'),
                            $lineRef,
                            number_format($availableLine, 2, ',', '.')
                        ),
                    ];
                }
            }

            // 4. Persiste a reserva como `requested`
            $now = date('Y-m-d H:i:s');
            $stmt = $this->pdo->prepare("
                INSERT INTO commerce_refunds (
                    order_id, order_ref, line_ref, gateway, gateway_refund_id,
                    idempotency_key, amount, status, reason, raw_response, created_at, updated_at
                ) VALUES (?, ?, ?, ?, NULL, ?, ?, 'requested', ?, NULL, ?, ?)
            ");
            $stmt->execute([
                $orderId,
                $orderRef,
                $lineRef,
                $gateway,
                $idempotencyKey,
                $amount,
                $reason,
                $now,
                $now,
            ]);
            $newId = (int)$this->pdo->lastInsertId();

            if ($ownsTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return [
                'reserved'                => true,
                'duplicate'               => false,
                'refund_row'              => null,
                'refund_id'               => $newId,
                'available_order_balance' => round(max(0.0, $availableOrder - $amount), 2),
                'available_line_balance'  => $availableLine !== null ? round(max(0.0, $availableLine - $amount), 2) : null,
                'error'                   => null,
            ];
        } catch (Throwable $e) {
            if ($ownsTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return [
                'reserved'                => false,
                'duplicate'               => false,
                'refund_row'              => null,
                'refund_id'               => 0,
                'available_order_balance' => 0.0,
                'available_line_balance'  => null,
                'error'                   => 'Erro ao reservar estorno no livro-razão: ' . $e->getMessage(),
            ];
        }
    }

    public function updateStatus(
        int $id,
        string $status,
        ?string $gatewayRefundId = null,
        ?float $confirmedAmount = null,
        ?string $rawResponse = null
    ): bool {
        $this->ensureTable();
        $allowed = [
            self::STATUS_REQUESTED,
            self::STATUS_PENDING,
            self::STATUS_APPROVED,
            self::STATUS_REJECTED,
            self::STATUS_FAILED,
        ];
        if (!in_array($status, $allowed, true)) {
            $status = self::STATUS_FAILED;
        }

        $now = date('Y-m-d H:i:s');
        $sql = 'UPDATE commerce_refunds SET status = ?, updated_at = ?';
        $params = [$status, $now];

        if ($gatewayRefundId !== null && trim($gatewayRefundId) !== '') {
            $sql .= ', gateway_refund_id = ?';
            $params[] = trim($gatewayRefundId);
        }
        if ($confirmedAmount !== null && $confirmedAmount > 0.0) {
            $sql .= ', amount = ?';
            $params[] = round($confirmedAmount, 2);
        }
        if ($rawResponse !== null) {
            $sql .= ', raw_response = ?';
            $params[] = $rawResponse;
        }

        $sql .= ' WHERE id = ?';
        $params[] = $id;

        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }
}
