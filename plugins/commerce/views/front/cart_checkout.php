<?php
/** @var array<string, mixed> $cart */
/** @var array<string, mixed> $validation */
/** @var array<int, array<string, mixed>> $sellerGroups */
/** @var array<string, string> $prefillCustomer */
/** @var array<int, mixed> $gateways */
/** @var string $csrfToken */
/** @var string $baseUrl */
/** @var string $pixLogoUrl */
/** @var string $infinitePayLogoUrl */
$items = is_array($validation['items'] ?? null) ? $validation['items'] : [];
$groups = is_array($sellerGroups ?? null) ? $sellerGroups : [];
$prefill = is_array($prefillCustomer ?? null) ? $prefillCustomer : [];
$subtotal = (float)($validation['subtotal'] ?? 0.0);
$shippingTotal = (float)($validation['shipping_total'] ?? 0.0);
$grandTotal = (float)($validation['total'] ?? ($subtotal + $shippingTotal));
$pixLogo = trim((string)($pixLogoUrl ?? ''));
$infinitePayLogo = trim((string)($infinitePayLogoUrl ?? ''));
$activeCurrency = \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCurrency();
$activeCountry = \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCountry();
$addrProfile = \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::getAddressFieldProfile($activeCountry);
$pixAllowed = \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::isPixAllowed($activeCurrency);
$fmtPrice = static fn (float $v): string => \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::formatAmount($v, $activeCurrency);

$gwIds = [];
foreach ($gateways as $gw) {
    if (is_object($gw) && method_exists($gw, 'getId')) {
        $gwIds[] = strtolower((string)$gw->getId());
    }
}
// Fallback amigável caso nenhum gateway tenha sido retornado no ambiente local
$hasMercadoPago = $pixAllowed && ($gwIds === [] || in_array('mercadopago', $gwIds, true));
$hasPayPal = $gwIds === [] || in_array('paypal', $gwIds, true);
$hasStripe = in_array('stripe', $gwIds, true);
$hasInfinitePay = $pixAllowed && in_array('infinitepay', $gwIds, true);

