<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\DTO;

/**
 * Configuração persistida do plugin DomainMultiLang.
 */
final class MultilangConfigDto
{
    /**
     * @param list<string> $enabledLocales
     * @param list<string> $enabledCurrencies
     * @param array<string, float> $exchangeRates Taxas relativas a 1.00 USD (ex: ['USD' => 1.0, 'BRL' => 5.50, 'EUR' => 0.92, 'GBP' => 0.79])
     */
    public function __construct(
        public readonly string $defaultLocale = 'pt-BR',
        public readonly string $defaultCurrency = 'BRL',
        public readonly string $defaultCountry = 'BR',
        public readonly string $baseCurrency = 'BRL',
        public readonly bool $autoDetect = false,
        public readonly array $enabledLocales = ['pt-BR', 'es-ES', 'en-US'],
        public readonly array $enabledCurrencies = ['BRL', 'EUR', 'USD'],
        public readonly array $exchangeRates = [
            'USD' => 1.0,
            'BRL' => 5.50,
            'EUR' => 0.92,
            'GBP' => 0.79,
        ]
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw): self
    {
        $allowedLocales = ['pt-BR', 'es-ES', 'en-US'];
        $allowedCurrencies = ['BRL', 'EUR', 'USD', 'GBP'];

        $defaultLocale = in_array((string)($raw['default_locale'] ?? ''), $allowedLocales, true)
            ? (string)$raw['default_locale']
            : 'pt-BR';
        $defaultCurrency = in_array(strtoupper((string)($raw['default_currency'] ?? '')), $allowedCurrencies, true)
            ? strtoupper((string)$raw['default_currency'])
            : 'BRL';
        $baseCurrency = in_array(strtoupper((string)($raw['base_currency'] ?? '')), $allowedCurrencies, true)
            ? strtoupper((string)$raw['base_currency'])
            : $defaultCurrency;
        $defaultCountry = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)($raw['default_country'] ?? 'BR')) ?? 'BR');
        if (strlen($defaultCountry) !== 2) {
            $defaultCountry = 'BR';
        }

        $enabledLocales = array_values(array_intersect(
            $allowedLocales,
            is_array($raw['enabled_locales'] ?? null) ? array_map('strval', $raw['enabled_locales']) : $allowedLocales
        ));
        if ($enabledLocales === []) {
            $enabledLocales = [$defaultLocale];
        } elseif (!in_array($defaultLocale, $enabledLocales, true)) {
            array_unshift($enabledLocales, $defaultLocale);
        }

        $enabledCurrencies = array_values(array_intersect(
            $allowedCurrencies,
            is_array($raw['enabled_currencies'] ?? null)
                ? array_map(static fn ($c): string => strtoupper((string)$c), $raw['enabled_currencies'])
                : ['BRL', 'EUR', 'USD']
        ));
        if ($enabledCurrencies === []) {
            $enabledCurrencies = [$defaultCurrency];
        } elseif (!in_array($defaultCurrency, $enabledCurrencies, true)) {
            array_unshift($enabledCurrencies, $defaultCurrency);
        }

        $rates = ['USD' => 1.0, 'BRL' => 5.50, 'EUR' => 0.92, 'GBP' => 0.79];
        if (is_array($raw['exchange_rates'] ?? null)) {
            foreach ($allowedCurrencies as $code) {
                $val = $raw['exchange_rates'][$code] ?? null;
                if (is_numeric($val) && (float)$val > 0.0) {
                    $rates[$code] = round((float)$val, 6);
                }
            }
            $rates['USD'] = 1.0;
        }

        return new self(
            defaultLocale: $defaultLocale,
            defaultCurrency: $defaultCurrency,
            defaultCountry: $defaultCountry,
            baseCurrency: $baseCurrency,
            autoDetect: (bool)($raw['auto_detect'] ?? false),
            enabledLocales: $enabledLocales,
            enabledCurrencies: $enabledCurrencies,
            exchangeRates: $rates
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'default_locale'     => $this->defaultLocale,
            'default_currency'   => $this->defaultCurrency,
            'default_country'    => $this->defaultCountry,
            'base_currency'      => $this->baseCurrency,
            'auto_detect'        => $this->autoDetect,
            'enabled_locales'    => $this->enabledLocales,
            'enabled_currencies' => $this->enabledCurrencies,
            'exchange_rates'     => $this->exchangeRates,
        ];
    }
}
