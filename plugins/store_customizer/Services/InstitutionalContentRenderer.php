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
        // Remove blocos perigosos inteiros com seu conteúdo
        $clean = preg_replace('/<(script|style|iframe|object|embed|form)\b[^>]*>.*?<\/\1>/is', '', $html) ?? $html;
        $clean = preg_replace('/<(script|style|iframe|object|embed|meta|link|base)\b[^>]*\/?>/is', '', $clean) ?? $clean;

        $allowedTags = '<p><br><h2><h3><h4><strong><b><em><i><u><ul><ol><li><blockquote><a><hr><div><span><table><thead><tbody><tr><th><td>';
        $clean = strip_tags($clean, $allowedTags);

        // Remove event handlers inline (onclick, onerror, onload, etc.)
        $clean = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? $clean;

        // Bloqueia javascript:, vbscript: e data: em href/src
        $clean = preg_replace_callback(
            '/\b(href|src)\s*=\s*(["\'])(.*?)\2/i',
            static function (array $m): string {
                $attr = strtolower($m[1]);
                $url = trim(html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (preg_match('/^(https?:\/\/|mailto:|\/(?!\/)|#)/i', $url) !== 1) {
                    return $attr . '="#"';
                }
                return $attr . '="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"';
            },
            $clean
        ) ?? $clean;

        return trim($clean);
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