// Seleção inicial padrão: PIX Brasil (se BRL) -> Stripe -> PayPal
if ($hasMercadoPago) {
    $defaultChoice = 'pix';
    $defaultGateway = 'mercadopago';
    $defaultMethod = 'pix';
} elseif ($hasStripe) {
    $defaultChoice = 'stripe';
    $defaultGateway = 'stripe';
    $defaultMethod = 'credit_card';
} else {
    $defaultChoice = 'paypal';
    $defaultGateway = 'paypal';
    $defaultMethod = 'paypal';
}
if ($hasMercadoPago) {
    $defaultChoice = 'pix';
    $defaultGateway = 'mercadopago';
    $defaultMethod = 'pix';
} elseif ($hasInfinitePay) {
    $defaultChoice = 'infinitepay';
    $defaultGateway = 'infinitepay';
    $defaultMethod = 'checkout_link';
} elseif ($hasPayPal) {
    $defaultChoice = 'paypal';
    $defaultGateway = 'paypal';
    $defaultMethod = 'paypal';
} elseif ($hasStripe) {
    $defaultChoice = 'stripe';
    $defaultGateway = 'stripe';
    $defaultMethod = 'credit_card';
}
?>
<section class="ds-cart-checkout-page">
    <style>
        .ds-cart-checkout-page { padding: 32px 16px 64px; color: #f8fafc; font-family: 'Inter', system-ui, -apple-system, sans-serif; }
        .ds-cart-checkout-page * { box-sizing: border-box; }
        .ds-co-wrap { max-width: 920px; margin: 0 auto; }
        .ds-co-back { display: inline-block; margin-bottom: 14px; color: #94a3b8; text-decoration: none; font-size: 13px; font-weight: 600; padding: 7px 12px; border-radius: 8px; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); }
        .ds-co-back:hover { color: #F0D060; border-color: #D4AF37; }
        .ds-cart-checkout-page h1 { color: #F0D060; margin: 0 0 18px; font-size: 26px; font-weight: 800; }
        .ds-co-card { background: #121826; border: 1px solid rgba(212,175,55,0.25); border-radius: 14px; padding: 22px; margin-bottom: 18px; box-shadow: 0 10px 30px rgba(0,0,0,0.35); }
        .ds-co-seller-box { padding: 10px 0; border-bottom: 1px solid rgba(255,255,255,0.08); }
        .ds-co-seller-box:last-of-type { border-bottom: none; }
        .ds-co-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; }
        .ds-co-card label { display: block; font-size: 12px; color: #94a3b8; margin-bottom: 4px; font-weight: 600; }
        .ds-co-card input[type="text"],
        .ds-co-card input[type="email"],
        .ds-co-card input[type="tel"] { width: 100%; background: #0b0f17; color: #fff; border: 1px solid rgba(255,255,255,0.18); border-radius: 8px; padding: 10px 12px; font-size: 14px; transition: border-color 0.2s; }
        .ds-co-card input:focus { outline: none; border-color: #D4AF37; }

        /* Botões Visuais de Pagamento com Logos */
        .ds-pay-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(195px, 1fr)); gap: 12px; margin-bottom: 16px; }
        .ds-pay-btn {
            position: relative;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 98px;
            padding: 14px 12px;
            border-radius: 12px;
            background: #0b0f17;
            border: 2px solid rgba(255,255,255,0.14);
            color: #f8fafc;
            cursor: pointer;
            text-align: center;
            transition: border-color 0.2s, background 0.2s, transform 0.15s, box-shadow 0.2s;
        }
        .ds-pay-btn:hover { border-color: rgba(212,175,55,0.65); transform: translateY(-1px); }
        .ds-pay-btn.is-active {
            border-color: #F0D060;
            background: rgba(212,175,55,0.11);
            box-shadow: 0 0 0 1px rgba(240,208,96,0.35), 0 8px 22px rgba(212,175,55,0.18);
        }
        .ds-pay-logo-wrap {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 34px;
            padding: 4px 10px;
            border-radius: 8px;
            background: rgba(255,255,255,0.95);
        }
        .ds-pay-logo-wrap.is-dark { background: rgba(0,189,174,0.12); border: 1px solid rgba(0,189,174,0.35); }
        .ds-pay-logo-img { height: 24px; max-height: 28px; width: auto; max-width: 130px; object-fit: contain; display: block; }
        .ds-pay-title { font-size: 13px; font-weight: 700; color: #fff; }
        .ds-pay-sub { font-size: 11px; color: #94a3b8; line-height: 1.3; }
        .ds-pay-badge {
            position: absolute;
            top: -9px;
            right: 10px;
            background: linear-gradient(135deg, #00d284, #059669);
            color: #04130c;
            font-size: 10px;
            font-weight: 800;
            padding: 2px 8px;
            border-radius: 999px;
            letter-spacing: 0.3px;
            text-transform: uppercase;
        }

        /* Sub-modalidades do Mercado Pago (Crédito / Débito / Boleto) */
        .ds-submethods {
            display: none;
            background: rgba(255,255,255,0.03);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 10px;
            padding: 14px;
            margin-bottom: 18px;
        }
        .ds-submethods.is-visible { display: block; }
        .ds-submethods-label { font-size: 12px; color: #cbd5e1; font-weight: 700; margin-bottom: 10px; }
        .ds-submethods-row { display: flex; flex-wrap: wrap; gap: 8px; }
        .ds-sub-pill {
            flex: 1;
            min-width: 150px;
            padding: 10px 14px;
            border-radius: 8px;
            background: #0b0f17;
            border: 1.5px solid rgba(255,255,255,0.16);
            color: #e2e8f0;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-align: center;
            transition: border-color 0.2s, background 0.2s;
        }
        .ds-sub-pill:hover { border-color: rgba(212,175,55,0.6); }
        .ds-sub-pill.is-active {
            border-color: #F0D060;
            background: rgba(212,175,55,0.14);
            color: #F0D060;
        }

        .ds-co-btn-primary { width: 100%; background: linear-gradient(135deg,#F0D060,#D4AF37); color: #0b0f17; font-weight: 800; border: none; padding: 15px; border-radius: 10px; cursor: pointer; font-size: 16px; box-shadow: 0 6px 22px rgba(212,175,55,0.3); transition: transform 0.15s; }
        .ds-co-btn-primary:hover:not(:disabled) { transform: translateY(-1px); }
        .ds-co-btn-primary:disabled { opacity: 0.65; cursor: not-allowed; }
        #checkout-feedback { display: none; padding: 12px 16px; border-radius: 8px; margin-top: 14px; font-size: 13px; }
    </style>

    <div class="ds-co-wrap">
        <a class="ds-co-back" href="<?= htmlspecialchars($baseUrl . '/carrinho') ?>">← Voltar ao Carrinho</a>
        <h1>Concluir Compra</h1>

        <div class="ds-co-card">
            <h3 style="margin-top:0; font-size:16px;">Resumo por Vendedor (<?= count($items) ?> item(ns) • <?= count($groups) ?> vendedor(es))</h3>
            <?php foreach ($groups as $grp): ?>
                <div class="ds-co-seller-box">
                    <div style="font-size:13px; font-weight:700; color:#F0D060; margin-bottom:6px;">
                        🏪 <?= htmlspecialchars((string)$grp['seller_name']) ?>
                        <span style="color:#94a3b8; font-weight:400;">— Subtotal: <?= htmlspecialchars($fmtPrice((float)$grp['seller_total'])) ?></span>
                    </div>
                    <?php foreach ($grp['items'] as $it): ?>
                        <div style="display:flex; justify-content:space-between; padding:4px 0; font-size:13px; gap:10px;">
                            <span><?= (int)$it['quantity'] ?>x <?= htmlspecialchars((string)$it['title']) ?><?= !empty($it['sku']) ? ' (' . htmlspecialchars((string)$it['sku']) . ')' : '' ?></span>
                            <strong style="white-space:nowrap;"><?= htmlspecialchars($fmtPrice((float)$it['subtotal'])) ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
            <div style="display:flex; justify-content:space-between; padding-top:10px; font-size:14px; color:#94a3b8;">
                <span>Frete Total</span>
                <strong><?= $shippingTotal > 0 ? htmlspecialchars($fmtPrice($shippingTotal)) : 'Grátis' ?></strong>
            </div>
            <div style="display:flex; justify-content:space-between; padding-top:10px; font-size:21px; color:#F0D060;">
                <strong>Total a Pagar</strong>
                <strong><?= htmlspecialchars($fmtPrice($grandTotal)) ?></strong>
            </div>
        </div>

        <form id="cart-checkout-form" class="ds-co-card">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="gateway" id="cart-gateway-input" value="<?= htmlspecialchars($defaultGateway) ?>">
            <input type="hidden" name="payment_method" id="cart-method-input" value="<?= htmlspecialchars($defaultMethod) ?>">
            <input type="hidden" name="shipping_country" value="<?= htmlspecialchars($addrProfile['country']) ?>">

            <h3 style="margin-top:0; font-size:16px;">Dados do Comprador &amp; Entrega</h3>
            <div class="ds-co-grid">
                <div><label>Nome completo (igual ao CPF)</label><input type="text" name="customer_name" placeholder="Nome completo sem abreviações" value="<?= htmlspecialchars($prefill['name'] ?? '') ?>" required></div>
                <div><label>E-mail</label><input type="email" name="customer_email" value="<?= htmlspecialchars($prefill['email'] ?? '') ?>" required></div>
                <div id="co-cpf-wrap" style="<?= $addrProfile['cpf_required'] ? '' : 'display:none;' ?>"><label>CPF</label><input type="text" name="customer_cpf" id="co-cpf" placeholder="000.000.000-00" value="<?= htmlspecialchars($prefill['cpf'] ?? '') ?>" <?= $addrProfile['cpf_required'] ? 'required' : '' ?>></div>
                <div style="<?= $addrProfile['cpf_required'] ? '' : 'display:none;' ?>"><label>Data de Nascimento (igual ao CPF)</label><input type="date" name="customer_birth_date" id="co-birth-date" value="<?= htmlspecialchars($prefill['birth_date'] ?? '') ?>" style="color-scheme: dark;" <?= $addrProfile['cpf_required'] ? 'required' : '' ?>></div>
                <div><label>Telefone / WhatsApp *</label><input type="tel" name="customer_phone" id="co-phone" placeholder="<?= htmlspecialchars($addrProfile['phone_placeholder']) ?>" value="<?= htmlspecialchars($prefill['phone'] ?? '') ?>" required></div>
                <div><label><?= htmlspecialchars($addrProfile['zip_label']) ?></label><input type="text" name="shipping_zip" id="co-zip" maxlength="<?= (int)$addrProfile['zip_maxlength'] ?>" placeholder="<?= htmlspecialchars($addrProfile['zip_placeholder']) ?>" value="<?= htmlspecialchars($prefill['zip'] ?? '') ?>" required></div>
                <div><label>Endereço</label><input type="text" name="shipping_street" id="co-street" value="<?= htmlspecialchars($prefill['street'] ?? '') ?>" required></div>
                <div><label>Número</label><input type="text" name="shipping_number" id="co-number" value="<?= htmlspecialchars($prefill['number'] ?? '') ?>" required></div>
                <div><label>Complemento</label><input type="text" name="shipping_complement" value="<?= htmlspecialchars($prefill['complement'] ?? '') ?>"></div>
                <div><label>Bairro<?= $addrProfile['neighborhood_required'] ? '' : ' (Opcional)' ?></label><input type="text" name="shipping_neighborhood" id="co-neighborhood" value="<?= htmlspecialchars($prefill['neighborhood'] ?? '') ?>" <?= $addrProfile['neighborhood_required'] ? 'required' : '' ?>></div>
                <div><label>Cidade</label><input type="text" name="shipping_city" id="co-city" value="<?= htmlspecialchars($prefill['city'] ?? '') ?>" required></div>
                <div><label><?= htmlspecialchars($addrProfile['state_label']) ?></label><input type="text" name="shipping_state" id="co-state" maxlength="<?= (int)$addrProfile['state_maxlength'] ?>" placeholder="<?= htmlspecialchars($addrProfile['state_placeholder']) ?>" value="<?= htmlspecialchars($prefill['state'] ?? '') ?>" <?= $addrProfile['state_required'] ? 'required' : '' ?>></div>
            </div>

            <h3 style="margin-top:24px; margin-bottom:14px; font-size:16px;">Escolha como deseja pagar</h3>
            <div class="ds-pay-grid" role="radiogroup" aria-label="Forma de pagamento">
                <?php if ($hasMercadoPago): ?>
                    <button type="button"
                            class="ds-pay-btn <?= $defaultChoice === 'pix' ? 'is-active' : '' ?>"
                            data-choice="pix"
                            data-gateway="mercadopago"
                            data-method="pix"
                            onclick="selectPaymentOption(this)">
                        <span class="ds-pay-badge">Instantâneo</span>
                        <span class="ds-pay-logo-wrap <?= $pixLogo !== '' ? '' : 'is-dark' ?>">
                            <?php if ($pixLogo !== ''): ?>
                                <img class="ds-pay-logo-img" src="<?= htmlspecialchars($pixLogo, ENT_QUOTES, 'UTF-8') ?>" alt="PIX Brasil">
                            <?php else: ?>
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="M12 2.5L16.8 7.3L14.9 9.2L12 6.3L9.1 9.2L7.2 7.3L12 2.5ZM12 21.5L7.2 16.7L9.1 14.8L12 17.7L14.9 14.8L16.8 16.7L12 21.5ZM2.5 12L7.3 7.2L9.2 9.1L6.3 12L9.2 14.9L7.3 16.8L2.5 12ZM21.5 12L16.7 16.8L14.8 14.9L17.7 12L14.8 9.1L16.7 7.2L21.5 12Z" fill="#00BDAE"/>
                                </svg>
                                <span style="margin-left:6px; font-weight:800; font-size:15px; color:#00BDAE; letter-spacing:0.5px;">PIX</span>
                            <?php endif; ?>
                        </span>
                        <span class="ds-pay-title">PIX Brasil</span>
                        <span class="ds-pay-sub">QR Code ou Copia e Cola</span>
                    </button>

                    <button type="button"
                            class="ds-pay-btn <?= $defaultChoice === 'mercadopago' ? 'is-active' : '' ?>"
                            data-choice="mercadopago"
                            data-gateway="mercadopago"
                            data-method="credit_card"
                            onclick="selectPaymentOption(this)">
                        <span class="ds-pay-logo-wrap">
                            <img class="ds-pay-logo-img" src="<?= htmlspecialchars($baseUrl . '/assets/img/payments/mercado-pago.png', ENT_QUOTES, 'UTF-8') ?>" alt="Mercado Pago">
                        </span>
                        <span class="ds-pay-title">Mercado Pago</span>
                        <span class="ds-pay-sub">Crédito 12x, Débito ou Boleto</span>
                    </button>
                <?php endif; ?>

                <?php if ($hasPayPal): ?>
                    <button type="button"
                            class="ds-pay-btn <?= $defaultChoice === 'paypal' ? 'is-active' : '' ?>"
                            data-choice="paypal"
                            data-gateway="paypal"
                            data-method="paypal"
                            onclick="selectPaymentOption(this)">
                        <span class="ds-pay-logo-wrap">
                            <img class="ds-pay-logo-img" src="<?= htmlspecialchars($baseUrl . '/assets/img/payments/paypal.png', ENT_QUOTES, 'UTF-8') ?>" alt="PayPal">
                        </span>
                        <span class="ds-pay-title">PayPal</span>
                        <span class="ds-pay-sub">Saldo ou Cartão Internacional</span>
                    </button>
                <?php endif; ?>

                <?php if ($hasInfinitePay): ?>
                    <button type="button"
                            class="ds-pay-btn <?= $defaultChoice === 'infinitepay' ? 'is-active' : '' ?>"
                            data-choice="infinitepay"
                            data-gateway="infinitepay"
                            data-method="checkout_link"
                            onclick="selectPaymentOption(this)">
                        <span class="ds-pay-logo-wrap <?= $infinitePayLogo !== '' ? '' : 'is-dark' ?>">
                            <?php if ($infinitePayLogo !== ''): ?>
                                <img class="ds-pay-logo-img" src="<?= htmlspecialchars($infinitePayLogo, ENT_QUOTES, 'UTF-8') ?>" alt="InfinitePay">
                            <?php else: ?>
                                <span style="font-weight:800; font-size:14px; color:#a3e635; letter-spacing:0.3px;">InfinitePay</span>
                            <?php endif; ?>
                        </span>
                        <span class="ds-pay-title">InfinitePay</span>
                        <span class="ds-pay-sub">PIX ou Cartão em até 12x</span>
                    </button>
                <?php endif; ?>

                <?php if ($hasStripe): ?>
                    <button type="button"
                            class="ds-pay-btn <?= $defaultChoice === 'stripe' ? 'is-active' : '' ?>"
                            data-choice="stripe"
                            data-gateway="stripe"
                            data-method="credit_card"
                            onclick="selectPaymentOption(this)">
                        <span class="ds-pay-logo-wrap">
                            <img class="ds-pay-logo-img" src="<?= htmlspecialchars($baseUrl . '/assets/img/payments/stripe.png', ENT_QUOTES, 'UTF-8') ?>" alt="Stripe">
                        </span>
                        <span class="ds-pay-title">Stripe</span>
                        <span class="ds-pay-sub">Cartão de Crédito / Débito</span>
                    </button>
                <?php endif; ?>
            </div>

            <!-- Sub-modalidades exibidas quando Mercado Pago é selecionado -->
            <div id="mp-submethods" class="ds-submethods">
                <div class="ds-submethods-label">Selecione a modalidade no Mercado Pago:</div>
                <div class="ds-submethods-row">
                    <button type="button" class="ds-sub-pill is-active" data-method="credit_card" onclick="selectMpSubMethod(this)">💳 Cartão de Crédito (até 12x)</button>
                    <button type="button" class="ds-sub-pill" data-method="debit_card" onclick="selectMpSubMethod(this)">💳 Cartão de Débito</button>
                    <button type="button" class="ds-sub-pill" data-method="boleto" onclick="selectMpSubMethod(this)">📄 Boleto Bancário</button>
                </div>
            </div>

            <button type="submit" id="btn-submit-cart-checkout" class="ds-co-btn-primary">
                Confirmar e Pagar <?= htmlspecialchars($fmtPrice($grandTotal)) ?>
            </button>
            <div id="checkout-feedback"></div>
        </form>
    </div>
</section>
<script>
document.title = 'Concluir Compra — Loja';
const CART_BASE = <?= json_encode($baseUrl) ?>;
const DS_IS_BR = <?= $addrProfile['is_br'] ? 'true' : 'false' ?>;
let selectedMpSubMethod = 'credit_card';

function selectPaymentOption(btn) {
    document.querySelectorAll('.ds-pay-btn').forEach(function (el) {
        el.classList.remove('is-active');
    });
    btn.classList.add('is-active');

    const choice = btn.getAttribute('data-choice') || 'pix';
    const gw = btn.getAttribute('data-gateway') || 'mercadopago';
    let method = btn.getAttribute('data-method') || 'pix';
    const mpBox = document.getElementById('mp-submethods');

    if (choice === 'mercadopago') {
        if (mpBox) mpBox.classList.add('is-visible');
        method = selectedMpSubMethod || 'credit_card';
    } else {
        if (mpBox) mpBox.classList.remove('is-visible');
    }

    // CPF só é obrigatório no Brasil para gateways locais (Mercado Pago / InfinitePay)
    const cpfWrap = document.getElementById('co-cpf-wrap');
    const cpfInput = document.getElementById('co-cpf');
    const needsCpf = DS_IS_BR && (gw === 'mercadopago' || gw === 'infinitepay');
    if (cpfWrap) cpfWrap.style.display = needsCpf ? '' : 'none';
    if (cpfInput) cpfInput.required = needsCpf;

    document.getElementById('cart-gateway-input').value = gw;
    document.getElementById('cart-method-input').value = method;
}

function selectMpSubMethod(btn) {
    document.querySelectorAll('.ds-sub-pill').forEach(function (el) {
        el.classList.remove('is-active');
    });
    btn.classList.add('is-active');
    selectedMpSubMethod = btn.getAttribute('data-method') || 'credit_card';
    document.getElementById('cart-gateway-input').value = 'mercadopago';
    document.getElementById('cart-method-input').value = selectedMpSubMethod;
}

// Autopreenchimento de endereço por CEP (ViaCEP — apenas Brasil)
(function () {
    if (!DS_IS_BR) return;
    const zipEl = document.getElementById('co-zip');
    if (!zipEl) return;
    zipEl.addEventListener('blur', async function () {
        const clean = (zipEl.value || '').replace(/\D/g, '');
        if (clean.length !== 8) return;
        try {
            const res = await fetch('https://viacep.com.br/ws/' + clean + '/json/');
            const data = await res.json();
            if (data && !data.erro) {
                const st = document.getElementById('co-street');
                const nb = document.getElementById('co-neighborhood');
                const ct = document.getElementById('co-city');
                const uf = document.getElementById('co-state');
                if (st && !st.value && data.logradouro) st.value = data.logradouro;
                if (nb && !nb.value && data.bairro) nb.value = data.bairro;
                if (ct && !ct.value && data.localidade) ct.value = data.localidade;
                if (uf && !uf.value && data.uf) uf.value = data.uf;
            }
        } catch (e) {}
    });
})();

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

        if (data.success && (data.pix_qr_code || data.pix_copia_e_cola || data.boleto_url) && data.success_url) {
            window.location.href = data.success_url;
            return;
        }

        if (data.success && data.redirect_url) {
            window.location.href = data.redirect_url;
            return;
        }

        const escHtml = function (s) {
            return String(s || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        };
        fb.style.display = 'block';
        fb.style.background = 'rgba(239,68,68,0.15)';
        fb.style.border = '1px solid rgba(239,68,68,0.45)';
        fb.style.color = '#fecaca';
        let html = '<strong>' + escHtml(data.message || 'Não foi possível processar o pagamento.') + '</strong>';
        if (Array.isArray(data.divergences) && data.divergences.length > 0) {
            html += '<ul style="margin:8px 0 8px 18px;">';
            data.divergences.forEach(function (div) {
                html += '<li>' + escHtml(div.message || div.code || 'Item divergente') + '</li>';
            });
            html += '</ul><a href="' + escHtml(CART_BASE + '/carrinho') + '" style="color:#F0D060;text-decoration:underline;">← Voltar ao Carrinho para revisar</a>';
        }
        fb.innerHTML = html;
    } catch (err) {
        fb.style.display = 'block';
        fb.style.background = 'rgba(239,68,68,0.15)';
        fb.style.color = '#fecaca';
        fb.textContent = 'Erro de conexão ao processar o checkout.';
    } finally {
        if (btn) btn.disabled = false;
    }
});
</script>
