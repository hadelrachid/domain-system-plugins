<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Plugins\domain_drop\Contracts\TrackingProviderInterface;

/**
 * Implementação concreta padrão da Esteira de Rastreios do DomainDrop (SRP / OCP / LSP / DIP).
 */
final class DropshipTrackingService extends AbstractTrackingContainer
{
    /**
     * @param array<string, mixed> $shipment
     */
    protected function resolveProviderFor(array $shipment): ?TrackingProviderInterface
    {
        $preferred = strtolower(trim((string)($shipment['provider'] ?? '')));

        if ($preferred !== '') {
            foreach ($this->providers as $provider) {
                if (strtolower($provider->getProviderId()) === $preferred && $provider->supports($shipment)) {
                    return $provider;
                }
            }
        }

        foreach ($this->providers as $provider) {
            if ($provider->supports($shipment)) {
                return $provider;
            }
        }

        return null;
    }
}
