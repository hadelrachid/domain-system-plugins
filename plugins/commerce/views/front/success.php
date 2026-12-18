<?php

declare(strict_types=1);

/**
 * View Pública: Confirmação de Pedido e Pagamento Aprovado (Commerce / Dropshipping).
 *
 * @var string $baseUrl
 * @var array<string, mixed> $order
 * @var array<string, mixed>|null $item
 * @var array<string, mixed>|null $dropshipOrder
 */
$baseUrl = $baseUrl ?? '';
$orderRef = htmlspecialchars((string)($order['order_ref'] ?? ''));
$total = number_format((float)($order['total'] ?? 0.0), 2, ',', '.');
$itemTitle = htmlspecialchars((string)($item['title'] ?? 'Produto Internacional'));
$itemImage = htmlspecialchars((string)($item['image'] ?? ''));
$orderMeta = [];
if (!empty($order['metadata_json']) && is_string($order['metadata_json'])) {
    $decodedMeta = json_decode($order['metadata_json'], true);
    if (is_array($decodedMeta)) {
        $orderMeta = $decodedMeta;
    }
}
$customerName = htmlspecialchars((string)($dropshipOrder['customer_name'] ?? ($orderMeta['customer_name'] ?? ($order['customer_name'] ?? 'Cliente'))));
$shipping = $dropshipOrder['shipping_address'] ?? ($orderMeta['shipping_address'] ?? null);
if (is_string($shipping)) {
    $shipping = json_decode($shipping, true);
}
$orderItemsList = is_array($orderItems ?? null) ? $orderItems : [];
$orderStatus = strtolower(trim((string)($order['status'] ?? 'pending')));
$isPaid = ($orderStatus === 'paid');
$isFailed = in_array($orderStatus, ['failed', 'cancelled', 'refunded'], true);
?>
<section class="ds-success-page">
    <style>
        .ds-success-page {
            --bg-body: #06090e;
            --bg-card: #0f141c;
            --accent-green: #00d284;
            --accent-gold: #F0D060;
            --border-color: rgba(212, 175, 55, 0.25);
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
            padding: 40px 16px 64px;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            color: var(--text-main);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }
        .ds-success-page * { box-sizing: border-box; }
        .success-box { max-width: 680px; width: 100%; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 14px; padding: 36px 30px; box-shadow: 0 20px 50px rgba(0,0,0,0.6); }
        .success-badge { width: 72px; height: 72px; background: rgba(0,210,132,0.15); border: 2px solid var(--accent-green); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 34px; margin: 0 auto 20px auto; color: var(--accent-green); box-shadow: 0 0 24px rgba(0,210,132,0.3); }
        .order-title { text-align: center; font-size: 26px; font-weight: 800; color: #fff; margin-bottom: 8px; }
        .order-subtitle { text-align: center; color: var(--text-muted); font-size: 14px; margin-bottom: 28px; line-height: 1.5; }
        .info-card { background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 20px; margin-bottom: 22px; }
        .info-row { display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px solid rgba(255,255,255,0.05); font-size: 14px; }
        .info-row:last-child { border-bottom: none; }
        .btn-continue { display: block; width: 100%; text-align: center; background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); color: #0b0f17; font-weight: 800; font-size: 15px; padding: 14px 20px; border-radius: 8px; text-decoration: none; text-transform: uppercase; letter-spacing: 0.5px; box-shadow: 0 4px 20px rgba(212,175,55,0.35); transition: transform 0.2s; margin-top: 24px; }
        .btn-continue:hover { transform: translateY(-2px); }
    </style>

    <div class="success-box">
        <?php if ($isPaid): ?>
            <div class="success-badge">✓</div>
            <h1 class="order-title">Pagamento Aprovado!</h1>
            <p class="order-subtitle">
                Obrigado, <strong><?= $customerName ?></strong>! Seu pedido na <strong>RachidD.com</strong> foi confirmado e nossa curadoria já acionou o fornecedor para envio com rastreio e garantia de entrega.
            </p>
        <?php elseif ($isFailed): ?>
            <div class="success-badge" style="background: rgba(239,68,68,0.15); border-color: #ef4444; color: #ef4444; box-shadow: 0 0 24px rgba(239,68,68,0.25);">✕</div>
            <h1 class="order-title">Pagamento Não Concluído</h1>
            <p class="order-subtitle">
                Olá, <strong><?= $customerName ?></strong>. Este pedido consta como <strong><?= htmlspecialchars($orderStatus, ENT_QUOTES, 'UTF-8') ?></strong>. Caso tenha sido cancelado ou recusado, você pode tentar novamente pela loja.
            </p>
        <?php else: ?>
            <div class="success-badge" style="background: rgba(245,158,11,0.15); border-color: #f59e0b; color: #f59e0b; box-shadow: 0 0 24px rgba(245,158,11,0.25);">⏳</div>
            <h1 class="order-title">Aguardando Confirmação</h1>
            <p class="order-subtitle">
                Recebemos seu pedido, <strong><?= $customerName ?></strong>! Assim que a instituição financeira confirmar o pagamento, o envio será liberado automaticamente e você receberá um e-mail.
            </p>
            <?php
            $pp = is_array($pendingPayment ?? null) ? $pendingPayment : [];
            $ppPixQr = trim((string)($pp['pix_qr_code'] ?? ''));
            $ppPixCode = trim((string)($pp['pix_copia_e_cola'] ?? ''));
            $ppBoleto = trim((string)($pp['boleto_url'] ?? ''));
            $ppExpiresAt = trim((string)($pp['expires_at'] ?? ''));
            $csrfSuccess = (string)($csrfToken ?? '');
            if ($ppPixQr !== '' || $ppPixCode !== ''):
                $qrImgSrc = '';
                if ($ppPixQr !== '') {
                    $qrImgSrc = (str_starts_with($ppPixQr, 'http://') || str_starts_with($ppPixQr, 'https://') || str_starts_with($ppPixQr, 'data:'))
                        ? $ppPixQr
                        : ('data:image/png;base64,' . $ppPixQr);
                } elseif ($ppPixCode !== '') {
                    $qrImgSrc = 'https://api.qrserver.com/v1/create-qr-code/?size=240x240&margin=8&data=' . rawurlencode($ppPixCode);
                }
            ?>
                <div class="info-card" style="text-align:center; border-color: rgba(212,175,55,0.45);">
                    <h3 style="color: var(--accent-gold); margin: 0 0 6px;">📱 Pague com PIX (Pedido #<?= $orderRef ?>)</h3>
                    <div id="pix-countdown-badge" style="display:inline-block; margin-bottom:10px; padding:4px 12px; border-radius:999px; background:rgba(245,158,11,0.16); border:1px solid rgba(245,158,11,0.45); color:#fbbf24; font-size:12.5px; font-weight:700;">
                        ⏱️ Validade: 10 minutos
                    </div>
                    <div id="pix-active-block">
                        <p style="font-size:13px; color:var(--text-muted); margin:0 0 12px;">Escaneie o QR Code abaixo ou copie o código. Esta página atualiza automaticamente assim que o pagamento for confirmado.</p>
                        <?php if ($qrImgSrc !== ''): ?>
                            <img src="<?= htmlspecialchars($qrImgSrc, ENT_QUOTES, 'UTF-8') ?>" alt="QR Code PIX" style="max-width:220px; width:100%; background:#fff; padding:8px; border-radius:10px; margin:0 auto 12px; display:block;">
                        <?php endif; ?>
                        <?php if ($ppPixCode !== ''): ?>
                            <textarea id="success-pix-code" rows="3" readonly style="width:100%; background:#06090e; color:#F0D060; border:1px solid rgba(212,175,55,0.35); border-radius:8px; padding:10px; font-family:monospace; font-size:12px;"><?= htmlspecialchars($ppPixCode, ENT_QUOTES, 'UTF-8') ?></textarea>
                            <button type="button" onclick="(function(){var el=document.getElementById('success-pix-code');if(el){el.select();navigator.clipboard.writeText(el.value).catch(function(){document.execCommand('copy');});document.getElementById('success-pix-msg').textContent='✅ Código PIX copiado! Cole no app do seu banco.';}})()" class="btn-continue" style="margin-top:10px; border:none; cursor:pointer;">📋 Copiar Código PIX</button>
                        <?php endif; ?>
                        <div id="success-pix-msg" style="font-size:12px; color:#94a3b8; margin-top:10px;">⏳ Aguardando confirmação automática...</div>
                    </div>
                    <div id="pix-expired-block" style="display:none; padding:14px 10px;">
                        <p style="color:#fca5a5; font-size:14px; font-weight:700; margin:0 0 12px;">⏰ Este QR Code PIX expirou por segurança (limite de 10 minutos).</p>
                        <button type="button" id="btn-regenerate-pix" onclick="regenerateExpiredPix()" class="btn-continue" style="margin-top:4px; border:none; cursor:pointer;">🔄 Criar Outro QR Code PIX</button>
                        <div id="pix-regen-feedback" style="font-size:12px; color:#94a3b8; margin-top:8px;"></div>
                    </div>
                </div>
                <script>
                (function(){
                    var ref = <?= json_encode((string)($order['order_ref'] ?? '')) ?>;
                    var base = <?= json_encode($baseUrl) ?>;
                    var csrf = <?= json_encode($csrfSuccess) ?>;
                    var expiresIso = <?= json_encode($ppExpiresAt) ?>;
                    if (!ref) return;

                    var expiresMs = expiresIso ? Date.parse(expiresIso) : (Date.now() + 10 * 60 * 1000);
                    if (isNaN(expiresMs)) expiresMs = Date.now() + 10 * 60 * 1000;

                    var pollTimer = null;
                    var cdTimer = null;

                    function markExpired() {
                        if (pollTimer) clearInterval(pollTimer);
                        if (cdTimer) clearInterval(cdTimer);
                        var activeEl = document.getElementById('pix-active-block');
                        var expEl = document.getElementById('pix-expired-block');
                        var badge = document.getElementById('pix-countdown-badge');
                        if (activeEl) activeEl.style.display = 'none';
                        if (expEl) expEl.style.display = 'block';
                        if (badge) {
                            badge.style.background = 'rgba(239,68,68,0.16)';
                            badge.style.borderColor = 'rgba(239,68,68,0.5)';
                            badge.style.color = '#fca5a5';
                            badge.textContent = '⏰ PIX Expirado';
                        }
                    }

                    function tickCountdown() {
                        var rem = Math.floor((expiresMs - Date.now()) / 1000);
                        if (rem <= 0) {
                            markExpired();
                            return;
                        }
                        var m = String(Math.floor(rem / 60)).padStart(2, '0');
                        var s = String(rem % 60).padStart(2, '0');
                        var badge = document.getElementById('pix-countdown-badge');
                        if (badge) badge.textContent = '⏱️ Expira em ' + m + ':' + s;
                    }

                    function pollStatusNow() {
                        fetch(base + '/checkout/status/' + encodeURIComponent(ref), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                            .then(function(r){ return r.json(); })
                            .then(function(d){ if (d && d.paid) { if (pollTimer) clearInterval(pollTimer); if (cdTimer) clearInterval(cdTimer); window.location.reload(); } })
                            .catch(function(){});
                    }

                    tickCountdown();
                    pollStatusNow();
                    if (expiresMs > Date.now()) {
                        cdTimer = setInterval(tickCountdown, 1000);
                        pollTimer = setInterval(pollStatusNow, 4000);
                    }

                    window.regenerateExpiredPix = function () {
                        var btn = document.getElementById('btn-regenerate-pix');
                        var fb = document.getElementById('pix-regen-feedback');
                        if (btn) btn.disabled = true;
                        if (fb) fb.textContent = '⏳ Gerando novo QR Code PIX...';
                        var fd = new FormData();
                        fd.append('csrf_token', csrf);
                        fetch(base + '/checkout/pix/regenerate/' + encodeURIComponent(ref), {
                            method: 'POST',
                            body: fd,
                            headers: { 'X-Requested-With': 'XMLHttpRequest' }
                        })
                        .then(function(r){ return r.json(); })
                        .then(function(d){
                            if (d && d.success) {
                                window.location.reload();
                            } else {
                                if (btn) btn.disabled = false;
                                if (fb) fb.textContent = (d && d.message) ? d.message : 'Não foi possível gerar outro QR Code.';
                            }
                        })
                        .catch(function(){
                            if (btn) btn.disabled = false;
                            if (fb) fb.textContent = 'Erro de conexão ao gerar outro QR Code.';
                        });
                    };
                })();
                </script>
            <?php elseif ($ppBoleto !== ''): ?>
                <div class="info-card" style="text-align:center; border-color: rgba(212,175,55,0.45);">
                    <h3 style="color: var(--accent-gold); margin: 0 0 8px;">📄 Boleto Bancário Gerado</h3>
                    <p style="font-size:13px; color:var(--text-muted); margin:0 0 12px;">Clique abaixo para visualizar ou imprimir o seu boleto. A compensação ocorre em até 2 dias úteis.</p>
                    <a href="<?= htmlspecialchars($ppBoleto, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="btn-continue" style="margin-top:8px;">📄 Abrir / Imprimir Boleto ➔</a>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Detalhes do Pedido -->
        <div class="info-card">
            <?php if (count($orderItemsList) > 1): ?>
                <div style="margin-bottom: 16px; padding-bottom: 14px; border-bottom: 1px solid rgba(255,255,255,0.08);">
                    <div style="font-size: 13px; font-weight: 700; color: var(--accent-gold); margin-bottom: 8px;">Itens do Pedido (<?= count($orderItemsList) ?>):</div>
                    <?php foreach ($orderItemsList as $oItem): ?>
                        <div style="display:flex; justify-content:space-between; font-size:13px; padding:4px 0; color:#e2e8f0;">
                            <span><?= (int)($oItem['quantity'] ?? 1) ?>x <?= htmlspecialchars((string)($oItem['title'] ?? 'Produto')) ?><?= !empty($oItem['sku']) ? ' (' . htmlspecialchars((string)$oItem['sku']) . ')' : '' ?></span>
                            <strong style="color: var(--accent-green);">R$ <?= number_format((float)($oItem['subtotal'] ?? 0.0), 2, ',', '.') ?></strong>
                        </div>
                    <?php endforeach; ?>
                    <div style="display:flex; justify-content:space-between; margin-top:8px; padding-top:8px; border-top:1px solid rgba(255,255,255,0.08); font-size:14px;">
                        <span>Total Pago</span>
                        <strong style="color: var(--accent-green);">R$ <?= $total ?></strong>
                    </div>
                </div>
            <?php else: ?>
                <div style="display: flex; gap: 16px; align-items: center; margin-bottom: 16px; padding-bottom: 14px; border-bottom: 1px solid rgba(255,255,255,0.08);">
                    <?php if (!empty($itemImage)): ?>
                        <img src="<?= $itemImage ?>" alt="<?= $itemTitle ?>" style="width: 74px; height: 74px; object-fit: cover; border-radius: 8px; border: 1px solid rgba(255,255,255,0.1);">
                    <?php endif; ?>
                    <div>
                        <h3 style="font-size: 15px; font-weight: 700; color: #fff; margin-bottom: 4px;"><?= $itemTitle ?></h3>
                        <span style="font-size: 13px; color: var(--accent-green); font-weight: 700;">R$ <?= $total ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <div class="info-row">
                <span style="color: var(--text-muted);">Código do Pedido:</span>
                <span style="font-family: monospace; color: var(--accent-gold); font-weight: 700;"><?= $orderRef ?></span>
            </div>
            <div class="info-row">
                <span style="color: var(--text-muted);">Status do Pagamento:</span>
                <?php if ($isPaid): ?>
                    <span style="color: var(--accent-green); font-weight: 700;">● Aprovado</span>
                <?php elseif ($isFailed): ?>
                    <span style="color: #ef4444; font-weight: 700;">● Cancelado / Recusado</span>
                <?php else: ?>
                    <span style="color: #f59e0b; font-weight: 700;">● Aguardando Confirmação</span>
                <?php endif; ?>
            </div>
            <div class="info-row">
                <span style="color: var(--text-muted);">Status de Envio:</span>
                <span style="color: #60a5fa; font-weight: 600;"><?= $isPaid ? 'Em Separação no Fabricante' : 'Aguardando Aprovação Financeira' ?></span>
            </div>
            <div class="info-row">
                <span style="color: var(--text-muted);">Frete com Seguro:</span>
                <span style="color: #fff; font-weight: 600;">Curadoria AliExpress Brasil (Rastreado)</span>
            </div>
        </div>

        <!-- Endereço de Entrega -->
        <?php if (!empty($shipping) && is_array($shipping)): ?>
            <div class="info-card">
                <h4 style="font-size: 14px; font-weight: 700; color: #fff; margin-bottom: 10px; display: flex; align-items: center; gap: 8px;">
                    <span>📍</span> Endereço para Entrega
                </h4>
                <div style="font-size: 13px; color: #cbd5e1; line-height: 1.6;">
                    <strong><?= htmlspecialchars((string)($shipping['street'] ?? '')) ?>, <?= htmlspecialchars((string)($shipping['number'] ?? 'S/N')) ?></strong>
                    <?php if (!empty($shipping['complement'])): ?>
                        - <?= htmlspecialchars((string)$shipping['complement']) ?>
                    <?php endif; ?><br>
                    <?= htmlspecialchars((string)($shipping['neighborhood'] ?? '')) ?> - <?= htmlspecialchars((string)($shipping['city'] ?? '')) ?>/<?= htmlspecialchars((string)($shipping['state'] ?? '')) ?><br>
                    CEP: <?= htmlspecialchars((string)($shipping['zip'] ?? '')) ?>
                </div>
            </div>
        <?php endif; ?>

        <div style="background: rgba(69, 243, 255, 0.05); border: 1px solid rgba(69, 243, 255, 0.2); border-radius: 8px; padding: 14px 18px; font-size: 13px; color: #94a3b8; line-height: 1.5;">
            ℹ️ <strong>Rastreamento:</strong> O código de rastreio dos Correios será gerado e enviado para o seu e-mail e WhatsApp assim que o produto for postado pelo fabricante (geralmente em até 24 a 48 horas úteis).
        </div>

        <a href="<?= $baseUrl ?>/loja" class="btn-continue">
            Explorar Mais Ofertas na Loja ➔
        </a>
    </div>
</section>
<script>document.title = <?= json_encode('Pedido Confirmado | ' . html_entity_decode($orderRef, ENT_QUOTES, 'UTF-8') . ' — RachidD.com', JSON_UNESCAPED_UNICODE) ?>;</script>
<?php
$gcrMerchantId = isset($googleMerchantId) ? (int)$googleMerchantId : 0;
$gcrDeliveryDays = isset($googleReviewsDeliveryDays) ? max(1, min(60, (int)$googleReviewsDeliveryDays)) : 12;
$gcrEmail = trim((string)($order['customer_email'] ?? ($dropshipOrder['customer_email'] ?? '')));
$gcrOrderId = trim((string)($order['order_ref'] ?? ''));
$gcrCountry = strtoupper(trim((string)($shipping['country'] ?? 'BR')));
if (!preg_match('/^[A-Z]{2}$/', $gcrCountry)) {
    $gcrCountry = 'BR';
}
$gcrEstimatedDate = gmdate('Y-m-d', time() + ($gcrDeliveryDays * 86400));
if ($gcrMerchantId > 0 && !$isFailed && $gcrOrderId !== '' && filter_var($gcrEmail, FILTER_VALIDATE_EMAIL) !== false):
    $gcrPayload = [
        'merchant_id'             => $gcrMerchantId,
        'order_id'                => $gcrOrderId,
        'email'                   => $gcrEmail,
        'delivery_country'        => $gcrCountry,
        'estimated_delivery_date' => $gcrEstimatedDate,
    ];
?>
<script src="https://apis.google.com/js/platform.js?onload=renderOptIn" async defer></script>
<script>
window.renderOptIn = function() {
    if (!window.gapi || typeof window.gapi.load !== 'function') return;
    window.gapi.load('surveyoptin', function() {
        window.gapi.surveyoptin.render(<?= json_encode($gcrPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
    });
};
</script>
<?php endif; ?>
