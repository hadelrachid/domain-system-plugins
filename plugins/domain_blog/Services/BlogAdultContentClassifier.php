<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;

/**
 * Classificador de conteúdo adulto (+18) para reviews de Lingeries & Sex Shop no DomainBlog (SRP).
 */
final class BlogAdultContentClassifier
{
    private const ADULT_KEYWORDS = [
        'sex shop',
        'sexshop',
        'lingerie',
        'roupa intima',
        'roupa íntima',
        'moda intima',
        'moda íntima',
        'uso especial',
        'bem-estar intimo',
        'bem-estar íntimo',
        'adulto',
        '+18',
        '18+',
        'erotico',
        'erótico',
        'sensual',
        'vibrador',
        'espartilho',
        'babydoll',
        'baby doll',
    ];

    public static function isAdultCategory(string $category): bool
    {
        $norm = mb_strtolower(trim($category), 'UTF-8');
        if ($norm === '') {
            return false;
        }
        foreach (self::ADULT_KEYWORDS as $kw) {
            if (str_contains($norm, $kw)) {
                return true;
            }
        }
        return false;
    }

    public static function isAdultPost(BlogPostDto $post): bool
    {
        if (self::isAdultCategory($post->category)) {
            return true;
        }

        foreach ($post->tags as $tag) {
            if (self::isAdultCategory($tag)) {
                return true;
            }
        }

        return false;
    }
}
