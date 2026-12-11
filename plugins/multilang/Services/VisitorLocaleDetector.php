<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Services;

use DomainSystem\Core\Http\Request;
use DomainSystem\Plugins\multilang\Contracts\LocaleDetectorInterface;
use DomainSystem\Plugins\multilang\DTO\VisitorLocaleDto;

/**
 * Detector determinístico de idioma/país/moeda (< 0.1 ms, zero chamadas externas).
 * Prioridade: Preferência manual (Cookie) > País da CDN (CF-IPCountry/GeoIP) > Accept-Language > Padrão da loja.
 */
final class VisitorLocaleDetector implements LocaleDetectorInterface
{
    public const COOKIE_LOCALE = 'ds_locale';
    public const COOKIE_CURRENCY = 'ds_currency';

    /** @var array<string, array{locale: string, currency: string}> */
    private const COUNTRY_MAP = [
        'BR' => ['locale' => 'pt-BR', 'currency' => 'BRL'],
        'ES' => ['locale' => 'es-ES', 'currency' => 'EUR'],
        'PT' => ['locale' => 'pt-BR', 'currency' => 'EUR'],
        'US' => ['locale' => 'en-US', 'currency' => 'USD'],
        'CA' => ['locale' => 'en-US', 'currency' => 'USD'],
        'GB' => ['locale' => 'en-US', 'currency' => 'GBP'],
        'AU' => ['locale' => 'en-US', 'currency' => 'USD'],
        'MX' => ['locale' => 'es-ES', 'currency' => 'USD'],
        'AR' => ['locale' => 'es-ES', 'currency' => 'USD'],
        'CO' => ['locale' => 'es-ES', 'currency' => 'USD'],
        'CL' => ['locale' => 'es-ES', 'currency' => 'USD'],
        'PE' => ['locale' => 'es-ES', 'currency' => 'USD'],
        'FR' => ['locale' => 'en-US', 'currency' => 'EUR'],
        'DE' => ['locale' => 'en-US', 'currency' => 'EUR'],
        'IT' => ['locale' => 'en-US', 'currency' => 'EUR'],
    ];

    public function __construct(
        private readonly MultilangConfigStore $configStore
    ) {
    }

