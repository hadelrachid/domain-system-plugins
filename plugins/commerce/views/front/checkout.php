<?php

declare(strict_types=1);

/**
 * View de Checkout Transparente e Seguro (Commerce).
 */
$baseUrl = $baseUrl ?? '';
$course = $course ?? [];
$isPhysicalOrDropship = !empty($isPhysicalOrDropship);
$unitPrice = (float)($unitPrice ?? ($course['price'] ?? 0.0));
$quantity = $isPhysicalOrDropship ? max(1, (int)($quantity ?? 1)) : 1;
$total = (float)($total ?? round($unitPrice * $quantity, 2));
$activeCurrency = \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCurrency();
$activeCountry = \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCountry();
$addrProfile = \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::getAddressFieldProfile($activeCountry);
$currencySymbol = \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::getCurrencySymbol($activeCurrency);
$formattedUnit = number_format($unitPrice, 2, ',', '.');
$formattedTotal = number_format($total, 2, ',', '.');
$sellerInfo = is_array($sellerInfo ?? null) ? $sellerInfo : null;
$csrfToken = htmlspecialchars((string)($csrfToken ?? ''), ENT_QUOTES, 'UTF-8');
$userName = htmlspecialchars((string)($userName ?? 'Aluno'), ENT_QUOTES, 'UTF-8');
$userEmail = htmlspecialchars((string)($userEmail ?? ''), ENT_QUOTES, 'UTF-8');
$userCpf = htmlspecialchars((string)($userCpf ?? ''), ENT_QUOTES, 'UTF-8');
$userPhone = htmlspecialchars((string)($userPhone ?? ''), ENT_QUOTES, 'UTF-8');
$savedCustomerAddress = is_array($savedCustomerAddress ?? null) ? $savedCustomerAddress : [];
$savedZip = htmlspecialchars((string)($savedCustomerAddress['zip'] ?? ''), ENT_QUOTES, 'UTF-8');
$savedStreet = htmlspecialchars((string)($savedCustomerAddress['street'] ?? ''), ENT_QUOTES, 'UTF-8');
$savedNumber = htmlspecialchars((string)($savedCustomerAddress['number'] ?? ''), ENT_QUOTES, 'UTF-8');
$savedComplement = htmlspecialchars((string)($savedCustomerAddress['complement'] ?? ''), ENT_QUOTES, 'UTF-8');
$savedNeighborhood = htmlspecialchars((string)($savedCustomerAddress['neighborhood'] ?? ''), ENT_QUOTES, 'UTF-8');
$savedCity = htmlspecialchars((string)($savedCustomerAddress['city'] ?? ''), ENT_QUOTES, 'UTF-8');
$savedState = htmlspecialchars((string)($savedCustomerAddress['state'] ?? ''), ENT_QUOTES, 'UTF-8');
$savedPhone = htmlspecialchars((string)($savedCustomerAddress['phone'] ?? $userPhone), ENT_QUOTES, 'UTF-8');
$hasSavedAddr = ($savedZip !== '' || $savedStreet !== '');
$courseTitle = htmlspecialchars((string)($course['title'] ?? 'Curso Academy'), ENT_QUOTES, 'UTF-8');
$courseId = (int)($course['id'] ?? 0);
$courseImage = $courseImage ?? '';
$coursePlatform = (string)($coursePlatform ?? ($course['external_platform'] ?? ''));
$productVariants = $productVariants ?? [];
$variationAxes = $variationAxes ?? [];
$selectedVariant = $selectedVariant ?? null;
$publicoAlvo = (string)($publicoAlvo ?? '');
$productOrigin = (string)($productOrigin ?? '');
$selectedSku = (string)($selectedSku ?? '');
$hasVariants = !empty($variationAxes) && !empty($productVariants);
$gateways = $gateways ?? [];
$hasMercadoPago = false;
$hasStripe = false;
$hasPayPal = false;
foreach ($gateways as $g) {
    if (is_object($g) && method_exists($g, 'getId')) {
        if ($g->getId() === 'mercadopago') $hasMercadoPago = true;
        if ($g->getId() === 'stripe') $hasStripe = true;
        if ($g->getId() === 'paypal') $hasPayPal = true;
    }
}
$fallbackThumb = 'data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="640" height="360" viewBox="0 0 640 360"><rect width="100%" height="100%" fill="%23141a23"/><text x="50%" y="50%" fill="%2345f3ff" font-family="sans-serif" font-size="28" font-weight="bold" text-anchor="middle" dominant-baseline="middle">🎓 ' . rawurlencode((string)($course['title'] ?? 'Academy')) . '</text></svg>';
$effectiveThumb = !empty($courseImage) ? $courseImage : $fallbackThumb;
?>
<section class="ds-checkout-page">
    <style>
        .ds-checkout-page {
            --bg-body: #06090e;
            --bg-card: #0f141c;
            --border-color: rgba(69, 243, 255, 0.2);
            --accent-cyan: #45f3ff;
            --accent-green: #00d284;
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
            color: var(--text-main);
            padding: 28px 16px 56px;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }
        .ds-checkout-page * { box-sizing: border-box; }
        .ds-checkout-container { max-width: 920px; margin: 0 auto; }
        .ds-checkout-breadcrumb { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 18px; font-size: 0.85rem; }
        .ds-checkout-breadcrumb a { color: #F0D060; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
        .ds-checkout-breadcrumb a:hover { text-decoration: underline; }
        .ds-checkout-site-pill { display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 999px; background: rgba(0, 210, 132, 0.1); border: 1px solid rgba(0, 210, 132, 0.3); color: #6ee7b7; font-size: 0.78rem; font-weight: 700; }
        .ds-checkout-header { text-align: center; margin-bottom: 28px; }
        .ds-checkout-header h1 { font-size: 1.85rem; font-weight: 800; color: #fff; margin: 0 0 8px 0; }
        .ds-checkout-header p { color: var(--text-muted); font-size: 0.95rem; margin: 0 auto; max-width: 680px; line-height: 1.5; }
        .ds-checkout-grid { display: grid; grid-template-columns: 1fr 1.15fr; gap: 24px; align-items: start; }
        @media (max-width: 768px) { .ds-checkout-grid { grid-template-columns: 1fr; } }
        .ds-card { background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 12px; padding: 24px; box-shadow: 0 10px 30px rgba(0,0,0,0.5); }
        .ds-card-title { font-size: 1.15rem; font-weight: 700; color: #fff; margin: 0 0 16px 0; border-bottom: 1px solid rgba(255,255,255,0.06); padding-bottom: 10px; }
        .ds-checkout-course-thumb { width: 100%; aspect-ratio: 16/9; object-fit: cover; border-radius: 8px; border: 1px solid rgba(255,255,255,0.1); box-shadow: 0 6px 18px rgba(0,0,0,0.45); margin-bottom: 16px; background: #000; display: block; }
        .ds-order-item { display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 0.94rem; }
        .ds-order-total { display: flex; justify-content: space-between; margin-top: 16px; padding-top: 14px; border-top: 1px dashed rgba(255,255,255,0.15); font-size: 1.25rem; font-weight: 800; color: var(--accent-green); }
        .ds-method-option { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border: 1px solid rgba(255,255,255,0.12); border-radius: 8px; margin-bottom: 10px; cursor: pointer; transition: all 0.2s; background: rgba(255,255,255,0.02); }
        .ds-method-option:hover { border-color: var(--accent-cyan); background: rgba(69,243,255,0.04); }
        .ds-method-option.active { border-color: var(--accent-green); background: rgba(0,210,132,0.06); }
        .ds-method-option input[type="radio"] { accent-color: var(--accent-green); transform: scale(1.15); }
        .ds-btn-pay { width: 100%; display: flex; justify-content: center; align-items: center; gap: 8px; background: linear-gradient(135deg, #00d284, #00b370); color: #000; font-weight: 800; font-size: 1.05rem; padding: 14px; border-radius: 8px; border: none; cursor: pointer; margin-top: 18px; box-shadow: 0 4px 18px rgba(0,210,132,0.35); transition: transform 0.2s; }
        .ds-btn-pay:hover { transform: translateY(-2px); }
        .ds-btn-pay:disabled { opacity: 0.6; cursor: not-allowed; }
        .ds-pix-box { text-align: center; padding: 20px; background: rgba(0,0,0,0.35); border-radius: 10px; border: 1px solid rgba(69,243,255,0.3); margin-top: 16px; display: none; }
        .ds-pix-code-area { width: 100%; background: #06090e; color: var(--accent-cyan); font-family: monospace; font-size: 12px; padding: 10px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.1); margin: 10px 0; word-break: break-all; resize: none; }
        .ds-field-group { margin-bottom: 12px; }
        .ds-field-group:last-child { margin-bottom: 0; }
        .ds-field-row { display: grid; gap: 10px; align-items: end; margin-bottom: 12px; }
        .ds-field-row:last-child { margin-bottom: 0; }
        .ds-field-row-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .ds-field-row-num { grid-template-columns: 120px minmax(0, 1fr); }
        .ds-field-row-city { grid-template-columns: minmax(0, 1fr) 92px; }
        @media (max-width: 540px) {
            .ds-field-row-2, .ds-field-row-num, .ds-field-row-city { grid-template-columns: 1fr; }
        }
        .ds-field-label { display: block; font-size: 0.78rem; color: var(--text-muted); margin-bottom: 5px; line-height: 1.3; font-weight: 600; }
        .ds-field-input {
            width: 100%;
            height: 42px;
            padding: 0 12px;
            background: #06090e;
            border: 1px solid rgba(255,255,255,0.15);
            border-radius: 6px;
            color: #fff;
            font-size: 0.9rem;
            font-family: inherit;
            outline: none;
            transition: border-color 0.2s;
        }
        .ds-field-input:focus { border-color: var(--accent-cyan); }
        .ds-field-input-cep {
            border-color: rgba(69,243,255,0.35);
            color: #45f3ff;
            font-weight: 700;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            letter-spacing: 0.5px;
        }
    </style>
    <div class="ds-checkout-container">
        <div class="ds-checkout-breadcrumb">
            <?php if ($isPhysicalOrDropship): ?>
                <a href="<?= $baseUrl ?>/loja">← Voltar para a vitrine RachidD.com</a>
            <?php else: ?>
                <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                    <a href="<?= $baseUrl ?>/cursos<?= !empty($course['slug']) ? '/' . htmlspecialchars((string)$course['slug'], ENT_QUOTES, 'UTF-8') : '' ?>">← Voltar para a Página do Curso</a>
                    <a href="<?= $baseUrl ?>/aluno/painel" style="color: #45f3ff;">🎓 Minha Área de Estudos (Meus Cursos)</a>
                </div>
            <?php endif; ?>
            <span class="ds-checkout-site-pill">🛡️ Ambiente Oficial RachidD.com</span>
        </div>
        <header class="ds-checkout-header">
            <h1>🔒 <?= $isPhysicalOrDropship ? 'Finalizar Pedido' : 'Finalizar Matrícula' ?></h1>
            <p><?= $isPhysicalOrDropship ? 'Ambiente seguro e criptografado na RachidD.com. Curadoria AliExpress Brasil com rastreio e garantia de entrega até sua casa.' : 'Ambiente seguro e criptografado na RachidD.com. Seus dados estão 100% protegidos.' ?></p>
        </header>

        <div class="ds-checkout-grid">
            <!-- Resumo do Pedido -->
            <div class="ds-card">
                <h2 class="ds-card-title">📋 Resumo da Compra</h2>

                <div id="checkout_item_summary">
                    <!-- Imagem Ilustrativa do Produto / Curso -->
                    <img src="<?= htmlspecialchars($effectiveThumb, ENT_QUOTES, 'UTF-8') ?>" alt="<?= $courseTitle ?>" class="ds-checkout-course-thumb">

                    <div class="ds-order-item" style="align-items: flex-start; gap: 10px;">
                        <div style="flex: 1;">
                            <div style="color: #fff; font-weight: 700; font-size: 1.02rem; line-height: 1.35;"><?= $courseTitle ?></div>
                            <?php if ($isPhysicalOrDropship): ?>
                                <div style="display: flex; gap: 6px; flex-wrap: wrap; margin-top: 6px;">
                                    <?php if (!empty($publicoAlvo)): ?>
                                        <span style="background: rgba(59,130,246,0.15); border: 1px solid rgba(59,130,246,0.35); color: #93c5fd; padding: 2px 7px; border-radius: 5px; font-size: 0.72rem; font-weight: 700;">
                                            🧑 <?= htmlspecialchars($publicoAlvo) ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php
                                    $isBrOrigin = ($productOrigin === 'BR' || str_contains((string)$productOrigin, 'Brasil'));
                                    $originLabel = $isBrOrigin ? '🇧🇷 Estoque no Brasil' : '🌐 Importação Oficial';
                                    ?>
                                    <span style="background: <?= $isBrOrigin ? 'rgba(34,197,94,0.15)' : 'rgba(168,85,247,0.15)' ?>; border: 1px solid <?= $isBrOrigin ? 'rgba(34,197,94,0.35)' : 'rgba(168,85,247,0.35)' ?>; color: <?= $isBrOrigin ? '#4ade80' : '#c084fc' ?>; padding: 2px 7px; border-radius: 5px; font-size: 0.72rem; font-weight: 700;">
                                        <?= htmlspecialchars($originLabel, ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </div>
                                <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 6px;">
                                    Valor unitário: <strong id="checkout_unit_price_val" style="color: #cbd5e1;">R$ <?= $formattedUnit ?></strong>
                                </div>
                            <?php endif; ?>
                        </div>
                        <span id="checkout_subtotal_val" style="color: var(--accent-green); font-weight: 800; font-size: 1.05rem; white-space: nowrap;">R$ <?= number_format($unitPrice * $quantity, 2, ',', '.') ?></span>
                    </div>

                    <?php if ($isPhysicalOrDropship && $hasVariants): ?>
                        <?php
                        $selectedVariantArray = is_object($selectedVariant) && method_exists($selectedVariant, 'toArray')
                            ? $selectedVariant->toArray()
                            : (is_array($selectedVariant) ? $selectedVariant : []);
                        $selectedVariantTitle = is_object($selectedVariant) && method_exists($selectedVariant, 'getShortLabel')
                            ? $selectedVariant->getShortLabel()
                            : ($selectedVariantArray['title'] ?? (!empty($selectedVariantArray['options']) ? implode(' / ', $selectedVariantArray['options']) : 'Opção selecionada'));
                        $selectedVariantOptions = is_object($selectedVariant) && isset($selectedVariant->options) && is_array($selectedVariant->options)
                            ? $selectedVariant->options
                            : ($selectedVariantArray['options'] ?? []);
                        ?>
                        <!-- Seletor de Variações de Roupas / Cores / Tamanhos no Checkout -->
                        <div id="checkout_variant_selector_box" style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.09); border-radius: 8px; padding: 12px; margin-bottom: 14px;">
                            <div style="font-size: 0.78rem; font-weight: 700; color: #F0D060; margin-bottom: 8px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 4px;">
                                <span>🎨 Variação Escolhida (Cor &amp; Tamanho)</span>
                                <span id="checkout_variant_title_badge" style="color: #4ade80; font-size: 0.75rem; font-weight: 600;">
                                    <?= htmlspecialchars($selectedVariantTitle) ?>
                                </span>
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px;">
                                <?php foreach ($variationAxes as $axisName => $options): ?>
                                    <div>
                                        <label style="display: block; font-size: 0.72rem; color: #94a3b8; font-weight: 600; margin-bottom: 4px;"><?= htmlspecialchars($axisName) ?>:</label>
                                        <select class="ds-field-input ds-checkout-variant-axis" data-axis="<?= htmlspecialchars($axisName) ?>" onchange="onCheckoutVariantAxisChange()" style="padding: 6px 10px; font-size: 0.82rem; height: 34px; background: #0c0f12; border-color: rgba(255,255,255,0.18); border-radius: 6px; color: #fff;">
                                            <?php
                                            $currentVal = $selectedVariantOptions[$axisName] ?? '';
                                            foreach ($options as $optVal):
                                                $isSelected = ($optVal === $currentVal);
                                                $optHasStock = empty($productVariants);
                                                foreach ($productVariants as $pvCheck) {
                                                    $pvOpts = is_object($pvCheck) ? ($pvCheck->options ?? []) : ($pvCheck['options'] ?? []);
                                                    $pvStock = is_object($pvCheck) ? (int)($pvCheck->stock ?? 1) : (int)($pvCheck['stock'] ?? 1);
                                                    if (($pvOpts[$axisName] ?? null) === $optVal && $pvStock > 0) {
                                                        $optHasStock = true;
                                                        break;
                                                    }
                                                }
                                            ?>
                                                <option value="<?= htmlspecialchars($optVal) ?>" <?= $isSelected ? 'selected' : '' ?> <?= !$optHasStock ? 'disabled' : '' ?>>
                                                    <?= htmlspecialchars($optVal) ?><?= !$optHasStock ? ' (Esgotado)' : '' ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php elseif ($isPhysicalOrDropship && !empty($selectedVariant)): ?>
                        <?php
                        $singleVariantTitle = is_object($selectedVariant) && method_exists($selectedVariant, 'getShortLabel')
                            ? $selectedVariant->getShortLabel()
                            : (is_array($selectedVariant) ? ($selectedVariant['title'] ?? '') : '');
                        ?>
                        <?php if ($singleVariantTitle !== ''): ?>
                            <div style="background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.06); border-radius: 6px; padding: 6px 10px; margin-bottom: 12px; font-size: 0.76rem; color: #94a3b8;">
                                Modelo / Opção: <strong style="color: #4ade80;"><?= htmlspecialchars($singleVariantTitle) ?></strong>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($isPhysicalOrDropship && $sellerInfo !== null): ?>
                        <!-- Identificação do Vendedor / Fornecedor Exclusivo -->
                        <div style="background: rgba(59, 130, 246, 0.08); border: 1px solid rgba(59, 130, 246, 0.28); border-radius: 8px; padding: 10px 12px; margin-bottom: 14px; font-size: 0.8rem;">
                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 6px; margin-bottom: 4px;">
                                <span style="color: #fff; font-weight: 700;">🏪 <?= htmlspecialchars((string)$sellerInfo['store_name'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span style="font-family: monospace; font-size: 0.74rem; color: #93c5fd; background: rgba(255,255,255,0.08); padding: 2px 7px; border-radius: 4px;">
                                    ID: <?= htmlspecialchars((string)$sellerInfo['seller_id'], ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </div>
                            <div style="color: var(--text-muted); font-size: 0.74rem; line-height: 1.4;">
                                <?= htmlspecialchars((string)$sellerInfo['warehouse'], ENT_QUOTES, 'UTF-8') ?> • Enviado diretamente por este fornecedor (itens de outros vendedores seguem em pacotes independentes).
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($isPhysicalOrDropship): ?>
                        <!-- Controles de Quantidade (+ / - / Apagar) -->
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 10px 12px; margin-bottom: 14px; flex-wrap: wrap;">
                            <span style="font-size: 0.82rem; color: var(--text-muted); font-weight: 600;">Quantidade:</span>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <div style="display: inline-flex; align-items: center; background: #06090e; border: 1px solid rgba(69,243,255,0.3); border-radius: 6px; overflow: hidden;">
                                    <button type="button" id="btn_qty_minus" onclick="adjustCheckoutQty(-1)" aria-label="Diminuir quantidade" style="width: 32px; height: 32px; background: rgba(255,255,255,0.05); border: none; color: #fff; font-size: 16px; font-weight: 700; cursor: pointer;">−</button>
                                    <span id="checkout_qty_display" style="min-width: 34px; text-align: center; color: var(--accent-cyan); font-family: monospace; font-weight: 800; font-size: 0.95rem;"><?= (int)$quantity ?></span>
                                    <button type="button" id="btn_qty_plus" onclick="adjustCheckoutQty(1)" aria-label="Aumentar quantidade" style="width: 32px; height: 32px; background: rgba(255,255,255,0.05); border: none; color: #fff; font-size: 16px; font-weight: 700; cursor: pointer;">+</button>
                                </div>
                                <button type="button" onclick="removeCheckoutItem()" title="Apagar item deste pedido" style="background: rgba(239,68,68,0.14); border: 1px solid rgba(239,68,68,0.35); color: #fca5a5; padding: 6px 10px; border-radius: 6px; font-size: 0.78rem; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;">
                                    <span>🗑️</span><span>Apagar</span>
                                </button>
                            </div>
                        </div>

                        <?php $stdShipVal = (float)($standardShippingPrice ?? 0.0); ?>
                        <div class="ds-order-item" style="color: var(--text-muted); font-size: 0.84rem;">
                            <span>Frete com Rastreamento Oficial</span>
                            <span id="checkout_shipping_line_val" style="color: <?= $stdShipVal > 0 ? '#fbbf24' : 'var(--accent-green)' ?>; font-weight: 700;">
                                <?= $stdShipVal > 0 ? ('R$ ' . number_format($stdShipVal, 2, ',', '.')) : 'GRÁTIS (Padrão)' ?>
                            </span>
                        </div>
                        <div class="ds-order-item" style="color: var(--text-muted); font-size: 0.84rem;">
                            <span>Curadoria &amp; Busca AliExpress Brasil</span>
                            <span>Incluso</span>
                        </div>
                        <div class="ds-order-item" style="color: var(--text-muted); font-size: 0.84rem;">
                            <span>Garantia de Entrega (7 Dias)</span>
                            <span>Incluso</span>
                        </div>
                        <div style="background: rgba(240, 208, 96, 0.08); border: 1px solid rgba(240, 208, 96, 0.25); border-radius: 8px; padding: 9px 11px; margin-top: 8px; font-size: 0.76rem; color: #e2e8f0; line-height: 1.45;">
                            🔎 <strong style="color: #F0D060;">Transparência:</strong> Este pedido remunera nosso serviço de curadoria e busca técnica de produtos físicos minerados no AliExpress Brasil, validados por nota e aprovações, com cobertura de entrega garantida.
                        </div>
                    <?php else: ?>
                        <div class="ds-order-item" style="color: var(--text-muted); font-size: 0.84rem;">
                            <span>Acesso Imediato e Vitalício</span>
                            <span>Incluso</span>
                        </div>
                        <div class="ds-order-item" style="color: var(--text-muted); font-size: 0.84rem;">
                            <span>Apostilas e Códigos para Download</span>
                            <span>Incluso</span>
                        </div>
                        <div class="ds-order-item" style="color: var(--text-muted); font-size: 0.84rem;">
                            <span>Certificado de Conclusão</span>
                            <span>Incluso</span>
                        </div>
                    <?php endif; ?>
                    <div class="ds-order-total">
                        <span>Total a Pagar:</span>
                        <span id="checkout_total_val">R$ <?= $formattedTotal ?></span>
                    </div>
                </div>

                <!-- Estado Vazio quando o cliente clica em Apagar -->
                <div id="checkout_empty_state" style="display: none; text-align: center; padding: 26px 14px; background: rgba(255,255,255,0.02); border: 1px dashed rgba(255,255,255,0.16); border-radius: 10px;">
                    <div style="font-size: 2.2rem; margin-bottom: 10px;">🗑️</div>
                    <h3 style="color: #fff; font-size: 1rem; margin-bottom: 6px;">Item removido do resumo do pedido</h3>
                    <p style="color: var(--text-muted); font-size: 0.82rem; margin-bottom: 16px; line-height: 1.4;">
                        Deseja restabelecer este produto ou escolher outro item na loja?
                    </p>
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <button type="button" onclick="restoreCheckoutItem()" style="width: 100%; padding: 10px 14px; background: rgba(0,210,132,0.15); border: 1px solid var(--accent-green); color: var(--accent-green); border-radius: 8px; font-weight: 700; font-size: 0.85rem; cursor: pointer;">
                            ↩️ Restabelecer Produto
                        </button>
                        <a href="<?= $baseUrl ?>/loja" style="display: block; width: 100%; padding: 10px 14px; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #fff; border-radius: 8px; font-weight: 700; font-size: 0.85rem; text-decoration: none;">
                            🛍️ Voltar para a Loja
                        </a>
                    </div>
                </div>

                <?php if (!$isPhysicalOrDropship): ?>
                <div style="margin-top: 24px; padding-top: 16px; border-top: 1px solid rgba(255,255,255,0.06); font-size: 0.85rem; color: var(--text-muted);">
                    <div>Aluno(a): <strong style="color: #fff;"><?= $userName ?></strong></div>
                    <div style="margin-top: 4px;">E-mail: <strong style="color: #fff;"><?= $userEmail ?></strong></div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Meios de Pagamento e Entrega -->
            <div class="ds-card">
                <h2 class="ds-card-title"><?= $isPhysicalOrDropship ? '📦 Dados de Entrega &amp; Pagamento' : '💳 Matrícula &amp; Forma de Pagamento' ?></h2>
                <form id="checkout_form" onsubmit="handlePaymentSubmit(event)">
                    <input type="hidden" id="item_sku" name="sku" value="<?= htmlspecialchars((string)($selectedSku ?: ($_GET['sku'] ?? '')), ENT_QUOTES, 'UTF-8') ?>">
                    <?php if (!$isPhysicalOrDropship): ?>
                    <!-- Conta do Aluno na Área de Estudos (Estilo Udemy) -->
                    <div style="background: rgba(69,243,255,0.05); border: 1px solid rgba(69,243,255,0.28); border-radius: 10px; padding: 14px 16px; margin-bottom: 18px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 8px;">
                            <span style="font-size: 0.86rem; font-weight: 800; color: #45f3ff; display: inline-flex; align-items: center; gap: 6px;">
                                <span>🎓</span> 1. Conta da Área de Estudos (Sala de Aula)
                            </span>
                            <a href="<?= $baseUrl ?>/aluno/login?logged_out=1&amp;redirect=<?= urlencode($baseUrl . '/checkout/curso/' . $courseId) ?>" style="font-size: 0.76rem; color: #F0D060; text-decoration: none; font-weight: 700;">
                                🔄 Trocar de conta
                            </a>
                        </div>
                        <div style="font-size: 0.85rem; color: #e2e8f0; line-height: 1.55;">
                            <div>Aluno(a): <strong style="color: #fff;"><?= $userName ?></strong><?php if (!empty($userUsername)): ?> <span style="color: #45f3ff;">(@<?= htmlspecialchars((string)$userUsername, ENT_QUOTES, 'UTF-8') ?>)</span><?php endif; ?></div>
                            <div>E-mail de Acesso: <strong style="color: #00d284;"><?= $userEmail ?></strong></div>
                        </div>
                        <div style="margin-top: 8px; padding-top: 8px; border-top: 1px solid rgba(255,255,255,0.08); font-size: 0.76rem; color: var(--text-muted); line-height: 1.4;">
                            ✅ Assim que o pagamento for confirmado, este curso será liberado automaticamente na sua <a href="<?= $baseUrl ?>/aluno/painel" style="color: #45f3ff; font-weight: 700; text-decoration: none;">Área de Estudos</a> vinculada a esta conta.
                        </div>
                        <input type="hidden" id="payer_name" name="payer_name" value="<?= $userName ?>">
                        <input type="hidden" id="payer_email" name="payer_email" value="<?= $userEmail ?>">
                    </div>
                    <?php endif; ?>
                    <?php if ($isPhysicalOrDropship): ?>
                    <!-- Dados do Comprador -->
                    <div style="background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 16px; margin-bottom: 16px;">
                        <h3 style="font-size: 0.92rem; font-weight: 700; color: #fff; margin: 0 0 12px 0; display: flex; align-items: center; gap: 8px;">
                            <span>👤</span> 1. Dados do Comprador
                        </h3>
                        <div class="ds-field-group">
                            <label for="payer_name" class="ds-field-label">Nome Completo <span style="font-weight: 400; color: #94a3b8; font-size: 0.78rem;">(exatamente como no CPF)</span></label>
                            <input type="text" id="payer_name" name="payer_name" value="<?= $userName !== 'Aluno' ? $userName : '' ?>" placeholder="Nome completo sem abreviações (igual ao CPF)" class="ds-field-input" required>
                        </div>
                        <div class="ds-field-row ds-field-row-2">
                            <div>
                                <label for="payer_email" class="ds-field-label">E-mail (para rastreio)</label>
                                <input type="email" id="payer_email" name="payer_email" value="<?= $userEmail ?>" placeholder="seu@email.com" class="ds-field-input" required>
                            </div>
                            <div>
                                <label for="payer_phone" class="ds-field-label">WhatsApp / Telefone *</label>
                                <input type="tel" id="payer_phone" name="payer_phone" value="<?= !empty($savedPhone) ? $savedPhone : $userPhone ?>" inputmode="tel" maxlength="<?= $addrProfile['is_br'] ? 15 : 24 ?>" placeholder="<?= htmlspecialchars($addrProfile['phone_placeholder']) ?>" oninput="formatPhoneInput(this)" class="ds-field-input" required>
                            </div>
                        </div>
                        <?php if ($addrProfile['is_br']): ?>
                        <div class="ds-field-group" style="margin-top: 10px;">
                            <label for="payer_birth_date" class="ds-field-label">Data de Nascimento <span style="font-weight: 400; color: #94a3b8; font-size: 0.78rem;">(igual ao CPF — exigência alfandegária)</span></label>
                            <input type="date" id="payer_birth_date" name="payer_birth_date" value="<?= htmlspecialchars((string)($savedCustomerAddress['birth_date'] ?? ($userBirthDate ?? '')), ENT_QUOTES, 'UTF-8') ?>" class="ds-field-input" style="color-scheme: dark;" required>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Endereço de Entrega com ViaCEP -->
                    <div style="background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 16px; margin-bottom: 16px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 12px;">
                            <h3 style="font-size: 0.92rem; font-weight: 700; color: #fff; margin: 0; display: flex; align-items: center; gap: 8px;">
                                <span>🚚</span> 2. Endereço de Entrega
                            </h3>
                            <?php if ($hasSavedAddr): ?>
                                <span style="font-size: 0.72rem; color: #6ee7b7; background: rgba(0,210,132,0.15); border: 1px solid rgba(0,210,132,0.35); padding: 2px 8px; border-radius: 99px; font-weight: 700;">
                                    ● Endereço Salvo na Conta
                                </span>
                            <?php endif; ?>
                        </div>

                        <?php if ($hasSavedAddr): ?>
                            <div style="background: rgba(0,210,132,0.08); border: 1px solid rgba(0,210,132,0.28); border-radius: 8px; padding: 10px 12px; margin-bottom: 14px; font-size: 0.8rem; color: #cbd5e1; line-height: 1.45;">
                                <strong style="color: #6ee7b7;">📍 Dados preenchidos da sua conta:</strong>
                                <div style="color: #fff; margin-top: 2px;">
                                    <?= $savedStreet . ($savedNumber !== '' ? ', Nº ' . $savedNumber : '') . ($savedComplement !== '' ? ' (' . $savedComplement . ')' : '') ?> — <?= $savedNeighborhood ?>, <?= $savedCity ?>/<?= $savedState ?> (CEP: <?= $savedZip ?>)
                                </div>
                            </div>
                        <?php endif; ?>

                        <input type="hidden" name="shipping_country" value="<?= htmlspecialchars($addrProfile['country']) ?>">
                        <div class="ds-field-group">
                            <label for="shipping_zip" class="ds-field-label"><?= htmlspecialchars($addrProfile['zip_label']) ?></label>
                            <input type="text" id="shipping_zip" name="shipping_zip" value="<?= $savedZip ?>" placeholder="<?= htmlspecialchars($addrProfile['zip_placeholder']) ?>" maxlength="<?= (int)$addrProfile['zip_maxlength'] ?>" oninput="formatCepAndSearch(this)" class="ds-field-input ds-field-input-cep" required>
                        </div>
                        <div class="ds-field-group">
                            <label for="shipping_address" class="ds-field-label">Rua / Logradouro</label>
                            <input type="text" id="shipping_address" name="shipping_address" value="<?= $savedStreet ?>" placeholder="Av. / Rua..." class="ds-field-input" required>
                        </div>
                        <div class="ds-field-row ds-field-row-num">
                            <div>
                                <label for="shipping_number" class="ds-field-label">Número</label>
                                <input type="text" id="shipping_number" name="shipping_number" value="<?= $savedNumber ?>" placeholder="123" class="ds-field-input" required>
                            </div>
                            <div>
                                <label for="shipping_complement" class="ds-field-label">Complemento</label>
                                <input type="text" id="shipping_complement" name="shipping_complement" value="<?= $savedComplement ?>" placeholder="Apto, Bloco..." class="ds-field-input">
                            </div>
                        </div>
                        <div class="ds-field-group">
                            <label for="shipping_neighborhood" class="ds-field-label">Bairro<?= $addrProfile['neighborhood_required'] ? '' : ' (Opcional)' ?></label>
                            <input type="text" id="shipping_neighborhood" name="shipping_neighborhood" value="<?= $savedNeighborhood ?>" placeholder="Bairro" class="ds-field-input" <?= $addrProfile['neighborhood_required'] ? 'required' : '' ?>>
                        </div>
                        <div class="ds-field-row ds-field-row-city">
                            <div>
                                <label for="shipping_city" class="ds-field-label">Cidade</label>
                                <input type="text" id="shipping_city" name="shipping_city" value="<?= $savedCity ?>" placeholder="Cidade" class="ds-field-input" required>
                            </div>
                            <div>
                                <label for="shipping_state" class="ds-field-label"><?= htmlspecialchars($addrProfile['state_label']) ?></label>
                                <input type="text" id="shipping_state" name="shipping_state" value="<?= $savedState ?>" placeholder="<?= htmlspecialchars($addrProfile['state_placeholder']) ?>" maxlength="<?= (int)$addrProfile['state_maxlength'] ?>" class="ds-field-input" style="<?= $addrProfile['is_br'] ? 'text-transform: uppercase; text-align: center;' : '' ?>" <?= $addrProfile['state_required'] ? 'required' : '' ?>>
                            </div>
                        </div>

                        <!-- Checkbox para Salvar Endereço na Conta -->
                        <div style="margin-top: 12px; padding-top: 10px; border-top: 1px dashed rgba(255,255,255,0.08); display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" id="save_address_to_account" name="save_address_to_account" value="1" checked style="width: 16px; height: 16px; cursor: pointer; accent-color: #00d284;">
                            <label for="save_address_to_account" style="font-size: 0.8rem; color: #cbd5e1; cursor: pointer; user-select: none;">
                                💾 Salvar/atualizar este endereço na minha conta para compras futuras
                            </label>
                        </div>
                    </div>

                    <!-- Opções de Envio / Frete -->
                    <div style="background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 16px; margin-bottom: 16px;">
                        <h3 style="font-size: 0.92rem; font-weight: 700; color: #fff; margin: 0 0 12px 0; display: flex; align-items: center; gap: 8px;">
                            <span>📦</span> 3. Opção de Envio
                        </h3>
                        <label id="label_shipping_standard" class="ds-shipping-choice" style="display: flex; align-items: center; justify-content: space-between; padding: 12px 14px; border: 1.5px solid #00d284; border-radius: 8px; margin-bottom: 8px; cursor: pointer; background: rgba(0,210,132,0.06); transition: all 0.2s;">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <input type="radio" name="shipping_method_radio" value="standard" checked onchange="if(this.checked) updateShippingMethod('standard')" style="accent-color: #00d284; transform: scale(1.15);">
                                <div>
                                    <div style="font-weight: 700; color: #fff; font-size: 0.88rem;">Frete Padrão com Rastreamento</div>
                                    <div style="font-size: 0.76rem; color: #94a3b8;">Entrega em 3 a 7 dias úteis (Estoque Brasil) ou 15 a 25 dias (Internacional)</div>
                                </div>
                            </div>
                            <span style="font-weight: 800; color: <?= ($standardShippingPrice ?? 0.0) > 0 ? '#fbbf24' : '#00d284' ?>; font-size: 0.92rem;">
                                <?= ($standardShippingPrice ?? 0.0) > 0 ? ('R$ ' . number_format((float)$standardShippingPrice, 2, ',', '.')) : 'GRÁTIS' ?>
                            </span>
                        </label>
                        <label id="label_shipping_express" class="ds-shipping-choice" style="display: flex; align-items: center; justify-content: space-between; padding: 12px 14px; border: 1.5px solid rgba(255,255,255,0.12); border-radius: 8px; cursor: pointer; background: rgba(255,255,255,0.02); transition: all 0.2s;">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <input type="radio" name="shipping_method_radio" value="express" onchange="if(this.checked) updateShippingMethod('express')" style="accent-color: #00d284; transform: scale(1.15);">
                                <div>
                                    <div style="font-weight: 700; color: #fff; font-size: 0.88rem;">⚡ Envio Expresso Prioritário (Sedex)</div>
                                    <div style="font-size: 0.76rem; color: #94a3b8;">
                                        Despacho prioritário imediato + seguro de transporte
                                        <span id="checkout_weight_badge" style="display: inline-block; padding: 1px 6px; border-radius: 4px; background: rgba(69,243,255,0.12); color: #45f3ff; font-weight: 600; font-size: 0.72rem; margin-left: 4px;">
                                            <?= (int)($productWeightInGrams ?? 200) ?>g
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <span id="checkout_express_price_badge" style="font-weight: 800; color: #45f3ff; font-size: 0.92rem;">+ R$ <?= number_format($expressShippingBasePrice ?? 19.90, 2, ',', '.') ?></span>
                        </label>
                    </div>
                    <?php endif; ?>

                    <h3 style="font-size: 0.92rem; font-weight: 700; color: #fff; margin: 16px 0 12px 0; display: flex; align-items: center; gap: 8px;">
                        <span>💳</span> <?= $isPhysicalOrDropship ? '4. Meio de Pagamento' : 'Escolha a Forma de Pagamento' ?>
                    </h3>
                    <?php if (!$hasMercadoPago && !$hasStripe && !$hasPayPal): ?>
                        <div style="background: rgba(239,68,68,0.1); border: 1px solid rgba(239,68,68,0.3); color: #ef4444; padding: 14px 16px; border-radius: 8px; font-size: 0.9rem; margin-bottom: 16px;">
                            ⚠️ Nenhum gateway de pagamento com credenciais ativas foi encontrado para este item. Por favor, contate o administrador.
                        </div>
                    <?php endif; ?>

                    <?php if ($hasPayPal): ?>
                    <label class="ds-method-option <?= ($coursePlatform === 'paypal' || (!$hasMercadoPago && !$hasStripe)) ? 'active' : '' ?>">
                        <input type="radio" name="payment_method" value="paypal" onchange="if(this.checked) selectPaymentMethod('paypal', 'paypal')" <?= ($coursePlatform === 'paypal' || (!$hasMercadoPago && !$hasStripe)) ? 'checked' : '' ?>>
                        <div style="flex:1;">
                            <strong style="color: #fff; display: block; font-size: 0.95rem;">🅿️ PayPal (Saldo PayPal &amp; Cartão Internacional)</strong>
                            <span style="font-size: 0.8rem; color: #38bdf8;">Ambiente oficial global do PayPal com conversão de moeda e proteção ao comprador</span>
                        </div>
                    </label>
                    <?php endif; ?>

                    <?php if ($hasMercadoPago): ?>
                    <label class="ds-method-option <?= ($hasMercadoPago && $coursePlatform !== 'paypal' && $coursePlatform !== 'stripe') ? 'active' : '' ?>">
                        <input type="radio" name="payment_method" value="pix" onchange="if(this.checked) selectPaymentMethod('pix', 'mercadopago')" <?= ($hasMercadoPago && $coursePlatform !== 'paypal' && $coursePlatform !== 'stripe') ? 'checked' : '' ?>>
                        <div style="flex:1;">
                            <strong style="color: #fff; display: block; font-size: 0.95rem;">⚡ Pix Instantâneo (QR Code na Tela)</strong>
                            <span style="font-size: 0.8rem; color: var(--accent-cyan);">Aprovação em segundos e liberação imediata no seu painel</span>
                        </div>
                    </label>

                    <label class="ds-method-option">
                        <input type="radio" name="payment_method" value="checkout_pro" onchange="if(this.checked) selectPaymentMethod('checkout_pro', 'mercadopago')">
                        <div style="flex:1;">
                            <strong style="color: #fff; display: block; font-size: 0.95rem;">💳 Cartão de Crédito (até 12x), Débito, Boleto ou Saldo</strong>
                            <span style="font-size: 0.8rem; color: var(--text-muted);">Pague no ambiente seguro oficial do Mercado Pago com todas as opções liberadas</span>
                        </div>
                    </label>
                    <?php endif; ?>

                    <?php if ($hasStripe): ?>
                    <label class="ds-method-option <?= ($coursePlatform === 'stripe' || (!$hasMercadoPago && !$hasPayPal)) ? 'active' : '' ?>">
                        <input type="radio" name="payment_method" value="stripe" onchange="if(this.checked) selectPaymentMethod('stripe', 'stripe')" <?= ($coursePlatform === 'stripe' || (!$hasMercadoPago && !$hasPayPal)) ? 'checked' : '' ?>>
                        <div style="flex:1;">
                            <strong style="color: #fff; display: block; font-size: 0.95rem;">🌐 Cartão de Crédito Global / Apple Pay (Stripe)</strong>
                            <span style="font-size: 0.8rem; color: #c084fc;">Checkout seguro oficial do Stripe para cartões nacionais e internacionais</span>
                        </div>
                    </label>
                    <?php endif; ?>

                    <!-- Campo de CPF do Pagador (Obrigatório pelo Banco Central para Pix) -->
                    <div id="cpf_field_group" style="margin: 16px 0 12px 0; padding: 14px 16px; background: rgba(255,255,255,0.03); border: 1px solid rgba(69,243,255,0.25); border-radius: 8px; <?= (!$hasMercadoPago || $coursePlatform === 'paypal' || $coursePlatform === 'stripe') ? 'display:none;' : '' ?>">
                        <label for="payer_cpf" style="display: flex; justify-content: space-between; align-items: center; font-size: 0.88rem; font-weight: 700; color: #fff; margin-bottom: 6px;">
                            <span>🆔 CPF do Pagador</span>
                            <span id="cpf_required_badge" style="color: var(--accent-cyan); font-size: 0.76rem; font-weight: 600;">(Obrigatório para Pix)</span>
                        </label>
                        <input type="text" id="payer_cpf" name="payer_cpf" value="<?= $userCpf ?>" inputmode="numeric" placeholder="000.000.000-00" maxlength="14" style="width: 100%; padding: 12px 14px; background: #06090e; border: 1px solid rgba(255,255,255,0.2); border-radius: 6px; color: #fff; font-size: 1rem; font-family: monospace; outline: none; transition: border-color 0.2s;" oninput="formatCpfInput(this)">
                        <span style="display: block; font-size: 0.76rem; color: var(--text-muted); margin-top: 6px;">
                            Exigência do Banco Central do Brasil para emissão e liquidação instantânea de Pix.
                        </span>
                    </div>

                    <button type="submit" id="btn_submit_payment" class="ds-btn-pay" <?= (!$hasMercadoPago && !$hasStripe && !$hasPayPal) ? 'disabled style="opacity:0.5; cursor:not-allowed;"' : '' ?>>
                        <span id="btn_submit_payment_text">Finalizar Pagamento (R$ <?= $formattedTotal ?>)</span>
                    </button>
                </form>

                <!-- Box Dinâmica para Pix Instantâneo -->
                <div id="pix_result_box" class="ds-pix-box">
                    <div style="font-size: 2.2rem; margin-bottom: 8px;">📱</div>
                    <h3 style="color: #fff; font-size: 1.15rem; margin-bottom: 4px;">Pague com o Pix para liberar agora!</h3>
                    <p style="color: var(--text-muted); font-size: 0.84rem;">Abra o aplicativo do seu banco e escaneie o código ou use o Copia-e-Cola:</p>
                    <div id="pix_qr_image_wrap" style="margin: 12px 0;"></div>
                    <textarea id="pix_copia_cola_text" class="ds-pix-code-area" rows="3" readonly></textarea>
                    <button type="button" onclick="copyPixCode()" class="ds-btn-pay" style="margin-top: 8px; padding: 10px; font-size: 0.92rem; background: var(--accent-cyan); color: #000;">
                        📋 Copiar Código Pix
                    </button>
                    <p id="pix_status_hint" style="color: var(--accent-green); font-size: 0.85rem; margin-top: 12px; font-weight: 600;">
                        ⏳ Aguardando confirmação do banco...
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Sistema Oficial de Notificações Toast -->
    <script src="<?= $baseUrl ?>/assets/js/core/toast.js"></script>

    <script>
        var baseUrl = <?= json_encode($baseUrl) ?>;
        var csrfToken = <?= json_encode($csrfToken) ?>;
        var courseId = <?= (int)$courseId ?>;
        var unitPrice = <?= json_encode((float)$unitPrice) ?>;
        var currentQty = <?= (int)$quantity ?>;
        var unitWeightInGrams = <?= (int)($productWeightInGrams ?? 200) ?>;
        var isItemRemoved = false;
        var hasAvailableGateway = <?= ($hasMercadoPago || $hasStripe || $hasPayPal) ? 'true' : 'false' ?>;
        var selectedMethod = 'pix';
        var standardShippingPrice = <?= json_encode((float)($standardShippingPrice ?? 0.0)) ?>;
        var shippingExtraPrice = standardShippingPrice;
        var selectedShippingMethod = 'standard';
        var checkoutVariantsData = <?= json_encode($productVariants, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;

        function onCheckoutVariantAxisChange(silent) {
            if (!checkoutVariantsData || checkoutVariantsData.length === 0) return;
            var selects = document.querySelectorAll('.ds-checkout-variant-axis');
            var selectedOpts = {};
            selects.forEach(function(sel) {
                var axis = sel.getAttribute('data-axis');
                if (axis) selectedOpts[axis] = sel.value;
            });

            var matched = null;
            for (var i = 0; i < checkoutVariantsData.length; i++) {
                var v = checkoutVariantsData[i];
                var isMatch = true;
                for (var ax in selectedOpts) {
                    if (v.options && v.options[ax] !== selectedOpts[ax]) {
                        isMatch = false;
                        break;
                    }
                }
                if (isMatch) {
                    matched = v;
                    break;
                }
            }

            if (matched) {
                var skuVal = matched.sku_id || matched.skuId || matched.sku || '';
                var skuInput = document.getElementById('item_sku');
                if (skuInput) skuInput.value = skuVal;

                var titleBadge = document.getElementById('checkout_variant_title_badge');
                if (titleBadge) {
                    titleBadge.textContent = matched.title || matched.short_label || (Object.values(selectedOpts).join(' / '));
                }

                var imgVal = matched.image_url || matched.imageUrl || matched.image || '';
                if (imgVal) {
                    var thumb = document.querySelector('.ds-checkout-course-thumb');
                    if (thumb) thumb.src = imgVal;
                }

                var priceVal = matched.price_brl || matched.priceBrl || matched.price || 0;
                if (priceVal && parseFloat(priceVal) > 0) {
                    unitPrice = parseFloat(priceVal);
                    var unitPriceEl = document.getElementById('checkout_unit_price_val');
                    if (unitPriceEl) unitPriceEl.textContent = 'R$ ' + formatBrlAmount(unitPrice);
                    updateOrderTotalsUI();
                }

                if (!silent) {
                    showNotify('Opção selecionada: ' + (matched.title || Object.values(selectedOpts).join(' / ')), 'info');
                }
            }
        }

        function calcExpressShippingForQty(qty) {
            var totalWeight = unitWeightInGrams * Math.max(1, qty);
            if (totalWeight <= 300) return 19.90;
            if (totalWeight <= 1000) return 29.90;
            if (totalWeight <= 2000) return 39.90;
            var extraKg = Math.ceil((totalWeight - 2000) / 1000);
            return Math.round((39.90 + (extraKg * 10.00)) * 100) / 100;
        }

        function getFormattedWeightForQty(qty) {
            var totalGrams = unitWeightInGrams * Math.max(1, qty);
            if (totalGrams >= 1000) {
                var kg = totalGrams / 1000;
                return (totalGrams % 1000 === 0 ? kg.toFixed(0) : kg.toFixed(1)).replace('.', ',') + ' kg';
            }
            return totalGrams + 'g';
        }

        function updateShippingMethod(method) {
            selectedShippingMethod = method;
            var currentExpressPrice = calcExpressShippingForQty(currentQty);
            shippingExtraPrice = (method === 'express') ? currentExpressPrice : standardShippingPrice;

            var stdLabel = document.getElementById('label_shipping_standard');
            var expLabel = document.getElementById('label_shipping_express');
            var stdRadio = document.querySelector('input[name="shipping_method_radio"][value="standard"]');
            var expRadio = document.querySelector('input[name="shipping_method_radio"][value="express"]');

            if (method === 'express') {
                if (expRadio) expRadio.checked = true;
                if (expLabel) {
                    expLabel.style.borderColor = '#45f3ff';
                    expLabel.style.background = 'rgba(69,243,255,0.08)';
                }
                if (stdLabel) {
                    stdLabel.style.borderColor = 'rgba(255,255,255,0.12)';
                    stdLabel.style.background = 'rgba(255,255,255,0.02)';
                }
            } else {
                if (stdRadio) stdRadio.checked = true;
                if (stdLabel) {
                    stdLabel.style.borderColor = '#00d284';
                    stdLabel.style.background = 'rgba(0,210,132,0.06)';
                }
                if (expLabel) {
                    expLabel.style.borderColor = 'rgba(255,255,255,0.12)';
                    expLabel.style.background = 'rgba(255,255,255,0.02)';
                }
            }

            var shippingLineVal = document.getElementById('checkout_shipping_line_val');
            if (shippingLineVal) {
                if (shippingExtraPrice > 0) {
                    var shipTag = (method === 'express')
                        ? (' (Sedex - ' + getFormattedWeightForQty(currentQty) + ')')
                        : ' (Padrão)';
                    shippingLineVal.textContent = '+ R$ ' + formatBrlAmount(shippingExtraPrice) + shipTag;
                    shippingLineVal.style.color = '#45f3ff';
                } else {
                    shippingLineVal.textContent = 'GRÁTIS (Padrão)';
                    shippingLineVal.style.color = 'var(--accent-green)';
                }
            }

            var expBadge = document.getElementById('checkout_express_price_badge');
            var totalGrams = unitWeightInGrams * currentQty;
            var extraNote = '';
            if (totalGrams > 2000) {
                var extraKg = Math.ceil((totalGrams - 2000) / 1000);
                extraNote = ' (+' + extraKg + 'kg extra)';
            }
            if (expBadge) {
                expBadge.textContent = '+ R$ ' + formatBrlAmount(currentExpressPrice) + extraNote;
            }
            var weightBadge = document.getElementById('checkout_weight_badge');
            if (weightBadge) {
                if (currentQty > 1) {
                    weightBadge.textContent = currentQty + 'x ' + unitWeightInGrams + 'g (' + getFormattedWeightForQty(currentQty) + ')';
                } else {
                    weightBadge.textContent = getFormattedWeightForQty(currentQty);
                }
            }

            updateOrderTotalsUI();
        }

        function formatBrlAmount(val) {
            return Number(val || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function getCurrentFormattedTotal() {
            return formatBrlAmount((unitPrice * currentQty) + shippingExtraPrice);
        }

        function updateOrderTotalsUI() {
            var formatted = getCurrentFormattedTotal();
            var subtotalFormatted = formatBrlAmount(unitPrice * currentQty);
            var qtyEl = document.getElementById('checkout_qty_display');
            var subEl = document.getElementById('checkout_subtotal_val');
            var totEl = document.getElementById('checkout_total_val');
            if (qtyEl) qtyEl.textContent = String(currentQty);
            if (subEl) subEl.textContent = 'R$ ' + subtotalFormatted;
            if (totEl) totEl.textContent = 'R$ ' + formatted;
            selectPaymentMethod(selectedMethod, selectedGateway);
        }

        function adjustCheckoutQty(delta) {
            if (isItemRemoved) return;
            var nextQty = currentQty + delta;
            if (nextQty < 1) {
                removeCheckoutItem();
                return;
            }
            if (nextQty > 99) nextQty = 99;
            currentQty = nextQty;
            if (selectedShippingMethod === 'express') {
                updateShippingMethod('express');
            } else {
                updateShippingMethod('standard');
            }
        }

        function removeCheckoutItem() {
            isItemRemoved = true;
            var summaryEl = document.getElementById('checkout_item_summary');
            var emptyEl = document.getElementById('checkout_empty_state');
            var btn = document.getElementById('btn_submit_payment');
            if (summaryEl) summaryEl.style.display = 'none';
            if (emptyEl) emptyEl.style.display = 'block';
            if (btn) btn.disabled = true;
            showNotify('Produto removido do resumo de compra.', 'info');
        }

        function restoreCheckoutItem() {
            isItemRemoved = false;
            if (currentQty < 1) currentQty = 1;
            var summaryEl = document.getElementById('checkout_item_summary');
            var emptyEl = document.getElementById('checkout_empty_state');
            var btn = document.getElementById('btn_submit_payment');
            if (summaryEl) summaryEl.style.display = 'block';
            if (emptyEl) emptyEl.style.display = 'none';
            if (btn) btn.disabled = !hasAvailableGateway;
            updateOrderTotalsUI();
            showNotify('Produto restabelecido no pedido!', 'success');
        }

        function showNotify(msg, type) {
            type = type || 'info';
            if (window.DS && window.DS.ui && window.DS.ui.toast) {
                if (type === 'error') DS.ui.toast.error(msg);
                else if (type === 'success') DS.ui.toast.success(msg);
                else if (type === 'warning') DS.ui.toast.warning(msg);
                else DS.ui.toast.info(msg);
            } else {
                console.log('[' + type + '] ' + msg);
            }
        }

        function formatCpfInput(el) {
            var v = el.value.replace(/\D/g, '').slice(0, 11);
            if (v.length > 9) {
                el.value = v.replace(/(\d{3})(\d{3})(\d{3})(\d{1,2})/, '$1.$2.$3-$4');
            } else if (v.length > 6) {
                el.value = v.replace(/(\d{3})(\d{3})(\d{1,3})/, '$1.$2.$3');
            } else if (v.length > 3) {
                el.value = v.replace(/(\d{3})(\d{1,3})/, '$1.$2');
            } else {
                el.value = v;
            }
        }

        const DS_IS_BR = <?= $addrProfile['is_br'] ? 'true' : 'false' ?>;

        function formatPhoneInput(el) {
            if (!DS_IS_BR) return;
            var v = el.value.replace(/\D/g, '').slice(0, 11);
            if (v.length > 10) {
                el.value = v.replace(/(\d{2})(\d{5})(\d{1,4})/, '($1) $2-$3');
            } else if (v.length > 6) {
                el.value = v.replace(/(\d{2})(\d{4})(\d{1,4})/, '($1) $2-$3');
            } else if (v.length > 2) {
                el.value = v.replace(/(\d{2})(\d{1,5})/, '($1) $2');
            } else if (v.length > 0) {
                el.value = '(' + v;
            } else {
                el.value = '';
            }
        }

        function formatCepAndSearch(el) {
            if (!DS_IS_BR) return;
            var v = el.value.replace(/\D/g, '').slice(0, 8);
            if (v.length > 5) {
                el.value = v.replace(/(\d{5})(\d{1,3})/, '$1-$2');
            } else {
                el.value = v;
            }
            if (v.length === 8) {
                fetch('https://viacep.com.br/ws/' + v + '/json/')
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (!data.erro) {
                            var addr = document.getElementById('shipping_address');
                            var neigh = document.getElementById('shipping_neighborhood');
                            var city = document.getElementById('shipping_city');
                            var uf = document.getElementById('shipping_state');
                            var num = document.getElementById('shipping_number');
                            if (addr && data.logradouro) addr.value = data.logradouro;
                            if (neigh && data.bairro) neigh.value = data.bairro;
                            if (city && data.localidade) city.value = data.localidade;
                            if (uf && data.uf) uf.value = data.uf;
                            if (num) num.focus();
                            showNotify('Endereço preenchido automaticamente via CEP!', 'success');
                        }
                    })
                    .catch(function() {});
            }
        }

        selectedMethod = 'pix';
        var selectedGateway = 'mercadopago';

        function selectPaymentMethod(m, g) {
            selectedMethod = m;
            selectedGateway = g || (m === 'stripe' ? 'stripe' : (m === 'paypal' ? 'paypal' : 'mercadopago'));
            document.querySelectorAll('.ds-method-option').forEach(function(el) {
                el.classList.remove('active');
            });
            var rad = document.querySelector('input[value="' + m + '"]');
            if (rad) {
                rad.checked = true;
                rad.closest('.ds-method-option').classList.add('active');
            }

            var cpfGroup = document.getElementById('cpf_field_group');
            var btnText = document.getElementById('btn_submit_payment_text');
            var isPhysicalItem = <?= $isPhysicalOrDropship ? 'true' : 'false' ?>;
            var isBrCountry = <?= !empty($addrProfile['is_br']) ? 'true' : 'false' ?>;
            var keepCpfVisible = isPhysicalItem && isBrCountry;
            var formattedTotalNow = getCurrentFormattedTotal();
            if (m === 'pix') {
                if (cpfGroup) cpfGroup.style.display = 'block';
                if (btnText) btnText.textContent = '⚡ Gerar QR Code Pix (R$ ' + formattedTotalNow + ')';
            } else if (m === 'checkout_pro') {
                if (cpfGroup) cpfGroup.style.display = keepCpfVisible ? 'block' : 'none';
                if (btnText) btnText.textContent = '💳 Pagar com Mercado Pago (R$ ' + formattedTotalNow + ')';
            } else if (m === 'stripe') {
                if (cpfGroup) cpfGroup.style.display = keepCpfVisible ? 'block' : 'none';
                if (btnText) btnText.textContent = '🌐 Pagar com Cartão / Stripe (R$ ' + formattedTotalNow + ')';
            } else if (m === 'paypal') {
                if (cpfGroup) cpfGroup.style.display = keepCpfVisible ? 'block' : 'none';
                if (btnText) btnText.textContent = '🅿️ Pagar com PayPal (R$ ' + formattedTotalNow + ')';
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            var skuInputInit = document.getElementById('item_sku');
            if (checkoutVariantsData && checkoutVariantsData.length > 0 && skuInputInit && !skuInputInit.value.trim()) {
                onCheckoutVariantAxisChange(true);
            }
            var cpfEl = document.getElementById('payer_cpf');
            if (cpfEl && cpfEl.value) {
                formatCpfInput(cpfEl);
            }
            var phoneEl = document.getElementById('payer_phone');
            if (phoneEl && phoneEl.value) {
                formatPhoneInput(phoneEl);
            }

            // Pré-carrega o CEP se foi passado na URL ou salvo no simulador da página do produto (caso o campo ainda esteja vazio)
            var zipInput = document.getElementById('shipping_zip');
            var urlCep = <?= json_encode((string)($_GET['shipping_zip'] ?? '')) ?>;
            try {
                if (!urlCep) {
                    urlCep = localStorage.getItem('rachidd_user_shipping_cep') || '';
                }
            } catch(e) {}
            if (zipInput && (!zipInput.value.trim() || <?= json_encode(!empty($_GET['shipping_zip'])) ?>) && urlCep) {
                zipInput.value = urlCep;
                formatCepAndSearch(zipInput);
            }
            <?php if ($hasPayPal && ($coursePlatform === 'paypal' || (!$hasMercadoPago && !$hasStripe))): ?>
            selectPaymentMethod('paypal', 'paypal');
            <?php elseif ($hasStripe && ($coursePlatform === 'stripe' || (!$hasMercadoPago && !$hasPayPal))): ?>
            selectPaymentMethod('stripe', 'stripe');
            <?php elseif ($hasMercadoPago): ?>
            selectPaymentMethod('pix', 'mercadopago');
            <?php elseif ($hasPayPal): ?>
            selectPaymentMethod('paypal', 'paypal');
            <?php elseif ($hasStripe): ?>
            selectPaymentMethod('stripe', 'stripe');
            <?php endif; ?>
        });

        var pixPollInterval = null;

        function startPixPolling(orderRef) {
            if (pixPollInterval) clearInterval(pixPollInterval);
            pixPollInterval = setInterval(function() {
                if (!orderRef) return;
                fetch(baseUrl + '/checkout/status/' + encodeURIComponent(orderRef), {
                    headers: { 'Accept': 'application/json' }
                })
                .then(function(r) { return r.json(); })
                .then(function(res) {
                    if (res && res.paid) {
                        clearInterval(pixPollInterval);
                        var hint = document.getElementById('pix_status_hint');
                        var isPhysical = <?= $isPhysicalOrDropship ? 'true' : 'false' ?>;
                        if (hint) {
                            hint.innerHTML = isPhysical ? '✅ Pagamento confirmado pelo banco! Pedido registrado com sucesso...' : '✅ Pagamento confirmado pelo banco! Liberando seu curso...';
                            hint.style.color = '#00d284';
                        }
                        showNotify('🎉 Pagamento Pix confirmado com sucesso! Redirecionando...', 'success');
                        setTimeout(function() {
                            window.location.href = res.redirect_url || (isPhysical ? (baseUrl + '/checkout/sucesso/' + encodeURIComponent(orderRef)) : (baseUrl + '/aluno/painel'));
                        }, 1200);
                    }
                })
                .catch(function() {});
            }, 3500);
        }

        function handlePaymentSubmit(e) {
            e.preventDefault();
            if (isItemRemoved || currentQty < 1) {
                showNotify('O item foi removido do pedido. Restabeleça o produto antes de finalizar.', 'warning');
                return;
            }
            var btn = document.getElementById('btn_submit_payment');
            var btnText = document.getElementById('btn_submit_payment_text');
            var cpfInput = document.getElementById('payer_cpf');
            var rawCpf = cpfInput ? cpfInput.value.replace(/\D/g, '') : '';

            var isPhysical = <?= $isPhysicalOrDropship ? 'true' : 'false' ?>;
            var payerNameEl = document.getElementById('payer_name');
            var payerEmailEl = document.getElementById('payer_email');
            var payerPhoneEl = document.getElementById('payer_phone');
            var shipZipEl = document.getElementById('shipping_zip');
            var shipAddrEl = document.getElementById('shipping_address');
            var shipNumEl = document.getElementById('shipping_number');
            var shipCompEl = document.getElementById('shipping_complement');
            var shipNeighEl = document.getElementById('shipping_neighborhood');
            var shipCityEl = document.getElementById('shipping_city');
            var shipStateEl = document.getElementById('shipping_state');

            if (isPhysical) {
                var isBrAddr = <?= !empty($addrProfile['is_br']) ? 'true' : 'false' ?>;
                var rawPhone = payerPhoneEl ? payerPhoneEl.value.replace(/\D/g, '') : '';
                if (payerNameEl && !payerNameEl.value.trim()) {
                    showNotify('Informe seu nome completo para entrega.', 'warning');
                    payerNameEl.focus();
                    return;
                }
                if (payerEmailEl && !payerEmailEl.value.trim()) {
                    showNotify('Informe seu e-mail para receber o rastreio.', 'warning');
                    payerEmailEl.focus();
                    return;
                }
                if (rawPhone.length < (isBrAddr ? 10 : 8)) {
                    showNotify('Informe seu WhatsApp / Telefone com DDD para envio do rastreio e contato da transportadora.', 'warning');
                    if (payerPhoneEl) payerPhoneEl.focus();
                    return;
                }
                if (isBrAddr && rawCpf.length !== 11 && rawCpf.length !== 14) {
                    showNotify('Informe seu CPF (11 dígitos) — obrigatório pela Receita Federal para entrega no Brasil.', 'warning');
                    if (cpfInput) {
                        cpfInput.focus();
                        cpfInput.style.borderColor = '#45f3ff';
                    }
                    return;
                }
                if (shipZipEl && !shipZipEl.value.trim()) {
                    showNotify('Informe o CEP para entrega.', 'warning');
                    shipZipEl.focus();
                    return;
                }
                if (shipAddrEl && !shipAddrEl.value.trim()) {
                    showNotify('Informe a rua / logradouro de entrega.', 'warning');
                    shipAddrEl.focus();
                    return;
                }
                if (shipNumEl && !shipNumEl.value.trim()) {
                    showNotify('Informe o número do endereço.', 'warning');
                    shipNumEl.focus();
                    return;
                }
                if (isBrAddr && shipNeighEl && !shipNeighEl.value.trim()) {
                    showNotify('Informe o bairro de entrega.', 'warning');
                    shipNeighEl.focus();
                    return;
                }
                if (shipCityEl && !shipCityEl.value.trim()) {
                    showNotify('Informe a cidade de entrega.', 'warning');
                    shipCityEl.focus();
                    return;
                }
                if (isBrAddr && shipStateEl && shipStateEl.value.trim().length < 2) {
                    showNotify('Informe o estado (UF) de entrega.', 'warning');
                    shipStateEl.focus();
                    return;
                }
            }

            if (selectedMethod === 'pix' && rawCpf.length !== 11) {
                showNotify('Por favor, informe seu CPF com 11 dígitos para emissão do Pix.', 'warning');
                if (cpfInput) {
                    cpfInput.focus();
                    cpfInput.style.borderColor = '#45f3ff';
                }
                return;
            }

            btn.disabled = true;
            if (btnText) btnText.textContent = '⏳ Processando Pagamento...';

            showNotify('Conectando ao gateway de pagamento seguro...', 'info');

            var gateway = selectedGateway;

            var payload = {
                csrf_token: csrfToken,
                course_id: courseId,
                item_type: <?= json_encode((string)($course['type'] ?? ($isPhysicalOrDropship ? 'dropship_product' : 'course'))) ?>,
                sku: document.getElementById('item_sku') ? document.getElementById('item_sku').value : '',
                quantity: currentQty,
                gateway: gateway,
                payment_method: selectedMethod,
                payer_cpf: rawCpf,
                payer_name: (payerNameEl && payerNameEl.value.trim()) ? payerNameEl.value.trim() : <?= json_encode(html_entity_decode($userName, ENT_QUOTES, 'UTF-8'), JSON_UNESCAPED_UNICODE) ?>,
                payer_email: (payerEmailEl && payerEmailEl.value.trim()) ? payerEmailEl.value.trim() : <?= json_encode(html_entity_decode($userEmail, ENT_QUOTES, 'UTF-8'), JSON_UNESCAPED_UNICODE) ?>,
                payer_phone: payerPhoneEl ? payerPhoneEl.value.trim() : '',
                payer_birth_date: document.getElementById('payer_birth_date') ? document.getElementById('payer_birth_date').value.trim() : '',
                shipping_zip: shipZipEl ? shipZipEl.value.trim() : '',
                shipping_address: shipAddrEl ? shipAddrEl.value.trim() : '',
                shipping_number: shipNumEl ? shipNumEl.value.trim() : '',
                shipping_complement: shipCompEl ? shipCompEl.value.trim() : '',
                shipping_neighborhood: shipNeighEl ? shipNeighEl.value.trim() : '',
                shipping_city: shipCityEl ? shipCityEl.value.trim() : '',
                shipping_state: shipStateEl ? shipStateEl.value.trim() : '',
                shipping_method: selectedShippingMethod,
                shipping_price: shippingExtraPrice,
                save_address_to_account: document.getElementById('save_address_to_account') ? document.getElementById('save_address_to_account').checked : true
            };

            fetch(baseUrl + '/checkout/process', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify(payload)
            })
            .then(function(res) {
                return res.text().then(function(text) {
                    try {
                        return JSON.parse(text);
                    } catch (parseErr) {
                        console.error('Resposta não-JSON recebida:', text);
                        throw new Error('Resposta inválida do servidor: ' + text.substring(0, 100));
                    }
                });
            })
            .then(function(data) {
                btn.disabled = false;
                selectPaymentMethod(selectedMethod);

                if (data && data.success) {
                    if (data.status === 'approved') {
                        showNotify(data.message || 'Pagamento aprovado com sucesso! Redirecionando...', 'success');
                        setTimeout(function() {
                            window.location.href = data.redirect_url || (isPhysical && data.order_ref ? (baseUrl + '/checkout/sucesso/' + encodeURIComponent(data.order_ref)) : (baseUrl + '/aluno/painel'));
                        }, 1200);
                    } else if (data.payment_method === 'pix' && (data.pix_copia_e_cola || data.pix_qr_code)) {
                        if (isPhysical && data.success_url) {
                            showNotify('PIX gerado! Abrindo tela persistente do seu pedido...', 'success');
                            window.location.href = data.success_url;
                            return;
                        }
                        showNotify('Chave Pix gerada! Escaneie o QR Code ou copie o código abaixo.', 'success');
                        var box = document.getElementById('pix_result_box');
                        box.style.display = 'block';
                        document.getElementById('pix_copia_cola_text').value = data.pix_copia_e_cola || '';

                        var rawQr = String(data.pix_qr_code || '').trim();
                        var qrImgUrl = '';
                        if (rawQr !== '') {
                            qrImgUrl = (rawQr.indexOf('http://') === 0 || rawQr.indexOf('https://') === 0 || rawQr.indexOf('data:') === 0)
                                ? rawQr
                                : ('data:image/png;base64,' + rawQr);
                        } else if (data.pix_copia_e_cola) {
                            qrImgUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&margin=8&data=' + encodeURIComponent(data.pix_copia_e_cola);
                        }
                        var qrWrap = document.getElementById('pix_qr_image_wrap');
                        qrWrap.innerHTML = '';
                        if (qrImgUrl) {
                            var qrImg = document.createElement('img');
                            qrImg.src = qrImgUrl;
                            qrImg.alt = 'QR Code Pix';
                            qrImg.style.cssText = 'max-width:210px; border-radius:10px; border:2px solid rgba(69,243,255,0.4); padding:8px; background:#fff; box-shadow:0 6px 20px rgba(0,0,0,0.5); display:inline-block;';
                            qrWrap.appendChild(qrImg);
                        }

                        box.scrollIntoView({ behavior: 'smooth' });
                        if (data.order_ref) {
                            startPixPolling(data.order_ref);
                        }
                    } else if (data.redirect_url) {
                        var targetName = (data.payment_method === 'paypal') ? 'PayPal' : ((data.payment_method === 'stripe') ? 'Stripe' : ((data.payment_method === 'checkout_link') ? 'InfinitePay' : 'Mercado Pago'));
                        showNotify(data.message || ('Redirecionando para o ambiente seguro do ' + targetName + '...'), 'info');
                        setTimeout(function() {
                            window.location.href = data.redirect_url;
                        }, 900);
                    } else if (data.boleto_url) {
                        if (isPhysical && data.success_url) {
                            showNotify('Boleto gerado! Abrindo detalhes do pedido...', 'success');
                            window.location.href = data.success_url;
                            return;
                        }
                        showNotify('Boleto bancário gerado com sucesso!', 'success');
                        window.open(data.boleto_url, '_blank');
                    } else {
                        showNotify(data.message || 'Solicitação processada.', 'info');
                    }
                } else if (data && data.out_of_stock) {
                    showOutOfStockModal(
                        data.message || 'Este produto não está disponível no momento. Gostaria de ver outro produto semelhante?',
                        Array.isArray(data.similar_products) ? data.similar_products : []
                    );
                } else {
                    showNotify((data && data.message) ? data.message : 'Falha ao processar pagamento.', 'error');
                }
            })
            .catch(function(err) {
                btn.disabled = false;
                selectPaymentMethod(selectedMethod);
                showNotify('Erro de conexão ao processar pagamento: ' + err.message, 'error');
            });
        }

        function showOutOfStockModal(message, similarProducts) {
            var existing = document.getElementById('ds_out_of_stock_modal');
            if (existing) existing.remove();

            var esc = function(s) {
                return String(s || '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            };
            var safeUrl = function(u, fallback) {
                var str = String(u || '').trim();
                if (/^(https?:\/\/|\/)/i.test(str)) return str;
                return fallback;
            };

            var cardsHtml = '';
            if (similarProducts && similarProducts.length > 0) {
                cardsHtml = '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-top:16px;">';
                similarProducts.forEach(function(p) {
                    var priceFmt = 'R$ ' + Number(p.price || 0).toFixed(2).replace('.', ',');
                    var imgSrc = safeUrl(p.image, '');
                    var imgHtml = imgSrc
                        ? '<img src="' + esc(imgSrc) + '" alt="' + esc(p.title) + '" style="width:100%;height:110px;object-fit:cover;border-radius:8px;margin-bottom:8px;">'
                        : '';
                    var hrefSafe = safeUrl(p.url, baseUrl + '/loja');
                    cardsHtml += '<a href="' + esc(hrefSafe) + '" style="display:flex;flex-direction:column;background:rgba(255,255,255,0.04);border:1px solid rgba(255,255,255,0.12);border-radius:10px;padding:10px;text-decoration:none;color:#f8fafc;transition:border-color .2s;" onmouseover="this.style.borderColor=\'#45f3ff\'" onmouseout="this.style.borderColor=\'rgba(255,255,255,0.12)\'">'
                        + imgHtml
                        + '<div style="font-size:0.82rem;font-weight:700;line-height:1.3;margin-bottom:6px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">' + esc(p.title) + '</div>'
                        + '<div style="margin-top:auto;font-size:0.9rem;font-weight:800;color:#00d284;">' + esc(priceFmt) + '</div>'
                        + '<div style="margin-top:6px;font-size:0.75rem;color:#45f3ff;font-weight:700;">Ver produto &rarr;</div>'
                        + '</a>';
                });
                cardsHtml += '</div>';
            }

            var modal = document.createElement('div');
            modal.id = 'ds_out_of_stock_modal';
            modal.style.cssText = 'position:fixed;inset:0;z-index:99999;background:rgba(5,10,18,0.82);backdrop-filter:blur(6px);display:flex;align-items:center;justify-content:center;padding:18px;';
            modal.innerHTML = '<div style="max-width:640px;width:100%;background:#111827;border:1px solid rgba(245,158,11,0.45);border-radius:14px;padding:24px;color:#f8fafc;box-shadow:0 20px 50px rgba(0,0,0,0.6);max-height:90vh;overflow-y:auto;">'
                + '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;">'
                + '<h3 style="margin:0;font-size:1.15rem;color:#fbbf24;">⚠️ Produto Indisponível no Momento</h3>'
                + '<button type="button" onclick="document.getElementById(\'ds_out_of_stock_modal\').remove()" style="background:transparent;border:none;color:#94a3b8;font-size:1.3rem;cursor:pointer;line-height:1;">&times;</button>'
                + '</div>'
                + '<p style="margin:12px 0 0;font-size:0.92rem;line-height:1.55;color:#cbd5e1;">' + esc(message) + '</p>'
                + cardsHtml
                + '<div style="margin-top:18px;display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;">'
                + '<button type="button" onclick="document.getElementById(\'ds_out_of_stock_modal\').remove()" style="background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.16);color:#e2e8f0;padding:9px 16px;border-radius:8px;cursor:pointer;font-weight:600;">Fechar</button>'
                + '<a href="' + esc(baseUrl + '/loja') + '" style="background:linear-gradient(135deg,#00d284,#00b370);color:#041016;text-decoration:none;padding:9px 18px;border-radius:8px;font-weight:800;">Explorar Catálogo &rarr;</a>'
                + '</div>'
                + '</div>';
            document.body.appendChild(modal);
        }

        function copyPixCode() {
            var txt = document.getElementById('pix_copia_cola_text');
            txt.select();
            txt.setSelectionRange(0, 99999);
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(txt.value).then(function() {
                    showNotify('Código Pix copiado para a área de transferência!', 'success');
                });
            } else {
                document.execCommand('copy');
                showNotify('Código Pix copiado com sucesso!', 'success');
            }
        }
        document.title = <?= json_encode('Checkout Seguro | ' . html_entity_decode($courseTitle, ENT_QUOTES, 'UTF-8') . ' — RachidD.com', JSON_UNESCAPED_UNICODE) ?>;
    </script>
</section>
