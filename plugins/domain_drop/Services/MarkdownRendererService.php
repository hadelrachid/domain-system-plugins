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

        // 3. Processamento de Abas Interativas (:::tabs ... ::: ou :::tab ... :::)
        $tabBlocks = [];
        $text = $this->extractAndProtectTabs($text, $tabBlocks);

        // 4. Processa blocos por parágrafos/linhas
        $lines = explode("\n", $text);
        $html = $this->renderLines($lines, $codeBlocks, $tabBlocks);

        // Higienização final contra injeção de script ou eventos
        $html = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $html = preg_replace('/(?:javascript|vbscript|data):/i', '', $html) ?? $html;

        return $html;
    }

    /**
     * Extrai e converte grupos de abas em HTML interativo com placeholders protegidos.
     *
     * @param array<string, string> $tabBlocks
     */
    protected function extractAndProtectTabs(string $text, array &$tabBlocks): string
    {
        // Caso 1: Bloco agrupado :::tabs ... :::
        $text = preg_replace_callback('/:::tabs\s*\n(.*?)\n:::/s', function ($m) use (&$tabBlocks) {
            $key = '___TABBLOCK_' . count($tabBlocks) . '___';
            $tabBlocks[$key] = $this->parseTabsContainerContent($m[1]);
            return "\n\n" . $key . "\n\n";
        }, $text) ?? $text;

        // Caso 2: Blocos individuais contíguos :::tab <Título> ... :::
        $pattern = '/(?:(?:\n|^):::tab\s+([^\n]+)\n(.*?)\n:::(?:\s*\n)?)+/s';
        $text = preg_replace_callback($pattern, function ($m) use (&$tabBlocks) {
            $key = '___TABBLOCK_' . count($tabBlocks) . '___';
            $tabBlocks[$key] = $this->parseIndividualTabBlocks($m[0]);
            return "\n\n" . $key . "\n\n";
        }, $text) ?? $text;

        return $text;
    }

    /**
     * Faz o parsing do conteúdo interno de um container :::tabs ... :::
     */
    protected function parseTabsContainerContent(string $rawContent): string
    {
        $normalized = "\n" . trim($rawContent);
        if (!preg_match_all('/(?:\n|^)(?:@tab|:::tab)\s+([^\n]+)\n(.*?)(?=(?:\n|^)(?:@tab|:::tab)|\z)/s', $normalized, $matches, PREG_SET_ORDER)) {
            $lines = explode("\n", trim($rawContent));
            return $this->renderLines($lines);
        }

        $tabs = [];
        foreach ($matches as $match) {
            $title = trim($match[1]);
            $body = trim($match[2]);
            if ($title !== '') {
                $tabs[] = [
                    'title'   => $title,
                    'content' => $body,
                ];
            }
        }

        return $this->renderTabsHtml($tabs);
    }

    /**
     * Faz o parsing de blocos individuais :::tab <Título> ... :::
     */
    protected function parseIndividualTabBlocks(string $rawBlocks): string
    {
        if (!preg_match_all('/:::tab\s+([^\n]+)\n(.*?)\n:::/s', $rawBlocks, $matches, PREG_SET_ORDER)) {
            $lines = explode("\n", trim($rawBlocks));
            return $this->renderLines($lines);
        }

        $tabs = [];
        foreach ($matches as $match) {
            $title = trim($match[1]);
            $body = trim($match[2]);
            if ($title !== '') {
                $tabs[] = [
                    'title'   => $title,
                    'content' => $body,
                ];
            }
        }

        return $this->renderTabsHtml($tabs);
    }

    /**
     * Renderiza o conjunto de abas em HTML com visual glassmorphism e controle interativo.
     *
     * @param array<int, array{title: string, content: string}> $tabs
     */
    protected function renderTabsHtml(array $tabs): string
    {
        if (empty($tabs)) {
            return '';
        }

        static $tabCounter = 0;
        $tabCounter++;
        $uniqueId = 'dsTabGroup_' . $tabCounter . '_' . mt_rand(100, 999);

        $navButtons = [];
        $panes = [];

        foreach ($tabs as $index => $tab) {
            $isActive = ($index === 0);
            $safeTitle = htmlspecialchars($tab['title'], ENT_QUOTES, 'UTF-8');
            $tabLines = explode("\n", $tab['content']);
            $renderedBody = $this->renderLines($tabLines);

            $activeClass = $isActive ? ' active' : '';
            $activeStyle = $isActive
                ? 'background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); color: #0b0f17; font-weight: 700; box-shadow: 0 4px 12px rgba(212,175,55,0.35);'
                : 'background: rgba(255,255,255,0.04); color: #94a3b8; font-weight: 600; border: 1px solid rgba(255,255,255,0.08);';

            $navButtons[] = '<button type="button" class="ds-tab-btn' . $activeClass . '" role="tab" aria-selected="' . ($isActive ? 'true' : 'false') . '" data-ds-tab-trigger="true" data-tab-group="' . $uniqueId . '" data-tab-index="' . $index . '" style="padding: 8px 16px; border-radius: 6px; font-size: 13px; border: none; cursor: pointer; transition: all 0.2s ease; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; ' . $activeStyle . '">' . $safeTitle . '</button>';

            $paneStyle = $isActive ? 'display: block;' : 'display: none;';
            $panes[] = '<div class="ds-tab-pane' . $activeClass . '" role="tabpanel" data-tab-index="' . $index . '" style="' . $paneStyle . ' padding: 14px 4px;">' . $renderedBody . '</div>';
        }

        $html = '<div class="ds-markdown-tabs-wrapper" id="' . $uniqueId . '" style="margin: 18px 0; background: rgba(0,0,0,0.3); border: 1px solid rgba(212, 175, 55, 0.25); border-radius: 10px; padding: 16px; box-shadow: 0 4px 20px rgba(0,0,0,0.3);">';
        $html .= '<div class="ds-markdown-tabs-nav" role="tablist" style="display: flex; gap: 8px; overflow-x: auto; padding-bottom: 8px; border-bottom: 1px solid rgba(255,255,255,0.08); margin-bottom: 12px; scrollbar-width: thin;">' . implode('', $navButtons) . '</div>';
        $html .= '<div class="ds-markdown-tabs-panes">' . implode('', $panes) . '</div>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Processa linhas Markdown gerais (títulos, listas, tabelas, parágrafos).
     *
     * @param array<int, string> $lines
     * @param array<string, string> $codeBlocks
     * @param array<string, string> $tabBlocks
     */
    protected function renderLines(array $lines, array $codeBlocks = [], array $tabBlocks = []): string
    {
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

            // Bloco de abas protegido
            if (isset($tabBlocks[$trimmed])) {
                $output[] = $tabBlocks[$trimmed];
                $i++;
                continue;
            }

            // Separador horizontal (--- ou ***)
            if (preg_match('/^(\-{3,}|\*{3,}|_{3,})$/', $trimmed)) {
                $output[] = '<hr class="ds-markdown-hr" style="border: 0; height: 1px; background: rgba(255,255,255,0.12); margin: 20px 0;">';
                $i++;
                continue;
            }

            // Títulos (# até ######)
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
                if ($cur === '' || str_starts_with($cur, '#') || str_starts_with($cur, '>') || (str_starts_with($cur, '|') && str_ends_with($cur, '|')) || preg_match('/^[\*\-]\s+/', $cur) || preg_match('/^\d+\.\s+/', $cur) || preg_match('/^(\-{3,}|\*{3,}|_{3,})$/', $cur) || isset($codeBlocks[$cur]) || isset($tabBlocks[$cur])) {
                    break;
                }
                $pLines[] = $this->renderInline($cur);
                $i++;
            }
            if (!empty($pLines)) {
                $output[] = '<p class="ds-markdown-p" style="margin: 10px 0; line-height: 1.7; color: #cbd5e1;">' . implode('<br>', $pLines) . '</p>';
            }
        }

        return implode("\n", $output);
    }

    /**
     * Renderiza elementos inline (negrito, itálico, código, links e badges).
     */
    protected function renderInline(string $text): string
    {
        // Sanitiza caracteres especiais primeiro (protege XSS e preserva operadores matemáticos como "<")
        $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        // Converte apenas quebras de linha HTML explícitas (<br>, <br/>, <br />) em <br> real (comum em tabelas e textos colados)
        $text = preg_replace('/&lt;br\s*\/?&gt;/i', '<br>', $text) ?? $text;

        // Protege imagens ![alt](url) e links [texto](url) ANTES de negrito/itálico para não corromper URLs com "_" ou "*"
        $inlineTokens = [];

        // Imagens ![alt](url) seguras e responsivas (com referrerpolicy="no-referrer" para CDN AliExpress)
        $text = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)(?:\s+&quot;([^&]*)&quot;)?\)/', function ($m) use (&$inlineTokens) {
            $alt = trim($m[1]);
            $url = trim(htmlspecialchars_decode($m[2], ENT_QUOTES));
            $isSafeUrl = (preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false)
                || (str_starts_with($url, '/') && !str_starts_with($url, '//'));
            if (!$isSafeUrl) {
                return $alt;
            }
            $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
            $captionHtml = $alt !== ''
                ? '<figcaption style="margin-top: 6px; font-size: 12px; color: #94a3b8; text-align: center;">' . $alt . '</figcaption>'
                : '';
            $key = '@@INLINETOKEN' . count($inlineTokens) . '@@';
            $inlineTokens[$key] = '<figure class="ds-markdown-figure" style="margin: 16px 0; text-align: center;">'
                . '<img src="' . $safeUrl . '" alt="' . $alt . '" loading="lazy" decoding="async" referrerpolicy="no-referrer" class="ds-markdown-img" style="max-width: 100%; height: auto; border-radius: 10px; border: 1px solid rgba(255,255,255,0.12); box-shadow: 0 6px 24px rgba(0,0,0,0.35); display: block; margin: 0 auto;">'
                . $captionHtml
                . '</figure>';
            return $key;
        }, $text) ?? $text;

        // Links [texto](url) seguros
        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) use (&$inlineTokens) {
            $label = $m[1];
            $url = trim(htmlspecialchars_decode($m[2], ENT_QUOTES));
            $isSafeUrl = (preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false)
                || (str_starts_with($url, '/') && !str_starts_with($url, '//'));
            if (!$isSafeUrl) {
                return $label;
            }
            $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
            $key = '@@INLINETOKEN' . count($inlineTokens) . '@@';
            $inlineTokens[$key] = '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" style="color: #38bdf8; text-decoration: underline;">' . $label . '</a>';
            return $key;
        }, $text) ?? $text;

        // Código inline (`código`)
        $text = preg_replace('/`([^`]+)`/', '<code style="background: rgba(255,255,255,0.08); color: #facc15; padding: 2px 6px; border-radius: 4px; font-family: monospace; font-size: 0.9em;">$1</code>', $text) ?? $text;

        // Negrito (**texto** ou __texto__)
        $text = preg_replace('/(?:\*\*|__)(.*?)(?:\*\*|__)/', '<strong style="color: #fff; font-weight: 700;">$1</strong>', $text) ?? $text;

        // Itálico (*texto* ou _texto_)
        $text = preg_replace('/(?:\*|_)(.*?)(?:\*|_)/', '<em style="color: #cbd5e1;">$1</em>', $text) ?? $text;

        // Tachado (~~texto~~)
        $text = preg_replace('/~~(.*?)~~/', '<del style="color: #64748b;">$1</del>', $text) ?? $text;

        if ($inlineTokens !== []) {
            $text = strtr($text, $inlineTokens);
        }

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
