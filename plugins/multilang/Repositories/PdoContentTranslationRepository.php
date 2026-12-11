<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Repositories;

use DomainSystem\Plugins\multilang\Contracts\ContentTranslationRepositoryInterface;
use PDO;

/**
 * Repositório PDO de traduções de catálogo (`multilang_content_translations`).
 * Compatível com SQLite e MySQL, com criação idempotente de schema.
 */
final class PdoContentTranslationRepository implements ContentTranslationRepositoryInterface
{
    private bool $schemaEnsured = false;

    public function __construct(
        private readonly PDO $pdo
    ) {
    }

    public function find(string $entityType, string $entityId, string $locale): ?array
    {
        $this->ensureSchema();
        $st = $this->pdo->prepare(
            'SELECT id, entity_type, entity_id, locale, title, subtitle, description, updated_at
             FROM multilang_content_translations
             WHERE entity_type = :etype AND entity_id = :eid AND locale = :loc
             LIMIT 1'
        );
        $st->execute([
            ':etype' => trim($entityType),
            ':eid'   => trim($entityId),
            ':loc'   => trim($locale),
        ]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function save(string $entityType, string $entityId, string $locale, string $title, string $subtitle = '', string $description = ''): void
    {
        $this->ensureSchema();
        $now = date('Y-m-d H:i:s');
        $existing = $this->find($entityType, $entityId, $locale);

        if ($existing !== null) {
            $st = $this->pdo->prepare(
                'UPDATE multilang_content_translations
                 SET title = :title, subtitle = :sub, description = :desc, updated_at = :upd
                 WHERE id = :id'
            );
            $st->execute([
                ':title' => trim($title),
                ':sub'   => trim($subtitle),
                ':desc'  => trim($description),
                ':upd'   => $now,
                ':id'    => $existing['id'],
            ]);
            return;
        }

        $st = $this->pdo->prepare(
            'INSERT INTO multilang_content_translations
             (entity_type, entity_id, locale, title, subtitle, description, updated_at)
             VALUES (:etype, :eid, :loc, :title, :sub, :desc, :upd)'
        );
        $st->execute([
            ':etype' => trim($entityType),
            ':eid'   => trim($entityId),
            ':loc'   => trim($locale),
            ':title' => trim($title),
            ':sub'   => trim($subtitle),
            ':desc'  => trim($description),
            ':upd'   => $now,
        ]);
    }

    public function listAll(int $limit = 100): array
    {
        $this->ensureSchema();
        $safeLimit = max(1, min(500, $limit));
        $st = $this->pdo->query(
            'SELECT id, entity_type, entity_id, locale, title, subtitle, description, updated_at
             FROM multilang_content_translations
             ORDER BY updated_at DESC, id DESC
             LIMIT ' . $safeLimit
        );
        if ($st === false) {
            return [];
        }
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (is_array($row)) {
                $out[] = $this->hydrate($row);
            }
        }
        return $out;
    }

    public function delete(int $id): bool
    {
        $this->ensureSchema();
        $st = $this->pdo->prepare('DELETE FROM multilang_content_translations WHERE id = :id');
        $st->execute([':id' => $id]);
        return $st->rowCount() > 0;
    }

    private function ensureSchema(): void
    {
        if ($this->schemaEnsured) {
            return;
        }
        $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS multilang_content_translations (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    entity_type VARCHAR(40) NOT NULL,
                    entity_id VARCHAR(120) NOT NULL,
                    locale VARCHAR(16) NOT NULL,
                    title VARCHAR(255) NOT NULL DEFAULT "",
                    subtitle VARCHAR(255) NOT NULL DEFAULT "",
                    description TEXT NOT NULL DEFAULT "",
                    updated_at VARCHAR(32) NOT NULL,
                    UNIQUE(entity_type, entity_id, locale)
                )'
            );
        } else {
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS multilang_content_translations (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    entity_type VARCHAR(40) NOT NULL,
                    entity_id VARCHAR(120) NOT NULL,
                    locale VARCHAR(16) NOT NULL,
                    title VARCHAR(255) NOT NULL DEFAULT "",
                    subtitle VARCHAR(255) NOT NULL DEFAULT "",
                    description MEDIUMTEXT NULL,
                    updated_at DATETIME NOT NULL,
                    UNIQUE KEY uq_ml_entity_locale (entity_type, entity_id, locale)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
        }
        $this->schemaEnsured = true;
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, entity_type: string, entity_id: string, locale: string, title: string, subtitle: string, description: string, updated_at: string}
     */
    private function hydrate(array $row): array
    {
        return [
            'id'          => (int)($row['id'] ?? 0),
            'entity_type' => (string)($row['entity_type'] ?? ''),
            'entity_id'   => (string)($row['entity_id'] ?? ''),
            'locale'      => (string)($row['locale'] ?? ''),
            'title'       => (string)($row['title'] ?? ''),
            'subtitle'    => (string)($row['subtitle'] ?? ''),
            'description' => (string)($row['description'] ?? ''),
            'updated_at'  => (string)($row['updated_at'] ?? ''),
        ];
    }
}
