<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;

final class ParagraphBlockRenderer implements ContentBlockRendererInterface
{
    public function supports(string $blockType): bool
    {
        return $blockType === 'paragraph';
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $text = trim((string)($block->data['text'] ?? ''));
        if ($text === '') {
            return '';
        }
        $safe = nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'));
        return '<p class="dblog-paragraph">' . $safe . '</p>';
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
