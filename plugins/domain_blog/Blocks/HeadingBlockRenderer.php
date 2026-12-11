<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\BlockStyleRendererInterface;
use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Services\BlogBlockStyleRenderer;

final class HeadingBlockRenderer implements ContentBlockRendererInterface
{
    private readonly BlockStyleRendererInterface $styler;

    public function __construct(?BlockStyleRendererInterface $styler = null)
    {
        $this->styler = $styler ?? new BlogBlockStyleRenderer();
    }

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
        $inlineStyle = is_array($block->data['style'] ?? null)
            ? $this->styler->buildInlineStyle($block->data['style'])
            : '';
        $styleAttr = $inlineStyle !== '' ? ' style="' . htmlspecialchars($inlineStyle, ENT_QUOTES, 'UTF-8') . '"' : '';
        $safe = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        return "<h{$level} class=\"dblog-heading dblog-h{$level}\"{$styleAttr}>{$safe}</h{$level}>";
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
