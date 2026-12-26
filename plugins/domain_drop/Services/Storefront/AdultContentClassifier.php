<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services\Storefront;

use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;

/**
 * Classificador de conteúdo adulto (+18) para Lingeries & Sex Shop no DomainDrop (SRP).
 */
final class AdultContentClassifier
{
    private const ADULT_CATEGORY_KEYWORDS = [
        'sex shop',
        'sexshop',
        'lingerie',
        'roupa intima',
        'roupa íntima',
        'moda intima',
        'moda íntima',
        'novidades & uso especial',
        'uso especial',
        'bem-estar intimo',
        'bem-estar íntimo',
        'adulto',
        '+18',
        '18+',
        'erotico',
        'erótico',
        'sensual',
    ];

    private const ADULT_TEXT_KEYWORDS = [
        'sex shop',
        'sexshop',
        'lingerie',
        'vibrador',
        'erotico',
        'erótico',
        'sensual',
        'espartilho',
        'corpete',
        'babydoll',
        'baby doll',
        'calcinha',
        'sutia',
        'sutiã',
        'fantasia sensual',
        'lubrificante intimo',
        'lubrificante íntimo',
    ];

    public static function isAdultCategory(string $category): bool
    {
        $norm = mb_strtolower(trim($category), 'UTF-8');
        if ($norm === '') {
            return false;
        }
        foreach (self::ADULT_CATEGORY_KEYWORDS as $kw) {
            if (str_contains($norm, $kw)) {
                return true;
            }
        }
        return false;
    }

    public static function isAdultProduct(DropshipProductDto $product): bool
    {
        if (!empty($product->attributes['is_adult']) && filter_var($product->attributes['is_adult'], FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        if (self::isAdultCategory($product->category)) {
            return true;
        }

        $haystack = mb_strtolower(trim($product->title . ' ' . $product->slug), 'UTF-8');
        foreach (self::ADULT_TEXT_KEYWORDS as $kw) {
            if (str_contains($haystack, $kw)) {
                return true;
            }
        }

        return false;
    }
}
