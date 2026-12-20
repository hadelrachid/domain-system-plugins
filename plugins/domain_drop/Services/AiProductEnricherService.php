<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Plugins\domain_drop\Contracts\AiProductEnricherInterface;

/**
 * Motor de Higienização de Títulos e Copywriting de Produtos (SRP / DIP).
 * 
 * Transforma os textos poluídos e genéricos do AliExpress em páginas de produtos
 * profissionais, com títulos concisos e descrições orientadas à conversão (AIDA).
 */
class AiProductEnricherService implements AiProductEnricherInterface
{
    /**
     * Palavras e termos de spam frequentemente encontrados em anúncios brutos da China.
     * @var array<int, string>
     */
    private array $spamKeywords = [
        '2024', '2025', '2026', 'novo', 'nova', 'novos', 'novas',
        'quente', 'venda', 'promoção', 'barato', 'frete grátis',
        'alta qualidade', 'top', 'luxo', 'moda', 'marca', 'original',
        'atacado', 'china', 'direto da fábrica', 'melhor preço', 'aliexpress',
        'hot sale', 'new', 'luxury', 'free shipping', 'drop shipping', 'dropshipping', 'dropship',
    ];

    /**
     * Preposições e conectivos que ficam em minúscula no meio do título em português
     * e nunca devem ficar "pendurados" no final de um título cortado.
     * @var list<string>
     */
    private const LOWERCASE_CONNECTORS = [
        'de', 'da', 'do', 'das', 'dos', 'para', 'com', 'sem', 'em',
        'na', 'no', 'nas', 'nos', 'e', 'ou', 'a', 'o', 'as', 'os',
        'por', 'ao', 'aos', 'à', 'às', 'um', 'uma', 'uns', 'umas',
    ];

    /**
     * Palavras extras que nunca devem encerrar um título truncado.
     * @var list<string>
     */
    private const DANGLING_END_WORDS = [
        'até', 'tipo', 'entre', 'sobre', 'via', 'como', 'mais', 'menos',
    ];

    /**
     * Siglas, marcas e termos técnicos com grafia exata preservada.
     * @var array<string, string>
     */
    private const EXACT_CASE_TOKENS = [
        'pc' => 'PC', 'led' => 'LED', 'usb' => 'USB', 'usb-c' => 'USB-C', 'type-c' => 'Type-C',
        'anc' => 'ANC', 'enc' => 'ENC', 'tws' => 'TWS', 'qcy' => 'QCY', 'mllse' => 'MLLSE',
        'ssd' => 'SSD', 'ram' => 'RAM', 'hdmi' => 'HDMI', 'rgb' => 'RGB', 'wi-fi' => 'Wi-Fi',
        'wifi' => 'Wi-Fi', 'hd' => 'HD', 'fhd' => 'Full HD', '4k' => '4K', '5g' => '5G',
        'ipx4' => 'IPX4', 'ipx5' => 'IPX5', 'ipx7' => 'IPX7', 'ip67' => 'IP67', 'ip68' => 'IP68',
        'uv' => 'UV', 'gps' => 'GPS', 'fm' => 'FM', 'diy' => 'DIY', 'eva' => 'EVA',
        'pu' => 'PU', 'tpu' => 'TPU', 'abs' => 'ABS', 'lcd' => 'LCD', 'oled' => 'OLED',
        'amoled' => 'AMOLED', 'nfc' => 'NFC', 'otg' => 'OTG', 'pd' => 'PD', 'qc' => 'QC',
        'eu' => 'EU', 'eua' => 'EUA', 'br' => 'BR', 'h1' => 'H1', 'h3' => 'H3', 'h4' => 'H4',
        'h7' => 'H7', 'h8' => 'H8', 'h9' => 'H9', 'h11' => 'H11', 'hb3' => 'HB3', 'hb4' => 'HB4',
        'i3' => 'i3', 'i5' => 'i5', 'i7' => 'i7', 'i9' => 'i9', 'ddr4' => 'DDR4', 'ddr5' => 'DDR5',
        'nvme' => 'NVMe', '3d' => '3D', '2d' => '2D', 'tv' => 'TV', 'dj' => 'DJ', 'pet' => 'Pet',
        'pro' => 'Pro', 'max' => 'Max', 'mini' => 'Mini', 'plus' => 'Plus', 'ultra' => 'Ultra',
        'bluetooth' => 'Bluetooth', 'intel' => 'Intel', 'amd' => 'AMD', 'jbl' => 'JBL',
        'xiaomi' => 'Xiaomi', 'baseus' => 'Baseus', 'ugreen' => 'UGREEN', 'anker' => 'Anker',
    ];

