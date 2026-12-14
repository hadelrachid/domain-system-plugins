<?php

declare(strict_types=1);

/**
 * Template Home Oficial da Loja RachidD.com
 * Camada de apresentação desacoplada: recebe dados prontos via $homeData['storefront'].
 */
$baseUrl = isset($baseUrl) && is_string($baseUrl)
    ? rtrim($baseUrl, '/')
    : (defined('BASE_URL') ? rtrim(BASE_URL, '/') : '');

$renderBrFlag = static function (int $width = 16, int $height = 11): string {
    $style = 'display: inline-block; vertical-align: -1.5px; border-radius: 2px; box-shadow: 0 0 2px rgba(0,0,0,0.4); margin-right: 4px;';
    return '<svg viewBox="0 0 72 50" width="' . $width . '" height="' . $height . '" style="' . $style . '" xmlns="http://www.w3.org/2000/svg" aria-label="Bandeira do Brasil" role="img">'
        . '<rect width="72" height="50" fill="#009b3a"/>'
        . '<polygon points="36,6 66,25 36,44 6,25" fill="#fedf00"/>'
        . '<circle cx="36" cy="25" r="11" fill="#002776"/>'
        . '<path d="M26,27 Q36,20 46,24" stroke="#ffffff" stroke-width="1.8" fill="none"/>'
        . '</svg>';
};

$homeData = (isset($homeData) && is_array($homeData)) ? $homeData : [];
$storefront = (isset($homeData['storefront']) && is_array($homeData['storefront']))
    ? $homeData['storefront']
    : null;

if ($storefront === null && isset($GLOBALS['app'])) {
    try {
        $hc = $GLOBALS['app']->getContainer();
        if ($hc->has(\DomainSystem\Plugins\domain_drop\Contracts\StorefrontHomeProviderInterface::class)) {
            $storefront = $hc->make(\DomainSystem\Plugins\domain_drop\Contracts\StorefrontHomeProviderInterface::class)->build(12, $baseUrl);
        }
    } catch (\Throwable $e) {
        error_log('[rachidd_store][home] fallback StorefrontHomeProvider failed: ' . $e->getMessage());
        $storefront = [
            'cards' => [],
            'cycle' => ['seconds_remaining' => 0, 'formatted_remaining' => '00:00:00', 'is_due' => false, 'last_cycle_date' => ''],
            'state' => 'error',
        ];
    }
}

if (!is_array($storefront)) {
    $storefront = [
        'cards' => [],
        'cycle' => [
            'seconds_remaining'   => 0,
            'formatted_remaining' => '00:00:00',
            'is_due'              => false,
            'last_cycle_date'     => '',
        ],
        'state' => 'empty',
    ];
}

$homeCards = is_array($storefront['cards'] ?? null) ? $storefront['cards'] : [];
$homeFlashCards = is_array($storefront['flash_cards'] ?? null) ? $storefront['flash_cards'] : [];
$homeCatalogCards = array_key_exists('catalog_cards', $storefront) && is_array($storefront['catalog_cards'])
    ? $storefront['catalog_cards']
    : ($homeFlashCards === [] ? $homeCards : []);
$homeCycleInfo = is_array($storefront['cycle'] ?? null) ? $storefront['cycle'] : [];
$storefrontState = (string)($storefront['state'] ?? (($homeCards === [] && $homeCatalogCards === []) ? 'empty' : 'ok'));

