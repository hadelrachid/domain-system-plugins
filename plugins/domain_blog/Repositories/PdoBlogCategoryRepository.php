<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Repositories;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogCategoryRepositoryInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto;
use PDO;

/**
 * Repositório PDO (SQLite + MySQL/MariaDB) de Categorias Editoriais do DomainBlog (SRP / DIP).
 */
final class PdoBlogCategoryRepository implements BlogCategoryRepositoryInterface
{
    private bool $schemaEnsured = false;
    private readonly PDO $pdo;

    public function __construct(
        DatabaseConnectionInterface|PDO $connection,
        private readonly bool $seedDefaultsOnEmpty = true
    ) {
        $this->pdo = $connection instanceof DatabaseConnectionInterface
            ? $connection->getPdo()
            : $connection;
    }

    public function save(BlogCategoryDto $category): int
    {
        $this->ensureSchema();

        $name = trim($category->name);
        $baseSlug = trim($category->slug) !== '' ? BlogCategoryDto::generateSlug($category->slug) : BlogCategoryDto::generateSlug($name);
        $color = BlogCategoryDto::sanitizeColor($category->color);

        $maxAttempts = 4;
        $attempt = 0;
        while (true) {
            $attempt++;
            $uniqueSlug = $this->resolveUniqueSlug($baseSlug, $category->id);
            if ($attempt > 1) {
                $uniqueSlug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
            }

            try {
                if ($category->id !== null && $category->id > 0) {
                    $stmt = $this->pdo->prepare(
                        'UPDATE blog_categories SET name = :name, slug = :slug, description = :desc, color = :color WHERE id = :id'
                    );
                    $stmt->execute([
                        ':name'  => $name,
                        ':slug'  => $uniqueSlug,
                        ':desc'  => $category->description,
                        ':color' => $color,
                        ':id'    => $category->id,
                    ]);
                    return $category->id;
                }

                $stmt = $this->pdo->prepare(
                    'INSERT INTO blog_categories (name, slug, description, color, created_at) VALUES (:name, :slug, :desc, :color, :cre_at)'
                );
                $stmt->execute([
                    ':name'   => $name,
                    ':slug'   => $uniqueSlug,
                    ':desc'   => $category->description,
                    ':color'  => $color,
                    ':cre_at' => date('Y-m-d H:i:s'),
                ]);

                return (int)$this->pdo->lastInsertId();
            } catch (\PDOException $e) {
                $sqlState = (string)$e->getCode();
                $isUniqueCollision = in_array($sqlState, ['23000', '23505'], true)
                    || str_contains(strtolower($e->getMessage()), 'unique');
                if ($isUniqueCollision && $attempt < $maxAttempts) {
                    continue;
                }
                throw $e;
            }
        }
    }

