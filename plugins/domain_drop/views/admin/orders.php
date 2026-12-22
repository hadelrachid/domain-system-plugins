<?php
/**
 * View Administrativa: Lista Enxuta de Pedidos Dropshipping com Abas (Aguardando Envio / Enviados / Disputas / Entregues)
 * Ao clicar no cliente ou em "Abrir Pedido", carrega a Ficha Dedicada (/admin/dropship/orders/{id}).
 *
 * @var array<int, array<string, mixed>> $orders
 * @var string $csrfToken
 * @var string $baseUrl
 * @var string|null $flashType
 * @var string|null $flashMsg
 * @var string $status
 * @var string $search
 * @var string $activeTab
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$activeTab = $activeTab ?? 'all';

$tabCounts = [
    'all'               => count($orders),
    'awaiting_dispatch' => 0,
    'shipped'           => 0,
    'disputes'          => 0,
    'delivered'         => 0,
];
$filteredOrders = [];
foreach ($orders as $ordItem) {
    $st = (string)($ordItem['status'] ?? 'pending');
    $aeId = trim((string)($ordItem['aliexpress_order_id'] ?? ''));
    $hasDispute = !empty($ordItem['disputes']);
    $isAwaiting = ($st === 'paid' && $aeId === '') || $st === 'dispatch_unknown';
    $isShipped = ($st === 'shipped') || ($st === 'paid' && $aeId !== '');
    $isDelivered = ($st === 'delivered');

    if ($isAwaiting) {
        $tabCounts['awaiting_dispatch']++;
    }
    if ($isShipped) {
        $tabCounts['shipped']++;
    }
    if ($hasDispute) {
        $tabCounts['disputes']++;
    }
    if ($isDelivered) {
        $tabCounts['delivered']++;
    }

    $include = match ($activeTab) {
        'awaiting_dispatch' => $isAwaiting,
        'shipped'           => $isShipped,
        'disputes'          => $hasDispute,
        'delivered'         => $isDelivered,
        default             => true,
    };
    if ($include) {
        $filteredOrders[] = $ordItem;
    }
}
$currentPage = max(1, (int)($currentPage ?? 1));
$perPage = max(1, (int)($perPage ?? 15));
$totalFiltered = count($filteredOrders);
$totalPages = max(1, (int)ceil($totalFiltered / $perPage));
if ($currentPage > $totalPages) {
    $currentPage = $totalPages;
}
$pageOffset = ($currentPage - 1) * $perPage;
$pagedOrders = array_slice($filteredOrders, $pageOffset, $perPage);
?>
<div class="domain-drop-orders" style="max-width: 1320px; margin: 0 auto;">

    <!-- Header -->
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 14px;">
        <div>
            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px; font-size: 13px; color: #94a3b8;">
                <a href="<?= $e($baseUrl) ?>/admin/dropship" style="color: #94a3b8; text-decoration: none;">DomainDrop</a>
                <span>/</span>
                <span style="color: #ff4747; font-weight: 600;">Pedidos &amp; Compradores</span>
            </div>
            <h1 style="margin: 0; font-size: 25px; font-weight: 800; color: #fff;">📦 Pedidos Dropshipping</h1>
            <p style="margin: 5px 0 0 0; color: #94a3b8; font-size: 13px;">
                Clique no comprador ou em <strong>Abrir Pedido</strong> para gerenciar envio ao AliExpress, editar dados, ver disputas e histórico.
            </p>
        </div>
        <a href="<?= $e($baseUrl) ?>/admin/dropship" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 16px; border-radius: 7px; font-size: 13px; font-weight: 600; text-decoration: none;">
            ← Ver Catálogo
        </a>
    </div>

    <!-- Flash Alerts -->
    <?php if (!empty($flashMsg) && $flashType === 'error'): ?>
        <div style="background: rgba(220,50,50,0.15); border: 1px solid #dc3232; color: #ff8080; padding: 14px 18px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;">
            ⚠️ <?= $e($flashMsg) ?>
        </div>
    <?php elseif (!empty($flashMsg) && $flashType === 'success'): ?>
        <div style="background: rgba(40,167,69,0.15); border: 1px solid #28a745; color: #5cd67d; padding: 14px 18px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;">
            ✅ <?= $e($flashMsg) ?>
        </div>
    <?php endif; ?>

    <!-- Abas de Separação Limpa -->
    <?php
    $tabsDef = [
        'all'               => ['label' => '📋 Todos', 'color' => '#e2e8f0'],
        'awaiting_dispatch' => ['label' => '🟡 Aguardando Envio', 'color' => '#fbbf24'],
        'shipped'           => ['label' => '🚚 Enviados / Trânsito', 'color' => '#45f3ff'],
        'disputes'          => ['label' => '🔴 Disputas', 'color' => '#f87171'],
        'delivered'         => ['label' => '✅ Entregues', 'color' => '#34d399'],
    ];
    ?>
    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px;">
        <?php foreach ($tabsDef as $tabKey => $tabMeta): ?>
            <?php $isTabActive = ($activeTab === $tabKey); ?>
            <a href="<?= $e($baseUrl) ?>/admin/dropship/orders?tab=<?= $e($tabKey) ?><?= !empty($search) ? '&q=' . urlencode((string)$search) : '' ?>"
               style="padding: 9px 14px; border-radius: 8px; text-decoration: none; font-size: 12.5px; font-weight: 700; display: inline-flex; align-items: center; gap: 7px; background: <?= $isTabActive ? 'rgba(212,175,55,0.18)' : 'rgba(255,255,255,0.04)' ?>; border: 1px solid <?= $isTabActive ? 'rgba(212,175,55,0.55)' : 'rgba(255,255,255,0.1)' ?>; color: <?= $isTabActive ? '#F0D060' : $tabMeta['color'] ?>;">
                <span><?= $tabMeta['label'] ?></span>
                <span style="background: rgba(0,0,0,0.35); padding: 1px 7px; border-radius: 99px; font-size: 11px;"><?= (int)$tabCounts[$tabKey] ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Busca -->
    <div style="background: var(--bg-panel, #1d2327); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 12px 16px; margin-bottom: 16px;">
        <form action="<?= $e($baseUrl) ?>/admin/dropship/orders" method="GET" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <input type="hidden" name="tab" value="<?= $e($activeTab) ?>">
            <input type="text" name="q" value="<?= $e($search ?? '') ?>" placeholder="Buscar por referência (ORD_...), cliente, e-mail, produto ou rastreio..." style="flex: 1; min-width: 240px; background: rgba(0,0,0,0.28); border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px;">
            <button type="submit" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">Filtrar</button>
            <?php if (!empty($search) || $activeTab !== 'all'): ?>
                <a href="<?= $e($baseUrl) ?>/admin/dropship/orders" style="color: #94a3b8; font-size: 12px; text-decoration: none;">Limpar</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Tabela Enxuta (5 Colunas, Sem Corte Horizontal) -->
    <?php if (empty($filteredOrders)): ?>
        <div style="background: var(--bg-panel, #1d2327); border: 1px dashed rgba(255,255,255,0.15); border-radius: 10px; padding: 50px 20px; text-align: center; color: #94a3b8;">
            <div style="font-size: 36px; margin-bottom: 10px;">📭</div>
            <strong style="color: #fff; font-size: 16px;">Nenhum pedido nesta aba</strong>
        </div>
    <?php else: ?>
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 13px; color: #cbd5e1;">
                <thead>
                    <tr style="border-bottom: 1px solid rgba(255,255,255,0.08); background: rgba(0,0,0,0.22);">
                        <th style="padding: 13px 16px; color: #fff;">Pedido &amp; Valor</th>
                        <th style="padding: 13px 16px; color: #fff;">Produto</th>
                        <th style="padding: 13px 16px; color: #fff;">Cliente</th>
                        <th style="padding: 13px 16px; color: #fff;">Status &amp; Prazo</th>
                        <th style="padding: 13px 16px; color: #fff; text-align: right;">Ação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pagedOrders as $o): ?>
                        <?php
                        $orderId = (int)($o['id'] ?? 0);
                        $orderRef = (string)($o['order_ref'] ?? '');
                        $ordStatus = (string)($o['status'] ?? 'pending');
                        $badges = [
                            'pending'          => ['bg' => 'rgba(245, 158, 11, 0.15)', 'color' => '#fbbf24', 'label' => 'Pendente'],
                            'paid'             => ['bg' => 'rgba(40, 167, 69, 0.15)', 'color' => '#5cd67d', 'label' => 'Pago'],
                            'dispatching'      => ['bg' => 'rgba(56, 189, 248, 0.18)', 'color' => '#38bdf8', 'label' => '⏳ Enviando'],
                            'dispatch_unknown' => ['bg' => 'rgba(245, 158, 11, 0.22)', 'color' => '#fbbf24', 'label' => '⚠️ Conferir'],
                            'shipped'          => ['bg' => 'rgba(69, 243, 255, 0.15)', 'color' => '#45f3ff', 'label' => 'Enviado'],
                            'delivered'        => ['bg' => 'rgba(16, 185, 129, 0.18)', 'color' => '#34d399', 'label' => 'Entregue'],
                            'refunded'         => ['bg' => 'rgba(239, 68, 68, 0.18)', 'color' => '#f87171', 'label' => 'Reembolsado'],
                            'cancelled'        => ['bg' => 'rgba(148, 163, 184, 0.18)', 'color' => '#94a3b8', 'label' => 'Cancelado'],
                        ];
                        $b = $badges[$ordStatus] ?? ['bg' => 'rgba(255,255,255,0.1)', 'color' => '#fff', 'label' => $ordStatus];
                        $sla = is_array($o['sla'] ?? null) ? $o['sla'] : [];
                        $barColor = match ($sla['tone'] ?? 'info') {
                            'success' => '#10b981',
                            'danger'  => '#ef4444',
                            'warning', 'amber' => '#f59e0b',
                            default   => '#3b82f6',
                        };
                        $hasDispute = !empty($o['disputes']);
                        $detailUrl = $baseUrl . '/admin/dropship/orders/' . $orderId;
                        ?>
                        <tr style="border-bottom: 1px solid rgba(255,255,255,0.06);">
                            <td style="padding: 13px 16px; white-space: nowrap;">
                                <a href="<?= $e($detailUrl) ?>" style="font-family: monospace; font-weight: 700; color: #F0D060; text-decoration: none;"><?= $e($orderRef) ?></a>
                                <div style="font-size: 11px; color: #94a3b8; margin-top: 2px;"><?= $e($o['created_at'] ?? '') ?></div>
                                <div style="font-weight: 800; color: #5cd67d; margin-top: 3px;">R$ <?= number_format((float)($o['total_paid_brl'] ?? 0.0), 2, ',', '.') ?></div>
                            </td>
                            <td style="padding: 13px 16px; max-width: 300px;">
                                <div style="font-weight: 700; color: #fff; line-height: 1.35;"><?= $e(mb_strimwidth((string)($o['product_title'] ?? 'Produto'), 0, 68, '...')) ?></div>
                                <div style="font-size: 11px; color: #94a3b8; margin-top: 3px;">
                                    Qtd: <strong><?= (int)($o['quantity'] ?? 1) ?></strong>
                                    <?php if (!empty($o['selected_color'])): ?> • Cor: <?= $e($o['selected_color']) ?><?php endif; ?>
                                    <?php if (!empty($o['aliexpress_order_id'])): ?> • <code style="color: #45f3ff;">AE #<?= $e($o['aliexpress_order_id']) ?></code><?php endif; ?>
                                </div>
                            </td>
                            <td style="padding: 13px 16px;">
                                <a href="<?= $e($detailUrl) ?>" style="font-weight: 700; color: #fff; text-decoration: none; font-size: 13.5px;"><?= $e($o['customer_name'] ?? 'Cliente') ?></a>
                                <?php if (!empty($o['is_registered_customer'])): ?>
                                    <span style="font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 99px; background: rgba(16,185,129,0.15); color: #6ee7b7; margin-left: 4px;">Cadastrado</span>
                                <?php endif; ?>
                                <div style="font-size: 11.5px; color: #94a3b8; margin-top: 2px;"><?= $e($o['customer_email'] ?? '') ?></div>
                            </td>
                            <td style="padding: 13px 16px; min-width: 190px;">
                                <div style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap; margin-bottom: 6px;">
                                    <span style="background: <?= $b['bg'] ?>; color: <?= $b['color'] ?>; padding: 3px 9px; border-radius: 99px; font-size: 11px; font-weight: 700;"><?= $e($b['label']) ?></span>
                                    <?php if ($hasDispute): ?>
                                        <span style="background: rgba(239,68,68,0.18); color: #fca5a5; border: 1px solid rgba(239,68,68,0.4); padding: 2px 8px; border-radius: 99px; font-size: 10.5px; font-weight: 700;">🔴 Disputa</span>
                                    <?php endif; ?>
                                </div>
                                <div style="width: 100%; height: 6px; background: rgba(255,255,255,0.09); border-radius: 99px; overflow: hidden;">
                                    <div style="width: <?= (int)($sla['bar_percent'] ?? 0) ?>%; height: 100%; background: <?= $barColor ?>;"></div>
                                </div>
                                <div style="font-size: 11px; color: #94a3b8; margin-top: 4px;">
                                    <?= !empty($o['tracking_code']) ? ('📦 ' . $e($o['tracking_code'])) : $e($sla['label'] ?? 'Aguardando envio') ?>
                                </div>
                            </td>
                            <td style="padding: 13px 16px; text-align: right; white-space: nowrap;">
                                <a href="<?= $e($detailUrl) ?>" style="background: linear-gradient(135deg, #3b82f6, #2563eb); color: #fff; text-decoration: none; padding: 8px 14px; border-radius: 6px; font-size: 12px; font-weight: 700; display: inline-flex; align-items: center; gap: 5px;">
                                    🔍 Abrir Pedido
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($totalPages > 1): ?>
            <?php
            $qPart = !empty($search) ? ('&q=' . urlencode((string)$search)) : '';
            $fromItem = $pageOffset + 1;
            $toItem = min($pageOffset + $perPage, $totalFiltered);
            ?>
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-top: 14px; font-size: 12.5px; color: #94a3b8;">
                <span>Exibindo <strong style="color: #fff;"><?= $fromItem ?>–<?= $toItem ?></strong> de <strong style="color: #fff;"><?= $totalFiltered ?></strong> pedidos (Página <?= $currentPage ?> de <?= $totalPages ?>)</span>
                <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                    <?php if ($currentPage > 1): ?>
                        <a href="<?= $e($baseUrl) ?>/admin/dropship/orders?tab=<?= $e($activeTab) ?>&page=<?= $currentPage - 1 ?><?= $qPart ?>" style="padding: 6px 12px; border-radius: 6px; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #e2e8f0; text-decoration: none; font-weight: 700;">« Anterior</a>
                    <?php endif; ?>
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <?php if ($p === 1 || $p === $totalPages || abs($p - $currentPage) <= 2): ?>
                            <a href="<?= $e($baseUrl) ?>/admin/dropship/orders?tab=<?= $e($activeTab) ?>&page=<?= $p ?><?= $qPart ?>" style="padding: 6px 11px; border-radius: 6px; text-decoration: none; font-weight: 700; background: <?= $p === $currentPage ? 'rgba(212,175,55,0.22)' : 'rgba(255,255,255,0.05)' ?>; border: 1px solid <?= $p === $currentPage ? 'rgba(212,175,55,0.6)' : 'rgba(255,255,255,0.14)' ?>; color: <?= $p === $currentPage ? '#F0D060' : '#cbd5e1' ?>;"><?= $p ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    <?php if ($currentPage < $totalPages): ?>
                        <a href="<?= $e($baseUrl) ?>/admin/dropship/orders?tab=<?= $e($activeTab) ?>&page=<?= $currentPage + 1 ?><?= $qPart ?>" style="padding: 6px 12px; border-radius: 6px; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #e2e8f0; text-decoration: none; font-weight: 700;">Próxima »</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
