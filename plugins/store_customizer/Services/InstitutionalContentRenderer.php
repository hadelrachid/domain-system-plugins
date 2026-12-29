<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\store_customizer\Services;

/**
 * Renderizador seguro de conteúdo institucional (Texto Normal, Markdown e HTML Sanitizado — SRP / Anti-XSS).
 */
final class InstitutionalContentRenderer
{
    public const FORMAT_TEXT = 'text';
    public const FORMAT_MARKDOWN = 'markdown';
    public const FORMAT_HTML = 'html';

    /** @var list<string> */
    public const ALLOWED_FORMATS = [self::FORMAT_TEXT, self::FORMAT_MARKDOWN, self::FORMAT_HTML];

    public static function normalizeFormat(string $format): string
    {
        $f = strtolower(trim($format));
        return in_array($f, self::ALLOWED_FORMATS, true) ? $f : self::FORMAT_MARKDOWN;
    }

    public static function render(string $content, string $format = self::FORMAT_MARKDOWN): string
    {
        $content = trim($content);
        if ($content === '') {
            return '';
        }

        return match (self::normalizeFormat($format)) {
            self::FORMAT_TEXT => self::renderPlainText($content),
            self::FORMAT_HTML => self::sanitizeHtml($content),
            default           => self::renderMarkdown($content),
        };
    }

