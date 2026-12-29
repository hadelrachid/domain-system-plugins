<?php

declare(strict_types=1);

/**
 * @var \DomainSystem\Plugins\store_customizer\DTO\StoreBrandConfigDto $brand
 * @var string $baseUrl
 * @var string $csrfToken
 * @var ?string $flashSuccess
 * @var ?string $flashError
 */

$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

$headerLinksLines = [];
foreach ($brand->customHeaderLinks as $lnk) {
    $headerLinksLines[] = $lnk['label'] . ' | ' . $lnk['url'];
}
$headerLinksText = implode("\n", $headerLinksLines);
?>
<div style="max-width: 1120px; margin: 0 auto; padding: 24px 18px; color: #f8fafc; font-family: system-ui, -apple-system, sans-serif;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 22px;">
        <div>
            <h1 style="margin: 0; font-size: 24px; font-weight: 800; color: #fff;">🎨 Identidade Visual da Loja (White-Label)</h1>
            <p style="margin: 4px 0 0 0; font-size: 13px; color: #94a3b8;">
                Configure nome, logo, cores, cabeçalho, hero, redes sociais e rodapé do tema <code>dropstore_theme</code> sem mexer em código.
            </p>
        </div>
        <a href="<?= $esc($baseUrl ?: '/') ?>" target="_blank" rel="noopener" style="background: rgba(56,189,248,0.14); border: 1px solid rgba(56,189,248,0.45); color: #7dd3fc; padding: 9px 16px; border-radius: 8px; font-size: 13px; font-weight: 700; text-decoration: none;">
            👁️ Ver Vitrine ao Vivo
        </a>
    </div>

    <?php if (!empty($flashSuccess)): ?>
        <div style="background: rgba(16,185,129,0.14); border: 1px solid rgba(16,185,129,0.45); color: #6ee7b7; padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; font-size: 13.5px; font-weight: 600;">
            <?= $esc($flashSuccess) ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($flashError)): ?>
        <div style="background: rgba(239,68,68,0.14); border: 1px solid rgba(239,68,68,0.45); color: #fca5a5; padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; font-size: 13.5px; font-weight: 600;">
            <?= $esc($flashError) ?>
        </div>
    <?php endif; ?>

    <form action="<?= $esc($baseUrl) ?>/admin/store-customizer" method="POST" enctype="multipart/form-data" style="display: grid; gap: 20px;">
        <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">

        <!-- Card 1: Identidade & Logotipo -->
        <section style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 20px;">
            <h2 style="margin: 0 0 14px 0; font-size: 16px; color: #fbbf24;">1. Identidade da Marca &amp; Logotipo</h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px;">
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Nome da Loja *</label>
                    <input type="text" name="store_name" required value="<?= $esc($brand->storeName) ?>" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Slogan / Subtítulo da Marca</label>
                    <input type="text" name="tagline" value="<?= $esc($brand->tagline) ?>" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Logotipo (Upload Direto ou URL)</label>
                    <input type="text" name="logo_url" value="<?= $esc($brand->logoUrl) ?>" placeholder="/assets/img/logo.svg ou https://..." style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box; margin-bottom: 6px;">
                    <input type="file" name="logo_file" accept="image/png,image/jpeg,image/webp,image/svg+xml" style="width: 100%; font-size: 12px; color: #94a3b8;">
                    <?php if ($brand->logoUrl !== ''): ?>
                        <?php $previewLogo = preg_match('#^https?://#i', $brand->logoUrl) ? $brand->logoUrl : ($baseUrl . '/' . ltrim($brand->logoUrl, '/')); ?>
                        <div style="margin-top: 6px; display: inline-flex; align-items: center; gap: 8px; padding: 4px 10px; background: rgba(255,255,255,0.06); border-radius: 6px;">
                            <img src="<?= $esc($previewLogo) ?>" alt="Prévia Logo" style="height: 28px; width: auto; max-width: 120px; object-fit: contain;">
                            <span style="font-size: 11px; color: #94a3b8;">Logo atual</span>
                        </div>
                    <?php endif; ?>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Favicon (Upload Direto ou URL)</label>
                    <input type="text" name="favicon_url" value="<?= $esc($brand->faviconUrl) ?>" placeholder="/assets/img/favicon.png" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box; margin-bottom: 6px;">
                    <input type="file" name="favicon_file" accept="image/png,image/x-icon,image/svg+xml,image/webp" style="width: 100%; font-size: 12px; color: #94a3b8;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Cartão Social OpenGraph (1200×630)</label>
                    <input type="text" name="og_image_url" value="<?= $esc($brand->ogImageUrl) ?>" placeholder="/assets/img/og-default.jpg" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Google Tag / GA4 (Opcional)</label>
                    <input type="text" name="gtm_id" value="<?= $esc($brand->gtmId) ?>" placeholder="GTM-XXXXXXX ou G-XXXXXXX" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
            </div>
        </section>

        <!-- Card 2: Paleta de Cores & Aparência -->
        <section style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 20px;">
            <h2 style="margin: 0 0 10px 0; font-size: 16px; color: #38bdf8;">2. Paleta de Cores &amp; Modo da Vitrine</h2>
            <p style="margin: 0 0 12px 0; font-size: 12.5px; color: #94a3b8;">
                Escolha uma paleta pronta em 1 clique ou personalize livremente o modo e as cores abaixo:
            </p>
            <?php
            $presetPalettes = [
                ['name' => 'Boutique Claro & Âmbar', 'mode' => 'light', 'primary' => '#111827', 'accent' => '#d97706', 'icon' => '☀️'],
                ['name' => 'Tech Dark & Ciano',      'mode' => 'dark',  'primary' => '#0f172a', 'accent' => '#06b6d4', 'icon' => '🌙'],
                ['name' => 'Luxo Preto & Ouro',      'mode' => 'dark',  'primary' => '#18181b', 'accent' => '#eab308', 'icon' => '👑'],
                ['name' => 'Moda Rose Elegante',     'mode' => 'light', 'primary' => '#4c0519', 'accent' => '#e11d48', 'icon' => '🌸'],
                ['name' => 'Esporte & Energia',      'mode' => 'dark',  'primary' => '#064e3b', 'accent' => '#10b981', 'icon' => '⚡'],
                ['name' => 'Clean Azul Corporativo', 'mode' => 'light', 'primary' => '#1e3a8a', 'accent' => '#2563eb', 'icon' => '💎'],
            ];
            ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 10px; margin-bottom: 16px;">
                <?php foreach ($presetPalettes as $pal): ?>
                    <?php
                    $isSelectedPal = ($brand->themeMode === $pal['mode']
                        && strtolower($brand->primaryColor) === strtolower($pal['primary'])
                        && strtolower($brand->accentColor) === strtolower($pal['accent']));
                    ?>
                    <button type="button"
                        class="sc-palette-btn"
                        data-mode="<?= $esc($pal['mode']) ?>"
                        data-primary="<?= $esc($pal['primary']) ?>"
                        data-accent="<?= $esc($pal['accent']) ?>"
                        onclick="(function(btn){var f=btn.closest('form');if(!f)return;var m=f.querySelector('select[name=theme_mode]');var p=f.querySelector('input[name=primary_color]');var a=f.querySelector('input[name=accent_color]');if(m)m.value=btn.dataset.mode;if(p)p.value=btn.dataset.primary;if(a)a.value=btn.dataset.accent;f.querySelectorAll('.sc-palette-btn').forEach(function(b){b.style.borderColor='rgba(255,255,255,0.14)';b.style.background='#0c1117';});btn.style.borderColor='#38bdf8';btn.style.background='rgba(56,189,248,0.12)';})(this)"
                        style="display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 12px; border-radius: 8px; border: 1px solid <?= $isSelectedPal ? '#38bdf8' : 'rgba(255,255,255,0.14)' ?>; background: <?= $isSelectedPal ? 'rgba(56,189,248,0.12)' : '#0c1117' ?>; color: #f8fafc; cursor: pointer; text-align: left; font-size: 12.5px; font-weight: 700;">
                        <span><?= $pal['icon'] ?> <?= $esc($pal['name']) ?></span>
                        <span style="display: inline-flex; align-items: center; gap: 4px; flex-shrink: 0;">
                            <span style="width: 14px; height: 14px; border-radius: 50%; background: <?= $esc($pal['primary']) ?>; border: 1px solid rgba(255,255,255,0.35);"></span>
                            <span style="width: 14px; height: 14px; border-radius: 50%; background: <?= $esc($pal['accent']) ?>; border: 1px solid rgba(255,255,255,0.35);"></span>
                        </span>
                    </button>
                <?php endforeach; ?>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px;">
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Estilo Base</label>
                    <select name="theme_mode" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px;">
                        <option value="light" <?= $brand->themeMode === 'light' ? 'selected' : '' ?>>☀️ Claro Elegante (Moda / Boutique)</option>
                        <option value="dark" <?= $brand->themeMode === 'dark' ? 'selected' : '' ?>>🌙 Escuro Premium (Tech / Luxo)</option>
                    </select>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Cor Primária (Cabeçalho / Botões)</label>
                    <input type="color" name="primary_color" value="<?= $esc($brand->primaryColor) ?>" style="width: 100%; height: 40px; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; cursor: pointer;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Cor de Destaque (Ofertas / CTA)</label>
                    <input type="color" name="accent_color" value="<?= $esc($brand->accentColor) ?>" style="width: 100%; height: 40px; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; cursor: pointer;">
                </div>
            </div>
            <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid rgba(255,255,255,0.08);">
                <label style="display: inline-flex; align-items: center; gap: 9px; cursor: pointer; font-size: 13px; color: #e2e8f0; font-weight: 600;">
                    <input type="checkbox" name="enable_card_animations" value="1" <?= $brand->enableCardAnimations ? 'checked' : '' ?> style="width: 16px; height: 16px; accent-color: #38bdf8; cursor: pointer;">
                    <span>✨ Ativar animações suaves nos cards de Produtos e Blog ao passar o mouse (Padrão Recomendado)</span>
                </label>
            </div>
        </section>

        <!-- Card 3: Cabeçalho, Menus & Banner Hero -->
        <section style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 20px;">
            <h2 style="margin: 0 0 14px 0; font-size: 16px; color: #34d399;">3. Cabeçalho, Menus &amp; Banner Principal (Hero)</h2>
            <div style="display: grid; gap: 14px;">
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Faixa de Aviso no Topo (Top Bar)</label>
                    <input type="text" name="top_bar_text" value="<?= $esc($brand->topBarText) ?>" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px;">
                    <div>
                        <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Título do Hero</label>
                        <input type="text" name="hero_title" value="<?= $esc($brand->heroTitle) ?>" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                    </div>
                    <div>
                        <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Texto do Botão Principal (CTA)</label>
                        <input type="text" name="hero_cta_label" value="<?= $esc($brand->heroCtaLabel) ?>" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                    </div>
                    <div>
                        <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Link do Botão CTA</label>
                        <input type="text" name="hero_cta_url" value="<?= $esc($brand->heroCtaUrl) ?>" placeholder="/loja" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                    </div>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Subtítulo do Hero</label>
                    <textarea name="hero_subtitle" rows="2" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;"><?= $esc($brand->heroSubtitle) ?></textarea>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Links Extras no Menu do Cabeçalho (um por linha: <code>Nome | /url</code>)</label>
                    <textarea name="custom_header_links" rows="3" placeholder="Novidades | /loja?sort=newest&#10;Rastrear Pedido | /rastrear" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; font-family: monospace; box-sizing: border-box;"><?= $esc($headerLinksText) ?></textarea>
                </div>
            </div>
        </section>

        <!-- Card 4: Rodapé, Contato & Redes Sociais -->
        <?php
        $socialCatalog = [
            'instagram' => ['label' => 'Instagram',   'placeholder' => 'https://instagram.com/sualoja'],
            'youtube'   => ['label' => 'YouTube',     'placeholder' => 'https://youtube.com/@sualoja'],
            'facebook'  => ['label' => 'Facebook',    'placeholder' => 'https://facebook.com/sualoja'],
            'tiktok'    => ['label' => 'TikTok',      'placeholder' => 'https://tiktok.com/@sualoja'],
            'pinterest' => ['label' => 'Pinterest',   'placeholder' => 'https://pinterest.com/sualoja'],
            'x'         => ['label' => 'X (Twitter)', 'placeholder' => 'https://x.com/sualoja'],
            'linkedin'  => ['label' => 'LinkedIn',    'placeholder' => 'https://linkedin.com/company/sualoja'],
            'telegram'  => ['label' => 'Telegram',    'placeholder' => 'https://t.me/sualoja'],
        ];
        ?>
        <section style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 20px;">
            <h2 style="margin: 0 0 14px 0; font-size: 16px; color: #f472b6;">4. Rodapé, Atendimento &amp; Redes Sociais</h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px; margin-bottom: 16px;">
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">E-mail de Atendimento</label>
                    <input type="email" name="support_email" value="<?= $esc($brand->supportEmail) ?>" placeholder="contato@sualoja.com.br" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">WhatsApp (somente números c/ DDI 55)</label>
                    <input type="text" name="whatsapp_number" value="<?= $esc($brand->whatsappNumber) ?>" placeholder="5511999999999" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Horário de Atendimento</label>
                    <input type="text" name="business_hours" value="<?= $esc($brand->businessHours) ?>" placeholder="Segunda a Sexta, das 09h às 18h" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
            </div>

            <!-- Gerenciador Dinâmico de Redes Sociais (+ Adicionar) -->
            <div style="background: #0d131a; border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 14px; margin-bottom: 16px;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 10px;">
                    <strong style="font-size: 13px; color: #f8fafc;">🌐 Redes Sociais (exibidas com ícones SVG no rodapé)</strong>
                    <div style="display: inline-flex; gap: 6px; align-items: center; flex-wrap: wrap;">
                        <select id="scNewSocialType" style="background: #070a0f; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 6px 10px; border-radius: 6px; font-size: 12px;">
                            <?php foreach ($socialCatalog as $sKey => $sMeta): ?>
                                <option value="<?= $esc($sKey) ?>"><?= $esc($sMeta['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" onclick="window.SC_SOCIAL && window.SC_SOCIAL.add()" style="background: rgba(56,189,248,0.16); border: 1px solid rgba(56,189,248,0.5); color: #7dd3fc; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">
                            + Adicionar Rede
                        </button>
                    </div>
                </div>
                <div id="scSocialRows" style="display: grid; gap: 8px;">
                    <?php foreach ($brand->socialLinks as $sKey => $sUrl): ?>
                        <div class="sc-social-row" style="display: grid; grid-template-columns: 150px 1fr auto; gap: 8px; align-items: center;">
                            <select name="social_network[]" style="background: #070a0f; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 12.5px;">
                                <?php foreach ($socialCatalog as $optKey => $optMeta): ?>
                                    <option value="<?= $esc($optKey) ?>" <?= $optKey === $sKey ? 'selected' : '' ?>><?= $esc($optMeta['label']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="url" name="social_url[]" value="<?= $esc((string)$sUrl) ?>" placeholder="<?= $esc($socialCatalog[$sKey]['placeholder'] ?? 'https://...') ?>" style="width: 100%; background: #070a0f; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                            <button type="button" onclick="this.closest('.sc-social-row').remove()" title="Remover rede social" style="background: rgba(239,68,68,0.14); border: 1px solid rgba(239,68,68,0.4); color: #fca5a5; padding: 7px 10px; border-radius: 6px; font-size: 12px; cursor: pointer;">🗑️</button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p id="scSocialEmptyHint" style="margin: 6px 0 0 0; font-size: 12px; color: #64748b; <?= !empty($brand->socialLinks) ? 'display:none;' : '' ?>">
                    Nenhuma rede social adicionada ainda. Escolha uma rede acima e clique em <strong>+ Adicionar Rede</strong>.
                </p>
            </div>
            <script>
            window.SC_SOCIAL = (function(){
                var catalog = <?= json_encode($socialCatalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
                return {
                    add: function() {
                        var sel = document.getElementById('scNewSocialType');
                        var container = document.getElementById('scSocialRows');
                        var hint = document.getElementById('scSocialEmptyHint');
                        if (!sel || !container) return;
                        var chosen = sel.value || 'instagram';
                        var row = document.createElement('div');
                        row.className = 'sc-social-row';
                        row.style.cssText = 'display:grid;grid-template-columns:150px 1fr auto;gap:8px;align-items:center;';
                        var opts = Object.keys(catalog).map(function(k){
                            return '<option value="' + k + '"' + (k === chosen ? ' selected' : '') + '>' + catalog[k].label + '</option>';
                        }).join('');
                        var ph = (catalog[chosen] && catalog[chosen].placeholder) ? catalog[chosen].placeholder : 'https://...';
                        row.innerHTML = '<select name="social_network[]" style="background:#070a0f;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px 10px;border-radius:6px;font-size:12.5px;">' + opts + '</select>'
                            + '<input type="url" name="social_url[]" placeholder="' + ph + '" style="width:100%;background:#070a0f;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px 12px;border-radius:6px;font-size:13px;box-sizing:border-box;">'
                            + '<button type="button" onclick="this.closest(\'.sc-social-row\').remove()" title="Remover rede social" style="background:rgba(239,68,68,0.14);border:1px solid rgba(239,68,68,0.4);color:#fca5a5;padding:7px 10px;border-radius:6px;font-size:12px;cursor:pointer;">🗑️</button>';
                        container.appendChild(row);
                        if (hint) hint.style.display = 'none';
                        var inp = row.querySelector('input[type="url"]');
                        if (inp) inp.focus();
                    }
                };
            })();
            </script>
            <div style="display: grid; gap: 12px;">
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Texto Institucional no Rodapé (Sobre a Loja)</label>
                    <textarea name="footer_about" rows="2" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;"><?= $esc($brand->footerAbout) ?></textarea>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Aviso Legal / CNPJ (Opcional)</label>
                    <input type="text" name="footer_legal_notice" value="<?= $esc($brand->footerLegalNotice) ?>" placeholder="Ex: Razão Social Ltda — CNPJ 00.000.000/0001-00" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
            </div>
        </section>

        <!-- Card 5: Páginas Institucionais (Editor Multi-Modo: Texto Normal, Markdown e HTML + Visualizador) -->
        <?php
        $instPages = [
            [
                'key'         => 'about',
                'label'       => 'Página Sobre Nós',
                'path'        => '/sobre',
                'contentName' => 'about_page_content',
                'formatName'  => 'about_page_format',
                'content'     => $brand->aboutPageContent,
                'format'      => $brand->aboutPageFormat,
                'defaultText' => $brand->resolvedAboutContent(),
                'rows'        => 6,
                'placeholder' => 'Opcional — deixe em branco para usar o texto institucional automático ou clique em "Carregar Padrão".',
            ],
            [
                'key'         => 'privacy',
                'label'       => 'Política de Privacidade LGPD',
                'path'        => '/privacidade',
                'contentName' => 'privacy_page_content',
                'formatName'  => 'privacy_page_format',
                'content'     => $brand->privacyPageContent,
                'format'      => $brand->privacyPageFormat,
                'defaultText' => $brand->resolvedPrivacyContent(),
                'rows'        => 7,
                'placeholder' => 'Opcional — deixe em branco para usar a Política de Privacidade LGPD padrão pronta.',
            ],
            [
                'key'         => 'terms',
                'label'       => 'Termos de Uso & Garantia',
                'path'        => '/termos',
                'contentName' => 'terms_page_content',
                'formatName'  => 'terms_page_format',
                'content'     => $brand->termsPageContent,
                'format'      => $brand->termsPageFormat,
                'defaultText' => $brand->resolvedTermsContent(),
                'rows'        => 7,
                'placeholder' => 'Opcional — deixe em branco para usar os Termos de Uso e Garantia (CDC 7 dias) padrão.',
            ],
            [
                'key'         => 'contact',
                'label'       => 'Texto Introdutório da Página de Contato',
                'path'        => '/contato',
                'contentName' => 'contact_page_intro',
                'formatName'  => 'contact_page_format',
                'content'     => $brand->contactPageIntro,
                'format'      => $brand->contactPageFormat,
                'defaultText' => $brand->resolvedContactIntro(),
                'rows'        => 3,
                'placeholder' => 'Opcional — deixe em branco para usar a saudação padrão de atendimento.',
            ],
        ];
        ?>
        <section style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 10px;">
                <h2 style="margin: 0; font-size: 16px; color: #a78bfa;">5. Páginas Institucionais (Texto Normal, Markdown &amp; HTML + Visualizador)</h2>
                <div style="display: flex; gap: 10px; flex-wrap: wrap; font-size: 12px;">
                    <a href="<?= $esc($baseUrl) ?>/sobre" target="_blank" rel="noopener" style="color: #7dd3fc; text-decoration: none;">/sobre ↗</a>
                    <a href="<?= $esc($baseUrl) ?>/privacidade" target="_blank" rel="noopener" style="color: #7dd3fc; text-decoration: none;">/privacidade ↗</a>
                    <a href="<?= $esc($baseUrl) ?>/termos" target="_blank" rel="noopener" style="color: #7dd3fc; text-decoration: none;">/termos ↗</a>
                    <a href="<?= $esc($baseUrl) ?>/contato" target="_blank" rel="noopener" style="color: #7dd3fc; text-decoration: none;">/contato ↗</a>
                </div>
            </div>
            <p style="margin: 0 0 16px 0; font-size: 12.5px; color: #94a3b8;">
                Escolha o formato de cada página (<strong>Texto Normal</strong>, <strong>Markdown</strong> ou <strong>HTML Seguro</strong>), use os botões rápidos ou clique em <strong>👁️ Visualizar</strong> para conferir o resultado antes de salvar. Campos vazios usam automaticamente o modelo profissional padrão (LGPD &amp; CDC).
            </p>
            <div style="display: grid; gap: 18px;">
                <?php foreach ($instPages as $pg): ?>
                    <?php
                    $k = $pg['key'];
                    $curFmt = in_array($pg['format'], ['text', 'markdown', 'html'], true) ? $pg['format'] : 'markdown';
                    ?>
                    <div class="sc-editor-card" data-key="<?= $esc($k) ?>" style="background: #0d131a; border: 1px solid rgba(255,255,255,0.1); border-radius: 9px; padding: 14px;">
                        <input type="hidden" name="<?= $esc($pg['formatName']) ?>" value="<?= $esc($curFmt) ?>" class="sc-format-input">
                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 10px;">
                            <label style="font-size: 13px; color: #f8fafc; font-weight: 700;">
                                <?= $esc($pg['label']) ?> <code style="font-size: 11px; color: #34d399;"><?= $esc($pg['path']) ?></code>
                            </label>
                            <div style="display: inline-flex; gap: 4px; flex-wrap: wrap; background: #070a0f; padding: 3px; border-radius: 7px; border: 1px solid rgba(255,255,255,0.1);">
                                <?php foreach (['text' => '📝 Texto', 'markdown' => '✨ Markdown', 'html' => '🧩 HTML'] as $fVal => $fLbl): ?>
                                    <button type="button"
                                        class="sc-mode-btn"
                                        data-mode="<?= $esc($fVal) ?>"
                                        onclick="window.SC_EDITOR && window.SC_EDITOR.setMode(this, '<?= $esc($fVal) ?>')"
                                        style="padding: 4px 10px; border-radius: 5px; border: none; cursor: pointer; font-size: 11.5px; font-weight: 700; color: <?= $curFmt === $fVal ? '#0f172a' : '#cbd5e1' ?>; background: <?= $curFmt === $fVal ? '#38bdf8' : 'transparent' ?>;">
                                        <?= $fLbl ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 6px; margin-bottom: 8px;">
                            <div style="display: flex; gap: 5px; flex-wrap: wrap;">
                                <button type="button" onclick="window.SC_EDITOR && window.SC_EDITOR.insert(this, 'h2')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.14); color: #e2e8f0; padding: 3px 8px; border-radius: 5px; font-size: 11px; font-weight: 700; cursor: pointer;">H2</button>
                                <button type="button" onclick="window.SC_EDITOR && window.SC_EDITOR.insert(this, 'bold')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.14); color: #e2e8f0; padding: 3px 8px; border-radius: 5px; font-size: 11px; font-weight: 800; cursor: pointer;">B</button>
                                <button type="button" onclick="window.SC_EDITOR && window.SC_EDITOR.insert(this, 'italic')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.14); color: #e2e8f0; padding: 3px 8px; border-radius: 5px; font-size: 11px; font-style: italic; cursor: pointer;">I</button>
                                <button type="button" onclick="window.SC_EDITOR && window.SC_EDITOR.insert(this, 'list')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.14); color: #e2e8f0; padding: 3px 8px; border-radius: 5px; font-size: 11px; cursor: pointer;">• Lista</button>
                                <button type="button" onclick="window.SC_EDITOR && window.SC_EDITOR.insert(this, 'quote')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.14); color: #e2e8f0; padding: 3px 8px; border-radius: 5px; font-size: 11px; cursor: pointer;">❝ Citação</button>
                                <button type="button" onclick="window.SC_EDITOR && window.SC_EDITOR.insert(this, 'link')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.14); color: #e2e8f0; padding: 3px 8px; border-radius: 5px; font-size: 11px; cursor: pointer;">🔗 Link</button>
                            </div>
                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <button type="button"
                                    data-default="<?= $esc($pg['defaultText']) ?>"
                                    onclick="window.SC_EDITOR && window.SC_EDITOR.loadDefault(this)"
                                    style="background: rgba(167,139,250,0.14); border: 1px solid rgba(167,139,250,0.4); color: #c4b5fd; padding: 4px 10px; border-radius: 5px; font-size: 11px; font-weight: 700; cursor: pointer;">
                                    📄 Carregar Padrão
                                </button>
                                <button type="button"
                                    onclick="window.SC_EDITOR && window.SC_EDITOR.togglePreview(this)"
                                    class="sc-preview-toggle"
                                    style="background: rgba(56,189,248,0.14); border: 1px solid rgba(56,189,248,0.45); color: #7dd3fc; padding: 4px 10px; border-radius: 5px; font-size: 11px; font-weight: 700; cursor: pointer;">
                                    👁️ Visualizar
                                </button>
                            </div>
                        </div>

                        <textarea name="<?= $esc($pg['contentName']) ?>"
                            rows="<?= (int)$pg['rows'] ?>"
                            class="sc-editor-textarea"
                            data-default-preview="<?= $esc($pg['defaultText']) ?>"
                            oninput="window.SC_EDITOR && window.SC_EDITOR.refreshPreviewIfOpen(this)"
                            placeholder="<?= $esc($pg['placeholder']) ?>"
                            style="width: 100%; background: #070a0f; border: 1px solid rgba(255,255,255,0.14); color: #f8fafc; padding: 10px 12px; border-radius: 6px; box-sizing: border-box; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; line-height: 1.55;"><?= $esc($pg['content']) ?></textarea>

                        <div class="sc-preview-box" style="display: none; margin-top: 10px; padding: 16px 18px; background: #111827; border: 1px dashed rgba(56,189,248,0.45); border-radius: 8px; color: #e2e8f0; font-size: 14px; line-height: 1.7;"></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <script>
        window.SC_EDITOR = (function() {
            function escHtml(s) {
                return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            }
            function renderInlineMd(s) {
                var out = escHtml(s);
                out = out.replace(/\[([^\]]+)\]\((https?:\/\/[^)\s]+|\/[^)\s]*)\)/g, '<a href="$2" target="_blank" rel="noopener" style="color:#38bdf8;text-decoration:underline;">$1</a>');
                out = out.replace(/`([^`]+)`/g, '<code style="background:rgba(255,255,255,0.1);padding:1px 5px;border-radius:4px;">$1</code>');
                out = out.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
                out = out.replace(/(^|[^*])\*([^*]+)\*(?!\*)/g, '$1<em>$2</em>');
                return out;
            }
            function renderMd(md) {
                var lines = String(md).replace(/\r\n?/g, '\n').split('\n');
                var html = [], i = 0;
                while (i < lines.length) {
                    var t = lines[i].trim();
                    if (!t) { i++; continue; }
                    var hm = t.match(/^(#{1,4})\s+(.+)$/);
                    if (hm) {
                        var lv = Math.min(4, Math.max(2, hm[1].length));
                        html.push('<h' + lv + ' style="margin:14px 0 6px;color:#fff;">' + renderInlineMd(hm[2]) + '</h' + lv + '>');
                        i++; continue;
                    }
                    if (/^>/.test(t)) {
                        var ql = [];
                        while (i < lines.length && /^>/.test(lines[i].trim())) {
                            ql.push(renderInlineMd(lines[i].trim().replace(/^>\s?/, '')));
                            i++;
                        }
                        html.push('<blockquote style="border-left:3px solid #38bdf8;margin:10px 0;padding:6px 12px;background:rgba(56,189,248,0.08);border-radius:0 6px 6px 0;">' + ql.join('<br>') + '</blockquote>');
                        continue;
                    }
                    if (/^[\*\-]\s+/.test(t)) {
                        var ul = [];
                        while (i < lines.length && /^[\*\-]\s+/.test(lines[i].trim())) {
                            ul.push('<li>' + renderInlineMd(lines[i].trim().replace(/^[\*\-]\s+/, '')) + '</li>');
                            i++;
                        }
                        html.push('<ul style="margin:8px 0;padding-left:20px;">' + ul.join('') + '</ul>');
                        continue;
                    }
                    if (/^\d+\.\s+/.test(t)) {
                        var ol = [];
                        while (i < lines.length && /^\d+\.\s+/.test(lines[i].trim())) {
                            ol.push('<li>' + renderInlineMd(lines[i].trim().replace(/^\d+\.\s+/, '')) + '</li>');
                            i++;
                        }
                        html.push('<ol style="margin:8px 0;padding-left:20px;">' + ol.join('') + '</ol>');
                        continue;
                    }
                    var pl = [];
                    while (i < lines.length) {
                        var c = lines[i].trim();
                        if (!c || /^(#{1,4}\s+|>|[\*\-]\s+|\d+\.\s+)/.test(c)) break;
                        pl.push(renderInlineMd(c));
                        i++;
                    }
                    if (pl.length) html.push('<p style="margin:8px 0;">' + pl.join('<br>') + '</p>');
                }
                return html.join('');
            }
            function sanitizeHtmlPreview(raw) {
                var allowed = { P:1, BR:1, HR:1, H2:1, H3:1, H4:1, STRONG:1, B:1, EM:1, I:1, U:1, CODE:1, UL:1, OL:1, LI:1, BLOCKQUOTE:1, DIV:1, SPAN:1, TABLE:1, THEAD:1, TBODY:1, TR:1, TH:1, TD:1, A:1 };
                var drop = { SCRIPT:1, STYLE:1, IFRAME:1, OBJECT:1, EMBED:1, FORM:1, SVG:1, MATH:1 };
                var doc = (new DOMParser()).parseFromString(String(raw), 'text/html');
                (function walk(node) {
                    Array.prototype.slice.call(node.childNodes).forEach(function(ch) {
                        if (ch.nodeType === 8) { node.removeChild(ch); return; }
                        if (ch.nodeType !== 1) return;
                        var tag = ch.tagName.toUpperCase();
                        if (drop[tag]) { node.removeChild(ch); return; }
                        walk(ch);
                        if (!allowed[tag]) {
                            while (ch.firstChild) node.insertBefore(ch.firstChild, ch);
                            node.removeChild(ch);
                            return;
                        }
                        Array.prototype.slice.call(ch.attributes).forEach(function(at) {
                            var n = at.name.toLowerCase();
                            if (tag === 'A' && (n === 'href' || n === 'title')) {
                                if (n === 'href' && !/^(https?:\/\/|mailto:|\/(?!\/)|#)/i.test(at.value.trim())) {
                                    ch.setAttribute('href', '#');
                                }
                            } else {
                                ch.removeAttribute(at.name);
                            }
                        });
                    });
                })(doc.body);
                return doc.body.innerHTML;
            }
            function renderCardPreview(card) {
                var ta = card.querySelector('.sc-editor-textarea');
                var box = card.querySelector('.sc-preview-box');
                var fmtInput = card.querySelector('.sc-format-input');
                if (!ta || !box || !fmtInput) return;
                var raw = ta.value.trim();
                var isDefault = raw === '';
                var text = isDefault ? (ta.dataset.defaultPreview || '') : raw;
                var fmt = isDefault ? 'markdown' : (fmtInput.value || 'markdown');
                var badge = '<div style="font-size:11px;color:#38bdf8;font-weight:700;margin-bottom:8px;text-transform:uppercase;letter-spacing:0.5px;">Pré-visualização (' + escHtml(fmt) + (isDefault ? ' • modelo padrão' : '') + ')</div>';
                if (fmt === 'text') {
                    box.innerHTML = badge + '<p style="margin:0;white-space:pre-line;">' + escHtml(text) + '</p>';
                } else if (fmt === 'html') {
                    box.innerHTML = badge + sanitizeHtmlPreview(text);
                } else {
                    box.innerHTML = badge + renderMd(text);
                }
            }
            return {
                setMode: function(btn, mode) {
                    var card = btn.closest('.sc-editor-card');
                    if (!card) return;
                    var fmtInput = card.querySelector('.sc-format-input');
                    if (fmtInput) fmtInput.value = mode;
                    card.querySelectorAll('.sc-mode-btn').forEach(function(b) {
                        var active = b.dataset.mode === mode;
                        b.style.background = active ? '#38bdf8' : 'transparent';
                        b.style.color = active ? '#0f172a' : '#cbd5e1';
                    });
                    var box = card.querySelector('.sc-preview-box');
                    if (box && box.style.display !== 'none') renderCardPreview(card);
                },
                insert: function(btn, kind) {
                    var card = btn.closest('.sc-editor-card');
                    if (!card) return;
                    var ta = card.querySelector('.sc-editor-textarea');
                    var fmt = (card.querySelector('.sc-format-input') || {}).value || 'markdown';
                    if (!ta) return;
                    var start = ta.selectionStart || 0, end = ta.selectionEnd || 0;
                    var sel = ta.value.substring(start, end) || 'Texto aqui';
                    var snippet = sel;
                    if (fmt === 'html') {
                        if (kind === 'h2') snippet = '<h2>' + sel + '</h2>\n';
                        else if (kind === 'bold') snippet = '<strong>' + sel + '</strong>';
                        else if (kind === 'italic') snippet = '<em>' + sel + '</em>';
                        else if (kind === 'list') snippet = '<ul>\n  <li>' + sel + '</li>\n</ul>\n';
                        else if (kind === 'quote') snippet = '<blockquote>' + sel + '</blockquote>\n';
                        else if (kind === 'link') snippet = '<a href="https://">' + sel + '</a>';
                    } else if (fmt === 'markdown') {
                        if (kind === 'h2') snippet = '## ' + sel + '\n';
                        else if (kind === 'bold') snippet = '**' + sel + '**';
                        else if (kind === 'italic') snippet = '*' + sel + '*';
                        else if (kind === 'list') snippet = '- ' + sel + '\n';
                        else if (kind === 'quote') snippet = '> ' + sel + '\n';
                        else if (kind === 'link') snippet = '[' + sel + '](https://)';
                    } else {
                        if (kind === 'list') snippet = '- ' + sel + '\n';
                    }
                    ta.value = ta.value.substring(0, start) + snippet + ta.value.substring(end);
                    ta.focus();
                    var box = card.querySelector('.sc-preview-box');
                    if (box && box.style.display !== 'none') renderCardPreview(card);
                },
                loadDefault: function(btn) {
                    var card = btn.closest('.sc-editor-card');
                    if (!card) return;
                    var ta = card.querySelector('.sc-editor-textarea');
                    if (!ta) return;
                    ta.value = btn.dataset.default || '';
                    var mdBtn = card.querySelector('.sc-mode-btn[data-mode="markdown"]');
                    if (mdBtn) this.setMode(mdBtn, 'markdown');
                    var box = card.querySelector('.sc-preview-box');
                    if (box && box.style.display !== 'none') renderCardPreview(card);
                },
                togglePreview: function(btn) {
                    var card = btn.closest('.sc-editor-card');
                    if (!card) return;
                    var box = card.querySelector('.sc-preview-box');
                    if (!box) return;
                    if (box.style.display === 'none') {
                        renderCardPreview(card);
                        box.style.display = 'block';
                        btn.textContent = '🙈 Ocultar Visualização';
                    } else {
                        box.style.display = 'none';
                        btn.textContent = '👁️ Visualizar';
                    }
                },
                refreshPreviewIfOpen: function(ta) {
                    var card = ta.closest('.sc-editor-card');
                    if (!card) return;
                    var box = card.querySelector('.sc-preview-box');
                    if (box && box.style.display !== 'none') renderCardPreview(card);
                }
            };
        })();
        </script>

        <div style="display: flex; justify-content: flex-end;">
            <button type="submit" style="background: linear-gradient(135deg, #10b981, #059669); border: none; color: #fff; padding: 12px 26px; border-radius: 8px; font-size: 14px; font-weight: 800; cursor: pointer; box-shadow: 0 6px 18px rgba(16,185,129,0.28);">
                💾 Salvar Identidade Visual
            </button>
        </div>
    </form>
</div>
