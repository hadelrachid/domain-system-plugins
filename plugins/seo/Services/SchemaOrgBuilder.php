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
        $rawName = preg_replace('/\s+/u', ' ', trim((string)($data['name'] ?? ''))) ?? '';
        $name = $this->truncateMerchantName($rawName, 150);

        $schema = [
            '@context' => 'https://schema.org',
            '@type'    => 'Product',
            'name'     => $name,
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

        $mpn = trim((string)($data['mpn'] ?? ''));
        if ($mpn !== '') {
            $schema['mpn'] = $mpn;
        }

        $gtin = preg_replace('/\D/', '', (string)($data['gtin'] ?? '')) ?: '';
        if (in_array(strlen($gtin), [8, 12, 13, 14], true)) {
            $schema['gtin'] = $gtin;
        }

        if (!empty($data['brand'])) {
            $schema['brand'] = [
                '@type' => 'Brand',
                'name'  => trim((string)$data['brand']),
            ];
        }

        $price = isset($data['price']) && is_numeric($data['price']) ? (float)$data['price'] : 0.0;
        if ($price > 0) {
            $currency = strtoupper((string)($data['currency'] ?? 'BRL'));
            $inStock = !isset($data['in_stock']) || (bool)$data['in_stock'];
            $offer = [
                '@type'           => 'Offer',
                'priceCurrency'   => $currency,
                'price'           => number_format($price, 2, '.', ''),
                'priceValidUntil' => (string)($data['price_valid_until'] ?? date('Y-m-d', strtotime('+30 days'))),
                'itemCondition'   => 'https://schema.org/NewCondition',
                'availability'    => $inStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            ];
            if (!empty($data['url'])) {
                $offer['url'] = (string)$data['url'];
            }

            // Política de devolução real do comerciante (Google Merchant Listings)
            if (!empty($data['return_policy']) && is_array($data['return_policy'])) {
                $rp = $data['return_policy'];
                $retCountry = strtoupper(trim((string)($rp['country'] ?? 'BR'))) ?: 'BR';
                $retDays = max(1, (int)($rp['days'] ?? 7));
                $freeReturn = !isset($rp['free_return']) || (bool)$rp['free_return'];
                $offer['hasMerchantReturnPolicy'] = [
                    '@type'                => 'MerchantReturnPolicy',
                    'applicableCountry'    => $retCountry,
                    'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
                    'merchantReturnDays'   => $retDays,
                    'returnMethod'         => 'https://schema.org/ReturnByMail',
                    'returnFees'           => $freeReturn
                        ? 'https://schema.org/FreeReturn'
                        : 'https://schema.org/ReturnFeesCustomerResponsibility',
                ];
            }

            // Detalhes reais de frete e prazo de entrega (Google Merchant Listings)
            if (!empty($data['shipping_details']) && is_array($data['shipping_details'])) {
                $sd = $data['shipping_details'];
                $sdCountry = strtoupper(trim((string)($sd['country'] ?? 'BR'))) ?: 'BR';
                $sdRate = isset($sd['rate']) && is_numeric($sd['rate']) ? max(0.0, (float)$sd['rate']) : 0.0;
                $sdCurrency = strtoupper(trim((string)($sd['currency'] ?? $currency))) ?: $currency;
                $hMin = max(0, (int)($sd['handling_min'] ?? 1));
                $hMax = max($hMin, (int)($sd['handling_max'] ?? 3));
                $tMin = max(1, (int)($sd['transit_min'] ?? 3));
                $tMax = max($tMin, (int)($sd['transit_max'] ?? 12));

                $offer['shippingDetails'] = [
                    '@type' => 'OfferShippingDetails',
                    'shippingRate' => [
                        '@type'    => 'MonetaryAmount',
                        'value'    => number_format($sdRate, 2, '.', ''),
                        'currency' => $sdCurrency,
                    ],
                    'shippingDestination' => [
                        '@type'          => 'DefinedRegion',
                        'addressCountry' => $sdCountry,
                    ],
                    'deliveryTime' => [
                        '@type' => 'ShippingDeliveryTime',
                        'handlingTime' => [
                            '@type'    => 'QuantitativeValue',
                            'minValue' => $hMin,
                            'maxValue' => $hMax,
                            'unitCode' => 'DAY',
                        ],
                        'transitTime' => [
                            '@type'    => 'QuantitativeValue',
                            'minValue' => $tMin,
                            'maxValue' => $tMax,
                            'unitCode' => 'DAY',
                        ],
                    ],
                ];
            }

            $schema['offers'] = $offer;
        }

        // Avaliações reais de clientes (nunca fabricar avaliações falsas)
        $validReviews = [];
        if (!empty($data['reviews']) && is_array($data['reviews'])) {
            foreach ($data['reviews'] as $rev) {
                if (!is_array($rev)) {
                    continue;
                }
                $revRating = isset($rev['rating']) && is_numeric($rev['rating']) ? (float)$rev['rating'] : 0.0;
                $revAuthor = trim((string)($rev['author'] ?? ''));
                $revBody = trim((string)($rev['comment'] ?? ($rev['body'] ?? '')));
                if ($revRating < 1.0 || $revAuthor === '') {
                    continue;
                }
                $revEntry = [
                    '@type'        => 'Review',
                    'author'       => ['@type' => 'Person', 'name' => $revAuthor],
                    'reviewRating' => [
                        '@type'       => 'Rating',
                        'ratingValue' => number_format(min(5.0, max(1.0, $revRating)), 1, '.', ''),
                        'bestRating'  => '5',
                        'worstRating' => '1',
                    ],
                ];
                if ($revBody !== '') {
                    $revEntry['reviewBody'] = $revBody;
                }
                if (!empty($rev['date'])) {
                    $revEntry['datePublished'] = substr((string)$rev['date'], 0, 10);
                }
                $validReviews[] = $revEntry;
                if (count($validReviews) >= 10) {
                    break;
                }
            }
        }
        if ($validReviews !== []) {
            $schema['review'] = $validReviews;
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

    private function truncateMerchantName(string $name, int $maxLength = 150): string
    {
        if (mb_strlen($name, 'UTF-8') <= $maxLength) {
            return $name;
        }
        $cut = mb_substr($name, 0, $maxLength - 3, 'UTF-8');
        $lastSpace = mb_strrpos($cut, ' ', 0, 'UTF-8');
        if ($lastSpace !== false && $lastSpace > (int)($maxLength * 0.6)) {
            $cut = mb_substr($cut, 0, $lastSpace, 'UTF-8');
        }
        return rtrim($cut, " \t\n\r\0\x0B-,.;:") . '...';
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
