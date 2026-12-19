<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Blocks;

use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;

/**
 * Bloco de Passo a Passo / Tutorial Numerado (`steps`).
 */
final class StepsBlockRenderer implements ContentBlockRendererInterface
{
    public function supports(string $blockType): bool
    {
        return $blockType === 'steps';
    }

    /**
     * @param mixed $raw
     * @return list<array{title: string, description: string}>
     */
    public static function parseSteps(mixed $raw, ?int $limit = 30): array
    {
        $steps = [];
        if (is_string($raw)) {
            foreach (preg_split('/\r?\n/', $raw) ?: [] as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $parts = explode('|', $line, 2);
                $title = trim($parts[0]);
                $desc = isset($parts[1]) ? trim($parts[1]) : '';
                if ($title !== '' || $desc !== '') {
                    $steps[] = ['title' => $title, 'description' => $desc];
                }
            }
        } elseif (is_array($raw)) {
            foreach ($raw as $entry) {
                if (is_array($entry)) {
                    $title = trim((string)($entry['title'] ?? ''));
                    $desc = trim((string)($entry['description'] ?? ($entry['text'] ?? '')));
                    if ($title !== '' || $desc !== '') {
                        $steps[] = ['title' => $title, 'description' => $desc];
                    }
                } elseif (is_string($entry) && trim($entry) !== '') {
                    $parts = explode('|', trim($entry), 2);
                    $steps[] = [
                        'title'       => trim($parts[0]),
                        'description' => isset($parts[1]) ? trim($parts[1]) : '',
                    ];
                }
            }
        }

        return $limit !== null ? array_slice($steps, 0, $limit) : $steps;
    }

    public function render(ContentBlockDto $block, array $context = []): string
    {
        $steps = self::parseSteps($block->data['items'] ?? []);
        if ($steps === []) {
            return '';
        }

        $title = trim((string)($block->data['title'] ?? ''));
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $lis = '';
        foreach ($steps as $idx => $step) {
            $num = $idx + 1;
            $lis .= '<li class="dblog-step-item">'
                . '<span class="dblog-step-num" aria-hidden="true">' . $num . '</span>'
                . '<div class="dblog-step-body">'
                . ($step['title'] !== '' ? '<strong class="dblog-step-title">' . $esc($step['title']) . '</strong>' : '')
                . ($step['description'] !== '' ? '<p class="dblog-step-desc">' . $esc($step['description']) . '</p>' : '')
                . '</div>'
                . '</li>';
        }

        return '<section class="dblog-steps" aria-label="Passo a passo">'
            . ($title !== '' ? '<h3 class="dblog-steps-heading">📋 ' . $esc($title) . '</h3>' : '')
            . '<ol class="dblog-steps-list">' . $lis . '</ol>'
            . '</section>';
    }

    public function extractStructuredData(ContentBlockDto $block): ?array
    {
        return null;
    }
}
