<?php

declare(strict_types=1);

/**
 * Migration — Cria tabelas `commerce_order_items`, `commerce_carts` e `commerce_cart_items`
 * para suporte a pedidos multi-item e carrinho de compras síncrono (ANSI SQL: SQLite e MySQL).
 */
return [
    'up' => function (\PDO $pdo): void {
        $driver = (string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);

        if ($driver === 'mysql') {
            $pdo->exec("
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

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS commerce_carts (
                    id VARCHAR(64) PRIMARY KEY,
                    user_id INT NULL,
                    session_key VARCHAR(128) NULL,
                    store_scope VARCHAR(64) NOT NULL DEFAULT 'default',
                    currency VARCHAR(8) NOT NULL DEFAULT 'BRL',
                    status VARCHAR(20) NOT NULL DEFAULT 'active',
                    expires_at DATETIME NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_commerce_cart_user (user_id, status),
                    INDEX idx_commerce_cart_session (session_key, status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS commerce_cart_items (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    cart_id VARCHAR(64) NOT NULL,
                    item_type VARCHAR(32) NOT NULL,
                    item_id INT NOT NULL,
                    sku VARCHAR(100) NOT NULL DEFAULT '',
                    title VARCHAR(255) NOT NULL DEFAULT '',
                    unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                    quantity INT NOT NULL DEFAULT 1,
                    currency VARCHAR(8) NOT NULL DEFAULT 'BRL',
                    quoted_at DATETIME NOT NULL,
                    metadata_json LONGTEXT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_commerce_cart_item (cart_id, item_type, item_id, sku),
                    INDEX idx_commerce_ci_cart (cart_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            return;
        }

        // SQLite
        $pdo->exec("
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
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_commerce_order_line ON commerce_order_items (order_id, line_no)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_oi_order ON commerce_order_items (order_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_oi_item ON commerce_order_items (item_type, item_id)');

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS commerce_carts (
                id VARCHAR(64) PRIMARY KEY,
                user_id INTEGER NULL,
                session_key VARCHAR(128) NULL,
                store_scope VARCHAR(64) NOT NULL DEFAULT 'default',
                currency VARCHAR(8) NOT NULL DEFAULT 'BRL',
                status VARCHAR(20) NOT NULL DEFAULT 'active',
                expires_at DATETIME NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_cart_user ON commerce_carts (user_id, status)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_cart_session ON commerce_carts (session_key, status)');

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS commerce_cart_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                cart_id VARCHAR(64) NOT NULL,
                item_type VARCHAR(32) NOT NULL,
                item_id INTEGER NOT NULL,
                sku VARCHAR(100) NOT NULL DEFAULT '',
                title VARCHAR(255) NOT NULL DEFAULT '',
                unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                quantity INTEGER NOT NULL DEFAULT 1,
                currency VARCHAR(8) NOT NULL DEFAULT 'BRL',
                quoted_at DATETIME NOT NULL,
                metadata_json TEXT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_commerce_cart_item ON commerce_cart_items (cart_id, item_type, item_id, sku)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_ci_cart ON commerce_cart_items (cart_id)');
    },
    'down' => function (\PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS commerce_cart_items');
        $pdo->exec('DROP TABLE IF EXISTS commerce_carts');
        $pdo->exec('DROP TABLE IF EXISTS commerce_order_items');
    },
];
