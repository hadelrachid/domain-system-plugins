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
            // Defesa em profundidade: remove URLs externas brutas que o Google Merchant Center reprova
            $description = trim((string)preg_replace('#https?://\S+#i', '', $description));
            $description = trim((string)preg_replace('/\s+/', ' ', $description));
            if ($description === '') {
                $description = $title;
            }
            $description = mb_substr($description, 0, 5000);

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

            $safeTitle = $this->truncateAtWordBoundary($title, 150);
            $block = [
                '    <item>',
                '      <g:id>' . $this->escapeXml($id) . '</g:id>',
                '      <g:title>' . $this->escapeXml($safeTitle) . '</g:title>',
                '      <g:description>' . $this->escapeXml($description) . '</g:description>',
                '      <g:link>' . $this->escapeXml($link) . '</g:link>',
                '      <g:image_link>' . $this->escapeXml($image) . '</g:image_link>',
            ];

            // Fotos adicionais da galeria (até 10 permitidas pelo Google; limitamos a 5 para XML enxuto)
            $extras = is_array($item['additional_image_links'] ?? null) ? $item['additional_image_links'] : [];
            $seenExtras = [$image => true];
            $extraCount = 0;
            foreach ($extras as $extraUrl) {
                $cleanExtra = trim((string)$extraUrl);
                if ($cleanExtra === '' || isset($seenExtras[$cleanExtra]) || !preg_match('#^https://#i', $cleanExtra)) {
                    continue;
                }
                $seenExtras[$cleanExtra] = true;
                $block[] = '      <g:additional_image_link>' . $this->escapeXml($cleanExtra) . '</g:additional_image_link>';
                $extraCount++;
                if ($extraCount >= 5) {
                    break;
                }
            }

            $block[] = '      <g:availability>' . $availability . '</g:availability>';
            $block[] = '      <g:price>' . $formattedPrice . '</g:price>';
            $salePrice = isset($item['sale_price']) && is_numeric($item['sale_price']) ? (float)$item['sale_price'] : 0.0;
            if ($salePrice > 0.0 && $salePrice < $price - 0.005) {
                $block[] = '      <g:sale_price>' . number_format($salePrice, 2, '.', '') . ' ' . $currency . '</g:sale_price>';
            }
            $block[] = '      <g:condition>' . $condition . '</g:condition>';

            $brand = trim((string)($item['brand'] ?? ''));
            if ($brand !== '') {
                $block[] = '      <g:brand>' . $this->escapeXml(mb_substr($brand, 0, 70)) . '</g:brand>';
            }

            $gtin = trim((string)($item['gtin'] ?? ''));
            $mpn = trim((string)($item['mpn'] ?? ''));
            if ($gtin !== '') {
                $block[] = '      <g:gtin>' . $this->escapeXml(mb_substr($gtin, 0, 50)) . '</g:gtin>';
            }
            if ($mpn !== '') {
                $block[] = '      <g:mpn>' . $this->escapeXml(mb_substr($mpn, 0, 70)) . '</g:mpn>';
            }

            $identifierExists = strtolower(trim((string)($item['identifier_exists'] ?? '')));
            if ($identifierExists === '' && $gtin === '' && $mpn === '') {
                $identifierExists = 'no';
            }
            if (in_array($identifierExists, ['yes', 'no'], true)) {
                $block[] = '      <g:identifier_exists>' . $identifierExists . '</g:identifier_exists>';
            }

            if (isset($item['shipping_price']) && is_numeric($item['shipping_price']) && (float)$item['shipping_price'] >= 0.0) {
                $shipCountry = strtoupper(trim((string)($item['shipping_country'] ?? 'BR')));
                if (!preg_match('/^[A-Z]{2}$/', $shipCountry)) {
                    $shipCountry = 'BR';
                }
                $shipFormatted = number_format((float)$item['shipping_price'], 2, '.', '') . ' ' . $currency;
                $shipService = trim((string)($item['shipping_service'] ?? 'Envio Padrão'));
                $block[] = '      <g:shipping>';
                $block[] = '        <g:country>' . $shipCountry . '</g:country>';
                if ($shipService !== '') {
                    $block[] = '        <g:service>' . $this->escapeXml(mb_substr($shipService, 0, 70)) . '</g:service>';
                }
                $block[] = '        <g:price>' . $shipFormatted . '</g:price>';
                $block[] = '      </g:shipping>';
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

    private function truncateAtWordBoundary(string $text, int $maxLength): string
    {
        $clean = trim($text);
        if (mb_strlen($clean, 'UTF-8') <= $maxLength) {
            return $clean;
        }
        $slice = mb_substr($clean, 0, $maxLength, 'UTF-8');
        $lastSpace = mb_strrpos($slice, ' ', 0, 'UTF-8');
        if (is_int($lastSpace) && $lastSpace >= (int)($maxLength * 0.6)) {
            $slice = mb_substr($slice, 0, $lastSpace, 'UTF-8');
        }
        return rtrim($slice, " -–—,.:;");
    }
}