$renderHomeCard = static function (array $card) use ($baseUrl, $renderBrFlag): string {
    $productUrl = (string)($card['url'] ?? ($baseUrl . '/produto/' . (int)($card['id'] ?? 0)));
    $checkoutUrl = (string)($card['checkout_url'] ?? ($baseUrl . '/checkout/produto/' . (int)($card['id'] ?? 0)));
    $cardTitle = (string)($card['title'] ?? '');
    $cardImage = (string)($card['image'] ?? '');
    $cardCategory = isset($card['category']) && is_string($card['category']) ? $card['category'] : null;
    $priceBrl = (float)($card['price_brl'] ?? 0.0);
    $wasPriceBrl = isset($card['was_price_brl']) ? (float)$card['was_price_brl'] : null;
    $discountPct = isset($card['discount_pct']) ? (int)$card['discount_pct'] : null;
    $cardRating = isset($card['rating']) ? (float)$card['rating'] : null;
    $starsCount = isset($card['stars']) ? (int)$card['stars'] : 0;
    $starsEmoji = $starsCount > 0 ? str_repeat('⭐', $starsCount) : '';
    $ordersCount = isset($card['orders']) ? (int)$card['orders'] : null;
    $reviewsCount = isset($card['reviews']) ? (int)$card['reviews'] : null;
    $origin = (string)($card['origin'] ?? 'UNKNOWN');
    $freeShipping = array_key_exists('free_shipping', $card) ? (bool)$card['free_shipping'] : null;
    $shippingBrl = isset($card['shipping_brl']) ? (float)$card['shipping_brl'] : null;
    $deliveryEstimate = isset($card['delivery_estimate']) && is_string($card['delivery_estimate']) ? $card['delivery_estimate'] : null;
    $isNational = $origin === 'BR';
    $cardFlashRem = max(0, (int)($card['flash_deal_remaining_seconds'] ?? 0));

    ob_start();
    ?>
    <article class="store-card">
        <div style="position: relative; width: 100%; height: 230px; background: #070a0e; overflow: hidden;">
            <a href="<?= htmlspecialchars($productUrl, ENT_QUOTES, 'UTF-8') ?>">
                <?php if ($cardImage !== ''): ?>
                    <img src="<?= htmlspecialchars($cardImage, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($cardTitle, ENT_QUOTES, 'UTF-8') ?>" width="400" height="230" loading="lazy" decoding="async" class="home-card-img" style="width: 100%; height: 100%; object-fit: cover; transition: transform 0.3s ease;">
                <?php else: ?>
                    <div style="width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; color: #94a3b8; font-size: 13px;">Imagem indisponível</div>
                <?php endif; ?>
            </a>
            <?php if ($discountPct !== null && $discountPct > 0): ?>
                <span class="badge-discount" style="position: absolute; top: 10px; right: 10px; background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); color: #0b0f17; font-weight: 800; font-size: 11px; padding: 3px 7px; border-radius: 4px;">
                    -<?= $discountPct ?>%
                </span>
            <?php endif; ?>
            <?php if ($cardCategory !== null && $cardCategory !== ''): ?>
                <span style="position: absolute; top: 10px; left: 10px; background: rgba(0,0,0,0.75); color: #fff; font-size: 11px; font-weight: 600; padding: 3px 8px; border-radius: 5px;">
                    <?= htmlspecialchars($cardCategory, ENT_QUOTES, 'UTF-8') ?>
                </span>
            <?php endif; ?>
            <?php if ($cardRating !== null && $cardRating > 0): ?>
                <span aria-label="Nota <?= number_format($cardRating, 1, ',', '.') ?> de 5" style="position: absolute; bottom: 10px; left: 10px; background: rgba(0,0,0,0.85); border: 1px solid rgba(251,191,36,0.3); color: #fbbf24; padding: 3px 8px; border-radius: 6px; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px; backdrop-filter: blur(4px);">
                    <span aria-hidden="true"><?= $starsEmoji ?></span>
                    <span style="color: #fff; font-family: monospace;"><?= number_format($cardRating, 1) ?></span>
                </span>
            <?php endif; ?>
            <?php if ($cardFlashRem > 0):
                $cfH = str_pad((string)intdiv($cardFlashRem, 3600), 2, '0', STR_PAD_LEFT);
                $cfM = str_pad((string)intdiv($cardFlashRem % 3600, 60), 2, '0', STR_PAD_LEFT);
                $cfS = str_pad((string)($cardFlashRem % 60), 2, '0', STR_PAD_LEFT);
            ?>
                <span class="badge-flash-timer" data-countdown-seconds="<?= $cardFlashRem ?>" data-no-cron="1" style="position: absolute; bottom: 10px; right: 10px; background: rgba(11,15,23,0.9); border: 1px solid rgba(240,208,96,0.55); color: #F0D060; font-family: 'Fira Code', monospace; font-size: 11px; font-weight: 800; padding: 3px 8px; border-radius: 6px;" title="Tempo restante desta Oferta Relâmpago">⚡ <?= $cfH . ':' . $cfM . ':' . $cfS ?></span>
            <?php endif; ?>
        </div>
        <div class="home-card-body">
            <div>
                <h3 style="margin: 0 0 8px 0; font-size: 14px; font-weight: 600; line-height: 1.4; height: 2.8em; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;">
                    <a href="<?= htmlspecialchars($productUrl, ENT_QUOTES, 'UTF-8') ?>" style="color: #fff; text-decoration: none;">
                        <?= htmlspecialchars($cardTitle, ENT_QUOTES, 'UTF-8') ?>
                    </a>
                </h3>
                <?php if ($cardRating !== null || $ordersCount !== null || $reviewsCount !== null): ?>
                    <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 10px; font-size: 12px;">
                        <?php if ($cardRating !== null): ?>
                            <span aria-hidden="true" style="letter-spacing: 1px; font-size: 12px;"><?= $starsEmoji ?></span>
                            <strong style="color: #fbbf24; font-family: monospace; font-size: 12px;"><?= number_format($cardRating, 1) ?></strong>
                        <?php endif; ?>
                        <?php if ($ordersCount !== null && $ordersCount > 0): ?>
                            <span style="color: #94a3b8; font-size: 12px;"><?= $cardRating !== null ? '• ' : '' ?><strong style="color: #e2e8f0;"><?= number_format($ordersCount, 0, ',', '.') ?></strong> vendidos</span>
                        <?php elseif ($reviewsCount !== null && $reviewsCount > 0): ?>
                            <span style="color: #94a3b8; font-size: 12px;"><?= $cardRating !== null ? '• ' : '' ?><strong style="color: #e2e8f0;"><?= $reviewsCount ?></strong> avaliações</span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div style="margin-bottom: 14px;">
                    <?php if ($wasPriceBrl !== null && $wasPriceBrl > $priceBrl): ?>
                        <div style="font-size: 12px; color: #94a3b8;">
                            <s class="price-was">R$ <?= number_format($wasPriceBrl, 2, ',', '.') ?></s>
                        </div>
                    <?php endif; ?>
                    <div style="font-size: 20px; font-weight: 700; color: #5cd67d; font-family: monospace;">
                        R$ <?= number_format($priceBrl, 2, ',', '.') ?>
                    </div>
                    <div class="ship ship--<?= strtolower($origin) ?>" style="font-size: 12px; color: <?= $isNational ? '#4ade80' : ($origin === 'CN' ? '#F0D060' : '#94a3b8') ?>; margin-top: 4px; font-weight: <?= $isNational ? '600' : 'normal' ?>; display: flex; align-items: center; flex-wrap: wrap; gap: 4px;">
                        <?php if ($origin === 'BR'): ?>
                            <?= $renderBrFlag(15, 10) ?>
                            <span>Estoque no Brasil</span>
                            <?php if ($shippingBrl !== null && $shippingBrl > 0): ?>
                                <span>• Frete R$ <?= number_format($shippingBrl, 2, ',', '.') ?></span>
                            <?php elseif ($freeShipping === true): ?>
                                <span>• Frete Grátis</span>
                            <?php endif; ?>
                            <?php if ($deliveryEstimate !== null): ?>
                                <span>• <?= htmlspecialchars($deliveryEstimate, ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                        <?php elseif ($origin === 'CN'): ?>
                            <span>Envio Internacional Rastreado</span>
                            <?php if ($shippingBrl !== null && $shippingBrl > 0): ?>
                                <span>• Frete R$ <?= number_format($shippingBrl, 2, ',', '.') ?></span>
                            <?php elseif ($freeShipping === true): ?>
                                <span>• Frete Grátis</span>
                            <?php endif; ?>
                            <?php if ($deliveryEstimate !== null): ?>
                                <span>• <?= htmlspecialchars($deliveryEstimate, ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span>Origem e frete informados no checkout</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="home-card-actions">
                <a href="<?= htmlspecialchars($productUrl, ENT_QUOTES, 'UTF-8') ?>" class="home-btn-details">
                    <span>🔍</span>
                    <span>Ver Detalhes</span>
                </a>
                <a href="<?= htmlspecialchars($checkoutUrl, ENT_QUOTES, 'UTF-8') ?>" rel="nofollow" class="home-btn-buy">
                    Comprar ➔
                </a>
            </div>
        </div>
    </article>
    <?php
    return (string)ob_get_clean();
};
?>

<!-- HERO SECTION: As Mil e Uma Noites ✨ Lâmpada de Aladim -->
<section class="hero-section" style="position: relative; padding: 70px 0 60px; text-align: center; overflow: hidden; background: linear-gradient(180deg, rgba(8,12,20,0.6) 0%, rgba(17,23,34,0.95) 100%);">
    <!-- Efeito de Estrelas Cintilantes e Cadentes -->
    <div class="hero-stars-container" style="position: absolute; top:0; left:0; width:100%; height:100%; pointer-events:none; z-index:1;">
        <div class="hero-shooting-star" style="top: 20%; left: 15%; animation: heroShoot 6s infinite 1s;"></div>
        <div class="hero-shooting-star" style="top: 45%; left: 55%; animation: heroShoot 7s infinite 3s;"></div>
    </div>

    <div class="container" style="position: relative; z-index: 2;">
        <!-- Lâmpada Mágica Flutuante com Fumaça Mística -->
        <div class="hero-lamp-wrap" style="width: 100px; height: 100px; margin: 0 auto 20px auto; display: inline-block; filter: drop-shadow(0 0 24px rgba(212,175,55,0.6)); animation: floatLamp 3s ease-in-out infinite;">
            <img src="<?= $baseUrl ?>/assets/img/site-home/logo-lampada.svg" alt="Lâmpada Mágica de Aladim RachidD" width="100" height="100" fetchpriority="high" decoding="async" style="width: 100px; height: 100px; aspect-ratio: 1 / 1; display: block;">
        </div>

        <div style="display: inline-block; background: rgba(212, 175, 55, 0.15); border: 1px solid rgba(212, 175, 55, 0.35); padding: 6px 18px; border-radius: 50px; margin-bottom: 18px;">
            <span style="color: #F0D060; font-weight: 700; font-size: 13px; letter-spacing: 1px; text-transform: uppercase;">
                ✨ Curadoria Especializada • Fornecedores Parceiros Brasil &amp; Global
            </span>
        </div>

        <h1 style="font-size: clamp(32px, 5vw, 54px); font-weight: 800; color: #fff; margin-bottom: 16px; letter-spacing: -1px; line-height: 1.15;">
            Produtos Selecionados com <br>
            <span class="text-gold">Curadoria Especializada</span>
        </h1>

        <p style="font-size: 17px; color: #cbd5e1; max-width: 760px; margin: 0 auto 32px auto; line-height: 1.65;">
            Selecionamos produtos de <strong>centros de distribuição parceiros no Brasil e no exterior</strong>, com código de rastreamento, pagamento seguro em Reais (Pix, Cartão, Stripe e PayPal) e <strong>suporte em português</strong>.
        </p>

        <!-- CTA Buttons -->
        <div style="display: flex; gap: 16px; justify-content: center; flex-wrap: wrap; margin-bottom: 45px;">
            <a href="<?= $baseUrl ?>/loja" class="gold-button" style="font-size: 15px; padding: 14px 32px;">
                <span>✨ Explorar Catálogo</span>
                <span>➔</span>
            </a>
            <a href="#desejos" style="display: inline-flex; align-items: center; gap: 8px; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.2); color: #fff; padding: 14px 28px; border-radius: 8px; font-weight: 700; text-decoration: none; transition: all 0.2s;">
                <span>🔥 Ver Seleção do Dia</span>
            </a>
        </div>

        <!-- Trust Stats (Cards Compactos Luxury Dark — 100% CSS, Zero CLS) -->
        <div class="hero-trust-grid" aria-label="Diferenciais da loja RachidD.com">
            <div class="hero-trust-card">
                <div class="hero-trust-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#F0D060" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l2.9 6.26L22 9.27l-5 4.87L18.18 22 12 18.56 5.82 22 7 14.14l-5-4.87 7.1-1.01L12 2z"/></svg>
                </div>
                <div class="hero-trust-text">
                    <div class="hero-trust-title">Curadoria</div>
                    <div class="hero-trust-sub">Fornecedores Parceiros</div>
                </div>
            </div>
            <div class="hero-trust-card">
                <div class="hero-trust-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#F0D060" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                </div>
                <div class="hero-trust-text">
                    <div class="hero-trust-title">Compra Protegida</div>
                    <div class="hero-trust-sub">Pix, Cartão, Stripe &amp; PayPal</div>
                </div>
            </div>
            <div class="hero-trust-card">
                <div class="hero-trust-icon" aria-hidden="true">
                    <?= $renderBrFlag(24, 16) ?>
                </div>
                <div class="hero-trust-text">
                    <div class="hero-trust-title">Brasil &amp; Global</div>
                    <div class="hero-trust-sub">Envio Direto Rastreado</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- SEÇÃO 1: ⚡ Ofertas Relâmpago do Dia (24 Horas — Seleção Manual com Cronômetro) -->
<?php
$homeRemSeconds = max(0, (int)($homeCycleInfo['seconds_remaining'] ?? 0));
$homeTimerInitial = (string)($homeCycleInfo['formatted_remaining'] ?? '00:00:00');
if ($homeTimerInitial === '') {
    $homeTimerInitial = '00:00:00';
}
$hasFlashSection = !empty($homeFlashCards) || $homeRemSeconds > 0;
?>
<?php if ($hasFlashSection): ?>
<section id="desejos" style="padding: 64px 0 36px; background: #0b0f17; border-bottom: 1px solid rgba(212,175,55,0.14);">
    <div class="container">
        <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 30px; flex-wrap: wrap; gap: 16px;">
            <div>
                <div style="display: inline-flex; align-items: center; gap: 8px; background: rgba(212, 175, 55, 0.14); color: #F0D060; border: 1px solid rgba(212, 175, 55, 0.35); padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; margin-bottom: 8px;">
                    <span>⚡ OFERTAS RELÂMPAGO • 24 HORAS</span>
                </div>
                <h2 style="font-size: clamp(24px, 3.5vw, 34px); font-weight: 800; color: #fff; margin: 0;">
                    ⚡ Ofertas Relâmpago: <span class="text-gold">Seleção do Dia</span>
                </h2>
                <p style="color: #94a3b8; font-size: 14px; margin: 6px 0 0 0;">
                    Destaques por tempo limitado (24 horas) com condições especiais selecionadas pela nossa curadoria.
                </p>
            </div>

            <?php if ($homeRemSeconds > 0): ?>
                <div style="background: rgba(255,255,255,0.04); border: 1px solid rgba(212,175,55,0.35); padding: 8px 16px; border-radius: 10px; display: flex; align-items: center; gap: 10px; font-size: 13px; flex-wrap: wrap;">
                    <span style="color: #cbd5e1; font-weight: 600;">⏱️ Acaba em:</span>
                    <span
                        id="flash-timer"
                        data-countdown-seconds="<?= $homeRemSeconds ?>"
                        data-no-cron="1"
                        style="color: #F0D060; font-weight: 800; font-family: 'Fira Code', monospace; font-size: 15px;"
                    ><?= htmlspecialchars($homeTimerInitial, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>
        </div>

        <div class="home-products-grid">
            <?php foreach ($homeFlashCards as $card): ?>
                <?= $renderHomeCard($card) ?>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- SEÇÃO 2: ✨ Produtos Disponíveis na Loja (Catálogo Regular — Sem Cronômetro 24h) -->
<section <?= !$hasFlashSection ? 'id="desejos"' : 'id="catalogo-home"' ?> style="padding: 64px 0 40px; background: #0b0f17;">
    <div class="container">
        <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 32px; flex-wrap: wrap; gap: 16px;">
            <div>
                <div style="display: inline-flex; align-items: center; gap: 8px; background: rgba(56, 189, 248, 0.12); color: #7dd3fc; border: 1px solid rgba(56, 189, 248, 0.3); padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; margin-bottom: 8px;">
                    <span>✨ CATÁLOGO SELECIONADO</span>
                </div>
                <h2 style="font-size: clamp(24px, 3.5vw, 34px); font-weight: 800; color: #fff; margin: 0;">
                    ✨ Desejos do Dia: <span class="text-gold">Produtos Disponíveis</span>
                </h2>
                <p style="color: #94a3b8; font-size: 14px; margin: 6px 0 0 0;">
                    Produtos selecionados e disponíveis no catálogo oficial da loja.
                </p>
            </div>
        </div>

        <div class="home-products-grid">
            <?php if ($storefrontState === 'error'): ?>
                <div role="alert" style="grid-column: 1 / -1; text-align: center; padding: 40px 20px; background: rgba(239,68,68,0.06); border: 1px dashed rgba(239,68,68,0.35); border-radius: 14px;">
                    <span style="font-size: 32px; display: block; margin-bottom: 10px;">⚠️</span>
                    <h3 style="color: #fff; margin: 0 0 6px 0; font-size: 18px;">Vitrine temporariamente indisponível</h3>
                    <p style="color: #cbd5e1; font-size: 13px; margin: 0 0 16px 0;">Não foi possível carregar os produtos agora. Tente atualizar a página em instantes.</p>
                    <a href="<?= $baseUrl ?>/loja" class="gold-button" style="padding: 10px 22px; font-size: 13px;">Acessar Catálogo ➔</a>
                </div>
            <?php elseif (!empty($homeCatalogCards)): ?>
                <?php foreach ($homeCatalogCards as $card): ?>
                    <?= $renderHomeCard($card) ?>
                <?php endforeach; ?>
            <?php elseif (!$hasFlashSection): ?>
                <div style="grid-column: 1 / -1; text-align: center; padding: 40px 20px; background: rgba(255,255,255,0.02); border: 1px dashed rgba(212,175,55,0.25); border-radius: 14px;">
                    <span style="font-size: 32px; display: block; margin-bottom: 10px;">✨</span>
                    <h3 style="color: #fff; margin: 0 0 6px 0; font-size: 18px;">Catálogo em Atualização</h3>
                    <p style="color: #94a3b8; font-size: 13px; margin: 0 0 16px 0;">Novos produtos selecionados serão exibidos aqui em breve.</p>
                    <a href="<?= $baseUrl ?>/loja" class="gold-button" style="padding: 10px 22px; font-size: 13px;">Explorar Loja Completa ➔</a>
                </div>
            <?php endif; ?>
        </div>

        <div style="text-align: center; margin-top: 40px;">
            <a href="<?= $baseUrl ?>/loja" class="gold-button" style="padding: 14px 40px; font-size: 14px;">
                Ver Todas as Ofertas da Loja Oficial ➔
            </a>
        </div>
    </div>
</section>

<!-- SEÇÃO: Cadastro de Cliente na Home (Pedidos, Rastreamento e Devoluções) -->
<?php
$homeCustomerId = (int)($homeData['customer_id'] ?? 0);
$homeCustomerName = (string)($homeData['customer_name'] ?? '');
$homeCsrf = (string)($homeData['csrf_token'] ?? '');
?>
<section id="cadastro-cliente" class="home-signup-section">
    <div class="container">
        <div class="home-signup-card">
            <div style="min-width: 0;">
                <span style="display: inline-block; font-size: 11px; font-weight: 800; letter-spacing: 0.8px; color: #F0D060; text-transform: uppercase; background: rgba(212,175,55,0.12); padding: 4px 12px; border-radius: 99px; border: 1px solid rgba(212,175,55,0.35);">
                    Conta Gratuita do Comprador
                </span>
                <h2 class="home-signup-title">
                    Cadastre-se para Acompanhar Pedidos e Garantias
                </h2>
                <p style="font-size: 14px; color: #94a3b8; line-height: 1.6; margin: 0 0 16px 0;">
                    Com seu cadastro na RachidD.com, seus pedidos ficam vinculados ao seu painel com barra de prazo de entrega, checkout agilizado e área dedicada para enviar fotos ou PDF caso precise de reembolso ou intermediação.
                </p>
                <div style="display: flex; flex-wrap: wrap; gap: 10px 14px; font-size: 12.5px; color: #cbd5e1;">
                    <span>✅ Garantia de 7 Dias (CDC)</span>
                    <span>✅ Envio de fotos / PDF</span>
                    <span>✅ Suporte dedicado em português</span>
                </div>
            </div>

            <?php if ($homeCustomerId > 0): ?>
                <div style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.35); border-radius: 14px; padding: 22px 16px; text-align: center; box-sizing: border-box;">
                    <div style="font-size: 32px; margin-bottom: 8px;">👋</div>
                    <h3 style="margin: 0 0 6px 0; color: #fff; font-size: 18px;">Bem-vindo(a), <?= htmlspecialchars($homeCustomerName, ENT_QUOTES, 'UTF-8') ?>!</h3>
                    <p style="margin: 0 0 18px 0; font-size: 13px; color: #cbd5e1;">Sua conta já está ativa para compras, rastreamento e reclamações.</p>
                    <div style="display: flex; justify-content: center; gap: 10px; flex-wrap: wrap;">
                        <a href="<?= $baseUrl ?>/minha-conta" class="gold-button" style="padding: 11px 22px; font-size: 13px;">Acessar Minha Conta e Pedidos ➔</a>
                    </div>
                </div>
            <?php else: ?>
                <form method="POST" action="<?= $baseUrl ?>/cadastro" class="home-signup-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($homeCsrf, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="home-signup-row-2">
                        <div>
                            <label class="sr-only" for="home-reg-name">Nome completo</label>
                            <input id="home-reg-name" type="text" name="name" required autocomplete="name" placeholder="Nome Completo *" style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.14); border-radius: 8px; color: #fff; font-size: 13px;">
                        </div>
                        <div>
                            <label class="sr-only" for="home-reg-email">E-mail</label>
                            <input id="home-reg-email" type="email" name="email" required autocomplete="email" placeholder="Seu melhor E-mail *" style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.14); border-radius: 8px; color: #fff; font-size: 13px;">
                        </div>
                    </div>
                    <div class="home-signup-row-2">
                        <div>
                            <label class="sr-only" for="home-reg-cpf">CPF</label>
                            <input id="home-reg-cpf" type="text" name="cpf" inputmode="numeric" autocomplete="off" maxlength="14" placeholder="CPF: 000.000.000-00" data-mask="cpf" style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.14); border-radius: 8px; color: #fff; font-size: 13px;">
                        </div>
                        <div>
                            <label class="sr-only" for="home-reg-phone">WhatsApp</label>
                            <input id="home-reg-phone" type="tel" name="phone" inputmode="tel" autocomplete="tel-national" maxlength="15" placeholder="WhatsApp: (11) 99999-9999" data-mask="phone" style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.14); border-radius: 8px; color: #fff; font-size: 13px;">
                        </div>
                    </div>
                    <div style="position: relative;">
                        <label class="sr-only" for="home-reg-pass">Senha</label>
                        <input id="home-reg-pass" type="password" name="password" required minlength="6" autocomplete="new-password" placeholder="Crie uma Senha (mín. 6 dígitos) *" style="width: 100%; box-sizing: border-box; padding: 12px 46px 12px 12px; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.14); border-radius: 8px; color: #fff; font-size: 13px;">
                        <button type="button" data-toggle-password="home-reg-pass" aria-label="Mostrar ou ocultar senha" style="position: absolute; right: 2px; top: 50%; transform: translateY(-50%); background: transparent; border: none; color: #94a3b8; cursor: pointer; min-width: 44px; min-height: 44px; padding: 0; display: inline-flex; align-items: center; justify-content: center;" title="Mostrar/ocultar senha">👁️</button>
                    </div>
                    <div class="home-signup-actions">
                        <button type="submit" style="width: 100%; padding: 12px 16px; border: none; border-radius: 9px; background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); color: #0b0f17; font-weight: 800; font-size: 14px; cursor: pointer;">
                            Criar Minha Conta Grátis ➔
                        </button>
                        <a href="<?= $baseUrl ?>/entrar" style="display: inline-flex; align-items: center; justify-content: center; padding: 12px 18px; border-radius: 9px; background: rgba(212,175,55,0.12); border: 1px solid rgba(212,175,55,0.45); color: #F0D060; font-weight: 800; font-size: 13.5px; text-decoration: none; white-space: nowrap;">
                            🔐 Acessar
                        </a>
                    </div>
                    <div style="text-align: center; font-size: 12px; color: #94a3b8; margin-top: 2px;">
                        Já é cadastrado? <a href="<?= $baseUrl ?>/entrar" style="color: #F0D060; font-weight: 700; text-decoration: underline;">Entrar na Minha Conta</a>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- SEÇÃO: Garantias de Compra Internacional -->
