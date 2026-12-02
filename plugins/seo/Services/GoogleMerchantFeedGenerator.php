<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Services;

use DomainSystem\Plugins\seo\Contracts\MerchantFeedGeneratorInterface;

/**
 * Gerador nativo de Feed XML para Google Merchant Center / Google Shopping (RSS 2.0 + g:).
 */
class GoogleMerchantFeedGenerator implements MerchantFeedGeneratorInterface
{
    public function generateGoogleShoppingXml(array $items, array $channel = []): string
    {
        $channelTitle = $this->escapeXml(trim((string)($channel['title'] ?? 'Loja Oficial')));
        $channelLink = $this->escapeXml(trim((string)($channel['link'] ?? 'https://localhost')));
        $channelDesc = $this->escapeXml(trim((string)($channel['description'] ?? 'Catálogo oficial de produtos')));

        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">',
            '  <channel>',
            "    <title>{$channelTitle}</title>",
            "    <link>{$channelLink}</link>",
            "    <description>{$channelDesc}</description>",
        ];

        $seenIds = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $id = trim((string)($item['id'] ?? ''));
            $title = trim((string)($item['title'] ?? ''));
            $link = trim((string)($item['link'] ?? ''));
            $image = trim((string)($item['image_link'] ?? ''));
            $price = isset($item['price']) && is_numeric($item['price']) ? (float)$item['price'] : 0.0;

            // Critérios obrigatórios do Google Merchant Center
            if ($id === '' || isset($seenIds[$id]) || $title === '' || $price <= 0) {
                continue;
            }
            if (!preg_match('#^https?://#i', $link) || !preg_match('#^https://#i', $image)) {
                continue;
            }

            $seenIds[$id] = true;

            $description = trim(strip_tags((string)($item['description'] ?? $title)));
            if ($description === '') {
                $description = $title;
            }
            $description = mb_substr(preg_replace('/\s+/', ' ', $description) ?: $title, 0, 5000);

            $currency = strtoupper(trim((string)($item['currency'] ?? 'BRL')));
            if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                $currency = 'BRL';
            }
            $formattedPrice = number_format($price, 2, '.', '') . ' ' . $currency;

            $availability = strtolower(trim((string)($item['availability'] ?? 'in_stock')));
            if (!in_array($availability, ['in_stock', 'out_of_stock', 'preorder', 'backorder'], true)) {
                $availability = 'in_stock';
            }

            $condition = strtolower(trim((string)($item['condition'] ?? 'new')));
            if (!in_array($condition, ['new', 'refurbished', 'used'], true)) {
                $condition = 'new';
            }

            $block = [
                '    <item>',
                '      <g:id>' . $this->escapeXml($id) . '</g:id>',
                '      <g:title>' . $this->escapeXml(mb_substr($title, 0, 150)) . '</g:title>',
                '      <g:description>' . $this->escapeXml($description) . '</g:description>',
                '      <g:link>' . $this->escapeXml($link) . '</g:link>',
                '      <g:image_link>' . $this->escapeXml($image) . '</g:image_link>',
                '      <g:availability>' . $availability . '</g:availability>',
                '      <g:price>' . $formattedPrice . '</g:price>',
                '      <g:condition>' . $condition . '</g:condition>',
            ];

            $brand = trim((string)($item['brand'] ?? ''));
            if ($brand !== '') {
                $block[] = '      <g:brand>' . $this->escapeXml(mb_substr($brand, 0, 70)) . '</g:brand>';
            }

            $productType = trim((string)($item['product_type'] ?? ''));
            if ($productType !== '') {
                $block[] = '      <g:product_type>' . $this->escapeXml(mb_substr($productType, 0, 750)) . '</g:product_type>';
            }

            $block[] = '    </item>';
            $lines[] = implode("\n", $block);
        }

        $lines[] = '  </channel>';
        $lines[] = '</rss>';

        return implode("\n", $lines) . "\n";
    }

    private function escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
