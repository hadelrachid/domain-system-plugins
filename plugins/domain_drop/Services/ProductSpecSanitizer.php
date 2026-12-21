<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

/**
 * Higienizador SRP de Especificações Técnicas de Produtos (Vitrine e Mineração).
 *
 * Impede o vazamento de metadados internos, URLs do fornecedor (AliExpress),
 * flags booleanas de sistema e avaliações zeradas na página pública do produto,
 * além de humanizar rótulos em snake_case para português limpo.
 */
final class ProductSpecSanitizer
{
    /**
     * Chaves técnicas/internas que nunca devem aparecer para o comprador.
     * @var array<string, true>
     */
    private const INTERNAL_KEYS = [
        // Controle interno e tri-state de origem
        'curadoria_nota'            => true,
        'termometro_demanda'        => true,
        'ship_from'                 => true,
        'shipping_from'             => true,
        'origem_brasil'             => true,
        'origem_china'              => true,
        'origem_desconhecida'       => true,
        'entreposto_brasil'         => true,
        'entreposto_china'          => true,
        'despacho_nacional'         => true,
        'despacho_origem'           => true,
        'remessa_conforme'          => true,
        'vendas_informadas'         => true,

        // Identificadores e links do fornecedor / AliExpress
        'seller_id'                 => true,
        'real_seller_id'            => true,
        'shop_id'                   => true,
        'store_id'                  => true,
        'seller_name'               => true,
        'store_name'                => true,
        'real_store_name'           => true,
        'store_url'                 => true,
        'store_country'             => true,
        'store_location'            => true,
        'store_open_date'           => true,
        'store_info'                => true,
        'seller_url'                => true,
        'shop_url'                  => true,
        'aliexpress_url'            => true,
        'aliexpressurl'             => true,
        'aliexpress_id'             => true,
        'ae_product_id'             => true,
        'source_url'                => true,
        'product_url'               => true,
        'item_url'                  => true,
        'affiliate_url'             => true,
        'supplier_health'           => true,
        'supplier_status'           => true,

        // Frete / preços / mídia / estrutura interna já exibidos em componentes próprios
        'frete_gratis'              => true,
        'frete_tipo'                => true,
        'frete_valor'               => true,
        'frete_padrao'              => true,
        'frete_expresso'            => true,
        'delivery_estimate'         => true,
        'preco_original_brl'        => true,
        'original_price_brl'        => true,
        'cost_price_brl'            => true,
        'cost_price_usd'            => true,
        'discount_label'            => true,
        'video_url'                 => true,
        'variants'                  => true,
        'variation_axes'            => true,
        'properties'                => true,
        'reviews'                   => true,
        'especificacoes'            => true,
        'ficha_tecnica'             => true,
        'additional_markdown'       => true,
        'specifications_markdown'   => true,
        'tabela_tamanhos'           => true,
        'size_chart'                => true,
        'cores_disponiveis'         => true,
        'tamanhos_disponiveis'      => true,
        'manual_overrides'          => true,
        'visibility_ttl_value'      => true,
        'visibility_ttl_unit'       => true,
        'visibility_expires_at'     => true,
        'visibility_expired_reason' => true,
        'flash_deal_active'         => true,
        'flash_deal_expires_at'     => true,
        'stock_quantity'            => true,
        'ean_code'                  => true,
        'gtin'                      => true,
        'ean'                       => true,
    ];

    /**
     * Rótulos amigáveis em português para chaves conhecidas em snake_case ou inglês.
     * @var array<string, string>
     */
    private const HUMAN_LABELS = [
        'publico_alvo'  => 'Público-alvo',
        'faixa_etaria'  => 'Faixa Etária',
        'brand'         => 'Marca',
        'marca'         => 'Marca',
        'material'      => 'Material',
        'cor'           => 'Cor',
        'color'         => 'Cor',
        'tamanho'       => 'Tamanho',
        'size'          => 'Tamanho',
        'modelo'        => 'Modelo',
        'model'         => 'Modelo',
        'dimensoes'     => 'Dimensões',
        'dimensions'    => 'Dimensões',
        'garantia'      => 'Garantia',
        'warranty'      => 'Garantia',
        'voltagem'      => 'Voltagem',
        'voltage'       => 'Voltagem',
        'potencia'      => 'Potência',
        'power'         => 'Potência',
        'conectividade' => 'Conectividade',
        'connectivity'  => 'Conectividade',
        'capacidade'    => 'Capacidade',
        'capacity'      => 'Capacidade',
        'peso'          => 'Peso',
        'weight'        => 'Peso',
    ];

