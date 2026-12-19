<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\BlockStyleRendererInterface;
use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Services\BlogMarkdownRenderer;

/**
 * Bloco editorial de Destaque / Aviso (`callout`): Dica, Atenção, Resumo Rápido ou Cuidado.
 */
final class CalloutBlockRenderer implements ContentBlockRendererInterface
{
    /** @var list<string> */
    public const ALLOWED_VARIANTS = ['tip', 'warning', 'summary', 'danger'];

    /** @var array<string, array{icon: string, default_title: string}> */
    private const VARIANT_META = [
        'tip'     => ['icon' => '💡', 'default_title' => 'Dica'],
        'warning' => ['icon' => '⚠️', 'default_title' => 'Atenção'],
        'summary' => ['icon' => '✅', 'default_title' => 'Resumo Rápido'],
        'danger'  => ['icon' => '🚫', 'default_title' => 'Cuidado'],
    ];

    private readonly BlogMarkdownRenderer $markdown;

    public function __construct(?BlockStyleRendererInterface $styler = null)
    {
        $this->markdown = new BlogMarkdownRenderer($styler);
    }

    public function supports(string $blockType): bool
    {
        return $blockType === 'callout';
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $text = trim((string)($block->data['text'] ?? ''));
        $title = trim((string)($block->data['title'] ?? ''));
        if ($text === '' && $title === '') {
            return '';
        }

        $variant = strtolower(trim((string)($block->data['variant'] ?? 'tip')));
        if (!in_array($variant, self::ALLOWED_VARIANTS, true)) {
            $variant = 'tip';
        }

        $meta = self::VARIANT_META[$variant];
        $displayTitle = $title !== '' ? $title : $meta['default_title'];
        $safeTitle = htmlspecialchars($displayTitle, ENT_QUOTES, 'UTF-8');
        $bodyHtml = $text !== '' ? $this->markdown->render($text) : '';

        return '<aside class="dblog-callout dblog-callout--' . $variant . '" role="note">'
            . '<div class="dblog-callout-head"><span class="dblog-callout-icon" aria-hidden="true">' . $meta['icon'] . '</span>'
            . '<strong class="dblog-callout-title">' . $safeTitle . '</strong></div>'
            . ($bodyHtml !== '' ? '<div class="dblog-callout-body">' . $bodyHtml . '</div>' : '')
            . '</aside>';
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
