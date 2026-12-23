<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\Blocks\TableBlockRenderer;
use DomainSystem\Plugins\domain_blog\Contracts\BlockStyleRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;

/**
 * Conversor seguro de Markdown estrutural (títulos, tabelas GFM, citações, listas e parágrafos)
 * para HTML semântico do DomainBlog — 100% livre de XSS (todo conteúdo inline passa por
 * `BlockStyleRendererInterface::formatRichInlineText()`).
 */
final class BlogMarkdownRenderer
{
    private readonly BlockStyleRendererInterface $styler;
    private readonly TableBlockRenderer $tableRenderer;

    public function __construct(?BlockStyleRendererInterface $styler = null)
    {
        $this->styler = $styler ?? new BlogBlockStyleRenderer();
        $this->tableRenderer = new TableBlockRenderer($this->styler);
    }

    /**
     * Converte sequências literais `\n` / `\r\n` (ex.: geradas por JSON duplo em blueprints de IA/MCP)
     * em quebras de linha reais antes do parse estrutural de Markdown.
     */
    public static function normalizeEscapedNewlines(string $text): string
    {
        if (!str_contains($text, '\\n') && !str_contains($text, '\\r')) {
            return $text;
        }
        return str_replace(['\\r\\n', '\\n', '\\r'], "\n", $text);
    }

    /**
     * Detecta rapidamente se o texto contém blocos estruturais Markdown
     * (títulos #, tabelas |...|, citações > ou listas - / * / 1.).
     */
    public function hasBlockSyntax(string $text): bool
    {
        $text = self::normalizeEscapedNewlines($text);
        return preg_match('/(?:^|\n)\s*(?:#{1,4}\s+|>\s+|(?:\*|-|\d+\.)\s+|\|[^\n]+\|)/u', $text) === 1;
    }

    /**
     * Renderiza Markdown estrutural em HTML seguro.
     */
    public function render(string $markdown, string $styleAttr = ''): string
    {
        $markdown = self::normalizeEscapedNewlines($markdown);
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", trim($markdown)));
        $count = count($lines);
        $i = 0;
        $out = [];

        while ($i < $count) {
            $line = $lines[$i];
            $trimmed = trim($line);

            if ($trimmed === '') {
                $i++;
                continue;
            }

            // 1. Títulos (# a ####) — mapeia # para h2 por SEO (h1 é reservado ao título do post)
            if (preg_match('/^(#{1,4})\s+(.+)$/u', $trimmed, $m) === 1) {
                $level = min(4, max(2, strlen($m[1])));
                $out[] = '<h' . $level . ' class="dblog-heading dblog-h' . $level . '">'
                    . $this->styler->formatRichInlineText(trim($m[2]))
                    . '</h' . $level . '>';
                $i++;
                continue;
            }

            // 2. Tabela Markdown (linha com | seguida de separador |---|---| ou múltiplas linhas com |)
            if ($this->isTableStart($lines, $i)) {
                $headerLine = $lines[$i];
                $i++;
                if ($i < $count && $this->isMarkdownSeparatorLine($lines[$i])) {
                    $i++;
                }
                $rowLines = [];
                while ($i < $count && trim($lines[$i]) !== '' && str_contains($lines[$i], '|')) {
                    if (!$this->isMarkdownSeparatorLine($lines[$i])) {
                        $rowLines[] = $lines[$i];
                    }
                    $i++;
                }
                $tableBlock = new ContentBlockDto('table', [
                    'headers' => $headerLine,
                    'rows'    => implode("\n", $rowLines),
                ], 0);
                $renderedTable = $this->tableRenderer->render($tableBlock);
                if ($renderedTable !== '') {
                    $out[] = $renderedTable;
                }
                continue;
            }

            // 3. Citação / Dica (> texto)
            if (preg_match('/^>\s?(.*)$/u', $trimmed) === 1) {
                $quoteLines = [];
                while ($i < $count && preg_match('/^>\s?(.*)$/u', trim($lines[$i]), $qm) === 1) {
                    $quoteLines[] = $qm[1];
                    $i++;
                }
                $out[] = '<blockquote class="dblog-quote">'
                    . $this->styler->formatRichInlineText(implode("\n", $quoteLines))
                    . '</blockquote>';
                continue;
            }

            // 4. Lista não ordenada (- item ou * item)
            if (preg_match('/^[\*\-]\s+(.+)$/u', $trimmed) === 1) {
                $items = [];
                while ($i < $count && preg_match('/^[\*\-]\s+(.+)$/u', trim($lines[$i]), $lm) === 1) {
                    $items[] = '<li>' . $this->styler->formatRichInlineText(trim($lm[1])) . '</li>';
                    $i++;
                }
                $out[] = '<ul class="dblog-list">' . implode('', $items) . '</ul>';
                continue;
            }

            // 5. Lista ordenada (1. item)
            if (preg_match('/^\d+\.\s+(.+)$/u', $trimmed) === 1) {
                $items = [];
                while ($i < $count && preg_match('/^\d+\.\s+(.+)$/u', trim($lines[$i]), $om) === 1) {
                    $items[] = '<li>' . $this->styler->formatRichInlineText(trim($om[1])) . '</li>';
                    $i++;
                }
                $out[] = '<ol class="dblog-list">' . implode('', $items) . '</ol>';
                continue;
            }

            // 6. Parágrafo comum (agrupa linhas consecutivas de texto)
            $paraLines = [];
            while ($i < $count) {
                $cur = trim($lines[$i]);
                if (
                    $cur === ''
                    || preg_match('/^(?:#{1,4}\s+|>\s?|[\*\-]\s+|\d+\.\s+)/u', $cur) === 1
                    || $this->isTableStart($lines, $i)
                ) {
                    break;
                }
                $paraLines[] = $lines[$i];
                $i++;
            }
            if ($paraLines !== []) {
                $out[] = '<p class="dblog-paragraph"' . $styleAttr . '>'
                    . $this->styler->formatRichInlineText(implode("\n", $paraLines))
                    . '</p>';
            }
        }

        return implode("\n", $out);
    }

    /**
     * @param list<string> $lines
     */
    private function isTableStart(array $lines, int $index): bool
    {
        $line = trim($lines[$index] ?? '');
        if ($line === '' || substr_count($line, '|') < 2) {
            return false;
        }
        $next = trim($lines[$index + 1] ?? '');
        return $this->isMarkdownSeparatorLine($next);
    }

    private function isMarkdownSeparatorLine(string $line): bool
    {
        $trimmed = trim($line, " \t|");
        if ($trimmed === '' || !str_contains($trimmed, '-')) {
            return false;
        }
        $parts = explode('|', $trimmed);
        foreach ($parts as $p) {
            $cell = trim($p);
            if ($cell === '' || preg_match('/^:?-{2,}:?$/', $cell) !== 1) {
                return false;
            }
        }
        return true;
    }
}
