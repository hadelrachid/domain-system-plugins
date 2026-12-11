<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;

/**
 * Calcula o tempo estimado de leitura (em minutos) de um artigo estruturado em blocos (SRP).
 */
final class BlogReadingTimeCalculator
{
    private const WORDS_PER_MINUTE = 200;

    public function estimateMinutes(BlogPostDto $post): int
    {
        $chunks = [$post->title, $post->excerpt];

        foreach ($post->blocks as $block) {
            if (!$block instanceof ContentBlockDto) {
                continue;
            }
            $data = $block->data;
            foreach (['text', 'title', 'subtitle', 'caption'] as $k) {
                if (!empty($data[$k]) && is_string($data[$k])) {
                    $chunks[] = $data[$k];
                }
            }
            foreach (['pros', 'cons'] as $k) {
                if (!empty($data[$k])) {
                    $chunks[] = is_array($data[$k]) ? implode(' ', array_map('strval', $data[$k])) : (string)$data[$k];
                }
            }
            if (!empty($data['items']) && is_array($data['items'])) {
                foreach ($data['items'] as $it) {
                    if (is_array($it)) {
                        $chunks[] = (string)($it['q'] ?? '') . ' ' . (string)($it['a'] ?? '');
                    }
                }
            }
        }

        $plain = trim(preg_replace('/\s+/u', ' ', implode(' ', $chunks)) ?? '');
        if ($plain === '') {
            return 1;
        }

        $words = count(preg_split('/\s+/u', $plain) ?: []);
        return max(1, (int)ceil($words / self::WORDS_PER_MINUTE));
    }

    public function formatPublishedBr(?string $datetime): string
    {
        if ($datetime === null || trim($datetime) === '') {
            return '';
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return $datetime;
        }
        return date('d/m/Y \à\s H:i', $ts);
    }
}
