<?php
/**
 * View Administrativa: Gestão de Pedidos, Barra Regressiva de SLA e Intermediação com Fornecedores
 *
 * @var array<int, array<string, mixed>> $orders
 * @var string $csrfToken
 * @var string $baseUrl
 * @var string|null $flashType
 * @var string|null $flashMsg
 * @var string $status
 * @var string $search
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$totalOrders = count($orders);
$okDeliveredCount = 0;
$delayedCount = 0;
$disputeCount = 0;
$registeredCount = 0;

foreach ($orders as $ordItem) {
    $st = $ordItem['sla']['state'] ?? '';
    if ($st === 'ok_delivered') {
        $okDeliveredCount++;
    } elseif ($st === 'delayed_awaiting_customer') {
        $delayedCount++;
    } elseif ($st === 'complaint_open') {
        $disputeCount++;
    }
    if (!empty($ordItem['is_registered_customer'])) {
        $registeredCount++;
    }
}
?>
<div class="domain-drop-orders" style="max-width: 1460px; margin: 0 auto;">

    <!-- Top Header & Breadcrumbs -->
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 22px; flex-wrap: wrap; gap: 15px;">
        <div>
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
                <a href="<?= $e($baseUrl) ?>/admin/dropship" style="color: var(--text-muted, #94a3b8); text-decoration: none; font-size: 13px; display: inline-flex; align-items: center; gap: 4px;">
                    <i class="fas fa-satellite-dish"></i> DomainDrop
                </a>
                <span style="color: var(--text-muted, #94a3b8); font-size: 12px;">/</span>
                <span style="color: #ff4747; font-size: 13px; font-weight: 600;">Pedidos, SLA &amp; Mediação</span>
            </div>
            <h1 style="margin: 0; font-size: 26px; font-weight: 700; color: #fff; display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-shipping-fast" style="color: #ff4747;"></i>
                Pedidos Dropshipping, Prazo Regressivo &amp; Intermediação
            </h1>
            <p style="margin: 6px 0 0 0; color: var(--text-muted, #94a3b8); font-size: 13px;">
                Barra regressiva de entrega por cliente cadastrado (7 dias Brasil / 25 dias China), checagem de entrega via SDK e botão único de intermediação multilíngue (PT-BR / zh-CN).
            </p>
        </div>

        <div style="display: flex; gap: 10px;">
            <a href="<?= $e($baseUrl) ?>/admin/dropship" class="btn" style="background: rgba(255,255,255,0.06); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;">
                <i class="fas fa-boxes"></i> Ver Catálogo
            </a>
        </div>
    </div>

    <!-- KPI Cards -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; margin-bottom: 18px;">
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 14px 16px;">
            <div style="font-size: 11px; color: #94a3b8; text-transform: uppercase; font-weight: 700;">Total / Cadastrados</div>
            <div style="font-size: 22px; font-weight: 800; color: #fff; margin-top: 4px;"><?= $totalOrders ?> <span style="font-size: 13px; color: #F0D060;">(<?= $registeredCount ?> cad.)</span></div>
        </div>
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid rgba(16,185,129,0.28); border-radius: 8px; padding: 14px 16px;">
            <div style="font-size: 11px; color: #6ee7b7; text-transform: uppercase; font-weight: 700;">Tudo Ok! Entregues</div>
            <div style="font-size: 22px; font-weight: 800; color: #10b981; margin-top: 4px;"><?= $okDeliveredCount ?></div>
        </div>
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid rgba(245,158,11,0.28); border-radius: 8px; padding: 14px 16px;">
            <div style="font-size: 11px; color: #fcd34d; text-transform: uppercase; font-weight: 700;">Atraso (Aguardando Cliente)</div>
            <div style="font-size: 22px; font-weight: 800; color: #f59e0b; margin-top: 4px;"><?= $delayedCount ?></div>
        </div>
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid rgba(239,68,68,0.35); border-radius: 8px; padding: 14px 16px;">
            <div style="font-size: 11px; color: #fca5a5; text-transform: uppercase; font-weight: 700;">Com Reclamação Aberta</div>
            <div style="font-size: 22px; font-weight: 800; color: #ef4444; margin-top: 4px;"><?= $disputeCount ?></div>
        </div>
    </div>

    <!-- Flash Alerts -->
    <?php if (!empty($flashMsg) && $flashType === 'error'): ?>
        <div style="background: rgba(220,50,50,0.15); border: 1px solid #dc3232; color: #ff8080; padding: 14px 18px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-exclamation-circle" style="font-size: 18px;"></i> <?= $e($flashMsg) ?>
        </div>
    <?php elseif (!empty($flashMsg) && $flashType === 'success'): ?>
        <div style="background: rgba(40,167,69,0.15); border: 1px solid #28a745; color: #5cd67d; padding: 14px 18px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-check-circle" style="font-size: 18px;"></i> <?= $e($flashMsg) ?>
        </div>
    <?php endif; ?>

    <!-- Filter Bar -->
    <div style="background: var(--bg-panel, #1d2327); border: 1px solid var(--border, rgba(255,255,255,0.1)); border-radius: 8px; padding: 16px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <form action="<?= $e($baseUrl) ?>/admin/dropship/orders" method="GET" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap; flex: 1;">
            <div style="position: relative; min-width: 260px; flex: 1;">
                <i class="fas fa-search" style="position: absolute; left: 12px; top: 11px; color: var(--text-muted, #94a3b8); font-size: 13px;"></i>
                <input type="text" name="q" value="<?= $e($search ?? '') ?>" placeholder="Buscar por referência, cliente, e-mail ou rastreio..." style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 12px 8px 34px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
            </div>

            <select name="status" onchange="this.form.submit()" style="background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px;">
                <option value="">Todos os Status</option>
                <option value="pending" <?= (($status ?? '') === 'pending') ? 'selected' : '' ?>>Pendente</option>
                <option value="paid" <?= (($status ?? '') === 'paid') ? 'selected' : '' ?>>Pago (Aguardando Despacho)</option>
                <option value="dispatching" <?= (($status ?? '') === 'dispatching') ? 'selected' : '' ?>>Enviando ao AliExpress...</option>
                <option value="dispatch_unknown" <?= (($status ?? '') === 'dispatch_unknown') ? 'selected' : '' ?>>⚠️ Conferir no AliExpress</option>
                <option value="shipped" <?= (($status ?? '') === 'shipped') ? 'selected' : '' ?>>Enviado / Com Rastreio</option>
                <option value="delivered" <?= (($status ?? '') === 'delivered') ? 'selected' : '' ?>>Entregue</option>
                <option value="refunded" <?= (($status ?? '') === 'refunded') ? 'selected' : '' ?>>Reembolsado</option>
                <option value="cancelled" <?= (($status ?? '') === 'cancelled') ? 'selected' : '' ?>>Cancelado</option>
            </select>

            <button type="submit" style="background: rgba(255,255,255,0.06); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 14px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">
                Filtrar
            </button>
            <?php if (!empty($search) || !empty($status)): ?>
                <a href="<?= $e($baseUrl) ?>/admin/dropship/orders" style="color: var(--text-muted, #94a3b8); font-size: 12px; text-decoration: none;">Limpar</a>
            <?php endif; ?>
        </form>

        <div style="font-size: 13px; color: var(--text-muted, #94a3b8);">
            Total de Pedidos: <strong style="color: #fff;"><?= $totalOrders ?></strong>
        </div>
    </div>

    <!-- Orders Table -->
    <?php if (empty($orders)): ?>
        <div style="background: var(--bg-panel, #1d2327); border: 1px dashed var(--border, rgba(255,255,255,0.15)); border-radius: 8px; padding: 60px 20px; text-align: center;">
            <i class="fas fa-inbox" style="font-size: 48px; color: var(--text-muted, #94a3b8); margin-bottom: 16px;"></i>
            <h3 style="margin: 0 0 8px 0; color: #fff; font-size: 18px;">Nenhum pedido de dropshipping recebido</h3>
            <p style="margin: 0 0 20px 0; color: var(--text-muted, #94a3b8); font-size: 13px; max-width: 480px; margin-left: auto; margin-right: auto;">
                Assim que um cliente comprar um produto na sua vitrine via DomainCommerce, o pedido aparecerá aqui com barra regressiva de SLA e acompanhamento pós-venda.
            </p>
        </div>
    <?php else: ?>
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid var(--border, rgba(255,255,255,0.1)); border-radius: 8px; overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 13px; color: #cbd5e1;">
                <thead>
                    <tr style="border-bottom: 1px solid rgba(255,255,255,0.08); background: rgba(0,0,0,0.2);">
                        <th style="padding: 14px 16px; font-weight: 600; color: #fff;">Referência</th>
                        <th style="padding: 14px 16px; font-weight: 600; color: #fff;">Cliente</th>
                        <th style="padding: 14px 16px; font-weight: 600; color: #fff; min-width: 310px;">Prazo Regressivo &amp; Pós-Venda</th>
                        <th style="padding: 14px 16px; font-weight: 600; color: #fff;">Status / Rastreio</th>
                        <th style="padding: 14px 16px; font-weight: 600; color: #fff; text-align: right;">Ações de Envio</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $o): ?>
                        <?php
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
                            'warning' => '#f59e0b',
                            'amber'   => '#f59e0b',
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

                        $formattedFullAddress = trim(
                            ($shipAddr['street'] ?? ($shipAddr['raw'] ?? ''))
                            . (!empty($shipAddr['number']) ? ', Nº ' . $shipAddr['number'] : '')
                            . (!empty($shipAddr['complement']) ? ' (' . $shipAddr['complement'] . ')' : '')
                            . (!empty($shipAddr['neighborhood']) ? ' - Bairro ' . $shipAddr['neighborhood'] : '')
                            . (!empty($shipAddr['city']) ? ', ' . $shipAddr['city'] : '')
                            . (!empty($shipAddr['state']) ? ' - ' . $shipAddr['state'] : '')
                            . (!empty($shipAddr['zip']) ? ' | CEP: ' . $shipAddr['zip'] : '')
                        );

                        $clipText = (string)($shipAddr['formatted_clipboard'] ?? '');
                        if ($clipText === '') {
                            $clipText = "=== DADOS PARA PEDIDO MANUAL NO ALIEXPRESS ===\n"
                                . "REFERÊNCIA: " . ($o['order_ref'] ?? '') . "\n"
                                . "PRODUTO: " . ($o['product_title'] ?? '') . "\n"
                                . "LINK ALIEXPRESS: " . $suppUrl . "\n"
                                . ($colorVal !== '' ? "COR: {$colorVal}\n" : "")
                                . ($sizeVal !== '' ? "TAMANHO: {$sizeVal}\n" : "")
                                . "QUANTIDADE: {$qtyVal}\n\n"
                                . "--- ENDEREÇO DE ENTREGA NO BRASIL ---\n"
                                . "DESTINATÁRIO: " . ($o['customer_name'] ?? '') . "\n"
                                . "CPF: " . ($o['customer_document'] ?? ($shipAddr['cpf'] ?? '')) . "\n"
                                . "TELEFONE: " . ($shipAddr['phone'] ?? '') . "\n"
                                . "ENDEREÇO: " . ($shipAddr['street'] ?? ($shipAddr['raw'] ?? '')) . ", Nº " . ($shipAddr['number'] ?? '') . (!empty($shipAddr['complement']) ? ' (' . $shipAddr['complement'] . ')' : '') . "\n"
                                . "BAIRRO: " . ($shipAddr['neighborhood'] ?? '') . "\n"
                                . "CIDADE: " . ($shipAddr['city'] ?? '') . " - " . ($shipAddr['state'] ?? '') . "\n"
                                . "CEP: " . ($shipAddr['zip'] ?? '');
                        }
                        ?>
                        <tr style="border-bottom: 1px solid rgba(255,255,255,0.06); vertical-align: top;">
                            <td style="padding: 14px 16px; font-family: monospace; font-weight: 600; color: #fff; min-width: 250px;">
                                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                                    <span><?= $e($o['order_ref'] ?? '') ?></span>
                                    <span style="font-size: 10.5px; padding: 1px 6px; border-radius: 4px; background: rgba(255,255,255,0.08); color: #cbd5e1; font-weight: 500; font-family: sans-serif;">
                                        ID #<?= (int)($o['id'] ?? 0) ?>
                                    </span>
                                </div>
                                <div style="font-size: 11px; color: var(--text-muted, #94a3b8); font-family: sans-serif; margin-top: 2px;">
                                    <?= $e($o['created_at'] ?? '') ?>
                                </div>
                                <div style="font-weight: 700; color: #5cd67d; font-size: 13px; margin-top: 4px;">
                                    R$ <?= number_format((float)($o['total_paid_brl'] ?? 0.0), 2, ',', '.') ?>
                                </div>

                                <!-- Detalhes do Produto, Variações e Fornecedor -->
                                <div style="margin-top: 10px; padding: 10px; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.08); border-radius: 6px; font-family: sans-serif;">
                                    <div style="font-size: 12px; font-weight: 700; color: #fff; line-height: 1.35; margin-bottom: 6px;">
                                        📦 <?= $e($o['product_title'] ?? 'Produto Dropshipping') ?>
                                    </div>
                                    <div style="display: flex; gap: 4px; flex-wrap: wrap; margin-bottom: 8px;">
                                        <?php if ($colorVal !== ''): ?>
                                            <span style="background: rgba(168,85,247,0.18); border: 1px solid rgba(168,85,247,0.45); color: #e9d5ff; padding: 2px 6px; border-radius: 4px; font-size: 10.5px; font-weight: 700;">
                                                🎨 Cor: <?= $e($colorVal) ?>
                                            </span>
                                        <?php endif; ?>
                                        <?php if ($sizeVal !== ''): ?>
                                            <span style="background: rgba(250,204,21,0.18); border: 1px solid rgba(250,204,21,0.45); color: #facc15; padding: 2px 6px; border-radius: 4px; font-size: 10.5px; font-weight: 700;">
                                                📏 Tam: <?= $e($sizeVal) ?>
                                            </span>
                                        <?php endif; ?>
                                        <span style="background: rgba(69,243,255,0.15); border: 1px solid rgba(69,243,255,0.4); color: #45f3ff; padding: 2px 6px; border-radius: 4px; font-size: 10.5px; font-weight: 700;">
                                            Qtd: <?= $qtyVal ?>
                                        </span>
                                    </div>

                                    <!-- Botão de Contingência Manual 1-Clique no AliExpress -->
                                    <?php if ($suppUrl !== ''): ?>
                                        <a href="<?= $e($suppUrl) ?>" target="_blank" rel="noopener noreferrer" style="width: 100%; box-sizing: border-box; background: linear-gradient(135deg, #ef4444, #dc2626); color: #fff; text-decoration: none; padding: 5px 8px; border-radius: 5px; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; gap: 5px; box-shadow: 0 2px 8px rgba(239, 68, 68, 0.35); margin-bottom: 6px;" title="Abrir produto no AliExpress para compra manual imediata em caso de falha na API">
                                            <i class="fas fa-shopping-cart"></i> 🛒 Comprar no AliExpress (1-Clique) ↗
                                        </a>
                                    <?php endif; ?>

                                    <!-- Botão Copiar Dossiê Cópia Carbono -->
                                    <button type="button" data-dossier="<?= $e($clipText) ?>" onclick="copyDossierClipboard(this, this.getAttribute('data-dossier') || '')" style="width: 100%; background: rgba(240, 208, 96, 0.14); border: 1px solid rgba(240, 208, 96, 0.4); color: #F0D060; padding: 5px 8px; border-radius: 5px; font-size: 11px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 5px;">
                                        <i class="fas fa-copy"></i> 📋 Copiar Dossiê de Expedição
                                    </button>
                                </div>
                            </td>

                            <td style="padding: 14px 16px; min-width: 250px;">
                                <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                    <span style="font-weight: 700; color: #fff; font-size: 13.5px;"><?= $e($o['customer_name'] ?? 'Cliente') ?></span>
                                    <?php if (!empty($o['is_registered_customer'])): ?>
                                        <span style="font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 99px; background: rgba(16,185,129,0.15); color: #6ee7b7; border: 1px solid rgba(16,185,129,0.35);">Cadastrado</span>
                                    <?php else: ?>
                                        <span style="font-size: 10px; padding: 2px 6px; border-radius: 99px; background: rgba(255,255,255,0.06); color: #94a3b8;">Avulso</span>
                                    <?php endif; ?>
                                </div>
                                <div style="font-size: 12px; color: var(--text-muted, #94a3b8); margin-top: 2px;"><?= $e($o['customer_email'] ?? '') ?></div>
                                <?php if (!empty($o['customer_document'])): ?>
                                    <div style="font-size: 11px; color: #cbd5e1; margin-top: 2px;">
                                        CPF: <strong style="color: #fff;"><?= $e($o['customer_document']) ?></strong>
                                    </div>
                                <?php endif; ?>
                                <?php
                                $orderBirthRaw = trim((string)($shipAddr['birth_date'] ?? ($shipAddr['birthday'] ?? '')));
                                $orderBirthFormatted = $orderBirthRaw;
                                if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $orderBirthRaw, $obm) === 1) {
                                    $orderBirthFormatted = "{$obm[3]}/{$obm[2]}/{$obm[1]}";
                                }
                                ?>
                                <?php if ($orderBirthFormatted !== ''): ?>
                                    <div style="font-size: 11px; color: #cbd5e1; margin-top: 2px;">
                                        Nascimento: <strong style="color: #fde68a;"><?= $e($orderBirthFormatted) ?></strong>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($shipAddr['phone'])): ?>
                                    <div style="font-size: 11px; color: #cbd5e1; margin-top: 2px;">
                                        Tel/WhatsApp: <strong style="color: #45f3ff;"><?= $e($shipAddr['phone']) ?></strong>
                                    </div>
                                <?php endif; ?>

                                <!-- Endereço Formatado de Entrega -->
                                <?php if ($formattedFullAddress !== ''): ?>
                                    <div style="margin-top: 8px; padding: 8px; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 6px; font-size: 11.5px; color: #cbd5e1; line-height: 1.4;">
                                        <div style="font-weight: 700; color: #34d399; font-size: 11px; margin-bottom: 2px;">📍 Endereço de Entrega:</div>
                                        <?= $e($formattedFullAddress) ?>
                                    </div>
                                <?php endif; ?>

                                <div style="font-size: 11px; margin-top: 8px; color: #cbd5e1; display: flex; align-items: center; gap: 4px;">
                                    Fornecedor: <strong><?= $slaOrigin === 'BR' ? (\DomainSystem\Plugins\domain_drop\Helpers\FlagHelper::br(14, 10) . ' ' . $e($o['seller_name'] ?: 'Distribuidor BR (7d)')) : (\DomainSystem\Plugins\domain_drop\Helpers\FlagHelper::cn(14, 10) . ' ' . $e($o['seller_name'] ?: 'Fornecedor China') . ' (' . (int)($sla['expected_days'] ?? 25) . 'd)') ?></strong>
                                </div>

                                <?php
                                $recipientModalPayload = json_encode([
                                    'id'           => (int)($o['id'] ?? 0),
                                    'order_ref'    => (string)($o['order_ref'] ?? ''),
                                    'name'         => (string)($o['customer_name'] ?? ''),
                                    'cpf'          => (string)($o['customer_document'] ?? ($shipAddr['cpf'] ?? '')),
                                    'birth_date'   => (string)($shipAddr['birth_date'] ?? ''),
                                    'phone'        => (string)($shipAddr['phone'] ?? ''),
                                    'street'       => (string)($shipAddr['street'] ?? ''),
                                    'number'       => (string)($shipAddr['number'] ?? ''),
                                    'complement'   => (string)($shipAddr['complement'] ?? ''),
                                    'neighborhood' => (string)($shipAddr['neighborhood'] ?? ''),
                                    'city'         => (string)($shipAddr['city'] ?? ''),
                                    'state'        => (string)($shipAddr['state'] ?? ''),
                                    'zip'          => (string)($shipAddr['zip'] ?? ''),
                                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
                                ?>
                                <button type="button"
                                        data-recipient="<?= $e($recipientModalPayload) ?>"
                                        onclick="openEditRecipientModal(this)"
                                        style="margin-top: 8px; background: rgba(59,130,246,0.14); border: 1px solid rgba(59,130,246,0.4); color: #93c5fd; padding: 5px 10px; border-radius: 5px; font-size: 11px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px;">
                                    ✏️ Editar Nome / CPF / Endereço
                                </button>
                            </td>

                            <td style="padding: 14px 16px;">
                                <!-- Barra Regressiva de Entrega -->
                                <div style="background: rgba(0,0,0,0.28); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 10px 12px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; font-size: 11.5px; margin-bottom: 6px;">
                                        <strong style="color: <?= $barColor ?>;">
                                            <?php if ($slaState === 'ok_delivered'): ?>
                                                ✅ <?= $e($sla['label'] ?? '') ?>
                                            <?php elseif ($slaState === 'delayed_awaiting_customer'): ?>
                                                ⏳ <?= $e($sla['label'] ?? '') ?>
                                            <?php elseif ($slaState === 'complaint_open'): ?>
                                                🚨 <?= $e($sla['label'] ?? '') ?>
                                            <?php else: ?>
                                                🚚 <?= $e($sla['label'] ?? '') ?>
                                            <?php endif; ?>
                                        </strong>
                                        <span style="color: #94a3b8; font-family: monospace;"><?= (int)($sla['percent_remaining'] ?? 0) ?>%</span>
                                    </div>

                                    <div style="width: 100%; height: 9px; background: rgba(255,255,255,0.09); border-radius: 99px; overflow: hidden;">
                                        <div style="width: <?= (int)($sla['bar_percent'] ?? 0) ?>%; height: 100%; background: <?= $barColor ?>; transition: width 0.3s ease;"></div>
                                    </div>

                                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-top: 8px; font-size: 11px; color: #94a3b8;">
                                        <span>Decorridos: <?= (int)($sla['days_elapsed'] ?? 0) ?>d / <?= (int)($sla['expected_days'] ?? 7) ?>d</span>
                                        <?php if (!empty($o['tracking_code'])): ?>
                                            <form action="<?= $e($baseUrl) ?>/admin/dropship/orders/<?= (int)($o['id'] ?? 0) ?>/check-sdk" method="POST" style="margin: 0;">
                                                <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                                                <input type="hidden" name="order_ref" value="<?= $e($o['order_ref'] ?? '') ?>">
                                                <button type="submit" style="background: rgba(59,130,246,0.14); border: 1px solid rgba(59,130,246,0.38); color: #93c5fd; padding: 3px 8px; border-radius: 5px; font-size: 10.5px; font-weight: 700; cursor: pointer;">
                                                    🔄 Sincronizar SDK
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Bloco de Reclamação do Cliente + Botão Único de Intermediação -->
                                <?php if (is_array($latestDispute)): ?>
                                    <?php
                                    $dispSellerOrigin = strtoupper((string)($latestDispute['seller_origin'] ?: $slaOrigin));
                                    $isChineseSeller = $dispSellerOrigin !== 'BR';
                                    $isSent = ($latestDispute['mediation_status'] ?? 'open') === 'sent';
                                    ?>
                                    <div style="margin-top: 10px; padding: 10px 12px; background: rgba(239,68,68,0.09); border: 1px solid rgba(239,68,68,0.35); border-radius: 8px;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px; font-size: 11px; margin-bottom: 4px;">
                                            <strong style="color: #fca5a5;">Motivo: <?= $e($latestDispute['reason'] ?? '') ?></strong>
                                            <span style="color: <?= $isSent ? '#6ee7b7' : '#fcd34d' ?>; font-weight: 700;">
                                                <?= $isSent ? '✅ Mediação Enviada' : '⚠️ Pendente' ?>
                                            </span>
                                        </div>
                                        <div style="font-size: 12px; color: #e2e8f0; line-height: 1.45; margin-bottom: 8px;">
                                            <?= nl2br($e($latestDispute['description'] ?? '')) ?>
                                        </div>

                                        <?php if (!empty($latestDispute['attachments'])): ?>
                                            <div style="display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 8px;">
                                                <?php foreach ($latestDispute['attachments'] as $att): ?>
                                                    <a href="<?= $e($baseUrl) ?>/dropship/disputes/attachment/<?= (int)($latestDispute['id'] ?? 0) ?>/<?= $e(rawurlencode((string)($att['filename'] ?? ''))) ?>" target="_blank" style="font-size: 11px; color: #93c5fd; background: rgba(59,130,246,0.16); border: 1px solid rgba(59,130,246,0.35); padding: 3px 8px; border-radius: 5px; text-decoration: none;">
                                                        📎 <?= $e($att['original_name'] ?? $att['filename'] ?? 'Anexo') ?>
                                                    </a>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>

                                        <!-- Botão Único de Intermediação -->
                                        <form action="<?= $e($baseUrl) ?>/admin/dropship/orders/<?= (int)($o['id'] ?? 0) ?>/mediate" method="POST" style="margin: 0;">
                                            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="order_ref" value="<?= $e($o['order_ref'] ?? '') ?>">
                                            <input type="hidden" name="dispute_id" value="<?= (int)($latestDispute['id'] ?? 0) ?>">
                                            <input type="hidden" name="seller_origin" value="<?= $e($dispSellerOrigin) ?>">

                                            <button type="submit" style="width: 100%; padding: 9px 12px; border: none; border-radius: 6px; background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); color: #0b0f17 !important; font-size: 12px; font-weight: 800; cursor: pointer; display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 5px; text-align: center; line-height: 1.35;">
                                                <span style="color: #0b0f17 !important; font-weight: 800;">🤝 <?= $isSent ? 'Reenviar Intermediação ao Fornecedor' : 'Enviar Intermediação ao Fornecedor' ?></span>
                                                <span style="color: #0b0f17 !important; font-weight: 700;">(<?= $isChineseSeller ? (\DomainSystem\Plugins\domain_drop\Helpers\FlagHelper::cn(14, 10) . ' Traduzir p/ Chinês zh-CN') : (\DomainSystem\Plugins\domain_drop\Helpers\FlagHelper::br(14, 10) . ' Manter em Português') ?>)</span>
                                            </button>
                                        </form>

                                        <?php if (!empty($latestDispute['translated_message'])): ?>
                                            <details style="margin-top: 8px;">
                                                <summary style="cursor: pointer; font-size: 11px; color: #F0D060; font-weight: 700;">Ver mensagem gerada (<?= $e($latestDispute['seller_language'] ?? '') ?>)</summary>
                                                <pre style="margin: 6px 0 0 0; padding: 8px; background: rgba(0,0,0,0.45); border-radius: 6px; color: #e2e8f0; font-size: 11px; white-space: pre-wrap; max-height: 180px; overflow-y: auto;"><?= $e($latestDispute['translated_message']) ?></pre>
                                            </details>
                                        <?php endif; ?>

                                        <!-- Painel 2 Pernas: Perna 1 (Cliente <-> Loja) + Perna 2 (Loja <-> Fornecedor) -->
                                        <?php
                                        $leg1St = (string)($latestDispute['customer_leg_status'] ?? 'pending');
                                        $leg2St = (string)($latestDispute['supplier_leg_status'] ?? 'pending');
                                        $leg1Refund = $latestDispute['customer_refund_brl'] ?? null;
                                        $leg2Recov = $latestDispute['supplier_recovery_brl'] ?? null;
                                        $orderPaidVal = (float)($o['total_paid_brl'] ?? 0.0);
                                        $netDelta = ($leg2Recov !== null ? (float)$leg2Recov : 0.0) - ($leg1Refund !== null ? (float)$leg1Refund : 0.0);
                                        ?>
                                        <details style="margin-top: 8px; background: rgba(0,0,0,0.32); border: 1px solid rgba(69,243,255,0.28); border-radius: 6px; padding: 8px 10px;">
                                            <summary style="cursor: pointer; font-size: 11px; color: #45f3ff; font-weight: 700;">
                                                ⚖️ Controle 2 Pernas — P1: <?= $e($leg1St) ?> | P2: <?= $e($leg2St) ?>
                                            </summary>
                                            <form action="<?= $e($baseUrl) ?>/admin/dropship/disputes/<?= (int)($latestDispute['id'] ?? 0) ?>/legs" method="POST" style="margin-top: 8px; display: flex; flex-direction: column; gap: 7px;">
                                                <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                                                <div style="display: grid; grid-template-columns: 1fr 90px; gap: 6px;">
                                                    <select name="customer_leg_status" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 5px; border-radius: 4px; font-size: 11px;">
                                                        <option value="pending" <?= $leg1St === 'pending' ? 'selected' : '' ?>>Perna 1 (Cliente): Pendente</option>
                                                        <option value="refunded" <?= $leg1St === 'refunded' ? 'selected' : '' ?>>Perna 1: Reembolsado Total</option>
                                                        <option value="partial_refunded" <?= $leg1St === 'partial_refunded' ? 'selected' : '' ?>>Perna 1: Reembolso Parcial</option>
                                                        <option value="replaced" <?= $leg1St === 'replaced' ? 'selected' : '' ?>>Perna 1: Reenvio Autorizado</option>
                                                        <option value="rejected" <?= $leg1St === 'rejected' ? 'selected' : '' ?>>Perna 1: Negado</option>
                                                    </select>
                                                    <input type="number" step="0.01" min="0" name="customer_refund_brl" value="<?= $leg1Refund !== null ? $e(number_format((float)$leg1Refund, 2, '.', '')) : '' ?>" placeholder="R$ <?= number_format($orderPaidVal, 2, '.', '') ?>" title="Valor estornado ao cliente (R$)" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fca5a5; padding: 5px; border-radius: 4px; font-size: 11px;">
                                                </div>
                                                <div style="display: grid; grid-template-columns: 1fr 90px; gap: 6px;">
                                                    <select name="supplier_leg_status" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 5px; border-radius: 4px; font-size: 11px;">
                                                        <option value="pending" <?= $leg2St === 'pending' ? 'selected' : '' ?>>Perna 2 (Fornecedor): Pendente</option>
                                                        <option value="opened_aliexpress" <?= $leg2St === 'opened_aliexpress' ? 'selected' : '' ?>>Perna 2: Disputa Aberta AliExpress</option>
                                                        <option value="recovered" <?= $leg2St === 'recovered' ? 'selected' : '' ?>>Perna 2: Valor Recuperado</option>
                                                        <option value="not_applicable" <?= $leg2St === 'not_applicable' ? 'selected' : '' ?>>Perna 2: Não Aplicável (Estoque BR)</option>
                                                        <option value="rejected" <?= $leg2St === 'rejected' ? 'selected' : '' ?>>Perna 2: Negado pelo Fornecedor</option>
                                                    </select>
                                                    <input type="number" step="0.01" min="0" name="supplier_recovery_brl" value="<?= $leg2Recov !== null ? $e(number_format((float)$leg2Recov, 2, '.', '')) : '' ?>" placeholder="R$ 0.00" title="Valor recuperado do fornecedor (R$)" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #6ee7b7; padding: 5px; border-radius: 4px; font-size: 11px;">
                                                </div>
                                                <textarea name="resolution_notes" rows="2" placeholder="Resposta visível ao cliente na página da disputa..." style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 5px 7px; border-radius: 4px; font-size: 11px; resize: vertical;"><?= $e($latestDispute['resolution_notes'] ?? '') ?></textarea>
                                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px;">
                                                    <span style="font-size: 10.5px; color: #94a3b8;">
                                                        Fluxo Disputa: <strong style="color: <?= $netDelta >= 0 ? '#6ee7b7' : '#fbbf24' ?>;">R$ <?= number_format($netDelta, 2, ',', '.') ?></strong>
                                                    </span>
                                                    <button type="submit" style="padding: 5px 10px; border: none; border-radius: 5px; background: #00d284; color: #052e16; font-size: 11px; font-weight: 800; cursor: pointer;">
                                                        💾 Salvar 2 Pernas
                                                    </button>
                                                </div>
                                            </form>

                                            <?php if (!in_array($leg1St, ['refunded'], true)): ?>
                                                <form action="<?= $e($baseUrl) ?>/admin/dropship/disputes/<?= (int)($latestDispute['id'] ?? 0) ?>/refund-mercadopago" method="POST"
                                                      onsubmit="return confirm('Confirmar estorno REAL no Mercado Pago para o pedido <?= $e($o['order_ref'] ?? '') ?>? (Deixe o valor em branco para estorno TOTAL de R$ <?= number_format($orderPaidVal, 2, ',', '.') ?>)');"
                                                      style="margin-top: 8px; padding-top: 8px; border-top: 1px dashed rgba(239,68,68,0.35); display: grid; grid-template-columns: 95px 1fr; gap: 6px; align-items: center;">
                                                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                                                    <input type="hidden" name="order_ref" value="<?= $e($o['order_ref'] ?? '') ?>">
                                                    <input type="number" step="0.01" min="0.01" max="<?= number_format($orderPaidVal, 2, '.', '') ?>" name="refund_amount_brl"
                                                           placeholder="Total (<?= number_format($orderPaidVal, 2, '.', '') ?>)"
                                                           title="Deixe em branco para estorno TOTAL ou digite o valor parcial em R$"
                                                           style="background: #090d14; border: 1px solid rgba(239,68,68,0.45); color: #fca5a5; padding: 5px; border-radius: 4px; font-size: 11px;">
                                                    <button type="submit" style="padding: 6px 10px; border: none; border-radius: 5px; background: linear-gradient(135deg, #ef4444, #dc2626); color: #fff; font-size: 11px; font-weight: 800; cursor: pointer;">
                                                        💸 Estornar no Mercado Pago (1-Clique)
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </details>

                                        <!-- Logística Reversa / RMA (Devolução Física) -->
                                        <?php
                                        $rma = is_array($latestDispute['rma'] ?? null) ? $latestDispute['rma'] : null;
                                        $rmaSt = (string)($rma['status'] ?? 'requested');
                                        $rmaCodeLabel = $rma !== null ? (string)($rma['rma_code'] ?? 'RMA') . ' • ' . $rmaSt : 'Abrir RMA';
                                        ?>
                                        <details style="margin-top: 8px; background: rgba(0,0,0,0.32); border: 1px solid rgba(168,85,247,0.32); border-radius: 6px; padding: 8px 10px;">
                                            <summary style="cursor: pointer; font-size: 11px; color: #d8b4fe; font-weight: 700;">
                                                📦 Logística Reversa (RMA) — <?= $e($rmaCodeLabel) ?>
                                            </summary>
                                            <form action="<?= $e($baseUrl) ?>/admin/dropship/disputes/<?= (int)($latestDispute['id'] ?? 0) ?>/rma" method="POST" style="margin-top: 8px; display: flex; flex-direction: column; gap: 6px;">
                                                <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                                                <select name="rma_status" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 5px; border-radius: 4px; font-size: 11px;">
                                                    <option value="requested" <?= $rmaSt === 'requested' ? 'selected' : '' ?>>RMA: Solicitado</option>
                                                    <option value="authorized" <?= $rmaSt === 'authorized' ? 'selected' : '' ?>>RMA: Autorizado (Aguardando Postagem)</option>
                                                    <option value="in_transit" <?= $rmaSt === 'in_transit' ? 'selected' : '' ?>>RMA: Em Trânsito de Volta</option>
                                                    <option value="received" <?= $rmaSt === 'received' ? 'selected' : '' ?>>RMA: Recebido no Endereço</option>
                                                    <option value="inspected_approved" <?= $rmaSt === 'inspected_approved' ? 'selected' : '' ?>>RMA: Conferido &amp; Aprovado p/ Reembolso</option>
                                                    <option value="inspected_rejected" <?= $rmaSt === 'inspected_rejected' ? 'selected' : '' ?>>RMA: Conferido &amp; Rejeitado</option>
                                                    <option value="cancelled" <?= $rmaSt === 'cancelled' ? 'selected' : '' ?>>RMA: Cancelado</option>
                                                </select>
                                                <textarea name="return_address" rows="2" placeholder="Endereço de devolução (Brasil / Loja ou Fornecedor)..." style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 5px 7px; border-radius: 4px; font-size: 11px; resize: vertical;"><?= $e($rma['return_address'] ?? '') ?></textarea>
                                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 6px;">
                                                    <input type="text" name="return_carrier" value="<?= $e($rma['return_carrier'] ?? '') ?>" placeholder="Transportadora (ex.: Correios)" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 5px; border-radius: 4px; font-size: 11px;">
                                                    <input type="text" name="return_tracking" value="<?= $e($rma['return_tracking'] ?? '') ?>" placeholder="Rastreio Reverso (ex.: BR...)" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #45f3ff; padding: 5px; border-radius: 4px; font-size: 11px; font-family: monospace;">
                                                </div>
                                                <input type="url" name="label_url" value="<?= $e($rma['label_url'] ?? '') ?>" placeholder="URL da etiqueta/código de postagem (https://...)" style="background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 5px; border-radius: 4px; font-size: 11px;">
                                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 6px;">
                                                    <span style="font-size: 10.5px; color: #94a3b8;">
                                                        <?= !empty($rma['received_at']) ? 'Recebido em: ' . $e($rma['received_at']) : 'Separa devolução física da entrega original' ?>
                                                    </span>
                                                    <button type="submit" style="padding: 5px 10px; border: none; border-radius: 5px; background: #a855f7; color: #fff; font-size: 11px; font-weight: 800; cursor: pointer;">
                                                        📦 Salvar RMA
                                                    </button>
                                                </div>
                                            </form>
                                        </details>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td style="padding: 14px 16px;">
                                <span style="background: <?= $b['bg'] ?>; color: <?= $b['color'] ?>; padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: 600; display: inline-block; margin-bottom: 8px;">
                                    <?= $e($b['label']) ?>
                                </span>
                                <?php if (!empty($o['aliexpress_order_id'])): ?>
                                    <div style="font-size: 12px; color: #fff;">
                                        AliExpress: <code style="color: #ff6b6b;"><?= $e($o['aliexpress_order_id']) ?></code>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($o['tracking_code'])): ?>
                                    <div style="font-size: 12px; color: #45f3ff; margin-top: 3px; display: flex; align-items: center; gap: 4px;">
                                        <i class="fas fa-barcode"></i> <?= $e($o['tracking_code']) ?>
                                    </div>
                                <?php else: ?>
                                    <div style="font-size: 12px; color: var(--text-muted, #94a3b8); font-style: italic;">Aguardando rastreio</div>
                                <?php endif; ?>
                            </td>

                            <td style="padding: 14px 16px; text-align: right;">
                                <form action="<?= $e($baseUrl) ?>/admin/dropship/orders/<?= (int)($o['id'] ?? 0) ?>/fulfillment" method="POST" style="display: flex; flex-direction: column; gap: 6px; align-items: flex-end;">
                                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                                    <input type="hidden" name="order_ref" value="<?= $e($o['order_ref'] ?? '') ?>">

                                    <div style="display: flex; gap: 6px;">
                                        <input type="text" name="aliexpress_order_id" placeholder="ID Pedido AliExpress" value="<?= $e($o['aliexpress_order_id'] ?? '') ?>" style="width: 135px; background: rgba(0,0,0,0.3); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #45f3ff; padding: 6px 8px; border-radius: 4px; font-size: 11.5px; font-family: monospace;" title="ID do Pedido no AliExpress (habilita rastreio SDK)">
                                        <input type="text" name="tracking_code" placeholder="Cód. Rastreio" value="<?= $e($o['tracking_code'] ?? '') ?>" style="width: 115px; background: rgba(0,0,0,0.3); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 6px 8px; border-radius: 4px; font-size: 12px;">
                                        <select name="status" style="background: rgba(0,0,0,0.3); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 6px 8px; border-radius: 4px; font-size: 12px;">
                                            <option value="paid" <?= $ordStatus === 'paid' ? 'selected' : '' ?>>Pago</option>
                                            <option value="dispatching" <?= $ordStatus === 'dispatching' ? 'selected' : '' ?>>Enviando ao AliExpress...</option>
                                            <option value="dispatch_unknown" <?= $ordStatus === 'dispatch_unknown' ? 'selected' : '' ?>>⚠️ Conferir no AliExpress</option>
                                            <option value="shipped" <?= $ordStatus === 'shipped' ? 'selected' : '' ?>>Enviado</option>
                                            <option value="delivered" <?= $ordStatus === 'delivered' ? 'selected' : '' ?>>Entregue</option>
                                            <option value="refunded" <?= $ordStatus === 'refunded' ? 'selected' : '' ?>>Reembolsado</option>
                                            <option value="cancelled" <?= $ordStatus === 'cancelled' ? 'selected' : '' ?>>Cancelado</option>
                                        </select>
                                    </div>

                                    <div style="display: flex; gap: 6px; align-items: center;">
                                        <select name="seller_origin" title="Origem do Fornecedor" style="background: rgba(0,0,0,0.3); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 5px 6px; border-radius: 4px; font-size: 11.5px;">
                                            <option value="UNKNOWN" <?= !in_array($slaOrigin, ['BR', 'CN'], true) ? 'selected' : '' ?>>❓ A confirmar</option>
                                            <option value="BR" <?= $slaOrigin === 'BR' ? 'selected' : '' ?>>🇧🇷 Brasil (7d)</option>
                                            <option value="CN" <?= $slaOrigin === 'CN' ? 'selected' : '' ?>>🇨🇳 China (25d)</option>
                                        </select>
                                        <input type="number" name="expected_delivery_days" min="1" max="90" placeholder="SLA (d)" value="<?= !empty($o['expected_delivery_days']) ? (int)$o['expected_delivery_days'] : ($slaOrigin === 'BR' ? 7 : ($slaOrigin === 'CN' ? 25 : '')) ?>" style="width: 62px; background: rgba(0,0,0,0.3); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 5px 6px; border-radius: 4px; font-size: 11.5px;" title="Prazo esperado de entrega (dias)">
                                        <input type="email" name="seller_email" placeholder="E-mail fornecedor" value="<?= $e($o['seller_email'] ?? '') ?>" style="width: 130px; background: rgba(0,0,0,0.3); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 5px 8px; border-radius: 4px; font-size: 11.5px;">
                                        <button type="submit" style="background: rgba(69, 243, 255, 0.15); border: 1px solid rgba(69, 243, 255, 0.4); color: #45f3ff; padding: 6px 10px; border-radius: 4px; font-size: 12px; font-weight: 600; cursor: pointer;" title="Salvar Rastreio, ID AliExpress, Origem e Status">
                                            <i class="fas fa-save"></i>
                                        </button>
                                    </div>
                                </form>
                                <?php
                                    $aeDispatchMeta = is_array($dossier['aliexpress_dispatch'] ?? null) ? $dossier['aliexpress_dispatch'] : [];
                                    $aeSupplierStatus = (string)($aeDispatchMeta['supplier_status'] ?? '');
                                    $aePayUrl = trim((string)($aeDispatchMeta['aliexpress_pay_url'] ?? ''));
                                    if ($aePayUrl === '' && !empty($o['aliexpress_order_id'])) {
                                        $aePayUrl = 'https://www.aliexpress.com/p/order/detail.html?orderId=' . urlencode((string)$o['aliexpress_order_id']);
                                    }
                                ?>
                                <?php if (!empty($o['aliexpress_order_id']) && $aeSupplierStatus === 'supplier_payment_pending'): ?>
                                    <div style="margin-top: 6px; padding: 7px 10px; border-radius: 6px; background: rgba(245,158,11,0.14); border: 1px solid rgba(245,158,11,0.45); color: #fbbf24; font-size: 11px; display: flex; justify-content: flex-end; align-items: center; gap: 8px; flex-wrap: wrap;">
                                        <span>⚠️ <strong>Auto Pay Pendente</strong> (Pedido #<?= $e((string)$o['aliexpress_order_id']) ?> aguardando pagamento)</span>
                                        <a href="<?= $e($aePayUrl) ?>" target="_blank" rel="noopener noreferrer" style="background: rgba(245,158,11,0.25); border: 1px solid rgba(245,158,11,0.6); color: #fde68a; padding: 4px 10px; border-radius: 4px; font-size: 11px; font-weight: 700; text-decoration: none;">💳 Pagar no AliExpress ↗</a>
                                    </div>
                                <?php endif; ?>
                                <?php if ($ordStatus === 'dispatch_unknown'): ?>
                                    <div style="margin-top: 6px; padding: 8px 10px; border-radius: 6px; background: rgba(245,158,11,0.14); border: 1px solid rgba(245,158,11,0.45); color: #fbbf24; font-size: 11px; text-align: right;">
                                        <div style="margin-bottom: 6px;">⚠️ <strong>Falha incerta no envio (<code>dispatch_unknown</code>):</strong> confira no painel AliExpress antes de reenviar para evitar cobrança duplicada.</div>
                                        <form action="<?= $e($baseUrl) ?>/admin/dropship/orders/<?= (int)($o['id'] ?? 0) ?>/reconcile-aliexpress" method="POST" style="display: flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap; align-items: center;">
                                            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="order_ref" value="<?= $e($o['order_ref'] ?? '') ?>">
                                            <input type="text" name="aliexpress_order_id" placeholder="ID AliExpress (se criado)" style="width: 155px; background: rgba(0,0,0,0.35); border: 1px solid rgba(245,158,11,0.45); color: #fff; padding: 4px 7px; border-radius: 4px; font-size: 11px;">
                                            <button type="submit" style="background: rgba(16,185,129,0.2); border: 1px solid rgba(16,185,129,0.5); color: #6ee7b7; padding: 4px 9px; border-radius: 4px; font-size: 11px; font-weight: 700; cursor: pointer;">🔍 Vincular &amp; Validar</button>
                                            <button type="submit" name="confirm_not_created" value="1" onclick="return confirm('Você conferiu no painel do AliExpress e confirmou que este pedido NÃO foi criado lá?');" style="background: rgba(239,68,68,0.18); border: 1px solid rgba(239,68,68,0.45); color: #fca5a5; padding: 4px 9px; border-radius: 4px; font-size: 11px; font-weight: 700; cursor: pointer;">🔓 Não foi criado (Liberar)</button>
                                        </form>
                                    </div>
                                <?php elseif ($isOwnOrder): ?>
                                    <div style="margin-top: 6px; padding: 6px 10px; border-radius: 5px; background: rgba(16,185,129,0.14); border: 1px solid rgba(16,185,129,0.45); color: #6ee7b7; font-size: 11px; font-weight: 700; text-align: right;">
                                        📦 Estoque Próprio (Envio Nacional — Correios / Transportadora)
                                    </div>
                                <?php elseif ($ordStatus === 'paid' && empty($o['aliexpress_order_id']) && !empty($o['aliexpress_product_id'])): ?>
                                    <form action="<?= $e($baseUrl) ?>/admin/dropship/orders/<?= (int)($o['id'] ?? 0) ?>/dispatch-aliexpress" method="POST" style="margin-top: 6px; display: flex; justify-content: flex-end; align-items: center; gap: 8px; flex-wrap: wrap;" data-order-ref="<?= $e($o['order_ref'] ?? '') ?>" data-product-title="<?= $e($o['product_title'] ?? 'Produto') ?>" data-qty="<?= (int)($o['quantity'] ?? 1) ?>" onsubmit="return confirmAliExpressAutoPay(event, this);">
                                        <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                                        <input type="hidden" name="order_ref" value="<?= $e($o['order_ref'] ?? '') ?>">
                                        <label style="display: inline-flex; align-items: center; gap: 4px; font-size: 11px; color: #cbd5e1; cursor: pointer; user-select: none;" title="Desmarque para criar o pedido no AliExpress sem débito automático (pagar manualmente lá)">
                                            <input type="checkbox" name="try_to_pay" value="1" checked style="accent-color: #10b981; cursor: pointer;">
                                            <span>Auto Pay</span>
                                        </label>
                                        <button type="submit" style="background: linear-gradient(135deg, rgba(16,185,129,0.22), rgba(5,150,105,0.28)); border: 1px solid rgba(16,185,129,0.55); color: #34d399; padding: 6px 12px; border-radius: 5px; font-size: 11.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;" title="Cria o pedido no AliExpress via API oficial (com ou sem Auto Pay conforme o checkbox)">
                                            <span>🚀</span> Enviar ao AliExpress
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

</div>

<script>
function copyDossierClipboard(btn, text) {
    if (!btn.dataset.origHtml) {
        btn.dataset.origHtml = btn.innerHTML;
        btn.dataset.origBorder = btn.style.borderColor || '';
        btn.dataset.origColor = btn.style.color || '';
        btn.dataset.origBg = btn.style.background || '';
    }
    function fallbackCopy(val) {
        var ta = document.createElement('textarea');
        ta.value = val;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(ta);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).catch(function() { fallbackCopy(text); });
    } else {
        fallbackCopy(text);
    }
    btn.innerHTML = '✅ Copiado com Sucesso!';
    btn.style.borderColor = '#10b981';
    btn.style.color = '#34d399';
    btn.style.background = 'rgba(16, 185, 129, 0.2)';
    setTimeout(function() {
        if (btn.dataset.origHtml) {
            btn.innerHTML = btn.dataset.origHtml;
            btn.style.borderColor = btn.dataset.origBorder;
            btn.style.color = btn.dataset.origColor;
            btn.style.background = btn.dataset.origBg;
            delete btn.dataset.origHtml;
        }
    }, 2500);
}

function confirmAliExpressAutoPay(ev, form) {
    var orderRef = form.dataset.orderRef || '';
    var productTitle = form.dataset.productTitle || 'Produto';
    var qty = form.dataset.qty || '1';
    var autoPayEl = form.querySelector('input[name="try_to_pay"]');
    var autoPayOn = autoPayEl ? autoPayEl.checked : true;
    var msg = autoPayOn
        ? 'Confirmar envio do pedido ' + orderRef + ' (' + qty + 'x ' + productTitle + ') para a API oficial do AliExpress com Pagamento Automático (Auto Pay) ATIVADO?'
        : 'Confirmar criação do pedido ' + orderRef + ' (' + qty + 'x ' + productTitle + ') no AliExpress em modo MANUAL (sem Auto Pay — você pagará diretamente no painel AliExpress)?';
    if (window.MessageToast && typeof window.MessageToast.confirm === 'function') {
        ev.preventDefault();
        window.MessageToast.confirm(msg, function() {
            form.submit();
        });
        return false;
    }
    ev.preventDefault();
    openDsOrderConfirmModal(msg, function() {
        form.submit();
    });
    return false;
}

var _dsPendingConfirmCallback = null;
function openDsOrderConfirmModal(message, onConfirm) {
    var modal = document.getElementById('dsOrderConfirmModal');
    var msgEl = document.getElementById('dsOrderConfirmMessage');
    if (!modal || !msgEl) {
        if (typeof onConfirm === 'function') onConfirm();
        return;
    }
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

function openEditRecipientModal(btn) {
    var raw = btn.getAttribute('data-recipient') || '{}';
    var data = {};
    try { data = JSON.parse(raw); } catch (e) {}
    var form = document.getElementById('editOrderRecipientForm');
    if (!form) return;
    form.action = <?= json_encode($baseUrl . '/admin/dropship/orders/', JSON_UNESCAPED_SLASHES) ?> + (data.id || 0) + '/recipient';
    document.getElementById('rec_order_ref').value = data.order_ref || '';
    document.getElementById('rec_order_ref_label').textContent = data.order_ref || '';
    document.getElementById('rec_customer_name').value = data.name || '';
    document.getElementById('rec_customer_document').value = data.cpf || '';
    var birthEl = document.getElementById('rec_birth_date');
    if (birthEl) birthEl.value = data.birth_date || '';
    document.getElementById('rec_phone').value = data.phone || '';
    document.getElementById('rec_zip').value = data.zip || '';
    document.getElementById('rec_street').value = data.street || '';
    document.getElementById('rec_number').value = data.number || '';
    document.getElementById('rec_complement').value = data.complement || '';
    document.getElementById('rec_neighborhood').value = data.neighborhood || '';
    document.getElementById('rec_city').value = data.city || '';
    document.getElementById('rec_state').value = data.state || '';
    var modal = document.getElementById('editOrderRecipientModal');
    if (modal) modal.style.display = 'flex';
}
function closeEditRecipientModal() {
    var modal = document.getElementById('editOrderRecipientModal');
    if (modal) modal.style.display = 'none';
}
</script>

<!-- Modal Estilizado: Editar Dados do Destinatário (Nome Completo / CPF / Endereço) -->
<div id="editOrderRecipientModal" style="display: none; position: fixed; inset: 0; background: rgba(2,6,23,0.82); backdrop-filter: blur(4px); z-index: 9999; align-items: center; justify-content: center; padding: 16px;" onclick="if(event.target===this) closeEditRecipientModal();">
    <div style="background: #0f172a; border: 1px solid rgba(59,130,246,0.4); border-radius: 12px; width: 100%; max-width: 560px; padding: 20px 22px; box-shadow: 0 20px 60px rgba(0,0,0,0.65); color: #e2e8f0;">
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
            <div>
                <h3 style="margin: 0; font-size: 16px; color: #fff;">✏️ Editar Destinatário &amp; CPF</h3>
                <div style="font-size: 11.5px; color: #94a3b8; margin-top: 2px;">Pedido: <strong id="rec_order_ref_label" style="color: #F0D060; font-family: monospace;"></strong></div>
            </div>
            <button type="button" onclick="closeEditRecipientModal()" style="background: transparent; border: none; color: #94a3b8; font-size: 20px; cursor: pointer; line-height: 1;">&times;</button>
        </div>
        <div style="background: rgba(251,191,36,0.1); border: 1px solid rgba(251,191,36,0.35); border-radius: 8px; padding: 9px 12px; font-size: 11.5px; color: #fde68a; margin-bottom: 14px; line-height: 1.4;">
            Para aprovação na Receita Federal / AliExpress, informe o <strong>Nome Completo exatamente como consta no CPF</strong> (sem abreviações).
        </div>
        <form id="editOrderRecipientForm" method="POST" action="" style="display: flex; flex-direction: column; gap: 10px;">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken ?? '') ?>">
            <input type="hidden" id="rec_order_ref" name="order_ref" value="">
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

<!-- Modal Estilizado de Confirmação (Substitui window.confirm nativo do navegador) -->
<div id="dsOrderConfirmModal" style="display: none; position: fixed; inset: 0; background: rgba(2,6,23,0.82); backdrop-filter: blur(4px); z-index: 10000; align-items: center; justify-content: center; padding: 16px;" onclick="if(event.target===this) closeDsOrderConfirmModal();">
    <div style="background: #0f172a; border: 1px solid rgba(212,175,55,0.45); border-radius: 12px; width: 100%; max-width: 440px; padding: 20px 22px; box-shadow: 0 20px 60px rgba(0,0,0,0.7); color: #e2e8f0;">
        <h3 style="margin: 0 0 10px 0; font-size: 15.5px; color: #F0D060;">🚀 Confirmar Despacho no AliExpress</h3>
        <p id="dsOrderConfirmMessage" style="margin: 0 0 18px 0; font-size: 13px; color: #cbd5e1; line-height: 1.5;"></p>
        <div style="display: flex; justify-content: flex-end; gap: 8px;">
            <button type="button" onclick="closeDsOrderConfirmModal()" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.16); color: #cbd5e1; padding: 8px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 700; cursor: pointer;">Cancelar</button>
            <button type="button" onclick="executeDsOrderConfirm()" style="background: linear-gradient(135deg, #10b981, #059669); border: none; color: #fff; padding: 8px 16px; border-radius: 6px; font-size: 12.5px; font-weight: 800; cursor: pointer;">Sim, Enviar</button>
        </div>
    </div>
</div>
