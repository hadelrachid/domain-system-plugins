<?php

declare(strict_types=1);

return [
    'up' => function (\PDO $db): void {
        $driver = (string)$db->getAttribute(\PDO::ATTR_DRIVER_NAME);

        if ($driver === 'mysql') {
            $db->exec("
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
            $db->exec("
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
            $db->exec('CREATE INDEX IF NOT EXISTS idx_commerce_refund_order ON commerce_refunds (order_id, status)');
            $db->exec('CREATE INDEX IF NOT EXISTS idx_commerce_refund_line ON commerce_refunds (order_id, line_ref, status)');
            $db->exec('CREATE INDEX IF NOT EXISTS idx_commerce_refund_status ON commerce_refunds (status)');
        }
    },
    'down' => function (\PDO $db): void {
        $db->exec('DROP TABLE IF EXISTS commerce_refunds');
    },
];
