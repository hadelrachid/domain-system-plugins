<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Contracts;

/**
 * Contrato segregado (ISP / SOLID) para leitura oficial de pedidos e rastreamento
 * de Dropshipping na AliExpress Open Platform (IOP).
 *
 * REGRA PERMANENTE DE INTEGRIDADE (validada em produção com o pedido real #8216808987679708 → NN502357195BR):
 * - A descoberta de código de rastreio (`mail_no`) e histórico de trânsito (`detail_node_list`)
 *   DEVE priorizar `aliexpress.ds.order.tracking.get` (aceita apenas `ae_order_id` + `language`).
 * - A consulta de detalhes do pedido DEVE usar `aliexpress.trade.ds.order.get`, mantendo o legado
 *   `aliexpress.ds.order.get` apenas como fallback secundário.
 * - Nunca substituir este fluxo exclusivamente por `aliexpress.logistics.ds.trackinginfo.query`,
 *   pois esse endpoint legado exige `logistics_no` prévio e retorna vazio enquanto o código não foi descoberto.
 */
interface AliExpressOrderTrackingReaderInterface
{
    /** Endpoint oficial IOP de rastreio em chamada única (`ae_order_id` + `language`). */
    public const ENDPOINT_ORDER_TRACKING = 'aliexpress.ds.order.tracking.get';

    /** Endpoint oficial IOP de consulta de pedido Dropshipping (`dropshiper.docx`). */
    public const ENDPOINT_ORDER_GET = 'aliexpress.trade.ds.order.get';

    /** Fallback legado mantido apenas para compatibilidade retroativa. */
    public const ENDPOINT_ORDER_GET_LEGACY_FALLBACK = 'aliexpress.ds.order.get';

    /**
     * Consulta o rastreamento completo de um pedido Dropshipping apenas pelo ID do pedido AliExpress.
     * Endpoint obrigatório: {@see self::ENDPOINT_ORDER_TRACKING}.
     *
     * Retorno esperado (quando postado): `result.data.tracking_detail_line_list[0]` contendo
     * `mail_no`, `carrier_name`/`cp_name`, `cp_website_url`, `eta_time_stamps` e `detail_node_list`.
     *
     * @param string|int $orderId ID numérico do pedido no AliExpress (`ae_order_id`)
     * @param string $language Idioma das descrições de eventos (ex.: `pt_BR`, `en_US`)
     * @return array<string, mixed>
     */
    public function getDropshipOrderTracking(string|int $orderId, string $language = 'pt_BR'): array;

    /**
     * Consulta status, pagamento e metadados logísticos de um pedido criado no AliExpress.
     * Endpoint obrigatório: {@see self::ENDPOINT_ORDER_GET} (fallback: {@see self::ENDPOINT_ORDER_GET_LEGACY_FALLBACK}).
     *
     * @param string|int $orderId ID numérico do pedido no AliExpress
     * @return array<string, mixed>
     */
    public function getDropshipOrder(string|int $orderId): array;
}
