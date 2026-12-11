<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Contracts;

interface CurrencyFormatterInterface
{
    public function getSymbol(string $currencyCode): string;

    public function format(float $amount, ?string $currencyCode = null): string;

    public function convert(float $amount, string $fromCurrency, ?string $toCurrency = null): float;

    public function formatConverted(float $amount, string $fromCurrency, ?string $toCurrency = null): string;
}
