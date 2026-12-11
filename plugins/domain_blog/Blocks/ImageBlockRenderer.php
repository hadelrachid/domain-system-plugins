<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer;

final class ImageBlockRenderer implements ContentBlockRendererInterface
{
    public function supports(string $blockType): bool
    {
        return $blockType === 'image';
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $url = BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)($block->data['url'] ?? ''));
        if ($url === '') {
            return '';
        }
        $caption = trim((string)($block->data['caption'] ?? ''));
        $rawAlt = trim((string)($block->data['alt'] ?? ''));
        $alt = htmlspecialchars($rawAlt !== '' ? $rawAlt : $caption, ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');

        $html = '<figure class="dblog-figure">';
        $html .= '<img src="' . $safeUrl . '" alt="' . $alt . '" width="800" height="450" loading="lazy" decoding="async" class="dblog-img">';
        if ($caption !== '') {
            $html .= '<figcaption class="dblog-caption">' . htmlspecialchars($caption, ENT_QUOTES, 'UTF-8') . '</figcaption>';
        }
        $html .= '</figure>';
        return $html;
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