    public static function renderPlainText(string $text): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $text);
        $paragraphs = preg_split('/\n{2,}/', $normalized) ?: [$normalized];
        $out = [];
        foreach ($paragraphs as $p) {
            $p = trim($p);
            if ($p !== '') {
                $out[] = '<p>' . nl2br(htmlspecialchars($p, ENT_QUOTES, 'UTF-8')) . '</p>';
            }
        }
        return implode("\n", $out);
    }

    public static function renderMarkdown(string $markdown): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $markdown));
        $count = count($lines);
        $i = 0;
        $out = [];

        while ($i < $count) {
            $trimmed = trim($lines[$i]);
            if ($trimmed === '') {
                $i++;
                continue;
            }

            if (preg_match('/^(#{1,4})\s+(.+)$/u', $trimmed, $m) === 1) {
                $level = min(4, max(2, strlen($m[1])));
                $out[] = '<h' . $level . '>' . self::formatInline(trim($m[2])) . '</h' . $level . '>';
                $i++;
                continue;
            }

            if (preg_match('/^(-{3,}|\*{3,})$/', $trimmed) === 1) {
                $out[] = '<hr>';
                $i++;
                continue;
            }

            if (preg_match('/^>\s?(.*)$/u', $trimmed) === 1) {
                $qLines = [];
                while ($i < $count && preg_match('/^>\s?(.*)$/u', trim($lines[$i]), $qm) === 1) {
                    $qLines[] = self::formatInline($qm[1]);
                    $i++;
                }
                $out[] = '<blockquote>' . implode('<br>', $qLines) . '</blockquote>';
                continue;
            }

            if (preg_match('/^[\*\-]\s+(.+)$/u', $trimmed) === 1) {
                $items = [];
                while ($i < $count && preg_match('/^[\*\-]\s+(.+)$/u', trim($lines[$i]), $lm) === 1) {
                    $items[] = '<li>' . self::formatInline(trim($lm[1])) . '</li>';
                    $i++;
                }
                $out[] = '<ul>' . implode('', $items) . '</ul>';
                continue;
            }

            if (preg_match('/^\d+\.\s+(.+)$/u', $trimmed) === 1) {
                $items = [];
                while ($i < $count && preg_match('/^\d+\.\s+(.+)$/u', trim($lines[$i]), $om) === 1) {
                    $items[] = '<li>' . self::formatInline(trim($om[1])) . '</li>';
                    $i++;
                }
                $out[] = '<ol>' . implode('', $items) . '</ol>';
                continue;
            }

            $pLines = [];
            while ($i < $count) {
                $cur = trim($lines[$i]);
                if (
                    $cur === ''
                    || preg_match('/^(#{1,4}\s+|>\s?|[\*\-]\s+|\d+\.\s+|-{3,}$|\*{3,}$)/u', $cur) === 1
                ) {
                    break;
                }
                $pLines[] = self::formatInline($cur);
                $i++;
            }
            if ($pLines !== []) {
                $out[] = '<p>' . implode('<br>', $pLines) . '</p>';
            }
        }

        return implode("\n", $out);
    }

    public static function sanitizeHtml(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        if (!class_exists(\DOMDocument::class)) {
            return self::renderPlainText(strip_tags($html));
        }

        $allowedTags = [
            'p' => [], 'br' => [], 'hr' => [],
            'h2' => [], 'h3' => [], 'h4' => [],
            'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 'code' => [],
            'ul' => [], 'ol' => [], 'li' => [], 'blockquote' => [],
            'div' => [], 'span' => [],
            'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [],
            'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
            'a' => ['href', 'title', 'target', 'rel'],
        ];
        $dropWithContent = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'svg', 'math', 'template', 'noscript'];

        $prevUseErrors = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><body><div id="__sc_root__">' . $html . '</div></body></html>';
        $dom->loadHTML('<?xml encoding="UTF-8">' . $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        $root = $dom->getElementById('__sc_root__');
        if ($root === null) {
            return '';
        }

        self::sanitizeDomNode($root, $allowedTags, $dropWithContent);

        $result = '';
        foreach ($root->childNodes as $child) {
            $result .= $dom->saveHTML($child);
        }
        return trim($result);
    }

    /**
     * @param array<string, list<string>> $allowedTags
     * @param list<string> $dropWithContent
     */
    private static function sanitizeDomNode(\DOMNode $node, array $allowedTags, array $dropWithContent): void
    {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof \DOMComment) {
                $node->removeChild($child);
                continue;
            }
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, $dropWithContent, true)) {
                $node->removeChild($child);
                continue;
            }

            self::sanitizeDomNode($child, $allowedTags, $dropWithContent);

            if (!array_key_exists($tag, $allowedTags)) {
                // Unwrap disallowed tag preserving safe text/children
                while ($child->firstChild !== null) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            $allowedAttrs = $allowedTags[$tag];
            $attrNames = [];
            foreach ($child->attributes as $attr) {
                $attrNames[] = $attr->name;
            }
            foreach ($attrNames as $attrName) {
                $lowerAttr = strtolower($attrName);
                if (!in_array($lowerAttr, $allowedAttrs, true)) {
                    $child->removeAttribute($attrName);
                    continue;
                }
                $val = trim($child->getAttribute($attrName));
                if ($lowerAttr === 'href') {
                    $decoded = trim(html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if (preg_match('/^(https?:\/\/|mailto:|\/(?!\/)|#)/i', $decoded) !== 1) {
                        $child->setAttribute('href', '#');
                    } else {
                        $child->setAttribute('href', $decoded);
                    }
                } elseif ($lowerAttr === 'target') {
                    if ($val === '_blank') {
                        $child->setAttribute('target', '_blank');
                        $child->setAttribute('rel', 'noopener noreferrer');
                    } else {
                        $child->removeAttribute('target');
                    }
                } elseif ($lowerAttr === 'colspan' || $lowerAttr === 'rowspan') {
                    $intVal = max(1, min(20, (int)$val));
                    $child->setAttribute($lowerAttr, (string)$intVal);
                }
            }
        }
    }

    private static function formatInline(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        // Links [label](url) com proteção estrita de protocolo
        $escaped = preg_replace_callback(
            '/\[([^\]]+)\]\(([^)]+)\)/',
            static function (array $m): string {
                $label = $m[1];
                $rawUrl = trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (preg_match('/^(https?:\/\/|mailto:|\/(?!\/))/i', $rawUrl) !== 1) {
                    return $label;
                }
                $safeUrl = htmlspecialchars($rawUrl, ENT_QUOTES, 'UTF-8');
                $target = str_starts_with($rawUrl, 'http') ? ' target="_blank" rel="noopener noreferrer"' : '';
                return '<a href="' . $safeUrl . '"' . $target . '>' . $label . '</a>';
            },
            $escaped
        ) ?? $escaped;

        $escaped = preg_replace('/`([^`]+)`/', '<code>$1</code>', $escaped) ?? $escaped;
        $escaped = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $escaped) ?? $escaped;

        return $escaped;
    }
}
