<?php

declare(strict_types=1);

return [
    'up' => function (\PDO $db): void {
        $driver = (string)$db->getAttribute(\PDO::ATTR_DRIVER_NAME);

        if ($driver === 'mysql') {
            $check = $db->query("SHOW TABLES LIKE 'domain_drop_disputes'");
            if (!$check || $check->fetchColumn() === false) {
                return;
            }
            $colsStmt = $db->query("SHOW COLUMNS FROM domain_drop_disputes");
            $cols = $colsStmt ? array_column($colsStmt->fetchAll(\PDO::FETCH_ASSOC), 'Field') : [];
            $adds = [
                'desired_resolution'   => "ALTER TABLE domain_drop_disputes ADD COLUMN `desired_resolution` VARCHAR(40) NULL DEFAULT 'full_refund'",
                'customer_leg_status'  => "ALTER TABLE domain_drop_disputes ADD COLUMN `customer_leg_status` VARCHAR(32) NOT NULL DEFAULT 'pending'",
                'customer_refund_brl'  => "ALTER TABLE domain_drop_disputes ADD COLUMN `customer_refund_brl` DECIMAL(10,2) NULL",
                'supplier_leg_status'  => "ALTER TABLE domain_drop_disputes ADD COLUMN `supplier_leg_status` VARCHAR(32) NOT NULL DEFAULT 'pending'",
                'supplier_recovery_brl'=> "ALTER TABLE domain_drop_disputes ADD COLUMN `supplier_recovery_brl` DECIMAL(10,2) NULL",
                'resolution_notes'     => "ALTER TABLE domain_drop_disputes ADD COLUMN `resolution_notes` TEXT NULL",
            ];
            foreach ($adds as $col => $sql) {
                if (!in_array($col, $cols, true)) {
                    $db->exec($sql);
                }
            }
        } else {
            $colsStmt = $db->query("PRAGMA table_info(domain_drop_disputes)");
            $cols = $colsStmt ? array_column($colsStmt->fetchAll(\PDO::FETCH_ASSOC), 'name') : [];
            if ($cols === []) {
                return;
            }
            $adds = [
                'desired_resolution'   => "ALTER TABLE domain_drop_disputes ADD COLUMN desired_resolution TEXT NULL DEFAULT 'full_refund'",
                'customer_leg_status'  => "ALTER TABLE domain_drop_disputes ADD COLUMN customer_leg_status TEXT NOT NULL DEFAULT 'pending'",
                'customer_refund_brl'  => "ALTER TABLE domain_drop_disputes ADD COLUMN customer_refund_brl REAL NULL",
                'supplier_leg_status'  => "ALTER TABLE domain_drop_disputes ADD COLUMN supplier_leg_status TEXT NOT NULL DEFAULT 'pending'",
                'supplier_recovery_brl'=> "ALTER TABLE domain_drop_disputes ADD COLUMN supplier_recovery_brl REAL NULL",
                'resolution_notes'     => "ALTER TABLE domain_drop_disputes ADD COLUMN resolution_notes TEXT NULL",
            ];
            foreach ($adds as $col => $sql) {
                if (!in_array($col, $cols, true)) {
                    $db->exec($sql);
                }
            }
        }
    },
    'down' => function (\PDO $db): void {
        // Colunas opcionais retrocompatíveis mantidas para preservar histórico financeiro/auditoria
    },
];
