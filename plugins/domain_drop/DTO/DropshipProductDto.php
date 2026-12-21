<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\DTO;

/**
 * DTO Imutável com a representação canônica de um produto minerado do Dropshipping.
 */
final class DropshipProductDto
{
    /**
     * @param array<int, string> $images Lista de URLs de imagens do produto
     * @param array<string, mixed> $attributes Especificações técnicas e variações
     */
    public function __construct(
        public readonly string $aliexpressId,
        public readonly string $title,
        public readonly string $slug,
        public readonly float $costPriceUsd,
        public readonly float $salePriceBrl,
        public readonly string $mainImageUrl,
        public readonly array $images = [],
        public readonly string $category = 'Geral',
        public readonly string $description = '',
        public readonly float $rating = 0.0,
        public readonly int $ordersCount = 0,
        public readonly array $attributes = [],
        public readonly string $status = 'published',
        public readonly ?int $id = null,
        public readonly ?string $updatedAt = null,
        public readonly ?string $createdAt = null
    ) {
    }

    /**
     * Retorna identificação estruturada do vendedor / entreposto responsável por este produto.
     *
     * @return array{seller_id: string, store_name: string, warehouse: string, aliexpress_id: string}
     */
    public function getSellerInfo(): array
    {
        $cleanAe = preg_replace('/\W+/', '', $this->aliexpressId) ?: '';
        $codeSeed = $cleanAe !== '' ? substr($cleanAe, -6) : str_pad((string)($this->id ?? 0), 6, '0', STR_PAD_LEFT);
        $shortSeed = substr($codeSeed, -4);

        // Preserva estritamente o modelo tri-state: BR | CN | UNKNOWN
        $rawOrigin = strtoupper(trim((string)($this->attributes['ship_from'] ?? '')));
        if ($rawOrigin === '' || !in_array($rawOrigin, ['BR', 'CN', 'UNKNOWN'], true)) {
            if (!empty($this->attributes['origem_brasil'])) {
                $origin = 'BR';
            } elseif (!empty($this->attributes['origem_china'])) {
                $origin = 'CN';
            } else {
                $origin = 'UNKNOWN';
            }
        } else {
            $origin = $rawOrigin;
        }

        $isNational = $origin === 'BR';

        $realSellerId = trim((string)($this->attributes['seller_id'] ?? ($this->attributes['shop_id'] ?? ($this->attributes['store_id'] ?? ''))));
        $isSyntheticSellerId = $realSellerId === '';
        $sellerId = $isSyntheticSellerId ? ('VND-' . strtoupper($codeSeed)) : $realSellerId;

        $realStoreName = trim((string)($this->attributes['seller_name'] ?? ($this->attributes['store_name'] ?? '')));
        $isSyntheticStoreName = $realStoreName === '';
        if ($isSyntheticStoreName) {
            $storeName = match ($origin) {
                'BR'    => 'Distribuidor Oficial BR #' . $shortSeed,
                'CN'    => 'Fornecedor Oficial Global #' . $shortSeed,
                default => 'Vendedor não informado #' . $shortSeed,
            };
        } else {
            $storeName = $realStoreName;
        }

        $warehouseLabel = match ($origin) {
            'BR'    => 'Entreposto Nacional (Brasil)',
            'CN'    => 'Centro Internacional (China)',
            default => 'Origem não confirmada',
        };

        $storeCountry = trim((string)($this->attributes['store_country'] ?? ($this->attributes['store_location'] ?? '')));

        return [
            'seller_id'               => $sellerId,
            'real_seller_id'          => $realSellerId !== '' ? $realSellerId : null,
            'is_synthetic_seller_id'  => $isSyntheticSellerId,
            'store_name'              => $storeName,
            'real_store_name'         => $realStoreName !== '' ? $realStoreName : null,
            'is_synthetic_store_name' => $isSyntheticStoreName,
            'store_country'           => $storeCountry !== '' ? $storeCountry : null,
            'warehouse'               => $warehouseLabel,
            'aliexpress_id'           => $this->aliexpressId,
            'is_brazil'               => $isNational,
            'ship_from'               => $origin,
        ];
    }

