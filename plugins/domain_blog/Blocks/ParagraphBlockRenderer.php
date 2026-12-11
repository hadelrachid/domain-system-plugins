<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\BlockStyleRendererInterface;
use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Services\BlogBlockStyleRenderer;

final class ParagraphBlockRenderer implements ContentBlockRendererInterface
{
    private readonly BlockStyleRendererInterface $styler;

    public function __construct(?BlockStyleRendererInterface $styler = null)
    {
        $this->styler = $styler ?? new BlogBlockStyleRenderer();
    }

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
        $inlineStyle = is_array($block->data['style'] ?? null)
            ? $this->styler->buildInlineStyle($block->data['style'])
            : '';
        $styleAttr = $inlineStyle !== '' ? ' style="' . htmlspecialchars($inlineStyle, ENT_QUOTES, 'UTF-8') . '"' : '';
        $safe = $this->styler->formatRichInlineText($text);
        return '<p class="dblog-paragraph"' . $styleAttr . '>' . $safe . '</p>';
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
