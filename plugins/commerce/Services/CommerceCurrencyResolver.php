<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Services;

use Throwable;

/**
 * Resolvedor desacoplado de moeda ativa para o DomainCommerce (SRP / DIP).
 * Prioridade: moeda explícita no pedido > DomainMultiLang (`core.i18n`) > settings (`active_currency`) > BRL.
 */
final class CommerceCurrencyResolver
{
    private const ALLOWED = ['BRL', 'EUR', 'USD', 'GBP'];

    /**
     * @param mixed $settings Objeto de settings opcional com método `get(string $key, mixed $default)`
     * @param array<string, mixed> $orderData
     */
    public static function resolveActiveCurrency(mixed $settings = null, array $orderData = []): string
    {
        $fromOrder = strtoupper(trim((string)($orderData['currency'] ?? '')));
        if ($fromOrder !== '' && in_array($fromOrder, self::ALLOWED, true)) {
            return $fromOrder;
        }

        try {
            if (
                isset($GLOBALS['app'])
                && interface_exists(\DomainSystem\Plugins\multilang\Contracts\MultilangManagerInterface::class)
            ) {
                $container = $GLOBALS['app']->getContainer();
                if ($container->has(\DomainSystem\Plugins\multilang\Contracts\MultilangManagerInterface::class)) {
                    $ml = $container->make(\DomainSystem\Plugins\multilang\Contracts\MultilangManagerInterface::class);
                    // Usa sempre a moeda base real da loja (a mesma em que os preços foram cadastrados)
                    // para nunca cobrar um valor numérico em moeda divergente sem conversão.
                    $cur = strtoupper(trim((string)($ml->getConfig()->baseCurrency ?: 'BRL')));
                    if (in_array($cur, self::ALLOWED, true)) {
                        return $cur;
                    }
                }
            }
        } catch (Throwable) {
            // Degradação graciosa para settings/BRL
        }

        if (is_object($settings) && method_exists($settings, 'get')) {
            $fromSettings = strtoupper(trim((string)($settings->get('active_currency', 'BRL') ?: 'BRL')));
            if (in_array($fromSettings, self::ALLOWED, true)) {
                return $fromSettings;
            }
        }

        return 'BRL';
    }

    public static function isPixAllowed(string $currencyCode): bool
    {
        return strtoupper(trim($currencyCode)) === 'BRL';
    }
}
