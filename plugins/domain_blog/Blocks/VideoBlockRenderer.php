<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer;

/**
 * Bloco de Vídeo (OCP): suporta YouTube (watch, youtu.be, shorts, embed),
 * Vimeo e arquivos diretos MP4/WebM com privacidade (`youtube-nocookie`, `dnt=1`),
 * `loading="lazy"` e `aspect-ratio: 16/9` (zero CLS / PageSpeed 100).
 */
final class VideoBlockRenderer implements ContentBlockRendererInterface
{
    public function supports(string $blockType): bool
    {
        return $blockType === 'video';
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $url = BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)($block->data['url'] ?? ''));
        if ($url === '') {
            return '';
        }

        $caption = trim((string)($block->data['caption'] ?? ''));
        $title = $caption !== '' ? $caption : 'Vídeo incorporado';
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $embed = self::resolveEmbed($url);
        if ($embed === null) {
            return '';
        }

        $html = '<figure class="dblog-figure dblog-video-figure">';
        $html .= '<div class="dblog-video-wrap">';
        if ($embed['kind'] === 'iframe') {
            $html .= '<iframe src="' . $esc($embed['src']) . '" title="' . $esc($title) . '" loading="lazy" '
                . 'referrerpolicy="strict-origin-when-cross-origin" '
                . 'allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" '
                . 'allowfullscreen></iframe>';
        } else {
            $html .= '<video controls preload="metadata" playsinline src="' . $esc($embed['src']) . '"></video>';
        }
        $html .= '</div>';
        if ($caption !== '') {
            $html .= '<figcaption class="dblog-caption">' . $esc($caption) . '</figcaption>';
        }
        $html .= '</figure>';

        return $html;
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }

    /**
     * Whitelist estrita de provedores confiáveis (YouTube, Vimeo ou vídeo direto MP4/WebM/Ogg).
     *
     * @return ?array{kind: 'iframe'|'video', src: string}
     */
    public static function resolveEmbed(string $url): ?array
    {
        // 1. YouTube: watch?v=ID, youtu.be/ID, shorts/ID, embed/ID
        if (preg_match('#^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/)|youtu\.be/|youtube-nocookie\.com/embed/)([a-zA-Z0-9_-]{11})(?:[?&/\#]|$)#i', $url, $m) === 1) {
            return [
                'kind' => 'iframe',
                'src'  => 'https://www.youtube-nocookie.com/embed/' . $m[1],
            ];
        }

        // 2. Vimeo: vimeo.com/123456789 ou player.vimeo.com/video/123456789
        if (preg_match('#^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d{6,15})(?:[?&/\#]|$)#i', $url, $m) === 1) {
            return [
                'kind' => 'iframe',
                'src'  => 'https://player.vimeo.com/video/' . $m[1] . '?dnt=1',
            ];
        }

        // 3. Vídeo direto (.mp4, .webm, .ogg) em http(s) ou caminho local
        $pathOnly = (string)(parse_url($url, PHP_URL_PATH) ?? '');
        if (preg_match('/\.(mp4|webm|ogg)$/i', $pathOnly) === 1) {
            return [
                'kind' => 'video',
                'src'  => $url,
            ];
        }

        return null;
    }
}
