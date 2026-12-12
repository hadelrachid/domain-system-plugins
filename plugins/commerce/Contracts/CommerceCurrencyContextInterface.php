<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Contracts;

/**
 * Contrato público de contexto monetário e regional consumido pelo DomainCommerce (DIP / ISP).
 *
 * Mantém separação explícita entre a moeda-base de cobrança da loja (`getBaseCurrency()`)
 * e a moeda de exibição do visitante (`getDisplayCurrency()`), sem que o Commerce precise
 * conhecer ou importar contratos internos do DomainMultiLang.
 */
interface CommerceCurrencyContextInterface
{
    /**
     * Moeda-base real em que os preços do catálogo são cadastrados e cobrados (ex.: BRL, EUR, USD, GBP).
     */
    public function getBaseCurrency(): string;

    /**
     * Moeda de apresentação visual do visitante atual (pode diferir da moeda-base).
     */
    public function getDisplayCurrency(): string;

    /**
     * País ISO-3166-1 alpha-2 padrão da loja (ex.: BR, ES, GB, US).
     */
    public function getStoreCountry(): string;
}
