<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Helpers;

use Throwable;

/**
 * Resolve o contexto regional e monetário ativo da loja (SRP / DIP).
 *
 * Prioridade:
 *  1. Contexto explícito injetado no AliExpressApiClient (`getRegionContext()`)
 *  2. Serviço `core.i18n` do plugin `multilang` (se ativo no Container)
 *  3. Fallback seguro BR / BRL / pt / pt_BR (retrocompatibilidade total)
 */
final class StoreRegionResolver
{
    /**
     * @return array{ship_to_country: string, target_currency: string, target_language: string, local: string, preferred_ship_from: array<int, string>}
     */
    public static function resolve(?object $apiClient = null): array
    {
        if ($apiClient !== null && method_exists($apiClient, 'getRegionContext')) {
            try {
                $ctx = $apiClient->getRegionContext();
                if (is_array($ctx) && !empty($ctx['ship_to_country']) && !empty($ctx['target_currency'])) {
                    return [
                        'ship_to_country'     => strtoupper(trim((string)$ctx['ship_to_country'])),
                        'target_currency'     => strtoupper(trim((string)$ctx['target_currency'])),
                        'target_language'     => trim((string)($ctx['target_language'] ?? 'pt')) ?: 'pt',
                        'local'               => str_replace('-', '_', trim((string)($ctx['local'] ?? 'pt_BR'))) ?: 'pt_BR',
                        'preferred_ship_from' => is_array($ctx['preferred_ship_from'] ?? null) ? array_values($ctx['preferred_ship_from']) : [],
                    ];
                }
            } catch (Throwable) {
                // fallback abaixo
            }
        }

        try {
            $app = $GLOBALS['app'] ?? null;
            if (is_object($app) && method_exists($app, 'getContainer')) {
                $container = $app->getContainer();
                if (is_object($container) && method_exists($container, 'has') && $container->has('core.i18n')) {
                    $i18n = $container->make('core.i18n');
                    if (is_object($i18n) && method_exists($i18n, 'getAliExpressRegionParams')) {
                        $params = $i18n->getAliExpressRegionParams();
                        if (is_array($params) && !empty($params['ship_to_country']) && !empty($params['target_currency'])) {
                            return [
                                'ship_to_country'     => strtoupper(trim((string)$params['ship_to_country'])),
                                'target_currency'     => strtoupper(trim((string)$params['target_currency'])),
                                'target_language'     => trim((string)($params['target_language'] ?? 'pt')) ?: 'pt',
                                'local'               => str_replace('-', '_', trim((string)($params['local'] ?? 'pt_BR'))) ?: 'pt_BR',
                                'preferred_ship_from' => is_array($params['preferred_ship_from'] ?? null) ? array_values($params['preferred_ship_from']) : [],
                            ];
                        }
                    }
                }
            }
        } catch (Throwable) {
            // fallback abaixo
        }

        return [
            'ship_to_country'     => 'BR',
            'target_currency'     => 'BRL',
            'target_language'     => 'pt',
            'local'               => 'pt_BR',
            'preferred_ship_from' => ['BR', 'CN'],
        ];
    }

    public static function resolveStoreCurrency(?object $apiClient = null): string
    {
        return self::resolve($apiClient)['target_currency'];
    }

    public static function resolveStoreCountry(?object $apiClient = null): string
    {
        return self::resolve($apiClient)['ship_to_country'];
    }

    public static function currencySymbol(string $currency): string
    {
        return match (strtoupper(trim($currency))) {
            'EUR' => '€',
            'GBP' => '£',
            'USD' => '$',
            default => 'R$',
        };
    }

    public static function buildAliExpressProductUrl(string $productId, ?object $apiClient = null): string
    {
        $ctx = self::resolve($apiClient);
        $country = $ctx['ship_to_country'];
        $currency = $ctx['target_currency'];
        $locale = $ctx['local'];
        $lang = strtolower($ctx['target_language']);

        $subdomain = match ($lang) {
            'pt' => 'pt',
            'es' => 'es',
            default => 'www',
        };

        return sprintf(
            'https://%s.aliexpress.com/item/%s.html?country=%s&locale=%s&currency=%s',
            $subdomain,
            rawurlencode($productId),
            rawurlencode($country),
            rawurlencode($locale),
            rawurlencode($currency)
        );
    }
}
