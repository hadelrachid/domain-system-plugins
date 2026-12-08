<?php
/** @var string $baseUrl */
/** @var bool $breakerOn */
/** @var array<string, mixed> $state */
/** @var array<int, array<string, mixed>> $shipments */
/** @var string $csrfToken */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<div style="max-width: 1020px; margin: 28px auto; padding: 0 20px; color: #f8fafc; font-family: system-ui, -apple-system, sans-serif;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; margin-bottom: 22px;">
        <div>
            <h1 style="margin: 0; font-size: 24px; font-weight: 800; color: #F0D060;">🧪 Disjuntor de Teste &amp; Simulador AliExpress</h1>
            <p style="margin: 6px 0 0; font-size: 13.5px; color: #94a3b8;">
                Controle a porteira da API AliExpress para homologar compras reais (ex.: R$ 1,00), geração de rastreio e envio real de e-mails sem risco.
            </p>
        </div>
        <div id="sandbox-status-pill" style="padding: 10px 18px; border-radius: 999px; font-size: 13px; font-weight: 800; border: 1.5px solid <?= $breakerOn ? '#ef4444' : '#00d284' ?>; background: <?= $breakerOn ? 'rgba(239,68,68,0.16)' : 'rgba(0,210,132,0.16)' ?>; color: <?= $breakerOn ? '#fca5a5' : '#6ee7b7' ?>;">
            <?= $breakerOn ? '🔴 AliExpress OFFLINE (Modo Simulação)' : '🟢 AliExpress ONLINE (Produção Real)' ?>
        </div>
    </div>

    <!-- Card Principal do Disjuntor ON/OFF -->
    <div style="background: #121826; border: 2px solid <?= $breakerOn ? 'rgba(239,68,68,0.55)' : 'rgba(0,210,132,0.45)' ?>; border-radius: 14px; padding: 24px; margin-bottom: 22px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
            <div style="max-width: 620px;">
                <h2 style="margin: 0 0 8px; font-size: 18px; color: #fff;">⚡ Disjuntor da Porteira AliExpress</h2>
                <p style="margin: 0; font-size: 13.5px; color: #cbd5e1; line-height: 1.6;">
                    <strong>LIGAR (ON):</strong> Fecha a porteira da API real do AliExpress (sinal vermelho) e conecta automaticamente a <strong>API Genérica de Testes</strong>.<br>
                    <strong>DESLIGAR (OFF):</strong> Abre a porteira e restaura imediatamente a comunicação real com a API oficial do AliExpress (sinal verde).
                </p>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                <?php $curMode = (string)($sandboxMode ?? ($state['sandbox_mode'] ?? 'sandbox_full')); ?>
                <select id="sandbox-mode-select" style="padding: 11px 12px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.22); background: #0b0f17; color: #F0D060; font-weight: 700; font-size: 13px;">
                    <option value="sandbox_full" <?= $curMode === 'sandbox_full' ? 'selected' : '' ?>>🛡️ SANDBOX_FULL (Zero Cobrança Real)</option>
                    <option value="live_payment_test" <?= $curMode === 'live_payment_test' ? 'selected' : '' ?>>💳 LIVE_PAYMENT_TEST (Cobrança Real ≤ R$ 5,00)</option>
                </select>
                <button type="button" onclick="setSandboxBreaker(true)" style="padding: 12px 20px; border-radius: 10px; border: 1.5px solid #ef4444; background: <?= $breakerOn ? '#ef4444' : 'rgba(239,68,68,0.12)' ?>; color: <?= $breakerOn ? '#fff' : '#fca5a5' ?>; font-weight: 800; cursor: pointer; font-size: 14px;">
                    🔴 LIGAR (AliExpress Offline)
                </button>
                <button type="button" onclick="setSandboxBreaker(false)" style="padding: 12px 20px; border-radius: 10px; border: 1.5px solid #00d284; background: <?= !$breakerOn ? '#00d284' : 'rgba(0,210,132,0.12)' ?>; color: <?= !$breakerOn ? '#04130c' : '#6ee7b7' ?>; font-weight: 800; cursor: pointer; font-size: 14px;">
                    🟢 DESLIGAR (AliExpress Online)
                </button>
            </div>
        </div>
    </div>

    <!-- Criador de Produto de Teste (R$ 1,00 / Estilo Loja Física usando contrato do DomainDrop) -->
    <div style="background: #121826; border: 1px solid rgba(56,189,248,0.35); border-radius: 14px; padding: 24px; margin-bottom: 22px;">
        <h2 style="margin: 0 0 8px; font-size: 17px; color: #38bdf8;">🛍️ Criar Produto de Teste na Vitrine (R$ 1,00 / Loja Física)</h2>
        <p style="margin: 0 0 16px; font-size: 13px; color: #94a3b8;">
            Usa exatamente o contrato oficial de cards do DomainDrop para publicar um item de teste (ex.: <strong>R$ 1,00</strong>) e homologar compra real no Mercado Pago / PayPal / InfinitePay + e-mails para cliente e <code>contato@rachidd.com</code>.
        </p>
        <form id="sandbox-create-product-form" onsubmit="return createSandboxProduct(event)" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px;">
            <div>
                <label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">Título do Produto *</label>
                <input type="text" name="title" value="Item de Homologação RachidD (Teste R$ 1,00)" required style="width:100%; box-sizing:border-box; padding:10px 12px; border-radius:8px; border:1px solid rgba(255,255,255,0.18); background:#0b0f17; color:#fff;">
            </div>
            <div>
                <label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">Preço (R$) *</label>
                <input type="text" name="price_brl" value="1.00" required style="width:100%; box-sizing:border-box; padding:10px 12px; border-radius:8px; border:1px solid rgba(255,255,255,0.18); background:#0b0f17; color:#fff;">
            </div>
            <div>
                <label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">Vendedor Simulado</label>
                <input type="text" name="seller_name" value="Loja Teste RachidD" style="width:100%; box-sizing:border-box; padding:10px 12px; border-radius:8px; border:1px solid rgba(255,255,255,0.18); background:#0b0f17; color:#fff;">
            </div>
            <div>
                <label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">URL da Imagem (opcional)</label>
                <input type="text" name="image_url" placeholder="Deixe vazio para usar o logo padrão" style="width:100%; box-sizing:border-box; padding:10px 12px; border-radius:8px; border:1px solid rgba(255,255,255,0.18); background:#0b0f17; color:#fff;">
            </div>
            <div style="grid-column: 1 / -1;">
                <label style="display:block; font-size:12px; color:#cbd5e1; margin-bottom:4px;">Descrição</label>
                <textarea name="description" rows="2" style="width:100%; box-sizing:border-box; padding:10px 12px; border-radius:8px; border:1px solid rgba(255,255,255,0.18); background:#0b0f17; color:#fff;">Produto de teste para validar compra real de R$ 1,00, geração de código de rastreio e notificações por e-mail.</textarea>
            </div>
            <div style="grid-column: 1 / -1;">
                <button type="submit" style="padding: 11px 22px; border-radius: 8px; border: none; background: linear-gradient(135deg,#38bdf8,#0284c7); color: #04131c; font-weight: 800; cursor: pointer; font-size: 13.5px;">
                    ➕ Publicar Produto de Teste na Loja
                </button>
            </div>
        </form>

        <?php if (!empty($sandboxProducts)): ?>
            <div style="margin-top: 18px; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 14px; display: flex; flex-direction: column; gap: 8px;">
                <div style="font-size: 12px; font-weight: 700; color: #94a3b8;">Produtos de Teste Ativos na Vitrine (<?= count($sandboxProducts) ?>):</div>
                <?php foreach ($sandboxProducts as $sp): ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; padding: 10px 12px; border-radius: 8px; background: rgba(0,0,0,0.3);">
                        <div>
                            <strong style="color: #fff;"><?= $e($sp->title) ?></strong>
                            <span style="margin-left: 8px; color: #34d399; font-weight: 700;">R$ <?= number_format($sp->salePriceBrl, 2, ',', '.') ?></span>
                        </div>
                        <div style="display: flex; gap: 8px;">
                            <a href="<?= $e($baseUrl . '/produto/' . $sp->slug) ?>" target="_blank" style="padding: 6px 12px; border-radius: 6px; background: rgba(240,208,96,0.15); border: 1px solid rgba(240,208,96,0.4); color: #F0D060; text-decoration: none; font-size: 12px; font-weight: 700;">🔗 Abrir &amp; Comprar</a>
                            <button type="button" onclick="deleteSandboxProduct(<?= (int)$sp->id ?>)" style="padding: 6px 12px; border-radius: 6px; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.4); color: #fca5a5; cursor: pointer; font-size: 12px; font-weight: 700;">🗑️ Excluir</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Simulador da Esteira de Rastreios -->
    <div style="background: #121826; border: 1px solid rgba(212,175,55,0.28); border-radius: 14px; padding: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px;">
            <h2 style="margin: 0; font-size: 17px; color: #F0D060;">📦 Simulador de Pedidos &amp; Rastreios na Esteira</h2>
            <button type="button" onclick="runSandboxAction('', 'sync_all')" style="padding: 8px 14px; border-radius: 8px; border: 1px solid rgba(69,243,255,0.45); background: rgba(69,243,255,0.12); color: #45f3ff; font-weight: 700; cursor: pointer; font-size: 12.5px;">
                🔄 Rodar Sincronização em Lote Agora
            </button>
        </div>

        <div style="display: flex; gap: 10px; margin-bottom: 18px; flex-wrap: wrap;">
            <input type="text" id="sandbox-order-ref-input" placeholder="Cole o order_ref de um pedido pago (ex: ORD_2026...)" style="flex: 1; min-width: 240px; padding: 10px 12px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.18); background: #0b0f17; color: #fff; font-family: monospace;">
            <button type="button" onclick="runSandboxAction(document.getElementById('sandbox-order-ref-input').value, 'attach_code')" style="padding: 10px 16px; border-radius: 8px; border: none; background: linear-gradient(135deg,#F0D060,#D4AF37); color: #0b0f17; font-weight: 800; cursor: pointer; font-size: 13px;">
                📦 Gerar Rastreio &amp; Enviar E-mail
            </button>
            <button type="button" onclick="runSandboxAction(document.getElementById('sandbox-order-ref-input').value, 'advance')" style="padding: 10px 16px; border-radius: 8px; border: 1px solid #38bdf8; background: rgba(56,189,248,0.15); color: #38bdf8; font-weight: 800; cursor: pointer; font-size: 13px;">
                🚚 Avançar Etapa
            </button>
        </div>

        <?php if ($shipments === []): ?>
            <p style="color: #94a3b8; font-size: 13px; margin: 0;">Nenhum envio ativo com código de rastreio pendente no momento. Assim que concluir uma compra de teste (ex.: R$ 1,00), cole o <code>order_ref</code> acima para simular o vendedor enviando o código e avançar até a entrega (100%).</p>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 10px;">
                <?php foreach ($shipments as $sh): ?>
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 14px; border-radius: 10px; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.08);">
                        <div>
                            <strong style="color: #F0D060; font-family: monospace;"><?= $e($sh['order_ref'] ?? '') ?></strong>
                            <span style="margin-left: 8px; font-size: 12px; color: #45f3ff; font-family: monospace;"><?= $e($sh['tracking_code'] ?? '') ?></span>
                            <div style="font-size: 12px; color: #94a3b8; margin-top: 3px;">
                                Status: <strong style="color: #fff;"><?= $e($sh['status'] ?? '') ?></strong> • Cliente: <?= $e($sh['customer_email'] ?? '') ?>
                            </div>
                        </div>
                        <button type="button" onclick="runSandboxAction('<?= $e($sh['order_ref'] ?? '') ?>', 'advance')" style="padding: 8px 14px; border-radius: 8px; border: 1px solid #00d284; background: rgba(0,210,132,0.14); color: #6ee7b7; font-weight: 700; cursor: pointer; font-size: 12.5px;">
                            🚚 Avançar Etapa &rarr;
                        </button>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Toast Fixo (Sinal Vermelho = AliExpress Offline | Sinal Verde = AliExpress Online) -->
