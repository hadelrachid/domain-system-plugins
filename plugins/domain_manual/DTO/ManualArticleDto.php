<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_manual\DTO;

final class ManualArticleDto
{
    /**
     * @param array<int, array<string, mixed>> $blocks
     */
    public function __construct(
        public readonly ?int $id,
        public readonly string $slug,
        public readonly string $pluginSlug,
        public readonly string $category,
        public readonly string $title,
        public readonly string $subtitle,
        public readonly string $icon,
        public readonly string $adminUrl,
        public readonly array $blocks,
        public readonly string $status,
        public readonly int $sortOrder,
        public readonly string $updatedAt
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $rawBlocks = $row['blocks_json'] ?? '[]';
        if (is_string($rawBlocks)) {
            $decoded = json_decode($rawBlocks, true);
            $blocks = is_array($decoded) ? self::sanitizeBlocks($decoded) : [];
        } elseif (is_array($rawBlocks)) {
            $blocks = self::sanitizeBlocks($rawBlocks);
        } else {
            $blocks = [];
        }

        $category = in_array((string)($row['category'] ?? 'plugin'), ['core', 'plugin'], true)
            ? (string)$row['category']
            : 'plugin';

        $status = in_array((string)($row['status'] ?? 'published'), ['published', 'draft'], true)
            ? (string)$row['status']
            : 'published';

        $adminUrl = trim((string)($row['admin_url'] ?? ''));
        if ($adminUrl !== '' && !str_starts_with($adminUrl, '/admin/')) {
            $adminUrl = '';
        }

        return new self(
            id: isset($row['id']) && is_numeric($row['id']) ? (int)$row['id'] : null,
            slug: self::normalizeSlug((string)($row['slug'] ?? '')),
            pluginSlug: self::normalizeSlug((string)($row['plugin_slug'] ?? '')),
            category: $category,
            title: trim((string)($row['title'] ?? 'Sem título')),
            subtitle: trim((string)($row['subtitle'] ?? '')),
            icon: trim((string)($row['icon'] ?? '📘')) ?: '📘',
            adminUrl: $adminUrl,
            blocks: $blocks,
            status: $status,
            sortOrder: (int)($row['sort_order'] ?? 50),
            updatedAt: (string)($row['updated_at'] ?? date('Y-m-d H:i:s'))
        );
    }

    public static function normalizeSlug(string $raw): string
    {
        $raw = strtolower(trim($raw));
        $raw = preg_replace('/[^a-z0-9_-]+/', '-', $raw) ?? '';
        return trim($raw, '-_');
    }

    /**
     * @param array<int, mixed> $rawBlocks
     * @return array<int, array<string, mixed>>
     */
    public static function sanitizeBlocks(array $rawBlocks): array
    {
        $allowedTypes = ['markdown', 'youtube', 'image', 'callout', 'checklist', 'code'];
        $clean = [];

        foreach ($rawBlocks as $block) {
            if (!is_array($block)) {
                continue;
            }
            $type = strtolower(trim((string)($block['type'] ?? '')));
            if (!in_array($type, $allowedTypes, true)) {
                continue;
            }

            switch ($type) {
                case 'markdown':
                    $clean[] = [
                        'type'    => 'markdown',
                        'heading' => trim((string)($block['heading'] ?? '')),
                        'content' => str_replace("\r\n", "\n", (string)($block['content'] ?? '')),
                    ];
                    break;

                case 'youtube':
                    $clean[] = [
                        'type'    => 'youtube',
                        'title'   => trim((string)($block['title'] ?? '')),
                        'url'     => trim((string)($block['url'] ?? '')),
                        'caption' => trim((string)($block['caption'] ?? '')),
                    ];
                    break;

                case 'image':
                    $clean[] = [
                        'type'    => 'image',
                        'url'     => trim((string)($block['url'] ?? '')),
                        'alt'     => trim((string)($block['alt'] ?? '')),
                        'caption' => trim((string)($block['caption'] ?? '')),
                    ];
                    break;

                case 'callout':
                    $tone = in_array((string)($block['tone'] ?? 'tip'), ['tip', 'info', 'warning', 'success'], true)
                        ? (string)$block['tone']
                        : 'tip';
                    $clean[] = [
                        'type'    => 'callout',
                        'tone'    => $tone,
                        'title'   => trim((string)($block['title'] ?? '')),
                        'content' => str_replace("\r\n", "\n", (string)($block['content'] ?? '')),
                    ];
                    break;

                case 'checklist':
                    $rawItems = $block['items'] ?? [];
                    if (is_string($rawItems)) {
                        $rawItems = preg_split('/\r?\n/', $rawItems) ?: [];
                    }
                    $items = [];
                    if (is_array($rawItems)) {
                        foreach ($rawItems as $it) {
                            $txt = trim((string)$it);
                            if ($txt !== '') {
                                $items[] = $txt;
                            }
                        }
                    }
                    $clean[] = [
                        'type'  => 'checklist',
                        'title' => trim((string)($block['title'] ?? 'Passo a passo')),
                        'items' => $items,
                    ];
                    break;

                case 'code':
                    $clean[] = [
                        'type'     => 'code',
                        'title'    => trim((string)($block['title'] ?? '')),
                        'language' => preg_replace('/[^a-z0-9_-]/i', '', (string)($block['language'] ?? 'text')) ?? 'text',
                        'content'  => str_replace("\r\n", "\n", (string)($block['content'] ?? '')),
                    ];
                    break;
            }
        }

        return $clean;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'          => $this->id,
            'slug'        => $this->slug,
            'plugin_slug' => $this->pluginSlug,
            'category'    => $this->category,
            'title'       => $this->title,
            'subtitle'    => $this->subtitle,
            'icon'        => $this->icon,
            'admin_url'   => $this->adminUrl,
            'blocks'      => $this->blocks,
            'status'      => $this->status,
            'sort_order'  => $this->sortOrder,
            'updated_at'  => $this->updatedAt,
        ];
    }
}