    /**
     * Retorna o código oficial de barras EAN / GTIN do produto (ou da primeira variação).
     */
    public function getEanCode(): string
    {
        $direct = trim((string)($this->attributes['ean_code'] ?? ($this->attributes['gtin'] ?? ($this->attributes['ean'] ?? ''))));
        if ($direct !== '') {
            return $direct;
        }

        foreach ($this->getVariants() as $variant) {
            if ($variant->eanCode !== '') {
                return $variant->eanCode;
            }
        }

        return '';
    }

    /**
     * Verifica se o produto possui variações (cores, tamanhos, modelos, etc.).
     */
    public function hasVariants(): bool
    {
        return !empty($this->attributes['variants']) && is_array($this->attributes['variants']);
    }

    /**
     * Retorna a lista de variantes estruturadas em instâncias de ProductVariantDto.
     *
     * @return array<int, ProductVariantDto>
     */
    public function getVariants(): array
    {
        if (!$this->hasVariants()) {
            return [];
        }

        $result = [];
        foreach ($this->attributes['variants'] as $item) {
            if ($item instanceof ProductVariantDto) {
                $result[] = $item;
            } elseif (is_array($item)) {
                $result[] = ProductVariantDto::fromArray($item, $this->salePriceBrl, $this->costPriceUsd);
            }
        }

        return $result;
    }

    /**
     * Retorna os eixos de variação e seus valores únicos disponíveis.
     * Exemplo: ['Cor' => ['Preto', 'Vermelho Vinho'], 'Tamanho' => ['P', 'M', 'G']]
     *
     * @return array<string, array<int, string>>
     */
    public function getVariationAxes(): array
    {
        $derivedAxes = [];
        foreach ($this->getVariants() as $variant) {
            foreach ($variant->options as $axis => $val) {
                $axis = trim((string)$axis);
                $val = trim((string)$val);
                if ($axis !== '' && $val !== '') {
                    if (!isset($derivedAxes[$axis])) {
                        $derivedAxes[$axis] = [];
                    }
                    if (!in_array($val, $derivedAxes[$axis], true)) {
                        $derivedAxes[$axis][] = $val;
                    }
                }
            }
        }

        if (!empty($this->attributes['variation_axes']) && is_array($this->attributes['variation_axes'])) {
            // Se não existem variantes com options (eixos puramente informativos), preserva variation_axes
            if (empty($derivedAxes)) {
                return $this->attributes['variation_axes'];
            }

            // Filtra eixos fantasmas (presentes em variation_axes mas ausentes de todas as variants.options)
            // para impedir chips eternamente desabilitados que travam o botão "Comprar Agora".
            $synced = [];
            foreach ($this->attributes['variation_axes'] as $axis => $opts) {
                $axisKey = trim((string)$axis);
                if ($axisKey === '' || !isset($derivedAxes[$axisKey])) {
                    continue;
                }
                $mergedOpts = [];
                if (is_array($opts)) {
                    foreach ($opts as $opt) {
                        $optStr = trim((string)$opt);
                        if ($optStr !== '' && in_array($optStr, $derivedAxes[$axisKey], true) && !in_array($optStr, $mergedOpts, true)) {
                            $mergedOpts[] = $optStr;
                        }
                    }
                }
                foreach ($derivedAxes[$axisKey] as $dOpt) {
                    if (!in_array($dOpt, $mergedOpts, true)) {
                        $mergedOpts[] = $dOpt;
                    }
                }
                if (!empty($mergedOpts)) {
                    $synced[$axisKey] = $mergedOpts;
                }
            }

            // Inclui eventuais eixos reais das variantes que não estavam em variation_axes
            foreach ($derivedAxes as $dAxis => $dOpts) {
                if (!isset($synced[$dAxis])) {
                    $synced[$dAxis] = $dOpts;
                }
            }

            return $synced;
        }

        return $derivedAxes;
    }

