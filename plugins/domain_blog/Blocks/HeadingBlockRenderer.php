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
        $anchor = trim((string)($context['_heading_anchor'] ?? ''));
        $idAttr = $anchor !== '' ? ' id="' . htmlspecialchars($anchor, ENT_QUOTES, 'UTF-8') . '"' : '';
        $safe = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        return "<h{$level}{$idAttr} class=\"dblog-heading dblog-h{$level}\"{$styleAttr}>{$safe}</h{$level}>";
    }

    public static function slugifyAnchor(string $text): string
    {
        $lower = mb_strtolower(trim($text), 'UTF-8');
        $map = [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
        ];
        $base = strtr($lower, $map);
        $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', $base), '-');
        if ($slug === '') {
            $slug = 'secao';
        }
        $trimmed = rtrim(substr($slug, 0, 48), '-');
        return 'sec-' . ($trimmed !== '' ? $trimmed : 'secao');
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
