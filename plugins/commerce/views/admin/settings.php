<?php
/**
 * Configurações de Gateways de Pagamento - DomainCommerce
 *
 * @var string $baseUrl
 * @var array<object> $gateways
 * @var array<string, mixed> $settings
 * @var string $csrfToken
 * @var string|null $flash
 * @var string|null $error
 */
?>
<style>
.ds-gw-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    align-items: start;
}
.ds-gw-field {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 0;
}
.ds-gw-field--full {
    grid-column: 1 / -1;
}
.ds-gw-label {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    font-size: 0.84rem;
    font-weight: 600;
    color: #cbd5e1;
    line-height: 1.3;
    min-height: 22px;
}
.ds-gw-label small {
    font-size: 0.74rem;
    font-weight: 500;
    color: #64748b;
    font-family: monospace;
    white-space: nowrap;
}
.ds-gw-input {
    width: 100%;
    height: 42px;
    box-sizing: border-box;
    background: #151c28;
    border: 1px solid rgba(255, 255, 255, 0.16);
    border-radius: 7px;
    padding: 0 13px;
    color: #fff;
    font-family: monospace;
    font-size: 0.88rem;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.ds-gw-input:focus {
    outline: none;
    border-color: rgba(69, 243, 255, 0.6);
    box-shadow: 0 0 0 2px rgba(69, 243, 255, 0.14);
}
.ds-gw-pass-wrap {
    display: flex;
    align-items: stretch;
    height: 42px;
}
.ds-gw-pass-wrap .ds-gw-input {
    flex: 1;
    min-width: 0;
    height: 100%;
    border-right: none;
    border-top-right-radius: 0;
    border-bottom-right-radius: 0;
}
.ds-gw-eye {
    width: 44px;
    height: 42px;
    flex-shrink: 0;
    background: rgba(255, 255, 255, 0.06);
    border: 1px solid rgba(255, 255, 255, 0.16);
    border-left: 1px solid rgba(255, 255, 255, 0.08);
    border-top-right-radius: 7px;
    border-bottom-right-radius: 7px;
    cursor: pointer;
    font-size: 16px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #cbd5e1;
    transition: background 0.15s ease;
}
.ds-gw-eye:hover {
    background: rgba(255, 255, 255, 0.13);
}
@media (max-width: 780px) {
    .ds-gw-grid {
        grid-template-columns: 1fr;
    }
}
</style>
<div class="ds-commerce-settings" style="padding: 28px; max-width: 1100px; margin: 0 auto; color: #f8fafc; font-family: system-ui, -apple-system, sans-serif;">

    <!-- Cabeçalho -->
    <header style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 28px; flex-wrap: wrap; gap: 16px;">
        <div>
            <div style="font-size: 0.85rem; color: #94a3b8; margin-bottom: 4px;">
                <a href="<?= $baseUrl ?>/admin/commerce" style="color: #45f3ff; text-decoration: none;">&larr; Voltar ao Painel DomainCommerce</a>
            </div>
            <h1 style="font-size: 1.85rem; font-weight: 800; color: #fff; margin: 0; display: flex; align-items: center; gap: 10px;">
                <span>⚙️</span> Configurações de Pagamentos &amp; Gateways
            </h1>
            <p style="color: #94a3b8; margin: 6px 0 0 0; font-size: 0.95rem;">
                Conecte suas credenciais de produção e sandbox para Mercado Pago, PayPal, Stripe e outros provedores.
            </p>
        </div>
    </header>

    <?php 
    $flashText = is_array($flash ?? null) ? ($flash['msg'] ?? '') : (string)($flash ?? '');
    if ($flashText !== ''): 
    ?>
        <div style="background: rgba(0, 210, 132, 0.15); border: 1px solid rgba(0, 210, 132, 0.4); color: #00d284; padding: 14px 20px; border-radius: 8px; margin-bottom: 24px; font-size: 0.92rem;">
            ✓ <?= htmlspecialchars($flashText, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <?php 
    $errorText = is_array($error ?? null) ? ($error['msg'] ?? '') : (string)($error ?? '');
    if ($errorText !== ''): 
    ?>
        <div style="background: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.4); color: #ef4444; padding: 14px 20px; border-radius: 8px; margin-bottom: 24px; font-size: 0.92rem;">
            ⚠ <?= htmlspecialchars($errorText, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= $baseUrl ?>/admin/commerce/settings" style="display: flex; flex-direction: column; gap: 24px;">
        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">

        <!-- Bloco 1: Moeda Padrão -->
        <div style="background: #0f141c; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 24px;">
            <h2 style="font-size: 1.15rem; font-weight: 700; color: #fff; margin: 0 0 16px 0;">🌐 Moeda e Formatação</h2>
            <div style="max-width: 320px;">
                <label style="display: block; font-size: 0.85rem; color: #94a3b8; margin-bottom: 6px;">Moeda Base de Cobrança</label>
                <select name="active_currency" style="width: 100%; background: #151c28; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 10px 12px; color: #fff; font-size: 0.92rem;">
                    <option value="BRL" <?= ($settings['active_currency'] ?? 'BRL') === 'BRL' ? 'selected' : '' ?>>BRL - Real Brasileiro (R$)</option>
                    <option value="USD" <?= ($settings['active_currency'] ?? '') === 'USD' ? 'selected' : '' ?>>USD - Dólar Americano ($)</option>
                    <option value="EUR" <?= ($settings['active_currency'] ?? '') === 'EUR' ? 'selected' : '' ?>>EUR - Euro (€)</option>
                </select>
            </div>
        </div>

        <!-- Bloco 2: ⭐ Mercado Pago (Gateway Nativo Principal Oficial) -->
        <div style="background: #0f141c; border: 2px solid #00d284; border-radius: 12px; padding: 26px; box-shadow: 0 4px 20px rgba(0, 210, 132, 0.08);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 10px;">
                <h2 style="font-size: 1.25rem; font-weight: 800; color: #00d284; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <span>🇧🇷</span> ⭐ Mercado Pago (Motor Nativo Principal)
                </h2>
                <div style="display: flex; align-items: center; gap: 16px; flex-wrap: wrap;">
                    <?php $mpSandbox = !empty($settings['mercadopago_sandbox']); ?>
                    <div style="display: inline-flex; align-items: center; gap: 10px; background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 5px 10px; font-size: 0.85rem;">
                        <label style="display: inline-flex; align-items: center; gap: 5px; cursor: pointer; color: <?= $mpSandbox ? '#fbbf24' : '#94a3b8' ?>; font-weight: <?= $mpSandbox ? '700' : '400' ?>;">
                            <input type="radio" name="mercadopago_sandbox" value="1" <?= $mpSandbox ? 'checked' : '' ?>>
                            Sandbox (Testes)
                        </label>
                        <span style="color: rgba(255,255,255,0.15);">|</span>
                        <label style="display: inline-flex; align-items: center; gap: 5px; cursor: pointer; color: <?= !$mpSandbox ? '#00d284' : '#94a3b8' ?>; font-weight: <?= !$mpSandbox ? '700' : '400' ?>;">
                            <input type="radio" name="mercadopago_sandbox" value="0" <?= !$mpSandbox ? 'checked' : '' ?>>
                            Produção (Live)
                        </label>
                    </div>
                    <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.95rem; font-weight: 700; color: #00d284;">
                        <input type="checkbox" name="mercadopago_enabled" value="1" <?= !empty($settings['mercadopago_enabled']) ? 'checked' : '' ?>>
                        Ativar Mercado Pago
                    </label>
                </div>
            </div>
            <p style="font-size: 0.9rem; color: #cbd5e1; margin-bottom: 18px; line-height: 1.5;">
                Gateway de pagamento oficial e preferencial com API pública completa: <strong>Pix Instantâneo</strong> (com QR Code dinâmico e Copia-e-Cola), <strong>Cartão de Crédito nacional parcelado em até 12x</strong>, <strong>Boleto Bancário</strong> e <strong>Checkout Pro Oficial</strong> com proteção contra fraude.
            </p>

            <div class="ds-gw-grid">
                <div class="ds-gw-field">
                    <label class="ds-gw-label" for="mp_access_token_input">
                        <span>Access Token</span>
                        <small>APP_USR-... / TEST-...</small>
                    </label>
                    <div class="ds-gw-pass-wrap">
                        <input type="password" id="mp_access_token_input" name="mercadopago_access_token" class="ds-gw-input" value="<?= htmlspecialchars((string)($settings['mercadopago_access_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="APP_USR-... ou TEST-...">
                        <button type="button" class="ds-gw-eye" onclick="commTogglePass('mp_access_token_input', this)" title="Revelar ou ocultar token" aria-label="Mostrar ou ocultar token">👁️</button>
                    </div>
                    <div id="mp_token_status_box" style="margin-top: 2px; font-size: 0.83rem; display: none; padding: 8px 12px; border-radius: 6px;"></div>
                </div>
                <div class="ds-gw-field">
                    <label class="ds-gw-label" for="mp_public_key_input">
                        <span>Public Key</span>
                        <small>Chave Pública</small>
                    </label>
                    <input type="text" id="mp_public_key_input" name="mercadopago_public_key" class="ds-gw-input" value="<?= htmlspecialchars((string)($settings['mercadopago_public_key'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="APP_USR-... ou TEST-...">
                    <div id="mp_pubkey_status_box" style="margin-top: 2px; font-size: 0.83rem; display: none; padding: 8px 12px; border-radius: 6px;"></div>
                </div>
                <div class="ds-gw-field ds-gw-field--full">
                    <label class="ds-gw-label" for="mp_webhook_secret_input">
                        <span>Assinatura Secreta do Webhook (Opcional)</span>
                        <small>HMAC x-signature</small>
                    </label>
                    <div class="ds-gw-pass-wrap">
                        <input type="password" id="mp_webhook_secret_input" name="mercadopago_webhook_secret" class="ds-gw-input" value="<?= htmlspecialchars((string)($settings['mercadopago_webhook_secret'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Cole a Assinatura secreta exibida na tela de Webhooks do Mercado Pago">
                        <button type="button" class="ds-gw-eye" onclick="commTogglePass('mp_webhook_secret_input', this)" title="Revelar ou ocultar assinatura secreta" aria-label="Mostrar ou ocultar assinatura secreta">👁️</button>
                    </div>
                </div>
            </div>

            <!-- Botão de Teste em Tempo Real das Credenciais com Ícones Verde / Vermelho -->
            <div style="margin-top: 14px; display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                <button type="button" id="btn_test_mp" onclick="testMercadoPagoCredentials()" style="background: rgba(0, 210, 132, 0.12); color: #00d284; border: 1px solid #00d284; padding: 9px 18px; border-radius: 6px; font-weight: 700; font-size: 0.88rem; cursor: pointer; display: inline-flex; align-items: center; gap: 8px;">
                    <span>⚡</span> Testar Credenciais do Mercado Pago Agora
                </button>
                <span id="mp_test_spinner" style="display: none; font-size: 0.85rem; color: #94a3b8;">
                    ⏳ Conectando e validando com a API oficial do Mercado Pago...
                </span>
            </div>

            <div style="margin-top: 16px; background: rgba(0,0,0,0.3); padding: 14px 18px; border-radius: 8px; font-size: 0.85rem; color: #94a3b8; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <strong>URL de Webhook IPN / Notificações:</strong><br>
                    <code style="color: #45f3ff;"><?= $baseUrl ?>/webhook/payment/mercadopago</code>
                </div>
                <div>
                    <a href="https://www.mercadopago.com.br/developers/pt/reference" target="_blank" rel="noopener noreferrer" style="color: #00d284; text-decoration: none; font-size: 0.85rem; display: inline-flex; align-items: center; gap: 6px; border: 1px solid rgba(0, 210, 132, 0.4); padding: 6px 12px; border-radius: 6px; background: rgba(0, 210, 132, 0.08);">
                        <span>📖</span> Documentação Oficial Mercado Pago Developers &rarr;
                    </a>
                </div>
            </div>
        </div>

        <!-- Bloco 2.5: ⚡ InfinitePay (PIX Taxa Zero & Cartão em até 12x) -->
        <div style="background: #0f141c; border: 1px solid rgba(163, 230, 53, 0.45); border-radius: 12px; padding: 24px; box-shadow: 0 4px 20px rgba(163, 230, 53, 0.06);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
                <h2 style="font-size: 1.25rem; font-weight: 800; color: #a3e635; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <span>⚡</span> InfinitePay (PIX Taxa Zero &amp; Cartão até 12x)
                </h2>
                <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.95rem; font-weight: 700; color: #a3e635;">
                    <input type="checkbox" name="infinitepay_enabled" value="1" <?= !empty($settings['infinitepay_enabled']) ? 'checked' : '' ?>>
                    Ativar InfinitePay
                </label>
            </div>
            <p style="font-size: 0.9rem; color: #cbd5e1; margin-bottom: 18px; line-height: 1.5;">
                Checkout Integrado Oficial da InfinitePay com recebimento rápido em <strong>PIX (taxa zero)</strong> e <strong>Cartão de Crédito em até 12x</strong>. Ative <em>"Checkout Integrado"</em> no App InfinitePay &rarr; Vendas &rarr; Checkout &rarr; Configurações.
            </p>

            <div class="ds-gw-grid">
                <div class="ds-gw-field">
                    <label class="ds-gw-label" for="infinitepay_handle_input">
                        <span>InfiniteTag (Handle)</span>
                        <small>sem o símbolo $</small>
                    </label>
                    <input type="text" id="infinitepay_handle_input" name="infinitepay_handle" class="ds-gw-input" value="<?= htmlspecialchars((string)($settings['infinitepay_handle'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="ex: sualoja">
                </div>
                <div class="ds-gw-field">
                    <label class="ds-gw-label" for="infinitepay_api_key_input">
                        <span>API Key (Opcional / Recomendada)</span>
                        <small>inchk_...</small>
                    </label>
                    <div class="ds-gw-pass-wrap">
                        <input type="password" id="infinitepay_api_key_input" name="infinitepay_api_key" class="ds-gw-input" value="<?= htmlspecialchars((string)($settings['infinitepay_api_key'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="inchk_...">
                        <button type="button" class="ds-gw-eye" onclick="commTogglePass('infinitepay_api_key_input', this)" title="Revelar ou ocultar API Key" aria-label="Mostrar ou ocultar API Key">👁️</button>
                    </div>
                </div>
            </div>

            <div id="infinitepay_status_box" style="margin-top: 12px; font-size: 0.85rem; display: none; padding: 10px 14px; border-radius: 6px;"></div>

            <div style="margin-top: 14px; display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                <button type="button" id="btn_test_infinitepay" onclick="testInfinitePayCredentials()" style="background: rgba(163, 230, 53, 0.12); color: #a3e635; border: 1px solid #a3e635; padding: 9px 18px; border-radius: 6px; font-weight: 700; font-size: 0.88rem; cursor: pointer; display: inline-flex; align-items: center; gap: 8px;">
                    <span>⚡</span> Testar Conexão InfinitePay Agora
                </button>
            </div>

            <div style="margin-top: 16px; background: rgba(0,0,0,0.3); padding: 14px 18px; border-radius: 8px; font-size: 0.85rem; color: #94a3b8; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <strong>URL de Webhook InfinitePay:</strong><br>
                    <code style="color: #a3e635;"><?= $baseUrl ?>/webhook/payment/infinitepay</code>
                </div>
                <div>
                    <strong>URL de Retorno Automático:</strong><br>
                    <code style="color: #45f3ff;"><?= $baseUrl ?>/checkout/infinitepay/success</code>
                </div>
            </div>
        </div>

        <!-- Bloco 3: 🌎 PayPal (Gateway Global & Moeda Estrangeira) -->
        <div style="background: #0f141c; border: 1px solid rgba(69, 243, 255, 0.35); border-radius: 12px; padding: 24px; box-shadow: 0 4px 20px rgba(69, 243, 255, 0.05);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
                <h2 style="font-size: 1.25rem; font-weight: 800; color: #45f3ff; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <span>🌎</span> PayPal (Vendas Globais &amp; Moeda Estrangeira)
                </h2>
                <div style="display: flex; align-items: center; gap: 16px; flex-wrap: wrap;">
                    <?php $ppSandbox = (!isset($settings['paypal_sandbox']) || !empty($settings['paypal_sandbox'])); ?>
                    <div style="display: inline-flex; align-items: center; gap: 10px; background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 5px 10px; font-size: 0.85rem;">
                        <label style="display: inline-flex; align-items: center; gap: 5px; cursor: pointer; color: <?= $ppSandbox ? '#fbbf24' : '#94a3b8' ?>; font-weight: <?= $ppSandbox ? '700' : '400' ?>;">
                            <input type="radio" name="paypal_sandbox" value="1" <?= $ppSandbox ? 'checked' : '' ?>>
                            Sandbox (Testes)
                        </label>
                        <span style="color: rgba(255,255,255,0.15);">|</span>
                        <label style="display: inline-flex; align-items: center; gap: 5px; cursor: pointer; color: <?= !$ppSandbox ? '#00d284' : '#94a3b8' ?>; font-weight: <?= !$ppSandbox ? '700' : '400' ?>;">
                            <input type="radio" name="paypal_sandbox" value="0" <?= !$ppSandbox ? 'checked' : '' ?>>
                            Produção (Live)
                        </label>
                    </div>
                    <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.95rem; font-weight: 700; color: #45f3ff;">
                        <input type="checkbox" name="paypal_enabled" value="1" <?= !empty($settings['paypal_enabled']) ? 'checked' : '' ?>>
                        Ativar PayPal
                    </label>
                </div>
            </div>
            <p style="font-size: 0.9rem; color: #cbd5e1; margin-bottom: 18px; line-height: 1.5;">
                Permite que alunos do mundo inteiro paguem com saldo PayPal ou cartões internacionais. Conecte com suas credenciais obtidas no Portal de Desenvolvedores do PayPal.
            </p>

            <div class="ds-gw-grid">
                <div class="ds-gw-field">
                    <label class="ds-gw-label" for="pp_client_id_input">
                        <span>Client ID</span>
                        <small>Sandbox ou Live</small>
                    </label>
                    <input type="text" id="pp_client_id_input" name="paypal_client_id" class="ds-gw-input" value="<?= htmlspecialchars((string)($settings['paypal_client_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="BAA... ou Sandbox Client ID">
                </div>
                <div class="ds-gw-field">
                    <label class="ds-gw-label" for="pp_client_secret_input">
                        <span>Client Secret</span>
                        <small>Chave Secreta</small>
                    </label>
                    <div class="ds-gw-pass-wrap">
                        <input type="password" id="pp_client_secret_input" name="paypal_client_secret" class="ds-gw-input" value="<?= htmlspecialchars((string)($settings['paypal_client_secret'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="E... ou Live Secret">
                        <button type="button" class="ds-gw-eye" onclick="commTogglePass('pp_client_secret_input', this)" title="Revelar ou ocultar secret" aria-label="Mostrar ou ocultar secret">👁️</button>
                    </div>
                </div>
                <div class="ds-gw-field ds-gw-field--full">
                    <label class="ds-gw-label" for="pp_webhook_id_input">
                        <span>Webhook ID</span>
                        <small>Live Webhooks</small>
                    </label>
                    <input type="text" id="pp_webhook_id_input" name="paypal_webhook_id" class="ds-gw-input" value="<?= htmlspecialchars((string)($settings['paypal_webhook_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Ex: 5WH12345AB678901C">
                </div>
            </div>

            <div id="pp_status_box" style="margin-top: 12px; font-size: 0.85rem; display: none; padding: 10px 14px; border-radius: 6px;"></div>

            <div style="margin-top: 14px; display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                <button type="button" id="btn_test_paypal" onclick="testPayPalCredentials()" style="background: rgba(69, 243, 255, 0.12); color: #45f3ff; border: 1px solid #45f3ff; padding: 9px 18px; border-radius: 6px; font-weight: 700; font-size: 0.88rem; cursor: pointer; display: inline-flex; align-items: center; gap: 8px;">
                    <span>⚡</span> Testar Credenciais do PayPal Agora
                </button>
            </div>

            <div style="margin-top: 16px; background: rgba(0,0,0,0.3); padding: 14px 18px; border-radius: 8px; font-size: 0.85rem; color: #94a3b8; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <strong>URL de Webhook PayPal:</strong><br>
                    <code style="color: #45f3ff;"><?= $baseUrl ?>/webhook/payment/paypal</code>
                </div>
                <div>
                    <a href="https://developer.paypal.com/dashboard/applications" target="_blank" rel="noopener noreferrer" style="color: #45f3ff; text-decoration: none; font-size: 0.85rem; display: inline-flex; align-items: center; gap: 6px; border: 1px solid rgba(69, 243, 255, 0.4); padding: 6px 12px; border-radius: 6px; background: rgba(69, 243, 255, 0.08);">
                        <span>📖</span> Obter Chaves no PayPal Developer Dashboard &rarr;
                    </a>
                </div>
            </div>
        </div>

        <!-- Bloco 4: 💳 Stripe (Cartões Internacionais & Wallets) -->
        <div style="background: #0f141c; border: 1px solid rgba(192, 132, 252, 0.35); border-radius: 12px; padding: 24px; box-shadow: 0 4px 20px rgba(192, 132, 252, 0.05);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
                <h2 style="font-size: 1.25rem; font-weight: 800; color: #c084fc; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <span>💳</span> Stripe (Cartões Internacionais, Apple Pay &amp; Google Pay)
                </h2>
                <div style="display: flex; align-items: center; gap: 16px; flex-wrap: wrap;">
                    <?php $stSandbox = !empty($settings['stripe_sandbox']); ?>
                    <div style="display: inline-flex; align-items: center; gap: 10px; background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 5px 10px; font-size: 0.85rem;">
                        <label style="display: inline-flex; align-items: center; gap: 5px; cursor: pointer; color: <?= $stSandbox ? '#fbbf24' : '#94a3b8' ?>; font-weight: <?= $stSandbox ? '700' : '400' ?>;">
                            <input type="radio" name="stripe_sandbox" value="1" <?= $stSandbox ? 'checked' : '' ?>>
                            Sandbox (Teste)
                        </label>
                        <span style="color: rgba(255,255,255,0.15);">|</span>
                        <label style="display: inline-flex; align-items: center; gap: 5px; cursor: pointer; color: <?= !$stSandbox ? '#00d284' : '#94a3b8' ?>; font-weight: <?= !$stSandbox ? '700' : '400' ?>;">
                            <input type="radio" name="stripe_sandbox" value="0" <?= !$stSandbox ? 'checked' : '' ?>>
                            Produção (Live)
                        </label>
                    </div>
                    <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.95rem; font-weight: 700; color: #c084fc;">
                        <input type="checkbox" name="stripe_enabled" value="1" <?= !empty($settings['stripe_enabled']) ? 'checked' : '' ?>>
                        Ativar Stripe
                    </label>
                </div>
            </div>
            <p style="font-size: 0.9rem; color: #cbd5e1; margin-bottom: 18px; line-height: 1.5;">
                Checkout Session de alta conversão com suporte a cartões de crédito/débito globais, Apple Pay e Google Pay.
            </p>

            <div class="ds-gw-grid">
                <div class="ds-gw-field">
                    <label class="ds-gw-label" for="stripe_secret_key_input">
                        <span>Secret Key</span>
                        <small>rk_live_ / sk_live_ / sk_test_</small>
                    </label>
                    <div class="ds-gw-pass-wrap">
                        <input type="password" id="stripe_secret_key_input" name="stripe_secret_key" class="ds-gw-input" value="<?= htmlspecialchars((string)($settings['stripe_secret_key'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="rk_live_... ou sk_live_...">
                        <button type="button" class="ds-gw-eye" onclick="commTogglePass('stripe_secret_key_input', this)" title="Revelar ou ocultar chave" aria-label="Mostrar ou ocultar chave">👁️</button>
                    </div>
                </div>
                <div class="ds-gw-field">
                    <label class="ds-gw-label" for="stripe_publishable_key_input">
                        <span>Publishable Key</span>
                        <small>pk_live_ / pk_test_</small>
                    </label>
                    <input type="text" id="stripe_publishable_key_input" name="stripe_publishable_key" class="ds-gw-input" value="<?= htmlspecialchars((string)($settings['stripe_publishable_key'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="pk_live_... ou pk_test_...">
                </div>
                <div class="ds-gw-field ds-gw-field--full">
                    <label class="ds-gw-label" for="stripe_webhook_secret_input">
                        <span>Webhook Signing Secret</span>
                        <small>whsec_...</small>
                    </label>
                    <div class="ds-gw-pass-wrap">
                        <input type="password" id="stripe_webhook_secret_input" name="stripe_webhook_secret" class="ds-gw-input" value="<?= htmlspecialchars((string)($settings['stripe_webhook_secret'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="whsec_...">
                        <button type="button" class="ds-gw-eye" onclick="commTogglePass('stripe_webhook_secret_input', this)" title="Revelar ou ocultar webhook secret" aria-label="Mostrar ou ocultar webhook secret">👁️</button>
                    </div>
                </div>
            </div>

            <div id="stripe_status_box" style="margin-top: 12px; font-size: 0.85rem; display: none; padding: 10px 14px; border-radius: 6px;"></div>

            <div style="margin-top: 14px; display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                <button type="button" id="btn_test_stripe" onclick="testStripeCredentials()" style="background: rgba(192, 132, 252, 0.12); color: #c084fc; border: 1px solid #c084fc; padding: 9px 18px; border-radius: 6px; font-weight: 700; font-size: 0.88rem; cursor: pointer; display: inline-flex; align-items: center; gap: 8px;">
                    <span>⚡</span> Testar Chave Secreta do Stripe Agora
                </button>
            </div>

            <div style="margin-top: 16px; background: rgba(0,0,0,0.3); padding: 14px 18px; border-radius: 8px; font-size: 0.85rem; color: #94a3b8; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <strong>URL de Webhook Stripe:</strong><br>
                    <code style="color: #c084fc;"><?= $baseUrl ?>/webhook/payment/stripe</code>
                </div>
                <div>
                    <a href="https://dashboard.stripe.com/apikeys" target="_blank" rel="noopener noreferrer" style="color: #c084fc; text-decoration: none; font-size: 0.85rem; display: inline-flex; align-items: center; gap: 6px; border: 1px solid rgba(192, 132, 252, 0.4); padding: 6px 12px; border-radius: 6px; background: rgba(192, 132, 252, 0.08);">
                        <span>📖</span> Obter Chaves no Stripe Dashboard &rarr;
                    </a>
                </div>
            </div>
        </div>

        <!-- Bloco 5: Plataformas de Afiliados (Hotmart, Eduzz, Monetizze & ClickBank) -->
        <div style="background: #0f141c; border: 1px solid rgba(245, 158, 11, 0.35); border-radius: 12px; padding: 24px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
                <h2 style="font-size: 1.25rem; font-weight: 800; color: #fbbf24; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <span>🚀</span> Plataformas de Afiliados (Hotmart, Eduzz, Monetizze &amp; ClickBank)
                </h2>
                <span style="background: rgba(245, 158, 11, 0.15); color: #fbbf24; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 20px; border: 1px solid rgba(245, 158, 11, 0.3);">
                    AUTO-PROVISIONAMENTO DE ALUNOS
                </span>
            </div>
            <p style="font-size: 0.9rem; color: #94a3b8; margin-bottom: 22px; line-height: 1.6;">
                Venda seus cursos pelas maiores plataformas de afiliados do Brasil e do mundo. Ao receber a notificação de venda aprovada via Webhook, o <strong>DomainCommerce</strong> cria automaticamente o usuário do aluno na plataforma e o <strong>Academy</strong> libera a matrícula no mesmo segundo!
            </p>

            <div style="display: flex; flex-direction: column; gap: 20px;">
                <!-- 5.1 Hotmart -->
                <div style="background: rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 18px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                        <strong style="color: #f97316; font-size: 1rem;">🔥 Hotmart Webhook</strong>
                        <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.88rem; color: #cbd5e1;">
                            <input type="checkbox" name="hotmart_enabled" value="1" <?= !empty($settings['hotmart_enabled']) ? 'checked' : '' ?>>
                            Ativar Integração Hotmart
                        </label>
                    </div>
                    <div style="margin-bottom: 10px;">
                        <label style="display: block; font-size: 0.82rem; color: #94a3b8; margin-bottom: 4px;">Token de Segurança Hotmart (Hottok)</label>
                        <input type="text" name="hotmart_hottok" value="<?= htmlspecialchars((string)($settings['hotmart_hottok'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Cole o Hottok configurado na aba Webhook da Hotmart" style="width: 100%; box-sizing: border-box; background: #151c28; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 9px 12px; color: #fff; font-family: monospace;">
                    </div>
                    <div style="background: rgba(0,0,0,0.3); padding: 10px 14px; border-radius: 6px; font-size: 0.82rem; color: #64748b;">
                        <strong>URL do Webhook para cadastrar na Hotmart:</strong><br>
                        <code style="color: #f97316;"><?= $baseUrl ?>/webhook/payment/hotmart</code>
                    </div>
                </div>

                <!-- 5.2 Eduzz -->
                <div style="background: rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 18px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                        <strong style="color: #3b82f6; font-size: 1rem;">🔷 Eduzz Webhook (Nutror)</strong>
                        <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.88rem; color: #cbd5e1;">
                            <input type="checkbox" name="eduzz_enabled" value="1" <?= !empty($settings['eduzz_enabled']) ? 'checked' : '' ?>>
                            Ativar Integração Eduzz
                        </label>
                    </div>
                    <div style="margin-bottom: 10px;">
                        <label style="display: block; font-size: 0.82rem; color: #94a3b8; margin-bottom: 4px;">Public Key / Token Eduzz</label>
                        <input type="text" name="eduzz_token" value="<?= htmlspecialchars((string)($settings['eduzz_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Chave de API / Token de Webhook da Eduzz" style="width: 100%; box-sizing: border-box; background: #151c28; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 9px 12px; color: #fff; font-family: monospace;">
                    </div>
                    <div style="background: rgba(0,0,0,0.3); padding: 10px 14px; border-radius: 6px; font-size: 0.82rem; color: #64748b;">
                        <strong>URL do Webhook para cadastrar na Eduzz:</strong><br>
                        <code style="color: #3b82f6;"><?= $baseUrl ?>/webhook/payment/eduzz</code>
                    </div>
                </div>

                <!-- 5.3 Monetizze -->
                <div style="background: rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 18px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                        <strong style="color: #10b981; font-size: 1rem;">🟢 Monetizze Webhook / Postback</strong>
                        <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.88rem; color: #cbd5e1;">
                            <input type="checkbox" name="monetizze_enabled" value="1" <?= !empty($settings['monetizze_enabled']) ? 'checked' : '' ?>>
                            Ativar Integração Monetizze
                        </label>
                    </div>
                    <div style="margin-bottom: 10px;">
                        <label style="display: block; font-size: 0.82rem; color: #94a3b8; margin-bottom: 4px;">Chave Única Monetizze</label>
                        <input type="text" name="monetizze_chave_unica" value="<?= htmlspecialchars((string)($settings['monetizze_chave_unica'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Chave única presente nas configurações da sua conta Monetizze" style="width: 100%; box-sizing: border-box; background: #151c28; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 9px 12px; color: #fff; font-family: monospace;">
                    </div>
                    <div style="background: rgba(0,0,0,0.3); padding: 10px 14px; border-radius: 6px; font-size: 0.82rem; color: #64748b;">
                        <strong>URL do Webhook para cadastrar na Monetizze:</strong><br>
                        <code style="color: #10b981;"><?= $baseUrl ?>/webhook/payment/monetizze</code>
                    </div>
                </div>

                <!-- 5.4 ClickBank -->
                <div style="background: rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 18px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                        <strong style="color: #eab308; font-size: 1rem;">🟡 ClickBank Instant Notification (INS)</strong>
                        <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.88rem; color: #cbd5e1;">
                            <input type="checkbox" name="clickbank_enabled" value="1" <?= !empty($settings['clickbank_enabled']) ? 'checked' : '' ?>>
                            Ativar Integração ClickBank
                        </label>
                    </div>
                    <div style="margin-bottom: 10px;">
                        <label style="display: block; font-size: 0.82rem; color: #94a3b8; margin-bottom: 4px;">ClickBank Secret Key</label>
                        <input type="password" name="clickbank_secret" value="<?= htmlspecialchars((string)($settings['clickbank_secret'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="Secret Key configurada no painel My Account > My Site > INS" style="width: 100%; box-sizing: border-box; background: #151c28; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 9px 12px; color: #fff; font-family: monospace;">
                    </div>
                    <div style="background: rgba(0,0,0,0.3); padding: 10px 14px; border-radius: 6px; font-size: 0.82rem; color: #64748b;">
                        <strong>URL do Webhook para cadastrar na ClickBank:</strong><br>
                        <code style="color: #eab308;"><?= $baseUrl ?>/webhook/payment/clickbank</code>
                    </div>
                </div>
            </div>
        </div>

        <!-- CARD 6: ALERTAS DE VENDAS POR E-MAIL (NOTIFICAÇÕES DO LOJISTA) -->
        <?php
            $alertOnAttempt = array_key_exists('merchant_alert_on_attempt', $settings)
                ? !empty($settings['merchant_alert_on_attempt'])
                : true;
            $alertOnPaid = array_key_exists('merchant_alert_on_paid', $settings)
                ? !empty($settings['merchant_alert_on_paid'])
                : true;
            $smtpPort = (int)($settings['merchant_smtp_port'] ?? 465);
            if ($smtpPort <= 0) {
                $smtpPort = 465;
            }
        ?>
        <div style="background: rgba(15, 22, 32, 0.85); border: 1px solid rgba(56, 189, 248, 0.32); border-radius: 10px; padding: 24px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 14px; flex-wrap: wrap; gap: 10px;">
                <h2 style="font-size: 1.15rem; font-weight: 700; color: #38bdf8; margin: 0;">
                    📧 Alertas de Vendas por E-mail (Notificações do Lojista)
                </h2>
                <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.9rem; color: #f8fafc; font-weight: 600;">
                    <input type="checkbox" name="merchant_alert_enabled" id="merchant_alert_enabled_input" value="1" <?= !empty($settings['merchant_alert_enabled']) ? 'checked' : '' ?>>
                    Ativar Alertas por E-mail
                </label>
            </div>

            <p style="font-size: 0.85rem; color: #94a3b8; margin: 0 0 16px 0; line-height: 1.55;">
                Receba avisos instantâneos no seu <strong>Gmail</strong> (ou qualquer e-mail) sempre que um cliente tentar finalizar uma compra (gerar Pix, abrir checkout ou ter cartão recusado) e quando o pagamento for aprovado.
            </p>

            <div style="display: grid; gap: 14px;">
                <div>
                    <label style="display: block; font-size: 0.85rem; color: #cbd5e1; margin-bottom: 6px; font-weight: 600;">E-mail(s) de Destino para Alertas</label>
                    <input type="text" id="merchant_alert_emails_input" name="merchant_alert_emails" value="<?= htmlspecialchars((string)($settings['merchant_alert_emails'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="seuemail@gmail.com (pode separar vários por vírgula)" style="width: 100%; box-sizing: border-box; background: #151c28; border: 1px solid rgba(255,255,255,0.18); border-radius: 6px; padding: 10px 14px; color: #fff; font-family: monospace;">
                </div>

                <div style="display: flex; flex-wrap: wrap; gap: 18px; padding: 12px 14px; background: rgba(0,0,0,0.22); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px;">
                    <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.86rem; color: #f59e0b; font-weight: 600;">
                        <input type="checkbox" name="merchant_alert_on_attempt" value="1" <?= $alertOnAttempt ? 'checked' : '' ?>>
                        ⏳ Avisar a cada tentativa de compra (aguardando Pix/Checkout ou recusado)
                    </label>
                    <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.86rem; color: #00d284; font-weight: 600;">
                        <input type="checkbox" name="merchant_alert_on_paid" value="1" <?= $alertOnPaid ? 'checked' : '' ?>>
                        💰 Avisar a cada venda aprovada / pagamento concluído
                    </label>
                </div>

                <!-- Configuração SMTP de Disparo -->
                <div style="background: rgba(0,0,0,0.22); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 16px;">
                    <div style="font-size: 0.86rem; font-weight: 700; color: #e2e8f0; margin-bottom: 6px;">
                        🔐 Servidor SMTP de Disparo <span style="font-weight: 400; color: #94a3b8;">(opcional se já configurado no .env)</span>
                    </div>
                    <p style="font-size: 0.78rem; color: #94a3b8; margin: 0 0 14px 0; line-height: 1.5;">
                        <strong>Hostinger:</strong> Host <code style="color:#38bdf8;">smtp.hostinger.com</code>, Porta <code style="color:#38bdf8;">465</code> (SSL), Usuário <code style="color:#38bdf8;">contato@rachidd.com</code> e senha do e-mail.<br>
                        <strong>Gmail:</strong> Host <code style="color:#38bdf8;">smtp.gmail.com</code>, Porta <code style="color:#38bdf8;">587</code> (STARTTLS), seu e-mail Gmail e uma <strong>Senha de App</strong> do Google.
                    </p>

                    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 12px; margin-bottom: 12px;">
                        <div>
                            <label style="display: block; font-size: 0.8rem; color: #94a3b8; margin-bottom: 4px;">Host SMTP</label>
                            <input type="text" id="merchant_smtp_host_input" name="merchant_smtp_host" value="<?= htmlspecialchars((string)($settings['merchant_smtp_host'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="smtp.hostinger.com" style="width: 100%; box-sizing: border-box; background: #151c28; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 9px 12px; color: #fff; font-family: monospace;">
                        </div>
                        <div>
                            <label style="display: block; font-size: 0.8rem; color: #94a3b8; margin-bottom: 4px;">Porta (465 SSL / 587 TLS)</label>
                            <input type="number" id="merchant_smtp_port_input" name="merchant_smtp_port" value="<?= $smtpPort ?>" min="1" max="65535" style="width: 100%; box-sizing: border-box; background: #151c28; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 9px 12px; color: #fff; font-family: monospace;">
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                        <div>
                            <label style="display: block; font-size: 0.8rem; color: #94a3b8; margin-bottom: 4px;">Usuário / E-mail Remetente SMTP</label>
                            <input type="text" id="merchant_smtp_user_input" name="merchant_smtp_user" value="<?= htmlspecialchars((string)($settings['merchant_smtp_user'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="contato@rachidd.com" style="width: 100%; box-sizing: border-box; background: #151c28; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 9px 12px; color: #fff; font-family: monospace;">
                        </div>
                        <div>
                            <label style="display: block; font-size: 0.8rem; color: #94a3b8; margin-bottom: 4px;">Senha SMTP (ou Senha de App)</label>
                            <div class="ds-gw-pass-wrap">
                                <input type="password" id="merchant_smtp_pass_input" name="merchant_smtp_pass" class="ds-gw-input" value="<?= htmlspecialchars((string)($settings['merchant_smtp_pass'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="••••••••••••">
                                <button type="button" class="ds-gw-eye" onclick="commTogglePass('merchant_smtp_pass_input', this)" title="Mostrar/Ocultar senha" aria-label="Mostrar ou ocultar senha SMTP">👁️</button>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label style="display: block; font-size: 0.8rem; color: #94a3b8; margin-bottom: 4px;">Nome do Remetente (como aparece no Gmail)</label>
                        <input type="text" id="merchant_smtp_from_name_input" name="merchant_smtp_from_name" value="<?= htmlspecialchars((string)($settings['merchant_smtp_from_name'] ?? 'RachidD Store'), ENT_QUOTES, 'UTF-8') ?>" placeholder="RachidD Store" style="width: 100%; box-sizing: border-box; background: #151c28; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 9px 12px; color: #fff;">
                    </div>
                </div>

                <!-- Botão de Teste Real de Envio e Recebimento -->
                <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <button type="button" id="btn_test_alert_email" onclick="testMerchantAlertEmail()" style="background: rgba(56, 189, 248, 0.14); color: #38bdf8; border: 1px solid rgba(56, 189, 248, 0.45); padding: 10px 18px; border-radius: 8px; font-weight: 700; font-size: 0.88rem; cursor: pointer;">
                        📧 Testar Envio e Recebimento
                    </button>
                    <span style="font-size: 0.78rem; color: #94a3b8;">
                        Envia um e-mail real com um código único (<code>TEST-XXXXXX</code>) para você confirmar a chegada na sua caixa de entrada.
                    </span>
                </div>
                <div id="merchant_alert_status_box" style="display: none; padding: 12px 14px; border-radius: 8px; font-size: 0.85rem; line-height: 1.5;"></div>
            </div>
        </div>

        <!-- Google Avaliações do Consumidor (Google Merchant Center) -->
        <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 24px; margin-bottom: 24px;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; flex-wrap: wrap; gap: 10px;">
                <h2 style="margin: 0; font-size: 1.05rem; color: #f8fafc; font-weight: 700;">⭐ Google Avaliações do Consumidor (Merchant Center)</h2>
                <span style="font-size: 0.78rem; color: #94a3b8;">Opcional • Injeta pesquisa oficial na página de pedido confirmado</span>
            </div>
            <p style="font-size: 0.82rem; color: #94a3b8; margin: 0 0 16px 0; line-height: 1.5;">
                Informe o seu <strong>Merchant ID</strong> numérico do Google Merchant Center (ex.: <code style="color:#38bdf8;">5936638236</code>) para ativar automaticamente o snippet oficial de permissão de avaliação em <code>/checkout/sucesso/{pedido}</code>. Deixe em branco para desativar.
            </p>
            <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 12px;">
                <div>
                    <label style="display: block; font-size: 0.8rem; color: #94a3b8; margin-bottom: 4px;">Google Merchant ID (apenas números)</label>
                    <input type="text" name="google_merchant_id" inputmode="numeric" pattern="[0-9]*" value="<?= htmlspecialchars((string)($settings['google_merchant_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="ex.: 5936638236" class="ds-gw-input">
                </div>
                <div>
                    <label style="display: block; font-size: 0.8rem; color: #94a3b8; margin-bottom: 4px;">Prazo estimado p/ pesquisa (dias)</label>
                    <input type="number" name="google_reviews_delivery_days" min="1" max="60" value="<?= max(1, min(60, (int)($settings['google_reviews_delivery_days'] ?? 12))) ?>" class="ds-gw-input">
                </div>
            </div>
        </div>

        <div style="text-align: right; margin-top: 8px;">
            <button type="submit" style="background: linear-gradient(135deg, #00d284, #00b370); color: #000; border: none; padding: 13px 32px; border-radius: 8px; font-weight: 800; font-size: 1rem; cursor: pointer; box-shadow: 0 4px 18px rgba(0,210,132,0.3);">
                💾 Salvar Configurações
            </button>
        </div>

    </form>

    <script>
        function notify(msg, type) {
            if (window.OS && typeof window.OS.notify === 'function') {
                window.OS.notify(msg, type);
            } else if (window.DS && window.DS.ui && typeof window.DS.ui.toast === 'function') {
                window.DS.ui.toast(msg, type);
            } else {
                console.log('[' + type + '] ' + msg);
            }
        }

        function testMercadoPagoCredentials() {
            var tokenInput = document.getElementById('mp_access_token_input');
            var pubkeyInput = document.getElementById('mp_public_key_input');
            var tokenBox = document.getElementById('mp_token_status_box');
            var pubkeyBox = document.getElementById('mp_pubkey_status_box');
            var btn = document.getElementById('btn_test_mp');
            var spinner = document.getElementById('mp_test_spinner');

            var accessToken = tokenInput ? tokenInput.value.trim() : '';
            var publicKey = pubkeyInput ? pubkeyInput.value.trim() : '';

            if (!accessToken && !publicKey) {
                notify('Preencha ao menos o Access Token ou a Public Key para realizar o teste de validação.', 'error');
                return;
            }

            btn.disabled = true;
            spinner.style.display = 'inline-block';
            tokenBox.style.display = 'none';
            pubkeyBox.style.display = 'none';

            var payload = {
                csrf_token: <?= json_encode($csrfToken) ?>,
                access_token: accessToken,
                public_key: publicKey
            };

            fetch(<?= json_encode($baseUrl) ?> + '/admin/commerce/test-mercadopago', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(payload)
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                btn.disabled = false;
                spinner.style.display = 'none';

                if (!data || !data.success) {
                    var errorMsg = (data && data.message) ? data.message : 'Falha ao executar teste';
                    notify(errorMsg, 'error');
                    return;
                }

                notify('Teste de conexão com a API do Mercado Pago concluído!', 'success');

                // Renderiza Status do Access Token (Verde ou Vermelho)
                if (data.access_token) {
                    tokenBox.style.display = 'block';
                    if (data.access_token.ok) {
                        tokenBox.style.background = 'rgba(0, 210, 132, 0.12)';
                        tokenBox.style.color = '#00d284';
                        tokenBox.style.border = '1px solid rgba(0, 210, 132, 0.35)';
                        tokenBox.innerHTML = '<span style="font-size: 1.1rem; margin-right: 6px;">🟢</span><strong>OK:</strong> ' + commEscHtml(data.access_token.message);
                    } else {
                        tokenBox.style.background = 'rgba(239, 68, 68, 0.12)';
                        tokenBox.style.color = '#ef4444';
                        tokenBox.style.border = '1px solid rgba(239, 68, 68, 0.35)';
                        tokenBox.innerHTML = '<span style="font-size: 1.1rem; margin-right: 6px;">🔴</span><strong>Erro:</strong> ' + commEscHtml(data.access_token.message);
                    }
                }

                // Renderiza Status da Public Key (Verde ou Vermelho)
                if (data.public_key) {
                    pubkeyBox.style.display = 'block';
                    if (data.public_key.ok) {
                        pubkeyBox.style.background = 'rgba(0, 210, 132, 0.12)';
                        pubkeyBox.style.color = '#00d284';
                        pubkeyBox.style.border = '1px solid rgba(0, 210, 132, 0.35)';
                        pubkeyBox.innerHTML = '<span style="font-size: 1.1rem; margin-right: 6px;">🟢</span><strong>OK:</strong> ' + commEscHtml(data.public_key.message);
                    } else {
                        pubkeyBox.style.background = 'rgba(239, 68, 68, 0.12)';
                        pubkeyBox.style.color = '#ef4444';
                        pubkeyBox.style.border = '1px solid rgba(239, 68, 68, 0.35)';
                        pubkeyBox.innerHTML = '<span style="font-size: 1.1rem; margin-right: 6px;">🔴</span><strong>Erro:</strong> ' + commEscHtml(data.public_key.message);
                    }
                }
            })
            .catch(function(err) {
                btn.disabled = false;
                spinner.style.display = 'none';
                notify('Erro de conexão ao testar credenciais: ' + err, 'error');
            });
        }

        function testPayPalCredentials() {
            var clientId = (document.getElementById('pp_client_id_input') || {}).value || '';
            var clientSecret = (document.getElementById('pp_client_secret_input') || {}).value || '';
            var sandboxEl = document.querySelector('input[name="paypal_sandbox"]:checked');
            var isSandbox = sandboxEl ? (sandboxEl.value === '1') : false;
            var box = document.getElementById('pp_status_box');
            var btn = document.getElementById('btn_test_paypal');

            if (!clientId.trim() || !clientSecret.trim()) {
                notify('Informe o Client ID e Client Secret do PayPal para testar.', 'error');
                return;
            }

            btn.disabled = true;
            btn.textContent = '⏳ Testando...';
            box.style.display = 'none';

            fetch(<?= json_encode($baseUrl) ?> + '/admin/commerce/test-paypal', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({
                    csrf_token: <?= json_encode($csrfToken) ?>,
                    client_id: clientId.trim(),
                    client_secret: clientSecret.trim(),
                    sandbox: isSandbox
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                btn.disabled = false;
                btn.textContent = '⚡ Testar Credenciais do PayPal';
                box.style.display = 'block';
                if (data && data.success && data.result) {
                    if (data.result.ok) {
                        box.style.background = 'rgba(0, 210, 132, 0.12)';
                        box.style.color = '#00d284';
                        box.style.border = '1px solid rgba(0, 210, 132, 0.35)';
                        box.innerHTML = '🟢 <strong>OK:</strong> ' + commEscHtml(data.result.message);
                        notify('Conexão com PayPal validada com sucesso!', 'success');
                    } else {
                        box.style.background = 'rgba(239, 68, 68, 0.12)';
                        box.style.color = '#ef4444';
                        box.style.border = '1px solid rgba(239, 68, 68, 0.35)';
                        box.innerHTML = '🔴 <strong>Erro:</strong> ' + commEscHtml(data.result.message);
                        notify(data.result.message, 'error');
                    }
                } else {
                    notify((data && data.message) ? data.message : 'Falha no teste PayPal.', 'error');
                }
            })
            .catch(function(err) {
                btn.disabled = false;
                btn.textContent = '⚡ Testar Credenciais do PayPal';
                notify('Erro de conexão ao testar PayPal: ' + err, 'error');
            });
        }

        function testStripeCredentials() {
            var secretKey = (document.getElementById('stripe_secret_key_input') || {}).value || '';
            var box = document.getElementById('stripe_status_box');
            var btn = document.getElementById('btn_test_stripe');

            if (!secretKey.trim()) {
                notify('Informe a Secret Key do Stripe para testar.', 'error');
                return;
            }

            btn.disabled = true;
            btn.textContent = '⏳ Testando...';
            box.style.display = 'none';

            fetch(<?= json_encode($baseUrl) ?> + '/admin/commerce/test-stripe', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({
                    csrf_token: <?= json_encode($csrfToken) ?>,
                    secret_key: secretKey.trim()
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                btn.disabled = false;
                btn.textContent = '⚡ Testar Chave Secreta do Stripe';
                box.style.display = 'block';
                if (data && data.success && data.result) {
                    if (data.result.ok) {
                        box.style.background = 'rgba(0, 210, 132, 0.12)';
                        box.style.color = '#00d284';
                        box.style.border = '1px solid rgba(0, 210, 132, 0.35)';
                        box.innerHTML = '🟢 <strong>OK:</strong> ' + commEscHtml(data.result.message);
                        notify('Conexão com Stripe validada com sucesso!', 'success');
                    } else {
                        box.style.background = 'rgba(239, 68, 68, 0.12)';
                        box.style.color = '#ef4444';
                        box.style.border = '1px solid rgba(239, 68, 68, 0.35)';
                        box.innerHTML = '🔴 <strong>Erro:</strong> ' + commEscHtml(data.result.message);
                        notify(data.result.message, 'error');
                    }
                } else {
                    notify((data && data.message) ? data.message : 'Falha no teste Stripe.', 'error');
                }
            })
            .catch(function(err) {
                btn.disabled = false;
                btn.textContent = '⚡ Testar Chave Secreta do Stripe';
                notify('Erro de conexão ao testar Stripe: ' + err, 'error');
            });
        }

        function testMerchantAlertEmail() {
            var emails = (document.getElementById('merchant_alert_emails_input') || {}).value || '';
            var host = (document.getElementById('merchant_smtp_host_input') || {}).value || '';
            var port = (document.getElementById('merchant_smtp_port_input') || {}).value || '465';
            var user = (document.getElementById('merchant_smtp_user_input') || {}).value || '';
            var pass = (document.getElementById('merchant_smtp_pass_input') || {}).value || '';
            var fromName = (document.getElementById('merchant_smtp_from_name_input') || {}).value || '';
            var box = document.getElementById('merchant_alert_status_box');
            var btn = document.getElementById('btn_test_alert_email');

            if (!emails.trim()) {
                notify('Informe ao menos um e-mail de destino (ex.: seuemail@gmail.com) para testar.', 'error');
                return;
            }

            btn.disabled = true;
            btn.textContent = '⏳ Enviando e-mail de teste...';
            box.style.display = 'none';

            fetch(<?= json_encode($baseUrl) ?> + '/admin/commerce/test-alert-email', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({
                    csrf_token: <?= json_encode($csrfToken) ?>,
                    merchant_alert_emails: emails.trim(),
                    merchant_smtp_host: host.trim(),
                    merchant_smtp_port: parseInt(port, 10) || 465,
                    merchant_smtp_user: user.trim(),
                    merchant_smtp_pass: pass,
                    merchant_smtp_from_name: fromName.trim()
                })
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                btn.disabled = false;
                btn.textContent = '📧 Testar Envio e Recebimento';
                if (data && data.success && data.result) {
                    box.style.display = 'block';
                    if (data.result.ok) {
                        box.style.background = 'rgba(0, 210, 132, 0.12)';
                        box.style.color = '#00d284';
                        box.style.border = '1px solid rgba(0, 210, 132, 0.35)';
                        box.innerHTML = '🟢 <strong>OK:</strong> ' + commEscHtml(data.result.message);
                        notify('E-mail de teste disparado! Confira sua caixa de entrada.', 'success');
                    } else {
                        box.style.background = 'rgba(239, 68, 68, 0.12)';
                        box.style.color = '#ef4444';
                        box.style.border = '1px solid rgba(239, 68, 68, 0.35)';
                        box.innerHTML = '🔴 <strong>Erro:</strong> ' + commEscHtml(data.result.message);
                        notify(data.result.message, 'error');
                    }
                } else {
                    notify((data && data.message) ? data.message : 'Falha ao enviar e-mail de teste.', 'error');
                }
            })
            .catch(function(err) {
                btn.disabled = false;
                btn.textContent = '📧 Testar Envio e Recebimento';
                notify('Erro de conexão ao testar e-mail: ' + err, 'error');
            });
        }

        function testInfinitePayCredentials() {
            var handle = (document.getElementById('infinitepay_handle_input').value || '').trim();
            var apiKey = (document.getElementById('infinitepay_api_key_input').value || '').trim();
            var box = document.getElementById('infinitepay_status_box');
            var btn = document.getElementById('btn_test_infinitepay');

            if (!handle) {
                box.style.display = 'block';
                box.style.background = 'rgba(239, 68, 68, 0.12)';
                box.style.color = '#ef4444';
                box.style.border = '1px solid rgba(239, 68, 68, 0.35)';
                box.innerHTML = '🔴 Informe sua InfiniteTag (handle) antes de testar.';
                return;
            }

            btn.disabled = true;
            btn.textContent = '⏳ Testando conexão InfinitePay...';
            box.style.display = 'none';

            fetch(<?= json_encode($baseUrl) ?> + '/admin/commerce/test-infinitepay', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({
                    csrf_token: <?= json_encode($csrfToken) ?>,
                    handle: handle,
                    api_key: apiKey
                })
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                btn.disabled = false;
                btn.innerHTML = '<span>⚡</span> Testar Conexão InfinitePay Agora';
                box.style.display = 'block';
                if (data && data.success && data.result && data.result.ok) {
                    box.style.background = 'rgba(163, 230, 53, 0.12)';
                    box.style.color = '#a3e635';
                    box.style.border = '1px solid rgba(163, 230, 53, 0.4)';
                    box.innerHTML = '🟢 <strong>OK:</strong> ' + commEscHtml(data.result.message);
                } else {
                    var msg = (data && data.result && data.result.message) ? data.result.message : ((data && data.message) ? data.message : 'Falha ao testar InfinitePay.');
                    box.style.background = 'rgba(239, 68, 68, 0.12)';
                    box.style.color = '#ef4444';
                    box.style.border = '1px solid rgba(239, 68, 68, 0.35)';
                    box.innerHTML = '🔴 <strong>Erro:</strong> ' + commEscHtml(msg);
                }
            })
            .catch(function(err) {
                btn.disabled = false;
                btn.innerHTML = '<span>⚡</span> Testar Conexão InfinitePay Agora';
                box.style.display = 'block';
                box.style.background = 'rgba(239, 68, 68, 0.12)';
                box.style.color = '#ef4444';
                box.textContent = 'Erro de conexão: ' + err;
            });
        }

        function commEscHtml(str) {
            var d = document.createElement('div');
            d.textContent = String(str || '');
            return d.innerHTML;
        }

        function commTogglePass(id, btn) {
            var input = document.getElementById(id);
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.textContent = show ? '🙈' : '👁️';
            btn.style.transform = show ? 'scale(1.15)' : 'scale(1)';
        }
    </script>

</div>