    /**
     * Verifica se um determinado valor de opção possui pelo menos uma SKU com estoque ativo.
     */
    public function isOptionAvailable(string $axis, string $value): bool
    {
        $variants = $this->getVariants();
        if (empty($variants)) {
            return true;
        }

        $targetAxis = trim($axis);
        $targetVal = trim($value);
        $anyVariantHasAxis = false;
        $anyVariantAvailable = false;

        foreach ($variants as $variant) {
            if ($variant->isAvailable()) {
                $anyVariantAvailable = true;
            }
            foreach ($variant->options as $optAxis => $optVal) {
                if (trim((string)$optAxis) === $targetAxis) {
                    $anyVariantHasAxis = true;
                    if (trim((string)$optVal) === $targetVal && $variant->isAvailable()) {
                        return true;
                    }
                }
            }
        }

        // Se nenhuma variante controla este eixo, não bloqueia a opção enquanto houver estoque geral
        if (!$anyVariantHasAxis) {
            return $anyVariantAvailable;
        }

        return false;
    }

    /**
     * Localiza uma variante específica pelo código de SKU.
     */
    public function findVariantBySku(string $skuId): ?ProductVariantDto
    {
        $skuId = trim($skuId);
        if ($skuId === '') {
            return null;
        }

        foreach ($this->getVariants() as $variant) {
            if ($variant->skuId === $skuId) {
                return $variant;
            }
        }

        return null;
    }

    /**
     * Localiza uma variante pela combinação de opções (ex: ['Cor' => 'Vermelho Vinho', 'Tamanho' => 'M']).
     *
     * @param array<string, string> $selectedOptions
     */
    public function findVariantByOptions(array $selectedOptions): ?ProductVariantDto
    {
        if (empty($selectedOptions)) {
            return null;
        }

        foreach ($this->getVariants() as $variant) {
            if ($variant->matchesOptions($selectedOptions)) {
                return $variant;
            }
        }

        return null;
    }

    /**
     * Extrai e calcula o peso estimado do produto em gramas (g).
     * Analisa com prioridade:
     * 1. Atributos diretos ('weight', 'peso', 'package_weight', etc.)
     * 2. Especificações técnicas nas chaves ou valores de $attributes
     * 3. Descrição textual/HTML do vendedor (regex inteligente para 'Peso: ...' ou '...g' / '...kg')
     * 4. Categorização por segmento (tênis, casacos, mochilas, drones, etc.)
     * 5. Padrão de 200g para itens leves (vestuário íntimo, lingeries, acessórios, pulseiras, cosméticos)
     */
    public function getEstimatedWeightInGrams(): int
    {
        // 1. Chaves prioritárias diretas em attributes
        $directKeys = ['weight', 'peso', 'package_weight', 'net_weight', 'gross_weight', 'peso_embalagem', 'peso_liquido', 'peso_bruto'];
        foreach ($directKeys as $key) {
            if (isset($this->attributes[$key])) {
                $parsed = $this->parseWeightStringToGrams((string)$this->attributes[$key]);
                if ($parsed > 0) {
                    return $parsed;
                }
            }
        }

        // 2. Chaves e valores de especificações dentro de attributes
        if (!empty($this->attributes) && is_array($this->attributes)) {
            foreach ($this->attributes as $key => $val) {
                if (is_string($val) && preg_match('/(?:peso|weight)/i', (string)$key)) {
                    $parsed = $this->parseWeightStringToGrams($val);
                    if ($parsed > 0) {
                        return $parsed;
                    }
                } elseif (is_array($val)) {
                    foreach ($val as $subKey => $subVal) {
                        if (is_string($subVal) && preg_match('/(?:peso|weight)/i', (string)$subKey)) {
                            $parsed = $this->parseWeightStringToGrams($subVal);
                            if ($parsed > 0) {
                                return $parsed;
                            }
                        }
                    }
                }
            }
        }

        // 3. Descrição do vendedor (texto ou HTML)
        if (!empty($this->description)) {
            $textDesc = strip_tags(html_entity_decode($this->description, ENT_QUOTES, 'UTF-8'));

            // Regex 1: Menção com rótulo de peso do fornecedor (ex: "Peso: 450g", "Peso do produto: 1.2 kg", "Package weight: 350 g")
            if (preg_match('/(?:peso(?:\s+(?:l[ií]quido|bruto|embalagem|pacote|aproximado|do\s+produto))?|weight(?:\s+(?:net|gross|package|item))?)\s*[:=-]?\s*(\d+(?:[.,]\d+)?)\s*(kg|kilos?|quilos?|g|gr|gramas?)\b/iu', $textDesc, $m)) {
                $val = (float)str_replace(',', '.', $m[1]);
                $unit = strtolower($m[2]);
                return (int)round(str_starts_with($unit, 'k') ? $val * 1000 : $val);
            }

            // Regex 2: Menção explícita de peso em especificações técnicas (ex: "Especificações: 350g")
            if (preg_match('/\b(\d+(?:[.,]\d+)?)\s*(kg|kilos?|quilos?|g|gramas?)\b/iu', $textDesc, $m)) {
                $val = (float)str_replace(',', '.', $m[1]);
                $unit = strtolower($m[2]);
                $grams = (int)round(str_starts_with($unit, 'k') ? $val * 1000 : $val);
                if ($grams >= 20 && $grams <= 50000) {
                    return $grams;
                }
            }
        }

        // 4. Categorias com perfis de peso conhecidos
        $catLower = mb_strtolower($this->category, 'UTF-8');
        if (str_contains($catLower, 'tênis') || str_contains($catLower, 'calçado') || str_contains($catLower, 'sapato') || str_contains($catLower, 'bota')) {
            return 800;
        }
        if (str_contains($catLower, 'casaco') || str_contains($catLower, 'jaqueta') || str_contains($catLower, 'moletom')) {
            return 650;
        }
        if (str_contains($catLower, 'mochila') || str_contains($catLower, 'bolsa')) {
            return 500;
        }
        if (str_contains($catLower, 'drone') || str_contains($catLower, 'projetor') || str_contains($catLower, 'computador')) {
            return 1200;
        }

        // 5. Padrão para itens leves (vestuário íntimo, lingerie, relógio de pulso, fone de ouvido, bijuterias)
        return 200;
    }

