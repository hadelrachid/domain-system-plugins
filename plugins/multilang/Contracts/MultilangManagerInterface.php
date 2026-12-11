<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Contracts;

use DomainSystem\Plugins\multilang\DTO\MultilangConfigDto;
use DomainSystem\Plugins\multilang\DTO\VisitorLocaleDto;

/**
 * Fachada oficial exposta via link do OS (`core.i18n`) para consumo desacoplado
 * por temas e plugins (`domain_drop`, `commerce`, `seo`, `domain_blog`, etc.).
 */
interface MultilangManagerInterface
{
    public function getConfig(): MultilangConfigDto;

    public function getCurrentLocale(): VisitorLocaleDto;

    public function setCurrentLocale(VisitorLocaleDto $locale): void;

    public function getLocaleCode(): string;

    public function getLanguageCode(): string;

    public function getCountryCode(): string;

    public function getCurrencyCode(): string;

    public function getCurrencySymbol(?string $currencyCode = null): string;

    public function formatMoney(float $amount, ?string $currencyCode = null): string;

    public function convertMoney(float $amount, string $fromCurrency, ?string $toCurrency = null): float;

    public function formatFromBase(float $baseAmount, ?string $toCurrency = null): string;

    /**
     * @param array<string, string|int|float> $params
     */
    public function t(string $key, array $params = [], ?string $default = null): string;

    /**
     * Retorna os parâmetros regionais oficiais para a API do AliExpress
     * (ship_to_country, target_currency, target_language e preferred_ship_from).
     *
     * @return array{ship_to_country: string, target_currency: string, target_language: string, preferred_ship_from: list<string>}
     */
    public function getAliExpressRegionParams(): array;
}
