<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\BlockRendererRegistryInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlockStyleRendererInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogProductCatalogProviderInterface;
use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Services\BlogBlockStyleRenderer;

/**
 * Registro central de renderizadores de blocos (OCP / DIP).
 */
final class BlockRendererRegistry implements BlockRendererRegistryInterface
{
    /** @var list<ContentBlockRendererInterface> */
    private array $renderers = [];

    /**
     * @param list<ContentBlockRendererInterface> $renderers
     */
    public function __construct(array $renderers = [])
    {
        foreach ($renderers as $r) {
            $this->register($r);
        }
    }

    /**
     * @param ?\Closure(float): string $moneyFormatter
     */
    public static function createDefault(
        ?BlogProductCatalogProviderInterface $catalogProvider = null,
        ?BlockStyleRendererInterface $styleRenderer = null,
        ?\Closure $moneyFormatter = null
    ): self {
        $styler = $styleRenderer ?? new BlogBlockStyleRenderer();
        return new self([
            new ParagraphBlockRenderer($styler),
            new HeadingBlockRenderer($styler),
            new ImageBlockRenderer(),
            new ImageCarouselBlockRenderer(),
            new VideoBlockRenderer(),
            new TableBlockRenderer($styler),
            new ProsConsBlockRenderer(),
            new FaqBlockRenderer(),
            new ProductOfferCardBlockRenderer($catalogProvider, $moneyFormatter),
            new AffiliateOfferBlockRenderer(),
            new ReviewVerdictBlockRenderer(),
            new ComparisonGridBlockRenderer(),
            new CouponBoxBlockRenderer(),
            new CalloutBlockRenderer($styler),
            new StepsBlockRenderer(),
            new TocBlockRenderer(),
            new CtaBannerBlockRenderer($styler),
            new DividerBlockRenderer(),
        ]);
    }

    public function register(ContentBlockRendererInterface $renderer): void
    {
        $this->renderers[] = $renderer;
    }

    /**
     * @param list<ContentBlockDto> $blocks
     * @param array<string, mixed> $context
     */
    public function renderAll(array $blocks, array $context = []): string
    {
        usort($blocks, static fn (ContentBlockDto $a, ContentBlockDto $b): int => $a->position <=> $b->position);

        $hasToc = false;
        foreach ($blocks as $b) {
            if ($b->type === 'toc') {
                $hasToc = true;
                break;
            }
        }

        $headingAnchors = [];
        if ($hasToc) {
            $tocEntries = [];
            $usedIds = [];
            foreach ($blocks as $idx => $b) {
                if ($b->type !== 'heading') {
                    continue;
                }
                $text = trim((string)($b->data['text'] ?? ''));
                if ($text === '') {
                    continue;
                }
                $level = (int)($b->data['level'] ?? 2);
                if ($level < 2 || $level > 4) {
                    $level = 2;
                }
                $baseId = HeadingBlockRenderer::slugifyAnchor($text);
                $anchorId = $baseId;
                $n = 2;
                while (isset($usedIds[$anchorId])) {
                    $anchorId = $baseId . '-' . $n;
                    $n++;
                }
                $usedIds[$anchorId] = true;
                $headingAnchors[$idx] = $anchorId;
                $tocEntries[] = ['id' => $anchorId, 'level' => $level, 'text' => $text];
            }
            $context['_toc_entries'] = $tocEntries;
        }

        $html = '';
        foreach ($blocks as $idx => $block) {
            $blockContext = $context;
            if (isset($headingAnchors[$idx])) {
                $blockContext['_heading_anchor'] = $headingAnchors[$idx];
            }
            foreach ($this->renderers as $renderer) {
                if ($renderer->supports($block->type)) {
                    $html .= $renderer->render($block, $blockContext) . "\n";
                    break;
                }
            }
        }
        return $html;
    }

    /**
     * @param list<ContentBlockDto> $blocks
     * @return list<array<string, mixed>>
     */
    public function collectJsonLd(array $blocks): array
    {
        $schemas = [];
        foreach ($blocks as $block) {
            foreach ($this->renderers as $renderer) {
                if ($renderer->supports($block->type)) {
                    $sd = $renderer->extractStructuredData($block);
                    if (is_array($sd) && $sd !== []) {
                        $schemas[] = $sd;
                    }
                    break;
                }
            }
        }
        return $schemas;
    }
}