    /**
     * Calcula o valor do frete expresso (Sedex / Prioritário) com base no peso total da remessa.
     * Regra oficial dos Correios:
     * - Até 300g: R$ 19,90 (tarifa base expressa)
     * - De 301g até 1.000g (1 kg): R$ 29,90
     * - De 1.001g até 2.000g (2 kg): R$ 39,90
     * - Acima de 2.000g: R$ 39,90 + R$ 10,00 por kg adicional (ou fração de 1kg)
     */
    public function calculateExpressShippingPrice(int $quantity = 1): float
    {
        $quantity = max(1, $quantity);
        $totalWeight = $this->getEstimatedWeightInGrams() * $quantity;

        if ($totalWeight <= 300) {
            return 19.90;
        }

        if ($totalWeight <= 1000) {
            return 29.90;
        }

        if ($totalWeight <= 2000) {
            return 39.90;
        }

        $extraKg = (int)ceil(($totalWeight - 2000) / 1000);
        return round(39.90 + ($extraKg * 10.00), 2);
    }

    /**
     * Retorna o peso formatado para exibição legível (ex: "200g", "1,2 kg").
     */
    public function getFormattedWeight(int $quantity = 1): string
    {
        $quantity = max(1, $quantity);
        $totalGrams = $this->getEstimatedWeightInGrams() * $quantity;
        if ($totalGrams >= 1000) {
            $kg = $totalGrams / 1000;
            return number_format($kg, $totalGrams % 1000 === 0 ? 0 : 1, ',', '.') . ' kg';
        }
        return $totalGrams . 'g';
    }

