<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Repositories;

use PDO;
use Throwable;

/**
 * Garante de forma idempotente e segura que as tabelas do DomainDrop
 * (incluindo clientes, endereços, reclamações e colunas de SLA) existam mesmo antes
 * de uma execução manual do CLI bin/migrate.php.
 */
final class DomainDropSchemaEnsurer
{
    /** @var \WeakMap<PDO, bool>|null */
    private static ?\WeakMap $ensuredConnections = null;

    public static function ensure(PDO $pdo): void
    {
        if (self::$ensuredConnections === null) {
            self::$ensuredConnections = new \WeakMap();
        }
        if (isset(self::$ensuredConnections[$pdo])) {
            return;
        }

        $markerFile = self::resolveProductionMarkerFile($pdo);
        if ($markerFile !== null && is_file($markerFile)) {
            self::$ensuredConnections[$pdo] = true;
            return;
        }

        if (self::schemaAlreadyPresent($pdo)) {
            self::$ensuredConnections[$pdo] = true;
            self::writeMarker($markerFile);
            return;
        }

        try {
            $migrationsDir = dirname(__DIR__) . '/migrations';
            foreach ([
                '2026_11_10_000001_create_domain_drop_tables.php',
                '2026_11_12_000001_create_customer_disputes_and_mediation.php',
                '2026_11_16_000001_create_domain_drop_demand_table.php',
                '2026_11_16_000002_create_domain_drop_demand_activity_logs_table.php',
                '2026_11_18_000001_add_shipping_address_to_customers.php',
                '2026_11_27_000001_add_order_dossier_columns_and_indexes.php',
                '2026_12_07_000002_add_two_leg_dispute_columns.php',
                '2026_12_07_000003_create_domain_drop_returns.php',
            ] as $file) {
                $path = $migrationsDir . '/' . $file;
                if (is_file($path)) {
                    $migration = require $path;
                    if (is_array($migration) && isset($migration['up']) && is_callable($migration['up'])) {
                        ($migration['up'])($pdo);
                    }
                }
            }

            // Garante coluna period_year_month na tabela de demanda se a tabela já existir previamente
            $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $checkDemand = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='domain_drop_product_demand'");
                if ($checkDemand && $checkDemand->fetchColumn() !== false) {
                    $dCols = $pdo->query("PRAGMA table_info(domain_drop_product_demand)");
                    $dColNames = $dCols ? array_column($dCols->fetchAll(PDO::FETCH_ASSOC), 'name') : [];
                    if (!in_array('period_year_month', $dColNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_product_demand ADD COLUMN period_year_month TEXT NOT NULL DEFAULT ''");
                    }
                    if (!in_array('demand_score', $dColNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_product_demand ADD COLUMN demand_score INTEGER NOT NULL DEFAULT 0");
                    }
                    if (!in_array('category_slug', $dColNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_product_demand ADD COLUMN category_slug TEXT NOT NULL DEFAULT 'geral'");
                    }
                }

                $checkOrders = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='domain_drop_orders'");
                if ($checkOrders && $checkOrders->fetchColumn() !== false) {
                    $oCols = $pdo->query("PRAGMA table_info(domain_drop_orders)");
                    $oColNames = $oCols ? array_column($oCols->fetchAll(PDO::FETCH_ASSOC), 'name') : [];
                    if (!in_array('selected_sku', $oColNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN selected_sku TEXT NULL");
                    }
                    if (!in_array('selected_color', $oColNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN selected_color TEXT NULL");
                    }
                    if (!in_array('selected_size', $oColNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN selected_size TEXT NULL");
                    }
                    if (!in_array('quantity', $oColNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN quantity INTEGER NOT NULL DEFAULT 1");
                    }
                    if (!in_array('supplier_url', $oColNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN supplier_url TEXT NULL");
                    }
                    if (!in_array('supplier_store', $oColNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN supplier_store TEXT NULL");
                    }
                    if (!in_array('shipping_type', $oColNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN shipping_type TEXT NULL");
                    }
                    if (!in_array('shipping_cost_brl', $oColNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN shipping_cost_brl REAL NOT NULL DEFAULT 0.0");
                    }
                    if (!in_array('fulfillment_dossier', $oColNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN fulfillment_dossier TEXT NULL");
                    }
                }
                $dispInfo = $pdo->query("PRAGMA table_info(domain_drop_disputes)");
                $dispCols = $dispInfo ? array_column($dispInfo->fetchAll(PDO::FETCH_ASSOC), 'name') : [];
                if ($dispCols !== []) {
                    $dispAdds = [
                        'desired_resolution'    => "ALTER TABLE domain_drop_disputes ADD COLUMN desired_resolution TEXT NULL DEFAULT 'full_refund'",
                        'customer_leg_status'   => "ALTER TABLE domain_drop_disputes ADD COLUMN customer_leg_status TEXT NOT NULL DEFAULT 'pending'",
                        'customer_refund_brl'   => "ALTER TABLE domain_drop_disputes ADD COLUMN customer_refund_brl REAL NULL",
                        'supplier_leg_status'   => "ALTER TABLE domain_drop_disputes ADD COLUMN supplier_leg_status TEXT NOT NULL DEFAULT 'pending'",
                        'supplier_recovery_brl' => "ALTER TABLE domain_drop_disputes ADD COLUMN supplier_recovery_brl REAL NULL",
                        'resolution_notes'      => "ALTER TABLE domain_drop_disputes ADD COLUMN resolution_notes TEXT NULL",
                    ];
                    foreach ($dispAdds as $col => $sql) {
                        if (!in_array($col, $dispCols, true)) {
                            $pdo->exec($sql);
                        }
                    }
                }
            } elseif ($driver === 'mysql') {
                $checkDemand = $pdo->query("SHOW TABLES LIKE 'domain_drop_product_demand'");
                if ($checkDemand && $checkDemand->fetchColumn() !== false) {
                    $dCols = $pdo->query("SHOW COLUMNS FROM domain_drop_product_demand LIKE 'period_year_month'");
                    if ($dCols && $dCols->fetchColumn() === false) {
                        $pdo->exec("ALTER TABLE domain_drop_product_demand ADD COLUMN `period_year_month` VARCHAR(7) NOT NULL DEFAULT ''");
                    }
                    $dScore = $pdo->query("SHOW COLUMNS FROM domain_drop_product_demand LIKE 'demand_score'");
                    if ($dScore && $dScore->fetchColumn() === false) {
                        $pdo->exec("ALTER TABLE domain_drop_product_demand ADD COLUMN `demand_score` INT NOT NULL DEFAULT 0");
                    }
                    $dCat = $pdo->query("SHOW COLUMNS FROM domain_drop_product_demand LIKE 'category_slug'");
                    if ($dCat && $dCat->fetchColumn() === false) {
                        $pdo->exec("ALTER TABLE domain_drop_product_demand ADD COLUMN `category_slug` VARCHAR(64) NOT NULL DEFAULT 'geral'");
                    }
                }
                $checkCatalog = $pdo->query("SHOW TABLES LIKE 'domain_drop_catalog'");
                if ($checkCatalog && $checkCatalog->fetchColumn() !== false) {
                    try {
                        $pdo->exec("ALTER TABLE domain_drop_catalog MODIFY `attributes` MEDIUMTEXT NULL, MODIFY `images` MEDIUMTEXT NULL, MODIFY `description` MEDIUMTEXT NULL");
                    } catch (Throwable $e) {}
                }
                $checkOrders = $pdo->query("SHOW TABLES LIKE 'domain_drop_orders'");
                if ($checkOrders && $checkOrders->fetchColumn() !== false) {
                    $cols = $pdo->query("SHOW COLUMNS FROM domain_drop_orders");
                    $colNames = $cols ? array_column($cols->fetchAll(PDO::FETCH_ASSOC), 'Field') : [];
                    if (!in_array('selected_sku', $colNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN `selected_sku` VARCHAR(100) NULL");
                    }
                    if (!in_array('selected_color', $colNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN `selected_color` VARCHAR(100) NULL");
                    }
                    if (!in_array('selected_size', $colNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN `selected_size` VARCHAR(100) NULL");
                    }
                    if (!in_array('quantity', $colNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN `quantity` INT NOT NULL DEFAULT 1");
                    }
                    if (!in_array('supplier_url', $colNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN `supplier_url` TEXT NULL");
                    }
                    if (!in_array('supplier_store', $colNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN `supplier_store` VARCHAR(255) NULL");
                    }
                    if (!in_array('shipping_type', $colNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN `shipping_type` VARCHAR(100) NULL");
                    }
                    if (!in_array('shipping_cost_brl', $colNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN `shipping_cost_brl` DECIMAL(10,2) NOT NULL DEFAULT 0.00");
                    }
                    if (!in_array('fulfillment_dossier', $colNames, true)) {
                        $pdo->exec("ALTER TABLE domain_drop_orders ADD COLUMN `fulfillment_dossier` MEDIUMTEXT NULL");
                    }
                }
                $checkDisp = $pdo->query("SHOW TABLES LIKE 'domain_drop_disputes'");
                if ($checkDisp && $checkDisp->fetchColumn() !== false) {
                    $dCols = $pdo->query("SHOW COLUMNS FROM domain_drop_disputes");
                    $dColNames = $dCols ? array_column($dCols->fetchAll(PDO::FETCH_ASSOC), 'Field') : [];
                    $dispAddsMysql = [
                        'desired_resolution'    => "ALTER TABLE domain_drop_disputes ADD COLUMN `desired_resolution` VARCHAR(40) NULL DEFAULT 'full_refund'",
                        'customer_leg_status'   => "ALTER TABLE domain_drop_disputes ADD COLUMN `customer_leg_status` VARCHAR(32) NOT NULL DEFAULT 'pending'",
                        'customer_refund_brl'   => "ALTER TABLE domain_drop_disputes ADD COLUMN `customer_refund_brl` DECIMAL(10,2) NULL",
                        'supplier_leg_status'   => "ALTER TABLE domain_drop_disputes ADD COLUMN `supplier_leg_status` VARCHAR(32) NOT NULL DEFAULT 'pending'",
                        'supplier_recovery_brl' => "ALTER TABLE domain_drop_disputes ADD COLUMN `supplier_recovery_brl` DECIMAL(10,2) NULL",
                        'resolution_notes'      => "ALTER TABLE domain_drop_disputes ADD COLUMN `resolution_notes` TEXT NULL",
                    ];
                    foreach ($dispAddsMysql as $col => $sql) {
                        if (!in_array($col, $dColNames, true)) {
                            $pdo->exec($sql);
                        }
                    }
                }
            }

            if (self::schemaAlreadyPresent($pdo)) {
                self::$ensuredConnections[$pdo] = true;
                self::writeMarker($markerFile);
            }
        } catch (Throwable $e) {
            error_log('[DomainDropSchemaEnsurer] Falha ao garantir schema: ' . $e->getMessage());
        }
    }

    public static function resetCache(): void
    {
        self::$ensuredConnections = null;
    }

    private static function schemaAlreadyPresent(PDO $pdo): bool
    {
        try {
            $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if ($driver === 'mysql') {
                $c0 = $pdo->query("SHOW TABLES LIKE 'domain_drop_catalog'");
                $c1 = $pdo->query("SHOW TABLES LIKE 'domain_drop_customers'");
                $c2 = $pdo->query("SHOW TABLES LIKE 'domain_drop_disputes'");
                $c3 = $pdo->query("SHOW TABLES LIKE 'domain_drop_product_demand'");
                $c4 = $pdo->query("SHOW TABLES LIKE 'domain_drop_demand_activity_logs'");
                $c5 = $pdo->query("SHOW TABLES LIKE 'domain_drop_returns'");
                $cols = $pdo->query("SHOW COLUMNS FROM domain_drop_orders LIKE 'fulfillment_dossier'");
                $cAddr = $pdo->query("SHOW COLUMNS FROM domain_drop_customers LIKE 'shipping_zip'");
                $cDisp = $pdo->query("SHOW COLUMNS FROM domain_drop_disputes LIKE 'desired_resolution'");
                $cDisp2 = $pdo->query("SHOW COLUMNS FROM domain_drop_disputes LIKE 'supplier_recovery_brl'");
                return $c0 !== false && $c0->fetchColumn() !== false
                    && $c1 !== false && $c1->fetchColumn() !== false
                    && $c2 !== false && $c2->fetchColumn() !== false
                    && $c3 !== false && $c3->fetchColumn() !== false
                    && $c4 !== false && $c4->fetchColumn() !== false
                    && $c5 !== false && $c5->fetchColumn() !== false
                    && $cols !== false && $cols->fetchColumn() !== false
                    && $cAddr !== false && $cAddr->fetchColumn() !== false
                    && $cDisp !== false && $cDisp->fetchColumn() !== false
                    && $cDisp2 !== false && $cDisp2->fetchColumn() !== false;
            }

            $c0 = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='domain_drop_catalog'");
            $c1 = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='domain_drop_customers'");
            $c2 = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='domain_drop_disputes'");
            $c3 = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='domain_drop_product_demand'");
            $c4 = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='domain_drop_demand_activity_logs'");
            $c5 = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='domain_drop_returns'");
            $cols = $pdo->query("PRAGMA table_info(domain_drop_orders)");
            $colNames = $cols ? array_column($cols->fetchAll(PDO::FETCH_ASSOC), 'name') : [];

            $custCols = $pdo->query("PRAGMA table_info(domain_drop_customers)");
            $custColNames = $custCols ? array_column($custCols->fetchAll(PDO::FETCH_ASSOC), 'name') : [];

            $dispCols = $pdo->query("PRAGMA table_info(domain_drop_disputes)");
            $dispColNames = $dispCols ? array_column($dispCols->fetchAll(PDO::FETCH_ASSOC), 'name') : [];

            return $c0 !== false && $c0->fetchColumn() !== false
                && $c1 !== false && $c1->fetchColumn() !== false
                && $c2 !== false && $c2->fetchColumn() !== false
                && $c3 !== false && $c3->fetchColumn() !== false
                && $c4 !== false && $c4->fetchColumn() !== false
                && $c5 !== false && $c5->fetchColumn() !== false
                && in_array('fulfillment_dossier', $colNames, true)
                && in_array('selected_sku', $colNames, true)
                && in_array('shipping_zip', $custColNames, true)
                && in_array('desired_resolution', $dispColNames, true)
                && in_array('supplier_recovery_brl', $dispColNames, true);
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function resolveProductionMarkerFile(PDO $pdo): ?string
    {
        if (PHP_SAPI === 'cli' || !defined('DOMAIN_SYSTEM_ROOT')) {
            return null;
        }
        try {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
                return null;
            }
        } catch (Throwable $e) {
            return null;
        }
        return rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') . '/temp/schema_domain_drop_v2_14_1.ok';
    }

    private static function writeMarker(?string $markerFile): void
    {
        if ($markerFile === null) {
            return;
        }
        $dir = dirname($markerFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($markerFile, 'ok');
    }
}
