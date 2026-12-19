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

    /**
     * Chaves técnicas que não representam texto legível ao usuário.
     *
     * @var list<string>
     */
    private const IGNORED_KEYS = ['url', 'image', 'image_url', 'product_url', 'affiliate_url', 'cta_url', 'level', 'max_level', 'variant', 'score', 'sku', 'price', 'badge', 'style', 'product_ref'];

    public function estimateMinutes(BlogPostDto $post): int
    {
        $chunks = [$post->title, $post->excerpt];

        foreach ($post->blocks as $block) {
            if (!$block instanceof ContentBlockDto) {
                continue;
            }
            $this->collectTextChunks($block->data, $chunks);
        }

        $plain = trim(preg_replace('/\s+/u', ' ', implode(' ', $chunks)) ?? '');
        if ($plain === '') {
            return 1;
        }

        $words = count(preg_split('/\s+/u', $plain) ?: []);
        return max(1, (int)ceil($words / self::WORDS_PER_MINUTE));
    }

    /**
     * Extrai texto legível recursivamente de qualquer estrutura de bloco (OCP),
     * suportando automaticamente blocos futuros sem precisar alterar esta classe.
     *
     * @param array<mixed> $data
     * @param list<string> $chunks
     */
    private function collectTextChunks(array $data, array &$chunks): void
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::IGNORED_KEYS, true)) {
                continue;
            }
            if (is_string($value)) {
                $trimmed = trim($value);
                if ($trimmed !== '' && !preg_match('#^https?://#i', $trimmed)) {
                    $chunks[] = $trimmed;
                }
            } elseif (is_array($value)) {
                $this->collectTextChunks($value, $chunks);
            }
        }
    }
}