<section style="padding: 50px 0; background: #080c14; border-top: 1px solid rgba(255,255,255,0.06); border-bottom: 1px solid rgba(255,255,255,0.06);">
    <div class="container">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 24px;">
            <div style="display: flex; align-items: center; gap: 14px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.06); padding: 18px; border-radius: 10px;">
                <span style="font-size: 32px;">🚚</span>
                <div>
                    <h3 style="color: #fff; margin: 0 0 4px 0; font-size: 15px; font-weight: 700;">Envio Rastreado</h3>
                    <p style="color: #94a3b8; margin: 0; font-size: 12px;">Código de rastreio ponto a ponto</p>
                </div>
            </div>
            <div style="display: flex; align-items: center; gap: 14px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.06); padding: 18px; border-radius: 10px;">
                <span style="font-size: 32px;">🛡️</span>
                <div>
                    <h3 style="color: #fff; margin: 0 0 4px 0; font-size: 15px; font-weight: 700;">Garantia de 7 Dias (CDC)</h3>
                    <p style="color: #94a3b8; margin: 0; font-size: 12px;">Direito de arrependimento garantido por lei</p>
                </div>
            </div>
            <div style="display: flex; align-items: center; gap: 14px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.06); padding: 18px; border-radius: 10px;">
                <span style="font-size: 32px;">🔒</span>
                <div>
                    <h3 style="color: #fff; margin: 0 0 4px 0; font-size: 15px; font-weight: 700;">Checkout Protegido</h3>
                    <p style="color: #94a3b8; margin: 0; font-size: 12px;">Mercado Pago, Pix e PayPal</p>
                </div>
            </div>
            <div style="display: flex; align-items: center; gap: 14px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.06); padding: 18px; border-radius: 10px;">
                <span style="font-size: 32px;">💬</span>
                <div>
                    <h3 style="color: #fff; margin: 0 0 4px 0; font-size: 15px; font-weight: 700;">Suporte Dedicado</h3>
                    <p style="color: #94a3b8; margin: 0; font-size: 12px;">Atendimento em português</p>
                </div>
            </div>
        </div>
    </div>