    public function detect(Request $request): VisitorLocaleDto
    {
        $cfg = $this->configStore->load();

        // 1. Preferência manual explícita via Cookie (quando usuário trocou no seletor)
        $cookieLocale = trim((string)($request->cookies[self::COOKIE_LOCALE] ?? ''));
        $cookieCurrency = strtoupper(trim((string)($request->cookies[self::COOKIE_CURRENCY] ?? '')));

        $hasManualLocale = $cookieLocale !== '' && in_array($cookieLocale, $cfg->enabledLocales, true);
        $hasManualCurrency = $cookieCurrency !== '' && in_array($cookieCurrency, $cfg->enabledCurrencies, true);

        if ($hasManualLocale || $hasManualCurrency) {
            $resolvedLocale = $hasManualLocale ? $cookieLocale : $cfg->defaultLocale;
            $candidateCur = $hasManualCurrency
                ? $cookieCurrency
                : $this->defaultCurrencyForLocale($resolvedLocale, $cfg->defaultCurrency);
            $resolvedCurrency = in_array($candidateCur, $cfg->enabledCurrencies, true)
                ? $candidateCur
                : $cfg->defaultCurrency;
            return new VisitorLocaleDto(
                locale: $resolvedLocale,
                language: self::extractLanguage($resolvedLocale),
                countryCode: $this->defaultCountryForLocale($resolvedLocale, $cfg->defaultCountry),
                currency: $resolvedCurrency,
                source: 'cookie'
            );
        }

        // Se a loja estiver em modo fixo (autoDetect = false, ex: loja dedicada para Espanha em EUR),
        // usa diretamente o padrão da loja sem variar pelo navegador do visitante.
        if (!$cfg->autoDetect) {
            return new VisitorLocaleDto(
                locale: $cfg->defaultLocale,
                language: self::extractLanguage($cfg->defaultLocale),
                countryCode: $cfg->defaultCountry,
                currency: $cfg->defaultCurrency,
                source: 'store_fixed'
            );
        }

        // 2. Cabeçalho de país da CDN/Proxy (Cloudflare / GeoIP)
        $countryHeader = strtoupper(trim((string)(
            $request->server['HTTP_CF_IPCOUNTRY']
            ?? $request->server['GEOIP_COUNTRY_CODE']
            ?? ''
        )));
        if (strlen($countryHeader) === 2 && isset(self::COUNTRY_MAP[$countryHeader])) {
            $mapped = self::COUNTRY_MAP[$countryHeader];
            $loc = in_array($mapped['locale'], $cfg->enabledLocales, true) ? $mapped['locale'] : $cfg->defaultLocale;
            $cur = in_array($mapped['currency'], $cfg->enabledCurrencies, true) ? $mapped['currency'] : $cfg->defaultCurrency;
            return new VisitorLocaleDto(
                locale: $loc,
                language: self::extractLanguage($loc),
                countryCode: $countryHeader,
                currency: $cur,
                source: 'header_country'
            );
        }

        // 3. Cabeçalho nativo Accept-Language do navegador (respeitando ordem/pesos q)
        $acceptLang = strtolower((string)($request->server['HTTP_ACCEPT_LANGUAGE'] ?? ''));
        if ($acceptLang !== '') {
            $parsed = [];
            foreach (explode(',', $acceptLang) as $idx => $part) {
                $segs = array_map('trim', explode(';', trim($part)));
                $tag = $segs[0] ?? '';
                if ($tag === '') {
                    continue;
                }
                $q = 1.0;
                foreach (array_slice($segs, 1) as $param) {
                    if (str_starts_with($param, 'q=') && is_numeric(substr($param, 2))) {
                        $q = (float)substr($param, 2);
                    }
                }
                // RFC 9110 §12.4.2: q=0 significa explicitamente não aceitável
                if ($q <= 0.0) {
                    continue;
                }
                $parsed[] = ['tag' => $tag, 'q' => $q, 'idx' => $idx];
            }
            usort($parsed, static fn (array $a, array $b): int => ($b['q'] <=> $a['q']) ?: ($a['idx'] <=> $b['idx']));

            foreach ($parsed as $item) {
                $parts = explode('-', $item['tag']);
                $primary = $parts[0] ?? '';
                $region = strtoupper($parts[1] ?? '');
                if ($primary === 'pt' && in_array('pt-BR', $cfg->enabledLocales, true)) {
                    $cur = in_array('BRL', $cfg->enabledCurrencies, true) ? 'BRL' : $cfg->defaultCurrency;
                    return new VisitorLocaleDto('pt-BR', 'pt', 'BR', $cur, 'accept_language');
                }
                if ($primary === 'es' && in_array('es-ES', $cfg->enabledLocales, true)) {
                    $cur = in_array('EUR', $cfg->enabledCurrencies, true) ? 'EUR' : $cfg->defaultCurrency;
                    return new VisitorLocaleDto('es-ES', 'es', 'ES', $cur, 'accept_language');
                }
                if ($primary === 'en' && in_array('en-US', $cfg->enabledLocales, true)) {
                    if ($region === 'GB') {
                        $cur = in_array('GBP', $cfg->enabledCurrencies, true)
                            ? 'GBP'
                            : (in_array('USD', $cfg->enabledCurrencies, true) ? 'USD' : $cfg->defaultCurrency);
                        return new VisitorLocaleDto('en-US', 'en', 'GB', $cur, 'accept_language');
                    }
                    $cur = in_array('USD', $cfg->enabledCurrencies, true) ? 'USD' : $cfg->defaultCurrency;
                    return new VisitorLocaleDto('en-US', 'en', 'US', $cur, 'accept_language');
                }
            }
        }

        // 4. Fallback padrão da loja
        return new VisitorLocaleDto(
            locale: $cfg->defaultLocale,
            language: self::extractLanguage($cfg->defaultLocale),
            countryCode: $cfg->defaultCountry,
            currency: $cfg->defaultCurrency,
            source: 'default'
        );
    }

    private static function extractLanguage(string $locale): string
    {
        $parts = explode('-', $locale);
        return strtolower($parts[0] ?: 'pt');
    }

    private function defaultCurrencyForLocale(string $locale, string $fallback): string
    {
        return match ($locale) {
            'es-ES' => 'EUR',
            'en-US' => 'USD',
            'pt-BR' => 'BRL',
            default => $fallback,
        };
    }

    private function defaultCountryForLocale(string $locale, string $fallback): string
    {
        return match ($locale) {
            'es-ES' => 'ES',
            'en-US' => 'US',
            'pt-BR' => 'BR',
            default => $fallback,
        };
    }
}
