<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Repositories;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Plugins\commerce\Contracts\CartRepositoryInterface;
use PDO;
use Throwable;

/**
 * Repositório PDO do carrinho de compras (ANSI SQL compatível com SQLite e MySQL).
 */
class PdoCartRepository implements CartRepositoryInterface
{
    private PDO $pdo;
    /** @var \WeakMap<PDO, bool>|null */
    private static ?\WeakMap $ensuredConnections = null;

    public function __construct(DatabaseConnectionInterface|PDO $connection, bool $autoEnsureSchema = true)
    {
        $this->pdo = $connection instanceof DatabaseConnectionInterface
            ? $connection->getPdo()
            : $connection;

        if ($autoEnsureSchema) {
            $this->ensureTables();
        }
    }

    public function ensureTables(): void
    {
        if (self::$ensuredConnections === null) {
            self::$ensuredConnections = new \WeakMap();
        }
        if (isset(self::$ensuredConnections[$this->pdo])) {
            return;
        }

        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        try {
            if ($driver === 'mysql') {
                $this->pdo->exec("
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
                $this->pdo->exec("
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
            } else {
                $this->pdo->exec("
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
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_cart_user ON commerce_carts (user_id, status)');
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_cart_session ON commerce_carts (session_key, status)');

                $this->pdo->exec("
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
                $this->pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS uq_commerce_cart_item ON commerce_cart_items (cart_id, item_type, item_id, sku)');
                $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_commerce_ci_cart ON commerce_cart_items (cart_id)');
            }

            self::$ensuredConnections[$this->pdo] = true;
        } catch (Throwable $e) {
            error_log('[PdoCartRepository] Falha ao garantir tabelas de carrinho: ' . $e->getMessage());
        }
    }

    public function findCartById(string $cartId): ?array
    {
        $this->ensureTables();
        $stmt = $this->pdo->prepare('SELECT * FROM commerce_carts WHERE id = ? LIMIT 1');
        $stmt->execute([$cartId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function findActiveCartByUser(int $userId, ?string $storeScope = null): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $this->ensureTables();
        $now = date('Y-m-d H:i:s');

        if ($storeScope !== null && $storeScope !== '') {
            $stmt = $this->pdo->prepare("
                SELECT * FROM commerce_carts
                WHERE user_id = :uid
                  AND status = 'active'
                  AND store_scope = :scope
                  AND (expires_at IS NULL OR expires_at > :now)
                ORDER BY updated_at DESC
                LIMIT 1
            ");
            $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':scope', $storeScope, PDO::PARAM_STR);
            $stmt->bindValue(':now', $now, PDO::PARAM_STR);
        } else {
            $stmt = $this->pdo->prepare("
                SELECT * FROM commerce_carts
                WHERE user_id = :uid
                  AND status = 'active'
                  AND (expires_at IS NULL OR expires_at > :now)
                ORDER BY updated_at DESC
                LIMIT 1
            ");
            $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':now', $now, PDO::PARAM_STR);
        }

        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function findActiveCartBySession(string $sessionKey, ?string $storeScope = null): ?array
    {
        $cleanKey = trim($sessionKey);
        if ($cleanKey === '') {
            return null;
        }
        $this->ensureTables();
        $now = date('Y-m-d H:i:s');

        if ($storeScope !== null && $storeScope !== '') {
            $stmt = $this->pdo->prepare("
                SELECT * FROM commerce_carts
                WHERE session_key = :skey
                  AND status = 'active'
                  AND store_scope = :scope
                  AND (expires_at IS NULL OR expires_at > :now)
                ORDER BY updated_at DESC
                LIMIT 1
            ");
            $stmt->bindValue(':skey', $cleanKey, PDO::PARAM_STR);
            $stmt->bindValue(':scope', $storeScope, PDO::PARAM_STR);
            $stmt->bindValue(':now', $now, PDO::PARAM_STR);
        } else {
            $stmt = $this->pdo->prepare("
                SELECT * FROM commerce_carts
                WHERE session_key = :skey
                  AND status = 'active'
                  AND (expires_at IS NULL OR expires_at > :now)
                ORDER BY updated_at DESC
                LIMIT 1
            ");
            $stmt->bindValue(':skey', $cleanKey, PDO::PARAM_STR);
            $stmt->bindValue(':now', $now, PDO::PARAM_STR);
        }

        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function createCart(array $data): string
    {
        $this->ensureTables();
        $now = date('Y-m-d H:i:s');
        $cartId = (string)($data['id'] ?? ('cart_' . bin2hex(random_bytes(12))));
        $userId = isset($data['user_id']) && (int)$data['user_id'] > 0 ? (int)$data['user_id'] : null;
        $sessionKey = isset($data['session_key']) && trim((string)$data['session_key']) !== ''
            ? trim((string)$data['session_key'])
            : null;
        $storeScope = trim((string)($data['store_scope'] ?? 'default')) ?: 'default';
        $currency = strtoupper(trim((string)($data['currency'] ?? 'BRL'))) ?: 'BRL';
        $status = trim((string)($data['status'] ?? 'active')) ?: 'active';
        $expiresAt = isset($data['expires_at']) && is_string($data['expires_at'])
            ? $data['expires_at']
            : date('Y-m-d H:i:s', time() + 7 * 86400);

        $stmt = $this->pdo->prepare("
            INSERT INTO commerce_carts (
                id, user_id, session_key, store_scope, currency, status, expires_at, created_at, updated_at
            ) VALUES (:id, :user_id, :session_key, :store_scope, :currency, :status, :expires_at, :created_at, :updated_at)
        ");
        $stmt->bindValue(':id', $cartId, PDO::PARAM_STR);
        $stmt->bindValue(':user_id', $userId, $userId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':session_key', $sessionKey, $sessionKey === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':store_scope', $storeScope, PDO::PARAM_STR);
        $stmt->bindValue(':currency', $currency, PDO::PARAM_STR);
        $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        $stmt->bindValue(':expires_at', $expiresAt, PDO::PARAM_STR);
        $stmt->bindValue(':created_at', $now, PDO::PARAM_STR);
        $stmt->bindValue(':updated_at', $now, PDO::PARAM_STR);
        $stmt->execute();

        return $cartId;
    }

    public function getItems(string $cartId): array
    {
        $this->ensureTables();
        $stmt = $this->pdo->prepare('SELECT * FROM commerce_cart_items WHERE cart_id = ? ORDER BY id ASC');
        $stmt->execute([$cartId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($rows as &$row) {
            $row['id'] = (int)($row['id'] ?? 0);
            $row['item_id'] = (int)($row['item_id'] ?? 0);
            $row['quantity'] = max(1, (int)($row['quantity'] ?? 1));
            $row['unit_price'] = round((float)($row['unit_price'] ?? 0.0), 2);
            $row['subtotal'] = round($row['unit_price'] * $row['quantity'], 2);
            $decoded = !empty($row['metadata_json']) && is_string($row['metadata_json'])
                ? json_decode($row['metadata_json'], true)
                : null;
            $row['metadata'] = is_array($decoded) ? $decoded : [];
        }
        unset($row);

        return $rows;
    }

    public function upsertItem(string $cartId, array $item, bool $replaceQuantity = false): void
    {
        $this->ensureTables();
        $now = date('Y-m-d H:i:s');
        $itemType = trim((string)($item['item_type'] ?? 'course'));
        $itemId = (int)($item['item_id'] ?? 0);
        $sku = trim((string)($item['sku'] ?? ''));
        $title = trim((string)($item['title'] ?? ''));
        $unitPrice = round((float)($item['unit_price'] ?? 0.0), 2);
        $qty = max(1, (int)($item['quantity'] ?? 1));
        $currency = strtoupper(trim((string)($item['currency'] ?? 'BRL'))) ?: 'BRL';
        $quotedAt = (string)($item['quoted_at'] ?? $now);

        $metaJson = null;
        if (isset($item['metadata']) && is_array($item['metadata'])) {
            $metaJson = json_encode($item['metadata'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } elseif (isset($item['metadata_json']) && is_string($item['metadata_json'])) {
            $metaJson = $item['metadata_json'];
        }

        // Consulta prévia + UPDATE/INSERT ANSI SQL (evita VALUES() depreciado no MySQL 8 e suporta SQLite)
        $find = $this->pdo->prepare('
            SELECT id, quantity, title, unit_price, metadata_json
            FROM commerce_cart_items
            WHERE cart_id = ? AND item_type = ? AND item_id = ? AND sku = ?
            LIMIT 1
        ');
        $find->execute([$cartId, $itemType, $itemId, $sku]);
        $existing = $find->fetch(PDO::FETCH_ASSOC);

        if (is_array($existing)) {
            $newQty = $replaceQuantity ? $qty : ((int)$existing['quantity'] + $qty);
            $finalTitle = $title !== '' ? $title : (string)$existing['title'];
            $finalPrice = $unitPrice > 0.0 ? $unitPrice : round((float)$existing['unit_price'], 2);
            $finalMeta = $metaJson !== null ? $metaJson : $existing['metadata_json'];

            $upd = $this->pdo->prepare('
                UPDATE commerce_cart_items
                SET quantity = :qty,
                    title = :title,
                    unit_price = :unit_price,
                    currency = :currency,
                    quoted_at = :quoted_at,
                    metadata_json = :meta,
                    updated_at = :updated_at
                WHERE id = :id
            ');
            $upd->bindValue(':qty', $newQty, PDO::PARAM_INT);
            $upd->bindValue(':title', $finalTitle, PDO::PARAM_STR);
            $upd->bindValue(':unit_price', $finalPrice);
            $upd->bindValue(':currency', $currency, PDO::PARAM_STR);
            $upd->bindValue(':quoted_at', $quotedAt, PDO::PARAM_STR);
            $upd->bindValue(':meta', $finalMeta, $finalMeta === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $upd->bindValue(':updated_at', $now, PDO::PARAM_STR);
            $upd->bindValue(':id', (int)$existing['id'], PDO::PARAM_INT);
            $upd->execute();
        } else {
            try {
                $ins = $this->pdo->prepare('
                    INSERT INTO commerce_cart_items (
                        cart_id, item_type, item_id, sku, title, unit_price, quantity, currency, quoted_at, metadata_json, created_at, updated_at
                    ) VALUES (:cart_id, :item_type, :item_id, :sku, :title, :unit_price, :qty, :currency, :quoted_at, :meta, :created_at, :updated_at)
                ');
                $ins->bindValue(':cart_id', $cartId, PDO::PARAM_STR);
                $ins->bindValue(':item_type', $itemType, PDO::PARAM_STR);
                $ins->bindValue(':item_id', $itemId, PDO::PARAM_INT);
                $ins->bindValue(':sku', $sku, PDO::PARAM_STR);
                $ins->bindValue(':title', $title, PDO::PARAM_STR);
                $ins->bindValue(':unit_price', $unitPrice);
                $ins->bindValue(':qty', $qty, PDO::PARAM_INT);
                $ins->bindValue(':currency', $currency, PDO::PARAM_STR);
                $ins->bindValue(':quoted_at', $quotedAt, PDO::PARAM_STR);
                $ins->bindValue(':meta', $metaJson, $metaJson === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
                $ins->bindValue(':created_at', $now, PDO::PARAM_STR);
                $ins->bindValue(':updated_at', $now, PDO::PARAM_STR);
                $ins->execute();
            } catch (\PDOException $e) {
                $sqlState = (string)$e->getCode();
                if ($sqlState === '23000' || $sqlState === '23505') {
                    // Corrida simultânea na constraint UNIQUE: atualiza somando atomicamente
                    $retryUpd = $this->pdo->prepare('
                        UPDATE commerce_cart_items
                        SET quantity = ' . ($replaceQuantity ? ':qty' : 'quantity + :qty') . ',
                            quoted_at = :quoted_at,
                            updated_at = :updated_at
                        WHERE cart_id = :cart_id AND item_type = :item_type AND item_id = :item_id AND sku = :sku
                    ');
                    $retryUpd->bindValue(':qty', $qty, PDO::PARAM_INT);
                    $retryUpd->bindValue(':quoted_at', $quotedAt, PDO::PARAM_STR);
                    $retryUpd->bindValue(':updated_at', $now, PDO::PARAM_STR);
                    $retryUpd->bindValue(':cart_id', $cartId, PDO::PARAM_STR);
                    $retryUpd->bindValue(':item_type', $itemType, PDO::PARAM_STR);
                    $retryUpd->bindValue(':item_id', $itemId, PDO::PARAM_INT);
                    $retryUpd->bindValue(':sku', $sku, PDO::PARAM_STR);
                    $retryUpd->execute();
                } else {
                    throw $e;
                }
            }
        }

        $touch = $this->pdo->prepare('UPDATE commerce_carts SET updated_at = ? WHERE id = ?');
        $touch->execute([$now, $cartId]);
    }

    public function removeItem(string $cartId, string $itemType, int $itemId, string $sku = ''): bool
    {
        $this->ensureTables();
        $stmt = $this->pdo->prepare('
            DELETE FROM commerce_cart_items
            WHERE cart_id = :cart_id AND item_type = :item_type AND item_id = :item_id AND sku = :sku
        ');
        $stmt->bindValue(':cart_id', $cartId, PDO::PARAM_STR);
        $stmt->bindValue(':item_type', trim($itemType), PDO::PARAM_STR);
        $stmt->bindValue(':item_id', $itemId, PDO::PARAM_INT);
        $stmt->bindValue(':sku', trim($sku), PDO::PARAM_STR);
        $stmt->execute();

        $touch = $this->pdo->prepare('UPDATE commerce_carts SET updated_at = ? WHERE id = ?');
        $touch->execute([date('Y-m-d H:i:s'), $cartId]);

        return $stmt->rowCount() > 0;
    }

    public function clearItems(string $cartId): void
    {
        $this->ensureTables();
        $stmt = $this->pdo->prepare('DELETE FROM commerce_cart_items WHERE cart_id = ?');
        $stmt->execute([$cartId]);

        $touch = $this->pdo->prepare('UPDATE commerce_carts SET updated_at = ? WHERE id = ?');
        $touch->execute([date('Y-m-d H:i:s'), $cartId]);
    }

    public function updateCartScope(string $cartId, string $storeScope): bool
    {
        $this->ensureTables();
        $stmt = $this->pdo->prepare('UPDATE commerce_carts SET store_scope = ?, updated_at = ? WHERE id = ?');
        return $stmt->execute([trim($storeScope) ?: 'default', date('Y-m-d H:i:s'), $cartId]);
    }

    public function assignCartToUser(string $cartId, int $userId): bool
    {
        $this->ensureTables();
        $stmt = $this->pdo->prepare('UPDATE commerce_carts SET user_id = :uid, updated_at = :now WHERE id = :id');
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':now', date('Y-m-d H:i:s'), PDO::PARAM_STR);
        $stmt->bindValue(':id', $cartId, PDO::PARAM_STR);
        return $stmt->execute();
    }

    public function updateCartStatus(string $cartId, string $status): bool
    {
        $this->ensureTables();
        $allowed = in_array($status, ['active', 'converted', 'abandoned'], true) ? $status : 'abandoned';
        $stmt = $this->pdo->prepare('UPDATE commerce_carts SET status = ?, updated_at = ? WHERE id = ?');
        return $stmt->execute([$allowed, date('Y-m-d H:i:s'), $cartId]);
    }

    public function purgeExpiredCarts(?string $now = null): int
    {
        $this->ensureTables();
        $refNow = $now ?? date('Y-m-d H:i:s');

        $find = $this->pdo->prepare("
            SELECT id FROM commerce_carts
            WHERE status = 'active'
              AND expires_at IS NOT NULL
              AND expires_at < ?
        ");
        $find->execute([$refNow]);
        $expiredIds = $find->fetchAll(PDO::FETCH_COLUMN) ?: [];

        if ($expiredIds === []) {
            return 0;
        }

        $delItems = $this->pdo->prepare('DELETE FROM commerce_cart_items WHERE cart_id = ?');
        $markAbandoned = $this->pdo->prepare("UPDATE commerce_carts SET status = 'abandoned', updated_at = ? WHERE id = ?");

        foreach ($expiredIds as $id) {
            $delItems->execute([(string)$id]);
            $markAbandoned->execute([$refNow, (string)$id]);
        }

        return count($expiredIds);
    }
}
