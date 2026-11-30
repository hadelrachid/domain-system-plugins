<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Plugins\domain_drop\Contracts\MarkdownRendererInterface;

/**
 * Class MarkdownRendererService
 *
 * Implementação leve e de alto desempenho para renderizar especificações e
 * descrições adicionais em Markdown para HTML seguro no storefront.
 */
class MarkdownRendererService implements MarkdownRendererInterface
{
    /**
     * Converte texto Markdown em HTML seguro e estruturado.
     */
    public function render(string $markdown): string
    {
        $raw = trim($markdown);
        if ($raw === '') {
            return '';
        }

        // 1. Normaliza quebras de linha
        $text = str_replace(["\r\n", "\r"], "\n", $raw);

        // 2. Extrai e protege blocos de código pré-formatados
        $codeBlocks = [];
        $text = preg_replace_callback('/```([a-z0-9_-]*)\n(.*?)```/s', function ($matches) use (&$codeBlocks) {
            $key = '___CODEBLOCK_' . count($codeBlocks) . '___';
            $lang = htmlspecialchars($matches[1], ENT_QUOTES, 'UTF-8');
            $code = htmlspecialchars($matches[2], ENT_QUOTES, 'UTF-8');
            $codeBlocks[$key] = '<pre class="ds-markdown-code-block' . ($lang ? ' language-' . $lang : '') . '"><code>' . $code . '</code></pre>';
            return "\n\n" . $key . "\n\n";
        }, $text) ?? $text;

        // 3. Processa blocos por parágrafos/linhas
        $lines = explode("\n", $text);
        $output = [];
        $count = count($lines);
        $i = 0;

        while ($i < $count) {
            $line = rtrim($lines[$i]);
            $trimmed = trim($line);

            // Linha vazia
            if ($trimmed === '') {
                $i++;
                continue;
            }

            // Bloco de código protegido
            if (isset($codeBlocks[$trimmed])) {
                $output[] = $codeBlocks[$trimmed];
                $i++;
                continue;
            }

            // Separador horizontal (--- ou ***)
            if (preg_match('/^(\-{3,}|\*{3,}|_{3,})$/', $trimmed)) {
                $output[] = '<hr class="ds-markdown-hr" style="border: 0; height: 1px; background: rgba(255,255,255,0.12); margin: 20px 0;">';
                $i++;
                continue;
            }

            // Títulos (# até ####)
            if (preg_match('/^(#{1,6})\s+(.+)$/', $trimmed, $hMatches)) {
                $level = strlen($hMatches[1]);
                $headingText = $this->renderInline(trim($hMatches[2]));
                $fontSizes = [1 => '22px', 2 => '19px', 3 => '16.5px', 4 => '15px', 5 => '14px', 6 => '13px'];
                $fontSize = $fontSizes[$level] ?? '15px';
                $output[] = "<h{$level} class=\"ds-markdown-h{$level}\" style=\"font-size: {$fontSize}; font-weight: 700; color: #fff; margin: 20px 0 10px 0; display: flex; align-items: center; gap: 8px;\">{$headingText}</h{$level}>";
                $i++;
                continue;
            }

            // Citação / Blockquote (> texto)
            if (str_starts_with($trimmed, '>')) {
                $quoteLines = [];
                while ($i < $count && str_starts_with(trim($lines[$i]), '>')) {
                    $quoteLines[] = trim(substr(trim($lines[$i]), 1));
                    $i++;
                }
                $quoteContent = $this->renderInline(implode('<br>', $quoteLines));
                $output[] = '<blockquote class="ds-markdown-quote" style="border-left: 3px solid #d4af37; background: rgba(212,175,55,0.08); padding: 10px 16px; margin: 14px 0; border-radius: 0 8px 8px 0; color: #cbd5e1; font-style: italic;">' . $quoteContent . '</blockquote>';
                continue;
            }

            // Tabela Markdown (| Col 1 | Col 2 |)
            if (str_starts_with($trimmed, '|') && str_ends_with($trimmed, '|')) {
                $tableLines = [];
                while ($i < $count && str_starts_with(trim($lines[$i]), '|') && str_ends_with(trim($lines[$i]), '|')) {
                    $tableLines[] = trim($lines[$i]);
                    $i++;
                }
                if (count($tableLines) >= 2) {
                    $output[] = $this->renderTable($tableLines);
                    continue;
                }
            }

            // Listas não-ordenadas (- item ou * item)
            if (preg_match('/^[\*\-]\s+(.+)$/', $trimmed)) {
                $listItems = [];
                while ($i < $count && preg_match('/^[\*\-]\s+(.+)$/', trim($lines[$i]), $liMatch)) {
                    $listItems[] = '<li style="margin-bottom: 6px;">' . $this->renderInline(trim($liMatch[1])) . '</li>';
                    $i++;
                }
                $output[] = '<ul class="ds-markdown-list" style="margin: 12px 0; padding-left: 22px; color: #cbd5e1; line-height: 1.6;">' . implode('', $listItems) . '</ul>';
                continue;
            }

            // Listas numeradas (1. item)
            if (preg_match('/^\d+\.\s+(.+)$/', $trimmed)) {
                $listItems = [];
                while ($i < $count && preg_match('/^\d+\.\s+(.+)$/', trim($lines[$i]), $liMatch)) {
                    $listItems[] = '<li style="margin-bottom: 6px;">' . $this->renderInline(trim($liMatch[1])) . '</li>';
                    $i++;
                }
                $output[] = '<ol class="ds-markdown-ordered-list" style="margin: 12px 0; padding-left: 22px; color: #cbd5e1; line-height: 1.6;">' . implode('', $listItems) . '</ol>';
                continue;
            }

            // Parágrafo simples (agrupando linhas adjacentes)
            $pLines = [];
            while ($i < $count) {
                $cur = trim($lines[$i]);
                if ($cur === '' || str_starts_with($cur, '#') || str_starts_with($cur, '>') || (str_starts_with($cur, '|') && str_ends_with($cur, '|')) || preg_match('/^[\*\-]\s+/', $cur) || preg_match('/^\d+\.\s+/', $cur) || preg_match('/^(\-{3,}|\*{3,}|_{3,})$/', $cur) || isset($codeBlocks[$cur])) {
                    break;
                }
                $pLines[] = $this->renderInline($cur);
                $i++;
            }
            if (!empty($pLines)) {
                $output[] = '<p class="ds-markdown-p" style="margin: 10px 0; line-height: 1.7; color: #cbd5e1;">' . implode('<br>', $pLines) . '</p>';
            }
        }

        $html = implode("\n", $output);

        // Higienização final contra injeção de script ou eventos
        $html = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $html = preg_replace('/(?:javascript|vbscript|data):/i', '', $html) ?? $html;

        return $html;
    }

