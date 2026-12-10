<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;

final class ProsConsBlockRenderer implements ContentBlockRendererInterface
{
    public function supports(string $blockType): bool
    {
        return $blockType === 'pros_cons';
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $pros = $this->normalizeLines($block->data['pros'] ?? []);
        $cons = $this->normalizeLines($block->data['cons'] ?? []);
        if ($pros === [] && $cons === []) {
            return '';
        }

        $html = '<div class="dblog-pros-cons">';
        $html .= '<div class="dblog-pros"><strong>✅ Pontos Positivos</strong><ul>';
        foreach ($pros as $p) {
            $html .= '<li>' . htmlspecialchars($p, ENT_QUOTES, 'UTF-8') . '</li>';
        }
        $html .= '</ul></div>';

        $html .= '<div class="dblog-cons"><strong>⚠️ Pontos de Atenção</strong><ul>';
        foreach ($cons as $c) {
            $html .= '<li>' . htmlspecialchars($c, ENT_QUOTES, 'UTF-8') . '</li>';
        }
        $html .= '</ul></div>';
        $html .= '</div>';

        return $html;
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }

    /**
     * @return list<string>
     */
    private function normalizeLines(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/\r?\n/', $raw) ?: [];
        }
        $out = [];
        if (is_array($raw)) {
            foreach ($raw as $item) {
                $t = trim((string)$item);
                if ($t !== '') {
                    $out[] = $t;
                }
            }
        }
        return $out;
    }
}
