<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\DTO;

/**
 * DTO imutável de entrada para cadastro/edição de produto físico em Estoque Próprio (OWN_*).
 */
final readonly class OwnProductInputDto
{
    /**
     * @param list<string> $images
     * @param list<array<string, mixed>> $variants
     */
    public function __construct(
        public string $title,
        public string $category,
        public float $costPriceBrl,
        public float $salePriceBrl,
        public float $compareAtPriceBrl = 0.0,
        public int $stockQuantity = 1,
        public string $mainImageUrl = '',
        public array $images = [],
        public array $variants = [],
        public string $description = '',
        public bool $freeShipping = false,
        public float $shippingBrl = 0.0,
        public string $status = 'published',
        public string $sellerName = 'Estoque Próprio (Envio Nacional)',
        public string $eanCode = ''
    ) {
    }

    /**
     * Constrói o DTO a partir de um payload de formulário/API normalizando valores monetários BR.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $title = trim((string)($data['title'] ?? ''));
        $category = trim((string)($data['category'] ?? 'Moda, Roupas & Vestuário'));
        if ($category === '') {
            $category = 'Moda, Roupas & Vestuário';
        }

        $costBrl = self::parseMoney($data['cost_price_brl'] ?? 0);
        $saleBrl = self::parseMoney($data['sale_price_brl'] ?? 0);
        $compareAtBrl = self::parseMoney($data['compare_at_price_brl'] ?? 0);
        $stockQty = max(0, (int)($data['stock_quantity'] ?? 0));

        $mainImage = trim((string)($data['main_image_url'] ?? ''));
        $rawImages = $data['images'] ?? [];
        if (is_string($rawImages)) {
            $lines = preg_split('/[\r\n,]+/', $rawImages) ?: [];
            $rawImages = $lines;
        }
        $images = [];
        if (is_array($rawImages)) {
            foreach ($rawImages as $img) {
                $url = trim((string)$img);
                if ($url !== '' && !in_array($url, $images, true)) {
                    $images[] = $url;
                }
            }
        }
        if ($mainImage === '' && $images !== []) {
            $mainImage = $images[0];
        } elseif ($mainImage !== '' && !in_array($mainImage, $images, true)) {
            array_unshift($images, $mainImage);
        }

        $variants = [];
        if (isset($data['variants']) && is_array($data['variants'])) {
            foreach ($data['variants'] as $v) {
                if (is_array($v)) {
                    $variants[] = $v;
                }
            }
        } elseif (isset($data['variants_json']) && is_string($data['variants_json']) && trim($data['variants_json']) !== '') {
            $decoded = @json_decode($data['variants_json'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $v) {
                    if (is_array($v)) {
                        $variants[] = $v;
                    }
                }
            }
        }

        $freeShipping = filter_var($data['free_shipping'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $shippingBrl = $freeShipping ? 0.0 : max(0.0, self::parseMoney($data['shipping_brl'] ?? 0));

        $rawStatus = strtolower(trim((string)($data['status'] ?? 'published')));
        $status = in_array($rawStatus, ['published', 'draft'], true) ? $rawStatus : 'published';

        $sellerName = trim((string)($data['seller_name'] ?? ''));
        if ($sellerName === '') {
            $sellerName = 'Estoque Próprio (Envio Nacional)';
        }

        return new self(
            title: $title,
            category: $category,
            costPriceBrl: max(0.0, round($costBrl, 2)),
            salePriceBrl: max(0.0, round($saleBrl, 2)),
            compareAtPriceBrl: max(0.0, round($compareAtBrl, 2)),
            stockQuantity: $stockQty,
            mainImageUrl: $mainImage,
            images: $images,
            variants: $variants,
            description: trim((string)($data['description'] ?? '')),
            freeShipping: $freeShipping,
            shippingBrl: round($shippingBrl, 2),
            status: $status,
            sellerName: $sellerName,
            eanCode: trim((string)($data['ean_code'] ?? ''))
        );
    }

    private static function parseMoney(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float)$value;
        }
        $str = trim((string)$value);
        if ($str === '') {
            return 0.0;
        }
        $str = preg_replace('/[^\d.,-]/', '', $str) ?: '';
        if (str_contains($str, ',') && str_contains($str, '.')) {
            $str = str_replace('.', '', $str);
            $str = str_replace(',', '.', $str);
        } elseif (str_contains($str, ',')) {
            $str = str_replace(',', '.', $str);
        }
        return (float)$str;
    }
}
