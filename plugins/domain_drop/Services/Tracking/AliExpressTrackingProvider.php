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
        $providerOrderId = trim((string)($shipment['provider_order_id'] ?? ''));
        $provider = strtolower(trim((string)($shipment['provider'] ?? 'aliexpress_cainiao')));

        return $providerOrderId !== ''
            && ($provider === '' || $provider === 'aliexpress_cainiao' || $provider === 'aliexpress');
    }

    public function fetchTracking(array $shipment): ?array
    {
        if (!$this->supports($shipment)) {
            return null;
        }

        $trackingCode = trim((string)($shipment['tracking_code'] ?? ''));
        $providerOrderId = trim((string)$shipment['provider_order_id']);
        $carrier = trim((string)($shipment['carrier'] ?? '')) ?: 'CAINIAO_STANDARD';

        // Descoberta automática do código de rastreio (logistics_no) via aliexpress.ds.order.get
        // quando o pedido foi despachado mas o vendedor ainda não havia postado na hora da criação.
        if ($trackingCode === '' && method_exists($this->apiClient, 'getDropshipOrder')) {
            try {
                $orderResp = $this->apiClient->getDropshipOrder($providerOrderId);
                $orderResult = is_array($orderResp['result'] ?? null) ? $orderResp['result'] : $orderResp;
                $logisticsList = $orderResult['logistics_info_list']['ae_order_logistics_info']
                    ?? ($orderResult['logistics_info_list'] ?? []);
                if (is_array($logisticsList) && isset($logisticsList['logistics_no'])) {
                    $logisticsList = [$logisticsList];
                }
                if (is_array($logisticsList) && !empty($logisticsList[0]) && is_array($logisticsList[0])) {
                    $discovered = trim((string)($logisticsList[0]['logistics_no'] ?? ''));
                    if ($discovered !== '') {
                        $trackingCode = $discovered;
                    }
                    $svc = trim((string)($logisticsList[0]['logistics_service'] ?? ''));
                    if ($svc !== '') {
                        $carrier = $svc;
                    }
                }
            } catch (Throwable $e) {
                error_log('[AliExpressTrackingProvider] Falha ao descobrir tracking_code para pedido ' . $providerOrderId . ': ' . $e->getMessage());
            }

            if ($trackingCode === '') {
                return null;
            }
        }

        if ($trackingCode === '') {
            return null;
        }

        try {
            $res = $this->apiClient->queryTrackingInfo(
                logisticsNo: $trackingCode,
                origin: 'ESCROW',
                outRef: $providerOrderId,
                serviceName: $carrier,
                toArea: \DomainSystem\Plugins\domain_drop\Helpers\StoreRegionResolver::resolveStoreCountry($this->apiClient)
            );
            if (!is_array($res)) {
                return [
                    'tracking_code'   => $trackingCode,
                    'status'          => AbstractTrackingContainer::STATUS_LABEL_CREATED,
                    'carrier'         => $carrier,
                    'official_url'    => '',
                    'events'          => [],
                    'last_event_text' => 'Código de rastreio emitido pelo fornecedor.',
                    'last_event_at'   => date('Y-m-d H:i:s'),
                ];
            }

            $events = is_array($res['details'] ?? null) ? $res['details'] : [];
            $officialUrl = trim((string)($res['official_website'] ?? ''));
            $latest = $events[0] ?? null;
            $lastDesc = is_array($latest) ? trim((string)($latest['event_desc'] ?? $latest['desc'] ?? '')) : '';
            $lastTime = is_array($latest) ? trim((string)($latest['event_date'] ?? $latest['time'] ?? '')) : '';

            $status = $this->inferNormalizedStatus($lastDesc, $events);

            return [
                'tracking_code'   => $trackingCode,
                'status'          => $status,
                'carrier'         => $carrier,
                'official_url'    => $officialUrl,
                'events'          => $events,
                'last_event_text' => $lastDesc !== '' ? $lastDesc : 'Objeto postado — rastreamento ativo.',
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
            return AbstractTrackingContainer::STATUS_LABEL_CREATED;
        }
        // Avalia falhas/exceções ANTES de 'delivered'/'entregue' para evitar falso positivo em 'undelivered'/'not delivered'/'não entregue'
        if (
            str_contains($text, 'undelivered')
            || str_contains($text, 'not delivered')
            || str_contains($text, 'não entregue')
            || str_contains($text, 'nao entregue')
            || str_contains($text, 'devolvido')
            || str_contains($text, 'extraviado')
            || str_contains($text, 'failed')
            || str_contains($text, 'exception')
        ) {
            return AbstractTrackingContainer::STATUS_EXCEPTION;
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
        return AbstractTrackingContainer::STATUS_IN_TRANSIT;
    }
}
