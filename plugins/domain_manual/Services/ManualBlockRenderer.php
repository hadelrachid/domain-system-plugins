<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_manual\Services;

/**
 * Renderizador seguro de blocos editoriais do DomainManual.
 * Suporta: markdown, youtube, image, callout, checklist e code.
 */
final class ManualBlockRenderer
{
    /**
     * @param array<int, array<string, mixed>> $blocks
     */
    public static function renderBlocks(array $blocks, string $docSlug = '', string $baseUrl = ''): string
    {
        if (empty($blocks)) {
            return '<div class="dm-empty-blocks">Este manual ainda não possui blocos de conteúdo. Clique em <strong>Editar Manual</strong> para adicionar textos, imagens ou vídeos do YouTube.</div>';
        }

        $html = [];
        foreach ($blocks as $index => $block) {
            $type = (string)($block['type'] ?? '');
            $html[] = match ($type) {
                'markdown'  => self::renderMarkdownBlock($block),
                'youtube'   => self::renderYoutubeBlock($block),
                'image'     => self::renderImageBlock($block, $baseUrl),
                'callout'   => self::renderCalloutBlock($block),
                'checklist' => self::renderChecklistBlock($block, $docSlug, (int)$index),
                'code'      => self::renderCodeBlock($block),
                default     => '',
            };
        }

        return implode("\n", array_filter($html));
    }

