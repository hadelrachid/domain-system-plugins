<?php

declare(strict_types=1);

/**
 * Template Home — DropStore White-Label (`dropstore_theme`)
 * Consome `$homeData['brand']` (Store Customizer) e `$homeData['storefront']` (DomainDrop).
 */

$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$baseUrl = isset($baseUrl) && is_string($baseUrl) ? rtrim($baseUrl, '/') : (defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '');
$homeData = (isset($homeData) && is_array($homeData)) ? $homeData : [];
$brand = (isset($homeData['brand']) && is_array($homeData['brand'])) ? $homeData['brand'] : [];
$storefront = (isset($homeData['storefront']) && is_array($homeData['storefront'])) ? $homeData['storefront'] : ['cards' => []];

$heroTitle = trim((string)($brand['hero_title'] ?? 'Produtos Selecionados para o Seu Dia a Dia'));
$heroSubtitle = trim((string)($brand['hero_subtitle'] ?? 'Ofertas escolhidas com carinho, pagamento seguro via Pix ou Cartão e acompanhamento de entrega em tempo real.'));
$heroCtaLabel = trim((string)($brand['hero_cta_label'] ?? 'Ver Catálogo Completo'));
$heroCtaUrl = trim((string)($brand['hero_cta_url'] ?? '/loja'));
$resolvedCta = str_starts_with($heroCtaUrl, '/') ? ($baseUrl . $heroCtaUrl) : $heroCtaUrl;

$cards = is_array($storefront['cards'] ?? null) ? $storefront['cards'] : [];
?>
<section class="ds-hero">
    <div class="ds-container ds-hero-inner">
        <h1 class="ds-hero-title"><?= $esc($heroTitle) ?></h1>
        <?php if ($heroSubtitle !== ''): ?>
            <p class="ds-hero-subtitle"><?= $esc($heroSubtitle) ?></p>
        <?php endif; ?>
        <a href="<?= $esc($resolvedCta) ?>" class="ds-hero-cta"><?= $esc($heroCtaLabel) ?> →</a>

        <div class="ds-trust-grid">
            <div class="ds-trust-card">
                <strong>Curadoria Selecionada</strong>
                <span>Fornecedores verificados e estoque nacional</span>
            </div>
            <div class="ds-trust-card">
                <strong>Compra Protegida</strong>
                <span>Pix, Cartão de Crédito &amp; Checkout SSL</span>
            </div>
            <div class="ds-trust-card">
                <strong>Envio Rastreado</strong>
                <span>Acompanhe seu pedido até a entrega</span>
            </div>
        </div>
    </div>
</section>