</section>


<?php
$homeBlogPosts = is_array($homeData['blog_recent_posts'] ?? null) ? $homeData['blog_recent_posts'] : [];
if ($homeBlogPosts !== []):
    $bBase = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
?>
<style>
    .home-blog-rail { display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 20px; }
    .home-blog-card {
        background: #141a24;
        border: 1.5px solid rgba(255,255,255,0.1);
        border-radius: 14px;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1), background-color 0.28s ease, border-color 0.28s ease, box-shadow 0.28s ease;
    }
    .home-blog-card:hover {
        transform: translateY(-6px) scale(1.02);
        background: #1c2433;
        border-color: #D4AF37;
        box-shadow: 0 18px 38px rgba(212, 175, 55, 0.22), 0 0 0 1px rgba(240, 208, 96, 0.35);
    }
    .home-blog-card-media { display: block; background: #0f172a; overflow: hidden; }
    .home-blog-card-media img { width: 100%; height: auto; aspect-ratio: 16 / 9; object-fit: cover; display: block; transition: transform 0.38s cubic-bezier(0.22, 1, 0.36, 1); }
    .home-blog-card:hover .home-blog-card-media img { transform: scale(1.05); }
    .home-blog-card-title { color: #fff; text-decoration: none; transition: color 0.22s ease; }
    .home-blog-card:hover .home-blog-card-title { color: #F0D060; }
    @media (prefers-reduced-motion: reduce) {
        .home-blog-card, .home-blog-card-media img { transition: none; }
        .home-blog-card:hover, .home-blog-card:hover .home-blog-card-media img { transform: none; }
    }
    @media (max-width: 768px) {
        .home-blog-rail { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; gap: 14px; padding-bottom: 10px; -webkit-overflow-scrolling: touch; }
        .home-blog-rail > article { flex: 0 0 84%; scroll-snap-align: start; }
    }
</style>
<section id="blog-home" style="padding: 56px 0 64px; background: #0b0f17; border-top: 1px solid rgba(212,175,55,0.14);">
    <div class="container">
        <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 28px; flex-wrap: wrap; gap: 14px;">
            <div>
                <div style="display: inline-flex; align-items: center; gap: 6px; background: rgba(212,175,55,0.14); color: #F0D060; border: 1px solid rgba(212,175,55,0.35); padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; margin-bottom: 8px;">
                    ✍️ BLOG &amp; GUIAS DE COMPRA
                </div>
                <h2 style="font-size: clamp(22px, 3vw, 30px); font-weight: 800; color: #fff; margin: 0;">
                    Últimos Artigos &amp; <span class="text-gold">Reviews</span>
                </h2>
            </div>
            <a href="<?= htmlspecialchars($bBase . '/blog', ENT_QUOTES, 'UTF-8') ?>" style="color: #F0D060; text-decoration: none; font-size: 14px; font-weight: 700;">Ver todos os artigos →</a>
        </div>
        <div class="home-blog-rail">
            <?php foreach ($homeBlogPosts as $bp): ?>
                <?php
                $bpUrl = htmlspecialchars((string)($bp['url'] ?? ($bBase . '/blog')), ENT_QUOTES, 'UTF-8');
                $bpTitle = htmlspecialchars((string)($bp['title'] ?? ''), ENT_QUOTES, 'UTF-8');
                $bpCat = htmlspecialchars((string)($bp['category'] ?? 'Blog'), ENT_QUOTES, 'UTF-8');
                $bpExcerpt = htmlspecialchars(mb_substr((string)($bp['excerpt'] ?? ''), 0, 120), ENT_QUOTES, 'UTF-8');
                $bpCover = htmlspecialchars((string)($bp['cover_image'] ?? ''), ENT_QUOTES, 'UTF-8');
                $bpDate = htmlspecialchars((string)($bp['published_br'] ?? ''), ENT_QUOTES, 'UTF-8');
                $bpMins = max(1, (int)($bp['reading_min'] ?? 1));
                ?>
                <article class="home-blog-card">
                    <?php if ($bpCover !== ''): ?>
                        <a href="<?= $bpUrl ?>" class="home-blog-card-media">
                            <img src="<?= $bpCover ?>" alt="<?= $bpTitle ?>" width="480" height="270" loading="lazy" decoding="async">
                        </a>
                    <?php endif; ?>
                    <div style="padding: 18px; display: flex; flex-direction: column; gap: 8px; flex: 1;">
                        <div style="display: flex; gap: 10px; align-items: center; font-size: 11.5px; color: #94a3b8;">
                            <span style="background: rgba(245,158,11,0.18); color: #fcd34d; padding: 3px 9px; border-radius: 99px; font-weight: 800; text-transform: uppercase;"><?= $bpCat ?></span>
                            <span>⏱️ <?= $bpMins ?> min</span>
                        </div>
                        <h3 style="margin: 0; font-size: 17px; line-height: 1.35; font-weight: 800;">
                            <a href="<?= $bpUrl ?>" class="home-blog-card-title"><?= $bpTitle ?></a>
                        </h3>
                        <?php if ($bpExcerpt !== ''): ?>
                            <p style="margin: 0; font-size: 13.5px; color: #cbd5e1; line-height: 1.5;"><?= $bpExcerpt ?></p>
                        <?php endif; ?>
                        <div style="margin-top: auto; padding-top: 10px; display: flex; justify-content: space-between; align-items: center; font-size: 12px; color: #94a3b8;">
                            <span><?= $bpDate ?></span>
                            <a href="<?= $bpUrl ?>" style="color: #34d399; font-weight: 800; text-decoration: none;">Ler Guia →</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>
