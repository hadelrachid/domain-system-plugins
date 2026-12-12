<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Adapters;

use DomainSystem\Plugins\commerce\Contracts\CommerceCurrencyContextInterface;
use DomainSystem\Plugins\multilang\Contracts\MultilangManagerInterface;

/**
 * Adaptador que expõe o contexto monetário/regional do DomainMultiLang ao DomainCommerce
 * através do contrato público `CommerceCurrencyContextInterface` (Adapter / DIP).
 */
final class CommerceCurrencyContextAdapter implements CommerceCurrencyContextInterface
{
    public function __construct(
        private readonly MultilangManagerInterface $multilang
    ) {
    }

    public function getBaseCurrency(): string
    {
        return strtoupper(trim($this->multilang->getConfig()->baseCurrency ?: 'BRL')) ?: 'BRL';
    }

    public function getDisplayCurrency(): string
    {
        return strtoupper(trim($this->multilang->getCurrencyCode() ?: $this->getBaseCurrency())) ?: 'BRL';
    }

    public function getStoreCountry(): string
    {
        return strtoupper(trim($this->multilang->getConfig()->defaultCountry ?: 'BR')) ?: 'BR';
    }
}