    public function polishTitle(string $rawTitle, ?string $category = null): string
    {
        $clean = trim($rawTitle);

        // 1. Remove blocos entre colchetes no início quando duplicam ou poluem o anúncio (ex: "[Leggings de ioga] Leggings...")
        $clean = (string)preg_replace('/^\s*\[[^\]]{2,80}\]\s*/u', '', $clean);
        $clean = (string)preg_replace('/[\[\]\|\*\#\_]+/', ' ', $clean);

        // 2. Normaliza espaços após vírgulas e traços
        $clean = (string)preg_replace('/,(?!\s)/u', ', ', $clean);
        $clean = (string)preg_replace('/\s*[,;]+\s*/u', ', ', $clean);

        // 3. Remove termos de spam comuns
        foreach ($this->spamKeywords as $spam) {
            $pattern = '/\b' . preg_quote($spam, '/') . '\b/iu';
            $clean = (string)preg_replace($pattern, '', $clean);
        }

        $clean = (string)preg_replace('/\s+/', ' ', $clean);
        $clean = trim($clean, " -–—,.:;\t\n\r\0\x0B");

        // 4. Quebra em palavras, remove duplicatas consecutivas e limita com segurança (~12 palavras / ~85 chars)
        $rawWords = $clean !== '' ? (preg_split('/\s+/u', $clean) ?: []) : [];
        $words = [];
        $prevNorm = '';
        $charLen = 0;

        foreach ($rawWords as $w) {
            $trimmedW = trim($w);
            if ($trimmedW === '' || $trimmedW === ',') {
                continue;
            }
            $norm = mb_strtolower(trim($trimmedW, ",.;:-–—"), 'UTF-8');
            if ($norm !== '' && $norm === $prevNorm) {
                continue;
            }
            $nextLen = $charLen + ($words === [] ? 0 : 1) + mb_strlen($trimmedW, 'UTF-8');
            if (count($words) >= 12 || ($nextLen > 85 && count($words) >= 5)) {
                break;
            }
            $words[] = $trimmedW;
            $prevNorm = $norm;
            $charLen = $nextLen;
        }

        // 5. Remove palavras "penduradas" (preposições, artigos, conectivos) e pontuação solta no final
        while ($words !== []) {
            $last = end($words);
            $lastClean = trim($last, " -–—,.:;");
            $lastLower = mb_strtolower($lastClean, 'UTF-8');
            if (
                $lastClean === ''
                || mb_strlen($lastClean, 'UTF-8') === 1 && !ctype_digit($lastClean)
                || in_array($lastLower, self::LOWERCASE_CONNECTORS, true)
                || in_array($lastLower, self::DANGLING_END_WORDS, true)
            ) {
                array_pop($words);
                continue;
            }
            // Remove vírgula/traço solto no fim da última palavra válida
            $words[count($words) - 1] = rtrim($last, " -–—,.:;");
            break;
        }

        // 6. Capitalização inteligente em português (preservando siglas, marcas, medidas e preposições minúsculas)
        $formatted = [];
        $afterSeparator = true;
        foreach ($words as $idx => $token) {
            $trailingPunct = '';
            if (preg_match('/([,.;:]+)$/u', $token, $m) === 1) {
                $trailingPunct = $m[1];
                $token = mb_substr($token, 0, mb_strlen($token, 'UTF-8') - mb_strlen($trailingPunct, 'UTF-8'), 'UTF-8');
            }

            if ($token === '-' || $token === '–' || $token === '—') {
                $formatted[] = '–';
                $afterSeparator = true;
                continue;
            }

            $lower = mb_strtolower($token, 'UTF-8');
            if (isset(self::EXACT_CASE_TOKENS[$lower])) {
                $out = self::EXACT_CASE_TOKENS[$lower];
            } elseif (preg_match('/^(\d+(?:[.,]\d+)?)(gb|tb|mb|mah|db|ghz|mhz|w|v|cm|mm|kg|ml|l)$/i', $token, $um) === 1) {
                $unit = strtolower($um[2]);
                $unitMap = ['gb' => 'GB', 'tb' => 'TB', 'mb' => 'MB', 'mah' => 'mAh', 'db' => 'dB', 'ghz' => 'GHz', 'mhz' => 'MHz', 'w' => 'W', 'v' => 'V', 'cm' => 'cm', 'mm' => 'mm', 'kg' => 'kg', 'ml' => 'ml', 'l' => 'L'];
                $out = $um[1] . ($unitMap[$unit] ?? $um[2]);
            } elseif (preg_match('/^[A-Z0-9]{2,5}(?:-[A-Z0-9]{1,5})?$/', $token) === 1 && preg_match('/\d/', $token) === 1) {
                // Códigos de modelo alfanuméricos (ex: HT05, M2, N4000, 4030U, 9005)
                $out = strtoupper($token);
            } elseif ($idx > 0 && !$afterSeparator && in_array($lower, self::LOWERCASE_CONNECTORS, true)) {
                $out = $lower;
            } else {
                $out = mb_convert_case($lower, MB_CASE_TITLE, 'UTF-8');
            }

            $formatted[] = $out . $trailingPunct;
            $afterSeparator = ($trailingPunct === ':');
        }

        $clean = trim(implode(' ', $formatted), " -–—,.:;\t\n\r\0\x0B");

        if ($clean === '' && $category !== null) {
            return "Produto Premium - {$category}";
        }

        return $clean !== '' ? $clean : 'Produto Importado Exclusivo';
    }

