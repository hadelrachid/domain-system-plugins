<?php
/** @var array<string, mixed> $cart */
/** @var array<string, mixed> $validation */
/** @var array<int, array<string, mixed>> $sellerGroups */
/** @var array<string, string> $prefillCustomer */
/** @var array<int, mixed> $gateways */
/** @var string $csrfToken */
/** @var string $baseUrl */
$items = is_array($validation['items'] ?? null) ? $validation['items'] : [];
$groups = is_array($sellerGroups ?? null) ? $sellerGroups : [];
$prefill = is_array($prefillCustomer ?? null) ? $prefillCustomer : [];
$subtotal = (float)($validation['subtotal'] ?? 0.0);
$shippingTotal = (float)($validation['shipping_total'] ?? 0.0);
$grandTotal = (float)($validation['total'] ?? ($subtotal + $shippingTotal));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Concluir Compra — Carrinho</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #0b0f17; color: #f8fafc; }
        .wrap { max-width: 900px; margin: 28px auto 48px; padding: 0 20px; }
        .back-link { display: inline-block; margin-bottom: 14px; color: #94a3b8; text-decoration: none; font-size: 13px; font-weight: 600; }
        .back-link:hover { color: #F0D060; }
        h1 { color: #F0D060; margin: 0 0 18px; }
        .card { background: #121826; border: 1px solid rgba(212,175,55,0.25); border-radius: 12px; padding: 20px; margin-bottom: 18px; }
        .seller-box { padding: 10px 0; border-bottom: 1px solid rgba(255,255,255,0.08); }
        .seller-box:last-of-type { border-bottom: none; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
        label { display: block; font-size: 12px; color: #94a3b8; margin-bottom: 4px; }
        input, select { width: 100%; box-sizing: border-box; background: #0b0f17; color: #fff; border: 1px solid rgba(255,255,255,0.18); border-radius: 6px; padding: 10px 12px; }
        .btn-primary { width: 100%; background: linear-gradient(135deg,#F0D060,#D4AF37); color: #0b0f17; font-weight: 800; border: none; padding: 14px; border-radius: 8px; cursor: pointer; font-size: 16px; }
        #checkout-feedback { display: none; padding: 12px 16px; border-radius: 8px; margin-top: 12px; font-size: 13px; }
        #pix-panel { display: none; text-align: center; }
        #pix-panel img { max-width: 240px; border-radius: 8px; background: #fff; padding: 8px; margin: 12px auto; display: block; }
        #pix-panel textarea { width: 100%; box-sizing: border-box; background: #0b0f17; color: #F0D060; border: 1px solid rgba(212,175,55,0.35); border-radius: 6px; padding: 10px; font-family: monospace; font-size: 12px; }
    </style>
</head>
<body>
<div class="wrap">
    <a class="back-link" href="<?= htmlspecialchars($baseUrl . '/carrinho') ?>">← Voltar ao Carrinho</a>
    <h1>Concluir Compra</h1>

    <div class="card">
        <h3 style="margin-top:0;">Resumo por Vendedor (<?= count($items) ?> item(ns) • <?= count($groups) ?> vendedor(es))</h3>
        <?php foreach ($groups as $grp): ?>
            <div class="seller-box">
                <div style="font-size:13px; font-weight:700; color:#F0D060; margin-bottom:6px;">
                    🏪 <?= htmlspecialchars((string)$grp['seller_name']) ?>
                    <span style="color:#94a3b8; font-weight:400;">— Subtotal: R$ <?= number_format((float)$grp['seller_total'], 2, ',', '.') ?></span>
                </div>
                <?php foreach ($grp['items'] as $it): ?>
                    <div style="display:flex; justify-content:space-between; padding:4px 0; font-size:13px;">
                        <span><?= (int)$it['quantity'] ?>x <?= htmlspecialchars((string)$it['title']) ?><?= !empty($it['sku']) ? ' (' . htmlspecialchars((string)$it['sku']) . ')' : '' ?></span>
                        <strong>R$ <?= number_format((float)$it['subtotal'], 2, ',', '.') ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <div style="display:flex; justify-content:space-between; padding-top:8px; font-size:14px; color:#94a3b8;">
            <span>Frete Total</span>
            <strong><?= $shippingTotal > 0 ? ('R$ ' . number_format($shippingTotal, 2, ',', '.')) : 'Grátis' ?></strong>
        </div>
        <div style="display:flex; justify-content:space-between; padding-top:10px; font-size:20px; color:#F0D060;">
            <strong>Total a Pagar</strong>
            <strong>R$ <?= number_format($grandTotal, 2, ',', '.') ?></strong>
        </div>
    </div>

    <form id="cart-checkout-form" class="card">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
        <h3 style="margin-top:0;">Dados do Comprador &amp; Entrega</h3>
        <div class="grid">
            <div><label>Nome completo</label><input name="customer_name" value="<?= htmlspecialchars($prefill['name'] ?? '') ?>" required></div>
            <div><label>E-mail</label><input type="email" name="customer_email" value="<?= htmlspecialchars($prefill['email'] ?? '') ?>" required></div>
            <div><label>CPF</label><input name="customer_cpf" value="<?= htmlspecialchars($prefill['cpf'] ?? '') ?>" required></div>
            <div><label>Telefone</label><input name="customer_phone" value="<?= htmlspecialchars($prefill['phone'] ?? '') ?>"></div>
            <div><label>CEP</label><input name="shipping_zip" value="<?= htmlspecialchars($prefill['zip'] ?? '') ?>" required></div>
            <div><label>Endereço</label><input name="shipping_street" value="<?= htmlspecialchars($prefill['street'] ?? '') ?>" required></div>
            <div><label>Número</label><input name="shipping_number" value="<?= htmlspecialchars($prefill['number'] ?? '') ?>" required></div>
            <div><label>Bairro</label><input name="shipping_neighborhood" value="<?= htmlspecialchars($prefill['neighborhood'] ?? '') ?>"></div>
            <div><label>Cidade</label><input name="shipping_city" value="<?= htmlspecialchars($prefill['city'] ?? '') ?>" required></div>
            <div><label>UF</label><input name="shipping_state" maxlength="2" value="<?= htmlspecialchars($prefill['state'] ?? '') ?>" required></div>
        </div>

        <h3 style="margin-top:20px;">Pagamento</h3>
        <div class="grid" style="margin-bottom:18px;">
            <div>
                <label>Gateway</label>
                <select name="gateway" id="cart-gateway-select">
                    <?php foreach ($gateways as $gw): ?>
                        <option value="<?= htmlspecialchars((string)$gw->getId()) ?>"><?= htmlspecialchars((string)$gw->getTitle()) ?></option>
                    <?php endforeach; ?>
                    <?php if ($gateways === []): ?>
                        <option value="mercadopago">Mercado Pago</option>
                    <?php endif; ?>
                </select>
            </div>
            <div>
                <label>Método</label>
                <select name="payment_method" id="cart-method-select">
                    <option value="pix">PIX (Aprovação Imediata)</option>
                    <option value="checkout">Checkout Externo (Stripe / PayPal)</option>
                </select>
            </div>
        </div>

        <button type="submit" id="btn-submit-cart-checkout" class="btn-primary">Confirmar e Pagar R$ <?= number_format($grandTotal, 2, ',', '.') ?></button>
        <div id="checkout-feedback"></div>
    </form>

    <div id="pix-panel" class="card">
        <h3 style="color:#F0D060; margin-top:0;">📱 Pague com PIX para Confirmar</h3>
        <p style="color:#94a3b8; font-size:13px;">Escaneie o QR Code ou copie o código abaixo. A confirmação acontece automaticamente.</p>
        <img id="pix-qr-img" src="" alt="QR Code PIX" style="display:none;">
        <textarea id="pix-copy-text" rows="3" readonly></textarea>
        <button type="button" class="btn-primary" style="margin-top:12px;" onclick="copyCartPix()">📋 Copiar Código PIX</button>
        <p id="pix-poll-status" style="color:#94a3b8; font-size:13px; margin-top:12px;">⏳ Aguardando confirmação do pagamento...</p>
    </div>
</div>
<script>
const CART_BASE = <?= json_encode($baseUrl) ?>;
let cartPixPollTimer = null;

function copyCartPix() {
    const el = document.getElementById('pix-copy-text');
    if (el && el.value) {
        navigator.clipboard.writeText(el.value).catch(() => {});
    }
}

function startCartPixPolling(orderRef) {
    if (cartPixPollTimer) clearInterval(cartPixPollTimer);
    cartPixPollTimer = setInterval(async () => {
        try {
            const r = await fetch(CART_BASE + '/checkout/status/' + encodeURIComponent(orderRef), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const d = await r.json();
            if (d.paid && d.redirect_url) {
                clearInterval(cartPixPollTimer);
                window.location.href = d.redirect_url;
            }
        } catch (e) {}
    }, 4000);
}

document.getElementById('cart-checkout-form').addEventListener('submit', async function (e) {
    e.preventDefault();
    const fb = document.getElementById('checkout-feedback');
    const btn = document.getElementById('btn-submit-cart-checkout');
    fb.style.display = 'none';
    if (btn) btn.disabled = true;

    try {
        const res = await fetch(CART_BASE + '/checkout/carrinho/process', {
            method: 'POST',
            body: new FormData(this),
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();

        if (res.status === 401 && data.login_url) {
            window.location.href = data.login_url;
            return;
        }

        if (data.success && (data.pix_qr_code || data.pix_copia_e_cola)) {
            this.style.display = 'none';
            const panel = document.getElementById('pix-panel');
            panel.style.display = 'block';
            if (data.pix_qr_code) {
                const img = document.getElementById('pix-qr-img');
                img.src = data.pix_qr_code.startsWith('data:') ? data.pix_qr_code : ('data:image/png;base64,' + data.pix_qr_code);
                img.style.display = 'block';
            }
            if (data.pix_copia_e_cola) {
                document.getElementById('pix-copy-text').value = data.pix_copia_e_cola;
            }
            if (data.order_ref) {
                startCartPixPolling(data.order_ref);
            }
            return;
        }

        if (data.success && data.redirect_url) {
            window.location.href = data.redirect_url;
            return;
        }

        fb.style.display = 'block';
        fb.style.background = 'rgba(239,68,68,0.15)';
        fb.style.border = '1px solid rgba(239,68,68,0.45)';
        fb.style.color = '#fecaca';
        let html = '<strong>' + (data.message || 'Não foi possível processar o pagamento.') + '</strong>';
        if (Array.isArray(data.divergences) && data.divergences.length > 0) {
            html += '<ul style="margin:8px 0 8px 18px;">';
            data.divergences.forEach(function (div) {
                html += '<li>' + (div.message || div.code || 'Item divergente') + '</li>';
            });
            html += '</ul><a href="' + CART_BASE + '/carrinho" style="color:#F0D060;text-decoration:underline;">← Voltar ao Carrinho para revisar</a>';
        }
        fb.innerHTML = html;
    } catch (err) {
        fb.style.display = 'block';
        fb.style.background = 'rgba(239,68,68,0.15)';
        fb.textContent = 'Erro de conexão ao processar o checkout.';
    } finally {
        if (btn) btn.disabled = false;
    }
});
</script>
</body>
</html>
