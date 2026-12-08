<?php

declare(strict_types=1);

return [
    'up' => function (\PDO $db): void {
        $driver = (string)$db->getAttribute(\PDO::ATTR_DRIVER_NAME);

        if ($driver === 'mysql') {
            $db->exec("
                CREATE TABLE IF NOT EXISTS domain_drop_returns (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    dispute_id INT NOT NULL,
                    order_ref VARCHAR(64) NOT NULL,
                    rma_code VARCHAR(40) NOT NULL,
                    return_address TEXT NULL,
                    return_carrier VARCHAR(80) NULL,
                    return_tracking VARCHAR(100) NULL,
                    label_url TEXT NULL,
                    status VARCHAR(32) NOT NULL DEFAULT 'requested',
                    received_at DATETIME NULL,
                    notes TEXT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_dd_return_rma (rma_code),
                    INDEX idx_dd_return_dispute (dispute_id),
                    INDEX idx_dd_return_order (order_ref),
                    INDEX idx_dd_return_status (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } else {
            $db->exec("
                CREATE TABLE IF NOT EXISTS domain_drop_returns (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    dispute_id INTEGER NOT NULL,
                    order_ref TEXT NOT NULL,
                    rma_code TEXT NOT NULL UNIQUE,
                    return_address TEXT NULL,
                    return_carrier TEXT NULL,
                    return_tracking TEXT NULL,
                    label_url TEXT NULL,
                    status TEXT NOT NULL DEFAULT 'requested',
                    received_at TEXT NULL,
                    notes TEXT NULL,
                    created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
                )
            ");
            $db->exec('CREATE INDEX IF NOT EXISTS idx_dd_return_dispute ON domain_drop_returns (dispute_id)');
            $db->exec('CREATE INDEX IF NOT EXISTS idx_dd_return_order ON domain_drop_returns (order_ref)');
            $db->exec('CREATE INDEX IF NOT EXISTS idx_dd_return_status ON domain_drop_returns (status)');
        }
    },
    'down' => function (\PDO $db): void {
        $db->exec('DROP TABLE IF EXISTS domain_drop_returns');
    },
];
