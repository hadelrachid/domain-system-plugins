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
        <section style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 20px;">
            <h2 style="margin: 0 0 14px 0; font-size: 16px; color: #f472b6;">4. Rodapé, Atendimento &amp; Redes Sociais</h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px; margin-bottom: 14px;">
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">E-mail de Atendimento</label>
                    <input type="email" name="support_email" value="<?= $esc($brand->supportEmail) ?>" placeholder="contato@sualoja.com.br" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">WhatsApp (somente números c/ DDI 55)</label>
                    <input type="text" name="whatsapp_number" value="<?= $esc($brand->whatsappNumber) ?>" placeholder="5511999999999" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Instagram</label>
                    <input type="url" name="social_instagram" value="<?= $esc($brand->socialLinks['instagram'] ?? '') ?>" placeholder="https://instagram.com/sualoja" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">TikTok</label>
                    <input type="url" name="social_tiktok" value="<?= $esc($brand->socialLinks['tiktok'] ?? '') ?>" placeholder="https://tiktok.com/@sualoja" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Facebook</label>
                    <input type="url" name="social_facebook" value="<?= $esc($brand->socialLinks['facebook'] ?? '') ?>" placeholder="https://facebook.com/sualoja" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">YouTube</label>
                    <input type="url" name="social_youtube" value="<?= $esc($brand->socialLinks['youtube'] ?? '') ?>" placeholder="https://youtube.com/@sualoja" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Pinterest</label>
                    <input type="url" name="social_pinterest" value="<?= $esc($brand->socialLinks['pinterest'] ?? '') ?>" placeholder="https://pinterest.com/sualoja" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Horário de Atendimento</label>
                    <input type="text" name="business_hours" value="<?= $esc($brand->businessHours) ?>" placeholder="Segunda a Sexta, das 09h às 18h" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
            </div>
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

        <!-- Card 5: Páginas Institucionais (Padrão Pronto & Editável) -->
        <section style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 10px;">
                <h2 style="margin: 0; font-size: 16px; color: #a78bfa;">5. Páginas Institucionais (Sobre, Privacidade, Termos &amp; Contato)</h2>
                <div style="display: flex; gap: 8px; flex-wrap: wrap; font-size: 12px;">
                    <a href="<?= $esc($baseUrl) ?>/sobre" target="_blank" rel="noopener" style="color: #7dd3fc; text-decoration: none;">/sobre ↗</a>
                    <a href="<?= $esc($baseUrl) ?>/privacidade" target="_blank" rel="noopener" style="color: #7dd3fc; text-decoration: none;">/privacidade ↗</a>
                    <a href="<?= $esc($baseUrl) ?>/termos" target="_blank" rel="noopener" style="color: #7dd3fc; text-decoration: none;">/termos ↗</a>
                    <a href="<?= $esc($baseUrl) ?>/contato" target="_blank" rel="noopener" style="color: #7dd3fc; text-decoration: none;">/contato ↗</a>
                </div>
            </div>
            <p style="margin: 0 0 14px 0; font-size: 12.5px; color: #94a3b8;">
                Deixe qualquer campo em branco para usar automaticamente o modelo profissional padrão (LGPD &amp; Código de Defesa do Consumidor) preenchido com o nome, e-mail e CNPJ da sua loja — ou personalize o texto abaixo.
            </p>
            <div style="display: grid; gap: 14px;">
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Página Sobre Nós (<code>/sobre</code>)</label>
                    <textarea name="about_page_content" rows="4" placeholder="Opcional — deixe em branco para usar o texto institucional automático." style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;"><?= $esc($brand->aboutPageContent) ?></textarea>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Política de Privacidade LGPD (<code>/privacidade</code>)</label>
                    <textarea name="privacy_page_content" rows="5" placeholder="Opcional — deixe em branco para usar a Política de Privacidade LGPD padrão pronta." style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;"><?= $esc($brand->privacyPageContent) ?></textarea>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Termos de Uso &amp; Garantia (<code>/termos</code>)</label>
                    <textarea name="terms_page_content" rows="5" placeholder="Opcional — deixe em branco para usar os Termos de Uso e Garantia (CDC 7 dias) padrão." style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;"><?= $esc($brand->termsPageContent) ?></textarea>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Texto Introdutório da Página de Contato (<code>/contato</code>)</label>
                    <textarea name="contact_page_intro" rows="2" placeholder="Opcional — deixe em branco para usar a saudação padrão de atendimento." style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;"><?= $esc($brand->contactPageIntro) ?></textarea>
                </div>
            </div>
        </section>

        <div style="display: flex; justify-content: flex-end;">
            <button type="submit" style="background: linear-gradient(135deg, #10b981, #059669); border: none; color: #fff; padding: 12px 26px; border-radius: 8px; font-size: 14px; font-weight: 800; cursor: pointer; box-shadow: 0 6px 18px rgba(16,185,129,0.28);">
                💾 Salvar Identidade Visual
            </button>
        </div>
    </form>
</div>
