<?php

declare(strict_types=1);

/**
 * Migration N1/N3 — Adiciona colunas de controle de fulfillment, lease e backoff em `commerce_orders`.
 *
 * Compatível com SQLite e MySQL (ANSI SQL).
 * Histórico protegido: se `fulfillment_status` não existia antes desta migração, todos os pedidos
 * já pagos (`status = 'paid'`) são marcados como `done` para nunca serem reenviados pelo reconciliador.
 */
return [
    'up' => function (\PDO $pdo): void {
        $driver = (string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);

        $existingCols = [];
        try {
            if ($driver === 'mysql') {
                $stmt = $pdo->query('SHOW COLUMNS FROM commerce_orders');
                $existingCols = $stmt ? array_column($stmt->fetchAll(\PDO::FETCH_ASSOC), 'Field') : [];
            } else {
                $stmt = $pdo->query('PRAGMA table_info(commerce_orders)');
                $existingCols = $stmt ? array_column($stmt->fetchAll(\PDO::FETCH_ASSOC), 'name') : [];
            }
        } catch (\Throwable $e) {
            return;
        }

        if ($existingCols === []) {
            return;
        }

        $hadFulfillmentStatus = in_array('fulfillment_status', $existingCols, true);

        $columns = [
            'metadata_json'               => $driver === 'mysql' ? 'LONGTEXT NULL' : 'TEXT NULL',
            'fulfillment_status'          => "VARCHAR(20) NOT NULL DEFAULT 'pending'",
            'fulfillment_attempts'        => ($driver === 'mysql' ? 'INT' : 'INTEGER') . ' NOT NULL DEFAULT 0',
            'fulfillment_error'           => 'VARCHAR(500) NULL',
            'fulfillment_locked_until'    => 'DATETIME NULL',
            'fulfillment_next_attempt_at' => 'DATETIME NULL',
        ];

        foreach ($columns as $colName => $colDef) {
            if (!in_array($colName, $existingCols, true)) {
                $pdo->exec("ALTER TABLE commerce_orders ADD COLUMN {$colName} {$colDef}");
            }
        }

        // N1: Pedidos que já estavam pagos antes da introdução de fulfillment_status
        // foram processados pelo fluxo legado e NÃO podem ser reenviados pelo reconciliador.
        if (!$hadFulfillmentStatus) {
            $pdo->exec("UPDATE commerce_orders SET fulfillment_status = 'done' WHERE status = 'paid'");
        }

        // Índice composto para acelerar o reconciliador (status, fulfillment_status, fulfillment_locked_until)
        try {
            if ($driver === 'mysql') {
                $idxStmt = $pdo->query('SHOW INDEX FROM commerce_orders');
                $existingIdx = $idxStmt ? array_column($idxStmt->fetchAll(\PDO::FETCH_ASSOC), 'Key_name') : [];
                if (!in_array('idx_commerce_fulfillment', $existingIdx, true)) {
                    $pdo->exec('ALTER TABLE commerce_orders ADD INDEX idx_commerce_fulfillment (status, fulfillment_status, fulfillment_locked_until)');
                }
            } else {
                $pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_fulfillment ON commerce_orders (status, fulfillment_status, fulfillment_locked_until)');
            }
        } catch (\Throwable $e) {
            // Índice já existe
        }
    },
    'down' => function (\PDO $pdo): void {
        // Remoção de colunas em SQLite legado não é portável; rollback deve ser documentado/manual.
    },
];
