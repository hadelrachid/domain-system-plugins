<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Services;

use DomainSystem\Plugins\seo\Contracts\StructuredDataBuilderInterface;

/**
 * Construtor nativo de JSON-LD / Schema.org (Product, Course, BreadcrumbList, Organization).
 */
class SchemaOrgBuilder implements StructuredDataBuilderInterface
{
    private const SAFE_JSON_FLAGS = JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE
        | JSON_HEX_TAG
        | JSON_HEX_AMP
        | JSON_HEX_APOS
        | JSON_HEX_QUOT;

    public function buildProduct(array $data): array
    {
        $schema = [
            '@context' => 'https://schema.org',
            '@type'    => 'Product',
            'name'     => trim((string)($data['name'] ?? '')),
        ];

        $description = trim((string)($data['description'] ?? ''));
        if ($description !== '') {
            $schema['description'] = $description;
        }

        if (!empty($data['images']) && is_array($data['images'])) {
            $imgs = array_values(array_filter(array_map('strval', $data['images'])));
            if (!empty($imgs)) {
                $schema['image'] = count($imgs) === 1 ? $imgs[0] : $imgs;
            }
        } elseif (!empty($data['image'])) {
            $schema['image'] = (string)$data['image'];
        }

        if (!empty($data['sku'])) {
            $schema['sku'] = (string)$data['sku'];
        }

        if (!empty($data['brand'])) {
            $schema['brand'] = [
                '@type' => 'Brand',
                'name'  => (string)$data['brand'],
            ];
        }

        $price = isset($data['price']) && is_numeric($data['price']) ? (float)$data['price'] : 0.0;
        if ($price > 0) {
            $inStock = !isset($data['in_stock']) || (bool)$data['in_stock'];
            $offer = [
                '@type'         => 'Offer',
                'priceCurrency' => strtoupper((string)($data['currency'] ?? 'BRL')),
                'price'         => number_format($price, 2, '.', ''),
                'availability'  => $inStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            ];
            if (!empty($data['url'])) {
                $offer['url'] = (string)$data['url'];
            }
            $schema['offers'] = $offer;
        }

        $ratingValue = isset($data['rating_value']) && is_numeric($data['rating_value']) ? (float)$data['rating_value'] : 0.0;
        $reviewCount = isset($data['review_count']) && is_numeric($data['review_count']) ? (int)$data['review_count'] : 0;
        if ($ratingValue > 0 && $reviewCount > 0) {
            $schema['aggregateRating'] = [
                '@type'       => 'AggregateRating',
                'ratingValue' => number_format(min(5.0, max(1.0, $ratingValue)), 1, '.', ''),
                'reviewCount' => $reviewCount,
            ];
        }

        return $schema;
    }

    public function buildCourse(array $data): array
    {
        $schema = [
            '@context' => 'https://schema.org',
            '@type'    => 'Course',
            'name'     => trim((string)($data['name'] ?? '')),
        ];

        $description = trim((string)($data['description'] ?? ''));
        if ($description !== '') {
            $schema['description'] = $description;
        }

        if (!empty($data['url'])) {
            $schema['url'] = (string)$data['url'];
        }

        if (!empty($data['provider_name'])) {
            $provider = [
                '@type' => 'Organization',
                'name'  => (string)$data['provider_name'],
            ];
            if (!empty($data['provider_url'])) {
                $provider['sameAs'] = (string)$data['provider_url'];
            }
            $schema['provider'] = $provider;
        }

        $price = isset($data['price']) && is_numeric($data['price']) ? (float)$data['price'] : 0.0;
        if ($price > 0) {
            $schema['offers'] = [
                '@type'         => 'Offer',
                'category'      => 'Paid',
                'priceCurrency' => strtoupper((string)($data['currency'] ?? 'BRL')),
                'price'         => number_format($price, 2, '.', ''),
            ];
        }

        return $schema;
    }

    public function buildBreadcrumb(array $items): array
    {
        $listItems = [];
        $position = 1;

        foreach ($items as $item) {
            $name = trim((string)($item['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $entry = [
                '@type'    => 'ListItem',
                'position' => $position++,
                'name'     => $name,
            ];
            if (!empty($item['url'])) {
                $entry['item'] = (string)$item['url'];
            }
            $listItems[] = $entry;
        }

        return [
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => $listItems,
        ];
    }

    public function buildOrganization(array $data): array
    {
        $schema = [
            '@context' => 'https://schema.org',
            '@type'    => 'Organization',
            'name'     => trim((string)($data['name'] ?? '')),
        ];

        if (!empty($data['url'])) {
            $schema['url'] = (string)$data['url'];
        }
        if (!empty($data['logo'])) {
            $schema['logo'] = (string)$data['logo'];
        }
        if (!empty($data['same_as']) && is_array($data['same_as'])) {
            $links = array_values(array_filter(array_map('strval', $data['same_as'])));
            if (!empty($links)) {
                $schema['sameAs'] = $links;
            }
        }

        return $schema;
    }

    public function buildWebSite(array $data): array
    {
        $schema = [
            '@context' => 'https://schema.org',
            '@type'    => 'WebSite',
            'name'     => trim((string)($data['name'] ?? '')),
        ];

        if (!empty($data['url'])) {
            $schema['url'] = (string)$data['url'];
        }

        $searchTarget = trim((string)($data['search_url_template'] ?? ''));
        if ($searchTarget !== '') {
            $schema['potentialAction'] = [
                '@type'       => 'SearchAction',
                'target'      => [
                    '@type'       => 'EntryPoint',
                    'urlTemplate' => $searchTarget,
                ],
                'query-input' => 'required name=search_term_string',
            ];
        }

        return $schema;
    }

    public function renderScripts(array $schemas): string
    {
        $output = '';

        foreach ($schemas as $schema) {
            if (!is_array($schema) || empty($schema)) {
                continue;
            }
            $json = json_encode($schema, self::SAFE_JSON_FLAGS);
            if ($json === false) {
                continue;
            }
            $output .= '<script type="application/ld+json">' . $json . "</script>\n";
        }

        return $output;
    }
}
