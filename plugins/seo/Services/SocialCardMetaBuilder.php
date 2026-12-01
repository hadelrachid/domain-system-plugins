<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Services;

use DomainSystem\Plugins\seo\Contracts\SocialCardMetaBuilderInterface;

/**
 * Construtor nativo de meta tags OpenGraph (WhatsApp, Facebook, LinkedIn) e Twitter Cards.
 */
class SocialCardMetaBuilder implements SocialCardMetaBuilderInterface
{
    public function buildOpenGraphAndTwitter(array $data): array
    {
        $tags = [];

        $title = trim((string)($data['title'] ?? ''));
        $description = trim((string)($data['description'] ?? ''));
        $image = trim((string)($data['image'] ?? ''));
        $url = trim((string)($data['url'] ?? ''));
        $type = trim((string)($data['type'] ?? 'website'));
        $siteName = trim((string)($data['site_name'] ?? ''));
        $locale = trim((string)($data['locale'] ?? 'pt_BR'));

        if ($type !== '') {
            $tags[] = ['type' => 'property', 'name' => 'og:type', 'content' => $type];
        }
        if ($locale !== '') {
            $tags[] = ['type' => 'property', 'name' => 'og:locale', 'content' => $locale];
        }
        if ($siteName !== '') {
            $tags[] = ['type' => 'property', 'name' => 'og:site_name', 'content' => $siteName];
        }
        if ($title !== '') {
            $tags[] = ['type' => 'property', 'name' => 'og:title', 'content' => $title];
        }
        if ($description !== '') {
            $tags[] = ['type' => 'property', 'name' => 'og:description', 'content' => $description];
        }
        if ($url !== '') {
            $tags[] = ['type' => 'property', 'name' => 'og:url', 'content' => $url];
        }
        if ($image !== '') {
            $tags[] = ['type' => 'property', 'name' => 'og:image', 'content' => $image];
        }

        $price = isset($data['price']) && is_numeric($data['price']) ? (float)$data['price'] : 0.0;
        if ($price > 0) {
            $tags[] = [
                'type'    => 'property',
                'name'    => 'product:price:amount',
                'content' => number_format($price, 2, '.', ''),
            ];
            $tags[] = [
                'type'    => 'property',
                'name'    => 'product:price:currency',
                'content' => strtoupper(trim((string)($data['currency'] ?? 'BRL'))),
            ];
        }

        // Twitter / X Card
        $twitterCard = trim((string)($data['twitter_card'] ?? ($image !== '' ? 'summary_large_image' : 'summary')));
        $tags[] = ['type' => 'name', 'name' => 'twitter:card', 'content' => $twitterCard];
        if ($title !== '') {
            $tags[] = ['type' => 'name', 'name' => 'twitter:title', 'content' => $title];
        }
        if ($description !== '') {
            $tags[] = ['type' => 'name', 'name' => 'twitter:description', 'content' => $description];
        }
        if ($image !== '') {
            $tags[] = ['type' => 'name', 'name' => 'twitter:image', 'content' => $image];
        }

        return $tags;
    }
}
