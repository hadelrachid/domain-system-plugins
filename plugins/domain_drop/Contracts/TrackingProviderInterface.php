<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Contracts;

/**
 * Contrato de Provedor de Rastreamento (DIP / SOLID).
 *
 * Permite injetar múltiplos provedores (AliExpress/Cainiao, Correios, transportadoras nacionais,
 * fornecedores futuros) no Container de Rastreio sem acoplamento a APIs específicas.
 */
interface TrackingProviderInterface
{
    /**
     * Identificador único do provedor (ex.: 'aliexpress_cainiao', 'correios', 'manual').
     */
    public function getProviderId(): string;

    /**
     * Indica se este provedor consegue consultar o rastreio do envio informado.
     *
     * @param array<string, mixed> $shipment
     */
    public function supports(array $shipment): bool;

    /**
     * Consulta o rastreio externo e retorna snapshot padronizado ou null se indisponível.
     *
     * @param array<string, mixed> $shipment
     * @return array{
     *   status: string,
     *   carrier?: string,
     *   official_url?: string,
     *   events?: array<int, array<string, mixed>>,
     *   last_event_text?: string,
     *   last_event_at?: string
     * }|null
     */
    public function fetchTracking(array $shipment): ?array;
}