    /**
     * Retorna a descrição do produto enriquecida para exibição na loja.
     * Insere o Peso Estimado nas Especificações Técnicas e limpa termos de controle interno do sistema.
     */
    public function getEnrichedDescription(): string
    {
        $desc = $this->description;
        $weightInGrams = $this->getEstimatedWeightInGrams();
        $formattedWeight = $this->getFormattedWeight(1);

        $weightLabel = $weightInGrams <= 300
            ? "{$formattedWeight} (Envio Leve até 300g)"
            : "{$formattedWeight}";

        $weightLi = '<li><strong>Peso Estimado:</strong> ' . htmlspecialchars($weightLabel, ENT_QUOTES, 'UTF-8') . '</li>';

        $isNational = (bool)($this->getSellerInfo()['is_brazil'] ?? false);
        $origemLi = $isNational
            ? '<li><strong>Origem do Envio:</strong> Estoque Nacional (Brasil) 🇧🇷</li>'
            : '<li><strong>Origem do Envio:</strong> Importação Oficial com Rastreio 🌐</li>';

        // 1. Se já contém bloco de Especificações Técnicas no HTML (ancorado na tag de heading real):
        if (
            preg_match('/(<h[1-6]\b[^>]*>[^<]*Especificações\s+Técnicas[^<]*<\/h[1-6]>\s*)(<ul\b[^>]*>)(.*?)(<\/ul>)/isu', $desc, $ulMatch) === 1
        ) {
            $ulContent = $ulMatch[3];

            // Remove chaves internas/fornecedor/URLs e humaniza rótulos legados persistidos no banco
            $cleanUl = \DomainSystem\Plugins\domain_drop\Services\ProductSpecSanitizer::sanitizeLegacySpecsUlHtml($ulContent);

            // Remove eventual "Origem do Envio" legada para sempre refletir o ship_from/origem_brasil atual
            $cleanUl = trim((string)(preg_replace('/<li\b[^>]*>\s*<strong\b[^>]*>\s*Origem\s+do\s+Envio\s*:?\s*<\/strong>.*?<\/li>\s*/isu', '', $cleanUl) ?? $cleanUl));

            // Se ainda não tiver rótulo de Peso / Weight na lista, insere o Peso Estimado
            if (!preg_match('/<strong\b[^>]*>[^<]*(?:peso|weight)[^<]*<\/strong>/iu', $cleanUl)) {
                $cleanUl = ($cleanUl !== '' ? rtrim($cleanUl) . "\n" : '') . $weightLi;
            }

            // Insere sempre a Origem do Envio canônica baseada no estado atual do produto
            $cleanUl = ($cleanUl !== '' ? rtrim($cleanUl) . "\n" : '') . $origemLi;

            $replacement = $ulMatch[1]
                . '<ul style="margin:0; padding-left:20px; font-size:13px; color:#cbd5e1; line-height:1.7;">'
                . $cleanUl
                . '</ul>';

            return str_replace($ulMatch[0], $replacement, $desc);
        }

        // 2. Se não contém bloco de especificações mas tem descrição
        if (!empty($desc)) {
            $specsBlock = '
    <div style="margin: 20px 0; padding: 16px; background: rgba(255,255,255,0.03); border-radius: 8px; border: 1px solid rgba(255,255,255,0.08);">
        <h4 style="margin-top:0; color:#45f3ff; font-size:14px; text-transform:uppercase;">📐 Especificações Técnicas</h4>
        <ul style="margin:0; padding-left:20px; font-size:13px; color:#cbd5e1; line-height:1.7;">
            ' . $weightLi . '
            ' . $origemLi . '
        </ul>
    </div>';
            return $desc . $specsBlock;
        }

        return $desc;
    }

