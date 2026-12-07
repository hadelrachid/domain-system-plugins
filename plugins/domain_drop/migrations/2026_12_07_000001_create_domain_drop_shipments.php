<?php

declare(strict_types=1);

/**
 * Migration — Cria a tabela `domain_drop_shipments` para a Esteira (Lista) de Rastreios
 * vinculados a pedidos aceitos/despachados por vendedor (ANSI SQL: SQLite e MySQL).
 */
return [
    'up' => function (\PDO $pdo): void {
        $driver = (string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);

        if ($driver === 'mysql') {
            $pdo->exec("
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
            $pdo->exec("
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
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_dds_parent ON domain_drop_shipments (parent_order_ref)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_dds_email ON domain_drop_shipments (customer_email)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_dds_status ON domain_drop_shipments (status, last_synced_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_dds_tracking ON domain_drop_shipments (tracking_code)');
        }
    },
    'down' => function (\PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS domain_drop_shipments');
    },
];
