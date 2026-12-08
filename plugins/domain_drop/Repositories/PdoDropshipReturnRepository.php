<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Repositories;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipReturnRepositoryInterface;
use PDO;

/**
 * Repositório PDO de Logística Reversa / RMA (`domain_drop_returns`).
 */
class PdoDropshipReturnRepository implements DropshipReturnRepositoryInterface
{
    private PDO $pdo;

    private const ALLOWED_STATUSES = [
        self::STATUS_REQUESTED,
        self::STATUS_AUTHORIZED,
        self::STATUS_IN_TRANSIT,
        self::STATUS_RECEIVED,
        self::STATUS_INSPECTED_APPROVED,
        self::STATUS_INSPECTED_REJECTED,
        self::STATUS_CANCELLED,
    ];

    public function __construct(PDO|DatabaseConnectionInterface $connection)
    {
        $this->pdo = $connection instanceof DatabaseConnectionInterface
            ? $connection->getPdo()
            : $connection;
        DomainDropSchemaEnsurer::ensure($this->pdo);
    }

    public function upsertForDispute(int $disputeId, string $orderRef, array $data): array
    {
        $existing = $this->findByDisputeId($disputeId);
        $now = date('Y-m-d H:i:s');

        $status = strtolower(trim((string)($data['status'] ?? ($existing['status'] ?? self::STATUS_AUTHORIZED))));
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            $status = self::STATUS_AUTHORIZED;
        }

        $returnAddress = array_key_exists('return_address', $data)
            ? trim((string)$data['return_address'])
            : (string)($existing['return_address'] ?? '');
        $returnCarrier = array_key_exists('return_carrier', $data)
            ? trim((string)$data['return_carrier'])
            : (string)($existing['return_carrier'] ?? '');
        $returnTracking = array_key_exists('return_tracking', $data)
            ? strtoupper(trim((string)$data['return_tracking']))
            : (string)($existing['return_tracking'] ?? '');
        $labelUrl = array_key_exists('label_url', $data)
            ? trim((string)$data['label_url'])
            : (string)($existing['label_url'] ?? '');
        if ($labelUrl !== '' && !preg_match('#^https?://#i', $labelUrl)) {
            $labelUrl = '';
        }
        $notes = array_key_exists('notes', $data)
            ? mb_substr(trim((string)$data['notes']), 0, 2000)
            : (string)($existing['notes'] ?? '');

        $receivedAt = $existing['received_at'] ?? null;
        if (in_array($status, [self::STATUS_RECEIVED, self::STATUS_INSPECTED_APPROVED, self::STATUS_INSPECTED_REJECTED], true) && empty($receivedAt)) {
            $receivedAt = $now;
        }

        if ($existing !== null) {
            $stmt = $this->pdo->prepare("
                UPDATE domain_drop_returns
                SET return_address = :addr,
                    return_carrier = :carrier,
                    return_tracking = :tracking,
                    label_url = :label,
                    status = :status,
                    received_at = :received_at,
                    notes = :notes,
                    updated_at = :updated_at
                WHERE id = :id
            ");
            $stmt->execute([
                ':addr'        => $returnAddress !== '' ? $returnAddress : null,
                ':carrier'     => $returnCarrier !== '' ? $returnCarrier : null,
                ':tracking'    => $returnTracking !== '' ? $returnTracking : null,
                ':label'       => $labelUrl !== '' ? $labelUrl : null,
                ':status'      => $status,
                ':received_at' => $receivedAt,
                ':notes'       => $notes !== '' ? $notes : null,
                ':updated_at'  => $now,
                ':id'          => (int)$existing['id'],
            ]);

            return $this->findByDisputeId($disputeId) ?? $existing;
        }

        $rmaCode = 'RMA-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $stmt = $this->pdo->prepare("
            INSERT INTO domain_drop_returns (
                dispute_id, order_ref, rma_code, return_address, return_carrier,
                return_tracking, label_url, status, received_at, notes, created_at, updated_at
            ) VALUES (
                :dispute_id, :order_ref, :rma_code, :addr, :carrier,
                :tracking, :label, :status, :received_at, :notes, :created_at, :updated_at
            )
        ");
        $stmt->execute([
            ':dispute_id'  => $disputeId,
            ':order_ref'   => trim($orderRef),
            ':rma_code'    => $rmaCode,
            ':addr'        => $returnAddress !== '' ? $returnAddress : null,
            ':carrier'     => $returnCarrier !== '' ? $returnCarrier : null,
            ':tracking'    => $returnTracking !== '' ? $returnTracking : null,
            ':label'       => $labelUrl !== '' ? $labelUrl : null,
            ':status'      => $status,
            ':received_at' => $receivedAt,
            ':notes'       => $notes !== '' ? $notes : null,
            ':created_at'  => $now,
            ':updated_at'  => $now,
        ]);

        return $this->findByDisputeId($disputeId) ?? [
            'id'              => (int)$this->pdo->lastInsertId(),
            'dispute_id'      => $disputeId,
            'order_ref'       => trim($orderRef),
            'rma_code'        => $rmaCode,
            'return_address'  => $returnAddress,
            'return_carrier'  => $returnCarrier,
            'return_tracking' => $returnTracking,
            'label_url'       => $labelUrl,
            'status'          => $status,
            'received_at'     => $receivedAt,
            'notes'           => $notes,
        ];
    }

    public function findByDisputeId(int $disputeId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM domain_drop_returns WHERE dispute_id = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$disputeId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function findByOrderRef(string $orderRef): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM domain_drop_returns WHERE order_ref = ? ORDER BY id DESC');
        $stmt->execute([trim($orderRef)]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function mapByDisputeIds(array $disputeIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $disputeIds))));
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare("SELECT * FROM domain_drop_returns WHERE dispute_id IN ({$placeholders}) ORDER BY id DESC");
        $stmt->execute($ids);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $map = [];
        foreach ($rows as $row) {
            $dId = (int)($row['dispute_id'] ?? 0);
            if ($dId > 0 && !isset($map[$dId])) {
                $map[$dId] = $row;
            }
        }
        return $map;
    }

    public function attachCustomerReturnTracking(int $rmaId, string $trackingCode, ?string $carrier = null): bool
    {
        $code = strtoupper(trim($trackingCode));
        if ($rmaId <= 0 || $code === '') {
            return false;
        }
        $now = date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE domain_drop_returns
            SET return_tracking = :tracking,
                return_carrier = COALESCE(:carrier, return_carrier),
                status = CASE WHEN status IN ('requested', 'authorized') THEN 'in_transit' ELSE status END,
                updated_at = :updated_at
            WHERE id = :id
        ");
        return $stmt->execute([
            ':tracking'   => mb_substr($code, 0, 100),
            ':carrier'    => ($carrier !== null && trim($carrier) !== '') ? mb_substr(trim($carrier), 0, 80) : null,
            ':updated_at' => $now,
            ':id'         => $rmaId,
        ]);
    }
}
