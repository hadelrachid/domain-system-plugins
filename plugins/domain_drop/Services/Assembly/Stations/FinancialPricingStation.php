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

        // Câmbio USD -> BRL (resolve taxa real para sempre derivar cost_usd e cost_brl sem dupla conversão)
        $costBrl = $rawPrice;
        $currency = strtoupper(trim((string)$context->get('currency', 'USD')));
        $exchangeRate = (float)($this->defaultRate ?? $shared['exchange_rate'] ?? 5.80);
        if ($this->currencyConverter !== null) {
            $rate = $this->currencyConverter->getExchangeRate($currency === 'BRL' ? 'USD' : $currency, 'BRL');
            if ($rate > 0.0) {
                $exchangeRate = $rate;
            }
        }
        if ($exchangeRate <= 0.0) {
            $exchangeRate = 5.80;
        }

        if ($currency !== 'BRL' && $currency !== 'R$') {
            $costBrl = $rawPrice * $exchangeRate;
            $costUsd = round($rawPrice, 2);
        } else {
            $costUsd = round($rawPrice / $exchangeRate, 2);
        }

        // Cálculo de preço de venda e margens
        $costBrl = round($costBrl, 2);
        $salePriceBrl = round($costBrl * $markupMultiplier, 2);
        $profitBrl = round($salePriceBrl - $costBrl, 2);
        $marginPercent = ($salePriceBrl > 0.0) ? round(($profitBrl / $salePriceBrl) * 100, 1) : 0.0;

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