    public function findById(int $id): ?BlogCategoryDto
    {
        $this->ensureSchema();
        $stmt = $this->pdo->prepare('SELECT * FROM blog_categories WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? BlogCategoryDto::fromRow($row) : null;
    }

    public function findBySlug(string $slug): ?BlogCategoryDto
    {
        $this->ensureSchema();
        $stmt = $this->pdo->prepare('SELECT * FROM blog_categories WHERE slug = :slug LIMIT 1');
        $stmt->execute([':slug' => trim($slug)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? BlogCategoryDto::fromRow($row) : null;
    }

    public function findByName(string $name): ?BlogCategoryDto
    {
        $this->ensureSchema();
        $stmt = $this->pdo->prepare('SELECT * FROM blog_categories WHERE LOWER(name) = LOWER(:name) LIMIT 1');
        $stmt->execute([':name' => trim($name)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? BlogCategoryDto::fromRow($row) : null;
    }

    public function listAll(): array
    {
        $this->ensureSchema();
        $stmt = $this->pdo->query('SELECT * FROM blog_categories ORDER BY name ASC');
        $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

        $out = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $out[] = BlogCategoryDto::fromRow($row);
            }
        }
        return $out;
    }

    public function delete(int $id): bool
    {
        $this->ensureSchema();
        $stmt = $this->pdo->prepare('DELETE FROM blog_categories WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    private function resolveUniqueSlug(string $baseSlug, ?int $ignoreId = null): string
    {
        $normalizedBase = trim($baseSlug) !== '' ? trim($baseSlug) : 'categoria';
        $candidate = $normalizedBase;
        $suffix = 2;
        while (true) {
            if ($ignoreId !== null && $ignoreId > 0) {
                $stmt = $this->pdo->prepare('SELECT id FROM blog_categories WHERE slug = :slug AND id != :id LIMIT 1');
                $stmt->execute([':slug' => $candidate, ':id' => $ignoreId]);
            } else {
                $stmt = $this->pdo->prepare('SELECT id FROM blog_categories WHERE slug = :slug LIMIT 1');
                $stmt->execute([':slug' => $candidate]);
            }
            if ($stmt->fetchColumn() === false) {
                return $candidate;
            }
            $candidate = $normalizedBase . '-' . $suffix;
            $suffix++;
        }
    }

    private function ensureSchema(): void
    {
        if ($this->schemaEnsured) {
            return;
        }
        $driver = strtolower((string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $markerFile = null;
        if ($driver !== 'sqlite' && defined('DOMAIN_SYSTEM_ROOT')) {
            $markerFile = DOMAIN_SYSTEM_ROOT . '/storage/cache/domain_blog_categories_schema_v1.ok';
            if (is_file($markerFile)) {
                $this->schemaEnsured = true;
                return;
            }
        }
        $tableAlreadyExisted = $this->tableExists($driver);

        if ($driver === 'sqlite') {
            if (method_exists($this->pdo, 'sqliteCreateFunction')) {
                $this->pdo->sqliteCreateFunction(
                    'LOWER',
                    static fn (?string $s): ?string => $s === null ? null : mb_strtolower($s, 'UTF-8'),
                    1
                );
            }
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS blog_categories (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    name VARCHAR(120) NOT NULL,
                    slug VARCHAR(140) NOT NULL UNIQUE,
                    description TEXT NULL,
                    color VARCHAR(16) NOT NULL DEFAULT \'#d97706\',
                    created_at DATETIME NOT NULL
                )'
            );
        } else {
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS blog_categories (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(120) NOT NULL,
                    slug VARCHAR(140) NOT NULL UNIQUE,
                    description TEXT NULL,
                    color VARCHAR(16) NOT NULL DEFAULT \'#d97706\',
                    created_at DATETIME NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
        }
        $this->schemaEnsured = true;

        // Seed inicial roda apenas na primeira criação da tabela (evita re-seed infinito se admin apagar todas)
        if ($this->seedDefaultsOnEmpty && !$tableAlreadyExisted) {
            $defaults = [
                ['Eletrônicos & Tech', 'eletronicos-tech', 'Reviews e guias de fones, gadgets, projetores e smartphones.', '#2563eb'],
                ['Moda & Roupas', 'moda-roupas', 'Tendências, leggings, moda íntima, meias e estilo do dia a dia.', '#db2777'],
                ['Pet Shop', 'pet-shop', 'Dicas e reviews de coleiras, peitorais e acessórios para cães e gatos.', '#059669'],
                ['Casa & Ferramentas', 'casa-ferramentas', 'Organização, casa inteligente e utilidades práticas.', '#d97706'],
                ['Guias de Compra', 'guias-de-compra', 'Comparativos honestos para escolher o melhor custo-benefício.', '#7c3aed'],
            ];
            $now = date('Y-m-d H:i:s');
            $insertSql = $driver === 'sqlite'
                ? 'INSERT OR IGNORE INTO blog_categories (name, slug, description, color, created_at) VALUES (:n, :s, :d, :c, :t)'
                : 'INSERT IGNORE INTO blog_categories (name, slug, description, color, created_at) VALUES (:n, :s, :d, :c, :t)';
            $stmt = $this->pdo->prepare($insertSql);
            foreach ($defaults as [$n, $s, $d, $c]) {
                $stmt->execute([':n' => $n, ':s' => $s, ':d' => $d, ':c' => $c, ':t' => $now]);
            }
        }

        if ($markerFile !== null) {
            @mkdir(dirname($markerFile), 0775, true);
            @file_put_contents($markerFile, date('c'));
        }
    }

    private function tableExists(string $driver): bool
    {
        try {
            if ($driver === 'sqlite') {
                $stmt = $this->pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'blog_categories' LIMIT 1");
                return $stmt !== false && $stmt->fetchColumn() !== false;
            }
            $stmt = $this->pdo->query("SHOW TABLES LIKE 'blog_categories'");
            return $stmt !== false && $stmt->fetchColumn() !== false;
        } catch (\Throwable) {
            return false;
        }
    }
}
