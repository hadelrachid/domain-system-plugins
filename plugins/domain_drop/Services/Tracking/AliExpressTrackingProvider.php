<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services\Tracking;

use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Contracts\TrackingProviderInterface;
use DomainSystem\Plugins\domain_drop\Services\AbstractTrackingContainer;
use Throwable;

/**
 * Provedor de Rastreamento AliExpress / Cainiao via Injeção de Dependência (DIP / SOLID).
 */
final class AliExpressTrackingProvider implements TrackingProviderInterface
{
    public function __construct(
        private readonly AliExpressApiClientInterface $apiClient
    ) {
    }

    public function getProviderId(): string
    {
        return 'aliexpress_cainiao';
    }

    public function supports(array $shipment): bool
    {
        $trackingCode = trim((string)($shipment['tracking_code'] ?? ''));
        $providerOrderId = trim((string)($shipment['provider_order_id'] ?? ''));
        $provider = strtolower(trim((string)($shipment['provider'] ?? 'aliexpress_cainiao')));

        return $trackingCode !== ''
            && $providerOrderId !== ''
            && ($provider === '' || $provider === 'aliexpress_cainiao' || $provider === 'aliexpress');
    }

    public function fetchTracking(array $shipment): ?array
    {
        if (!$this->supports($shipment)) {
            return null;
        }

        $trackingCode = trim((string)$shipment['tracking_code']);
        $providerOrderId = trim((string)$shipment['provider_order_id']);
        $carrier = trim((string)($shipment['carrier'] ?? '')) ?: 'CAINIAO_STANDARD';

        try {
            $res = $this->apiClient->queryTrackingInfo(
                logisticsNo: $trackingCode,
                origin: 'ESCROW',
                outRef: $providerOrderId,
                serviceName: $carrier,
                toArea: \DomainSystem\Plugins\domain_drop\Helpers\StoreRegionResolver::resolveStoreCountry($this->apiClient)
            );
            if (!is_array($res)) {
                return null;
            }

            $events = is_array($res['details'] ?? null) ? $res['details'] : [];
            $officialUrl = trim((string)($res['official_website'] ?? ''));
            $latest = $events[0] ?? null;
            $lastDesc = is_array($latest) ? trim((string)($latest['event_desc'] ?? $latest['desc'] ?? '')) : '';
            $lastTime = is_array($latest) ? trim((string)($latest['event_date'] ?? $latest['time'] ?? '')) : '';

            $status = $this->inferNormalizedStatus($lastDesc, $events);

            return [
                'status'          => $status,
                'carrier'         => $carrier,
                'official_url'    => $officialUrl,
                'events'          => $events,
                'last_event_text' => $lastDesc,
                'last_event_at'   => $lastTime !== '' ? $lastTime : date('Y-m-d H:i:s'),
            ];
        } catch (Throwable $e) {
            error_log('[AliExpressTrackingProvider] Falha ao consultar rastreio ' . $trackingCode . ': ' . $e->getMessage());
            return null;
        }
    }

    /**
     * @param array<int, array<string, mixed>> $events
     */
    private function inferNormalizedStatus(string $lastDesc, array $events): string
    {
        $text = mb_strtolower($lastDesc, 'UTF-8');
        if ($text === '' && $events === []) {
            return AbstractTrackingContainer::STATUS_IN_TRANSIT;
        }
        if (str_contains($text, 'entregue') || str_contains($text, 'delivered') || str_contains($text, 'signed')) {
            return AbstractTrackingContainer::STATUS_DELIVERED;
        }
        if (str_contains($text, 'saiu para entrega') || str_contains($text, 'out for delivery')) {
            return AbstractTrackingContainer::STATUS_OUT_FOR_DELIVERY;
        }
        if (str_contains($text, 'alfândega') || str_contains($text, 'alfandega') || str_contains($text, 'customs') || str_contains($text, 'fiscaliza')) {
            return AbstractTrackingContainer::STATUS_CUSTOMS;
        }
        if (str_contains($text, 'devolvido') || str_contains($text, 'extraviado') || str_contains($text, 'failed') || str_contains($text, 'exception')) {
            return AbstractTrackingContainer::STATUS_EXCEPTION;
        }
        return AbstractTrackingContainer::STATUS_IN_TRANSIT;
    }
}
