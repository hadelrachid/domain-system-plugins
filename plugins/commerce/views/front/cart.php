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
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meu Carrinho</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #0b0f17; color: #f8fafc; }
        .wrap { max-width: 960px; margin: 28px auto 48px; padding: 0 20px; }
        .topbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 10px; }
        .topbar a { color: #cbd5e1; text-decoration: none; font-size: 13px; font-weight: 600; padding: 7px 14px; border-radius: 8px; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); }
        .topbar a:hover { border-color: #D4AF37; color: #F0D060; }
        h1 { color: #F0D060; margin: 0 0 18px; font-size: 26px; }
        .card { background: #121826; border: 1px solid rgba(212,175,55,0.25); border-radius: 12px; padding: 20px; margin-bottom: 18px; }
        .seller-hdr { display: flex; justify-content: space-between; align-items: center; padding-bottom: 10px; margin-bottom: 10px; border-bottom: 1px solid rgba(212,175,55,0.2); flex-wrap: wrap; gap: 8px; }
        .seller-badge { font-size: 13px; font-weight: 700; color: #F0D060; }
        .seller-sub { font-size: 12px; color: #94a3b8; }
        .alert { background: rgba(239,68,68,0.12); border: 1px solid rgba(239,68,68,0.45); color: #fecaca; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; }
        .info-banner { background: rgba(212,175,55,0.1); border: 1px solid rgba(212,175,55,0.35); color: #fde68a; padding: 10px 14px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; }
        .item { display: flex; gap: 16px; align-items: center; justify-content: space-between; padding: 12px 0; border-bottom: 1px solid rgba(255,255,255,0.07); flex-wrap: wrap; }
        .item:last-child { border-bottom: none; }
        .qty { display: inline-flex; align-items: center; gap: 8px; }
        .qty button, .btn-link { background: rgba(255,255,255,0.08); color: #fff; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 6px 12px; cursor: pointer; }
        .btn-primary { display: inline-block; background: linear-gradient(135deg,#F0D060,#D4AF37); color: #0b0f17; font-weight: 800; text-decoration: none; padding: 14px 26px; border-radius: 8px; border: none; cursor: pointer; font-size: 15px; }
        .muted { color: #94a3b8; font-size: 13px; }
        .summary-row { display: flex; justify-content: space-between; padding: 5px 0; font-size: 14px; color: #cbd5e1; }
        .summary-total { display: flex; justify-content: space-between; padding-top: 10px; margin-top: 8px; border-top: 1px solid rgba(255,255,255,0.1); font-size: 22px; font-weight: 800; color: #F0D060; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="topbar">
        <a href="<?= htmlspecialchars(($baseUrl ?: '') . '/loja') ?>">← Continuar Comprando</a>
        <div style="display:flex; gap:8px;">
            <?php if ($loggedIn): ?>
                <a href="<?= htmlspecialchars($baseUrl . '/minha-conta') ?>">👤 Minha Conta</a>
            <?php else: ?>
                <a href="<?= htmlspecialchars($baseUrl . '/entrar?redirect=' . urlencode($baseUrl . '/carrinho')) ?>">🔐 Entrar / Cadastrar</a>
            <?php endif; ?>
        </div>
    </div>

    <h1>🛒 Meu Carrinho</h1>

    <?php if ($divergences !== []): ?>
        <div class="alert">
            <strong>Atenção antes de concluir:</strong>
            <ul style="margin: 8px 0 0 18px;">
                <?php foreach ($divergences as $div): ?>
                    <li><?= htmlspecialchars((string)($div['message'] ?? 'Item atualizado.')) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($items === []): ?>
        <div class="card">
            <p class="muted">Seu carrinho está vazio no momento.</p>
            <a class="btn-primary" href="<?= htmlspecialchars(($baseUrl ?: '') . '/loja') ?>">Explorar Ofertas na Loja</a>
        </div>
    <?php else: ?>
        <?php if (!$loggedIn): ?>
            <div class="info-banner">
                🔐 Ao clicar em <strong>Concluir Compra</strong>, você será direcionado para entrar ou criar sua conta rapidinho — seus itens ficam salvos no carrinho automaticamente.
            </div>
        <?php endif; ?>

        <?php foreach ($groups as $grp): ?>
            <div class="card">
                <div class="seller-hdr">
                    <span class="seller-badge">🏪 Vendedor: <?= htmlspecialchars((string)$grp['seller_name']) ?></span>
                    <span class="seller-sub">
                        <?= (int)$grp['total_quantity'] ?> item(ns) • Subtotal: <strong>R$ <?= number_format((float)$grp['items_subtotal'], 2, ',', '.') ?></strong>
                        <?php if ((float)$grp['shipping_total'] > 0): ?>
                            + Frete: R$ <?= number_format((float)$grp['shipping_total'], 2, ',', '.') ?>
                        <?php endif; ?>
                    </span>
                </div>
                <?php foreach ($grp['items'] as $it): ?>
                    <div class="item">
                        <div>
                            <strong><?= htmlspecialchars((string)($it['title'] ?: ('Item #' . (int)$it['item_id']))) ?></strong>
                            <?php if (!empty($it['sku'])): ?>
                                <div class="muted">SKU: <?= htmlspecialchars((string)$it['sku']) ?></div>
                            <?php endif; ?>
                            <div class="muted">Unitário: R$ <?= number_format((float)$it['unit_price'], 2, ',', '.') ?></div>
                        </div>
                        <div class="qty">
                            <button type="button" onclick="updateCartQty('<?= htmlspecialchars((string)$it['item_type'], ENT_QUOTES) ?>', <?= (int)$it['item_id'] ?>, '<?= htmlspecialchars((string)$it['sku'], ENT_QUOTES) ?>', <?= (int)$it['quantity'] - 1 ?>)">−</button>
                            <strong><?= (int)$it['quantity'] ?></strong>
                            <button type="button" onclick="updateCartQty('<?= htmlspecialchars((string)$it['item_type'], ENT_QUOTES) ?>', <?= (int)$it['item_id'] ?>, '<?= htmlspecialchars((string)$it['sku'], ENT_QUOTES) ?>', <?= (int)$it['quantity'] + 1 ?>)">+</button>
                            <button type="button" class="btn-link" onclick="removeCartItem('<?= htmlspecialchars((string)$it['item_type'], ENT_QUOTES) ?>', <?= (int)$it['item_id'] ?>, '<?= htmlspecialchars((string)$it['sku'], ENT_QUOTES) ?>')">Remover</button>
                        </div>
                        <div>
                            <strong>R$ <?= number_format((float)$it['subtotal'], 2, ',', '.') ?></strong>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>

        <div class="card">
            <div class="summary-row">
                <span>Subtotal dos Produtos (<?= (int)($cart['total_quantity'] ?? 0) ?> item(ns) • <?= count($groups) ?> vendedor(es))</span>
                <strong>R$ <?= number_format($subtotal, 2, ',', '.') ?></strong>
            </div>
            <div class="summary-row">
                <span>Frete Total</span>
                <strong><?= $shippingTotal > 0 ? ('R$ ' . number_format($shippingTotal, 2, ',', '.')) : 'Grátis' ?></strong>
            </div>
            <div class="summary-total">
                <span>Total Geral</span>
                <span>R$ <?= number_format($grandTotal, 2, ',', '.') ?></span>
            </div>
            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 18px; flex-wrap: wrap; gap: 10px;">
                <button type="button" class="btn-link" onclick="clearCartAll()">Limpar carrinho</button>
                <a class="btn-primary" href="<?= htmlspecialchars($baseUrl . '/checkout/carrinho') ?>">
                    <?= $loggedIn ? 'Concluir Compra ➔' : 'Entrar e Concluir Compra ➔' ?>
                </a>
            </div>
        </div>
    <?php endif; ?>
</div>
<script>
const CART_CSRF = <?= json_encode($csrfToken) ?>;
const CART_BASE = <?= json_encode($baseUrl) ?>;
async function postCart(path, body) {
    const fd = new FormData();
    fd.append('csrf_token', CART_CSRF);
    Object.keys(body || {}).forEach(k => fd.append(k, body[k]));
    await fetch(CART_BASE + path, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    window.location.reload();
}
function updateCartQty(itemType, itemId, sku, qty) { postCart('/api/cart/update', { item_type: itemType, item_id: itemId, sku: sku, quantity: qty }); }
function removeCartItem(itemType, itemId, sku) { postCart('/api/cart/remove', { item_type: itemType, item_id: itemId, sku: sku }); }
function clearCartAll() { postCart('/api/cart/clear', {}); }
</script>
</body>
</html>
