<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainException;
use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ShipmentRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface;
use DomainSystem\Plugins\domain_drop\Contracts\TrackingProviderInterface;
use InvalidArgumentException;
use Throwable;

/**
 * Container Abstrato da Esteira de Rastreios (Template Method / SOLID: SRP, OCP, LSP, DIP).
 *
 * Recebe pedidos aceitos/despachados por vendedor (inclusive splits `-L1`, `-L2` de pedidos
 * multi-item), mantém a lista persistida de envios e delega consultas externas aos
 * `TrackingProviderInterface` injetados via DI (ex.: AliExpress/Cainiao, Correios, etc.).
 *
 * Emite o hook `domain_drop.tracking.updated` sempre que o status ou os eventos de rastreio mudam,
 * permitindo notificações reativas (e-mail, WhatsApp, CRM) sem acoplamento.
 */
abstract class AbstractTrackingContainer implements TrackingContainerInterface
{
    public const STATUS_AWAITING_CODE = 'awaiting_code';
    public const STATUS_LABEL_CREATED = 'label_created';
    public const STATUS_IN_TRANSIT = 'in_transit';
    public const STATUS_CUSTOMS = 'customs';
    public const STATUS_OUT_FOR_DELIVERY = 'out_for_delivery';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_EXCEPTION = 'exception';
    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<int, TrackingProviderInterface> */
    protected array $providers = [];

    /**
     * @param array<int, TrackingProviderInterface> $providers
     */
    public function __construct(
        protected readonly ShipmentRepositoryInterface $shipmentRepo,
        array $providers = [],
        protected readonly ?EventDispatcherInterface $dispatcher = null
    ) {
        foreach ($providers as $provider) {
            if ($provider instanceof TrackingProviderInterface) {
                $this->providers[] = $provider;
            }
        }
    }

    public function registerProvider(TrackingProviderInterface $provider): void
    {
        $this->providers[] = $provider;
    }

    public function enqueueShipment(array $orderData): array
    {
        $orderRef = trim((string)($orderData['order_ref'] ?? ''));
        if ($orderRef === '') {
            throw new InvalidArgumentException('order_ref é obrigatório para registrar envio na esteira de rastreio.');
        }

        $parentRef = trim((string)($orderData['parent_order_ref'] ?? ''));
        if ($parentRef === '') {
            $parentRef = preg_replace('/-L\d+$/', '', $orderRef) ?? $orderRef;
        }

        $trackingCode = trim((string)($orderData['tracking_code'] ?? ''));
        $status = trim((string)($orderData['status'] ?? ''));
        if ($status === '') {
            $status = $trackingCode !== '' ? self::STATUS_IN_TRANSIT : self::STATUS_AWAITING_CODE;
        }

        $payload = [
            'order_ref'         => $orderRef,
            'parent_order_ref'  => $parentRef,
            'customer_email'    => strtolower(trim((string)($orderData['customer_email'] ?? ''))),
            'seller_name'       => trim((string)($orderData['seller_name'] ?? 'Fornecedor Oficial')),
            'product_title'     => trim((string)($orderData['product_title'] ?? '')),
            'provider'          => trim((string)($orderData['provider'] ?? 'aliexpress_cainiao')),
            'provider_order_id' => trim((string)($orderData['provider_order_id'] ?? $orderData['aliexpress_order_id'] ?? '')),
            'tracking_code'     => $trackingCode,
            'carrier'           => trim((string)($orderData['carrier'] ?? '')),
            'status'            => $status,
            'official_url'      => trim((string)($orderData['official_url'] ?? '')),
            'events'            => is_array($orderData['events'] ?? null) ? $orderData['events'] : [],
        ];

        $this->shipmentRepo->upsertShipment($payload);

        return $this->shipmentRepo->findByOrderRef($orderRef) ?? $payload;
    }

