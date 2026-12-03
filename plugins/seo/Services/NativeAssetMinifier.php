<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Services;

use DomainSystem\Plugins\seo\Contracts\AssetMinifierInterface;

/**
 * Minificador nativo seguro (sem parser externo).
 *
 * - CSS: protege strings e funções matemáticas (calc/min/max/clamp) e preserva espaços
 *   significativos em seletores descendentes (ex: `.b :hover`) e combinadores (`+`, `~`, `>`).
 * - JS: política conservadora (normalização de quebras de linha) para nunca corromper
 *   strings, template literals ou regex literals contendo `//` ou `/*`.
 */
class NativeAssetMinifier implements AssetMinifierInterface
{
    public function minifyCss(string $css): string
    {
        // 1. Remove comentários CSS /* ... */
        $css = preg_replace('!/\*.*?\*/!s', '', $css) ?? $css;

        // 2. Protege strings e funções matemáticas onde espaços são significativos
        $keep = [];
        $stash = static function (array $m) use (&$keep): string {
            $token = "\x01" . count($keep) . "\x02";
            $keep[$token] = $m[0];
            return $token;
        };

        $css = preg_replace_callback('/"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'/s', $stash, $css) ?? $css;
        $css = preg_replace_callback('/\b(?:calc|min|max|clamp)\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)/i', $stash, $css) ?? $css;

        // 3. Compacta espaços apenas onde é sempre seguro (NÃO remove espaço antes de ":" nem em + ~ >)
        $css = preg_replace('/\s+/', ' ', $css) ?? $css;
        $css = preg_replace('/\s*([{};,])\s*/', '$1', $css) ?? $css;
        $css = preg_replace('/:\s+/', ':', $css) ?? $css;
        $css = str_replace(';}', '}', $css);

        return trim(strtr($css, $keep));
    }

    public function minifyJs(string $js): string
    {
        // Sem um lexer JS completo, regex de comentários corrompe strings, template literals e regexes.
        // A concatenação + cache de bundle já elimina múltiplas requisições HTTP com 100% de segurança.
        return trim(str_replace(["\r\n", "\r"], "\n", $js));
    }
}
