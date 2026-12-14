<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;

/**
 * Renderizador OCP de Separador visual (`divider`) entre seções do artigo.
 * Variantes suportadas: 'gold' (linha dourada elegante), 'subtle' (linha discreta) e 'dots' (três pontos).
 */
final class DividerBlockRenderer implements ContentBlockRendererInterface
{
    public const ALLOWED_VARIANTS = ['gold', 'subtle', 'dots'];

    public function supports(string $blockType): bool
    {
        return $blockType === 'divider';
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $variant = strtolower(trim((string)($block->data['variant'] ?? 'gold')));
        if (!in_array($variant, self::ALLOWED_VARIANTS, true)) {
            $variant = 'gold';
        }

        if ($variant === 'dots') {
            return '<div class="dblog-divider dblog-divider-dots" role="separator" aria-hidden="true"><span></span><span></span><span></span></div>';
        }

        $cls = $variant === 'subtle' ? 'dblog-divider dblog-divider-subtle' : 'dblog-divider dblog-divider-gold';
        return '<hr class="' . $cls . '" role="separator">';
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