    public function attachTrackingCode(
        string $orderRef,
        string $trackingCode,
        string $carrier = '',
        ?string $providerOrderId = null
    ): array {
        $orderRef = trim($orderRef);
        $trackingCode = strtoupper(trim($trackingCode));
        if ($orderRef === '' || $trackingCode === '') {
            throw new InvalidArgumentException('order_ref e tracking_code são obrigatórios.');
        }

        $existing = $this->shipmentRepo->findByOrderRef($orderRef);
        if ($existing === null) {
            $existing = $this->enqueueShipment([
                'order_ref'         => $orderRef,
                'tracking_code'     => '',
                'carrier'           => $carrier,
                'provider_order_id' => $providerOrderId ?? '',
                'status'            => self::STATUS_AWAITING_CODE,
            ]);
        }

        $nextStatus = in_array((string)($existing['status'] ?? ''), [self::STATUS_AWAITING_CODE, self::STATUS_LABEL_CREATED, ''], true)
            ? self::STATUS_IN_TRANSIT
            : (string)$existing['status'];

        $update = [
            'tracking_code'     => $trackingCode,
            'carrier'           => trim($carrier) !== '' ? trim($carrier) : (string)($existing['carrier'] ?? 'CAINIAO_STANDARD'),
            'status'            => $nextStatus,
            'last_event_text'   => 'Código de rastreio vinculado: ' . $trackingCode,
            'last_event_at'     => date('Y-m-d H:i:s'),
        ];
        if ($providerOrderId !== null && trim($providerOrderId) !== '') {
            $update['provider_order_id'] = trim($providerOrderId);
        }

        $this->shipmentRepo->updateTrackingState($orderRef, $update);
        $updated = $this->shipmentRepo->findByOrderRef($orderRef) ?? array_merge($existing, $update);
        $this->onTrackingStateChanged($existing, $updated);

        return $updated;
    }

    public function syncShipment(string $orderRef): array
    {
        $orderRef = trim($orderRef);
        $shipment = $this->shipmentRepo->findByOrderRef($orderRef);
        if ($shipment === null) {
            throw new DomainException("Envio {$orderRef} não encontrado na esteira de rastreio.");
        }

        $provider = $this->resolveProviderFor($shipment);
        if ($provider === null) {
            return $shipment;
        }

        $remote = $provider->fetchTracking($shipment);
        if (!is_array($remote)) {
            // Atualiza last_synced_at mesmo em retorno nulo (ex.: awaiting_code) para evitar starvation na fila
            $this->shipmentRepo->updateTrackingState($orderRef, [
                'last_synced_at' => date('Y-m-d H:i:s'),
            ]);
            return $shipment;
        }

        $nextStatus = trim((string)($remote['status'] ?? '')) ?: (string)($shipment['status'] ?? self::STATUS_IN_TRANSIT);
        $discoveredCode = trim((string)($remote['tracking_code'] ?? ''));
        $state = [
            'provider'        => $provider->getProviderId(),
            'tracking_code'   => $discoveredCode !== '' ? $discoveredCode : (string)($shipment['tracking_code'] ?? ''),
            'status'          => $nextStatus,
            'carrier'         => trim((string)($remote['carrier'] ?? '')) ?: (string)($shipment['carrier'] ?? ''),
            'official_url'    => trim((string)($remote['official_url'] ?? '')) ?: (string)($shipment['official_url'] ?? ''),
            'events'          => is_array($remote['events'] ?? null) ? $remote['events'] : ($shipment['events'] ?? []),
            'last_event_text' => trim((string)($remote['last_event_text'] ?? '')) ?: (string)($shipment['last_event_text'] ?? ''),
            'last_event_at'   => trim((string)($remote['last_event_at'] ?? '')) ?: date('Y-m-d H:i:s'),
            'last_synced_at'  => date('Y-m-d H:i:s'),
        ];

        $this->shipmentRepo->updateTrackingState($orderRef, $state);
        $updated = $this->shipmentRepo->findByOrderRef($orderRef) ?? array_merge($shipment, $state);
        $this->onTrackingStateChanged($shipment, $updated);

        return $updated;
    }

