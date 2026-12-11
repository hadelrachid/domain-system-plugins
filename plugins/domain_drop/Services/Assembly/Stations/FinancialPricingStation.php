<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services\Assembly\Stations;

use DomainSystem\Plugins\domain_drop\Contracts\Assembly\AssemblyStationInterface;
use DomainSystem\Plugins\domain_drop\Contracts\Assembly\ProductAssemblyContextInterface;
use DomainSystem\Plugins\domain_drop\Contracts\CurrencyConverterInterface;

/**
 * Estação 5: Motor Financeiro e Precificação Dinâmica
 *
 * Converte moedas e aplica markups, DDP e margem de lucro com total transparência.
 */
class FinancialPricingStation implements AssemblyStationInterface
{
    private ?CurrencyConverterInterface $currencyConverter;
    private ?float $defaultRate;
    private ?float $defaultMarkup;

    public function __construct(
        CurrencyConverterInterface|float|null $currencyConverter = null,
        ?float $rate = null,
        ?float $markup = null
    ) {
        if (is_numeric($currencyConverter)) {
            $this->currencyConverter = null;
            $this->defaultRate = (float)$currencyConverter;
            $this->defaultMarkup = $rate;
        } else {
            $this->currencyConverter = $currencyConverter;
            $this->defaultRate = $rate;
            $this->defaultMarkup = $markup;
        }
    }

    public function getName(): string
    {
        return 'FinancialPricing';
    }

    public function process(ProductAssemblyContextInterface $context): ProductAssemblyContextInterface
    {
        $shared = $context->getSharedOptions();
        $rawMarkup = (float)($this->defaultMarkup ?? $shared['markup_percent'] ?? $shared['markup'] ?? 100.0);
        // Desambigua se o markup veio como multiplicador (ex: 1.4) ou percentual (ex: 40.0 ou 100.0)
        if ($rawMarkup > 0.0 && $rawMarkup < 10.0) {
            $markupMultiplier = $rawMarkup;
        } elseif ($rawMarkup >= 10.0) {
            $markupMultiplier = 1.0 + ($rawMarkup / 100.0);
        } else {
            $markupMultiplier = 1.4;
        }

        $rawPrice = (float)$context->get('raw_price', 0.0);
        if ($rawPrice <= 0.0) {
            $rawPrice = (float)$context->get('cost_price_usd', 0.0);
        }
        if ($rawPrice <= 0.0) {
            $rawPrice = (float)$context->get('price', 0.0);
        }

        if ($rawPrice <= 0.0) {
            return $context->abort($this->getName(), 'Preço de custo do produto inválido ou zerado');
        }

        // Resolve moeda base da loja (BRL para BR, EUR para ES, GBP para GB, USD para US)
        $storeCurrency = strtoupper(trim((string)(
            $shared['store_currency']
            ?? $shared['target_currency']
            ?? \DomainSystem\Plugins\domain_drop\Helpers\StoreRegionResolver::resolveStoreCurrency()
        )));
        if ($storeCurrency === '') {
            $storeCurrency = 'BRL';
        }

        // Quando o contexto não informa 'currency', preserva o contrato histórico 'USD' (cost_price_usd)
        $currency = strtoupper(trim((string)$context->get('currency', 'USD')));
        if ($currency === 'R$') {
            $currency = 'BRL';
        } elseif ($currency === '€') {
            $currency = 'EUR';
        } elseif ($currency === '£') {
            $currency = 'GBP';
        }

        $costLocal = $rawPrice;
        $exchangeRate = 1.0;

        if ($currency !== $storeCurrency) {
            // Converte apenas quando a moeda retornada pela API difere da moeda base da loja
            $exchangeRate = (float)($this->defaultRate ?? $shared['exchange_rate'] ?? 0.0);
            if ($this->currencyConverter !== null) {
                $rate = $this->currencyConverter->getExchangeRate($currency, $storeCurrency);
                if ($rate > 0.0) {
                    $exchangeRate = $rate;
                }
            }
            if ($exchangeRate <= 0.0) {
                $exchangeRate = ($currency === 'USD' && $storeCurrency === 'BRL') ? 5.80 : 1.0;
            }
            $costLocal = $rawPrice * $exchangeRate;
        } else {
            // Moeda já nativa da loja (ex: EUR em loja ES, GBP em loja GB, USD em loja US, BRL em loja BR)
            $exchangeRate = 1.0;
            $costLocal = $rawPrice;
        }

        // Deriva cost_usd de referência sem nunca inflar o preço de venda na moeda base da loja
        if ($currency === 'USD') {
            $costUsd = round($rawPrice, 2);
        } elseif ($storeCurrency === 'USD') {
            $costUsd = round($costLocal, 2);
        } else {
            $usdToLocal = (float)($this->defaultRate ?? $shared['exchange_rate'] ?? 0.0);
            if ($this->currencyConverter !== null) {
                $r = $this->currencyConverter->getExchangeRate('USD', $storeCurrency);
                if ($r > 0.0) {
                    $usdToLocal = $r;
                }
            }
            if ($usdToLocal <= 0.0) {
                $usdToLocal = match ($storeCurrency) {
                    'BRL' => 5.80,
                    'EUR' => 0.92,
                    'GBP' => 0.79,
                    default => 1.0,
                };
            }
            $costUsd = round($costLocal / $usdToLocal, 2);
            if ($currency === $storeCurrency && $storeCurrency === 'BRL') {
                $exchangeRate = $usdToLocal;
            }
        }

        // Cálculo de preço de venda e margens na moeda base da loja
        $costBrl = round($costLocal, 2);
        $salePriceBrl = round($costBrl * $markupMultiplier, 2);
        $profitBrl = round($salePriceBrl - $costBrl, 2);
        $marginPercent = ($salePriceBrl > 0.0) ? round(($profitBrl / $salePriceBrl) * 100, 1) : 0.0;

        $context->set('store_currency', $storeCurrency);
        $context->set('exchange_rate', $exchangeRate);
        $context->set('cost_usd', $costUsd);
        $context->set('cost_price_usd', $costUsd);
        $context->set('cost_brl', $costBrl);
        $context->set('cost_price_brl', $costBrl);
        $context->set('price_brl', $salePriceBrl);
        $context->set('sale_price_brl', $salePriceBrl);
        $context->set('suggested_price', $salePriceBrl);
        $context->set('profit_brl', $profitBrl);
        $context->set('margin_percent', $marginPercent);
        $context->set('markup_multiplier', $markupMultiplier);

        return $context->recordStationPass($this->getName(), [
            'cost_brl' => $costBrl,
            'sale_price_brl' => $salePriceBrl,
            'profit_brl' => $profitBrl,
            'margin_percent' => $marginPercent
        ]);
    }
}