    /**
     * Mapa de remoção de acentos PT-BR para normalização consistente de chaves.
     * @var array<string, string>
     */
    private const ACCENT_FOLD_MAP = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n',
    ];

    /**
     * Normaliza o nome de uma chave (sem acentos, minúscula, snake_case) para comparação interna.
     */
    public static function normalizeKey(string $key): string
    {
        $clean = trim(strip_tags(html_entity_decode($key, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $clean = rtrim($clean, ':');
        $clean = mb_strtolower(trim($clean), 'UTF-8');
        $clean = strtr($clean, self::ACCENT_FOLD_MAP);
        $clean = (string)preg_replace('/[\s\-]+/', '_', $clean);
        return trim($clean, '_');
    }

    /**
     * Indica se a chave é um metadado interno que nunca deve aparecer na vitrine.
     */
    public static function isInternalKey(string $key): bool
    {
        $norm = self::normalizeKey($key);
        if ($norm === '') {
            return true;
        }

        if (isset(self::INTERNAL_KEYS[$norm])) {
            return true;
        }

        // Proteção extra para futuras chaves técnicas terminadas em _url, _id ou prefixadas com aliexpress_/ae_
        if (
            str_starts_with($norm, 'aliexpress')
            || str_starts_with($norm, 'ae_')
            || str_starts_with($norm, 'supplier_')
            || str_ends_with($norm, '_url')
            || str_ends_with($norm, '_id')
        ) {
            return true;
        }

        return false;
    }

    /**
     * Indica se o valor de uma especificação deve ser bloqueado (URLs externas, AliExpress,
     * avaliações zeradas/não informadas ou flags booleanas cruas em chaves snake_case).
     */
    public static function isForbiddenValue(string $key, string $value): bool
    {
        $val = trim(strip_tags(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($val === '') {
            return true;
        }

        $valLower = mb_strtolower($val, 'UTF-8');

        // Nunca expor links externos nem menção ao fornecedor AliExpress
        if (
            preg_match('#https?://#i', $val) === 1
            || str_contains($valLower, 'aliexpress')
        ) {
            return true;
        }

        // Nunca exibir "Avaliações: 0 estrelas (vendas não informadas)"
        $normKey = self::normalizeKey($key);
        if (
            ($normKey === 'avaliacoes' || $normKey === 'rating')
            && (
                preg_match('/^0(?:[.,]0+)?\s*estrelas?/iu', $val) === 1
                || str_contains($valLower, 'vendas não informadas')
                || str_contains($valLower, 'vendas nao informadas')
            )
        ) {
            return true;
        }

        // Chaves desconhecidas em snake_case com valor booleano cru ("0", "1", "true", "false") são flags internas
        if (str_contains(trim($key), '_') && in_array($valLower, ['0', '1', 'true', 'false'], true)) {
            return true;
        }

        return false;
    }

    /**
     * Converte uma chave técnica conhecida em rótulo legível em português.
     */
    public static function humanizeLabel(string $key): string
    {
        $clean = trim(strip_tags(html_entity_decode($key, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $clean = trim(rtrim($clean, ':'));
        $norm = self::normalizeKey($clean);

        if (isset(self::HUMAN_LABELS[$norm])) {
            return self::HUMAN_LABELS[$norm];
        }

        return $clean;
    }

    /**
     * Filtra e humaniza um array associativo de atributos/especificações para exibição pública.
     *
     * @param array<mixed, mixed> $specs
     * @return array<string, string>
     */
    public static function sanitizeAttributeList(array $specs): array
    {
        $clean = [];
        $seenNormalized = [];

        foreach ($specs as $rawKey => $rawVal) {
            if (!is_scalar($rawVal) || is_bool($rawVal)) {
                continue;
            }
            $keyStr = trim((string)$rawKey);
            $valStr = trim(strip_tags(html_entity_decode((string)$rawVal, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

            if ($keyStr === '' || $valStr === '') {
                continue;
            }
            if (self::isInternalKey($keyStr) || self::isForbiddenValue($keyStr, $valStr)) {
                continue;
            }

            $label = self::humanizeLabel($keyStr);
            $labelNorm = self::normalizeKey($label);
            if (isset($seenNormalized[$labelNorm])) {
                continue;
            }

            $seenNormalized[$labelNorm] = true;
            $clean[$label] = $valStr;
        }

        return $clean;
    }

    /**
     * Higieniza o conteúdo interno (<li>...</li>) de um bloco legado de Especificações Técnicas
     * já persistido em HTML na descrição do produto.
     */
    public static function sanitizeLegacySpecsUlHtml(string $ulInnerHtml): string
    {
        $seenLabels = [];

        $cleaned = preg_replace_callback(
            '/<li\b[^>]*>(.*?)<\/li>\s*/isu',
            static function (array $match) use (&$seenLabels): string {
                $inner = trim($match[1]);
                if ($inner === '') {
                    return '';
                }

                // Caso padrão: <strong>Chave:</strong> Valor (ou <b>Chave:</b> Valor)
                if (preg_match('/^\s*<(?:strong|b)\b[^>]*>(.*?)<\/(?:strong|b)>\s*(.*)$/isu', $inner, $parts) === 1) {
                    $rawKey = html_entity_decode(strip_tags($parts[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $rawKey = trim(rtrim($rawKey, ':'));
                    $rawVal = trim(ltrim(trim(html_entity_decode(strip_tags($parts[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')), ':'));

                    if (self::isInternalKey($rawKey) || self::isForbiddenValue($rawKey, $rawVal)) {
                        return '';
                    }

                    $humanLabel = self::humanizeLabel($rawKey);
                    $labelNorm = self::normalizeKey($humanLabel);
                    if (isset($seenLabels[$labelNorm])) {
                        return '';
                    }
                    $seenLabels[$labelNorm] = true;

                    return '<li><strong>'
                        . htmlspecialchars($humanLabel, ENT_QUOTES, 'UTF-8')
                        . ':</strong> '
                        . htmlspecialchars($rawVal, ENT_QUOTES, 'UTF-8')
                        . "</li>\n";
                }

                // Fallback para <li> sem <strong>/<b>: tenta interpretar "Chave: Valor" e escapa HTML
                $plain = trim(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($plain === '' || preg_match('#https?://#i', $plain) === 1 || stripos($plain, 'aliexpress') !== false) {
                    return '';
                }

                if (preg_match('/^([^:]{1,60}):\s*(.+)$/u', $plain, $kv) === 1) {
                    $rawKey = trim($kv[1]);
                    $rawVal = trim($kv[2]);
                    if (self::isInternalKey($rawKey) || self::isForbiddenValue($rawKey, $rawVal)) {
                        return '';
                    }
                    $humanLabel = self::humanizeLabel($rawKey);
                    $labelNorm = self::normalizeKey($humanLabel);
                    if (isset($seenLabels[$labelNorm])) {
                        return '';
                    }
                    $seenLabels[$labelNorm] = true;

                    return '<li><strong>'
                        . htmlspecialchars($humanLabel, ENT_QUOTES, 'UTF-8')
                        . ':</strong> '
                        . htmlspecialchars($rawVal, ENT_QUOTES, 'UTF-8')
                        . "</li>\n";
                }

                return '<li>' . htmlspecialchars($plain, ENT_QUOTES, 'UTF-8') . "</li>\n";
            },
            $ulInnerHtml
        );

        return trim((string)($cleaned ?? $ulInnerHtml));
    }
}
