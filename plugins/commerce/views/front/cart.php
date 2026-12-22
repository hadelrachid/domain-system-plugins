<?php
/** @var array<string, mixed> $cart */
/** @var array<string, mixed> $validation */
/** @var array<int, array<string, mixed>> $sellerGroups */
/** @var bool $isLoggedIn */
/** @var string $csrfToken */
/** @var string $baseUrl */
$items = is_array($cart['items'] ?? null) ? $cart['items'] : [];
$groups = is_array($sellerGroups ?? null) ? $sellerGroups : [];
$divergences = is_array($validation['divergences'] ?? null) ? $validation['divergences'] : [];
$subtotal = (float)($validation['subtotal'] ?? ($cart['subtotal'] ?? 0.0));
$shippingTotal = (float)($validation['shipping_total'] ?? 0.0);
$grandTotal = (float)($validation['total'] ?? ($subtotal + $shippingTotal));
$loggedIn = (bool)($isLoggedIn ?? false);
?>
<section class="ds-cart-page">
    <style>
        .ds-cart-page { padding: 32px 16px 64px; color: #f8fafc; font-family: 'Inter', system-ui, -apple-system, sans-serif; }
        .ds-cart-page * { box-sizing: border-box; }
        .ds-cart-wrap { max-width: 960px; margin: 0 auto; }
        .ds-cart-topbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 10px; }
        .ds-cart-topbar a { color: #cbd5e1; text-decoration: none; font-size: 13px; font-weight: 600; padding: 8px 14px; border-radius: 8px; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.12); transition: border-color 0.2s, color 0.2s; }
        .ds-cart-topbar a:hover { border-color: #D4AF37; color: #F0D060; }
        .ds-cart-page h1 { color: #F0D060; margin: 0 0 18px; font-size: 26px; font-weight: 800; }
        .ds-cart-card { background: #121826; border: 1px solid rgba(212,175,55,0.25); border-radius: 14px; padding: 20px; margin-bottom: 18px; box-shadow: 0 10px 30px rgba(0,0,0,0.35); }
        .ds-cart-seller-hdr { display: flex; justify-content: space-between; align-items: center; padding-bottom: 10px; margin-bottom: 10px; border-bottom: 1px solid rgba(212,175,55,0.2); flex-wrap: wrap; gap: 8px; }
        .ds-cart-seller-badge { font-size: 13px; font-weight: 700; color: #F0D060; }
        .ds-cart-seller-sub { font-size: 12px; color: #94a3b8; }
        .ds-cart-alert { background: rgba(239,68,68,0.12); border: 1px solid rgba(239,68,68,0.45); color: #fecaca; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 13px; }
        .ds-cart-info { background: rgba(212,175,55,0.1); border: 1px solid rgba(212,175,55,0.35); color: #fde68a; padding: 12px 14px; border-radius: 10px; margin-bottom: 16px; font-size: 13px; }
        .ds-cart-item { display: flex; gap: 16px; align-items: center; justify-content: space-between; padding: 14px 0; border-bottom: 1px solid rgba(255,255,255,0.07); flex-wrap: wrap; }
        .ds-cart-item:last-child { border-bottom: none; }
        .ds-cart-item-main { display: flex; gap: 12px; align-items: center; flex: 1; min-width: 220px; }
        .ds-cart-thumb { width: 58px; height: 58px; border-radius: 8px; object-fit: cover; border: 1px solid rgba(255,255,255,0.1); background: #0b0f17; flex-shrink: 0; }
        .ds-cart-qty { display: inline-flex; align-items: center; gap: 8px; }
        .ds-cart-qty button, .ds-cart-btn-link { background: rgba(255,255,255,0.08); color: #fff; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 6px 12px; cursor: pointer; font-size: 13px; font-weight: 600; transition: border-color 0.2s; }
        .ds-cart-qty button:hover, .ds-cart-btn-link:hover { border-color: #D4AF37; }
        .ds-cart-btn-primary { display: inline-block; background: linear-gradient(135deg,#F0D060,#D4AF37); color: #0b0f17; font-weight: 800; text-decoration: none; padding: 14px 26px; border-radius: 10px; border: none; cursor: pointer; font-size: 15px; box-shadow: 0 4px 18px rgba(212,175,55,0.3); transition: transform 0.15s; }
        .ds-cart-btn-primary:hover { transform: translateY(-1px); color: #0b0f17; }
        .ds-cart-muted { color: #94a3b8; font-size: 13px; }
        .ds-cart-summary-row { display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px; color: #cbd5e1; }
        .ds-cart-summary-total { display: flex; justify-content: space-between; padding-top: 12px; margin-top: 8px; border-top: 1px solid rgba(255,255,255,0.1); font-size: 22px; font-weight: 800; color: #F0D060; }
    </style>

    <div class="ds-cart-wrap">
        <div class="ds-cart-topbar">
            <a href="<?= htmlspecialchars(($baseUrl ?: '') . '/loja') ?>">← Continuar Comprando</a>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a href="<?= htmlspecialchars($baseUrl . '/meus-pedidos#meus-pedidos') ?>">📦 Meus Pedidos</a>
                <?php if ($loggedIn): ?>
                    <a href="<?= htmlspecialchars($baseUrl . '/minha-conta') ?>">👤 Minha Conta</a>
                <?php else: ?>
                    <a href="<?= htmlspecialchars($baseUrl . '/entrar?redirect=' . urlencode($baseUrl . '/carrinho')) ?>">🔐 Entrar / Cadastrar</a>
                <?php endif; ?>
            </div>
        </div>

        <h1>🛒 Meu Carrinho</h1>
        <div id="ds-cart-inline-alert" class="ds-cart-alert" style="display:none;"></div>

        <?php if ($divergences !== []): ?>
            <div class="ds-cart-alert">
                <strong>Atenção antes de concluir:</strong>
                <ul style="margin: 8px 0 0 18px;">
                    <?php foreach ($divergences as $div): ?>
                        <li><?= htmlspecialchars((string)($div['message'] ?? 'Item atualizado.')) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($items === []): ?>
            <div class="ds-cart-card" style="text-align:center; padding:36px 20px;">
                <p class="ds-cart-muted" style="margin-bottom:18px; font-size:15px;">Seu carrinho está vazio no momento.</p>
                <a class="ds-cart-btn-primary" href="<?= htmlspecialchars(($baseUrl ?: '') . '/loja') ?>">Explorar Ofertas na Loja</a>
            </div>
        <?php else: ?>
            <?php if (!$loggedIn): ?>
                <div class="ds-cart-info">
                    🔐 Ao clicar em <strong>Concluir Compra</strong>, você será direcionado para entrar ou criar sua conta rapidinho — seus itens ficam salvos no carrinho automaticamente.
                </div>
            <?php endif; ?>

            <?php
            $activeCartCurrency = \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCurrency();
            $fmtCart = static fn (float $v): string => \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::formatAmount($v, $activeCartCurrency);
            ?>
            <?php foreach ($groups as $grp): ?>
                <div class="ds-cart-card">
                    <div class="ds-cart-seller-hdr">
                        <span class="ds-cart-seller-badge">🏪 Vendedor: <?= htmlspecialchars((string)$grp['seller_name']) ?></span>
                        <span class="ds-cart-seller-sub">
                            <?= (int)$grp['total_quantity'] ?> item(ns) • Subtotal: <strong><?= htmlspecialchars($fmtCart((float)$grp['items_subtotal'])) ?></strong>
                            <?php if ((float)$grp['shipping_total'] > 0): ?>
                                + Frete: <?= htmlspecialchars($fmtCart((float)$grp['shipping_total'])) ?>
                            <?php endif; ?>
                        </span>
                    </div>
                    <?php foreach ($grp['items'] as $it): ?>
                        <?php $thumb = trim((string)($it['metadata']['thumbnail'] ?? '')); ?>
                        <div class="ds-cart-item">
                            <div class="ds-cart-item-main">
                                <?php if ($thumb !== ''): ?>
                                    <img class="ds-cart-thumb" src="<?= htmlspecialchars($thumb, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars((string)($it['title'] ?? 'Produto'), ENT_QUOTES, 'UTF-8') ?>">
                                <?php endif; ?>
                                <div>
                                    <strong><?= htmlspecialchars((string)($it['title'] ?: ('Item #' . (int)$it['item_id']))) ?></strong>
                                    <?php if (!empty($it['sku'])): ?>
                                        <div class="ds-cart-muted">Variação: <?= htmlspecialchars((string)$it['sku']) ?></div>
                                    <?php endif; ?>
                                    <div class="ds-cart-muted">Unitário: <?= htmlspecialchars($fmtCart((float)$it['unit_price'])) ?></div>
                                </div>
                            </div>
                            <div class="ds-cart-qty">
                                <?php $isDropshipAtMax = ((string)($it['item_type'] ?? '') === 'dropship_product' && (int)$it['quantity'] >= 3); ?>
                                <button type="button" onclick="updateCartQty('<?= htmlspecialchars((string)$it['item_type'], ENT_QUOTES) ?>', <?= (int)$it['item_id'] ?>, '<?= htmlspecialchars((string)$it['sku'], ENT_QUOTES) ?>', <?= (int)$it['quantity'] - 1 ?>)">−</button>
                                <strong><?= (int)$it['quantity'] ?></strong>
                                <button type="button" <?= $isDropshipAtMax ? 'disabled title="Limite máximo de 3 unidades por pedido" style="opacity:0.4; cursor:not-allowed;"' : '' ?> onclick="updateCartQty('<?= htmlspecialchars((string)$it['item_type'], ENT_QUOTES) ?>', <?= (int)$it['item_id'] ?>, '<?= htmlspecialchars((string)$it['sku'], ENT_QUOTES) ?>', <?= (int)$it['quantity'] + 1 ?>)">+</button>
                                <button type="button" class="ds-cart-btn-link" onclick="removeCartItem('<?= htmlspecialchars((string)$it['item_type'], ENT_QUOTES) ?>', <?= (int)$it['item_id'] ?>, '<?= htmlspecialchars((string)$it['sku'], ENT_QUOTES) ?>')">Remover</button>
                            </div>
                            <div style="min-width:96px; text-align:right;">
                                <strong><?= htmlspecialchars($fmtCart((float)$it['subtotal'])) ?></strong>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>

            <div class="ds-cart-card">
                <div class="ds-cart-summary-row">
                    <span>Subtotal dos Produtos (<?= (int)($cart['total_quantity'] ?? 0) ?> item(ns) • <?= count($groups) ?> vendedor(es))</span>
                    <strong><?= htmlspecialchars($fmtCart($subtotal)) ?></strong>
                </div>
                <div class="ds-cart-summary-row">
                    <span>Frete Total</span>
                    <strong><?= $shippingTotal > 0 ? htmlspecialchars($fmtCart($shippingTotal)) : 'Grátis' ?></strong>
                </div>
                <div class="ds-cart-summary-total">
                    <span>Total Geral</span>
                    <span><?= htmlspecialchars($fmtCart($grandTotal)) ?></span>
                </div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 18px; flex-wrap: wrap; gap: 10px;">
                    <button type="button" class="ds-cart-btn-link" onclick="clearCartAll()">Limpar carrinho</button>
                    <a class="ds-cart-btn-primary" href="<?= htmlspecialchars($baseUrl . '/checkout/carrinho') ?>">
                        <?= $loggedIn ? 'Concluir Compra ➔' : 'Entrar e Concluir Compra ➔' ?>
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <?php
        $historyList = is_array($cartHistory ?? null) ? $cartHistory : [];
        if ($historyList !== []):
            $eventLabels = [
                'item_added'            => ['icon' => '➕', 'label' => 'Adicionado ao carrinho', 'color' => '#34d399'],
                'item_quantity_updated' => ['icon' => '🔄', 'label' => 'Quantidade atualizada', 'color' => '#38bdf8'],
                'item_removed'          => ['icon' => '🗑️', 'label' => 'Removido do carrinho', 'color' => '#fbbf24'],
                'item_cancelled'        => ['icon' => '❌', 'label' => 'Item cancelado', 'color' => '#f87171'],
                'cart_cleared'          => ['icon' => '🧹', 'label' => 'Carrinho limpo', 'color' => '#94a3b8'],
                'cart_merged'           => ['icon' => '🔗', 'label' => 'Carrinho sincronizado com a conta', 'color' => '#a78bfa'],
                'cart_converted'        => ['icon' => '✅', 'label' => 'Pedido gerado no checkout', 'color' => '#F0D060'],
            ];
        ?>
            <details class="ds-cart-card ds-cart-history" style="padding: 16px 20px;">
                <summary style="cursor: pointer; font-size: 14px; font-weight: 700; color: #cbd5e1; list-style: none; display: flex; justify-content: space-between; align-items: center;">
                    <span>📋 Histórico de Atividades do Carrinho (<?= count($historyList) ?>)</span>
                    <span class="ds-hist-closed" style="font-size: 12px; color: #94a3b8;">Mostrar histórico ▾</span>
                    <span class="ds-hist-open" style="font-size: 12px; color: #F0D060; display: none;">Ocultar histórico ▴</span>
                </summary>
                <style>.ds-cart-history[open] .ds-hist-closed { display: none !important; } .ds-cart-history[open] .ds-hist-open { display: inline !important; }</style>
                <div style="margin-top: 12px; display: flex; flex-direction: column; gap: 8px;">
                    <?php foreach ($historyList as $ev): ?>
                        <?php
                        $evType = (string)($ev['event_type'] ?? '');
                        $meta = $eventLabels[$evType] ?? ['icon' => '•', 'label' => $evType, 'color' => '#cbd5e1'];
                        $evTitle = trim((string)($ev['title'] ?? ''));
                        $evPrice = (float)($ev['unit_price'] ?? 0.0);
                        ?>
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 8px; background: rgba(0,0,0,0.28); font-size: 12.5px; flex-wrap: wrap;">
                            <div>
                                <span style="color: <?= $meta['color'] ?>; font-weight: 700;"><?= $meta['icon'] ?> <?= htmlspecialchars($meta['label']) ?></span>
                                <?php if ($evTitle !== ''): ?>
                                    <span style="color: #e2e8f0;"> — <?= htmlspecialchars($evTitle) ?></span>
                                <?php endif; ?>
                                <?php if ((int)($ev['quantity'] ?? 0) > 0 && $evType !== 'cart_cleared'): ?>
                                    <span style="color: #94a3b8;"> (qtd: <?= (int)$ev['quantity'] ?>)</span>
                                <?php endif; ?>
                                <?php if ($evPrice > 0): ?>
                                    <span style="color: #94a3b8;"> • R$ <?= number_format($evPrice, 2, ',', '.') ?></span>
                                <?php endif; ?>
                            </div>
                            <span style="color: #64748b; font-family: monospace; font-size: 11px;"><?= htmlspecialchars((string)($ev['created_at'] ?? '')) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endif; ?>
    </div>
</section>
<script>
document.title = 'Meu Carrinho — Loja';
const CART_CSRF = <?= json_encode($csrfToken) ?>;
const CART_BASE = <?= json_encode($baseUrl) ?>;
async function postCart(path, body) {
    const fd = new FormData();
    fd.append('csrf_token', CART_CSRF);
    Object.keys(body || {}).forEach(k => fd.append(k, body[k]));
    const res = await fetch(CART_BASE + path, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    if (!res.ok) {
        let msg = 'Não foi possível atualizar o carrinho.';
        try {
            const data = await res.json();
            if (data && data.message) msg = data.message;
        } catch (e) {}
        const box = document.getElementById('ds-cart-inline-alert');
        if (box) {
            box.textContent = msg;
            box.style.display = 'block';
            box.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        return;
    }
    window.location.reload();
}
function updateCartQty(itemType, itemId, sku, qty) { postCart('/api/cart/update', { item_type: itemType, item_id: itemId, sku: sku, quantity: qty }); }
function removeCartItem(itemType, itemId, sku) { postCart('/api/cart/remove', { item_type: itemType, item_id: itemId, sku: sku }); }
function clearCartAll() { postCart('/api/cart/clear', {}); }
</script>
