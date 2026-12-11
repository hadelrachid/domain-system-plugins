<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Services;

use DomainSystem\Plugins\multilang\Contracts\CurrencyFormatterInterface;
use DomainSystem\Plugins\multilang\Contracts\MultilangManagerInterface;
use DomainSystem\Plugins\multilang\Contracts\TranslatorInterface;
use DomainSystem\Plugins\multilang\DTO\MultilangConfigDto;
use DomainSystem\Plugins\multilang\DTO\VisitorLocaleDto;

/**
 * Fachada principal do DomainMultiLang registrada no link oficial `core.i18n`.
 */
final class MultilangManager implements MultilangManagerInterface
{
    private ?VisitorLocaleDto $current = null;

    public function __construct(
        private readonly MultilangConfigStore $configStore,
        private readonly CurrencyFormatterInterface $currencyFormatter,
        private readonly TranslatorInterface $translator
    ) {
    }

    public function getConfig(): MultilangConfigDto
    {
        return $this->configStore->load();
    }

    public function getCurrentLocale(): VisitorLocaleDto
    {
        if ($this->current !== null) {
            return $this->current;
        }
        $cfg = $this->configStore->load();
        $lang = strtolower(explode('-', $cfg->defaultLocale)[0] ?: 'pt');
        $this->current = new VisitorLocaleDto(
            locale: $cfg->defaultLocale,
            language: $lang,
            countryCode: $cfg->defaultCountry,
            currency: $cfg->defaultCurrency,
            source: 'default'
        );
        return $this->current;
    }

    public function setCurrentLocale(VisitorLocaleDto $locale): void
    {
        $this->current = $locale;
    }

    public function getLocaleCode(): string
    {
        return $this->getCurrentLocale()->locale;
    }

    public function getLanguageCode(): string
    {
        return $this->getCurrentLocale()->language;
    }

    public function getCountryCode(): string
    {
        return $this->getCurrentLocale()->countryCode;
    }

    public function getCurrencyCode(): string
    {
        return $this->getCurrentLocale()->currency;
    }

    public function getCurrencySymbol(?string $currencyCode = null): string
    {
        return $this->currencyFormatter->getSymbol($currencyCode ?? $this->getCurrencyCode());
    }

    public function formatMoney(float $amount, ?string $currencyCode = null): string
    {
        return $this->currencyFormatter->format($amount, $currencyCode ?? $this->getCurrencyCode());
    }

    public function convertMoney(float $amount, string $fromCurrency, ?string $toCurrency = null): float
    {
        return $this->currencyFormatter->convert($amount, $fromCurrency, $toCurrency ?? $this->getCurrencyCode());
    }

    public function formatFromBase(float $baseAmount, ?string $toCurrency = null): string
    {
        $cfg = $this->configStore->load();
        return $this->currencyFormatter->formatConverted(
            $baseAmount,
            $cfg->baseCurrency,
            $toCurrency ?? $this->getCurrencyCode()
        );
    }

    public function t(string $key, array $params = [], ?string $default = null): string
    {
        return $this->translator->translate($key, $this->getLocaleCode(), $params, $default);
    }

    public function getAliExpressRegionParams(): array
    {
        $cfg = $this->configStore->load();
        $country = strtoupper($cfg->defaultCountry ?: 'BR');
        $currency = strtoupper($cfg->baseCurrency ?: $cfg->defaultCurrency ?: 'BRL');
        $langPrefix = strtolower(explode('-', $cfg->defaultLocale)[0] ?: 'pt');
        $aeLang = match ($langPrefix) {
            'es'    => 'ES',
            'en'    => 'EN',
            default => 'PT',
        };
        $shipFrom = match ($country) {
            'ES'    => ['ES', 'PL', 'FR', 'CN'],
            'GB'    => ['GB', 'CN'],
            'US'    => ['US', 'CN'],
            'BR'    => ['BR', 'CN'],
            default => [$country, 'CN'],
        };

        return [
            'ship_to_country'     => $country,
            'target_currency'     => $currency,
            'target_language'     => $aeLang,
            'preferred_ship_from' => array_values(array_unique($shipFrom)),
        ];
    }
}
