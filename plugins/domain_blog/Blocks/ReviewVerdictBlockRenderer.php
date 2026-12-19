<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;

/**
 * Bloco de Veredito & Nota de Review (`review_verdict`).
 * Exibe nota geral (0 a 10), selo de conclusão, resumo editorial e barras por critério.
 */
final class ReviewVerdictBlockRenderer implements ContentBlockRendererInterface
{
    public function supports(string $blockType): bool
    {
        return $blockType === 'review_verdict';
    }

    /**
     * Normaliza lista de critérios a partir de array estruturado ou texto "Critério | Nota".
     *
     * @param mixed $raw
     * @return list<array{label: string, score: float}>
     */
    public static function parseCriteria(mixed $raw): array
    {
        $items = [];
        if (is_string($raw)) {
            $lines = preg_split('/\r?\n/', $raw) ?: [];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $parts = explode('|', $line, 2);
                $label = trim($parts[0]);
                $score = isset($parts[1]) ? self::clampScore($parts[1]) : 8.0;
                if ($label !== '') {
                    $items[] = ['label' => $label, 'score' => $score];
                }
            }
        } elseif (is_array($raw)) {
            foreach ($raw as $entry) {
                if (is_array($entry)) {
                    $label = trim((string)($entry['label'] ?? ($entry['name'] ?? '')));
                    if ($label !== '') {
                        $items[] = [
                            'label' => $label,
                            'score' => self::clampScore($entry['score'] ?? 8.0),
                        ];
                    }
                } elseif (is_string($entry) && trim($entry) !== '') {
                    $parts = explode('|', trim($entry), 2);
                    $label = trim($parts[0]);
                    if ($label !== '') {
                        $items[] = [
                            'label' => $label,
                            'score' => isset($parts[1]) ? self::clampScore($parts[1]) : 8.0,
                        ];
                    }
                }
            }
        }
        return array_slice($items, 0, 10);
    }

    public static function clampScore(mixed $val): float
    {
        $str = str_replace(',', '.', trim((string)$val));
        $num = is_numeric($str) ? (float)$str : 0.0;
        if ($num < 0.0) {
            return 0.0;
        }
        if ($num > 10.0) {
            return 10.0;
        }
        return round($num, 1);
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $d = $block->data;
        $title = trim((string)($d['title'] ?? 'Veredito Final'));
        if ($title === '') {
            $title = 'Veredito Final';
        }
        $badge = trim((string)($d['badge'] ?? ''));
        $summary = trim((string)($d['summary'] ?? ''));
        $criteria = self::parseCriteria($d['criteria'] ?? []);

        $hasExplicitScore = isset($d['score']) && trim((string)$d['score']) !== '';
        if ($hasExplicitScore) {
            $score = self::clampScore($d['score']);
        } elseif ($criteria !== []) {
            $sum = 0.0;
            foreach ($criteria as $c) {
                $sum += $c['score'];
            }
            $score = round($sum / count($criteria), 1);
        } else {
            if ($summary === '' && $badge === '') {
                return '';
            }
            $score = 8.5;
        }

        $scoreFormatted = number_format($score, 1, ',', '');
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $criteriaHtml = '';
        if ($criteria !== []) {
            $rows = '';
            foreach ($criteria as $c) {
                $pct = (int)round($c['score'] * 10);
                $cScore = number_format($c['score'], 1, ',', '');
                $rows .= '<div class="dblog-verdict-crit">'
                    . '<div class="dblog-verdict-crit-head">'
                    . '<span>' . $esc($c['label']) . '</span>'
                    . '<strong>' . $cScore . '/10</strong>'
                    . '</div>'
                    . '<div class="dblog-verdict-bar"><span style="width:' . $pct . '%"></span></div>'
                    . '</div>';
            }
            $criteriaHtml = '<div class="dblog-verdict-criteria">' . $rows . '</div>';
        }

        return '<section class="dblog-verdict" aria-label="Veredito da análise">'
            . '<div class="dblog-verdict-top">'
            . '<div class="dblog-verdict-score" aria-label="Nota ' . $scoreFormatted . ' de 10">'
            . '<span class="dblog-verdict-num">' . $scoreFormatted . '</span>'
            . '<span class="dblog-verdict-max">/ 10</span>'
            . '</div>'
            . '<div class="dblog-verdict-meta">'
            . ($badge !== '' ? '<span class="dblog-verdict-badge">🏆 ' . $esc($badge) . '</span>' : '')
            . '<h3 class="dblog-verdict-title">' . $esc($title) . '</h3>'
            . ($summary !== '' ? '<p class="dblog-verdict-summary">' . $esc($summary) . '</p>' : '')
            . '</div>'
            . '</div>'
            . $criteriaHtml
            . '</section>';
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
