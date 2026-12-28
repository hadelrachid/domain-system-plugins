<?php
/**
 * View Administrativa: Ficha Dedicada do Pedido & Cliente (/admin/dropship/orders/{id})
 * Separa claramente Despacho AliExpress, Ficha do Cliente/Endereço/Marketing e Pós-Venda/Disputas/RMA.
 *
 * @var array<string, mixed> $order
 * @var array<string, mixed>|null $customerRecord
 * @var array<int, array<string, mixed>> $customerHistory
 * @var string $csrfToken
 * @var string $baseUrl
 * @var string|null $flashType
 * @var string|null $flashMsg
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$o = $order;
$orderId = (int)($o['id'] ?? 0);
$orderRef = (string)($o['order_ref'] ?? '');
$ordStatus = (string)($o['status'] ?? 'pending');
$badges = [
    'pending'          => ['bg' => 'rgba(245, 158, 11, 0.15)', 'color' => '#fbbf24', 'label' => 'Pendente'],
    'paid'             => ['bg' => 'rgba(40, 167, 69, 0.15)', 'color' => '#5cd67d', 'label' => 'Pago'],
    'dispatching'      => ['bg' => 'rgba(56, 189, 248, 0.18)', 'color' => '#38bdf8', 'label' => '⏳ Enviando...'],
    'dispatch_unknown' => ['bg' => 'rgba(245, 158, 11, 0.22)', 'color' => '#fbbf24', 'label' => '⚠️ Conferir AliExpress'],
    'shipped'          => ['bg' => 'rgba(69, 243, 255, 0.15)', 'color' => '#45f3ff', 'label' => 'Enviado'],
    'delivered'        => ['bg' => 'rgba(16, 185, 129, 0.18)', 'color' => '#34d399', 'label' => 'Entregue'],
    'refunded'         => ['bg' => 'rgba(239, 68, 68, 0.18)', 'color' => '#f87171', 'label' => 'Reembolsado'],
    'cancelled'        => ['bg' => 'rgba(148, 163, 184, 0.18)', 'color' => '#94a3b8', 'label' => 'Cancelado'],
];
$b = $badges[$ordStatus] ?? ['bg' => 'rgba(255,255,255,0.1)', 'color' => '#fff', 'label' => $ordStatus];

$sla = is_array($o['sla'] ?? null) ? $o['sla'] : [];
$slaState = (string)($sla['state'] ?? 'in_transit_countdown');
$slaOrigin = (string)($sla['origin'] ?? 'BR');
$barColor = match ($sla['tone'] ?? 'info') {
    'success' => '#10b981',
    'danger'  => '#ef4444',
    'warning', 'amber' => '#f59e0b',
    default   => '#3b82f6',
};

$ordDisputes = is_array($o['disputes'] ?? null) ? $o['disputes'] : [];
$latestDispute = $ordDisputes[0] ?? null;

$shipAddr = [];
if (!empty($o['shipping_address'])) {
    if (is_array($o['shipping_address'])) {
        $shipAddr = $o['shipping_address'];
    } elseif (is_string($o['shipping_address'])) {
        $decoded = @json_decode($o['shipping_address'], true);
        $shipAddr = is_array($decoded) ? $decoded : ['raw' => $o['shipping_address']];
    }
}

$dossier = [];
if (!empty($o['fulfillment_dossier'])) {
    if (is_array($o['fulfillment_dossier'])) {
        $dossier = $o['fulfillment_dossier'];
    } elseif (is_string($o['fulfillment_dossier'])) {
        $decodedD = @json_decode($o['fulfillment_dossier'], true);
        if (is_array($decodedD)) {
            $dossier = $decodedD;
        }
    }
}

$colorVal = $o['selected_color'] ?? ($shipAddr['selected_color'] ?? '');
$sizeVal = $o['selected_size'] ?? ($shipAddr['selected_size'] ?? '');
$qtyVal = (int)($o['quantity'] ?? ($shipAddr['quantity'] ?? 1));
$aeProdIdRaw = trim((string)($o['aliexpress_product_id'] ?? ''));
$isOwnOrder = str_starts_with(strtoupper($aeProdIdRaw), 'OWN_');
$suppUrl = trim((string)($o['supplier_url'] ?? ($shipAddr['supplier_url'] ?? '')));
if ($suppUrl !== '' && !preg_match('#^https?://#i', $suppUrl)) {
    $suppUrl = '';
}
if (!$isOwnOrder) {
    if ($suppUrl === '' && $aeProdIdRaw !== '') {
        $suppUrl = 'https://pt.aliexpress.com/item/' . rawurlencode($aeProdIdRaw) . '.html?country=BR&locale=pt_BR&currency=BRL';
    }
    if ($suppUrl === '' && !empty($o['product_title'])) {
        $suppUrl = 'https://www.aliexpress.com/wholesale?SearchText=' . rawurlencode((string)$o['product_title']);
    }
} else {
    $suppUrl = '';
}

$orderBirthRaw = trim((string)($shipAddr['birth_date'] ?? ($shipAddr['birthday'] ?? '')));
$orderBirthFormatted = $orderBirthRaw;
if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $orderBirthRaw, $obm) === 1) {
    $orderBirthFormatted = "{$obm[3]}/{$obm[2]}/{$obm[1]}";
}

$formattedFullAddress = trim(
    ($shipAddr['street'] ?? ($shipAddr['raw'] ?? ''))
    . (!empty($shipAddr['number']) ? ', Nº ' . $shipAddr['number'] : '')
    . (!empty($shipAddr['complement']) ? ' (' . $shipAddr['complement'] . ')' : '')
    . (!empty($shipAddr['neighborhood']) ? ' - Bairro ' . $shipAddr['neighborhood'] : '')
    . (!empty($shipAddr['city']) ? ', ' . $shipAddr['city'] : '')
    . (!empty($shipAddr['state']) ? ' - ' . $shipAddr['state'] : '')
    . (!empty($shipAddr['zip']) ? ' | CEP: ' . $shipAddr['zip'] : '')
);

$clipText = "=== DADOS PARA PEDIDO MANUAL NO ALIEXPRESS ===\n"
    . "REFERÊNCIA: {$orderRef}\n"
    . "PRODUTO: " . ($o['product_title'] ?? '') . "\n"
    . "LINK ALIEXPRESS: {$suppUrl}\n"
    . ($colorVal !== '' ? "COR: {$colorVal}\n" : "")
    . ($sizeVal !== '' ? "TAMANHO: {$sizeVal}\n" : "")
    . "QUANTIDADE: {$qtyVal}\n\n"
    . "--- ENDEREÇO DE ENTREGA NO BRASIL ---\n"
    . "DESTINATÁRIO: " . ($o['customer_name'] ?? '') . "\n"
    . "CPF: " . ($o['customer_document'] ?? ($shipAddr['cpf'] ?? '')) . "\n"
    . ($orderBirthFormatted !== '' ? "NASCIMENTO: {$orderBirthFormatted}\n" : "")
    . "TELEFONE: " . ($shipAddr['phone'] ?? '') . "\n"
    . "ENDEREÇO: " . ($shipAddr['street'] ?? ($shipAddr['raw'] ?? '')) . ", Nº " . ($shipAddr['number'] ?? '') . (!empty($shipAddr['complement']) ? ' (' . $shipAddr['complement'] . ')' : '') . "\n"
    . "BAIRRO: " . ($shipAddr['neighborhood'] ?? '') . "\n"
    . "CIDADE: " . ($shipAddr['city'] ?? '') . " - " . ($shipAddr['state'] ?? '') . "\n"
    . "CEP: " . ($shipAddr['zip'] ?? '');

$recipientModalPayload = json_encode([
    'id'           => $orderId,
    'order_ref'    => $orderRef,
    'name'         => (string)($o['customer_name'] ?? ''),
    'cpf'          => (string)($o['customer_document'] ?? ($shipAddr['cpf'] ?? '')),
    'birth_date'   => $orderBirthRaw,
    'phone'        => (string)($shipAddr['phone'] ?? ''),
    'street'       => (string)($shipAddr['street'] ?? ''),
    'number'       => (string)($shipAddr['number'] ?? ''),
    'complement'   => (string)($shipAddr['complement'] ?? ''),
    'neighborhood' => (string)($shipAddr['neighborhood'] ?? ''),
    'city'         => (string)($shipAddr['city'] ?? ''),
    'state'        => (string)($shipAddr['state'] ?? ''),
    'zip'          => (string)($shipAddr['zip'] ?? ''),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

$aeDispatchMeta = is_array($dossier['aliexpress_dispatch'] ?? null) ? $dossier['aliexpress_dispatch'] : [];
$aeSupplierStatus = (string)($aeDispatchMeta['supplier_status'] ?? '');
$aePayUrl = trim((string)($aeDispatchMeta['aliexpress_pay_url'] ?? ''));
if ($aePayUrl === '' && !empty($o['aliexpress_order_id'])) {
    $aePayUrl = 'https://www.aliexpress.com/p/order/detail.html?orderId=' . urlencode((string)$o['aliexpress_order_id']);
}
$whatsDigits = preg_replace('/\D/', '', (string)($shipAddr['phone'] ?? '')) ?: '';
if (strlen($whatsDigits) >= 10 && !str_starts_with($whatsDigits, '55')) {
    $whatsDigits = '55' . $whatsDigits;
}
?>
<div class="domain-drop-order-detail" style="max-width: 1280px; margin: 0 auto;">

    <!-- Top Breadcrumb & Title -->
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 14px;">
        <div>
            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px; font-size: 13px; color: #94a3b8;">
                <a href="<?= $e($baseUrl) ?>/admin/dropship" style="color: #94a3b8; text-decoration: none;">DomainDrop</a>
                <span>/</span>
                <a href="<?= $e($baseUrl) ?>/admin/dropship/orders" style="color: #94a3b8; text-decoration: none;">Pedidos</a>
                <span>/</span>
                <span style="color: #F0D060; font-family: monospace; font-weight: 700;"><?= $e($orderRef) ?></span>
            </div>
            <h1 style="margin: 0; font-size: 24px; font-weight: 800; color: #fff; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <span>Pedido #<?= $orderId ?></span>
                <span style="background: <?= $b['bg'] ?>; color: <?= $b['color'] ?>; padding: 4px 12px; border-radius: 99px; font-size: 12px; font-weight: 700;"><?= $e($b['label']) ?></span>
                <?php if ($latestDispute !== null): ?>
                    <span style="background: rgba(239,68,68,0.18); color: #fca5a5; border: 1px solid rgba(239,68,68,0.45); padding: 4px 12px; border-radius: 99px; font-size: 12px; font-weight: 700;">🔴 Disputa Aberta</span>
                <?php endif; ?>
            </h1>
            <div style="font-size: 12.5px; color: #94a3b8; margin-top: 4px;">
                Criado em <?= $e($o['created_at'] ?? '') ?> • Total Pago: <strong style="color: #5cd67d;">R$ <?= number_format((float)($o['total_paid_brl'] ?? 0.0), 2, ',', '.') ?></strong>
            </div>
        </div>
        <a href="<?= $e($baseUrl) ?>/admin/dropship/orders" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 16px; border-radius: 7px; font-size: 13px; font-weight: 700; text-decoration: none;">
            ← Voltar para Lista de Pedidos
        </a>
    </div>

    <!-- Flash Alerts -->
    <?php if (!empty($flashMsg) && $flashType === 'error'): ?>
        <div style="background: rgba(220,50,50,0.15); border: 1px solid #dc3232; color: #ff8080; padding: 14px 18px; border-radius: 8px; margin-bottom: 18px; font-size: 13.5px;">
            ⚠️ <?= $e($flashMsg) ?>
        </div>
    <?php elseif (!empty($flashMsg) && $flashType === 'success'): ?>
        <div style="background: rgba(40,167,69,0.15); border: 1px solid #28a745; color: #5cd67d; padding: 14px 18px; border-radius: 8px; margin-bottom: 18px; font-size: 13.5px;">
            ✅ <?= $e($flashMsg) ?>
        </div>
    <?php endif; ?>

    <!-- Grid Principal: Esquerda (Pedido & Envio) + Direita (Cliente & Marketing) -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 460px), 1fr)); gap: 18px; margin-bottom: 20px;">

        <!-- CARD 1: PRODUTO, DESPACHO ALIEXPRESS & RASTREAMENTO -->
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 20px;">
            <h2 style="margin: 0 0 14px 0; font-size: 16px; color: #fff; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 10px;">
                📦 1. Produto, Despacho AliExpress &amp; Rastreio
            </h2>

            <div style="padding: 12px 14px; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; margin-bottom: 14px;">
                <div style="font-size: 14px; font-weight: 700; color: #fff; margin-bottom: 8px;"><?= $e($o['product_title'] ?? 'Produto Dropshipping') ?></div>
                <div style="display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 8px;">
                    <?php if ($colorVal !== ''): ?>
                        <span style="background: rgba(168,85,247,0.18); border: 1px solid rgba(168,85,247,0.45); color: #e9d5ff; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 700;">🎨 Cor: <?= $e($colorVal) ?></span>
                    <?php endif; ?>
                    <?php if ($sizeVal !== ''): ?>
                        <span style="background: rgba(250,204,21,0.18); border: 1px solid rgba(250,204,21,0.45); color: #facc15; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 700;">📏 Tam: <?= $e($sizeVal) ?></span>
                    <?php endif; ?>
                    <span style="background: rgba(69,243,255,0.15); border: 1px solid rgba(69,243,255,0.4); color: #45f3ff; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 700;">Qtd: <?= $qtyVal ?></span>
                    <?php if (!empty($o['selected_sku'])): ?>
                        <span style="background: rgba(255,255,255,0.06); color: #94a3b8; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-family: monospace;">SKU: <?= $e($o['selected_sku']) ?></span>
                    <?php endif; ?>
                </div>
                <div style="font-size: 12px; color: #cbd5e1;">
                    Fornecedor: <strong><?= $slaOrigin === 'BR' ? (\DomainSystem\Plugins\domain_drop\Helpers\FlagHelper::br(14, 10) . ' ' . $e($o['seller_name'] ?: 'Distribuidor BR')) : (\DomainSystem\Plugins\domain_drop\Helpers\FlagHelper::cn(14, 10) . ' ' . $e($o['seller_name'] ?: 'Fornecedor China')) ?></strong>
                </div>
            </div>

            <!-- Barra SLA -->
            <div style="background: rgba(0,0,0,0.28); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 12px 14px; margin-bottom: 14px;">
                <div style="display: flex; justify-content: space-between; align-items: center; font-size: 12px; margin-bottom: 6px;">
                    <strong style="color: <?= $barColor ?>;"><?= $e($sla['label'] ?? 'Em acompanhamento') ?></strong>
                    <span style="color: #94a3b8; font-family: monospace;"><?= (int)($sla['percent_remaining'] ?? 0) ?>%</span>
                </div>
                <div style="width: 100%; height: 9px; background: rgba(255,255,255,0.09); border-radius: 99px; overflow: hidden;">
                    <div style="width: <?= (int)($sla['bar_percent'] ?? 0) ?>%; height: 100%; background: <?= $barColor ?>;"></div>
                </div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 8px; font-size: 11.5px; color: #94a3b8;">
                    <span>Decorridos: <?= (int)($sla['days_elapsed'] ?? 0) ?>d / <?= (int)($sla['expected_days'] ?? 25) ?>d</span>
                    <?php if (!empty($o['tracking_code'])): ?>
                        <form action="<?= $e($baseUrl) ?>/admin/dropship/orders/<?= $orderId ?>/check-sdk" method="POST" style="margin: 0;" onsubmit="return submitOrderSdkCheckAjax(event, this);">
                            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="order_ref" value="<?= $e($orderRef) ?>">
                            <input type="hidden" name="return_to" value="detail">
                            <button type="submit" style="background: rgba(59,130,246,0.16); border: 1px solid rgba(59,130,246,0.4); color: #93c5fd; padding: 4px 10px; border-radius: 5px; font-size: 11px; font-weight: 700; cursor: pointer;">🔄 Sincronizar SDK</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Despacho AliExpress / Auto Pay -->
            <?php if (!empty($o['aliexpress_order_id'])): ?>
                <div style="padding: 12px 14px; border-radius: 8px; background: rgba(16,185,129,0.12); border: 1px solid rgba(16,185,129,0.4); margin-bottom: 14px; font-size: 12.5px; color: #6ee7b7; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                    <span>✅ Pedido AliExpress: <strong style="color: #fff; font-family: monospace;">#<?= $e((string)$o['aliexpress_order_id']) ?></strong></span>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                        <button type="button" onclick="if(navigator.clipboard){navigator.clipboard.writeText('<?= $e((string)$o['aliexpress_order_id']) ?>');this.textContent='✅ ID Copiado';}" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.2); color: #e2e8f0; padding: 5px 10px; border-radius: 5px; font-size: 11.5px; font-weight: 700; cursor: pointer;">📋 Copiar ID</button>
                        <form action="<?= $e($baseUrl) ?>/admin/dropship/orders/<?= $orderId ?>/check-sdk" method="POST" style="margin: 0;" onsubmit="return submitOrderSdkCheckAjax(event, this);">
                            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="order_ref" value="<?= $e($orderRef) ?>">
                            <input type="hidden" name="return_to" value="detail">
                            <button type="submit" style="background: rgba(69,243,255,0.16); border: 1px solid rgba(69,243,255,0.45); color: #45f3ff; padding: 5px 11px; border-radius: 5px; font-size: 11.5px; font-weight: 700; cursor: pointer;">🔄 Consultar Status na API</button>
                        </form>
                    </div>
                </div>
            <?php elseif ($ordStatus === 'dispatch_unknown'): ?>
                <div style="padding: 12px 14px; border-radius: 8px; background: rgba(245,158,11,0.14); border: 1px solid rgba(245,158,11,0.45); color: #fbbf24; font-size: 12px; margin-bottom: 14px;">
                    <div style="margin-bottom: 8px;">⚠️ <strong>Falha incerta no envio (<code>dispatch_unknown</code>):</strong> confira no painel AliExpress antes de reenviar.</div>
                    <form action="<?= $e($baseUrl) ?>/admin/dropship/orders/<?= $orderId ?>/reconcile-aliexpress" method="POST" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                        <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="order_ref" value="<?= $e($orderRef) ?>">
                        <input type="text" name="aliexpress_order_id" placeholder="ID AliExpress (se criado)" style="flex: 1; min-width: 150px; background: rgba(0,0,0,0.35); border: 1px solid rgba(245,158,11,0.45); color: #fff; padding: 6px 9px; border-radius: 5px; font-size: 12px;">
                        <button type="submit" style="background: rgba(16,185,129,0.2); border: 1px solid rgba(16,185,129,0.5); color: #6ee7b7; padding: 6px 12px; border-radius: 5px; font-size: 12px; font-weight: 700; cursor: pointer;">🔍 Vincular</button>
                        <button type="button" onclick="confirmCustomFormAction(this.form, 'confirm_not_created', '1', 'Você conferiu no painel do AliExpress e confirmou que este pedido NÃO foi criado lá?')" style="background: rgba(239,68,68,0.18); border: 1px solid rgba(239,68,68,0.45); color: #fca5a5; padding: 6px 12px; border-radius: 5px; font-size: 12px; font-weight: 700; cursor: pointer;">🔓 Liberar</button>
                    </form>
                </div>
            <?php elseif (!$isOwnOrder && in_array($ordStatus, ['paid'], true)): ?>
                <form action="<?= $e($baseUrl) ?>/admin/dropship/orders/<?= $orderId ?>/dispatch-aliexpress" method="POST"
                      data-order-ref="<?= $e($orderRef) ?>" data-product-title="<?= $e($o['product_title'] ?? 'Produto') ?>" data-qty="<?= $qtyVal ?>"
                      onsubmit="return confirmAliExpressAutoPay(event, this);"
                      style="padding: 12px 14px; border-radius: 8px; background: rgba(16,185,129,0.08); border: 1px solid rgba(16,185,129,0.35); margin-bottom: 14px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="order_ref" value="<?= $e($orderRef) ?>">
                    <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; color: #e2e8f0; cursor: pointer;">
                        <input type="checkbox" name="try_to_pay" value="1" checked style="accent-color: #10b981;">
                        <strong>Auto Pay ativado</strong> (pagar automaticamente no AliExpress)
                    </label>
                    <button type="submit" style="background: linear-gradient(135deg, #10b981, #059669); border: none; color: #fff; padding: 9px 16px; border-radius: 6px; font-size: 12.5px; font-weight: 800; cursor: pointer;">
                        🚀 Enviar ao AliExpress
                    </button>
                </form>
            <?php endif; ?>

            <!-- Botões de Contingência Manual -->
            <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px;">
                <?php if ($suppUrl !== ''): ?>
                    <a href="<?= $e($suppUrl) ?>" target="_blank" rel="noopener noreferrer" style="flex: 1; min-width: 180px; background: linear-gradient(135deg, #ef4444, #dc2626); color: #fff; text-decoration: none; padding: 8px 12px; border-radius: 6px; font-size: 12px; font-weight: 700; text-align: center;">
                        🛒 Comprar no AliExpress (1-Clique) ↗
                    </a>
                <?php endif; ?>
                <button type="button" data-dossier="<?= $e($clipText) ?>" onclick="copyDossierClipboard(this, this.getAttribute('data-dossier') || '')" style="flex: 1; min-width: 180px; background: rgba(240,208,96,0.14); border: 1px solid rgba(240,208,96,0.4); color: #F0D060; padding: 8px 12px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">
                    📋 Copiar Dossiê de Expedição
                </button>
            </div>

            <!-- Formulário de Status, ID AliExpress, Rastreio e Origem -->
            <form action="<?= $e($baseUrl) ?>/admin/dropship/orders/<?= $orderId ?>/fulfillment" method="POST" style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; padding-top: 12px; border-top: 1px solid rgba(255,255,255,0.08);">
                <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                <input type="hidden" name="order_ref" value="<?= $e($orderRef) ?>">
                <input type="hidden" name="return_to" value="detail">
                <div>
                    <label style="display: block; font-size: 11px; color: #94a3b8; margin-bottom: 4px;">ID Pedido AliExpress</label>
                    <input type="text" name="aliexpress_order_id" value="<?= $e($o['aliexpress_order_id'] ?? '') ?>" placeholder="Ex.: 8216808987679708" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.15); color: #45f3ff; padding: 7px 9px; border-radius: 5px; font-size: 12px; font-family: monospace;">
                </div>
                <div>
                    <label style="display: block; font-size: 11px; color: #94a3b8; margin-bottom: 4px;">Código de Rastreio</label>
                    <input type="text" name="tracking_code" value="<?= $e($o['tracking_code'] ?? '') ?>" placeholder="Ex.: NM123456789BR" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 7px 9px; border-radius: 5px; font-size: 12px; font-family: monospace;">
                </div>
                <div>
                    <label style="display: block; font-size: 11px; color: #94a3b8; margin-bottom: 4px;">Status do Pedido</label>
                    <select name="status" style="width: 100%; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 7px 9px; border-radius: 5px; font-size: 12px;">
                        <option value="paid" <?= $ordStatus === 'paid' ? 'selected' : '' ?>>✅ 1. Pago (Aprovado)</option>
                        <option value="processing" <?= $ordStatus === 'processing' ? 'selected' : '' ?>>⚙️ 2. Em Processamento / Separação</option>
                        <option value="dispatching" <?= $ordStatus === 'dispatching' ? 'selected' : '' ?>>🚀 Enviando ao AliExpress...</option>
                        <option value="dispatch_unknown" <?= $ordStatus === 'dispatch_unknown' ? 'selected' : '' ?>>⚠️ Conferir no AliExpress</option>
                        <option value="shipped" <?= $ordStatus === 'shipped' ? 'selected' : '' ?>>📦 3. Enviado / Postado</option>
                        <option value="in_transit" <?= $ordStatus === 'in_transit' ? 'selected' : '' ?>>🚚 4. Em Trânsito</option>
                        <option value="delivered" <?= $ordStatus === 'delivered' ? 'selected' : '' ?>>🎉 5. Entregue</option>
                        <option value="refunded" <?= $ordStatus === 'refunded' ? 'selected' : '' ?>>↩️ Reembolsado</option>
                        <option value="cancelled" <?= $ordStatus === 'cancelled' ? 'selected' : '' ?>>❌ Cancelado</option>
                    </select>
                </div>
                <div>
                    <label style="display: block; font-size: 11px; color: #94a3b8; margin-bottom: 4px;">Origem &amp; Prazo (dias)</label>
                    <div style="display: flex; gap: 6px;">
                        <select name="seller_origin" style="flex: 1; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 7px 8px; border-radius: 5px; font-size: 12px;">
                            <option value="UNKNOWN" <?= !in_array($slaOrigin, ['BR', 'CN'], true) ? 'selected' : '' ?>>❓ A confirmar</option>
                            <option value="BR" <?= $slaOrigin === 'BR' ? 'selected' : '' ?>>🇧🇷 Brasil (7d)</option>
                            <option value="CN" <?= $slaOrigin === 'CN' ? 'selected' : '' ?>>🇨🇳 China (25d)</option>
                        </select>
                        <input type="number" name="expected_delivery_days" min="1" max="90" value="<?= !empty($o['expected_delivery_days']) ? (int)$o['expected_delivery_days'] : ($slaOrigin === 'BR' ? 7 : 25) ?>" style="width: 64px; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 7px 8px; border-radius: 5px; font-size: 12px;">
                    </div>
                </div>
                <div style="grid-column: 1 / -1; display: flex; gap: 8px; align-items: flex-end;">
                    <div style="flex: 1;">
                        <label style="display: block; font-size: 11px; color: #94a3b8; margin-bottom: 4px;">E-mail do Fornecedor (opcional)</label>
                        <input type="email" name="seller_email" value="<?= $e($o['seller_email'] ?? '') ?>" placeholder="fornecedor@loja.com" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 7px 9px; border-radius: 5px; font-size: 12px;">
                    </div>
                    <button type="submit" style="background: rgba(69,243,255,0.16); border: 1px solid rgba(69,243,255,0.45); color: #45f3ff; padding: 8px 16px; border-radius: 6px; font-size: 12.5px; font-weight: 700; cursor: pointer;">💾 Salvar Status</button>
                </div>
            </form>
        </div>

        <!-- CARD 2: CLIENTE, ENDEREÇO, CONTATO & HISTÓRICO -->
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 10px; margin-bottom: 14px; flex-wrap: wrap; gap: 8px;">
                <h2 style="margin: 0; font-size: 16px; color: #fff;">👤 2. Cliente, Endereço &amp; Contato</h2>
                <button type="button" data-recipient="<?= $e($recipientModalPayload) ?>" onclick="openEditRecipientModal(this)" style="background: rgba(59,130,246,0.16); border: 1px solid rgba(59,130,246,0.45); color: #93c5fd; padding: 6px 12px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer;">
                    ✏️ Editar Nome / CPF / Data / Endereço
                </button>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 14px; font-size: 13px;">
                <div style="background: rgba(0,0,0,0.25); padding: 10px 12px; border-radius: 7px;">
                    <div style="font-size: 11px; color: #94a3b8;">Nome Completo</div>
                    <div style="font-weight: 700; color: #fff; margin-top: 2px;"><?= $e($o['customer_name'] ?? 'Cliente') ?></div>
                </div>
                <div style="background: rgba(0,0,0,0.25); padding: 10px 12px; border-radius: 7px;">
                    <div style="font-size: 11px; color: #94a3b8;">CPF / CNPJ</div>
                    <div style="font-weight: 700; color: #fff; margin-top: 2px; font-family: monospace;"><?= $e($o['customer_document'] ?? 'Não informado') ?></div>
                </div>
                <div style="background: rgba(0,0,0,0.25); padding: 10px 12px; border-radius: 7px;">
                    <div style="font-size: 11px; color: #94a3b8;">Data de Nascimento</div>
                    <div style="font-weight: 700; color: #fde68a; margin-top: 2px;"><?= $orderBirthFormatted !== '' ? $e($orderBirthFormatted) : 'Não informada' ?></div>
                </div>
                <div style="background: rgba(0,0,0,0.25); padding: 10px 12px; border-radius: 7px;">
                    <div style="font-size: 11px; color: #94a3b8;">Telefone / WhatsApp</div>
                    <div style="font-weight: 700; color: #45f3ff; margin-top: 2px;"><?= $e($shipAddr['phone'] ?? 'Não informado') ?></div>
                </div>
                <div style="grid-column: 1 / -1; background: rgba(0,0,0,0.25); padding: 10px 12px; border-radius: 7px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                    <div>
                        <div style="font-size: 11px; color: #94a3b8;">E-mail &amp; Marketing</div>
                        <div style="font-weight: 700; color: #fff; margin-top: 2px;"><?= $e($o['customer_email'] ?? '') ?></div>
                    </div>
                    <div style="display: flex; gap: 6px;">
                        <?php if (!empty($o['customer_email'])): ?>
                            <a href="mailto:<?= $e($o['customer_email']) ?>?subject=<?= rawurlencode('Sobre seu pedido ' . $orderRef . ' na RachidD.com') ?>" style="background: rgba(59,130,246,0.16); border: 1px solid rgba(59,130,246,0.4); color: #93c5fd; padding: 5px 10px; border-radius: 5px; font-size: 11.5px; font-weight: 700; text-decoration: none;">✉️ E-mail</a>
                        <?php endif; ?>
                        <?php if ($whatsDigits !== ''): ?>
                            <a href="https://wa.me/<?= $e($whatsDigits) ?>?text=<?= rawurlencode('Olá ' . (string)($o['customer_name'] ?? '') . ', sobre seu pedido ' . $orderRef . ' na RachidD.com:') ?>" target="_blank" rel="noopener noreferrer" style="background: rgba(16,185,129,0.16); border: 1px solid rgba(16,185,129,0.4); color: #6ee7b7; padding: 5px 10px; border-radius: 5px; font-size: 11.5px; font-weight: 700; text-decoration: none;">💬 WhatsApp</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div style="padding: 12px 14px; background: rgba(16,185,129,0.06); border: 1px solid rgba(16,185,129,0.25); border-radius: 8px; font-size: 12.5px; color: #e2e8f0; line-height: 1.5; margin-bottom: 16px;">
                <div style="font-weight: 700; color: #34d399; font-size: 11.5px; margin-bottom: 4px;">📍 Endereço Completo de Entrega</div>
                <?= $formattedFullAddress !== '' ? $e($formattedFullAddress) : 'Endereço não cadastrado.' ?>
            </div>

            <!-- Histórico de Outros Pedidos do Mesmo Cliente -->
            <div>
                <div style="font-size: 12px; font-weight: 700; color: #94a3b8; text-transform: uppercase; margin-bottom: 8px;">
                    🧾 Histórico de Pedidos deste Cliente (<?= count($customerHistory) ?>)
                </div>
                <?php if (empty($customerHistory)): ?>
                    <div style="font-size: 12px; color: #64748b;">Nenhum outro pedido registrado.</div>
                <?php else: ?>
                    <div style="display: flex; flex-direction: column; gap: 6px; max-height: 190px; overflow-y: auto;">
                        <?php foreach ($customerHistory as $hist): ?>
                            <?php $isCurrent = ((int)($hist['id'] ?? 0) === $orderId); ?>
                            <a href="<?= $e($baseUrl) ?>/admin/dropship/orders/<?= (int)($hist['id'] ?? 0) ?>" style="display: flex; justify-content: space-between; align-items: center; padding: 8px 10px; border-radius: 6px; text-decoration: none; background: <?= $isCurrent ? 'rgba(212,175,55,0.14)' : 'rgba(0,0,0,0.25)' ?>; border: 1px solid <?= $isCurrent ? 'rgba(212,175,55,0.45)' : 'rgba(255,255,255,0.06)' ?>; font-size: 12px; color: #e2e8f0;">
                                <span>
                                    <strong style="font-family: monospace; color: <?= $isCurrent ? '#F0D060' : '#fff' ?>;"><?= $e($hist['order_ref'] ?? '') ?></strong>
                                    — <?= $e(mb_strimwidth((string)($hist['product_title'] ?? ''), 0, 38, '...')) ?>
                                </span>
                                <span style="color: #5cd67d; font-weight: 700; white-space: nowrap;">R$ <?= number_format((float)($hist['total_paid_brl'] ?? 0), 2, ',', '.') ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- PAINEL DE E-MAILS TRANSACIONAIS AO CLIENTE (MONITORAMENTO + DISPARO MANUAL) -->
    <?php
    $notifLog = is_array($notificationLog ?? null) ? $notificationLog : [];
    $customerEmailDisplay = trim((string)($o['customer_email'] ?? ''));
    $currentTrackingDisplay = trim((string)($o['tracking_code'] ?? ''));
    $emailStages = [
        'paid'               => ['step' => '1/4', 'icon' => '✅', 'title' => 'Pagamento Aprovado', 'desc' => 'Confirmação do pagamento + prazo estimado'],
        'supplier_confirmed' => ['step' => '2/4', 'icon' => '⚙️', 'title' => 'Confirmado / Separação', 'desc' => 'Pedido confirmado e em separação no fornecedor'],
        'shipped'            => ['step' => '3/4', 'icon' => '🚚', 'title' => 'A Caminho / Rastreio', 'desc' => 'Barra de status "Em Trânsito" + código de rastreio'],
        'delivered'          => ['step' => '4/4', 'icon' => '🎉', 'title' => 'Pedido Entregue', 'desc' => 'Confirmação final de entrega ao cliente'],
    ];
    ?>
    <div id="orderEmailMonitorPanel" style="background: var(--bg-panel, #1d2327); border: 1px solid rgba(56,189,248,0.28); border-radius: 10px; padding: 20px; margin-bottom: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 10px; margin-bottom: 14px;">
            <div>
                <h2 style="margin: 0; font-size: 16px; color: #fff;">
                    📧 Painel de E-mails Transacionais ao Cliente
                </h2>
                <div style="font-size: 12px; color: #94a3b8; margin-top: 3px;">
                    Destinatário: <strong style="color: #38bdf8;"><?= $e($customerEmailDisplay !== '' ? $customerEmailDisplay : 'Sem e-mail cadastrado') ?></strong>
                    <?php if ($currentTrackingDisplay !== ''): ?>
                        • Rastreio atual: <strong style="color: #45f3ff; font-family: monospace;"><?= $e($currentTrackingDisplay) ?></strong>
                    <?php endif; ?>
                </div>
            </div>
            <span style="font-size: 11.5px; color: #94a3b8; background: rgba(56,189,248,0.08); border: 1px solid rgba(56,189,248,0.22); padding: 4px 10px; border-radius: 999px;">
                Disparo automático + Reenvio manual em 1 clique
            </span>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr)); gap: 12px;">
            <?php foreach ($emailStages as $stageKey => $stageMeta): ?>
                <?php
                $entry = is_array($notifLog[$stageKey] ?? null) ? $notifLog[$stageKey] : [];
                $st = (string)($entry['status'] ?? 'not_sent');
                $sentAtRaw = (string)($entry['sent_at'] ?? '');
                $sentAtFmt = ($sentAtRaw !== '' && ($ts = strtotime($sentAtRaw)) !== false) ? date('d/m/Y H:i', $ts) : '';
                $lastErr = trim((string)($entry['last_error'] ?? ''));
                $attempts = (int)($entry['attempts'] ?? 0);
                $badgeCfg = match ($st) {
                    'sent'       => ['bg' => 'rgba(16,185,129,0.16)', 'border' => 'rgba(16,185,129,0.4)', 'color' => '#6ee7b7', 'label' => '✅ Enviado' . ($sentAtFmt !== '' ? " ({$sentAtFmt})" : '')],
                    'pending'    => ['bg' => 'rgba(245,158,11,0.16)', 'border' => 'rgba(245,158,11,0.4)', 'color' => '#fcd34d', 'label' => "⏳ Na fila (tentativa {$attempts})"],
                    'processing' => ['bg' => 'rgba(56,189,248,0.16)', 'border' => 'rgba(56,189,248,0.4)', 'color' => '#7dd3fc', 'label' => '🔄 Enviando...'],
                    'failed'     => ['bg' => 'rgba(239,68,68,0.16)', 'border' => 'rgba(239,68,68,0.45)', 'color' => '#fca5a5', 'label' => "❌ Falhou ({$attempts}x)"],
                    default      => ['bg' => 'rgba(148,163,184,0.12)', 'border' => 'rgba(148,163,184,0.28)', 'color' => '#94a3b8', 'label' => '⚪ Ainda não enviado'],
                };
                $needsTracking = ($stageKey === 'shipped' && $currentTrackingDisplay === '');
                $btnLabel = $st === 'sent' ? '🔄 Reenviar E-mail' : '📧 Disparar Manualmente';
                ?>
                <div data-email-stage-card="<?= $e($stageKey) ?>" style="background: rgba(0,0,0,0.26); border: 1px solid rgba(255,255,255,0.09); border-radius: 8px; padding: 13px; display: flex; flex-direction: column; justify-content: space-between; gap: 10px;">
                    <div>
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 4px;">
                            <strong style="font-size: 13px; color: #f8fafc;"><?= $stageMeta['icon'] ?> <?= $e($stageMeta['title']) ?></strong>
                            <span style="font-size: 10.5px; color: #64748b; font-family: monospace;">Etapa <?= $e($stageMeta['step']) ?></span>
                        </div>
                        <div style="font-size: 11.5px; color: #94a3b8; margin-bottom: 8px; line-height: 1.4;"><?= $e($stageMeta['desc']) ?></div>
                        <div data-email-status-badge="<?= $e($stageKey) ?>" style="display: inline-block; font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 999px; background: <?= $badgeCfg['bg'] ?>; border: 1px solid <?= $badgeCfg['border'] ?>; color: <?= $badgeCfg['color'] ?>;">
                            <?= $e($badgeCfg['label']) ?>
                        </div>
                        <div data-email-error-box="<?= $e($stageKey) ?>" style="<?= $lastErr !== '' ? '' : 'display:none;' ?> margin-top: 7px; font-size: 11px; color: #fca5a5; background: rgba(239,68,68,0.1); border: 1px solid rgba(239,68,68,0.28); border-radius: 5px; padding: 6px 8px; word-break: break-word;">
                            ⚠️ <?= $e($lastErr) ?>
                        </div>
                    </div>
                    <button
                        type="button"
                        data-email-send-btn="<?= $e($stageKey) ?>"
                        <?= ($customerEmailDisplay === '' || $needsTracking) ? 'disabled' : '' ?>
                        onclick="triggerManualOrderEmail(this, <?= $orderId ?>, <?= $e(json_encode($orderRef)) ?>, <?= $e(json_encode($stageKey)) ?>, <?= $e(json_encode($currentTrackingDisplay)) ?>)"
                        style="width: 100%; padding: 7px 10px; border-radius: 6px; border: 1px solid <?= $st === 'failed' ? 'rgba(239,68,68,0.55)' : 'rgba(56,189,248,0.4)' ?>; background: <?= $st === 'failed' ? 'rgba(239,68,68,0.18)' : 'rgba(56,189,248,0.12)' ?>; color: <?= $st === 'failed' ? '#fecaca' : '#7dd3fc' ?>; font-size: 11.5px; font-weight: 800; cursor: <?= ($customerEmailDisplay === '' || $needsTracking) ? 'not-allowed' : 'pointer' ?>; opacity: <?= ($customerEmailDisplay === '' || $needsTracking) ? '0.45' : '1' ?>;"
                        title="<?= $needsTracking ? 'Sincronize ou informe o código de rastreio antes de enviar.' : 'Disparar ou reenviar este e-mail imediatamente via SMTP' ?>">
                        <?= $e($needsTracking ? '🔒 Aguardando código de rastreio' : $btnLabel) ?>
                    </button>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- CARD 3: PÓS-VENDA, DISPUTAS, MEDIAÇÃO & RMA (TOTALMENTE SEPARADO) -->
    <div style="background: var(--bg-panel, #1d2327); border: 1px solid <?= $latestDispute !== null ? 'rgba(239,68,68,0.4)' : 'rgba(255,255,255,0.1)' ?>; border-radius: 10px; padding: 20px;">
        <h2 style="margin: 0 0 14px 0; font-size: 16px; color: #fff; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 10px;">
            🛡️ 3. Pós-Venda, Disputas, Mediação &amp; Logística Reversa (RMA)
        </h2>

        <?php if (!is_array($latestDispute)): ?>
            <div style="font-size: 13px; color: #6ee7b7; padding: 12px 14px; background: rgba(16,185,129,0.08); border: 1px solid rgba(16,185,129,0.25); border-radius: 8px;">
                ✅ Nenhuma disputa ou reclamação aberta para este pedido. Tudo seguindo normalmente!
            </div>
        <?php else: ?>
            <?php
            $dispSellerOrigin = strtoupper((string)($latestDispute['seller_origin'] ?: $slaOrigin));
            $isChineseSeller = $dispSellerOrigin !== 'BR';
            $isSent = ($latestDispute['mediation_status'] ?? 'open') === 'sent';
            $leg1St = (string)($latestDispute['customer_leg_status'] ?? 'pending');
            $leg2St = (string)($latestDispute['supplier_leg_status'] ?? 'pending');
            $leg1Refund = $latestDispute['customer_refund_brl'] ?? null;
            $leg2Recov = $latestDispute['supplier_recovery_brl'] ?? null;
            $orderPaidVal = (float)($o['total_paid_brl'] ?? 0.0);
            $netDelta = ($leg2Recov !== null ? (float)$leg2Recov : 0.0) - ($leg1Refund !== null ? (float)$leg1Refund : 0.0);
            $rma = is_array($latestDispute['rma'] ?? null) ? $latestDispute['rma'] : null;
            $rmaSt = (string)($rma['status'] ?? 'requested');
            ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 16px;">
                <!-- Reclamação + Mediação -->
                <div style="padding: 14px; background: rgba(239,68,68,0.08); border: 1px solid rgba(239,68,68,0.35); border-radius: 8px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; font-size: 12.5px;">
                        <strong style="color: #fca5a5;">Motivo: <?= $e($latestDispute['reason'] ?? '') ?></strong>
                        <span style="color: <?= $isSent ? '#6ee7b7' : '#fcd34d' ?>; font-weight: 700;"><?= $isSent ? '✅ Mediação Enviada' : '⚠️ Pendente' ?></span>
                    </div>
                    <div style="font-size: 13px; color: #e2e8f0; line-height: 1.5; margin-bottom: 10px;"><?= nl2br($e($latestDispute['description'] ?? '')) ?></div>
                    <?php if (!empty($latestDispute['attachments'])): ?>
                        <div style="display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 10px;">
                            <?php foreach ($latestDispute['attachments'] as $att): ?>
                                <a href="<?= $e($baseUrl) ?>/dropship/disputes/attachment/<?= (int)($latestDispute['id'] ?? 0) ?>/<?= $e(rawurlencode((string)($att['filename'] ?? ''))) ?>" target="_blank" style="font-size: 11.5px; color: #93c5fd; background: rgba(59,130,246,0.16); border: 1px solid rgba(59,130,246,0.35); padding: 4px 9px; border-radius: 5px; text-decoration: none;">
                                    📎 <?= $e($att['original_name'] ?? $att['filename'] ?? 'Anexo') ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <form action="<?= $e($baseUrl) ?>/admin/dropship/orders/<?= $orderId ?>/mediate" method="POST" style="margin: 0;">
                        <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                        <input type="hidden" name="order_ref" value="<?= $e($orderRef) ?>">
                        <input type="hidden" name="dispute_id" value="<?= (int)($latestDispute['id'] ?? 0) ?>">
                        <input type="hidden" name="seller_origin" value="<?= $e($dispSellerOrigin) ?>">
                        <button type="submit" style="width: 100%; padding: 10px 14px; border: none; border-radius: 6px; background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); color: #0b0f17; font-size: 12.5px; font-weight: 800; cursor: pointer;">
                            🤝 <?= $isSent ? 'Reenviar Intermediação' : 'Enviar Intermediação' ?> (<?= $isChineseSeller ? 'Traduzir p/ zh-CN' : 'Português PT-BR' ?>)
                        </button>
                    </form>
                </div>

                <!-- 2 Pernas & Estorno Mercado Pago -->
                <div style="padding: 14px; background: rgba(0,0,0,0.28); border: 1px solid rgba(69,243,255,0.28); border-radius: 8px;">
                    <div style="font-size: 12.5px; font-weight: 700; color: #45f3ff; margin-bottom: 10px;">⚖️ Controle 2 Pernas &amp; Estorno Mercado Pago</div>
                    <form action="<?= $e($baseUrl) ?>/admin/dropship/disputes/<?= (int)($latestDispute['id'] ?? 0) ?>/legs" method="POST" style="display: flex; flex-direction: column; gap: 8px;">
                        <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                        <div style="display: grid; grid-template-columns: 1fr 95px; gap: 6px;">
                            <select name="customer_leg_status" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 6px; border-radius: 4px; font-size: 11.5px;">
                                <option value="pending" <?= $leg1St === 'pending' ? 'selected' : '' ?>>Perna 1 (Cliente): Pendente</option>
                                <option value="refunded" <?= $leg1St === 'refunded' ? 'selected' : '' ?>>Perna 1: Reembolsado Total</option>
                                <option value="partial_refunded" <?= $leg1St === 'partial_refunded' ? 'selected' : '' ?>>Perna 1: Reembolso Parcial</option>
                                <option value="replaced" <?= $leg1St === 'replaced' ? 'selected' : '' ?>>Perna 1: Reenvio Autorizado</option>
                                <option value="rejected" <?= $leg1St === 'rejected' ? 'selected' : '' ?>>Perna 1: Negado</option>
                            </select>
                            <input type="number" step="0.01" min="0" name="customer_refund_brl" value="<?= $leg1Refund !== null ? $e(number_format((float)$leg1Refund, 2, '.', '')) : '' ?>" placeholder="R$ <?= number_format($orderPaidVal, 2, '.', '') ?>" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fca5a5; padding: 6px; border-radius: 4px; font-size: 11.5px;">
                        </div>
                        <div style="display: grid; grid-template-columns: 1fr 95px; gap: 6px;">
                            <select name="supplier_leg_status" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 6px; border-radius: 4px; font-size: 11.5px;">
                                <option value="pending" <?= $leg2St === 'pending' ? 'selected' : '' ?>>Perna 2 (Fornecedor): Pendente</option>
                                <option value="opened_aliexpress" <?= $leg2St === 'opened_aliexpress' ? 'selected' : '' ?>>Perna 2: Disputa AliExpress</option>
                                <option value="recovered" <?= $leg2St === 'recovered' ? 'selected' : '' ?>>Perna 2: Valor Recuperado</option>
                                <option value="not_applicable" <?= $leg2St === 'not_applicable' ? 'selected' : '' ?>>Perna 2: Não Aplicável (BR)</option>
                                <option value="rejected" <?= $leg2St === 'rejected' ? 'selected' : '' ?>>Perna 2: Negado</option>
                            </select>
                            <input type="number" step="0.01" min="0" name="supplier_recovery_brl" value="<?= $leg2Recov !== null ? $e(number_format((float)$leg2Recov, 2, '.', '')) : '' ?>" placeholder="R$ 0.00" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #6ee7b7; padding: 6px; border-radius: 4px; font-size: 11.5px;">
                        </div>
                        <textarea name="resolution_notes" rows="2" placeholder="Resposta visível ao cliente..." style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 6px 8px; border-radius: 4px; font-size: 11.5px;"><?= $e($latestDispute['resolution_notes'] ?? '') ?></textarea>
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <span style="font-size: 11px; color: #94a3b8;">Saldo: <strong style="color: <?= $netDelta >= 0 ? '#6ee7b7' : '#fbbf24' ?>;">R$ <?= number_format($netDelta, 2, ',', '.') ?></strong></span>
                            <button type="submit" style="padding: 6px 12px; border: none; border-radius: 5px; background: #00d284; color: #052e16; font-size: 11.5px; font-weight: 800; cursor: pointer;">💾 Salvar 2 Pernas</button>
                        </div>
                    </form>
                    <?php if (!in_array($leg1St, ['refunded'], true)): ?>
                        <form id="refundMpForm" action="<?= $e($baseUrl) ?>/admin/dropship/disputes/<?= (int)($latestDispute['id'] ?? 0) ?>/refund-mercadopago" method="POST" style="margin-top: 10px; padding-top: 10px; border-top: 1px dashed rgba(239,68,68,0.35); display: flex; gap: 6px;">
                            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                            <input type="hidden" name="order_ref" value="<?= $e($orderRef) ?>">
                            <input type="number" step="0.01" min="0.01" max="<?= number_format($orderPaidVal, 2, '.', '') ?>" name="refund_amount_brl" placeholder="Total (<?= number_format($orderPaidVal, 2, '.', '') ?>)" style="width: 110px; background: #090d14; border: 1px solid rgba(239,68,68,0.45); color: #fca5a5; padding: 6px; border-radius: 4px; font-size: 11.5px;">
                            <button type="button" onclick="openDsOrderConfirmModal('Confirmar estorno REAL no Mercado Pago para o pedido <?= $e($orderRef) ?>? (Valor em branco = estorno TOTAL de R$ <?= number_format($orderPaidVal, 2, ',', '.') ?>)', function(){ document.getElementById('refundMpForm').submit(); })" style="flex: 1; padding: 7px 10px; border: none; border-radius: 5px; background: linear-gradient(135deg, #ef4444, #dc2626); color: #fff; font-size: 11.5px; font-weight: 800; cursor: pointer;">
                                💸 Estornar no Mercado Pago
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <!-- RMA / Logística Reversa -->
                <div style="padding: 14px; background: rgba(0,0,0,0.28); border: 1px solid rgba(168,85,247,0.32); border-radius: 8px;">
                    <div style="font-size: 12.5px; font-weight: 700; color: #d8b4fe; margin-bottom: 10px;">📦 Logística Reversa (RMA)</div>
                    <form action="<?= $e($baseUrl) ?>/admin/dropship/disputes/<?= (int)($latestDispute['id'] ?? 0) ?>/rma" method="POST" style="display: flex; flex-direction: column; gap: 7px;">
                        <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                        <select name="rma_status" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 6px; border-radius: 4px; font-size: 11.5px;">
                            <option value="requested" <?= $rmaSt === 'requested' ? 'selected' : '' ?>>RMA: Solicitado</option>
                            <option value="authorized" <?= $rmaSt === 'authorized' ? 'selected' : '' ?>>RMA: Autorizado</option>
                            <option value="in_transit" <?= $rmaSt === 'in_transit' ? 'selected' : '' ?>>RMA: Em Trânsito</option>
                            <option value="received" <?= $rmaSt === 'received' ? 'selected' : '' ?>>RMA: Recebido</option>
                            <option value="inspected_approved" <?= $rmaSt === 'inspected_approved' ? 'selected' : '' ?>>RMA: Aprovado p/ Reembolso</option>
                            <option value="inspected_rejected" <?= $rmaSt === 'inspected_rejected' ? 'selected' : '' ?>>RMA: Rejeitado</option>
                            <option value="cancelled" <?= $rmaSt === 'cancelled' ? 'selected' : '' ?>>RMA: Cancelado</option>
                        </select>
                        <textarea name="return_address" rows="2" placeholder="Endereço de devolução..." style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 6px 8px; border-radius: 4px; font-size: 11.5px;"><?= $e($rma['return_address'] ?? '') ?></textarea>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 6px;">
                            <input type="text" name="return_carrier" value="<?= $e($rma['return_carrier'] ?? '') ?>" placeholder="Transportadora" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 6px; border-radius: 4px; font-size: 11.5px;">
                            <input type="text" name="return_tracking" value="<?= $e($rma['return_tracking'] ?? '') ?>" placeholder="Rastreio Reverso" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #45f3ff; padding: 6px; border-radius: 4px; font-size: 11.5px; font-family: monospace;">
                        </div>
                        <input type="url" name="label_url" value="<?= $e($rma['label_url'] ?? '') ?>" placeholder="URL da etiqueta (https://...)" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 6px; border-radius: 4px; font-size: 11.5px;">
                        <button type="submit" style="align-self: flex-end; padding: 6px 12px; border: none; border-radius: 5px; background: #a855f7; color: #fff; font-size: 11.5px; font-weight: 800; cursor: pointer;">📦 Salvar RMA</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Estilizado: Editar Dados do Destinatário -->
<div id="editOrderRecipientModal" style="display: none; position: fixed; inset: 0; background: rgba(2,6,23,0.82); backdrop-filter: blur(4px); z-index: 9999; align-items: center; justify-content: center; padding: 16px;" onclick="if(event.target===this) closeEditRecipientModal();">
    <div style="background: #0f172a; border: 1px solid rgba(59,130,246,0.4); border-radius: 12px; width: 100%; max-width: 580px; padding: 20px 22px; box-shadow: 0 20px 60px rgba(0,0,0,0.65); color: #e2e8f0;">
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
            <div>
                <h3 style="margin: 0; font-size: 16px; color: #fff;">✏️ Editar Destinatário, CPF &amp; Endereço</h3>
                <div style="font-size: 11.5px; color: #94a3b8; margin-top: 2px;">Pedido: <strong id="rec_order_ref_label" style="color: #F0D060; font-family: monospace;"></strong></div>
            </div>
            <button type="button" onclick="closeEditRecipientModal()" style="background: transparent; border: none; color: #94a3b8; font-size: 20px; cursor: pointer;">&times;</button>
        </div>
        <form id="editOrderRecipientForm" method="POST" action="" style="display: flex; flex-direction: column; gap: 10px;">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken ?? '') ?>">
            <input type="hidden" id="rec_order_ref" name="order_ref" value="">
            <input type="hidden" name="return_to" value="detail">
            <div>
                <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Nome Completo (igual ao CPF) *</label>
                <input id="rec_customer_name" type="text" name="customer_name" required style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px;">
                <div>
                    <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">CPF / CNPJ</label>
                    <input id="rec_customer_document" type="text" name="customer_document" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
                </div>
                <div>
                    <label style="display: block; font-size: 11.5px; color: #fde68a; margin-bottom: 4px; font-weight: 700;">Data de Nascimento *</label>
                    <input id="rec_birth_date" type="date" name="birth_date" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(251,191,36,0.45); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px; color-scheme: dark;">
                </div>
                <div>
                    <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Telefone / WhatsApp</label>
                    <input id="rec_phone" type="text" name="phone" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
                </div>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 2fr; gap: 10px;">
                <div>
                    <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">CEP</label>
                    <input id="rec_zip" type="text" name="zip" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
                </div>
                <div>
                    <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Rua / Logradouro</label>
                    <input id="rec_street" type="text" name="street" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
                </div>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr 1.5fr; gap: 10px;">
                <div>
                    <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Número</label>
                    <input id="rec_number" type="text" name="number" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
                </div>
                <div>
                    <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Complemento</label>
                    <input id="rec_complement" type="text" name="complement" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
                </div>
                <div>
                    <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Bairro</label>
                    <input id="rec_neighborhood" type="text" name="neighborhood" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
                </div>
            </div>
            <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 10px;">
                <div>
                    <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Cidade</label>
                    <input id="rec_city" type="text" name="city" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
                </div>
                <div>
                    <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">UF</label>
                    <input id="rec_state" type="text" name="state" maxlength="2" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px; text-transform: uppercase;">
                </div>
            </div>
            <div style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 8px;">
                <button type="button" onclick="closeEditRecipientModal()" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.16); color: #cbd5e1; padding: 8px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 700; cursor: pointer;">Cancelar</button>
                <button type="submit" style="background: linear-gradient(135deg, #3b82f6, #2563eb); border: none; color: #fff; padding: 8px 16px; border-radius: 6px; font-size: 12.5px; font-weight: 800; cursor: pointer;">💾 Salvar Dados</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Estilizado de Confirmação -->
<div id="dsOrderConfirmModal" style="display: none; position: fixed; inset: 0; background: rgba(2,6,23,0.82); backdrop-filter: blur(4px); z-index: 10000; align-items: center; justify-content: center; padding: 16px;" onclick="if(event.target===this) closeDsOrderConfirmModal();">
    <div style="background: #0f172a; border: 1px solid rgba(212,175,55,0.45); border-radius: 12px; width: 100%; max-width: 440px; padding: 20px 22px; box-shadow: 0 20px 60px rgba(0,0,0,0.7); color: #e2e8f0;">
        <h3 style="margin: 0 0 10px 0; font-size: 15.5px; color: #F0D060;">Confirmar Ação</h3>
        <p id="dsOrderConfirmMessage" style="margin: 0 0 18px 0; font-size: 13px; color: #cbd5e1; line-height: 1.5;"></p>
        <div style="display: flex; justify-content: flex-end; gap: 8px;">
            <button type="button" onclick="closeDsOrderConfirmModal()" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.16); color: #cbd5e1; padding: 8px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 700; cursor: pointer;">Cancelar</button>
            <button type="button" onclick="executeDsOrderConfirm()" style="background: linear-gradient(135deg, #10b981, #059669); border: none; color: #fff; padding: 8px 16px; border-radius: 6px; font-size: 12.5px; font-weight: 800; cursor: pointer;">Sim, Confirmar</button>
        </div>
    </div>
</div>

<script>
var _dsPendingConfirmCallback = null;
function openDsOrderConfirmModal(message, onConfirm) {
    var modal = document.getElementById('dsOrderConfirmModal');
    var msgEl = document.getElementById('dsOrderConfirmMessage');
    if (!modal || !msgEl) { if (typeof onConfirm === 'function') onConfirm(); return; }
    msgEl.textContent = message;
    _dsPendingConfirmCallback = onConfirm;
    modal.style.display = 'flex';
}
function closeDsOrderConfirmModal() {
    var modal = document.getElementById('dsOrderConfirmModal');
    if (modal) modal.style.display = 'none';
    _dsPendingConfirmCallback = null;
}
function executeDsOrderConfirm() {
    var cb = _dsPendingConfirmCallback;
    closeDsOrderConfirmModal();
    if (typeof cb === 'function') cb();
}
function confirmAliExpressAutoPay(ev, form) {
    ev.preventDefault();
    var orderRef = form.dataset.orderRef || '';
    var productTitle = form.dataset.productTitle || 'Produto';
    var qty = form.dataset.qty || '1';
    var autoPayEl = form.querySelector('input[name="try_to_pay"]');
    var autoPayOn = autoPayEl ? autoPayEl.checked : true;
    var msg = autoPayOn
        ? 'Confirmar envio do pedido ' + orderRef + ' (' + qty + 'x ' + productTitle + ') para a API oficial do AliExpress com Auto Pay ATIVADO?'
        : 'Confirmar criação do pedido ' + orderRef + ' (' + qty + 'x ' + productTitle + ') no AliExpress em modo MANUAL (sem Auto Pay)?';
    openDsOrderConfirmModal(msg, function() { form.submit(); });
    return false;
}
function confirmCustomFormAction(form, fieldName, fieldVal, msg) {
    openDsOrderConfirmModal(msg, function() {
        var inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = fieldName;
        inp.value = fieldVal;
        form.appendChild(inp);
        form.submit();
    });
}
function openEditRecipientModal(btn) {
    var data = {};
    try { data = JSON.parse(btn.getAttribute('data-recipient') || '{}'); } catch (e) {}
    var form = document.getElementById('editOrderRecipientForm');
    if (!form) return;
    form.action = <?= json_encode($baseUrl . '/admin/dropship/orders/', JSON_UNESCAPED_SLASHES) ?> + (data.id || 0) + '/recipient';
    document.getElementById('rec_order_ref').value = data.order_ref || '';
    document.getElementById('rec_order_ref_label').textContent = data.order_ref || '';
    document.getElementById('rec_customer_name').value = data.name || '';
    document.getElementById('rec_customer_document').value = data.cpf || '';
    document.getElementById('rec_birth_date').value = data.birth_date || '';
    document.getElementById('rec_phone').value = data.phone || '';
    document.getElementById('rec_zip').value = data.zip || '';
    document.getElementById('rec_street').value = data.street || '';
    document.getElementById('rec_number').value = data.number || '';
    document.getElementById('rec_complement').value = data.complement || '';
    document.getElementById('rec_neighborhood').value = data.neighborhood || '';
    document.getElementById('rec_city').value = data.city || '';
    document.getElementById('rec_state').value = data.state || '';
    document.getElementById('editOrderRecipientModal').style.display = 'flex';
}
function closeEditRecipientModal() {
    var m = document.getElementById('editOrderRecipientModal');
    if (m) m.style.display = 'none';
}
function copyDossierClipboard(btn, text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).catch(function(){});
    }
    var orig = btn.innerHTML;
    btn.innerHTML = '✅ Copiado com Sucesso!';
    setTimeout(function() { btn.innerHTML = orig; }, 2200);
}
function dispatchOperationalToast(payload, fallbackSuccess) {
    if (window.DS && typeof window.DS.Notify === 'function') {
        window.DS.Notify(payload, fallbackSuccess ? 'success' : 'error');
        return;
    }
    var msg = (payload && typeof payload === 'object')
        ? ((payload.title ? payload.title + ' — ' : '') + (payload.message || ''))
        : String(payload || '');
    var lvl = (payload && typeof payload === 'object' && payload.level) ? payload.level : (fallbackSuccess ? 'success' : 'error');
    if (window.OS && typeof window.OS.notify === 'function') {
        window.OS.notify(msg, lvl);
        return;
    }
    if (window.MessageToast && typeof window.MessageToast.show === 'function') {
        window.MessageToast.show(msg, lvl);
    }
}
function submitOrderSdkCheckAjax(ev, form) {
    ev.preventDefault();
    var btn = form.querySelector('button[type="submit"]');
    var origHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '⏳ Consultando...';
    }
    var body = new URLSearchParams(new FormData(form));
    fetch(form.action, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: body.toString()
    })
    .then(function(r) { return r.json().then(function(j) { return { ok: r.ok, data: j }; }); })
    .then(function(res) {
        var ok = !!(res.ok && res.data && res.data.success);
        var payload = (res.data && res.data.notification) ? res.data.notification : {
            level: ok ? 'info' : 'error',
            title: ok ? 'Rastreio consultado' : 'Não foi possível consultar o rastreio',
            message: (res.data && res.data.message) || (ok ? 'Status verificado com sucesso.' : 'Tente novamente em alguns instantes.')
        };
        dispatchOperationalToast(payload, ok);
        if (ok && res.data && (res.data.delivered || res.data.tracking_code)) {
            setTimeout(function() { window.location.reload(); }, 2200);
        }
    })
    .catch(function(err) {
        dispatchOperationalToast({
            level: 'error',
            title: 'Falha de conexão',
            message: 'Não foi possível contatar o servidor para verificar o rastreio.',
            technical: err && err.message ? err.message : 'network_error'
        }, false);
    })
    .finally(function() {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    });
    return false;
}
function triggerManualOrderEmail(btn, orderId, orderRef, stage, trackingCode) {
    if (!btn || btn.disabled) return;
    var origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '⏳ Enviando...';

    var body = new URLSearchParams();
    body.append('csrf_token', <?= json_encode($csrfToken ?? '') ?>);
    body.append('order_ref', orderRef || '');
    body.append('stage', stage || 'shipped');
    if (trackingCode) body.append('tracking_code', trackingCode);

    fetch(<?= json_encode($baseUrl . '/admin/dropship/orders/', JSON_UNESCAPED_SLASHES) ?> + orderId + '/notify-email', {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: body.toString()
    })
    .then(function(r) { return r.json().then(function(j) { return { ok: r.ok, data: j }; }); })
    .then(function(res) {
        var badge = document.querySelector('[data-email-status-badge="' + stage + '"]');
        var errBox = document.querySelector('[data-email-error-box="' + stage + '"]');
        if (res.ok && res.data && res.data.success) {
            if (badge) {
                badge.style.background = 'rgba(16,185,129,0.16)';
                badge.style.borderColor = 'rgba(16,185,129,0.4)';
                badge.style.color = '#6ee7b7';
                badge.textContent = '✅ Enviado agora';
            }
            if (errBox) { errBox.style.display = 'none'; errBox.textContent = ''; }
            btn.innerHTML = '🔄 Reenviar E-mail';
            dispatchOperationalToast(res.data.notification || { level: 'success', title: 'Cliente notificado por e-mail', message: res.data.message || 'E-mail enviado com sucesso!' }, true);
        } else {
            var errMsg = (res.data && (res.data.error || res.data.message)) || 'Falha ao enviar e-mail via SMTP.';
            if (badge) {
                badge.style.background = 'rgba(239,68,68,0.16)';
                badge.style.borderColor = 'rgba(239,68,68,0.45)';
                badge.style.color = '#fca5a5';
                badge.textContent = '❌ Falhou';
            }
            if (errBox) {
                errBox.style.display = 'block';
                errBox.textContent = '⚠️ ' + errMsg;
            }
            btn.innerHTML = '📧 Tentar Novamente';
            dispatchOperationalToast((res.data && res.data.notification) || { level: 'error', title: 'Falha no envio do e-mail', message: errMsg }, false);
        }
    })
    .catch(function(err) {
        btn.innerHTML = origHtml;
        dispatchOperationalToast({
            level: 'error',
            title: 'Falha de conexão',
            message: 'Não foi possível acionar o disparo de e-mail.',
            technical: err && err.message ? err.message : 'network_error'
        }, false);
    })
    .finally(function() {
        btn.disabled = false;
    });
}
</script>
