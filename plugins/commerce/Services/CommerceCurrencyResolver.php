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

    public static function resolveActiveCountry(): string
    {
        try {
            if (
                isset($GLOBALS['app'])
                && interface_exists(\DomainSystem\Plugins\multilang\Contracts\MultilangManagerInterface::class)
            ) {
                $container = $GLOBALS['app']->getContainer();
                if ($container->has(\DomainSystem\Plugins\multilang\Contracts\MultilangManagerInterface::class)) {
                    $ml = $container->make(\DomainSystem\Plugins\multilang\Contracts\MultilangManagerInterface::class);
                    $country = strtoupper(trim((string)($ml->getConfig()->defaultCountry ?: 'BR')));
                    if (strlen($country) === 2 && ctype_alpha($country)) {
                        return $country;
                    }
                }
            }
        } catch (Throwable) {
            // Fallback seguro BR
        }
        return 'BR';
    }

    public static function getCurrencySymbol(string $currencyCode): string
    {
        return match (strtoupper(trim($currencyCode))) {
            'EUR' => '€',
            'GBP' => '£',
            'USD' => '$',
            default => 'R$',
        };
    }

    public static function formatAmount(float $amount, ?string $currencyCode = null): string
    {
        $cur = strtoupper(trim($currencyCode ?: self::resolveActiveCurrency()));
        return match ($cur) {
            'EUR' => '€ ' . number_format($amount, 2, ',', '.'),
            'GBP' => '£ ' . number_format($amount, 2, '.', ','),
            'USD' => '$ ' . number_format($amount, 2, '.', ','),
            default => 'R$ ' . number_format($amount, 2, ',', '.'),
        };
    }

    /**
     * Perfil regional dos campos de endereço para checkout (BR, ES, GB, US, GLOBAL).
     *
     * @return array{
     *   country: string,
     *   is_br: bool,
     *   zip_label: string,
     *   zip_placeholder: string,
     *   zip_maxlength: int,
     *   state_label: string,
     *   state_placeholder: string,
     *   state_maxlength: int,
     *   state_required: bool,
     *   neighborhood_required: bool,
     *   cpf_required: bool,
     *   phone_placeholder: string
     * }
     */
    public static function getAddressFieldProfile(?string $countryCode = null): array
    {
        $country = strtoupper(trim($countryCode ?: self::resolveActiveCountry()));
        return match ($country) {
            'ES' => [
                'country'               => 'ES',
                'is_br'                 => false,
                'zip_label'             => 'Código Postal',
                'zip_placeholder'       => '28001',
                'zip_maxlength'         => 10,
                'state_label'           => 'Província',
                'state_placeholder'     => 'Madrid',
                'state_maxlength'       => 60,
                'state_required'        => true,
                'neighborhood_required' => false,
                'cpf_required'          => false,
                'phone_placeholder'     => '+34 612 345 678',
            ],
            'GB' => [
                'country'               => 'GB',
                'is_br'                 => false,
                'zip_label'             => 'Postcode',
                'zip_placeholder'       => 'SW1A 1AA',
                'zip_maxlength'         => 12,
                'state_label'           => 'County / Region',
                'state_placeholder'     => 'Greater London',
                'state_maxlength'       => 60,
                'state_required'        => false,
                'neighborhood_required' => false,
                'cpf_required'          => false,
                'phone_placeholder'     => '+44 7700 900077',
            ],
            'US' => [
                'country'               => 'US',
                'is_br'                 => false,
                'zip_label'             => 'ZIP Code',
                'zip_placeholder'       => '10001',
                'zip_maxlength'         => 12,
                'state_label'           => 'State',
                'state_placeholder'     => 'CA / California',
                'state_maxlength'       => 60,
                'state_required'        => true,
                'neighborhood_required' => false,
                'cpf_required'          => false,
                'phone_placeholder'     => '+1 (555) 123-4567',
            ],
            'BR' => [
                'country'               => 'BR',
                'is_br'                 => true,
                'zip_label'             => 'CEP (Busca automática)',
                'zip_placeholder'       => '00000-000',
                'zip_maxlength'         => 9,
                'state_label'           => 'UF',
                'state_placeholder'     => 'SP',
                'state_maxlength'       => 2,
                'state_required'        => true,
                'neighborhood_required' => true,
                'cpf_required'          => true,
                'phone_placeholder'     => '(11) 99999-9999',
            ],
            default => [
                'country'               => $country !== '' ? $country : 'US',
                'is_br'                 => false,
                'zip_label'             => 'Postal Code',
                'zip_placeholder'       => '10001',
                'zip_maxlength'         => 12,
                'state_label'           => 'State / Province',
                'state_placeholder'     => 'Province',
                'state_maxlength'       => 60,
                'state_required'        => true,
                'neighborhood_required' => false,
                'cpf_required'          => false,
                'phone_placeholder'     => '+1 555 123 4567',
            ],
        };
    }
}