<div id="sandbox-toast" style="display: none; position: fixed; bottom: 24px; right: 24px; z-index: 99999; max-width: 460px; padding: 14px 20px; border-radius: 12px; font-size: 13.5px; font-weight: 700; box-shadow: 0 14px 36px rgba(0,0,0,0.55);"></div>

<script>
const SANDBOX_BASE = <?= json_encode($baseUrl) ?>;
const SANDBOX_CSRF = <?= json_encode($csrfToken) ?>;

function showSandboxToast(message, type) {
    const el = document.getElementById('sandbox-toast');
    if (!el) return;
    const isDanger = (type === 'danger' || type === 'error');
    el.style.background = isDanger ? '#7f1d1d' : '#064e3b';
    el.style.border = isDanger ? '2px solid #ef4444' : '2px solid #00d284';
    el.style.color = isDanger ? '#fecaca' : '#a7f3d0';
    el.textContent = message;
    el.style.display = 'block';
    clearTimeout(window.__sbToastTimer);
    window.__sbToastTimer = setTimeout(function () { el.style.display = 'none'; }, 6000);
}

async function setSandboxBreaker(turnOn) {
    const fd = new FormData();
    fd.append('csrf_token', SANDBOX_CSRF);
    fd.append('breaker_on', turnOn ? '1' : '0');
    const modeSel = document.getElementById('sandbox-mode-select');
    if (modeSel) fd.append('sandbox_mode', modeSel.value);
    try {
        const res = await fetch(SANDBOX_BASE + '/admin/dropship-sandbox/toggle', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        if (data && data.success) {
            showSandboxToast(data.toast_message, data.toast_type);
            setTimeout(function () { window.location.reload(); }, 1100);
        } else {
            showSandboxToast((data && data.message) || 'Falha ao alternar disjuntor.', 'danger');
        }
    } catch (e) {
        showSandboxToast('Erro de conexão ao alternar disjuntor.', 'danger');
    }
}

async function createSandboxProduct(e) {
    e.preventDefault();
    const form = e.target;
    const fd = new FormData(form);
    fd.append('csrf_token', SANDBOX_CSRF);
    try {
        const res = await fetch(SANDBOX_BASE + '/admin/dropship-sandbox/product/create', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        showSandboxToast((data && data.message) || 'Produto salvo.', (data && data.success) ? 'success' : 'danger');
        if (data && data.success) {
            setTimeout(function () { window.location.reload(); }, 1100);
        }
    } catch (err) {
        showSandboxToast('Erro de conexão ao criar produto de teste.', 'danger');
    }
    return false;
}

async function deleteSandboxProduct(productId) {
    const fd = new FormData();
    fd.append('csrf_token', SANDBOX_CSRF);
    fd.append('product_id', String(productId));
    try {
        const res = await fetch(SANDBOX_BASE + '/admin/dropship-sandbox/product/delete', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        showSandboxToast((data && data.message) || 'Produto removido.', (data && data.success) ? 'success' : 'danger');
        if (data && data.success) {
            setTimeout(function () { window.location.reload(); }, 900);
        }
    } catch (err) {
        showSandboxToast('Erro de conexão ao excluir produto de teste.', 'danger');
    }
}

async function runSandboxAction(orderRef, action) {
    const fd = new FormData();
    fd.append('csrf_token', SANDBOX_CSRF);
    fd.append('order_ref', String(orderRef || '').trim());
    fd.append('action', action);
    try {
        const res = await fetch(SANDBOX_BASE + '/admin/dropship-sandbox/advance', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        showSandboxToast((data && data.message) || 'Operação concluída.', (data && data.success) ? 'success' : 'danger');
        if (data && data.success) {
            setTimeout(function () { window.location.reload(); }, 1400);
        }
    } catch (e) {
        showSandboxToast('Erro de conexão ao simular etapa.', 'danger');
    }
}
</script>
