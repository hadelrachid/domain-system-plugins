<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Services;

use DomainSystem\Plugins\multilang\Contracts\CurrencyFormatterInterface;

/**
 * Formatador e conversor multi-moeda (SRP).
 * Formatos oficiais:
 *  - BRL: R$ 1.250,00 (vírgula decimal, ponto milhar, símbolo prefixo)
 *  - EUR: 1.250,00 €  (padrão Espanha/UE: vírgula decimal, ponto milhar, símbolo sufixo)
 *  - USD: $1,250.00   (padrão EUA: ponto decimal, vírgula milhar, símbolo prefixo)
 *  - GBP: £1,250.00   (padrão UK: ponto decimal, vírgula milhar, símbolo prefixo)
 */
final class CurrencyFormatterService implements CurrencyFormatterInterface
{
    /** @var array<string, array{symbol: string, decimals: int, dec_sep: string, thousands_sep: string, position: string}> */
    private const FORMATS = [
        'BRL' => ['symbol' => 'R$', 'decimals' => 2, 'dec_sep' => ',', 'thousands_sep' => '.', 'position' => 'prefix_space'],
        'EUR' => ['symbol' => '€',  'decimals' => 2, 'dec_sep' => ',', 'thousands_sep' => '.', 'position' => 'suffix_space'],
        'USD' => ['symbol' => '$',  'decimals' => 2, 'dec_sep' => '.', 'thousands_sep' => ',', 'position' => 'prefix'],
        'GBP' => ['symbol' => '£',  'decimals' => 2, 'dec_sep' => '.', 'thousands_sep' => ',', 'position' => 'prefix'],
    ];

    public function __construct(
        private readonly MultilangConfigStore $configStore,
        private readonly ?LiveExchangeRateProvider $liveRateProvider = null
    ) {
    }

    public function getSymbol(string $currencyCode): string
    {
        $code = strtoupper(trim($currencyCode));
        return self::FORMATS[$code]['symbol'] ?? $code;
    }

    public function format(float $amount, ?string $currencyCode = null): string
    {
        $cfg = $this->configStore->load();
        $code = strtoupper(trim((string)($currencyCode ?? $cfg->defaultCurrency)));
        $spec = self::FORMATS[$code] ?? self::FORMATS['BRL'];

        $negative = $amount < 0;
        $absFormatted = number_format(abs($amount), $spec['decimals'], $spec['dec_sep'], $spec['thousands_sep']);
        $sign = $negative ? '-' : '';

        return match ($spec['position']) {
            'suffix_space' => $sign . $absFormatted . ' ' . $spec['symbol'],
            'prefix'       => $sign . $spec['symbol'] . $absFormatted,
            default        => $sign . $spec['symbol'] . ' ' . $absFormatted,
        };
    }

    public function convert(float $amount, string $fromCurrency, ?string $toCurrency = null): float
    {
        $cfg = $this->configStore->load();
        $from = strtoupper(trim($fromCurrency));
        $to = strtoupper(trim((string)($toCurrency ?? $cfg->defaultCurrency)));

        if ($from === $to) {
            return round($amount, 2);
        }

        $rates = $this->liveRateProvider !== null
            ? $this->liveRateProvider->getRates($cfg->exchangeRates)
            : $cfg->exchangeRates;
        $fromRate = (float)($rates[$from] ?? 0.0);
        $toRate = (float)($rates[$to] ?? 0.0);

        if ($fromRate <= 0.0 || $toRate <= 0.0) {
            return round($amount, 2);
        }

        // Converte para USD (pivot 1.0) e depois para a moeda destino
        $inUsd = $amount / $fromRate;
        return round($inUsd * $toRate, 2);
    }

    /**
     * Retorna o fator de conversão com 6 casas decimais (evita erro de arredondamento de 2 casas no JS).
     */
    public function getConversionRate(string $fromCurrency, string $toCurrency): float
    {
        $cfg = $this->configStore->load();
        $from = strtoupper(trim($fromCurrency));
        $to = strtoupper(trim($toCurrency));
        if ($from === $to) {
            return 1.0;
        }
        $rates = $this->liveRateProvider !== null
            ? $this->liveRateProvider->getRates($cfg->exchangeRates)
            : $cfg->exchangeRates;
        $fromRate = (float)($rates[$from] ?? 0.0);
        $toRate = (float)($rates[$to] ?? 0.0);
        if ($fromRate <= 0.0 || $toRate <= 0.0) {
            return 1.0;
        }
        return round($toRate / $fromRate, 6);
    }

    public function formatConverted(float $amount, string $fromCurrency, ?string $toCurrency = null): string
    {
        $cfg = $this->configStore->load();
        $target = strtoupper(trim((string)($toCurrency ?? $cfg->defaultCurrency)));
        $converted = $this->convert($amount, $fromCurrency, $target);
        return $this->format($converted, $target);
    }
}
