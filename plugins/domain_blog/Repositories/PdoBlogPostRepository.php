<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Repositories;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPostMetricsRepositoryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogPostRepositoryInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use PDO;

/**
 * Repositório PDO compatível com SQLite e MySQL/MariaDB para o DomainBlog (SRP / DIP).
 */
final class PdoBlogPostRepository implements BlogPostRepositoryInterface, BlogPostMetricsRepositoryInterface
{
    private bool $schemaEnsured = false;
    private readonly PDO $pdo;

    public function __construct(
        DatabaseConnectionInterface|PDO $connection
    ) {
        $this->pdo = $connection instanceof DatabaseConnectionInterface
            ? $connection->getPdo()
            : $connection;
    }

    public function save(BlogPostDto $post): int
    {
        $this->ensureSchema();

        $blocksJson = json_encode(
            array_map(static fn ($b) => $b->toArray(), $post->blocks),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ) ?: '[]';
        $tagsJson = json_encode($post->tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
        $now = date('Y-m-d H:i:s');
        $publishedAt = $post->publishedAt;
        if ($post->status === 'published' && ($publishedAt === null || $publishedAt === '')) {
            $publishedAt = $now;
        }

        $maxAttempts = 4;
        $attempt = 0;
        while (true) {
            $attempt++;
            $uniqueSlug = $this->resolveUniqueSlug($post->slug, $post->id);
            if ($attempt > 1) {
                $uniqueSlug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
            }

            try {
                if ($post->id !== null && $post->id > 0) {
                    $stmt = $this->pdo->prepare(
                        'UPDATE blog_posts SET type = :type, title = :title, slug = :slug, excerpt = :excerpt,
                         cover_image_url = :cover, category = :category, tags_json = :tags, blocks_json = :blocks,
                         status = :status, published_at = :pub_at, updated_at = :upd_at, linked_product_id = :linked_pid
                         WHERE id = :id'
                    );
                    $stmt->execute([
                        ':type'       => $post->type,
                        ':title'      => $post->title,
                        ':slug'       => $uniqueSlug,
                        ':excerpt'    => $post->excerpt,
                        ':cover'      => $post->coverImageUrl,
                        ':category'   => $post->category,
                        ':tags'       => $tagsJson,
                        ':blocks'     => $blocksJson,
                        ':status'     => $post->status,
                        ':pub_at'     => $publishedAt,
                        ':upd_at'     => $now,
                        ':linked_pid' => ($post->linkedProductId !== null && $post->linkedProductId > 0) ? $post->linkedProductId : null,
                        ':id'         => $post->id,
                    ]);
                    return $post->id;
                }

                $stmt = $this->pdo->prepare(
                    'INSERT INTO blog_posts (type, title, slug, excerpt, cover_image_url, category, tags_json, blocks_json, status, published_at, created_at, updated_at, linked_product_id)
                     VALUES (:type, :title, :slug, :excerpt, :cover, :category, :tags, :blocks, :status, :pub_at, :cre_at, :upd_at, :linked_pid)'
                );
                $stmt->execute([
                    ':type'       => $post->type,
                    ':title'      => $post->title,
                    ':slug'       => $uniqueSlug,
                    ':excerpt'    => $post->excerpt,
                    ':cover'      => $post->coverImageUrl,
                    ':category'   => $post->category,
                    ':tags'       => $tagsJson,
                    ':blocks'     => $blocksJson,
                    ':status'     => $post->status,
                    ':pub_at'     => $publishedAt,
                    ':cre_at'     => $now,
                    ':upd_at'     => $now,
                    ':linked_pid' => ($post->linkedProductId !== null && $post->linkedProductId > 0) ? $post->linkedProductId : null,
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

    public function findById(int $id): ?BlogPostDto
    {
        $this->ensureSchema();
        $stmt = $this->pdo->prepare('SELECT * FROM blog_posts WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? BlogPostDto::fromRow($row) : null;
    }

    public function findBySlug(string $slug, ?string $type = null): ?BlogPostDto
    {
        $this->ensureSchema();
        if ($type !== null && $type !== '') {
            $stmt = $this->pdo->prepare('SELECT * FROM blog_posts WHERE slug = :slug AND type = :type LIMIT 1');
            $stmt->execute([':slug' => $slug, ':type' => $type]);
        } else {
            $stmt = $this->pdo->prepare('SELECT * FROM blog_posts WHERE slug = :slug LIMIT 1');
            $stmt->execute([':slug' => $slug]);
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? BlogPostDto::fromRow($row) : null;
    }

    public function listPublished(array $filters = [], int $limit = 20, int $offset = 0): array
    {
        $filters['status'] = 'published';
        return $this->listAll($filters, $limit, $offset);
    }

    public function listAll(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        $this->ensureSchema();
        [$where, $params] = $this->buildFilterWhere($filters);

        $sql = 'SELECT * FROM blog_posts';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY COALESCE(published_at, created_at) DESC, id DESC LIMIT ' . max(1, min(200, $limit)) . ' OFFSET ' . max(0, $offset);

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $result = [];
        foreach ($rows as $r) {
            if (is_array($r)) {
                $result[] = BlogPostDto::fromRow($r);
            }
        }
        return $result;
    }

    public function countPublished(array $filters = []): int
    {
        $this->ensureSchema();
        $filters['status'] = 'published';
        [$where, $params] = $this->buildFilterWhere($filters);

        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM blog_posts WHERE ' . implode(' AND ', $where));
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public function countByCategories(bool $onlyPublished = false): array
    {
        $this->ensureSchema();
        $sql = 'SELECT category, COUNT(*) AS total FROM blog_posts';
        if ($onlyPublished) {
            $sql .= " WHERE status = 'published' AND type = 'article'";
        }
        $sql .= ' GROUP BY category';

        $stmt = $this->pdo->query($sql);
        $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        $counts = [];
        foreach ($rows as $row) {
            $key = mb_strtolower(trim((string)($row['category'] ?? '')), 'UTF-8');
            if ($key !== '') {
                $counts[$key] = ($counts[$key] ?? 0) + (int)($row['total'] ?? 0);
            }
        }
        return $counts;
    }

    /**
     * Constrói cláusula WHERE e parâmetros distintos (compatível com MySQL native prepares sem HY093).
     *
     * @param array<string, mixed> $filters
     * @return array{0: list<string>, 1: array<string, mixed>}
     */
    private function buildFilterWhere(array $filters): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['status'])) {
            $where[] = 'status = :status';
            $params[':status'] = (string)$filters['status'];
        }
        if (!empty($filters['type'])) {
            $where[] = 'type = :type';
            $params[':type'] = (string)$filters['type'];
        }
        if (!empty($filters['category'])) {
            $where[] = 'LOWER(category) = LOWER(:category)';
            $params[':category'] = trim((string)$filters['category']);
        }
        if (!empty($filters['q'])) {
            $qTerm = '%' . trim((string)$filters['q']) . '%';
            $where[] = '(LOWER(title) LIKE LOWER(:q_title) OR LOWER(COALESCE(excerpt, \'\')) LIKE LOWER(:q_excerpt))';
            $params[':q_title'] = $qTerm;
            $params[':q_excerpt'] = $qTerm;
        }

        return [$where, $params];
    }

    public function listRelated(int $excludeId, string $category, int $limit = 3): array
    {
        $this->ensureSchema();
        $limit = max(1, min(12, $limit));
        $stmt = $this->pdo->prepare(
            "SELECT * FROM blog_posts
             WHERE status = 'published' AND type = 'article' AND id != :exclude AND LOWER(category) = LOWER(:cat)
             ORDER BY COALESCE(published_at, created_at) DESC, id DESC
             LIMIT {$limit}"
        );
        $stmt->execute([':exclude' => $excludeId, ':cat' => trim($category)]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $out = [];
        foreach ($rows as $r) {
            if (is_array($r)) {
                $out[] = BlogPostDto::fromRow($r);
            }
        }
        return $out;
    }

    public function delete(int $id): bool
    {
        $this->ensureSchema();
        $stmt = $this->pdo->prepare('DELETE FROM blog_posts WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    private function resolveUniqueSlug(string $baseSlug, ?int $ignoreId = null): string
    {
        $normalizedBase = trim($baseSlug) !== '' ? trim($baseSlug) : 'post';
        $candidate = $normalizedBase;
        $suffix = 2;

        while (true) {
            if ($ignoreId !== null && $ignoreId > 0) {
                $stmt = $this->pdo->prepare('SELECT id FROM blog_posts WHERE slug = :slug AND id != :id LIMIT 1');
                $stmt->execute([':slug' => $candidate, ':id' => $ignoreId]);
            } else {
                $stmt = $this->pdo->prepare('SELECT id FROM blog_posts WHERE slug = :slug LIMIT 1');
                $stmt->execute([':slug' => $candidate]);
            }
            if ($stmt->fetchColumn() === false) {
                return $candidate;
            }
            $candidate = $normalizedBase . '-' . $suffix;
            $suffix++;
        }
    }

    public function renameCategory(string $oldName, string $newName): int
    {
        $this->ensureSchema();
        $old = trim($oldName);
        $new = trim($newName);
        if ($old === '' || $new === '' || $old === $new) {
            return 0;
        }
        $stmt = $this->pdo->prepare('UPDATE blog_posts SET category = :new, updated_at = :now WHERE category = :old');
        $stmt->execute([
            ':new' => $new,
            ':now' => date('Y-m-d H:i:s'),
            ':old' => $old,
        ]);
        return $stmt->rowCount();
    }

    public function incrementViews(int $postId): void
    {
        if ($postId <= 0) {
            return;
        }
        $this->ensureSchema();
        $stmt = $this->pdo->prepare(
            "UPDATE blog_posts SET views_count = COALESCE(views_count, 0) + 1 WHERE id = :id AND status = 'published'"
        );
        $stmt->execute([':id' => $postId]);
    }

    public function incrementOfferClicks(int $postId): void
    {
        if ($postId <= 0) {
            return;
        }
        $this->ensureSchema();
        $stmt = $this->pdo->prepare(
            "UPDATE blog_posts SET offer_clicks_count = COALESCE(offer_clicks_count, 0) + 1 WHERE id = :id AND status = 'published'"
        );
        $stmt->execute([':id' => $postId]);
    }

    public function resetMetrics(?int $postId = null): int
    {
        $this->ensureSchema();
        if ($postId !== null && $postId > 0) {
            $stmt = $this->pdo->prepare(
                'UPDATE blog_posts SET views_count = 0, offer_clicks_count = 0 WHERE id = :id'
            );
            $stmt->execute([':id' => $postId]);
            return $stmt->rowCount();
        }
        $stmt = $this->pdo->prepare(
            'UPDATE blog_posts SET views_count = 0, offer_clicks_count = 0 WHERE views_count > 0 OR offer_clicks_count > 0'
        );
        $stmt->execute();
        return $stmt->rowCount();
    }

    private function ensureSchema(): void
    {
        if ($this->schemaEnsured) {
            return;
        }
        $driver = strtolower((string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $markerFile = null;
        if ($driver !== 'sqlite' && defined('DOMAIN_SYSTEM_ROOT')) {
            $markerFile = DOMAIN_SYSTEM_ROOT . '/storage/cache/domain_blog_posts_schema_v3.ok';
            if (is_file($markerFile)) {
                $this->schemaEnsured = true;
                return;
            }
        }
        if ($driver === 'sqlite') {
            if (method_exists($this->pdo, 'sqliteCreateFunction')) {
                $this->pdo->sqliteCreateFunction(
                    'LOWER',
                    static fn (?string $s): ?string => $s === null ? null : mb_strtolower($s, 'UTF-8'),
                    1
                );
            }
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS blog_posts (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    type VARCHAR(32) NOT NULL DEFAULT \'article\',
                    title VARCHAR(255) NOT NULL,
                    slug VARCHAR(180) NOT NULL UNIQUE,
                    excerpt TEXT NULL,
                    cover_image_url TEXT NULL,
                    category VARCHAR(120) NOT NULL DEFAULT \'Geral\',
                    tags_json TEXT NULL,
                    blocks_json LONGTEXT NOT NULL,
                    status VARCHAR(32) NOT NULL DEFAULT \'draft\',
                    published_at DATETIME NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL,
                    linked_product_id INTEGER NULL,
                    views_count INTEGER NOT NULL DEFAULT 0,
                    offer_clicks_count INTEGER NOT NULL DEFAULT 0
                )'
            );
            foreach ([
                'ALTER TABLE blog_posts ADD COLUMN linked_product_id INTEGER NULL',
                'ALTER TABLE blog_posts ADD COLUMN views_count INTEGER NOT NULL DEFAULT 0',
                'ALTER TABLE blog_posts ADD COLUMN offer_clicks_count INTEGER NOT NULL DEFAULT 0',
            ] as $alterSql) {
                try {
                    $this->pdo->exec($alterSql);
                } catch (\Throwable) {
                }
            }
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_blog_status_type ON blog_posts (status, type)');
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_blog_category ON blog_posts (category)');
            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_blog_linked_product ON blog_posts (linked_product_id)');
        } else {
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS blog_posts (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    type VARCHAR(32) NOT NULL DEFAULT \'article\',
                    title VARCHAR(255) NOT NULL,
                    slug VARCHAR(180) NOT NULL UNIQUE,
                    excerpt TEXT NULL,
                    cover_image_url TEXT NULL,
                    category VARCHAR(120) NOT NULL DEFAULT \'Geral\',
                    tags_json TEXT NULL,
                    blocks_json LONGTEXT NOT NULL,
                    status VARCHAR(32) NOT NULL DEFAULT \'draft\',
                    published_at DATETIME NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL,
                    linked_product_id INT UNSIGNED NULL,
                    views_count INT UNSIGNED NOT NULL DEFAULT 0,
                    offer_clicks_count INT UNSIGNED NOT NULL DEFAULT 0,
                    INDEX idx_blog_status_type (status, type),
                    INDEX idx_blog_category (category),
                    INDEX idx_blog_linked_product (linked_product_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
            foreach ([
                'ALTER TABLE blog_posts ADD COLUMN linked_product_id INT UNSIGNED NULL',
                'ALTER TABLE blog_posts ADD COLUMN views_count INT UNSIGNED NOT NULL DEFAULT 0',
                'ALTER TABLE blog_posts ADD COLUMN offer_clicks_count INT UNSIGNED NOT NULL DEFAULT 0',
                'ALTER TABLE blog_posts ADD INDEX idx_blog_linked_product (linked_product_id)',
            ] as $alterSql) {
                try {
                    $this->pdo->exec($alterSql);
                } catch (\Throwable) {
                }
            }
        }
        $this->schemaEnsured = true;
        if ($markerFile !== null) {
            @mkdir(dirname($markerFile), 0775, true);
            @file_put_contents($markerFile, date('c'));
        }
    }
}
