<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\BlockStyleRendererInterface;
use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Services\BlogBlockStyleRenderer;

/**
 * Renderizador responsivo de Tabelas (Guia de Medidas, Comparativos e Especificações).
 * Aceita cabeçalhos/linhas em array ou texto separado por `|` (inclusive formato Markdown).
 */
final class TableBlockRenderer implements ContentBlockRendererInterface
{
    private BlockStyleRendererInterface $styleRenderer;

    public function __construct(?BlockStyleRendererInterface $styleRenderer = null)
    {
        $this->styleRenderer = $styleRenderer ?? new BlogBlockStyleRenderer();
    }

    public function supports(string $blockType): bool
    {
        return $blockType === 'table';
    }

    /**
     * @param array<string, mixed> $context
     */
    public function render(ContentBlockDto $block, array $context = []): string
    {
        $caption = trim((string)($block->data['caption'] ?? ''));
        $headers = self::parseRowCells($block->data['headers'] ?? []);
        $rows = self::parseRows($block->data['rows'] ?? []);

        if ($headers === [] && $rows === []) {
            return '';
        }

        $colCount = count($headers);
        foreach ($rows as $row) {
            if (count($row) > $colCount) {
                $colCount = count($row);
            }
        }
        if ($colCount === 0) {
            return '';
        }

        $captionHtml = $caption !== ''
            ? '<div class="dblog-table-caption">' . htmlspecialchars($caption, ENT_QUOTES, 'UTF-8') . '</div>'
            : '';

        $theadHtml = '';
        if ($headers !== []) {
            $ths = '';
            for ($i = 0; $i < $colCount; $i++) {
                $cell = $headers[$i] ?? '';
                $ths .= '<th>' . $this->styleRenderer->formatRichInlineText($cell) . '</th>';
            }
            $theadHtml = '<thead><tr>' . $ths . '</tr></thead>';
        }

        $tbodyRows = '';
        foreach ($rows as $rIdx => $row) {
            $tds = '';
            for ($i = 0; $i < $colCount; $i++) {
                $cell = $row[$i] ?? '';
                $cls = $i === 0 ? ' class="dblog-table-key"' : '';
                $tds .= '<td' . $cls . '>' . $this->styleRenderer->formatRichInlineText($cell) . '</td>';
            }
            $rowClass = ($rIdx % 2 === 1) ? ' class="dblog-table-alt"' : '';
            $tbodyRows .= '<tr' . $rowClass . '>' . $tds . '</tr>';
        }

        return '<figure class="dblog-block dblog-table-block">'
            . $captionHtml
            . '<div class="dblog-table-scroll">'
            . '<table class="dblog-table">'
            . $theadHtml
            . '<tbody>' . $tbodyRows . '</tbody>'
            . '</table>'
            . '</div>'
            . '</figure>';
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }

    /**
     * @return list<string>
     */
    public static function parseRowCells(mixed $raw): array
    {
        if (is_array($raw)) {
            $out = [];
            $hasNonEmpty = false;
            foreach ($raw as $item) {
                $cell = trim((string)$item);
                if ($cell !== '') {
                    $hasNonEmpty = true;
                }
                $out[] = $cell;
            }
            // Preserva células vazias intermediárias para não deslocar colunas; descarta apenas linhas totalmente vazias
            return $hasNonEmpty ? $out : [];
        }

        $line = trim((string)$raw);
        if ($line === '') {
            return [];
        }
        // Remove pipes externos opcionais (ex.: "| P | 64-72 |")
        $line = trim($line, " \t|");
        if ($line === '') {
            return [];
        }
        $parts = explode('|', $line);
        return array_map(static fn (string $p): string => trim($p), $parts);
    }

    /**
     * @return list<list<string>>
     */
    public static function parseRows(mixed $raw): array
    {
        $rows = [];
        if (is_array($raw)) {
            foreach ($raw as $entry) {
                $cells = is_array($entry)
                    ? array_map(static fn ($c): string => trim((string)$c), $entry)
                    : self::parseRowCells((string)$entry);
                if ($cells !== [] && !self::isMarkdownSeparatorRow($cells)) {
                    $rows[] = array_values($cells);
                }
            }
            return $rows;
        }

        $text = str_replace(["\r\n", "\r"], "\n", (string)$raw);
        foreach (explode("\n", $text) as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            // Permite colar listas começando com "* " ou "- "
            $trimmed = preg_replace('/^[\*\-•]\s+/u', '', $trimmed) ?? $trimmed;
            $cells = self::parseRowCells($trimmed);
            if ($cells !== [] && !self::isMarkdownSeparatorRow($cells)) {
                $rows[] = $cells;
            }
        }
        return $rows;
    }

    /**
     * Ignora linhas separadoras de tabela Markdown (ex.: |---|---|---|).
     *
     * @param list<string> $cells
     */
    private static function isMarkdownSeparatorRow(array $cells): bool
    {
        foreach ($cells as $c) {
            if ($c === '' || preg_match('/^:?-{2,}:?$/', $c) !== 1) {
                return false;
            }
        }
        return $cells !== [];
    }
}
