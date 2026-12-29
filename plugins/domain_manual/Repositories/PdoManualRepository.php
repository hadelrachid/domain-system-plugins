<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_manual\Repositories;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Plugins\domain_manual\Contracts\ManualRepositoryInterface;
use DomainSystem\Plugins\domain_manual\DTO\ManualArticleDto;
use PDO;

final class PdoManualRepository implements ManualRepositoryInterface
{
    private bool $schemaEnsured = false;
    private readonly PDO $pdo;

    public function __construct(DatabaseConnectionInterface|PDO $connection)
    {
        $this->pdo = $connection instanceof DatabaseConnectionInterface
            ? $connection->getPdo()
            : $connection;
    }

    public function ensureSchema(): void
    {
        if ($this->schemaEnsured) {
            return;
        }

        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $sql = <<<'SQL'
CREATE TABLE IF NOT EXISTS manual_articles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug VARCHAR(140) NOT NULL UNIQUE,
    plugin_slug VARCHAR(100) NOT NULL DEFAULT '',
    category VARCHAR(32) NOT NULL DEFAULT 'plugin',
    title VARCHAR(200) NOT NULL,
    subtitle VARCHAR(320) NOT NULL DEFAULT '',
    icon VARCHAR(16) NOT NULL DEFAULT '📘',
    admin_url VARCHAR(200) NOT NULL DEFAULT '',
    blocks_json LONGTEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'published',
    sort_order INTEGER NOT NULL DEFAULT 50,
    updated_at DATETIME NOT NULL
)
SQL;
        } else {
            $sql = <<<'SQL'
CREATE TABLE IF NOT EXISTS manual_articles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(140) NOT NULL UNIQUE,
    plugin_slug VARCHAR(100) NOT NULL DEFAULT '',
    category VARCHAR(32) NOT NULL DEFAULT 'plugin',
    title VARCHAR(200) NOT NULL,
    subtitle VARCHAR(320) NOT NULL DEFAULT '',
    icon VARCHAR(16) NOT NULL DEFAULT '📘',
    admin_url VARCHAR(200) NOT NULL DEFAULT '',
    blocks_json LONGTEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'published',
    sort_order INT NOT NULL DEFAULT 50,
    updated_at DATETIME NOT NULL,
    INDEX idx_manual_category (category, sort_order),
    INDEX idx_manual_plugin (plugin_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL;
        }

        $this->pdo->exec($sql);
        $this->schemaEnsured = true;
    }

    public function findAll(): array
    {
        $this->ensureSchema();
        $stmt = $this->pdo->query(
            'SELECT * FROM manual_articles ORDER BY category ASC, sort_order ASC, title ASC'
        );
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $out = [];
        foreach ($rows as $row) {
            $out[] = ManualArticleDto::fromRow($row);
        }
        return $out;
    }

    public function findBySlug(string $slug): ?ManualArticleDto
    {
        $this->ensureSchema();
        $norm = ManualArticleDto::normalizeSlug($slug);
        if ($norm === '') {
            return null;
        }

        $stmt = $this->pdo->prepare('SELECT * FROM manual_articles WHERE slug = :slug LIMIT 1');
        $stmt->execute([':slug' => $norm]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? ManualArticleDto::fromRow($row) : null;
    }

    public function findByPluginSlug(string $pluginSlug): ?ManualArticleDto
    {
        $this->ensureSchema();
        $norm = ManualArticleDto::normalizeSlug($pluginSlug);
        if ($norm === '') {
            return null;
        }

        $stmt = $this->pdo->prepare('SELECT * FROM manual_articles WHERE plugin_slug = :p OR slug = :s LIMIT 1');
        $stmt->execute([':p' => $norm, ':s' => $norm]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? ManualArticleDto::fromRow($row) : null;
    }

    public function save(ManualArticleDto $article): ManualArticleDto
    {
        $this->ensureSchema();
        $slug = ManualArticleDto::normalizeSlug($article->slug);
        if ($slug === '') {
            throw new \InvalidArgumentException('Slug do manual é obrigatório.');
        }

        $now = date('Y-m-d H:i:s');
        $blocksJson = json_encode($article->blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($blocksJson === false) {
            $blocksJson = '[]';
        }

        $existing = $this->findBySlug($slug);
        if ($existing !== null) {
            $stmt = $this->pdo->prepare(
                'UPDATE manual_articles SET plugin_slug = :plugin_slug, category = :category, title = :title, '
                . 'subtitle = :subtitle, icon = :icon, admin_url = :admin_url, blocks_json = :blocks_json, '
                . 'status = :status, sort_order = :sort_order, updated_at = :updated_at WHERE slug = :slug'
            );
            $stmt->execute([
                ':plugin_slug' => $article->pluginSlug,
                ':category'    => $article->category,
                ':title'       => $article->title,
                ':subtitle'    => $article->subtitle,
                ':icon'        => $article->icon,
                ':admin_url'   => $article->adminUrl,
                ':blocks_json' => $blocksJson,
                ':status'      => $article->status,
                ':sort_order'  => $article->sortOrder,
                ':updated_at'  => $now,
                ':slug'        => $slug,
            ]);
        } else {
            $stmt = $this->pdo->prepare(
                'INSERT INTO manual_articles (slug, plugin_slug, category, title, subtitle, icon, admin_url, blocks_json, status, sort_order, updated_at) '
                . 'VALUES (:slug, :plugin_slug, :category, :title, :subtitle, :icon, :admin_url, :blocks_json, :status, :sort_order, :updated_at)'
            );
            $stmt->execute([
                ':slug'        => $slug,
                ':plugin_slug' => $article->pluginSlug,
                ':category'    => $article->category,
                ':title'       => $article->title,
                ':subtitle'    => $article->subtitle,
                ':icon'        => $article->icon,
                ':admin_url'   => $article->adminUrl,
                ':blocks_json' => $blocksJson,
                ':status'      => $article->status,
                ':sort_order'  => $article->sortOrder,
                ':updated_at'  => $now,
            ]);
        }

        return $this->findBySlug($slug) ?? $article;
    }

    public function deleteBySlug(string $slug): bool
    {
        $this->ensureSchema();
        $norm = ManualArticleDto::normalizeSlug($slug);
        if ($norm === '') {
            return false;
        }
        $stmt = $this->pdo->prepare('DELETE FROM manual_articles WHERE slug = :slug');
        $stmt->execute([':slug' => $norm]);
        return $stmt->rowCount() > 0;
    }

    public function seedDefaultsIfEmpty(): void
    {
        $this->ensureSchema();
        $this->syncMissingOfficialManuals();
    }

    /**
     * Sincroniza manuais oficiais que ainda não existem no banco (não destrutivo:
     * jamais sobrescreve manuais já criados ou editados pelo administrador).
     */
    public function syncMissingOfficialManuals(): int
    {
        $this->ensureSchema();
        $inserted = 0;

        foreach (\DomainSystem\Plugins\domain_manual\Services\OfficialManualsCatalog::all() as $item) {
            $slug = ManualArticleDto::normalizeSlug((string)($item['slug'] ?? ''));
            if ($slug === '' || $this->findBySlug($slug) !== null) {
                continue;
            }
            $this->save(ManualArticleDto::fromRow($item));
            $inserted++;
        }

        return $inserted;
    }

    public function exportAll(): array
    {
        $articles = $this->findAll();
        return array_map(static fn (ManualArticleDto $a): array => $a->toArray(), $articles);
    }

    public function importBatch(array $items): int
    {
        $this->ensureSchema();
        $imported = 0;
        foreach ($items as $item) {
            if (!is_array($item) || empty($item['slug']) || empty($item['title'])) {
                continue;
            }
            $dto = ManualArticleDto::fromRow([
                'slug'        => (string)$item['slug'],
                'plugin_slug' => (string)($item['plugin_slug'] ?? ''),
                'category'    => (string)($item['category'] ?? 'plugin'),
                'title'       => (string)$item['title'],
                'subtitle'    => (string)($item['subtitle'] ?? ''),
                'icon'        => (string)($item['icon'] ?? '📘'),
                'admin_url'   => (string)($item['admin_url'] ?? ''),
                'blocks_json' => $item['blocks'] ?? ($item['blocks_json'] ?? []),
                'status'      => (string)($item['status'] ?? 'published'),
                'sort_order'  => (int)($item['sort_order'] ?? 50),
            ]);
            if ($dto->slug !== '') {
                $this->save($dto);
                $imported++;
            }
        }
        return $imported;
    }
}
