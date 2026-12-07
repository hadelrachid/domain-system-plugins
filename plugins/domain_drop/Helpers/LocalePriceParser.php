<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Helpers;

/**
 * Parser canônico de valores monetários e decimais compatível com formatos BR e US (SRP).
 *
 * Exemplos tratados corretamente:
 * - "2.425,03"   -> 2425.03
 * - "R$ 2.425"   -> 2425.0
 * - "2.425"      -> 2425.0  (milhar BR sem decimais)
 * - "2,425.03"   -> 2425.03 (milhar US com decimais)
 * - "2425.03"    -> 2425.03
 * - "30,5"       -> 30.5
 * - 150 / 150.5  -> 150.0 / 150.5
 */
final class LocalePriceParser
{
    public static function parse(mixed $value): float
    {
        if ($value === null || is_array($value) || is_object($value) || is_bool($value)) {
            return 0.0;
        }
        if (is_int($value) || is_float($value)) {
            return (float)$value;
        }

        $str = trim((string)$value);
        if ($str === '') {
            return 0.0;
        }

        // Remove prefixos de moeda, espaços comuns e NBSP
        $str = preg_replace('/(?:R\$|US\$|BRL|USD|\$|\s|\x{00A0})+/u', '', $str) ?? '';
        // Mantém apenas dígitos, sinal negativo, ponto e vírgula
        $str = preg_replace('/[^0-9.,-]/', '', $str) ?? '';
        if ($str === '' || $str === '-' || $str === '.' || $str === ',') {
            return 0.0;
        }

        $hasComma = str_contains($str, ',');
        $hasDot = str_contains($str, '.');

        if ($hasComma && $hasDot) {
            // O separador que aparece por último é o decimal; o outro é milhar
            $lastComma = strrpos($str, ',');
            $lastDot = strrpos($str, '.');
            if ($lastComma > $lastDot) {
                // Formato BR: 2.425,03
                $str = str_replace('.', '', $str);
                $str = str_replace(',', '.', $str);
            } else {
                // Formato US: 2,425.03
                $str = str_replace(',', '', $str);
            }
            return (float)$str;
        }

        if ($hasComma) {
            // Somente vírgula: se for milhar puro (ex.: "2,425" ou "1,200,000"), remove vírgula; caso contrário é decimal BR
            if (preg_match('/^-?\d{1,3}(?:,\d{3})+$/', $str) === 1) {
                return (float)str_replace(',', '', $str);
            }
            return (float)str_replace(',', '.', $str);
        }

        if ($hasDot) {
            // Somente ponto: se for milhar BR puro (ex.: "2.425" ou "1.200.000"), remove ponto; caso contrário é decimal padrão
            if (preg_match('/^-?\d{1,3}(?:\.\d{3})+$/', $str) === 1) {
                return (float)str_replace('.', '', $str);
            }
            return (float)$str;
        }

        return (float)$str;
    }
}
