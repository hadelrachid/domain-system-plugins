<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\Contracts\BlockStyleRendererInterface;

/**
 * Motor seguro de estilos por bloco (cor do texto, cor de fundo, peso da fonte, itálico,
 * alinhamento, tamanho) e formatação inline segura (Mini-WYSIWYG sem XSS / sem JS no front).
 */
final class BlogBlockStyleRenderer implements BlockStyleRendererInterface
{
    private const ALLOWED_WEIGHTS = ['400', '500', '600', '700', '800', '900'];
    private const ALLOWED_ALIGNS = ['left', 'center', 'right', 'justify'];
    private const FONT_SIZE_MAP = [
        'sm' => '14px',
        'md' => '16.5px',
        'lg' => '19px',
        'xl' => '22px',
    ];

    public function buildInlineStyle(array $style): string
    {
        $declarations = [];

        $textColor = self::sanitizeHexColor((string)($style['text_color'] ?? ''));
        if ($textColor !== '') {
            $declarations[] = 'color:' . $textColor;
        }

        $bgColor = self::sanitizeHexColor((string)($style['bg_color'] ?? ''));
        if ($bgColor !== '') {
            $declarations[] = 'background-image:none';
            $declarations[] = 'background-color:' . $bgColor;
            $declarations[] = 'padding:12px 16px';
            $declarations[] = 'border-radius:10px';
        }

        $weight = trim((string)($style['font_weight'] ?? ''));
        if (in_array($weight, self::ALLOWED_WEIGHTS, true)) {
            $declarations[] = 'font-weight:' . $weight;
        }

        $fontStyle = strtolower(trim((string)($style['font_style'] ?? '')));
        if ($fontStyle === 'italic' || $fontStyle === 'normal') {
            $declarations[] = 'font-style:' . $fontStyle;
        }

        $align = strtolower(trim((string)($style['text_align'] ?? '')));
        if (in_array($align, self::ALLOWED_ALIGNS, true)) {
            $declarations[] = 'text-align:' . $align;
        }

        $sizeKey = strtolower(trim((string)($style['font_size'] ?? '')));
        if (isset(self::FONT_SIZE_MAP[$sizeKey])) {
            $declarations[] = 'font-size:' . self::FONT_SIZE_MAP[$sizeKey];
        }

        return implode(';', $declarations);
    }

    public function formatRichInlineText(string $plainText): string
    {
        // 1. Escape HTML rigoroso PRIMEIRO (zero XSS)
        $safe = htmlspecialchars($plainText, ENT_QUOTES, 'UTF-8');

        // 2. Links seguros [texto](https://... ou /...) protegidos por placeholder para evitar
        // que URLs contendo `==` ou `*` sejam corrompidas pelas regexes dos passos seguintes.
        $linkTokens = [];
        $safe = (string)preg_replace_callback(
            '/\[([^\]]{1,160})\]\(([^)\s]{1,500})\)/u',
            static function (array $m) use (&$linkTokens): string {
                $label = $m[1];
                $rawUrl = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
                $cleanUrl = BlogUrlSanitizer::sanitizeHttpOrLocalPath($rawUrl);
                if ($cleanUrl === '') {
                    return $label;
                }
                $escUrl = htmlspecialchars($cleanUrl, ENT_QUOTES, 'UTF-8');
                $token = "\x00DBLOGLINK" . count($linkTokens) . "\x00";
                $linkTokens[$token] = '<a href="' . $escUrl . '" rel="noopener" style="color:#059669;font-weight:700;text-decoration:underline;">' . $label . '</a>';
                return $token;
            },
            $safe
        );

        // 3. Marca-texto ==destaque==
        $safe = (string)preg_replace('/==([^=\n]+?)==/u', '<mark style="background:#fef08a;color:#0f172a;padding:1px 5px;border-radius:4px;">$1</mark>', $safe);

        // 4. Negrito **texto**
        $safe = (string)preg_replace('/\*\*([^*\n]+?)\*\*/u', '<strong>$1</strong>', $safe);

        // 5. Itálico *texto*
        $safe = (string)preg_replace('/(?<!\*)\*([^*\n]+?)\*(?!\*)/u', '<em>$1</em>', $safe);

        // 6. Restaura os links preservados intactos
        if ($linkTokens !== []) {
            $safe = strtr($safe, $linkTokens);
        }

        return nl2br($safe, false);
    }

    public static function sanitizeHexColor(string $color): string
    {
        $c = trim($color);
        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) === 1 ? strtolower($c) : '';
    }
}
