<?php
/** @var array<string, mixed> $cart */
/** @var array<string, mixed> $validation */
/** @var string $csrfToken */
/** @var string $baseUrl */
$items = is_array($cart['items'] ?? null) ? $cart['items'] : [];
$divergences = is_array($validation['divergences'] ?? null) ? $validation['divergences'] : [];
$subtotal = (float)($cart['subtotal'] ?? 0.0);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meu Carrinho</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #0b0f17; color: #f8fafc; }
        .wrap { max-width: 960px; margin: 36px auto; padding: 0 20px; }
        h1 { color: #F0D060; margin-bottom: 20px; }
        .card { background: #121826; border: 1px solid rgba(212,175,55,0.25); border-radius: 12px; padding: 20px; margin-bottom: 18px; }
        .alert { background: rgba(239,68,68,0.12); border: 1px solid rgba(239,68,68,0.45); color: #fecaca; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; }
        .item { display: flex; gap: 16px; align-items: center; justify-content: space-between; padding: 14px 0; border-bottom: 1px solid rgba(255,255,255,0.08); flex-wrap: wrap; }
        .item:last-child { border-bottom: none; }
        .qty { display: inline-flex; align-items: center; gap: 8px; }
        .qty button, .btn-link { background: rgba(255,255,255,0.08); color: #fff; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 6px 12px; cursor: pointer; }
        .btn-primary { display: inline-block; background: linear-gradient(135deg,#F0D060,#D4AF37); color: #0b0f17; font-weight: 800; text-decoration: none; padding: 14px 26px; border-radius: 8px; border: none; cursor: pointer; }
        .muted { color: #94a3b8; font-size: 13px; }
        .summary { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>🛒 Meu Carrinho</h1>

    <?php if ($divergences !== []): ?>
        <div class="alert">
            <strong>Atenção antes de finalizar:</strong>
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
            <a class="btn-primary" href="<?= htmlspecialchars($baseUrl ?: '/') ?>">Continuar comprando</a>
        </div>
    <?php else: ?>
        <div class="card">
            <?php foreach ($items as $it): ?>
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

        <div class="card summary">
            <div>
                <div class="muted">Subtotal (<?= (int)($cart['total_quantity'] ?? 0) ?> item(ns))</div>
                <div style="font-size: 24px; font-weight: 800; color: #F0D060;">R$ <?= number_format($subtotal, 2, ',', '.') ?></div>
            </div>
            <div style="display: flex; gap: 10px; align-items: center;">
                <button type="button" class="btn-link" onclick="clearCartAll()">Limpar carrinho</button>
                <a class="btn-primary" href="<?= htmlspecialchars($baseUrl . '/checkout/carrinho') ?>">Finalizar Compra ➔</a>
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
