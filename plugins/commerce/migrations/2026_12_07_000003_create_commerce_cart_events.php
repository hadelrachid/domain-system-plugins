<?php

declare(strict_types=1);

/**
 * Migration — Cria a tabela `commerce_cart_events` para trilha comportamental do Carrinho de Compras
 * (adição, alteração, remoção, cancelamento, limpeza, mesclagem e conversão),
 * servindo de base desacoplada para futuros módulos de E-mail Marketing e CRM.
 */
return [
    'up' => function (\PDO $pdo): void {
        $driver = (string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);

        if ($driver === 'mysql') {
            $pdo->exec("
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
            $pdo->exec("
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
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cce_cart ON commerce_cart_events (cart_id, created_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cce_user ON commerce_cart_events (user_id, created_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cce_session ON commerce_cart_events (session_key, created_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cce_event ON commerce_cart_events (event_type, created_at)');
        }
    },
    'down' => function (\PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS commerce_cart_events');
    },
];