    public function generateSalesCopy(string $rawDescription, array $attributes = []): string
    {
        // Insere quebras de linha entre tags de bloco antes do strip_tags para nunca grudar frases/títulos
        $spaced = (string)preg_replace('/<\/(?:p|div|li|h[1-6]|tr|section|article)>|<br\s*\/?>/i', "\n", $rawDescription);
        $spaced = (string)preg_replace('/<(?:p|div|li|h[1-6])\b[^>]*>/i', "\n", $spaced);
        $cleanText = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = array_values(array_filter(array_map(
            static fn (string $l): string => trim((string)preg_replace('/[ \t]+/', ' ', $l)),
            preg_split('/\r?\n/', $cleanText) ?: []
        ), static fn (string $l): bool => $l !== ''));
        $joined = implode("\n", $lines);

        $wasTruncated = false;
        if (mb_strlen($joined, 'UTF-8') > 900) {
            $wasTruncated = true;
            $slice = mb_substr($joined, 0, 900, 'UTF-8');
            $lastBreak = max(
                (int)mb_strrpos($slice, "\n", 0, 'UTF-8'),
                (int)mb_strrpos($slice, '. ', 0, 'UTF-8'),
                (int)mb_strrpos($slice, ' ', 0, 'UTF-8')
            );
            if ($lastBreak >= 500) {
                $slice = mb_substr($slice, 0, $lastBreak + 1, 'UTF-8');
            }
            $joined = rtrim($slice, " \t\n\r,;-–—");
        }
        $summary = nl2br(htmlspecialchars($joined, ENT_QUOTES, 'UTF-8'), false) . ($wasTruncated ? '...' : '');

        $specsHtml = '';
        if (!empty($attributes)) {
            $ignoredKeys = [
                'curadoria_nota', 'termometro_demanda', 'ship_from', 'origem_brasil',
                'vendas_informadas', 'variants', 'variation_axes', 'properties', 'seller_id',
                'shop_id', 'seller_name', 'store_name'
            ];

            $lis = [];
            $hasWeight = false;

            foreach ($attributes as $k => $v) {
                $kStr = trim((string)$k);
                $kLower = strtolower($kStr);
                if (in_array($kLower, $ignoredKeys, true)) {
                    continue;
                }
                if (is_scalar($v) && trim((string)$v) !== '') {
                    if (preg_match('/(?:peso|weight)/i', $kStr)) {
                        $hasWeight = true;
                    }
                    $lis[] = '<li><strong>' . htmlspecialchars($kStr) . ':</strong> ' . htmlspecialchars((string)$v) . '</li>';
                }
            }

            if (!$hasWeight) {
                $rawWeight = (string)($attributes['weight'] ?? ($attributes['peso'] ?? ''));
                if ($rawWeight === '') {
                    $rawWeight = '200g (Envio Leve até 300g)';
                }
                $lis[] = '<li><strong>Peso Estimado:</strong> ' . htmlspecialchars($rawWeight) . '</li>';
            }

            $isNational = !empty($attributes['origem_brasil']) || (($attributes['ship_from'] ?? '') === 'BR');
            $lis[] = $isNational
                ? '<li><strong>Origem do Envio:</strong> Estoque Nacional (Brasil) 🇧🇷</li>'
                : '<li><strong>Origem do Envio:</strong> Importação Oficial com Rastreio 🌐</li>';

            if (!empty($lis)) {
                $specsHtml .= '<div style="margin: 20px 0; padding: 16px; background: rgba(255,255,255,0.03); border-radius: 8px; border: 1px solid rgba(255,255,255,0.08);">';
                $specsHtml .= '<h4 style="margin-top:0; color:#45f3ff; font-size:14px; text-transform:uppercase;">📐 Especificações Técnicas</h4>';
                $specsHtml .= '<ul style="margin:0; padding-left:20px; font-size:13px; color:#cbd5e1; line-height:1.7;">';
                $specsHtml .= implode("\n", $lis);
                $specsHtml .= '</ul></div>';
            }
        }

        return <<<HTML
<div class="domain-drop-product-description" style="font-size:14px; line-height:1.7; color:var(--text-main, #cbd5e1);">
    <p style="font-size:15px; font-weight:500; color:#fff; margin-bottom:16px;">
        {$summary}
    </p>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:12px; margin:20px 0;">
        <div style="background:rgba(0,210,132,0.08); border:1px solid rgba(0,210,132,0.3); border-radius:6px; padding:12px;">
            <strong style="color:#00d284; display:block; margin-bottom:4px;">✨ Qualidade Comprovada</strong>
            <span style="font-size:12px; color:#8c8f94;">Item selecionado entre os mais bem avaliados do catálogo internacional.</span>
        </div>
        <div style="background:rgba(69,243,255,0.08); border:1px solid rgba(69,243,255,0.3); border-radius:6px; padding:12px;">
            <strong style="color:#45f3ff; display:block; margin-bottom:4px;">🚚 Envio com Rastreio</strong>
            <span style="font-size:12px; color:#8c8f94;">Código de rastreamento enviado automaticamente no seu WhatsApp e E-mail.</span>
        </div>
    </div>

    {$specsHtml}
</div>
HTML;
    }
}