    /**
     * Converte string com número e unidade de peso para gramas inteiras.
     */
    private function parseWeightStringToGrams(string $weightStr): int
    {
        $weightStr = trim(strip_tags(html_entity_decode($weightStr, ENT_QUOTES, 'UTF-8')));
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(kg|kilos?|quilos?|g|gr|gramas?)?/iu', $weightStr, $matches)) {
            $num = (float)str_replace(',', '.', $matches[1]);
            $unit = strtolower($matches[2] ?? '');
            if (str_starts_with($unit, 'k')) {
                return (int)round($num * 1000);
            }
            if ($unit === '' && $num <= 10.0) {
                return (int)round($num * 1000);
            }
            return (int)round($num);
        }
        return 0;
    }

    public function withSlug(string $slug): self
    {
        return new self(
            aliexpressId: $this->aliexpressId,
            title: $this->title,
            slug: $slug,
            costPriceUsd: $this->costPriceUsd,
            salePriceBrl: $this->salePriceBrl,
            mainImageUrl: $this->mainImageUrl,
            images: $this->images,
            category: $this->category,
            description: $this->description,
            rating: $this->rating,
            ordersCount: $this->ordersCount,
            attributes: $this->attributes,
            status: $this->status,
            id: $this->id
        );
    }

    /**
     * Valor numérico do tempo de validade na vitrine (0 = sem limite).
     */
    public function getVisibilityTtlValue(): int
    {
        return max(0, (int)($this->attributes['visibility_ttl_value'] ?? 0));
    }

    /**
     * Unidade de validade na vitrine: 'none' | 'hours' | 'days'.
     */
    public function getVisibilityTtlUnit(): string
    {
        $unit = strtolower(trim((string)($this->attributes['visibility_ttl_unit'] ?? 'none')));
        return in_array($unit, ['hours', 'days', 'none'], true) ? $unit : 'none';
    }

    /**
     * Data/hora (Y-m-d H:i:s) em que o produto expira na vitrine para revalidação, ou null se sem limite.
     */
    public function getVisibilityExpiresAt(): ?string
    {
        $raw = trim((string)($this->attributes['visibility_expires_at'] ?? ''));
        return $raw !== '' ? $raw : null;
    }

    /**
     * Motivo de expiração registrado quando o produto foi movido automaticamente para revisão.
     */
    public function getVisibilityExpiredReason(): ?string
    {
        $raw = trim((string)($this->attributes['visibility_expired_reason'] ?? ''));
        return $raw !== '' ? $raw : null;
    }

    /**
     * Indica se a validade de vitrine deste produto já venceu no instante informado.
     */
    public function isVisibilityExpired(?int $nowTs = null): bool
    {
        $expiresAt = $this->getVisibilityExpiresAt();
        if ($expiresAt === null) {
            return false;
        }
        $expTs = strtotime($expiresAt);
        if ($expTs === false) {
            return false;
        }
        return $expTs <= ($nowTs ?? time());
    }

    /**
     * Data/hora (Y-m-d H:i:s) de expiração da Oferta Relâmpago (24h) deste produto, ou null se inativa.
     */
    public function getFlashDealExpiresAt(): ?string
    {
        $raw = trim((string)($this->attributes['flash_deal_expires_at'] ?? ''));
        return $raw !== '' ? $raw : null;
    }

    /**
     * Segundos restantes da Oferta Relâmpago (24h) deste produto (0 se inativa ou expirada).
     */
    public function getFlashDealRemainingSeconds(?int $nowTs = null): int
    {
        if (empty($this->attributes['flash_deal_active'])) {
            return 0;
        }
        $expiresAt = $this->getFlashDealExpiresAt();
        if ($expiresAt === null) {
            return 0;
        }
        $expTs = strtotime($expiresAt);
        if ($expTs === false) {
            return 0;
        }
        return max(0, $expTs - ($nowTs ?? time()));
    }

    /**
     * Indica se o produto está atualmente ativo na seção Ofertas Relâmpago (24h).
     */
    public function isFlashDealActive(?int $nowTs = null): bool
    {
        return $this->getFlashDealRemainingSeconds($nowTs) > 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'               => $this->id,
            'aliexpress_id'    => $this->aliexpressId,
            'title'            => $this->title,
            'slug'             => $this->slug,
            'cost_price_usd'   => $this->costPriceUsd,
            'sale_price_brl'   => $this->salePriceBrl,
            'main_image_url'   => $this->mainImageUrl,
            'images'           => json_encode($this->images, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'category'         => $this->category,
            'description'      => $this->description,
            'rating'           => $this->rating,
            'orders_count'     => $this->ordersCount,
            'attributes'       => json_encode($this->attributes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'status'           => $this->status,
        ];
    }
}
