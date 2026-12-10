<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;

final class FaqBlockRenderer implements ContentBlockRendererInterface
{
    public function supports(string $blockType): bool
    {
        return $blockType === 'faq';
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $items = $this->normalizeItems($block->data['items'] ?? []);
        if ($items === []) {
            return '';
        }

        $html = '<section class="dblog-faq" aria-label="Perguntas Frequentes"><h3 class="dblog-faq-title">Perguntas Frequentes</h3>';
        foreach ($items as $it) {
            $q = htmlspecialchars($it['q'], ENT_QUOTES, 'UTF-8');
            $a = nl2br(htmlspecialchars($it['a'], ENT_QUOTES, 'UTF-8'));
            $html .= '<details class="dblog-faq-item"><summary>' . $q . '</summary><p>' . $a . '</p></details>';
        }
        $html .= '</section>';
        return $html;
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        $items = $this->normalizeItems($block->data['items'] ?? []);
        if ($items === []) {
            return null;
        }

        $entities = [];
        foreach ($items as $it) {
            $entities[] = [
                '@type'          => 'Question',
                'name'           => $it['q'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text'  => $it['a'],
                ],
            ];
        }

        return [
            '@context'   => 'https://schema.org',
            '@type'      => 'FAQPage',
            'mainEntity' => $entities,
        ];
    }

    /**
     * @return list<array{q: string, a: string}>
     */
    private function normalizeItems(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $q = trim((string)($item['q'] ?? ($item['question'] ?? '')));
            $a = trim((string)($item['a'] ?? ($item['answer'] ?? '')));
            if ($q !== '' && $a !== '') {
                $out[] = ['q' => $q, 'a' => $a];
            }
        }
        return $out;
    }
}
