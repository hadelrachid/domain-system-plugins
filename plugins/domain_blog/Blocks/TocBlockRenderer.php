<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;

/**
 * Bloco de Sumário / Índice Automático (`toc`).
 * Lista dinamicamente os títulos (H2/H3/H4) do artigo com links âncora clicáveis.
 */
final class TocBlockRenderer implements ContentBlockRendererInterface
{
    public function supports(string $blockType): bool
    {
        return $blockType === 'toc';
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $rawEntries = $context['_toc_entries'] ?? [];
        if (!is_array($rawEntries) || $rawEntries === []) {
            return '';
        }

        $maxLevel = (int)($block->data['max_level'] ?? 3);
        if ($maxLevel < 2 || $maxLevel > 4) {
            $maxLevel = 3;
        }

        $entries = [];
        foreach ($rawEntries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $lvl = (int)($entry['level'] ?? 2);
            $id = trim((string)($entry['id'] ?? ''));
            $text = trim((string)($entry['text'] ?? ''));
            if ($id !== '' && $text !== '' && $lvl <= $maxLevel) {
                $entries[] = ['id' => $id, 'level' => $lvl, 'text' => $text];
            }
        }

        if ($entries === []) {
            return '';
        }

        $title = trim((string)($block->data['title'] ?? 'Neste artigo'));
        if ($title === '') {
            $title = 'Neste artigo';
        }

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $lis = '';
        foreach ($entries as $e) {
            $lvlClass = 'dblog-toc-lvl-' . $e['level'];
            $lis .= '<li class="' . $lvlClass . '"><a href="#' . $esc($e['id']) . '">' . $esc($e['text']) . '</a></li>';
        }

        return '<nav class="dblog-toc" aria-label="Sumário do artigo">'
            . '<div class="dblog-toc-title">📑 ' . $esc($title) . '</div>'
            . '<ol class="dblog-toc-list">' . $lis . '</ol>'
            . '</nav>';
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