    public static function extractYoutubeId(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $url) === 1) {
            return $url;
        }
        $patterns = [
            '/(?:youtube\.com\/watch\?(?:.*&)?v=|youtu\.be\/|youtube\.com\/embed\/|youtube\.com\/shorts\/)([a-zA-Z0-9_-]{11})/i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $url, $m) === 1) {
                return $m[1];
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $block
     */
    private static function renderMarkdownBlock(array $block): string
    {
        $heading = trim((string)($block['heading'] ?? ''));
        $content = (string)($block['content'] ?? '');
        $out = '<section class="dm-block dm-block-markdown">';
        if ($heading !== '') {
            $out .= '<h3 class="dm-block-heading">' . self::e($heading) . '</h3>';
        }
        $out .= '<div class="dm-prose">' . self::renderMarkdown($content) . '</div>';
        $out .= '</section>';
        return $out;
    }

    /**
     * @param array<string, mixed> $block
     */
    private static function renderYoutubeBlock(array $block): string
    {
        $title = trim((string)($block['title'] ?? ''));
        $url = trim((string)($block['url'] ?? ''));
        $caption = trim((string)($block['caption'] ?? ''));
        $videoId = self::extractYoutubeId($url);

        $out = '<section class="dm-block dm-block-youtube">';
        if ($title !== '') {
            $out .= '<h3 class="dm-block-heading">🎬 ' . self::e($title) . '</h3>';
        }
        if ($videoId !== null) {
            $embedUrl = 'https://www.youtube-nocookie.com/embed/' . $videoId . '?rel=0';
            $out .= '<div class="dm-video-wrap">'
                . '<iframe src="' . self::e($embedUrl) . '" title="' . self::e($title !== '' ? $title : 'Vídeo tutorial') . '" '
                . 'frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen loading="lazy"></iframe>'
                . '</div>';
        } else {
            $out .= '<div class="dm-callout dm-callout-warning"><strong>URL de YouTube inválida:</strong> informe um link válido do YouTube (ex.: <code>https://youtu.be/...</code>).</div>';
        }
        if ($caption !== '') {
            $out .= '<p class="dm-caption">' . self::e($caption) . '</p>';
        }
        $out .= '</section>';
        return $out;
    }

    /**
     * @param array<string, mixed> $block
     */
    private static function renderImageBlock(array $block, string $baseUrl): string
    {
        $url = trim((string)($block['url'] ?? ''));
        $alt = trim((string)($block['alt'] ?? 'Imagem ilustrativa'));
        $caption = trim((string)($block['caption'] ?? ''));

        if ($url === '') {
            return '';
        }

        // Aceita URLs relativas (/uploads/...) ou http(s)://
        $safeSrc = '';
        if (str_starts_with($url, '/')) {
            $prefix = rtrim($baseUrl, '/');
            $safeSrc = ($prefix !== '' && !str_starts_with($url, $prefix . '/')) ? $prefix . $url : $url;
        } elseif (preg_match('/^https?:\/\//i', $url) === 1) {
            $safeSrc = $url;
        }

        if ($safeSrc === '') {
            return '';
        }

        $out = '<figure class="dm-block dm-block-image">';
        $out .= '<img src="' . self::e($safeSrc) . '" alt="' . self::e($alt) . '" loading="lazy">';
        if ($caption !== '') {
            $out .= '<figcaption class="dm-caption">' . self::e($caption) . '</figcaption>';
        }
        $out .= '</figure>';
        return $out;
    }

    /**
     * @param array<string, mixed> $block
     */
    private static function renderCalloutBlock(array $block): string
    {
        $tone = (string)($block['tone'] ?? 'tip');
        $icons = [
            'tip'     => '💡',
            'info'    => 'ℹ️',
            'warning' => '⚠️',
            'success' => '✅',
        ];
        $icon = $icons[$tone] ?? '💡';
        $title = trim((string)($block['title'] ?? ''));
        $content = (string)($block['content'] ?? '');

        $out = '<aside class="dm-block dm-callout dm-callout-' . self::e($tone) . '">';
        if ($title !== '') {
            $out .= '<div class="dm-callout-title">' . $icon . ' ' . self::e($title) . '</div>';
        }
        $out .= '<div class="dm-callout-body">' . self::renderMarkdown($content) . '</div>';
        $out .= '</aside>';
        return $out;
    }

    /**
     * @param array<string, mixed> $block
     */
    private static function renderChecklistBlock(array $block, string $docSlug, int $blockIndex): string
    {
        $title = trim((string)($block['title'] ?? 'Passo a Passo'));
        $items = is_array($block['items'] ?? null) ? $block['items'] : [];
        if (empty($items)) {
            return '';
        }

        $out = '<section class="dm-block dm-checklist">';
        $out .= '<div class="dm-checklist-title">✅ ' . self::e($title) . '</div>';
        $out .= '<div class="dm-checklist-list">';
        foreach ($items as $i => $item) {
            $key = ($docSlug !== '' ? $docSlug : 'doc') . '__b' . $blockIndex . '__i' . $i;
            $out .= '<label class="dm-check-item">'
                . '<input type="checkbox" class="dm-check-input" data-check-key="' . self::e($key) . '">'
                . '<span>' . self::renderInline((string)$item) . '</span>'
                . '</label>';
        }
        $out .= '</div></section>';
        return $out;
    }

    /**
     * @param array<string, mixed> $block
     */
    private static function renderCodeBlock(array $block): string
    {
        $title = trim((string)($block['title'] ?? ''));
        $lang = trim((string)($block['language'] ?? 'text'));
        $content = (string)($block['content'] ?? '');

        $out = '<section class="dm-block dm-code-block">';
        $out .= '<div class="dm-code-head">'
            . '<span>💻 ' . self::e($title !== '' ? $title : strtoupper($lang)) . '</span>'
            . '<button type="button" class="dm-copy-btn" onclick="dmCopyCode(this)">Copiar</button>'
            . '</div>';
        $out .= '<pre><code>' . self::e($content) . '</code></pre>';
        $out .= '</section>';
        return $out;
    }

    public static function renderMarkdown(string $markdown): string
    {
        $lines = explode("\n", str_replace("\r\n", "\n", trim($markdown)));
        $out = [];
        $inUl = false;
        $inOl = false;

        $closeLists = static function () use (&$inUl, &$inOl, &$out): void {
            if ($inUl) {
                $out[] = '</ul>';
                $inUl = false;
            }
            if ($inOl) {
                $out[] = '</ol>';
                $inOl = false;
            }
        };

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                $closeLists();
                continue;
            }
            if (preg_match('/^(#{1,4})\s+(.+)$/', $line, $m) === 1) {
                $closeLists();
                $lvl = min(4, strlen($m[1]) + 1);
                $out[] = "<h{$lvl}>" . self::renderInline($m[2]) . "</h{$lvl}>";
                continue;
            }
            if (preg_match('/^[-*]\s+(.+)$/', $line, $m) === 1) {
                if ($inOl) {
                    $out[] = '</ol>';
                    $inOl = false;
                }
                if (!$inUl) {
                    $out[] = '<ul>';
                    $inUl = true;
                }
                $out[] = '<li>' . self::renderInline($m[1]) . '</li>';
                continue;
            }
            if (preg_match('/^\d+\.\s+(.+)$/', $line, $m) === 1) {
                if ($inUl) {
                    $out[] = '</ul>';
                    $inUl = false;
                }
                if (!$inOl) {
                    $out[] = '<ol>';
                    $inOl = true;
                }
                $out[] = '<li>' . self::renderInline($m[1]) . '</li>';
                continue;
            }
            if (str_starts_with($line, '> ')) {
                $closeLists();
                $out[] = '<blockquote>' . self::renderInline(substr($line, 2)) . '</blockquote>';
                continue;
            }
            $closeLists();
            $out[] = '<p>' . self::renderInline($line) . '</p>';
        }

        $closeLists();
        return implode("\n", $out);
    }

    private static function renderInline(string $text): string
    {
        $escaped = self::e($text);
        $escaped = preg_replace('/`([^`]+)`/', '<code>$1</code>', $escaped) ?? $escaped;
        $escaped = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/\*([^*]+)\*/', '<em>$1</em>', $escaped) ?? $escaped;
        $escaped = preg_replace_callback(
            '/\[([^\]]+)\]\((https?:\/\/[^\s\)]+|\/[^\s\)]+)\)/',
            static fn (array $m): string => '<a href="' . $m[2] . '" target="_blank" rel="noopener noreferrer">' . $m[1] . '</a>',
            $escaped
        ) ?? $escaped;
        return $escaped;
    }

    private static function e(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    }
}