    /**
     * Renderiza elementos inline (negrito, itálico, código, links e badges).
     */
    protected function renderInline(string $text): string
    {
        // Sanitiza caracteres especiais primeiro
        $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        // Código inline (`código`)
        $text = preg_replace('/`([^`]+)`/', '<code style="background: rgba(255,255,255,0.08); color: #facc15; padding: 2px 6px; border-radius: 4px; font-family: monospace; font-size: 0.9em;">$1</code>', $text) ?? $text;

        // Negrito (**texto** ou __texto__)
        $text = preg_replace('/(?:\*\*|__)(.*?)(?:\*\*|__)/', '<strong style="color: #fff; font-weight: 700;">$1</strong>', $text) ?? $text;

        // Itálico (*texto* ou _texto_)
        $text = preg_replace('/(?:\*|_)(.*?)(?:\*|_)/', '<em style="color: #cbd5e1;">$1</em>', $text) ?? $text;

        // Tachado (~~texto~~)
        $text = preg_replace('/~~(.*?)~~/', '<del style="color: #64748b;">$1</del>', $text) ?? $text;

        // Links [texto](url) seguros
        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', function ($m) {
            $label = $m[1];
            $url = htmlspecialchars_decode($m[2], ENT_QUOTES);
            if (!filter_var($url, FILTER_VALIDATE_URL) && !str_starts_with($url, '/')) {
                return $label;
            }
            $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
            return '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" style="color: #38bdf8; text-decoration: underline;">' . $label . '</a>';
        }, $text) ?? $text;

        return $text;
    }

    /**
     * Renderiza uma tabela Markdown formatada em HTML estilizado.
     *
     * @param array<int, string> $lines
     */
    protected function renderTable(array $lines): string
    {
        if (count($lines) < 2) {
            return '';
        }

        // Linha 0: Cabeçalho
        $headerLine = trim($lines[0], '|');
        $headers = array_map('trim', explode('|', $headerLine));

        // Linha 1: Separador (|---|---|)
        $sepLine = trim($lines[1], '|');
        $separators = array_map('trim', explode('|', $sepLine));
        $validSep = true;
        foreach ($separators as $sep) {
            if (!preg_match('/^:?\-{2,}:?$/', $sep)) {
                $validSep = false;
                break;
            }
        }

        if (!$validSep) {
            // Se não for tabela válida, renderiza como texto
            return '<p style="color: #cbd5e1;">' . implode('<br>', array_map([$this, 'renderInline'], $lines)) . '</p>';
        }

        $alignments = [];
        foreach ($separators as $idx => $sep) {
            if (str_starts_with($sep, ':') && str_ends_with($sep, ':')) {
                $alignments[$idx] = 'center';
            } elseif (str_ends_with($sep, ':')) {
                $alignments[$idx] = 'right';
            } else {
                $alignments[$idx] = 'left';
            }
        }

        $thHtml = '';
        foreach ($headers as $colIdx => $head) {
            $align = $alignments[$colIdx] ?? 'left';
            $thHtml .= '<th style="padding: 10px 14px; text-align: ' . $align . '; background: rgba(212,175,55,0.12); color: #facc15; font-weight: 700; border-bottom: 2px solid rgba(212,175,55,0.3); font-size: 13px; text-transform: uppercase; letter-spacing: 0.5px;">' . $this->renderInline($head) . '</th>';
        }

        $rowsHtml = '';
        for ($r = 2; $r < count($lines); $r++) {
            $rowLine = trim($lines[$r], '|');
            $cells = array_map('trim', explode('|', $rowLine));
            $tdHtml = '';
            $isEven = ($r % 2 === 0);
            $bg = $isEven ? 'rgba(255,255,255,0.02)' : 'rgba(255,255,255,0.04)';

            foreach ($cells as $colIdx => $cell) {
                $align = $alignments[$colIdx] ?? 'left';
                $tdHtml .= '<td style="padding: 9px 14px; text-align: ' . $align . '; border-bottom: 1px solid rgba(255,255,255,0.06); font-size: 13.5px; color: #e2e8f0;">' . $this->renderInline($cell) . '</td>';
            }
            $rowsHtml .= '<tr style="background: ' . $bg . '; transition: background 0.2s;" onmouseover="this.style.background=\'rgba(212,175,55,0.06)\'" onmouseout="this.style.background=\'' . $bg . '\'">' . $tdHtml . '</tr>';
        }

        return '<div class="ds-markdown-table-wrapper" style="overflow-x: auto; margin: 18px 0; border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; box-shadow: 0 4px 16px rgba(0,0,0,0.3);">' .
               '<table class="ds-markdown-table" style="width: 100%; border-collapse: collapse; text-align: left;">' .
               '<thead><tr>' . $thHtml . '</tr></thead>' .
               '<tbody>' . $rowsHtml . '</tbody>' .
               '</table>' .
               '</div>';
    }
}
