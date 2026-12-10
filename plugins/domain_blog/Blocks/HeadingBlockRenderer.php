<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;

final class HeadingBlockRenderer implements ContentBlockRendererInterface
{
    public function supports(string $blockType): bool
    {
        return $blockType === 'heading';
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $text = trim((string)($block->data['text'] ?? ''));
        if ($text === '') {
            return '';
        }
        $level = (int)($block->data['level'] ?? 2);
        if ($level < 2 || $level > 4) {
            $level = 2;
        }
        $safe = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        return "<h{$level} class=\"dblog-heading dblog-h{$level}\">{$safe}</h{$level}>";
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