<section class="ds-catalog-section">
    <div class="ds-container">
        <div class="ds-section-head">
            <h2 class="ds-section-title">Destaques da Loja</h2>
            <a href="<?= $esc($baseUrl) ?>/loja" class="ds-section-more">Ver todos →</a>
        </div>

        <?php if ($cards === []): ?>
            <div class="ds-empty-state">
                <p>Nenhum produto publicado ainda. Cadastre produtos no painel <strong>DomainDrop</strong> para exibi-los automaticamente aqui.</p>
            </div>
        <?php else: ?>
            <div class="ds-product-grid">
                <?php foreach ($cards as $card): ?>
                    <?php
                    $url = (string)($card['url'] ?? ($baseUrl . '/produto/' . (int)($card['id'] ?? 0)));
                    $cTitle = (string)($card['title'] ?? '');
                    $cImg = (string)($card['image'] ?? '');
                    $price = (float)($card['price_brl'] ?? 0.0);
                    $wasPrice = isset($card['was_price_brl']) ? (float)$card['was_price_brl'] : null;
                    $disc = isset($card['discount_pct']) ? (int)$card['discount_pct'] : null;
                    $origin = (string)($card['origin'] ?? 'UNKNOWN');
                    ?>
                    <article class="ds-product-card">
                        <a href="<?= $esc($url) ?>" class="ds-card-media">
                            <?php if ($cImg !== ''): ?>
                                <img src="<?= $esc($cImg) ?>" alt="<?= $esc($cTitle) ?>" width="360" height="240" loading="lazy" decoding="async">
                            <?php else: ?>
                                <div class="ds-card-placeholder">Sem imagem</div>
                            <?php endif; ?>
                            <?php if ($disc !== null && $disc > 0): ?>
                                <span class="ds-badge-off">-<?= $disc ?>%</span>
                            <?php endif; ?>
                            <?php if ($origin === 'BR'): ?>
                                <span class="ds-badge-origin">🇧🇷 Brasil</span>
                            <?php endif; ?>
                        </a>
                        <div class="ds-card-body">
                            <h3 class="ds-card-title">
                                <a href="<?= $esc($url) ?>"><?= $esc($cTitle) ?></a>
                            </h3>
                            <div class="ds-card-pricing">
                                <?php if ($wasPrice !== null && $wasPrice > $price): ?>
                                    <span class="ds-price-was">R$ <?= number_format($wasPrice, 2, ',', '.') ?></span>
                                <?php endif; ?>
                                <strong class="ds-price-now">R$ <?= number_format($price, 2, ',', '.') ?></strong>
                            </div>
                            <a href="<?= $esc($url) ?>" class="ds-card-btn">Ver Produto</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php
$homeBlogPosts = is_array($homeData['blog_recent_posts'] ?? null) ? $homeData['blog_recent_posts'] : [];
if ($homeBlogPosts !== []):
?>
<section style="padding: 44px 0 56px;">
    <div class="ds-container">
        <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 20px; flex-wrap: wrap; gap: 10px;">
            <h2 style="margin: 0; font-size: 24px; font-weight: 800;">✍️ Blog &amp; Guias de Compra</h2>
            <a href="<?= $esc($baseUrl . '/blog') ?>" style="color: var(--ds-accent, #d97706); text-decoration: none; font-weight: 700; font-size: 14px;">Ver todos os artigos →</a>
        </div>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 18px;">
            <?php foreach ($homeBlogPosts as $bp): ?>
                <article style="background: var(--ds-surface, #fff); border: 1px solid var(--ds-border, rgba(15,23,42,0.12)); border-radius: 12px; overflow: hidden; display: flex; flex-direction: column;">
                    <?php if (!empty($bp['cover_image'])): ?>
                        <a href="<?= $esc((string)$bp['url']) ?>">
                            <img src="<?= $esc((string)$bp['cover_image']) ?>" alt="<?= $esc((string)$bp['title']) ?>" width="480" height="270" loading="lazy" decoding="async" style="width: 100%; height: auto; aspect-ratio: 16 / 9; object-fit: cover; display: block;">
                        </a>
                    <?php endif; ?>
                    <div style="padding: 16px; display: flex; flex-direction: column; gap: 8px; flex: 1;">
                        <span style="font-size: 11px; font-weight: 800; text-transform: uppercase; color: var(--ds-accent, #d97706);"><?= $esc((string)($bp['category'] ?? 'Blog')) ?></span>
                        <h3 style="margin: 0; font-size: 17px; line-height: 1.3;"><a href="<?= $esc((string)$bp['url']) ?>" style="color: inherit; text-decoration: none;"><?= $esc((string)$bp['title']) ?></a></h3>
                        <?php if (!empty($bp['excerpt'])): ?>
                            <p style="margin: 0; font-size: 13.5px; opacity: 0.8;"><?= $esc(mb_substr((string)$bp['excerpt'], 0, 120)) ?></p>
                        <?php endif; ?>
                        <a href="<?= $esc((string)$bp['url']) ?>" style="margin-top: auto; padding-top: 8px; color: var(--ds-primary, #059669); font-weight: 800; text-decoration: none; font-size: 13px;">Ler artigo →</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>
