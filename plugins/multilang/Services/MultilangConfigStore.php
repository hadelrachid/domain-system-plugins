<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Services;

use DomainSystem\Plugins\multilang\DTO\MultilangConfigDto;

/**
 * Persistência atômica de configuração do DomainMultiLang em arquivo JSON.
 */
final class MultilangConfigStore
{
    private ?MultilangConfigDto $cached = null;

    public function __construct(
        private readonly string $configPath
    ) {
    }

    public function load(): MultilangConfigDto
    {
        if ($this->cached !== null) {
            return $this->cached;
        }
        if (!is_file($this->configPath)) {
            $this->cached = new MultilangConfigDto();
            return $this->cached;
        }
        $raw = @file_get_contents($this->configPath);
        if (!is_string($raw) || trim($raw) === '') {
            $this->cached = new MultilangConfigDto();
            return $this->cached;
        }
        $decoded = json_decode($raw, true);
        $this->cached = is_array($decoded)
            ? MultilangConfigDto::fromArray($decoded)
            : new MultilangConfigDto();

        return $this->cached;
    }

    public function save(MultilangConfigDto $config): void
    {
        $dir = dirname($this->configPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $json = json_encode($config->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new \RuntimeException('Falha ao serializar configuração do DomainMultiLang.');
        }
        $tmp = $this->configPath . '.tmp.' . getmypid();
        if (file_put_contents($tmp, $json, LOCK_EX) === false) {
            throw new \RuntimeException('Falha ao gravar arquivo temporário do DomainMultiLang.');
        }
        if (!@rename($tmp, $this->configPath)) {
            $copied = @copy($tmp, $this->configPath);
            @unlink($tmp);
            if (!$copied) {
                throw new \RuntimeException('Falha ao persistir configuração do DomainMultiLang.');
            }
        }
        $this->cached = $config;
    }

    /**
     * Presets 1-clique para configurar lojas completas por país/moeda.
     */
    public function applyPreset(string $presetKey): MultilangConfigDto
    {
        $current = $this->load();
        $rates = $current->exchangeRates;

        $preset = match (strtoupper(trim($presetKey))) {
            'ES' => new MultilangConfigDto(
                defaultLocale: 'es-ES',
                defaultCurrency: 'EUR',
                defaultCountry: 'ES',
                baseCurrency: 'EUR',
                autoDetect: false,
                enabledLocales: ['es-ES', 'en-US', 'pt-BR'],
                enabledCurrencies: ['EUR', 'USD', 'BRL'],
                exchangeRates: $rates
            ),
            'GB' => new MultilangConfigDto(
                defaultLocale: 'en-US',
                defaultCurrency: 'GBP',
                defaultCountry: 'GB',
                baseCurrency: 'GBP',
                autoDetect: false,
                enabledLocales: ['en-US', 'es-ES', 'pt-BR'],
                enabledCurrencies: ['GBP', 'EUR', 'USD', 'BRL'],
                exchangeRates: $rates
            ),
            'US' => new MultilangConfigDto(
                defaultLocale: 'en-US',
                defaultCurrency: 'USD',
                defaultCountry: 'US',
                baseCurrency: 'USD',
                autoDetect: false,
                enabledLocales: ['en-US', 'es-ES', 'pt-BR'],
                enabledCurrencies: ['USD', 'EUR', 'BRL'],
                exchangeRates: $rates
            ),
            'GLOBAL' => new MultilangConfigDto(
                defaultLocale: 'pt-BR',
                defaultCurrency: 'BRL',
                defaultCountry: 'BR',
                baseCurrency: 'BRL',
                autoDetect: true,
                enabledLocales: ['pt-BR', 'es-ES', 'en-US'],
                enabledCurrencies: ['BRL', 'EUR', 'USD', 'GBP'],
                exchangeRates: $rates
            ),
            default => new MultilangConfigDto(
                defaultLocale: 'pt-BR',
                defaultCurrency: 'BRL',
                defaultCountry: 'BR',
                baseCurrency: 'BRL',
                autoDetect: false,
                enabledLocales: ['pt-BR', 'es-ES', 'en-US'],
                enabledCurrencies: ['BRL', 'EUR', 'USD'],
                exchangeRates: $rates
            ),
        };

        $this->save($preset);
        return $preset;
    }

    public function clearMemoryCache(): void
    {
        $this->cached = null;
    }
}