    public function syncPendingShipments(int $limit = 50): array
    {
        $list = $this->shipmentRepo->findActiveForSync($limit);
        $summary = ['checked' => 0, 'updated' => 0, 'errors' => 0];

        foreach ($list as $shipment) {
            $ref = (string)($shipment['order_ref'] ?? '');
            if ($ref === '') {
                continue;
            }
            $summary['checked']++;
            try {
                $beforeStatus = (string)($shipment['status'] ?? '');
                $beforeCount = count(is_array($shipment['events'] ?? null) ? $shipment['events'] : []);
                $after = $this->syncShipment($ref);
                $afterCount = count(is_array($after['events'] ?? null) ? $after['events'] : []);
                if ((string)($after['status'] ?? '') !== $beforeStatus || $afterCount !== $beforeCount) {
                    $summary['updated']++;
                }
            } catch (Throwable $e) {
                $summary['errors']++;
                error_log("[AbstractTrackingContainer] Falha ao sincronizar rastreio {$ref}: " . $e->getMessage());
            }
        }

        return $summary;
    }

    public function getTrackingListForOrder(string $parentOrderRef): array
    {
        $clean = preg_replace('/-L\d+$/', '', trim($parentOrderRef)) ?? trim($parentOrderRef);
        return $this->shipmentRepo->findByParentOrderRef($clean);
    }

    public function getTrackingListForCustomer(string $customerEmail, int $limit = 50): array
    {
        return $this->shipmentRepo->findByCustomerEmail(strtolower(trim($customerEmail)), $limit);
    }

    /**
     * Resolve qual provedor injetado atende este envio (ponto de extensão OCP).
     *
     * @param array<string, mixed> $shipment
     */
    abstract protected function resolveProviderFor(array $shipment): ?TrackingProviderInterface;

    /**
     * Notifica o barramento de eventos sempre que houver mudança relevante de rastreio.
     *
     * @param array<string, mixed> $previous
     * @param array<string, mixed> $updated
     */
    protected function onTrackingStateChanged(array $previous, array $updated): void
    {
        $statusChanged = (string)($previous['status'] ?? '') !== (string)($updated['status'] ?? '');
        $codeChanged = (string)($previous['tracking_code'] ?? '') !== (string)($updated['tracking_code'] ?? '');
        $prevEvents = count(is_array($previous['events'] ?? null) ? $previous['events'] : []);
        $nextEvents = count(is_array($updated['events'] ?? null) ? $updated['events'] : []);

        if (!$statusChanged && !$codeChanged && $prevEvents === $nextEvents) {
            return;
        }

        if ($this->dispatcher !== null) {
            try {
                $this->dispatcher->dispatch('domain_drop.tracking.updated', [
                    'order_ref'         => (string)($updated['order_ref'] ?? ''),
                    'parent_order_ref'  => (string)($updated['parent_order_ref'] ?? ''),
                    'customer_email'         => (string)($updated['customer_email'] ?? ''),
                    'previous_tracking_code' => (string)($previous['tracking_code'] ?? ''),
                    'tracking_code'          => (string)($updated['tracking_code'] ?? ''),
                    'carrier'           => (string)($updated['carrier'] ?? ''),
                    'previous_status'   => (string)($previous['status'] ?? ''),
                    'status'            => (string)($updated['status'] ?? ''),
                    'official_url'      => (string)($updated['official_url'] ?? ''),
                    'last_event_text'   => (string)($updated['last_event_text'] ?? ''),
                    'events_count'      => $nextEvents,
                ]);
            } catch (Throwable $e) {
                error_log('[AbstractTrackingContainer] Falha ao despachar domain_drop.tracking.updated: ' . $e->getMessage());
            }
        }
    }
}
