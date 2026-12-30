<?php
/**
 * View Pública da Página Dedicada do Produto (/produto/{slug})
 *
 * @var \DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto $product
 * @var string $checkoutUrl
 * @var string $baseUrl
 */
$storedCompareAt = (float)($product->attributes['preco_original_brl'] ?? ($product->attributes['original_price_brl'] ?? 0.0));
$hasPromoDiscount = ($storedCompareAt > $product->salePriceBrl + 0.01 && $product->salePriceBrl > 0.0);
$refPrice = $hasPromoDiscount ? $storedCompareAt : 0.0;
$promoDiscountPct = $hasPromoDiscount ? (int)round((1 - ($product->salePriceBrl / $refPrice)) * 100) : 0;
$promoSavingsBrl = $hasPromoDiscount ? round($refPrice - $product->salePriceBrl, 2) : 0.0;
$sellerInfo = $product->getSellerInfo();
$rawGalleryCandidates = [];
if (!empty($product->mainImageUrl)) {
    $rawGalleryCandidates[] = $product->mainImageUrl;
}
if (!empty($product->images) && is_array($product->images)) {
    foreach ($product->images as $imgCandidate) {
        if (is_string($imgCandidate) && trim($imgCandidate) !== '') {
            $rawGalleryCandidates[] = $imgCandidate;
        }
    }
}
if ($product->hasVariants()) {
    foreach ($product->getVariants() as $v) {
        if ($v->isAvailable() && !empty($v->imageUrl)) {
            $rawGalleryCandidates[] = $v->imageUrl;
        }
    }
}
$allImages = [];
$seenGalleryKeys = [];
foreach ($rawGalleryCandidates as $candidateUrl) {
    $u = trim((string)$candidateUrl);
    if ($u === '') {
        continue;
    }
    $dedupKey = $u;
    $host = strtolower((string)parse_url($u, PHP_URL_HOST));
    $path = (string)parse_url($u, PHP_URL_PATH);
    if (
        (str_contains($host, 'aliexpress-media.com') || str_contains($host, 'alicdn.com'))
        && preg_match('#/kf/([^/?\#]+)#i', $path, $kfMatch) === 1
    ) {
        $dedupKey = 'ae_kf:' . strtolower($kfMatch[1]);
    }
    if (!isset($seenGalleryKeys[$dedupKey])) {
        $seenGalleryKeys[$dedupKey] = true;
        $allImages[] = $u;
    }
}
$isAdult = \DomainSystem\Plugins\domain_drop\Services\Storefront\AdultContentClassifier::isAdultProduct($product);
$productWeightGrams = method_exists($product, 'getEstimatedWeightInGrams') ? $product->getEstimatedWeightInGrams() : 200;
$productExpressPrice = method_exists($product, 'calculateExpressShippingPrice') ? $product->calculateExpressShippingPrice(1) : 19.90;
$productFormattedWeight = method_exists($product, 'getFormattedWeight') ? $product->getFormattedWeight(1) : '200g';
$eanCode = method_exists($product, 'getEanCode') ? $product->getEanCode() : '';

$productVideoUrl = !empty($product->attributes['video_url']) ? (string)$product->attributes['video_url'] : '';
if ($productVideoUrl === '' && !empty($product->attributes['product_video_url'])) {
    $productVideoUrl = (string)$product->attributes['product_video_url'];
}
if ($productVideoUrl === '' && !empty($product->description) && preg_match('/<source\s+src="([^"]+\.mp4[^"]*)"/i', $product->description, $mVidP)) {
    $productVideoUrl = $mVidP[1];
}

$schemaOffers = [
    '@type'           => 'Offer',
    'url'             => (str_starts_with($baseUrl, 'http') ? $baseUrl : 'https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $baseUrl) . '/produto/' . $product->slug,
    'priceCurrency'   => 'BRL',
    'price'           => number_format($product->salePriceBrl, 2, '.', ''),
    'priceValidUntil' => date('Y-12-31', strtotime('+1 year')),
    'itemCondition'   => 'https://schema.org/NewCondition',
    'availability'    => $product->status === 'published' ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
    'seller'          => [
        '@type' => 'Organization',
        'name'  => $sellerInfo['store_name'] ?? 'Loja Oficial',
    ],
];

$productSubtitle = trim((string)($product->attributes['subtitle'] ?? ($product->attributes['subtitulo'] ?? '')));
$rawProductDesc = strip_tags(method_exists($product, 'getEnrichedDescription') ? ($product->getEnrichedDescription() ?: $product->description) : $product->description);
$seoProductDesc = $productSubtitle !== '' ? ($productSubtitle . ' — ' . $rawProductDesc) : $rawProductDesc;

$schemaData = [
    '@context'    => 'https://schema.org/',
    '@type'       => 'Product',
    'name'        => $product->title,
    'image'       => $allImages,
    'description' => $seoProductDesc,
    'sku'         => (string)($product->id ?? $product->aliexpressId),
    'brand'       => [
        '@type' => 'Brand',
        'name'  => $product->attributes['brand'] ?? ($sellerInfo['store_name'] ?? 'Marca Original'),
    ],
    'offers'      => $schemaOffers,
];

if ($eanCode !== '') {
    $schemaData['gtin13'] = $eanCode;
}
$seoPluginActive = isset($GLOBALS['app'])
    && interface_exists(\DomainSystem\Plugins\seo\Contracts\SeoManagerInterface::class)
    && $GLOBALS['app']->getContainer()->has(\DomainSystem\Plugins\seo\Contracts\SeoManagerInterface::class);
?>
<?php if (!$seoPluginActive): ?>
<!-- Dados Estruturados Schema.org Fallback (quando plugin SEO está desativado) -->
<script type="application/ld+json">
<?= json_encode($schemaData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT) ?>
</script>
<?php endif; ?>

<div class="domain-drop-product-page" style="max-width: 1200px; margin: 0 auto; padding: 24px 15px; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #cbd5e1; box-sizing: border-box;">

    <!-- Breadcrumbs -->
    <nav style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: #94a3b8; margin-bottom: 24px; flex-wrap: wrap;">
        <a href="<?= $baseUrl ?>/" style="color: #94a3b8; text-decoration: none;">Início</a>
        <span>/</span>
        <a href="<?= $baseUrl ?>/loja" style="color: #94a3b8; text-decoration: none;">Loja</a>
        <span>/</span>
        <a href="<?= $baseUrl ?>/loja?cat=<?= urlencode($product->category) ?>" style="color: #ff6b6b; text-decoration: none;">
            <?= htmlspecialchars($product->category) ?>
        </a>
        <span>/</span>
        <span style="color: #fff; max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
            <?= htmlspecialchars($product->title) ?>
        </span>
    </nav>

    <!-- Product Layout: Gallery + Buy Box -->
    <div class="product-top-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 32px; margin-bottom: 45px;">
        
        <!-- Gallery Column -->
        <div>
            <!-- Main Image Stage with Zoom trigger and Integrated Video Player -->
            <div id="main-product-stage" onclick="handleStageClick(event)" class="main-stage-box" style="background: #0c0f12; border: 1px solid rgba(255,255,255,0.12); border-radius: 12px; overflow: hidden; height: 420px; display: flex; align-items: center; justify-content: center; margin-bottom: 14px; position: relative; cursor: zoom-in; box-shadow: 0 10px 30px rgba(0,0,0,0.4);">
                <?php if (!empty($product->mainImageUrl)): ?>
                    <img id="main-product-img" src="<?= htmlspecialchars($product->mainImageUrl) ?>" alt="<?= htmlspecialchars($product->title) ?>" fetchpriority="high" decoding="async" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1526738549149-8e07eca6c147?w=600&auto=format&fit=crop&q=80';" style="max-width: 100%; max-height: 100%; object-fit: contain; transition: opacity 0.2s ease, transform 0.25s ease;">
                    <div id="main-stage-zoom-badge" style="position: absolute; bottom: 12px; right: 12px; background: rgba(11,15,23,0.85); color: #F0D060; border: 1px solid rgba(212,175,55,0.4); padding: 5px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; display: flex; align-items: center; gap: 5px; pointer-events: none; backdrop-filter: blur(4px);">
                        <span>🔍</span> <span>Toque para Ampliar</span>
                    </div>
                <?php else: ?>
                    <div id="main-product-fallback" style="font-size: 50px;">📦</div>
                <?php endif; ?>

                <?php if (!empty($productVideoUrl)): ?>
                    <video id="main-product-video" controls playsinline preload="metadata" style="display: none; width: 100%; height: 100%; max-height: 420px; background: #000; object-fit: contain;" poster="<?= htmlspecialchars($product->mainImageUrl ?? '') ?>">
                        <source src="<?= htmlspecialchars($productVideoUrl) ?>" type="video/mp4">
                        Seu navegador não suporta reprodução de vídeo.
                    </video>
                    <button type="button" id="btnPlayMainStageVideo" onclick="selectProductVideo('<?= htmlspecialchars($productVideoUrl, ENT_QUOTES) ?>', event)" style="position: absolute; top: 14px; left: 14px; background: linear-gradient(135deg, #9333ea 0%, #7c3aed 100%); color: #fff; border: 1px solid rgba(168,85,247,0.6); padding: 6px 14px; border-radius: 20px; font-size: 12px; font-weight: 800; display: inline-flex; align-items: center; gap: 6px; cursor: pointer; box-shadow: 0 4px 15px rgba(147,51,234,0.4); z-index: 10; transition: transform 0.2s ease;">
                        <span>▶</span> <span>Assistir Vídeo</span>
                    </button>
                <?php endif; ?>
            </div>

            <!-- Horizontal Thumbnails Strip (Fotos + Vídeo) -->
            <?php if (count($allImages) > 1 || !empty($productVideoUrl)): ?>
                <div style="display: flex; gap: 10px; overflow-x: auto; padding-bottom: 8px;" class="custom-scroll">
                    <?php if (!empty($productVideoUrl)): ?>
                        <div id="thumb-video-item" class="product-thumb-item" onclick="selectProductVideo('<?= htmlspecialchars($productVideoUrl, ENT_QUOTES) ?>', event)" style="width: 72px; height: 72px; background: #180e28; border: 2px solid rgba(168, 85, 247, 0.7); border-radius: 8px; overflow: hidden; cursor: pointer; flex-shrink: 0; position: relative; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; box-shadow: 0 2px 8px rgba(147,51,234,0.3); transition: all 0.2s ease;" title="Assistir Vídeo do Produto">
                            <span style="font-size: 22px; color: #c084fc; line-height: 1;">▶</span>
                            <span style="font-size: 10px; font-weight: 800; color: #e9d5ff; text-transform: uppercase; letter-spacing: 0.5px;">Vídeo</span>
                        </div>
                    <?php endif; ?>
                    <?php
                    $thumbImagesList = is_array($product->attributes['thumb_images'] ?? null) ? $product->attributes['thumb_images'] : [];
                    foreach ($allImages as $idx => $thumb):
                        $thumbSrc = (isset($thumbImagesList[$idx]) && is_string($thumbImagesList[$idx]) && $thumbImagesList[$idx] !== '')
                            ? $thumbImagesList[$idx]
                            : $thumb;
                    ?>
                        <div class="product-thumb-item photo-thumb-item <?= ($idx === 0) ? 'active' : '' ?>" data-index="<?= $idx ?>" onclick="selectProductImage(<?= $idx ?>, '<?= htmlspecialchars($thumb, ENT_QUOTES) ?>')" style="width: 72px; height: 72px; background: #0c0f12; border: 2px solid <?= ($idx === 0) ? '#D4AF37' : 'rgba(255,255,255,0.12)' ?>; border-radius: 8px; overflow: hidden; cursor: pointer; flex-shrink: 0; transition: border-color 0.2s ease, transform 0.2s ease;">
                            <img src="<?= htmlspecialchars($thumbSrc) ?>" alt="<?= htmlspecialchars($product->title) ?> - foto <?= $idx + 1 ?>" width="72" height="72" loading="<?= ($idx < 3) ? 'eager' : 'lazy' ?>" decoding="async" onerror="if(!this.dataset.retried){this.dataset.retried='1';const u=this.src;setTimeout(()=>{this.src=u+(u.includes('?')?'&':'?')+'r=1';},450);}" style="width: 100%; height: 100%; object-fit: cover; display: block;">
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Product Buy Box Column -->
        <div style="display: flex; flex-direction: column; justify-content: space-between;">
            <div>
                <?php 
                $isNational = (!empty($product->attributes['origem_brasil']) || (isset($product->attributes['ship_from']) && $product->attributes['ship_from'] === 'BR'));
                $publicoAlvo = trim((string)($product->attributes['publico_alvo'] ?? ($product->attributes['Público'] ?? '')));
                ?>
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 12px;">
                    <span style="background: <?= $isAdult ? 'rgba(239,68,68,0.2)' : 'rgba(255,71,71,0.15)' ?>; color: <?= $isAdult ? '#f87171' : '#ff6b6b' ?>; border: <?= $isAdult ? '1px solid rgba(239,68,68,0.4)' : 'none' ?>; padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; display: inline-block;">
                        <?= $isAdult ? '🔞 ' : '' ?><?= htmlspecialchars($product->category) ?>
                    </span>
                    <?php if ($publicoAlvo !== ''): ?>
                        <span style="background: rgba(59,130,246,0.14); border: 1px solid rgba(59,130,246,0.35); color: #93c5fd; padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; gap: 5px;">
                            <span>🧑 Público: <?= htmlspecialchars($publicoAlvo, ENT_QUOTES, 'UTF-8') ?></span>
                        </span>
                    <?php endif; ?>
                    <?php if ($isNational): ?>
                        <span style="background: rgba(34,197,94,0.14); border: 1px solid rgba(34,197,94,0.4); color: #4ade80; padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; gap: 5px;">
                            <?= \DomainSystem\Plugins\domain_drop\Helpers\FlagHelper::br(16, 11) ?> <span>Estoque no Brasil (Envio 3 a 7 dias)</span>
                        </span>
                    <?php else: ?>
                        <span style="background: rgba(168,85,247,0.14); border: 1px solid rgba(168,85,247,0.35); color: #c084fc; padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; gap: 5px;">
                            <span>🌐 Importação Oficial (Rastreamento Oficial)</span>
                        </span>
                    <?php endif; ?>
                    <?php
                    $prodFmt = (isset($formatMoney) && is_callable($formatMoney))
                        ? $formatMoney
                        : static fn (float $brl): string => 'R$ ' . number_format($brl, 2, ',', '.');
                    $isFreeShipping = !isset($product->attributes['frete_gratis']) || (bool)$product->attributes['frete_gratis'];
                    $shippingType = (string)($product->attributes['frete_tipo'] ?? ($isFreeShipping ? 'gratis' : 'pago'));
                    $shippingFee = (float)($product->attributes['frete_valor'] ?? 0.0);
                    ?>
                    <span style="background: <?= $isFreeShipping ? 'rgba(16,185,129,0.12)' : 'rgba(56,189,248,0.12)' ?>; border: 1px solid <?= $isFreeShipping ? 'rgba(16,185,129,0.3)' : 'rgba(56,189,248,0.3)' ?>; color: <?= $isFreeShipping ? '#34d399' : '#38bdf8' ?>; padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; gap: 5px;">
                        <span>🚚 <?= $isFreeShipping ? ('Frete Grátis Disponível' . ($isNational ? ' • Opção Sedex' : ' • Envio Rastreado')) : ('Frete ' . htmlspecialchars((string)$prodFmt($shippingFee), ENT_QUOTES, 'UTF-8') . ($isNational ? ' • Opção Sedex' : ' • Envio Rastreado')) ?></span>
                    </span>
                </div>

                <h1 style="font-size: clamp(20px, 3vw, 28px); font-weight: 700; color: #fff; margin: 0 0 <?= $productSubtitle !== '' ? '6px' : '14px' ?> 0; line-height: 1.3;">
                    <?= htmlspecialchars($product->title) ?>
                </h1>

                <?php if ($productSubtitle !== ''): ?>
                    <div class="ds-product-subtitle" style="font-size: clamp(14px, 1.8vw, 15.5px); color: #94a3b8; margin: 0 0 16px 0; line-height: 1.45; font-weight: 500;">
                        <?= htmlspecialchars($productSubtitle) ?>
                    </div>
                <?php endif; ?>

                <?php
                $thermometerVal = \DomainSystem\Plugins\domain_drop\Services\ProductMiningService::calculateThermometerScore((float)$product->rating, (int)$product->ordersCount);
                $salesInformed = (string)($product->attributes['Vendas_Informadas'] ?? '');
                $starCount = (int)max(1, min(5, round((float)$product->rating)));
                $starsEmoji = str_repeat('⭐', $starCount);
                ?>
                <?php if ($product->rating > 0 || $product->ordersCount > 0 || $salesInformed !== ''): ?>
                    <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap; font-size: 13px; color: #94a3b8; margin-bottom: 22px; padding-bottom: 16px; border-bottom: 1px solid rgba(255,255,255,0.08);">
                        <?php if ($product->rating > 0): ?>
                            <span style="color: #fbbf24; font-weight: 700; display: inline-flex; align-items: center; gap: 6px;">
                                <span style="font-size: 14px; letter-spacing: 1px;"><?= $starsEmoji ?></span>
                                <span style="color: #fff; font-weight: 800; font-family: monospace; font-size: 14px;"><?= number_format($product->rating, 1) ?></span>
                                <?php if (!empty($product->attributes['reviews_count'])): ?>
                                    <span style="color: #cbd5e1; font-weight: 500; font-size: 12.5px;">(<?= (int)$product->attributes['reviews_count'] ?> avaliações)</span>
                                <?php endif; ?>
                            </span>
                        <?php endif; ?>
                        <?php if ($product->ordersCount > 0 && $salesInformed !== 'nao'): ?>
                            <span>• <?= number_format($product->ordersCount, 0, ',', '.') ?> aprovações / vendidos</span>
                        <?php elseif ($salesInformed === 'sim'): ?>
                            <span>• 0 vendidos</span>
                        <?php elseif ($salesInformed === 'nao'): ?>
                            <span>• Vendas não informadas</span>
                        <?php endif; ?>
                        <span style="background: rgba(249,115,22,0.14); border: 1px solid rgba(249,115,22,0.4); color: #fdba74; padding: 2px 8px; border-radius: 12px; font-size: 11px; font-weight: 700;">
                            🔥 Termômetro: <?= (int)$thermometerVal ?>%
                        </span>
                    </div>
                <?php endif; ?>

                <!-- Price Card -->
                <?php
                $purchaseNotice = trim((string)($product->attributes['purchase_notice'] ?? ($product->attributes['observacao_compra'] ?? '')));
                $isOwnInventoryProduct = str_starts_with(strtoupper(trim((string)($product->aliexpressId ?? ''))), 'OWN_');
                $maxPurchaseLimit = $isOwnInventoryProduct ? 50 : 3;
                if ($purchaseNotice !== '') {
                    if (preg_match('/(?:máx(?:ima)?\.?|limite(?:\s+de)?)\s*(?:de)?\s*(\d+)\s*(?:un|peça|item)/iu', $purchaseNotice, $mLim)) {
                        $noticeLimit = max(1, (int)$mLim[1]);
                        $maxPurchaseLimit = $isOwnInventoryProduct ? $noticeLimit : min($maxPurchaseLimit, $noticeLimit);
                    }
                }
                ?>
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 20px; margin-bottom: 16px;">
                    <?php if ($hasPromoDiscount): ?>
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 6px;">
                            <div id="product-ref-price" style="font-size: 14px; color: #94a3b8; text-decoration: line-through;">
                                De: <?= htmlspecialchars((string)$prodFmt($refPrice), ENT_QUOTES, 'UTF-8') ?>
                            </div>
                            <span style="background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); color: #0b0f17; font-size: 11.5px; font-weight: 900; padding: 3px 9px; border-radius: 6px;">
                                -<?= $promoDiscountPct ?>% OFF
                            </span>
                            <span style="font-size: 12px; font-weight: 700; color: #f43f5e;">
                                Poupe <?= htmlspecialchars((string)$prodFmt($promoSavingsBrl), ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                    <?php else: ?>
                        <div id="product-ref-price" style="display: none;"></div>
                    <?php endif; ?>
                    <div style="display: flex; align-items: baseline; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                        <div id="product-display-price" style="font-size: 32px; font-weight: 800; color: #5cd67d; font-family: monospace;">
                            <?= htmlspecialchars((string)$prodFmt($product->salePriceBrl), ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div id="product-qty-subtotal" style="display: none; font-size: 13px; color: #F0D060; font-weight: 700; background: rgba(212,175,55,0.12); border: 1px solid rgba(212,175,55,0.3); padding: 4px 10px; border-radius: 6px;"></div>
                    </div>
                    <div style="font-size: 13px; color: #94a3b8; margin-top: 4px;">
                        em até <strong>12x sem juros</strong> no cartão ou Pix à vista • <span style="color: #cbd5e1;">Inclui serviço de curadoria e busca verificada</span>
                    </div>
                    <?php if ($purchaseNotice !== ''): ?>
                        <div class="product-purchase-notice-pill" style="margin-top: 12px; display: inline-flex; align-items: center; gap: 8px; background: rgba(245, 158, 11, 0.14); border: 1.5px solid rgba(245, 158, 11, 0.45); color: #fbbf24; padding: 6px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 700; box-shadow: 0 2px 10px rgba(0,0,0,0.3);">
                            <span style="font-size: 14px;">🏷️</span>
                            <span><?= htmlspecialchars($purchaseNotice) ?></span>
                        </div>
                    <?php endif; ?>
                    <?php
                    $prodExpiresAt = method_exists($product, 'getVisibilityExpiresAt') ? $product->getVisibilityExpiresAt() : null;
                    $prodRemainingSec = $prodExpiresAt !== null ? max(0, (int)strtotime($prodExpiresAt) - time()) : 0;
                    if ($prodRemainingSec > 0):
                        $initH = str_pad((string)intdiv($prodRemainingSec, 3600), 2, '0', STR_PAD_LEFT);
                        $initM = str_pad((string)intdiv($prodRemainingSec % 3600, 60), 2, '0', STR_PAD_LEFT);
                        $initS = str_pad((string)($prodRemainingSec % 60), 2, '0', STR_PAD_LEFT);
                    ?>
                        <div class="product-visibility-timer" style="margin-top: 12px; display: inline-flex; align-items: center; gap: 10px; background: rgba(212, 175, 55, 0.10); border: 1px solid rgba(212, 175, 55, 0.35); padding: 7px 14px; border-radius: 8px; font-size: 12.5px; flex-wrap: wrap;">
                            <span style="color: #cbd5e1; font-weight: 600;">⏱️ Oferta disponível por:</span>
                            <span id="product-offer-countdown" data-remaining-seconds="<?= $prodRemainingSec ?>" style="color: #F0D060; font-weight: 800; font-family: 'Fira Code', monospace; font-size: 14px; letter-spacing: 0.5px;"><?= $initH . ':' . $initM . ':' . $initS ?></span>
                        </div>
                        <script>
                        (function() {
                            var el = document.getElementById('product-offer-countdown');
                            if (!el) return;
                            var rem = parseInt(el.getAttribute('data-remaining-seconds') || '0', 10);
                            if (isNaN(rem) || rem <= 0) return;
                            var iv = setInterval(function() {
                                rem--;
                                if (rem <= 0) {
                                    el.textContent = '00:00:00';
                                    clearInterval(iv);
                                    window.location.reload();
                                    return;
                                }
                                var h = String(Math.floor(rem / 3600)).padStart(2, '0');
                                var m = String(Math.floor((rem % 3600) / 60)).padStart(2, '0');
                                var s = String(rem % 60).padStart(2, '0');
                                el.textContent = h + ':' + m + ':' + s;
                            }, 1000);
                        })();
                        </script>
                    <?php endif; ?>
                </div>

                <!-- Identificação do Vendedor / Fornecedor Exclusivo & Transparência da Curadoria -->
                <?php
                $storeLocation = $product->attributes['store_info']['location'] ?? ($product->attributes['store_location'] ?? ($sellerInfo['warehouse'] ?? ''));
                $storeOpenDate = $product->attributes['store_info']['open_date'] ?? ($product->attributes['store_open_date'] ?? '');
                $isStoreBrazil = stripos($storeLocation, 'Brasil') !== false || stripos($storeLocation, 'Brazil') !== false;
                ?>
                <div style="background: rgba(59, 130, 246, 0.06); border: 1px solid rgba(59, 130, 246, 0.25); border-radius: 10px; padding: 12px 14px; margin-bottom: 16px; display: flex; flex-direction: column; gap: 6px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; font-size: 13px;">
                        <span style="color: #fff; font-weight: 700;">🏪 <?= htmlspecialchars($sellerInfo['store_name']) ?></span>
                        <div style="display: flex; align-items: center; gap: 6px;">
                            <?php if ($storeLocation !== ''): ?>
                                <span style="font-size: 11px; background: <?= $isStoreBrazil ? 'rgba(16,185,129,0.15)' : 'rgba(59,130,246,0.15)' ?>; color: <?= $isStoreBrazil ? '#34d399' : '#93c5fd' ?>; border: 1px solid <?= $isStoreBrazil ? 'rgba(16,185,129,0.3)' : 'rgba(59,130,246,0.3)' ?>; padding: 2px 7px; border-radius: 4px; font-weight: 600;">
                                    <?= $isStoreBrazil ? '🇧🇷 Brasil' : '🌐 ' . htmlspecialchars($storeLocation) ?>
                                </span>
                            <?php endif; ?>
                            <span style="font-family: monospace; font-size: 11px; background: rgba(255,255,255,0.08); color: #cbd5e1; padding: 2px 8px; border-radius: 5px;">
                                ID: <?= htmlspecialchars($sellerInfo['seller_id']) ?>
                            </span>
                        </div>
                    </div>
                    <span style="font-size: 11.5px; color: #94a3b8; line-height: 1.45;">
                        <?= htmlspecialchars($sellerInfo['warehouse']) ?>
                        <?php if ($storeOpenDate !== ''): ?>
                            • Aberta desde: <strong style="color: #cbd5e1;"><?= htmlspecialchars($storeOpenDate) ?></strong>
                        <?php endif; ?>
                        • Vendido e enviado diretamente por este fornecedor com <strong>garantia de entrega RachidD.com</strong>.
                    </span>
                </div>

                <?php if ($product->hasVariants() || !empty($product->attributes['variation_axes'])): ?>
                    <?php
                    $axes = $product->getVariationAxes();
                    $variantsList = $product->getVariants();
                    $isFashionCategory = in_array($product->category, [
                        'Moda, Roupas & Vestuário',
                        'Roupas, Bolsas & Calçados',
                        'Moda Íntima, Lingeries & Pijamas',
                        'Moda Íntima & Lingerie',
                        'Roupa Íntima & Pijamas',
                        'Moda Fitness, Leggings & Academia',
                    ], true) || !empty($product->attributes['tabela_tamanhos']) || preg_match('/\b(jaqueta|casaco|calça|calca|tênis|tenis|sapato|vestido|camisa|camiseta|shorts|bermuda|agasalho|conjunto|meia|roupa|blusa|moletom|lingerie|sutiã|sutia|calcinha|cueca)\b/iu', $product->title);
                    $hasSizeOption = isset($axes['Tamanho']) || isset($axes['Tamanhos']) || isset($axes['Size']) || $isFashionCategory;
                    ?>
                    <!-- SELETORES DINÂMICOS DE VARIAÇÃO (CORES, TAMANHOS, MODELOS - PADRÃO SKU MATRIX) -->
                    <div id="product-variants-box" style="background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 16px; margin-bottom: 20px;">
                        <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px; color: #F0D060; margin-bottom: 12px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                            <span>🎨 Opções & Variações</span>
                            <?php if ($hasSizeOption): ?>
                                <button type="button" onclick="openSizeGuideModal()" style="background: rgba(240, 208, 96, 0.12); border: 1px solid rgba(240, 208, 96, 0.4); color: #F0D060; font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 5px; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; text-transform: none;">
                                    <span>📏 Guia de Tamanhos</span>
                                </button>
                            <?php endif; ?>
                            <span id="active-variant-summary" style="color: #94a3b8; font-size: 11.5px; text-transform: none; font-weight: 600;"></span>
                        </div>

                        <?php foreach ($axes as $axisName => $options): ?>
                            <?php 
                            $isColorAxis = (bool)preg_match('/(?:cor|color)/i', $axisName);
                            $isVoltageAxis = (bool)preg_match('/(?:voltagem|tensão|tensao|voltage)/i', $axisName);
                            ?>
                            <div class="variant-axis-block" style="margin-bottom: 14px;">
                                <div style="font-size: 12px; color: #cbd5e1; font-weight: 600; margin-bottom: 8px; display: flex; align-items: center; gap: 6px;">
                                    <span><?= $isVoltageAxis ? '⚡ ' : '' ?><?= htmlspecialchars($axisName) ?>:</span>
                                    <span class="axis-selected-label" data-axis="<?= htmlspecialchars($axisName) ?>" style="color: #5cd67d; font-weight: 700;"></span>
                                </div>
                                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                    <?php 
                                    $colorHexMap = [
                                        'preto' => '#18181b', 'preta' => '#18181b', 'black' => '#18181b', 'grafite' => '#374151', 'chumbo' => '#334155', 'meia-noite' => '#0f172a', 'onix' => '#111827', 'ônix' => '#111827',
                                        'branco' => '#f8fafc', 'branca' => '#f8fafc', 'white' => '#f8fafc', 'neve' => '#ffffff',
                                        'prata' => '#cbd5e1', 'prateado' => '#cbd5e1', 'prateada' => '#cbd5e1', 'silver' => '#cbd5e1', 'inox' => '#94a3b8', 'titânio' => '#94a3b8', 'titanio' => '#94a3b8',
                                        'cinza' => '#64748b', 'gray' => '#64748b', 'grey' => '#64748b', 'espacial' => '#475569',
                                        'dourado' => '#f59e0b', 'dourada' => '#f59e0b', 'gold' => '#f59e0b', 'ouro' => '#eab308', 'amarelo' => '#facc15', 'amarela' => '#facc15',
                                        'rosa' => '#f472b6', 'pink' => '#ec4899', 'rose' => '#fb7185', 'ouro rosa' => '#e0a899', 'rose gold' => '#e0a899',
                                        'azul' => '#3b82f6', 'marinho' => '#1e3a8a', 'celeste' => '#38bdf8', 'blue' => '#3b82f6', 'navy' => '#1e3a8a',
                                        'verde' => '#22c55e', 'green' => '#22c55e', 'oliva' => '#65a30d', 'militar' => '#4d7c0f',
                                        'vermelho' => '#ef4444', 'vermelha' => '#ef4444', 'red' => '#ef4444', 'vinho' => '#881337', 'bordô' => '#881337',
                                        'roxo' => '#a855f7', 'roxa' => '#a855f7', 'purple' => '#a855f7', 'violeta' => '#7c3aed',
                                        'laranja' => '#f97316', 'orange' => '#f97316', 'marrom' => '#78350f', 'bege' => '#d6d3d1',
                                    ];
                                    ?>
                                    <?php foreach ($options as $optIdx => $optionValue): ?>
                                        <?php 
                                        $isInStock = $product->isOptionAvailable($axisName, $optionValue);
                                        $swatchColor = null;
                                        if ($isColorAxis) {
                                            $vLower = mb_strtolower((string)$optionValue, 'UTF-8');
                                            foreach ($colorHexMap as $ckey => $chex) {
                                                if (str_contains($vLower, $ckey)) {
                                                    $swatchColor = $chex;
                                                    break;
                                                }
                                            }
                                        }
                                        ?>
                                        <button type="button"
                                                class="btn-variant-chip <?= !$isInStock ? 'is-disabled' : '' ?>"
                                                data-axis="<?= htmlspecialchars($axisName) ?>"
                                                data-value="<?= htmlspecialchars($optionValue) ?>"
                                                data-in-stock="<?= $isInStock ? '1' : '0' ?>"
                                                <?= !$isInStock ? 'disabled title="Opção indisponível / esgotada neste modelo"' : '' ?>
                                                onclick="if(!this.disabled) selectVariantOption(this.getAttribute('data-axis'), this.getAttribute('data-value'))"
                                                style="<?= $isInStock
                                                    ? 'background: rgba(255,255,255,0.04); border: 1.5px solid rgba(255,255,255,0.14); color: #fff; padding: 7px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; transition: all 0.2s ease; display: inline-flex; align-items: center; gap: 6px;'
                                                    : 'background: rgba(255,255,255,0.01); border: 1.5px dashed rgba(255,255,255,0.1); color: #64748b; padding: 7px 14px; border-radius: 8px; font-size: 13px; font-weight: 500; cursor: not-allowed; opacity: 0.4; display: inline-flex; align-items: center; gap: 6px; text-decoration: line-through; pointer-events: none;' ?>">
                                            <?php if ($swatchColor): ?>
                                                <span style="width: 12px; height: 12px; border-radius: 50%; background: <?= $swatchColor ?>; display: inline-block; border: 1.5px solid rgba(255,255,255,0.5); box-shadow: 0 0 4px rgba(0,0,0,0.6); flex-shrink: 0;"></span>
                                            <?php elseif ($isVoltageAxis): ?>
                                                <span style="color: #38bdf8; font-size: 12px;">⚡</span>
                                            <?php endif; ?>
                                            <span><?= htmlspecialchars($optionValue) ?></span>
                                            <?php if (!$isInStock): ?>
                                                <span style="font-size: 9.5px; background: rgba(239,68,68,0.18); border: 1px solid rgba(239,68,68,0.3); color: #f87171; padding: 1px 5px; border-radius: 4px; text-decoration: none; font-weight: 700;">Esgotado</span>
                                            <?php endif; ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- Aviso Promocional / Observação de Compra -->
                <?php if ($purchaseNotice !== ''): ?>
                    <div class="product-purchase-notice-bar" style="background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.35); border-left: 4px solid #f59e0b; border-radius: 8px; padding: 10px 14px; margin-bottom: 16px; display: flex; align-items: center; gap: 10px; font-size: 12.5px; color: #fde047; font-weight: 600;">
                        <span style="font-size: 16px; flex-shrink: 0;">⚡</span>
                        <span>Aviso da Oferta: <strong><?= htmlspecialchars($purchaseNotice) ?></strong></span>
                    </div>
                <?php endif; ?>

                <!-- Seletor de Quantidade + CTA Comprar Agora + Adicionar ao Carrinho -->
                <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 10px;">
                    <div style="display: inline-flex; align-items: center; flex-shrink: 0; background: #0c0f12; border: 1px solid rgba(212,175,55,0.4); border-radius: 8px; overflow: hidden; height: 48px;">
                        <button type="button" onclick="changeProductQuantity(-1)" aria-label="Diminuir quantidade" style="width: 38px; height: 100%; background: rgba(255,255,255,0.04); border: none; color: #fff; font-size: 18px; font-weight: 700; cursor: pointer;">−</button>
                        <input type="number" id="product-qty-input" value="1" min="1" max="<?= $maxPurchaseLimit ?>" onchange="syncProductQuantity()" oninput="syncProductQuantity()" aria-label="Quantidade" style="width: 44px; height: 100%; background: transparent; border: none; color: #F0D060; text-align: center; font-size: 15px; font-weight: 800; font-family: monospace; outline: none;">
                        <button type="button" onclick="changeProductQuantity(1)" aria-label="Aumentar quantidade" style="width: 38px; height: 100%; background: rgba(255,255,255,0.04); border: none; color: #fff; font-size: 18px; font-weight: 700; cursor: pointer;">+</button>
                    </div>

                    <a id="btn-buy-now" href="<?= htmlspecialchars($checkoutUrl) ?>?qty=1" rel="nofollow" onclick="return handleBuyNowClick(event, this)" style="flex: 1; height: 48px; display: flex; align-items: center; justify-content: center; gap: 8px; box-sizing: border-box; background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); color: #0b0f17; text-decoration: none; padding: 0 20px; border-radius: 8px; font-size: 15px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; white-space: nowrap; box-shadow: 0 6px 20px rgba(212, 175, 55, 0.35); transition: transform 0.2s ease;">
                        <span>Comprar Agora</span>
                        <span>➔</span>
                    </a>
                </div>
                <div style="margin-bottom: 20px;">
                    <button type="button" id="btn-add-to-cart" onclick="handleAddToCartClick(this)" style="width: 100%; height: 44px; display: flex; align-items: center; justify-content: center; gap: 8px; box-sizing: border-box; background: rgba(212, 175, 55, 0.12); border: 1px solid rgba(212, 175, 55, 0.55); color: #F0D060; padding: 0 18px; border-radius: 8px; font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; white-space: nowrap; cursor: pointer; transition: background 0.2s ease;">
                        <span>🛒</span>
                        <span>Adicionar ao Carrinho</span>
                    </button>
                </div>
                <div id="cart-add-feedback" style="display: none; margin: -10px 0 16px; padding: 10px 14px; border-radius: 8px; font-size: 13px; font-weight: 600;"></div>
                <div id="buy-availability-feedback" style="display: none; margin: -10px 0 18px; padding: 10px 14px; border-radius: 8px; font-size: 13px; font-weight: 600;"></div>

                <!-- Simulador de Frete & Prazos por CEP -->
                <?php
                    $customDelivery = trim(strip_tags((string)($product->attributes['delivery_estimate'] ?? '')));
                    $originBadge = $isNational ? '🇧🇷 Brasil' : '🇨🇳 China';
                ?>
                <div class="product-shipping-calc-box" style="background: rgba(255, 255, 255, 0.03); border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 10px; padding: 16px; margin-bottom: 22px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; flex-wrap: wrap; gap: 6px;">
                        <span style="font-size: 13px; font-weight: 700; color: #fff; display: inline-flex; align-items: center; gap: 7px;">
                            <span>🚚</span> <span>Calcular Frete &amp; Prazo de Entrega</span>
                        </span>
                        <a href="https://buscacepinter.correios.com.br/app/endereco/index.php" target="_blank" rel="noopener noreferrer" style="font-size: 11px; color: #94a3b8; text-decoration: underline;" onmouseover="this.style.color='#F0D060'" onmouseout="this.style.color='#94a3b8'">Não sei meu CEP</a>
                    </div>

                    <!-- Prazo Estimado Sempre Visível (independente do cálculo de CEP) -->
                    <div class="product-delivery-estimate-banner" style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; background: <?= $isFreeShipping ? 'rgba(0,210,132,0.08)' : 'rgba(56,189,248,0.08)' ?>; border: 1px solid <?= $isFreeShipping ? 'rgba(0,210,132,0.32)' : 'rgba(56,189,248,0.32)' ?>; border-radius: 8px; padding: 9px 12px; margin-bottom: 12px; font-size: 12.5px; color: #e2e8f0;">
                        <span style="display: inline-flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                            <span>📅</span>
                            <?php if ($customDelivery !== ''): ?>
                                <span>Entrega estimada: <strong style="color: #fff;"><?= htmlspecialchars($customDelivery, ENT_QUOTES, 'UTF-8') ?></strong> <span style="color: #94a3b8; font-size: 11.5px;">(<?= $originBadge ?>)</span></span>
                            <?php elseif ($isNational): ?>
                                <span>Prazo estimado: <strong style="color: #fff;">3 a 7 dias úteis</strong> <span style="color: #94a3b8; font-size: 11.5px;">(Estoque 🇧🇷 Brasil)</span></span>
                            <?php else: ?>
                                <span>Prazo estimado: <strong style="color: #fff;">15 a 25 dias úteis</strong> <span style="color: #94a3b8; font-size: 11.5px;">(Envio Internacional 🇨🇳 China)</span></span>
                            <?php endif; ?>
                        </span>
                        <?php if ($isFreeShipping): ?>
                            <span style="font-size: 11.5px; font-weight: 800; color: #00d284; text-transform: uppercase;">Frete Grátis</span>
                        <?php else: ?>
                            <span style="font-size: 11.5px; font-weight: 800; color: #38bdf8;"><?= htmlspecialchars((string)$prodFmt($shippingFee), ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                    </div>

                    <div style="display: flex; gap: 8px; align-items: center;">
                        <div style="position: relative; flex: 1;">
                            <input type="text" id="shipping-cep-input" maxlength="9" placeholder="Digite seu CEP..." oninput="formatShippingCep(this)" onkeydown="if(event.key==='Enter'){event.preventDefault();calculateProductShipping();}" style="width: 100%; background: #0c0f12; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 9px 12px; color: #fff; font-size: 13px; font-family: monospace; outline: none; box-sizing: border-box;" aria-label="Digite seu CEP">
                        </div>
                        <button type="button" id="btn-calc-shipping" onclick="calculateProductShipping()" style="background: rgba(212, 175, 55, 0.15); border: 1px solid #D4AF37; color: #F0D060; padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; transition: all 0.2s; white-space: nowrap;">
                            Calcular
                        </button>
                    </div>

                    <!-- Resultado do Frete e Opções de Envio -->
                    <div id="shipping-result-box" style="display: none; margin-top: 14px; padding-top: 12px; border-top: 1px solid rgba(255,255,255,0.08);">
                        <div id="shipping-location-text" style="font-size: 12px; color: #38bdf8; margin-bottom: 10px; font-weight: 600;"></div>

                        <div style="display: flex; flex-direction: column; gap: 8px;">
                            <!-- Opção 1: Frete Padrão com Rastreio -->
                            <div style="display: flex; justify-content: space-between; align-items: center; background: <?= $isFreeShipping ? 'rgba(0,210,132,0.06)' : 'rgba(56,189,248,0.06)' ?>; border: 1px solid <?= $isFreeShipping ? 'rgba(0,210,132,0.3)' : 'rgba(56,189,248,0.3)' ?>; border-radius: 8px; padding: 10px 12px;">
                                <div>
                                    <div style="font-size: 12.5px; font-weight: 700; color: #fff; display: flex; align-items: center; gap: 6px;">
                                        <span>📦</span> <span>Frete Padrão com Rastreamento</span>
                                    </div>
                                    <div style="font-size: 11px; color: #94a3b8; margin-top: 2px;">
                                        <?php if ($customDelivery !== ''): ?>
                                            Entrega estimada: <strong style="color: #fff;"><?= htmlspecialchars($customDelivery, ENT_QUOTES, 'UTF-8') ?></strong> (Envio: <?= $originBadge ?>)
                                        <?php elseif ($isNational): ?>
                                            Prazo estimado de <strong>aproximadamente 7 dias úteis</strong> (Estoque Nacional 🇧🇷 Brasil)
                                        <?php else: ?>
                                            Prazo estimado de <strong>15 a 25 dias úteis</strong> (Envio Internacional 🇨🇳 China)
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div style="text-align: right; padding-left: 10px;">
                                    <?php if ($isFreeShipping): ?>
                                        <span style="font-size: 12.5px; font-weight: 800; color: #00d284; text-transform: uppercase;">GRÁTIS</span>
                                    <?php else: ?>
                                        <span style="font-size: 12.5px; font-weight: 800; color: #38bdf8;" data-price-brl="<?= htmlspecialchars((string)$shippingFee, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$prodFmt($shippingFee), ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php if ($isNational): ?>
                            <!-- Opção 2: Envio Expresso Prioritário (Disponível apenas para Estoque no Brasil) -->
                            <div style="display: flex; justify-content: space-between; align-items: center; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 10px 12px;">
                                <div>
                                    <div style="font-size: 12.5px; font-weight: 700; color: #fff; display: flex; align-items: center; gap: 6px;">
                                        <span>⚡</span> <span>Envio Expresso Prioritário (Sedex)</span>
                                        <span id="product-shipping-weight-badge" style="font-size: 11px; padding: 1px 6px; border-radius: 4px; background: rgba(69,243,255,0.12); color: #45f3ff; font-weight: 600;">
                                            <?= htmlspecialchars($productFormattedWeight) ?>
                                        </span>
                                    </div>
                                    <div style="font-size: 11px; color: #94a3b8; margin-top: 2px;">
                                        Despacho prioritário no mesmo dia (<strong>2 a 4 dias úteis</strong>)
                                    </div>
                                </div>
                                <div style="text-align: right; padding-left: 10px;">
                                    <span id="product-shipping-express-badge" style="font-size: 12.5px; font-weight: 800; color: #45f3ff;" data-price-brl="<?= htmlspecialchars((string)$productExpressPrice, ENT_QUOTES, 'UTF-8') ?>" data-price-prefix="+ ">+ <?= htmlspecialchars((string)$prodFmt($productExpressPrice), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Trust Badges -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; font-size: 12px; color: #94a3b8;">
                    <div style="background: rgba(255,255,255,0.02); padding: 10px 14px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.06); display: flex; align-items: center; gap: 8px;">
                        <span>🚚</span> <span>Envio Internacional com Rastreio</span>
                    </div>
                    <div style="background: rgba(255,255,255,0.02); padding: 10px 14px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.06); display: flex; align-items: center; gap: 8px;">
                        <span>🛡️</span> <span>Garantia de Satisfação ou Reembolso</span>
                    </div>
                    <div style="background: rgba(255,255,255,0.02); padding: 10px 14px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.06); display: flex; align-items: center; gap: 8px;">
                        <span>🔒</span> <span>Pagamento 100% Criptografado</span>
                    </div>
                    <div style="background: rgba(255,255,255,0.02); padding: 10px 14px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.06); display: flex; align-items: center; gap: 8px;">
                        <span>💬</span> <span>Suporte em Português</span>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <?php
    $realReviewsArr = is_array($product->attributes['reviews'] ?? null) ? $product->attributes['reviews'] : [];
    $reviewsCountVal = count($realReviewsArr);
    $ratingScore = (float)($product->rating > 0 ? $product->rating : 0.0);
    ?>

    <!-- 🧭 BARRA DE GUIAS & ABAS NAVEGÁVEIS OFICIAL ESTILO ALIEXPRESS -->
    <nav class="ae-nav-tabs-bar" id="productNavTabs">
        <div class="ae-nav-tabs-inner">
            <a href="#nav-specification" class="ae-nav-tab active" data-ae-tab="nav-specification">
                <span class="ae-tab-icon">📋</span>
                <span>Detalhes</span>
            </a>
            <a href="#nav-description" class="ae-nav-tab" data-ae-tab="nav-description">
                <span class="ae-tab-icon">📝</span>
                <span>Informações gerais</span>
            </a>
            <a href="#nav-review" class="ae-nav-tab" data-ae-tab="nav-review">
                <span class="ae-tab-icon">⭐</span>
                <span>Avaliações</span>
                <span class="ae-nav-badge"><?= number_format($reviewsCountVal, 0, ',', '.') ?></span>
            </a>
            <a href="#nav-store" class="ae-nav-tab" data-ae-tab="nav-store">
                <span class="ae-tab-icon">🏬</span>
                <span>Loja</span>
            </a>
            <a href="#nav-moretolove" class="ae-nav-tab" data-ae-tab="nav-moretolove">
                <span class="ae-tab-icon">🔥</span>
                <span>Você também vai gostar</span>
            </a>
        </div>
    </nav>

    <!-- ========================================================
         GUIA 1: DETALHES & ESPECIFICAÇÕES TÉCNICAS (#nav-specification)
         ======================================================== -->
    <div id="nav-specification" class="ae-nav-anchor-section">
        <!-- Ficha Técnica / Especificações Detalhadas -->
        <?php 
        $rawTechSpecs = $product->attributes['especificacoes'] ?? ($product->attributes['ficha_tecnica'] ?? []);
        $techSpecs = is_array($rawTechSpecs)
            ? \DomainSystem\Plugins\domain_drop\Services\ProductSpecSanitizer::sanitizeAttributeList($rawTechSpecs)
            : [];
        ?>
        <?php if (!empty($techSpecs)): ?>
            <div style="background: #171d22; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 28px; margin-bottom: 30px;">
                <h2 style="font-size: 20px; font-weight: 700; color: #fff; margin: 0 0 16px 0; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 12px; display: flex; align-items: center; gap: 8px;">
                    <span>📋</span> Ficha Técnica &amp; Especificações
                </h2>
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 12px;">
                    <?php foreach ($techSpecs as $specKey => $specVal): ?>
                        <div style="background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 10px 14px; display: flex; flex-direction: column; gap: 3px;">
                            <span style="font-size: 11px; color: #94a3b8; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">
                                <?= htmlspecialchars((string)$specKey) ?>
                            </span>
                            <span style="font-size: 13.5px; color: #fff; font-weight: 600;">
                                <?= htmlspecialchars((string)$specVal) ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Especificações Técnicas & Detalhes Adicionais (Renderizado em Markdown Seguro com Abas Interativas) -->
        <?php
        $additionalMarkdown = (string)($product->attributes['additional_markdown'] ?? ($product->attributes['specifications_markdown'] ?? ''));
        if ($additionalMarkdown !== ''):
            $mdRenderer = new \DomainSystem\Plugins\domain_drop\Services\MarkdownRendererService();
            $renderedMarkdown = $mdRenderer->render($additionalMarkdown);
        ?>
            <div class="product-specifications-markdown-box" style="background: #171d22; border: 1.5px solid rgba(212, 175, 55, 0.35); border-radius: 12px; padding: 28px; margin-bottom: 40px; box-shadow: 0 10px 30px rgba(0,0,0,0.5);">
                <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 14px; margin-bottom: 20px; flex-wrap: wrap; gap: 10px;">
                    <h2 style="font-size: 20px; font-weight: 700; color: #fff; margin: 0; display: flex; align-items: center; gap: 8px;">
                        <span>📋</span> <span>Especificações Técnicas &amp; Detalhes</span>
                    </h2>
                    <span style="background: rgba(212, 175, 55, 0.12); border: 1px solid rgba(212, 175, 55, 0.35); color: #F0D060; font-size: 11px; font-weight: 700; padding: 3px 10px; border-radius: 12px; text-transform: uppercase; letter-spacing: 0.5px;">
                        Catálogo Oficial RachidD
                    </span>
                </div>
                <div class="ds-markdown-rendered-body" style="font-size: 14.5px; line-height: 1.8; color: #cbd5e1;">
                    <?= $renderedMarkdown ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- ========================================================
         GUIA 2: INFORMAÇÕES GERAIS (#nav-description)
         ======================================================== -->
    <div id="nav-description" class="ae-nav-anchor-section">
        <!-- Full Description & Persuasive Copy -->
        <div style="background: #171d22; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 28px; margin-bottom: 30px;">
            <h2 style="font-size: 20px; font-weight: 700; color: #fff; margin: 0 0 20px 0; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 12px; display: flex; align-items: center; gap: 8px;">
                <span>📝</span> Informações Gerais &amp; Descrição
            </h2>
            <div style="font-size: 15px; line-height: 1.8; color: #cbd5e1;">
                <?php
                $rawStoredDesc = trim((string)$product->description);
                $storedHasBlockHtml = preg_match('/<(?:p|div|ul|ol|li|h[1-6]|br|video)\b/i', $rawStoredDesc) === 1;
                if (!$storedHasBlockHtml && $rawStoredDesc !== '' && class_exists(\DomainSystem\Plugins\domain_drop\Services\MarkdownRendererService::class)) {
                    echo (new \DomainSystem\Plugins\domain_drop\Services\MarkdownRendererService())->render($rawStoredDesc);
                } else {
                    $rawProductDesc = method_exists($product, 'getEnrichedDescription') ? (string)$product->getEnrichedDescription() : $rawStoredDesc;
                    $safeProductDesc = strip_tags($rawProductDesc, '<p><br><ul><ol><li><strong><b><em><i><h3><h4><h5><h6><span><div><video><source>');
                    $safeProductDesc = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $safeProductDesc) ?? '';
                    $safeProductDesc = preg_replace('/(?:javascript|vbscript|data):/i', '', $safeProductDesc) ?? '';
                    echo $safeProductDesc;
                }
                ?>
            </div>
        </div>

        <!-- 📸 VISUAL BOOK OFICIAL DO PRODUTO (Lookbook de Ângulos & Detalhes) -->
        <div class="domain-drop-visual-book-box" style="background: #171d22; border: 1px solid rgba(255,255,255,0.08); border-radius: 14px; padding: 24px; margin-bottom: 30px; box-shadow: 0 12px 30px rgba(0,0,0,0.3);">
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; margin-bottom: 22px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 16px;">
                <div>
                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
                        <span style="font-size: 20px;">📸</span>
                        <h2 style="font-size: 20px; font-weight: 700; color: #fff; margin: 0;">
                            Visual Book &amp; Galeria de Detalhes
                        </h2>
                    </div>
                    <p style="font-size: 13px; color: #94a3b8; margin: 0;">
                        Fotos oficiais em alta resolução do fabricante internacional. Toque em qualquer ângulo para inspecionar em tela cheia.
                    </p>
                </div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span style="background: rgba(212, 175, 55, 0.12); color: #F0D060; border: 1px solid rgba(212, 175, 55, 0.3); padding: 5px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; display: inline-flex; align-items: center; gap: 6px;">
                        <span>✨</span> <?= count($allImages) ?> <?= count($allImages) === 1 ? 'Foto Full HD' : 'Fotos em Full HD' ?>
                    </span>
                </div>
            </div>

            <div class="visual-book-flex">
                <?php foreach ($allImages as $idx => $imgUrl): ?>
                    <div class="visual-book-card" onclick="openVisualBookLightbox(<?= $idx ?>)">
                        <img src="<?= htmlspecialchars($imgUrl) ?>" alt="Ângulo <?= $idx + 1 ?> - <?= htmlspecialchars($product->title) ?>" loading="lazy">
                        <div class="vb-card-overlay">
                            <span class="vb-card-badge">
                                🔍 Ampliar Ângulo #<?= $idx + 1 ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Dedicated Product Demonstration Video (HTML5) -->
        <?php
        $productVideoUrl = !empty($product->attributes['video_url']) ? (string)$product->attributes['video_url'] : '';
        if ($productVideoUrl === '' && !empty($product->description) && preg_match('/<source\s+src="([^"]+\.mp4[^"]*)"/i', $product->description, $mVidP)) {
            $productVideoUrl = $mVidP[1];
        }
        ?>
        <?php if (!empty($productVideoUrl)): ?>
            <div style="background: #171d22; border: 1px solid rgba(168, 85, 247, 0.35); border-radius: 12px; padding: 24px; margin-bottom: 30px; box-shadow: 0 4px 20px rgba(0,0,0,0.35);">
                <h3 style="margin: 0 0 16px 0; font-size: 18px; font-weight: 700; color: #fff; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-play-circle" style="color: #a855f7;"></i> Vídeo Demonstrativo do Produto
                </h3>
                <div style="max-width: 680px; margin: 0 auto; border-radius: 8px; overflow: hidden; background: #000; box-shadow: 0 8px 24px rgba(0,0,0,0.6);">
                    <video controls playsinline preload="metadata" style="width: 100%; height: auto; max-height: 440px; display: block;" poster="<?= htmlspecialchars($product->mainImageUrl ?? '') ?>">
                        <source src="<?= htmlspecialchars($productVideoUrl) ?>" type="video/mp4">
                        Seu navegador não suporta reprodução de vídeo.
                    </video>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- ========================================================
         GUIA 3: AVALIAÇÕES (#nav-review) — 100% REAIS (ZERO PLACEHOLDERS)
         ======================================================== -->
    <?php
        $realReviewsRaw = is_array($product->attributes['reviews'] ?? null) ? $product->attributes['reviews'] : [];
        $realReviews = [];
        $starBuckets = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $starSum = 0;
        foreach ($realReviewsRaw as $rv) {
            if (!is_array($rv)) continue;
            $rvAuthor = trim(strip_tags((string)($rv['author'] ?? '')));
            $rvComment = trim(strip_tags((string)($rv['comment'] ?? '')));
            if ($rvAuthor === '' || $rvComment === '') continue;
            $rvStars = max(1, min(5, (int)($rv['rating'] ?? 5)));
            $starBuckets[$rvStars]++;
            $starSum += $rvStars;
            $realReviews[] = [
                'author'            => $rvAuthor,
                'rating'            => $rvStars,
                'comment'           => $rvComment,
                'verified_purchase' => !empty($rv['verified_purchase']),
                'country'           => trim(strip_tags((string)($rv['country'] ?? 'Brasil'))) ?: 'Brasil',
                'created_at'        => (string)($rv['created_at'] ?? ''),
            ];
        }
        $realReviewCount = count($realReviews);
        $displayAvg = $realReviewCount > 0 ? round($starSum / $realReviewCount, 1) : $ratingScore;
        $reviewCsrf = isset($csrfToken) ? (string)$csrfToken : '';
        $reviewActionUrl = $baseUrl . '/produto/' . rawurlencode((string)$product->slug) . '/avaliar';
    ?>
    <div id="nav-review" class="ae-nav-anchor-section">
        <div style="background: #171d22; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 28px; margin-bottom: 30px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 22px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 16px; flex-wrap: wrap; gap: 14px;">
                <div>
                    <h2 style="font-size: 20px; font-weight: 700; color: #fff; margin: 0 0 4px 0; display: flex; align-items: center; gap: 8px;">
                        <span>⭐</span> Avaliações dos Clientes
                    </h2>
                    <p style="margin: 0; font-size: 13px; color: #94a3b8;">
                        Comentários reais enviados por clientes da nossa loja.
                    </p>
                </div>
                <span style="background: rgba(250,204,21,0.12); color: #facc15; border: 1px solid rgba(250,204,21,0.3); padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; display: inline-flex; align-items: center; gap: 6px;">
                    <?php if ($displayAvg > 0): ?>
                        <span>★ <?= number_format($displayAvg, 1) ?></span> • <?= $realReviewCount ?> <?= $realReviewCount === 1 ? 'avaliação' : 'avaliações' ?>
                    <?php else: ?>
                        <span>Sem avaliações ainda</span>
                    <?php endif; ?>
                </span>
            </div>

            <!-- Resumo com Barras Reais de Estrelas -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 24px; align-items: center; background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.06); border-radius: 10px; padding: 20px; margin-bottom: 24px;">
                <div style="text-align: center;">
                    <div style="font-size: 42px; font-weight: 900; color: #F0D060; line-height: 1;"><?= $displayAvg > 0 ? number_format($displayAvg, 1) : '—' ?></div>
                    <div style="color: #facc15; font-size: 18px; margin: 6px 0; letter-spacing: 2px;"><?= $displayAvg > 0 ? str_repeat('★', max(1, min(5, (int)round($displayAvg)))) : '☆☆☆☆☆' ?></div>
                    <div style="font-size: 12px; color: #94a3b8;">
                        <?php if ($realReviewCount > 0): ?>
                            Baseado em <?= $realReviewCount ?> <?= $realReviewCount === 1 ? 'avaliação real' : 'avaliações reais' ?>
                        <?php elseif ($displayAvg > 0): ?>
                            Nota de catálogo (seja o primeiro a comentar abaixo)
                        <?php else: ?>
                            Seja o primeiro a avaliar este produto abaixo
                        <?php endif; ?>
                    </div>
                </div>
                <div style="display: flex; flex-direction: column; gap: 6px;">
                    <?php foreach ([5, 4, 3, 2, 1] as $starRow):
                        $pct = $realReviewCount > 0 ? (int)round(($starBuckets[$starRow] / $realReviewCount) * 100) : 0;
                    ?>
                        <div style="display: flex; align-items: center; gap: 8px; font-size: 12px; color: #cbd5e1;">
                            <span style="width: 25px;"><?= $starRow ?>★</span>
                            <div style="flex: 1; background: rgba(255,255,255,0.08); height: 7px; border-radius: 4px; overflow: hidden;">
                                <div style="background: #facc15; width: <?= $pct ?>%; height: 100%;"></div>
                            </div>
                            <span style="width: 32px; text-align: right; color: #94a3b8;"><?= $pct ?>%</span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Lista de Avaliações Reais -->
            <div id="ddReviewsList" style="display: flex; flex-direction: column; gap: 14px; margin-bottom: 24px;">
                <?php if (empty($realReviews)): ?>
                    <div id="ddReviewsEmpty" style="background: rgba(255,255,255,0.02); border: 1px dashed rgba(255,255,255,0.12); border-radius: 8px; padding: 20px; text-align: center; color: #94a3b8; font-size: 13.5px;">
                        Ainda não há comentários escritos para este produto na nossa loja. Seja o primeiro a compartilhar sua opinião abaixo!
                    </div>
                <?php else: ?>
                    <?php foreach ($realReviews as $rv): ?>
                        <div style="background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 16px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 6px;">
                                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                    <span style="font-weight: 700; color: #fff; font-size: 13.5px;"><?= htmlspecialchars($rv['author'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php if (!empty($rv['verified_purchase'])): ?>
                                        <span style="font-size: 11px; color: #34d399; background: rgba(16,185,129,0.12); border: 1px solid rgba(16,185,129,0.3); padding: 1px 7px; border-radius: 10px;">✓ Compra Verificada</span>
                                    <?php endif; ?>
                                    <span style="font-size: 11px; color: #94a3b8;">🌎 <?= htmlspecialchars($rv['country'], ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <span style="color: #facc15; font-size: 13px;"><?= str_repeat('★', (int)$rv['rating']) . str_repeat('☆', 5 - (int)$rv['rating']) ?></span>
                            </div>
                            <p style="margin: 0; font-size: 13px; color: #cbd5e1; line-height: 1.5;">
                                <?= nl2br(htmlspecialchars($rv['comment'], ENT_QUOTES, 'UTF-8')) ?>
                            </p>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Formulário para Deixar Avaliação Real -->
            <form id="ddReviewForm" method="POST" action="<?= htmlspecialchars($reviewActionUrl, ENT_QUOTES, 'UTF-8') ?>" onsubmit="submitProductReview(event)" style="background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 20px;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($reviewCsrf, ENT_QUOTES, 'UTF-8') ?>">
                <h3 style="margin: 0 0 12px 0; font-size: 15px; font-weight: 700; color: #fff;">✍️ Deixe sua avaliação sobre este produto</h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-bottom: 12px;">
                    <div>
                        <label style="display: block; font-size: 12px; color: #94a3b8; margin-bottom: 4px;">Seu nome</label>
                        <input type="text" name="author" id="ddReviewAuthor" required minlength="2" maxlength="80" placeholder="Ex.: João Silva" style="width: 100%; box-sizing: border-box; background: #111827; border: 1px solid rgba(255,255,255,0.14); color: #fff; padding: 9px 12px; border-radius: 6px; font-size: 13px;">
                    </div>
                    <div>
                        <label style="display: block; font-size: 12px; color: #94a3b8; margin-bottom: 4px;">Sua nota</label>
                        <select name="rating" id="ddReviewRating" style="width: 100%; box-sizing: border-box; background: #111827; border: 1px solid rgba(255,255,255,0.14); color: #facc15; padding: 9px 12px; border-radius: 6px; font-size: 13px; font-weight: 700;">
                            <option value="5">★★★★★ (5 — Excelente)</option>
                            <option value="4">★★★★☆ (4 — Muito bom)</option>
                            <option value="3">★★★☆☆ (3 — Bom)</option>
                            <option value="2">★★☆☆☆ (2 — Regular)</option>
                            <option value="1">★☆☆☆☆ (1 — Ruim)</option>
                        </select>
                    </div>
                </div>
                <div style="margin-bottom: 12px;">
                    <label style="display: block; font-size: 12px; color: #94a3b8; margin-bottom: 4px;">Seu comentário</label>
                    <textarea name="comment" id="ddReviewComment" rows="3" required minlength="5" maxlength="1000" placeholder="Conte como foi sua experiência com o produto..." style="width: 100%; box-sizing: border-box; background: #111827; border: 1px solid rgba(255,255,255,0.14); color: #fff; padding: 9px 12px; border-radius: 6px; font-size: 13px; resize: vertical;"></textarea>
                </div>
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                    <span id="ddReviewFeedback" style="font-size: 12.5px; color: #94a3b8;"></span>
                    <button type="submit" id="ddReviewSubmitBtn" style="background: linear-gradient(135deg, #facc15, #eab308); color: #0a0e17; border: none; padding: 9px 20px; border-radius: 7px; font-size: 13px; font-weight: 800; cursor: pointer;">
                        Publicar Avaliação
                    </button>
                </div>
            </form>
            <script>
            function submitProductReview(e) {
                e.preventDefault();
                var form = document.getElementById('ddReviewForm');
                var btn = document.getElementById('ddReviewSubmitBtn');
                var fb = document.getElementById('ddReviewFeedback');
                if (!form) return;
                btn.disabled = true;
                btn.textContent = 'Publicando...';
                fb.textContent = '';

                fetch(form.action, {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: new FormData(form)
                })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    btn.disabled = false;
                    btn.textContent = 'Publicar Avaliação';
                    if (data && data.success && data.review) {
                        fb.style.color = '#34d399';
                        fb.textContent = data.message || 'Avaliação publicada!';
                        var emptyEl = document.getElementById('ddReviewsEmpty');
                        if (emptyEl) emptyEl.remove();
                        var list = document.getElementById('ddReviewsList');
                        if (list) {
                            var esc = function(s) { var d = document.createElement('div'); d.textContent = String(s || ''); return d.innerHTML; };
                            var rv = data.review;
                            var st = '★'.repeat(rv.rating || 5) + '☆'.repeat(5 - (rv.rating || 5));
                            var badge = rv.verified_purchase ? '<span style="font-size:11px;color:#34d399;background:rgba(16,185,129,0.12);border:1px solid rgba(16,185,129,0.3);padding:1px 7px;border-radius:10px;">✓ Compra Verificada</span>' : '';
                            var card = document.createElement('div');
                            card.style.cssText = 'background:rgba(255,255,255,0.03);border:1px solid rgba(250,204,21,0.3);border-radius:8px;padding:16px;';
                            card.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;flex-wrap:wrap;gap:6px;"><div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;"><span style="font-weight:700;color:#fff;font-size:13.5px;">' + esc(rv.author) + '</span>' + badge + '<span style="font-size:11px;color:#94a3b8;">🌎 ' + esc(rv.country || 'Brasil') + '</span></div><span style="color:#facc15;font-size:13px;">' + st + '</span></div><p style="margin:0;font-size:13px;color:#cbd5e1;line-height:1.5;">' + esc(rv.comment) + '</p>';
                            list.insertBefore(card, list.firstChild);
                        }
                        form.reset();
                    } else {
                        fb.style.color = '#f87171';
                        fb.textContent = (data && data.message) || 'Não foi possível publicar sua avaliação.';
                    }
                })
                .catch(function() {
                    btn.disabled = false;
                    btn.textContent = 'Publicar Avaliação';
                    fb.style.color = '#f87171';
                    fb.textContent = 'Erro de conexão ao enviar avaliação.';
                });
            }
            </script>
        </div>
    </div>

    <!-- ========================================================
         GUIA 4: LOJA & ENVIO (#nav-store)
         ======================================================== -->
    <div id="nav-store" class="ae-nav-anchor-section">
        <div style="background: #171d22; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 28px; margin-bottom: 30px;">
            <h2 style="font-size: 20px; font-weight: 700; color: #fff; margin: 0 0 16px 0; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 12px; display: flex; align-items: center; gap: 8px;">
                <span>🏬</span> Informações da Loja &amp; Entreposto Oficial
            </h2>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px;">
                <div style="background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.06); border-radius: 10px; padding: 16px;">
                    <div style="font-size: 11px; color: #94a3b8; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px; margin-bottom: 4px;">Vendedor Parceiro Oficial</div>
                    <div style="font-size: 16px; font-weight: 700; color: #fff; margin-bottom: 4px;">
                        <?= htmlspecialchars((string)($sellerInfo['store_name'] ?? 'Loja Parceira Oficial'), ENT_QUOTES, 'UTF-8') ?>
                    </div>
                    <div style="font-size: 12px; color: #a78bfa; font-weight: 600;">
                        Código: <?= htmlspecialchars((string)($sellerInfo['seller_id'] ?? 'VND-PARCEIRO')) ?>
                    </div>
                </div>

                <div style="background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.06); border-radius: 10px; padding: 16px;">
                    <div style="font-size: 11px; color: #94a3b8; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px; margin-bottom: 4px;">Procedência &amp; Entreposto</div>
                    <div style="font-size: 14.5px; font-weight: 700; color: #34d399; margin-bottom: 4px;">
                        <?= $isNational ? '🇧🇷 Brasil — Entreposto Nacional (aprox. 7 dias úteis)' : '🇨🇳 China — Envio Internacional Oficial Rastreado' ?>
                    </div>
                    <div style="font-size: 12px; color: #94a3b8;">
                        <?php $storeDelivery = trim(strip_tags((string)($product->attributes['delivery_estimate'] ?? ''))); ?>
                        <?= $storeDelivery !== '' ? ('Entrega prevista: <strong style="color:#fff;">' . htmlspecialchars($storeDelivery, ENT_QUOTES, 'UTF-8') . '</strong> • ') : '' ?>Rastreamento em tempo real sincronizado com Correios Brasil.
                    </div>
                </div>

                <div style="background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.06); border-radius: 10px; padding: 16px;">
                    <div style="font-size: 11px; color: #94a3b8; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px; margin-bottom: 4px;">Garantia &amp; Devolução</div>
                    <div style="font-size: 14.5px; font-weight: 700; color: #F0D060; margin-bottom: 4px;">
                        🛡️ 90 Dias de Garantia Oficial
                    </div>
                    <div style="font-size: 12px; color: #94a3b8;">
                        Satisfação garantida ou seu dinheiro de volta em até 7 dias úteis (CDC).
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================
         GUIA 5: VOCÊ TAMBÉM VAI GOSTAR (#nav-moretolove)
         ======================================================== -->
    <div id="nav-moretolove" class="ae-nav-anchor-section">
        <?php if (!empty($similarOffers) && is_array($similarOffers)): ?>
            <div class="other-sellers-container" style="background: #171d22; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 28px; margin-bottom: 40px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 14px;">
                    <div>
                        <h2 style="font-size: 20px; font-weight: 700; color: #fff; margin: 0 0 4px 0; display: flex; align-items: center; gap: 8px;">
                            <span>🔥</span> Você Também Vai Gostar &amp; Ofertas Similares
                        </h2>
                        <p style="margin: 0; font-size: 13px; color: #94a3b8;">
                            Compare opções semelhantes de fornecedores parceiros com preços acessíveis e excelente reputação.
                        </p>
                    </div>
                    <span style="background: rgba(34,197,94,0.15); color: #4ade80; border: 1px solid rgba(34,197,94,0.3); padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600;">
                        <?= count($similarOffers) ?> opções disponíveis
                    </span>
                </div>

                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <?php foreach ($similarOffers as $offer): ?>
                        <?php
                        $offerSeller = $offer->getSellerInfo();
                        $isCheaper = $offer->salePriceBrl < $product->salePriceBrl;
                        $diffAmount = abs($product->salePriceBrl - $offer->salePriceBrl);
                        $offerImg = $offer->mainImageUrl ?: ($offer->images[0] ?? '');
                        $offerUrl = $baseUrl . '/produto/' . htmlspecialchars($offer->slug);
                        $offerCheckoutUrl = $baseUrl . '/checkout/produto/' . (int)$offer->id;
                        $sellerDisplayName = !empty($offerSeller['store_name']) ? $offerSeller['store_name'] : ($offerSeller['name'] ?? 'Fornecedor Parceiro Oficial');
                        ?>
                        <div style="display: flex; align-items: center; justify-content: space-between; background: #0e1317; border: 1px solid <?= $isCheaper ? 'rgba(34,197,94,0.3)' : 'rgba(255,255,255,0.06)' ?>; border-radius: 10px; padding: 14px 18px; gap: 16px; flex-wrap: wrap; transition: transform 0.2s ease, border-color 0.2s ease;">
                            <!-- Thumbnail & Title -->
                            <div style="display: flex; align-items: center; gap: 14px; flex: 1; min-width: 250px;">
                                <div style="width: 56px; height: 56px; border-radius: 8px; overflow: hidden; background: #1a2228; flex-shrink: 0; border: 1px solid rgba(255,255,255,0.1);">
                                    <img src="<?= htmlspecialchars($offerImg) ?>" alt="<?= htmlspecialchars($offer->title) ?>" style="width: 100%; height: 100%; object-fit: cover;">
                                </div>
                                <div>
                                    <a href="<?= $offerUrl ?>" style="color: #f1f5f9; text-decoration: none; font-size: 14px; font-weight: 600; display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden;">
                                        <?= htmlspecialchars($offer->title) ?>
                                    </a>
                                    <div style="display: flex; align-items: center; gap: 10px; margin-top: 4px; font-size: 12px; color: #94a3b8; flex-wrap: wrap;">
                                        <span>Vendedor: <strong style="color: #cbd5e1;"><?= htmlspecialchars((string)$sellerDisplayName) ?></strong></span>
                                        <span>•</span>
                                        <span style="color: #F0D060;">★ <?= number_format($offer->rating, 1) ?></span>
                                        <span>•</span>
                                        <span><?= number_format($offer->ordersCount, 0, ',', '.') ?> vendas</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Price & Badge -->
                            <div style="text-align: right; min-width: 140px;">
                                <div style="font-size: 18px; font-weight: 800; color: <?= $isCheaper ? '#4ade80' : '#fff' ?>;" data-price-brl="<?= htmlspecialchars((string)$offer->salePriceBrl, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars((string)$prodFmt($offer->salePriceBrl), ENT_QUOTES, 'UTF-8') ?>
                                </div>
                                <?php if ($isCheaper): ?>
                                    <div style="font-size: 11px; color: #4ade80; font-weight: 700; margin-top: 2px;" data-price-brl="<?= htmlspecialchars((string)$diffAmount, ENT_QUOTES, 'UTF-8') ?>" data-price-prefix="Economize ">
                                        Economize <?= htmlspecialchars((string)$prodFmt($diffAmount), ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                <?php else: ?>
                                    <div style="font-size: 11px; color: #94a3b8;">
                                        Envio Oficial Rastreado
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- CTA Actions -->
                            <div style="display: flex; gap: 8px; align-items: center;">
                                <a href="<?= $offerUrl ?>" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #cbd5e1; padding: 8px 14px; border-radius: 6px; font-size: 12px; font-weight: 600; text-decoration: none; white-space: nowrap;">
                                    Ver Oferta
                                </a>
                                <a href="<?= $offerCheckoutUrl ?>" rel="nofollow" style="background: <?= $isCheaper ? 'linear-gradient(135deg, #10b981 0%, #059669 100%)' : 'linear-gradient(135deg, #ff4747 0%, #e03232 100%)' ?>; color: #fff; padding: 8px 16px; border-radius: 6px; font-size: 12px; font-weight: 700; text-decoration: none; white-space: nowrap; box-shadow: 0 2px 8px rgba(0,0,0,0.3);">
                                    Comprar
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

</div>

<!-- Modal Tabela de Medidas & Guia de Tamanhos (Princípio da Razoabilidade na Compra) -->
<div id="sizeGuideModal" style="display: none; position: fixed; inset: 0; z-index: 999999; background: rgba(0, 0, 0, 0.85); backdrop-filter: blur(6px); align-items: center; justify-content: center; padding: 16px;">
    <div style="background: #111722; border: 1px solid rgba(240, 208, 96, 0.4); border-radius: 14px; max-width: 640px; width: 100%; max-height: 88vh; overflow-y: auto; padding: 24px; box-shadow: 0 20px 50px rgba(0,0,0,0.85); position: relative;">
        <button type="button" onclick="closeSizeGuideModal()" aria-label="Fechar" style="position: absolute; top: 16px; right: 16px; background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.15); color: #fff; width: 34px; height: 34px; border-radius: 50%; font-size: 18px; cursor: pointer; display: flex; align-items: center; justify-content: center;">✕</button>

        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 16px;">
            <span style="font-size: 26px;">📏</span>
            <div>
                <h3 style="margin: 0; font-size: 18px; font-weight: 700; color: #FFE082;">Tabela de Medidas & Guia de Tamanhos</h3>
                <span style="font-size: 12px; color: #94a3b8;">Consulte as medidas de referência para escolher com total precisão</span>
            </div>
        </div>

        <!-- Tabela Roupas & Vestuário Padrão Brasil -->
        <div style="margin-bottom: 20px;">
            <div style="font-size: 13px; font-weight: 700; color: #cbd5e1; margin-bottom: 8px;">👗 Roupas & Vestuário (Medidas Corporais em cm):</div>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 12px; text-align: center;">
                    <thead>
                        <tr style="background: rgba(240, 208, 96, 0.15); color: #FFE082; font-weight: 700;">
                            <th style="padding: 10px 8px; border: 1px solid rgba(255,255,255,0.1);">Tamanho</th>
                            <th style="padding: 10px 8px; border: 1px solid rgba(255,255,255,0.1);">Busto (cm)</th>
                            <th style="padding: 10px 8px; border: 1px solid rgba(255,255,255,0.1);">Cintura (cm)</th>
                            <th style="padding: 10px 8px; border: 1px solid rgba(255,255,255,0.1);">Quadril (cm)</th>
                        </tr>
                    </thead>
                    <tbody style="color: #cbd5e1;">
                        <tr>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08); font-weight: 700; color: #fff;">Pequeno (P)</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">84 - 88</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">66 - 70</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">92 - 96</td>
                        </tr>
                        <tr style="background: rgba(255,255,255,0.02);">
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08); font-weight: 700; color: #fff;">Médio (M)</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">88 - 92</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">70 - 74</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">96 - 100</td>
                        </tr>
                        <tr>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08); font-weight: 700; color: #fff;">Grande (G)</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">92 - 96</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">74 - 78</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">100 - 104</td>
                        </tr>
                        <tr style="background: rgba(255,255,255,0.02);">
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08); font-weight: 700; color: #fff;">Extra Grande (GG)</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">96 - 102</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">78 - 84</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">104 - 110</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tabela Lingeries, Sutiãs & Moda Íntima -->
        <div style="margin-bottom: 20px;">
            <div style="font-size: 13px; font-weight: 700; color: #cbd5e1; margin-bottom: 8px;">👙 Lingeries, Sutiãs &amp; Moda Íntima (Tórax e Busto em cm):</div>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 12px; text-align: center;">
                    <thead>
                        <tr style="background: rgba(236, 72, 153, 0.15); color: #f472b6; font-weight: 700;">
                            <th style="padding: 10px 8px; border: 1px solid rgba(255,255,255,0.1);">Tamanho</th>
                            <th style="padding: 10px 8px; border: 1px solid rgba(255,255,255,0.1);">Manequim</th>
                            <th style="padding: 10px 8px; border: 1px solid rgba(255,255,255,0.1);">Busto (cm)</th>
                            <th style="padding: 10px 8px; border: 1px solid rgba(255,255,255,0.1);">Abaixo do Busto (cm)</th>
                        </tr>
                    </thead>
                    <tbody style="color: #cbd5e1;">
                        <tr>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08); font-weight: 700; color: #fff;">P</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">38 - 40</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">80 - 86</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">68 - 72</td>
                        </tr>
                        <tr style="background: rgba(255,255,255,0.02);">
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08); font-weight: 700; color: #fff;">M</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">42</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">87 - 92</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">73 - 77</td>
                        </tr>
                        <tr>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08); font-weight: 700; color: #fff;">G</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">44</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">93 - 98</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">78 - 82</td>
                        </tr>
                        <tr style="background: rgba(255,255,255,0.02);">
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08); font-weight: 700; color: #fff;">GG</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">46</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">99 - 105</td>
                            <td style="padding: 9px 8px; border: 1px solid rgba(255,255,255,0.08);">83 - 87</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tabela Calçados & Tênis -->
        <div style="margin-bottom: 16px;">
            <div style="font-size: 13px; font-weight: 700; color: #cbd5e1; margin-bottom: 8px;">👟 Calçados & Tênis (Padrão Brasil BR):</div>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 12px; text-align: center;">
                    <thead>
                        <tr style="background: rgba(59, 130, 246, 0.15); color: #93c5fd; font-weight: 700;">
                            <th style="padding: 8px 6px; border: 1px solid rgba(255,255,255,0.1);">Numeração BR</th>
                            <th style="padding: 8px 6px; border: 1px solid rgba(255,255,255,0.1);">37</th>
                            <th style="padding: 8px 6px; border: 1px solid rgba(255,255,255,0.1);">38</th>
                            <th style="padding: 8px 6px; border: 1px solid rgba(255,255,255,0.1);">39</th>
                            <th style="padding: 8px 6px; border: 1px solid rgba(255,255,255,0.1);">40</th>
                            <th style="padding: 8px 6px; border: 1px solid rgba(255,255,255,0.1);">41</th>
                            <th style="padding: 8px 6px; border: 1px solid rgba(255,255,255,0.1);">42</th>
                            <th style="padding: 8px 6px; border: 1px solid rgba(255,255,255,0.1);">43</th>
                            <th style="padding: 8px 6px; border: 1px solid rgba(255,255,255,0.1);">44</th>
                        </tr>
                    </thead>
                    <tbody style="color: #cbd5e1;">
                        <tr>
                            <td style="padding: 7px 6px; border: 1px solid rgba(255,255,255,0.08); font-weight: 700; color: #fff;">Comprimento (cm)</td>
                            <td style="padding: 7px 6px; border: 1px solid rgba(255,255,255,0.08);">24.5</td>
                            <td style="padding: 7px 6px; border: 1px solid rgba(255,255,255,0.08);">25.0</td>
                            <td style="padding: 7px 6px; border: 1px solid rgba(255,255,255,0.08);">25.5</td>
                            <td style="padding: 7px 6px; border: 1px solid rgba(255,255,255,0.08);">26.5</td>
                            <td style="padding: 7px 6px; border: 1px solid rgba(255,255,255,0.08);">27.5</td>
                            <td style="padding: 7px 6px; border: 1px solid rgba(255,255,255,0.08);">28.0</td>
                            <td style="padding: 7px 6px; border: 1px solid rgba(255,255,255,0.08);">29.0</td>
                            <td style="padding: 7px 6px; border: 1px solid rgba(255,255,255,0.08);">30.0</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div style="font-size: 11.5px; color: #94a3b8; line-height: 1.5; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 12px;">
            💡 <strong>Dica RachidD.com:</strong> Caso suas medidas corporais estejam entre dois tamanhos, recomendamos escolher o tamanho maior para um caimento mais confortável.
        </div>
    </div>
</div>
<div id="visualBookLightbox" style="display: none; position: fixed; inset: 0; z-index: 999999; background: rgba(0, 0, 0, 0.94); backdrop-filter: blur(8px); align-items: center; justify-content: center; flex-direction: column;">
    <!-- Close button -->
    <button onclick="closeVisualBookLightbox()" aria-label="Fechar" style="position: absolute; top: 18px; right: 20px; background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.25); color: #fff; font-size: 24px; width: 44px; height: 44px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: background 0.2s ease; z-index: 10;">
        ✕
    </button>

    <!-- Navigation Chevrons -->
    <?php if (count($allImages) > 1): ?>
        <button onclick="navigateLightbox(-1)" aria-label="Anterior" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.25); color: #fff; font-size: 28px; width: 48px; height: 48px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: background 0.2s ease; z-index: 10;">
            ❮
        </button>
        <button onclick="navigateLightbox(1)" aria-label="Próximo" style="position: absolute; right: 16px; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,0.12); border: 1px solid rgba(255,255,255,0.25); color: #fff; font-size: 28px; width: 48px; height: 48px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: background 0.2s ease; z-index: 10;">
            ❯
        </button>
    <?php endif; ?>

    <!-- Main Lightbox Image Container -->
    <div style="max-width: 92vw; max-height: 80vh; display: flex; align-items: center; justify-content: center;">
        <img id="lightboxActiveImg" src="" alt="Visual Book" style="max-width: 100%; max-height: 80vh; object-fit: contain; border-radius: 8px; box-shadow: 0 20px 50px rgba(0,0,0,0.85);">
    </div>

    <!-- Image Counter & Title Info -->
    <div style="margin-top: 16px; text-align: center; color: #94a3b8; font-size: 13px; max-width: 80vw; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
        <span id="lightboxCounter" style="color: #F0D060; font-weight: 700; margin-right: 8px;"></span>
        <span><?= htmlspecialchars($product->title) ?></span>
    </div>
</div>

<style>
/* Visual Book Container em Modo Flex */
.visual-book-flex {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    width: 100%;
    box-sizing: border-box;
}

/* Card base do Visual Book */
.visual-book-card {
    background: #0c0f12;
    border: 1px solid rgba(255,255,255,0.1);
    border-radius: 10px;
    overflow: hidden;
    cursor: pointer;
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    box-sizing: border-box;
    transition: transform 0.25s ease, border-color 0.25s ease, box-shadow 0.25s ease;
}

.visual-book-card img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.3s ease;
    display: block;
}

.visual-book-card .vb-card-overlay {
    position: absolute;
    inset: 0;
    background: rgba(11,15,23,0.55);
    opacity: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 6px;
    transition: opacity 0.2s ease;
}

.visual-book-card .vb-card-badge {
    background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%);
    color: #0b0f17;
    font-size: 11px;
    font-weight: 800;
    padding: 6px 14px;
    border-radius: 20px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.4);
}

.visual-book-card:hover {
    transform: translateY(-4px);
    border-color: rgba(212, 175, 55, 0.6) !important;
    box-shadow: 0 8px 25px rgba(212, 175, 55, 0.18);
}

.visual-book-card:hover img {
    transform: scale(1.05);
}

.visual-book-card:hover .vb-card-overlay {
    opacity: 1 !important;
}

/* DESKTOP (>= 992px): 4 Imagens por Linha */
@media (min-width: 992px) {
    .visual-book-card {
        flex: 0 0 calc(25% - 12px);
        max-width: calc(25% - 12px);
        aspect-ratio: 1 / 1;
    }
}

/* TABLET (601px até 991px): EXATAMENTE 2 IMAGENS POR LINHA */
@media (min-width: 601px) and (max-width: 991px) {
    .visual-book-card {
        flex: 0 0 calc(50% - 8px);
        max-width: calc(50% - 8px);
        aspect-ratio: 1 / 1;
    }
}

/* MOBILE / SMARTPHONE (<= 600px): EXATAMENTE 1 IMAGEM POR LINHA */
@media (max-width: 600px) {
    .visual-book-flex {
        gap: 14px;
    }
    .visual-book-card {
        flex: 0 0 100% !important;
        max-width: 100% !important;
        width: 100% !important;
        aspect-ratio: 4 / 3 !important;
        min-height: 250px;
    }
    .visual-book-card .vb-card-overlay {
        opacity: 1 !important;
        background: linear-gradient(180deg, transparent 55%, rgba(11,15,23,0.75) 100%) !important;
        justify-content: flex-end !important;
        padding-bottom: 14px !important;
    }
    .main-stage-box {
        height: 320px !important;
    }
}

/* Thumbnails da capa */
.product-thumb-item:hover {
    border-color: rgba(212, 175, 55, 0.6) !important;
    transform: scale(1.05);
}
.product-thumb-item.active {
    border-color: #D4AF37 !important;
    box-shadow: 0 0 10px rgba(212, 175, 55, 0.4);
}

/* ========================================================
   🧭 BARRA DE GUIAS & ABAS ESTILO ALIEXPRESS
   ======================================================== */
.ae-nav-tabs-bar {
    position: sticky;
    top: 0;
    z-index: 999;
    background: rgba(17, 23, 34, 0.96);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border-top: 1px solid rgba(255, 255, 255, 0.08);
    border-bottom: 2px solid rgba(240, 208, 96, 0.35);
    margin: 35px 0 30px 0;
    box-shadow: 0 10px 28px rgba(0, 0, 0, 0.5);
}
.ae-nav-tabs-inner {
    max-width: 1200px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    gap: 6px;
    overflow-x: auto;
    padding: 0 12px;
    scrollbar-width: none;
}
.ae-nav-tabs-inner::-webkit-scrollbar {
    display: none;
}
.ae-nav-tab {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 14px 18px;
    color: #94a3b8;
    text-decoration: none;
    font-size: 13.5px;
    font-weight: 600;
    white-space: nowrap;
    border-bottom: 3px solid transparent;
    transition: all 0.2s ease;
    cursor: pointer;
}
.ae-nav-tab:hover {
    color: #fff;
    background: rgba(255, 255, 255, 0.04);
}
.ae-nav-tab.active {
    color: #F0D060;
    border-bottom-color: #F0D060;
    font-weight: 700;
}
.ae-tab-icon {
    font-size: 16px;
    line-height: 1;
}
.ae-nav-badge {
    background: rgba(240, 208, 96, 0.15);
    color: #F0D060;
    border: 1px solid rgba(240, 208, 96, 0.3);
    font-size: 11px;
    padding: 1px 6px;
    border-radius: 10px;
    font-weight: 700;
}
.ae-nav-anchor-section {
    scroll-margin-top: 65px;
}

/* ========================================================
   📑 ABAS INTERNAS DE MARKDOWN (Tabs / Panes)
   ======================================================== */
.ds-markdown-tabs-wrapper {
    background: #0f141a !important;
    border: 1px solid rgba(240, 208, 96, 0.3) !important;
    border-radius: 10px;
    padding: 16px;
    margin: 18px 0;
}
.ds-markdown-tabs-nav {
    display: flex;
    gap: 8px;
    overflow-x: auto;
    padding-bottom: 8px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    margin-bottom: 14px;
    scrollbar-width: thin;
}
.ds-tab-btn {
    cursor: pointer;
    font-family: inherit;
    outline: none;
}
.ds-tab-btn.active {
    background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%) !important;
    color: #0b0f17 !important;
    font-weight: 700 !important;
    box-shadow: 0 4px 12px rgba(212,175,55,0.35);
}
.ds-tab-pane {
    animation: fadeInTab 0.25s ease;
}
@keyframes fadeInTab {
    from { opacity: 0; transform: translateY(4px); }
    to { opacity: 1; transform: translateY(0); }
}
</style>

<script>
var productGalleryImages = <?= json_encode($allImages, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
var currentActiveImageIndex = 0;
var isVideoActive = false;

function handleStageClick(event) {
    if (isVideoActive) {
        return;
    }
    openVisualBookLightbox(currentActiveImageIndex);
}

function selectProductVideo(videoUrl, event) {
    if (event) {
        event.stopPropagation();
    }
    isVideoActive = true;
    var mainImg = document.getElementById('main-product-img');
    var mainVideo = document.getElementById('main-product-video');
    var zoomBadge = document.getElementById('main-stage-zoom-badge');
    var playBtn = document.getElementById('btnPlayMainStageVideo');
    var stage = document.getElementById('main-product-stage');

    if (stage) stage.style.cursor = 'default';
    if (mainImg) mainImg.style.display = 'none';
    if (zoomBadge) zoomBadge.style.display = 'none';
    if (playBtn) playBtn.style.display = 'none';
    if (mainVideo) {
        mainVideo.style.display = 'block';
        if (!mainVideo.src || mainVideo.src === '' || mainVideo.src === window.location.href) {
            mainVideo.src = videoUrl;
        }
        mainVideo.play().catch(function() {});
    }

    document.querySelectorAll('.photo-thumb-item').forEach(function(el) {
        el.classList.remove('active');
        el.style.borderColor = 'rgba(255,255,255,0.12)';
    });
    var videoThumb = document.getElementById('thumb-video-item');
    if (videoThumb) {
        videoThumb.classList.add('active');
        videoThumb.style.borderColor = '#c084fc';
        videoThumb.style.boxShadow = '0 0 12px rgba(168,85,247,0.7)';
    }
}

function selectProductImage(index, url) {
    isVideoActive = false;
    currentActiveImageIndex = index;
    var mainImg = document.getElementById('main-product-img');
    var mainVideo = document.getElementById('main-product-video');
    var zoomBadge = document.getElementById('main-stage-zoom-badge');
    var playBtn = document.getElementById('btnPlayMainStageVideo');
    var stage = document.getElementById('main-product-stage');

    if (stage) stage.style.cursor = 'zoom-in';
    if (mainVideo) {
        mainVideo.pause();
        mainVideo.style.display = 'none';
    }
    if (zoomBadge) zoomBadge.style.display = 'flex';
    if (playBtn) playBtn.style.display = 'inline-flex';
    if (mainImg) {
        mainImg.style.display = 'block';
        if (mainImg.src !== url) {
            mainImg.style.opacity = '0.45';
            var preloader = new Image();
            preloader.onload = function() {
                if (currentActiveImageIndex === index) {
                    mainImg.src = url;
                    mainImg.style.opacity = '1';
                }
            };
            preloader.onerror = function() {
                if (currentActiveImageIndex === index) {
                    mainImg.src = url;
                    mainImg.style.opacity = '1';
                }
            };
            preloader.src = url;
        }
    }

    var videoThumb = document.getElementById('thumb-video-item');
    if (videoThumb) {
        videoThumb.classList.remove('active');
        videoThumb.style.borderColor = 'rgba(168, 85, 247, 0.7)';
        videoThumb.style.boxShadow = 'none';
    }

    document.querySelectorAll('.photo-thumb-item').forEach(function(el, i) {
        if (i === index) {
            el.classList.add('active');
            el.style.borderColor = '#D4AF37';
        } else {
            el.classList.remove('active');
            el.style.borderColor = 'rgba(255,255,255,0.12)';
        }
    });
}

function openVisualBookLightbox(index) {
    if (!productGalleryImages || productGalleryImages.length === 0) return;
    currentActiveImageIndex = (index >= 0 && index < productGalleryImages.length) ? index : 0;
    updateLightbox();
    var lb = document.getElementById('visualBookLightbox');
    if (lb) {
        lb.style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }
}

function closeVisualBookLightbox() {
    var lb = document.getElementById('visualBookLightbox');
    if (lb) {
        lb.style.display = 'none';
        document.body.style.overflow = '';
    }
}

function navigateLightbox(step) {
    if (!productGalleryImages || productGalleryImages.length <= 1) return;
    currentActiveImageIndex = (currentActiveImageIndex + step + productGalleryImages.length) % productGalleryImages.length;
    updateLightbox();
}

function updateLightbox() {
    var imgEl = document.getElementById('lightboxActiveImg');
    var counterEl = document.getElementById('lightboxCounter');
    if (imgEl && productGalleryImages[currentActiveImageIndex]) {
        imgEl.src = productGalleryImages[currentActiveImageIndex];
    }
    if (counterEl) {
        counterEl.textContent = 'Foto ' + (currentActiveImageIndex + 1) + ' de ' + productGalleryImages.length;
    }
}

// Controle de Quantidade na página de detalhes do produto
var productUnitPriceBrl = <?= json_encode((float)$product->salePriceBrl) ?>;
var productUnitWeightInGrams = <?= (int)$productWeightGrams ?>;
var productCheckoutBaseUrl = <?= json_encode($checkoutUrl, JSON_UNESCAPED_SLASHES) ?>;
var productIsFreeShipping = <?= json_encode($isFreeShipping) ?>;
var productShippingFee = <?= json_encode($shippingFee) ?>;

function calcProductExpressShipping(qty) {
    var totalWeight = productUnitWeightInGrams * Math.max(1, qty);
    if (totalWeight <= 300) return 19.90;
    if (totalWeight <= 1000) return 29.90;
    if (totalWeight <= 2000) return 39.90;
    var extraKg = Math.ceil((totalWeight - 2000) / 1000);
    return Math.round((39.90 + (extraKg * 10.00)) * 100) / 100;
}

function getProductFormattedWeight(qty) {
    var totalGrams = productUnitWeightInGrams * Math.max(1, qty);
    if (totalGrams >= 1000) {
        var kg = totalGrams / 1000;
        return (totalGrams % 1000 === 0 ? kg.toFixed(0) : kg.toFixed(1)).replace('.', ',') + ' kg';
    }
    return totalGrams + 'g';
}

// Matriz de Variações e SKUs (Padrão SKU Matrix / AliExpress SDK)
var productVariants = <?= json_encode(array_map(fn($v) => $v->toArray(), $product->getVariants()), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var productVariationAxes = <?= json_encode($product->getVariationAxes(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var selectedVariationOptions = {};
var activeProductSku = null;

function selectVariantOption(axis, value, skipMatch) {
    if (!axis || !value) return;

    // Impede seleção de opções desativadas ou sem estoque
    var isAllowed = false;
    document.querySelectorAll('.btn-variant-chip').forEach(function(btn) {
        if (btn.getAttribute('data-axis') === axis && btn.getAttribute('data-value') === value) {
            if (btn.disabled || btn.getAttribute('data-in-stock') === '0') {
                isAllowed = false;
            } else {
                isAllowed = true;
            }
        }
    });
    if (!isAllowed) return;

    selectedVariationOptions[axis] = value;

    // Atualiza o rótulo da opção selecionada (sem usar CSS.escape para compatibilidade total)
    document.querySelectorAll('.axis-selected-label').forEach(function(el) {
        if (el.getAttribute('data-axis') === axis) {
            el.textContent = value;
        }
    });

    // Atualiza os estilos visuais dos botões do mesmo eixo (mantendo os desativados/esgotados apagados)
    document.querySelectorAll('.btn-variant-chip').forEach(function(btn) {
        if (btn.getAttribute('data-axis') === axis) {
            var inStock = (btn.getAttribute('data-in-stock') !== '0') && !btn.disabled;
            if (!inStock) {
                btn.style.background = 'rgba(255,255,255,0.01)';
                btn.style.borderColor = 'rgba(255,255,255,0.1)';
                btn.style.color = '#64748b';
                btn.style.boxShadow = 'none';
                return;
            }

            if (btn.getAttribute('data-value') === value) {
                btn.style.background = 'linear-gradient(135deg, rgba(212,175,55,0.3) 0%, rgba(240,208,96,0.2) 100%)';
                btn.style.borderColor = '#D4AF37';
                btn.style.color = '#F0D060';
                btn.style.boxShadow = '0 0 10px rgba(212,175,55,0.35)';
            } else {
                btn.style.background = 'rgba(255,255,255,0.04)';
                btn.style.borderColor = 'rgba(255,255,255,0.14)';
                btn.style.color = '#fff';
                btn.style.boxShadow = 'none';
            }
        }
    });

    // Localiza e aplica a variante correspondente (passando o eixo recém-clicado para auto-ajuste de matriz esparsa)
    if (!skipMatch) {
        findAndApplyMatchingVariant(axis);
    }
}

function isVariantInStock(v) {
    if (!v) return false;
    if (v.available === false) return false;
    if (v.stock !== undefined && v.stock !== null && v.stock !== '' && Number(v.stock) <= 0) return false;
    return true;
}

function findAndApplyMatchingVariant(preferredAxis, isInitialLoad) {
    if (!productVariants || productVariants.length === 0) return;

    var hasAxes = productVariationAxes && Object.keys(productVariationAxes).length > 0;
    var hasSelection = Object.keys(selectedVariationOptions).length > 0;
    var matched = null;

    if (!hasAxes || hasSelection) {
        for (var i = 0; i < productVariants.length; i++) {
            var v = productVariants[i];
            if (!isVariantInStock(v)) continue;
            var isMatch = true;
            for (var axis in selectedVariationOptions) {
                if (v.options && Object.prototype.hasOwnProperty.call(v.options, axis) && v.options[axis] !== selectedVariationOptions[axis]) {
                    isMatch = false;
                    break;
                }
            }
            if (isMatch) {
                matched = v;
                break;
            }
        }
    }

    // Se a combinação não existe ou está esgotada (matriz esparsa), auto-ajusta os demais eixos
    // para a primeira variante em estoque que respeita o eixo recém-clicado pelo comprador.
    if (!matched && preferredAxis && selectedVariationOptions[preferredAxis]) {
        for (var j = 0; j < productVariants.length; j++) {
            var cand = productVariants[j];
            if (isVariantInStock(cand) && cand.options && cand.options[preferredAxis] === selectedVariationOptions[preferredAxis]) {
                matched = cand;
                for (var cAx in cand.options) {
                    if (cAx !== preferredAxis) {
                        selectVariantOption(cAx, cand.options[cAx], true);
                    }
                }
                break;
            }
        }
    }

    var summaryEl = document.getElementById('active-variant-summary');
    var priceDisplayEl = document.getElementById('product-display-price');

    if (matched) {
        activeProductSku = matched.sku_id;

        // Restaura o botão "Comprar Agora" caso outra SKU anterior tenha retornado esgotada no check-availability
        var buyBtn = document.getElementById('btn-buy-now');
        if (buyBtn && buyBtn.getAttribute('data-sold-out') === '1') {
            buyBtn.removeAttribute('data-sold-out');
            buyBtn.style.opacity = '1';
            buyBtn.style.cursor = 'pointer';
            buyBtn.style.background = 'linear-gradient(135deg, #F0D060 0%, #D4AF37 100%)';
            buyBtn.style.color = '#0b0f17';
            buyBtn.innerHTML = '<span>Comprar Agora</span><span>➔</span>';
        }

        // Se tiver imagem específica da SKU, atualiza o palco principal apenas quando o comprador interagir
        // (no carregamento inicial, respeita sempre a Foto Principal/Capa escolhida pelo administrador).
        if (!isInitialLoad && matched.image_url) {
            var mainImg = document.getElementById('main-product-img');
            if (mainImg) {
                mainImg.src = matched.image_url;
            }
        }

        // Se tiver preço diferenciado na variação, atualiza o valor e o preço de referência
        if (matched.price_brl && matched.price_brl > 0) {
            productUnitPriceBrl = parseFloat(matched.price_brl);
            if (priceDisplayEl) {
                priceDisplayEl.textContent = typeof window.DS_FORMAT_BRL === 'function'
                    ? window.DS_FORMAT_BRL(productUnitPriceBrl)
                    : ('R$ ' + productUnitPriceBrl.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
            }
            var refPriceEl = document.getElementById('product-ref-price');
            var promoRatio = <?= ($hasPromoDiscount && (float)$product->salePriceBrl > 0) ? json_encode(round($refPrice / (float)$product->salePriceBrl, 6)) : '0' ?>;
            if (refPriceEl && promoRatio > 1.001) {
                var calcRef = productUnitPriceBrl * promoRatio;
                refPriceEl.textContent = 'De: ' + (typeof window.DS_FORMAT_BRL === 'function'
                    ? window.DS_FORMAT_BRL(calcRef)
                    : ('R$ ' + calcRef.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })));
            }
        }

        // Atualiza o resumo visual da combinação
        if (summaryEl) {
            var optsStr = [];
            for (var ax in matched.options) {
                optsStr.push(matched.options[ax]);
            }
            var stockLabel = Number(matched.stock) > 0 ? (Number(matched.stock) + ' em estoque') : 'Pronta Entrega';
            summaryEl.textContent = (optsStr.length > 0 ? (optsStr.join(' / ') + ' • ') : '') + stockLabel;
            summaryEl.style.color = '#4ade80';
        }
    } else {
        activeProductSku = null;
        if (summaryEl) {
            var anyInStock = false;
            for (var k = 0; k < productVariants.length; k++) {
                if (isVariantInStock(productVariants[k])) { anyInStock = true; break; }
            }
            summaryEl.textContent = anyInStock ? 'Selecione todas as opções' : 'Estoque esgotado';
            summaryEl.style.color = anyInStock ? '#f59e0b' : '#f87171';
        }
    }

    syncProductQuantity();
}

function initProductVariants() {
    // 1. Prioridade: selecionar diretamente a primeira variante em estoque (garante combinação 100% válida)
    if (productVariants && productVariants.length > 0) {
        var firstAvail = null;
        for (var i = 0; i < productVariants.length; i++) {
            if (isVariantInStock(productVariants[i])) {
                firstAvail = productVariants[i];
                break;
            }
        }
        if (firstAvail && firstAvail.options) {
            for (var vAx in firstAvail.options) {
                if (Object.prototype.hasOwnProperty.call(firstAvail.options, vAx)) {
                    selectVariantOption(vAx, firstAvail.options[vAx], true);
                }
            }
        }
    }

    // 2. Garante seleção em qualquer eixo restante com chip clicável
    if (productVariationAxes && Object.keys(productVariationAxes).length > 0) {
        var chips = document.querySelectorAll('.btn-variant-chip');
        for (var axis in productVariationAxes) {
            if (selectedVariationOptions[axis]) continue;
            var preferredVal = null;
            for (var c = 0; c < chips.length; c++) {
                var chip = chips[c];
                if (chip.getAttribute('data-axis') === axis && !chip.disabled && chip.getAttribute('data-in-stock') === '1') {
                    preferredVal = chip.getAttribute('data-value');
                    break;
                }
            }
            if (preferredVal) {
                selectVariantOption(axis, preferredVal, true);
            }
        }
    }

    findAndApplyMatchingVariant(null, true);
}

function ensureAutoSelectSingleOrValidVariant() {
    if (typeof productVariationAxes !== 'undefined' && productVariationAxes) {
        var chips = document.querySelectorAll('.btn-variant-chip');
        for (var ax in productVariationAxes) {
            if (selectedVariationOptions[ax]) continue;
            var enabledForAxis = [];
            for (var i = 0; i < chips.length; i++) {
                if (chips[i].getAttribute('data-axis') === ax && !chips[i].disabled && chips[i].getAttribute('data-in-stock') === '1') {
                    enabledForAxis.push(chips[i].getAttribute('data-value'));
                }
            }
            if (enabledForAxis.length === 1) {
                selectVariantOption(ax, enabledForAxis[0], true);
            }
        }
        findAndApplyMatchingVariant();
    }
    if (!activeProductSku && productVariants && productVariants.length === 1 && isVariantInStock(productVariants[0])) {
        activeProductSku = productVariants[0].sku_id || null;
        syncProductQuantity();
    }
}

async function handleAddToCartClick(btn) {
    <?php if ($product->hasVariants() || !empty($product->attributes['variation_axes'])): ?>
    ensureAutoSelectSingleOrValidVariant();
    var missingCartAxes = [];
    if (typeof productVariationAxes !== 'undefined' && productVariationAxes) {
        for (var cAxKey in productVariationAxes) {
            if (!selectedVariationOptions[cAxKey]) {
                var hasClickableCartChip = false;
                document.querySelectorAll('.btn-variant-chip').forEach(function(b) {
                    if (b.getAttribute('data-axis') === cAxKey && !b.disabled && b.getAttribute('data-in-stock') === '1') {
                        hasClickableCartChip = true;
                    }
                });
                if (hasClickableCartChip) {
                    missingCartAxes.push(cAxKey);
                }
            }
        }
    }
    var needsCartSku = (productVariants && productVariants.length > 0 && !activeProductSku);
    if (missingCartAxes.length > 0 || needsCartSku) {
        var missingCartMsg = missingCartAxes.length > 0
            ? ('Por favor, selecione ' + missingCartAxes.join(' e ') + ' antes de adicionar ao carrinho.')
            : 'Por favor, selecione as opções de cor e tamanho desejadas antes de adicionar ao carrinho.';
        if (typeof showDropToast === 'function') {
            showDropToast({ title: 'Opções Necessárias', message: missingCartMsg, type: 'warning', duration: 6000 });
        }
        var cVarBox = document.getElementById('product-variants-box');
        if (cVarBox) {
            cVarBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            cVarBox.style.boxShadow = '0 0 16px rgba(240, 208, 96, 0.5)';
            setTimeout(function() { cVarBox.style.boxShadow = ''; }, 2200);
        }
        return;
    }
    <?php endif; ?>
    var fb = document.getElementById('cart-add-feedback');
    var qtyInput = document.getElementById('product-qty-input');
    var qty = qtyInput ? Math.max(1, parseInt(qtyInput.value || '1', 10) || 1) : 1;
    var base = <?= json_encode($baseUrl) ?>;
    var prodId = <?= (int)$product->id ?>;
    if (btn) btn.disabled = true;
    try {
        var metaRes = await fetch(base + '/api/cart', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        var meta = await metaRes.json();
        var csrf = meta.csrf_token || '';
        var sendAdd = async function (clearOnConflict) {
            var fd = new FormData();
            fd.append('csrf_token', csrf);
            fd.append('item_type', 'dropship_product');
            fd.append('item_id', String(prodId));
            fd.append('sku', typeof activeProductSku === 'string' ? activeProductSku : '');
            fd.append('quantity', String(qty));
            if (clearOnConflict) fd.append('clear_on_conflict', '1');
            return fetch(base + '/api/cart/add', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        };
        var res = await sendAdd(false);
        var data = await res.json();
        if (res.status === 409 && data.code === 'scope_conflict') {
            var confirmReset = await new Promise(function (resolve) {
                var overlay = document.createElement('div');
                overlay.style.cssText = 'position:fixed;inset:0;background:rgba(2,6,23,0.8);backdrop-filter:blur(4px);z-index:10050;display:flex;align-items:center;justify-content:center;padding:16px;';
                var box = document.createElement('div');
                box.style.cssText = 'width:100%;max-width:420px;background:#111827;border:1px solid rgba(240,208,96,0.4);border-radius:14px;box-shadow:0 24px 60px rgba(0,0,0,0.7);overflow:hidden;color:#f8fafc;font-family:system-ui,-apple-system,sans-serif;';
                var msgText = (data.message || 'O carrinho possui itens de outra loja/tipo.') + '\n\nDeseja limpar o carrinho atual e adicionar este produto?';
                box.innerHTML =
                    '<div style="padding:15px 18px;border-bottom:1px solid rgba(255,255,255,0.08);font-weight:800;font-size:15px;color:#F0D060;">🛒 Atualizar Carrinho</div>' +
                    '<div style="padding:18px;font-size:13.5px;line-height:1.55;color:#cbd5e1;white-space:pre-line;"></div>' +
                    '<div style="padding:12px 18px 16px;display:flex;justify-content:flex-end;gap:10px;background:rgba(0,0,0,0.25);">' +
                        '<button type="button" data-act="cancel" style="background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.16);color:#e2e8f0;padding:8px 14px;border-radius:8px;font-size:13px;font-weight:700;cursor:pointer;">Cancelar</button>' +
                        '<button type="button" data-act="ok" style="background:linear-gradient(135deg,#F0D060,#D4AF37);border:none;color:#0a0e17;padding:8px 16px;border-radius:8px;font-size:13px;font-weight:800;cursor:pointer;">Limpar e Adicionar</button>' +
                    '</div>';
                box.children[1].textContent = msgText;
                overlay.appendChild(box);
                document.body.appendChild(overlay);
                var close = function (val) { overlay.remove(); resolve(val); };
                box.querySelector('[data-act="cancel"]').onclick = function () { close(false); };
                box.querySelector('[data-act="ok"]').onclick = function () { close(true); };
                overlay.onclick = function (ev) { if (ev.target === overlay) close(false); };
            });
            if (confirmReset) {
                res = await sendAdd(true);
                data = await res.json();
            }
        }
        if (fb) {
            fb.style.display = 'block';
            if (data.success) {
                if (typeof window.refreshHeaderCartBadge === 'function') {
                    window.refreshHeaderCartBadge();
                }
                var count = (data.cart && data.cart.total_quantity) ? data.cart.total_quantity : qty;
                fb.style.background = 'rgba(16, 185, 129, 0.14)';
                fb.style.border = '1px solid rgba(16, 185, 129, 0.45)';
                fb.style.color = '#a7f3d0';
                fb.innerHTML = '✅ Adicionado ao carrinho! <a href="' + base + '/carrinho" style="color:#F0D060;text-decoration:underline;margin-left:8px;">Ver Carrinho (' + count + ') ➔</a>';
            } else {
                fb.style.background = 'rgba(239, 68, 68, 0.14)';
                fb.style.border = '1px solid rgba(239, 68, 68, 0.45)';
                fb.style.color = '#fecaca';
                fb.textContent = data.message || 'Não foi possível adicionar ao carrinho.';
            }
        }
    } catch (e) {
        if (fb) {
            fb.style.display = 'block';
            fb.style.background = 'rgba(239, 68, 68, 0.14)';
            fb.style.color = '#fecaca';
            fb.textContent = 'Erro de conexão ao adicionar ao carrinho.';
        }
    } finally {
        if (btn) btn.disabled = false;
    }
}

function syncProductQuantity() {
    var input = document.getElementById('product-qty-input');
    var buyBtn = document.getElementById('btn-buy-now');
    var subtotalEl = document.getElementById('product-qty-subtotal');
    if (!input) return;

    var maxAllowed = parseInt(input.getAttribute('max') || '3', 10);
    if (isNaN(maxAllowed) || maxAllowed < 1) maxAllowed = 3;

    var qty = parseInt(input.value, 10);
    if (isNaN(qty) || qty < 1) qty = 1;
    if (qty > maxAllowed) {
        qty = maxAllowed;
        if (typeof showDropToast === 'function') {
            showDropToast({
                title: 'Limite por Pedido',
                message: 'A quantidade máxima permitida para este produto é de ' + maxAllowed + ' un. por pedido (limite do fornecedor / envio seguro).',
                type: 'warning',
                duration: 4500
            });
        }
    }
    input.value = qty;

    if (buyBtn) {
        var checkoutUrl = productCheckoutBaseUrl + '?qty=' + qty;
        if (activeProductSku) {
            checkoutUrl += '&sku=' + encodeURIComponent(activeProductSku);
        }
        var currentCep = '';
        try {
            var cepField = document.getElementById('shipping-cep-input');
            if (cepField && cepField.value) {
                currentCep = cepField.value.replace(/\D/g, '');
            } else {
                currentCep = localStorage.getItem('rachidd_user_shipping_cep') || '';
            }
        } catch(e) {}
        if (currentCep && currentCep.length === 8) {
            checkoutUrl += '&shipping_zip=' + encodeURIComponent(currentCep);
        }
        buyBtn.href = checkoutUrl;
    }
    if (subtotalEl) {
        if (qty > 1) {
            var totalFmt = typeof window.DS_FORMAT_BRL === 'function'
                ? window.DS_FORMAT_BRL(productUnitPriceBrl * qty)
                : ('R$ ' + (productUnitPriceBrl * qty).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
            subtotalEl.textContent = qty + ' unid. • Total: ' + totalFmt;
            subtotalEl.style.display = 'inline-block';
        } else {
            subtotalEl.style.display = 'none';
        }
    }

    // Atualiza dinamicamente o badge de peso e preço do frete Sedex para a quantidade selecionada
    var weightBadge = document.getElementById('product-shipping-weight-badge');
    var expressBadge = document.getElementById('product-shipping-express-badge');
    if (weightBadge) {
        var formattedWeight = getProductFormattedWeight(qty);
        var totalGrams = productUnitWeightInGrams * qty;
        if (qty > 1) {
            weightBadge.textContent = qty + 'x ' + productUnitWeightInGrams + 'g (' + formattedWeight + ')';
        } else {
            weightBadge.textContent = formattedWeight;
        }
    }
    if (expressBadge) {
        var dynamicExpressPrice = calcProductExpressShipping(qty);
        var totalGrams = productUnitWeightInGrams * qty;
        var extraNote = '';
        if (totalGrams > 2000) {
            var extraKg = Math.ceil((totalGrams - 2000) / 1000);
            extraNote = ' (+' + extraKg + 'kg extra)';
        } else if (totalGrams > 300 && productUnitWeightInGrams <= 300) {
            extraNote = ' (peso acumulado)';
        }
        var expFmt = typeof window.DS_FORMAT_BRL === 'function'
            ? window.DS_FORMAT_BRL(dynamicExpressPrice)
            : ('R$ ' + dynamicExpressPrice.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
        expressBadge.textContent = '+ ' + expFmt + extraNote;
    }
}

function changeProductQuantity(delta) {
    var input = document.getElementById('product-qty-input');
    if (!input) return;
    var maxAllowed = parseInt(input.getAttribute('max') || '3', 10);
    if (isNaN(maxAllowed) || maxAllowed < 1) maxAllowed = 3;
    var current = parseInt(input.value, 10) || 1;
    var next = current + delta;
    if (next > maxAllowed) {
        if (typeof showDropToast === 'function') {
            showDropToast({
                title: 'Limite por Pedido',
                message: 'A quantidade máxima permitida para este produto é de ' + maxAllowed + ' un. por pedido (limite do fornecedor / envio seguro).',
                type: 'warning',
                duration: 4000
            });
        }
    }
    input.value = Math.max(1, Math.min(maxAllowed, next));
    syncProductQuantity();
}

// Atalhos de teclado no Lightbox (ESC fecha, Setas navegam)
document.addEventListener('keydown', function(e) {
    var lb = document.getElementById('visualBookLightbox');
    if (lb && lb.style.display === 'flex') {
        if (e.key === 'Escape') closeVisualBookLightbox();
        if (e.key === 'ArrowLeft') navigateLightbox(-1);
        if (e.key === 'ArrowRight') navigateLightbox(1);
    }
});

// Disparo Inteligente de Demanda (Beacon/Keepalive)
var productTrackingData = {
    product_id: <?= json_encode((string)($product->aliexpressId ?: (string)$product->id), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
    title: <?= json_encode((string)$product->title, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
    category: <?= json_encode((string)$product->category, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>,
    server_tracked: <?= !empty($serverDemandTracked) ? 'true' : 'false' ?>
};

function trackProductAction(actionType) {
    if (!productTrackingData.product_id) return;
    var isWebdriver = (typeof navigator !== 'undefined' && navigator.webdriver === true);
    var base = <?= json_encode($baseUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    var endpoint = (base ? base.replace(/\/+$/, '') : '') + '/api/drop/track-demand';
    var payload = JSON.stringify({
        product_id: productTrackingData.product_id,
        title: productTrackingData.title,
        category: productTrackingData.category,
        action: actionType,
        js_verified: isWebdriver ? 0 : 1,
        webdriver: isWebdriver ? 1 : 0,
        timestamp: Math.floor(Date.now() / 1000)
    });

    try {
        if (navigator.sendBeacon) {
            var blob = new Blob([payload], { type: 'application/json' });
            navigator.sendBeacon(endpoint, blob);
        } else {
            fetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: payload,
                keepalive: true
            }).catch(function() {});
        }
    } catch (e) {
        try {
            fetch(endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: payload,
                keepalive: true
            }).catch(function() {});
        } catch (err) {}
    }
}

// Dispara inicialização de variações e JS Human Beacon apenas mediante gesto físico real (isTrusted === true)
document.addEventListener('DOMContentLoaded', function() {
    initProductVariants();
    if (!productTrackingData.server_tracked) {
        var _dsHumanSent = false;
        var _dsMouseStart = null;
        function sendHumanViewBeacon(ev) {
            if (_dsHumanSent) return;
            if (ev && ev.isTrusted === false) return;
            _dsHumanSent = true;
            window.removeEventListener('scroll', onHumanScroll);
            window.removeEventListener('mousemove', onHumanMouseMove);
            window.removeEventListener('pointerdown', sendHumanViewBeacon);
            window.removeEventListener('touchstart', sendHumanViewBeacon);
            window.removeEventListener('keydown', sendHumanViewBeacon);
            trackProductAction('view_details');
        }
        function onHumanScroll(ev) {
            if (ev && ev.isTrusted === false) return;
            if ((window.scrollY || window.pageYOffset || 0) >= 40) {
                sendHumanViewBeacon(ev);
            }
        }
        function onHumanMouseMove(ev) {
            if (!ev || ev.isTrusted === false) return;
            if (_dsMouseStart === null) {
                _dsMouseStart = { x: ev.clientX || 0, y: ev.clientY || 0 };
                return;
            }
            var dx = Math.abs((ev.clientX || 0) - _dsMouseStart.x);
            var dy = Math.abs((ev.clientY || 0) - _dsMouseStart.y);
            if (dx + dy >= 25) {
                sendHumanViewBeacon(ev);
            }
        }
        if (typeof navigator !== 'undefined' && navigator.webdriver === true) {
            // Automação headless (webdriver=true): sinaliza imediatamente para a aba Robôs / SEO
            trackProductAction('view_details');
        } else {
            window.addEventListener('scroll', onHumanScroll, { passive: true });
            window.addEventListener('mousemove', onHumanMouseMove, { passive: true });
            window.addEventListener('pointerdown', sendHumanViewBeacon, { once: true, passive: true });
            window.addEventListener('touchstart', sendHumanViewBeacon, { once: true, passive: true });
            window.addEventListener('keydown', sendHumanViewBeacon, { once: true, passive: true });
        }
    }

    // Recupera CEP previamente consultado
    try {
        var cachedCep = localStorage.getItem('rachidd_user_shipping_cep');
        var cepInput = document.getElementById('shipping-cep-input');
        if (cachedCep && cachedCep.length === 8 && cepInput) {
            cepInput.value = cachedCep.substring(0, 5) + '-' + cachedCep.substring(5);
            calculateProductShipping(false);
        }
    } catch(e) {}
});

function formatShippingCep(input) {
    var v = input.value.replace(/\D/g, '').substring(0, 8);
    if (v.length > 5) {
        input.value = v.substring(0, 5) + '-' + v.substring(5);
    } else {
        input.value = v;
    }
}

function calculateProductShipping(shouldFocus) {
    var input = document.getElementById('shipping-cep-input');
    var btn = document.getElementById('btn-calc-shipping');
    var resultBox = document.getElementById('shipping-result-box');
    var locText = document.getElementById('shipping-location-text');
    if (!input || !resultBox || !locText) return;

    var cleanCep = input.value.replace(/\D/g, '');
    if (cleanCep.length !== 8) {
        input.style.borderColor = '#ef4444';
        return;
    }
    input.style.borderColor = 'rgba(255,255,255,0.15)';

    var originalBtnText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '⏳ Calculando...';

    fetch('https://viacep.com.br/ws/' + cleanCep + '/json/')
        .then(function(res) { return res.json(); })
        .then(function(data) {
            btn.disabled = false;
            btn.innerHTML = originalBtnText;

            if (data.erro) {
                locText.innerHTML = '❌ CEP não encontrado. Verifique os dígitos informados.';
                locText.style.color = '#f87171';
                resultBox.style.display = 'block';
                return;
            }

            var localStr = (data.bairro ? data.bairro + ' - ' : '') + (data.localidade || '') + '/' + (data.uf || '');
            locText.textContent = '📍 Entrega para: ';
            var strongEl = document.createElement('strong');
            strongEl.textContent = localStr;
            locText.appendChild(strongEl);
            locText.style.color = '#38bdf8';
            resultBox.style.display = 'block';

            try {
                localStorage.setItem('rachidd_user_shipping_cep', cleanCep);
            } catch(e) {}

            syncProductQuantity();
        })
        .catch(function() {
            btn.disabled = false;
            btn.innerHTML = originalBtnText;
            if (productIsFreeShipping) {
                locText.innerHTML = '📍 Frete Padrão com Rastreio <strong>GRÁTIS</strong> disponível para todo o Brasil!';
                locText.style.color = '#00d284';
            } else {
                var shipFmt = typeof window.DS_FORMAT_BRL === 'function'
                    ? window.DS_FORMAT_BRL(productShippingFee)
                    : ('R$ ' + parseFloat(productShippingFee).toFixed(2).replace('.', ','));
                locText.innerHTML = '📍 Frete Padrão com Rastreio por <strong>' + shipFmt + '</strong> para todo o Brasil!';
                locText.style.color = '#38bdf8';
            }
            resultBox.style.display = 'block';
        });
}

function showDropToast(options) {
    var title = options.title || 'Aviso';
    var message = options.message || '';
    var type = options.type || 'warning';
    var duration = options.duration || 7000;

    var container = document.getElementById('domain-drop-toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'domain-drop-toast-container';
        container.style.cssText = 'position: fixed; top: 24px; right: 24px; z-index: 9999999; display: flex; flex-direction: column; gap: 12px; pointer-events: none; max-width: 440px; width: calc(100vw - 32px);';
        document.body.appendChild(container);
    }

    var toast = document.createElement('div');
    var isAlert = type === 'error' || type === 'warning';
    var borderColor = isAlert ? '#ef4444' : '#10b981';
    var titleColor = isAlert ? '#fca5a5' : '#6ee7b7';
    var icon = isAlert ? '⚠️' : '✅';

    function escapeToast(str) {
        var d = document.createElement('div');
        d.textContent = str || '';
        return d.innerHTML;
    }
    var safeTitle = escapeToast(title);
    var safeMessage = escapeToast(message);

    toast.className = 'drop-toast-item';
    toast.style.cssText = 'pointer-events: auto; background: linear-gradient(135deg, rgba(20, 24, 33, 0.96) 0%, rgba(30, 35, 48, 0.96) 100%); border: 1px solid rgba(255,255,255,0.12); border-left: 4px solid ' + borderColor + '; border-radius: 12px; padding: 16px 18px; box-shadow: 0 16px 36px rgba(0,0,0,0.65), 0 0 20px ' + (isAlert ? 'rgba(239, 68, 68, 0.2)' : 'rgba(16, 185, 129, 0.2)') + '; backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px); display: flex; flex-direction: column; gap: 8px; animation: dropToastSlideIn 0.35s cubic-bezier(0.16, 1, 0.3, 1) forwards; transition: all 0.35s ease; font-family: inherit;';

    toast.innerHTML = '<div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px;">' +
        '<div style="display: flex; align-items: center; gap: 8px;">' +
            '<span style="font-size: 18px; line-height: 1;">' + icon + '</span>' +
            '<strong style="color: ' + titleColor + '; font-size: 14px; font-weight: 700; line-height: 1.3;">' + safeTitle + '</strong>' +
        '</div>' +
        '<button type="button" style="background: none; border: none; color: #94a3b8; font-size: 18px; cursor: pointer; padding: 0 4px; line-height: 1; transition: color 0.2s;" onmouseover="this.style.color=\'#fff\'" onmouseout="this.style.color=\'#94a3b8\'" onclick="this.closest(\'.drop-toast-item\').remove();">&times;</button>' +
    '</div>' +
    '<div style="color: #cbd5e1; font-size: 13px; line-height: 1.45;">' + safeMessage + '</div>' +
    '<div style="display: flex; align-items: center; gap: 6px; font-size: 11px; color: #94a3b8; margin-top: 4px; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 6px;">' +
        '<span>🛡️</span>' +
        '<span>Segurança e Transparência CDC / Procon • Nenhuma cobrança indevida</span>' +
    '</div>';

    container.appendChild(toast);

    setTimeout(function() {
        toast.style.opacity = '0';
        toast.style.transform = 'translateX(100%)';
        setTimeout(function() {
            if (toast.parentNode) toast.parentNode.removeChild(toast);
        }, 350);
    }, duration);
}

var _buyCheckInProgress = false;
function handleBuyNowClick(event, btn) {
    if (event) event.preventDefault();
    if (!btn || btn.getAttribute('data-sold-out') === '1' || _buyCheckInProgress) {
        return false;
    }

    <?php if ($product->hasVariants() || !empty($product->attributes['variation_axes'])): ?>
    ensureAutoSelectSingleOrValidVariant();
    var missingAxes = [];
    if (typeof productVariationAxes !== 'undefined' && productVariationAxes) {
        for (var axKey in productVariationAxes) {
            if (!selectedVariationOptions[axKey]) {
                var hasClickableChip = false;
                document.querySelectorAll('.btn-variant-chip').forEach(function(b) {
                    if (b.getAttribute('data-axis') === axKey && !b.disabled && b.getAttribute('data-in-stock') === '1') {
                        hasClickableChip = true;
                    }
                });
                if (hasClickableChip) {
                    missingAxes.push(axKey);
                }
            }
        }
    }
    var needsBuySku = (productVariants && productVariants.length > 0 && !activeProductSku);
    if (missingAxes.length > 0 || needsBuySku) {
        var missingMsg = missingAxes.length > 0 ? ('Por favor, selecione ' + missingAxes.join(' e ') + ' antes de continuar para a compra.') : 'Por favor, selecione as opções de cor e tamanho desejadas.';
        if (typeof showDropToast === 'function') {
            showDropToast({
                title: 'Opções Necessárias',
                message: missingMsg,
                type: 'warning',
                duration: 6500
            });
        }
        var varBox = document.getElementById('product-variants-box');
        if (varBox) {
            varBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            varBox.style.boxShadow = '0 0 16px rgba(240, 208, 96, 0.5)';
            setTimeout(function() { varBox.style.boxShadow = ''; }, 2200);
        }
        return false;
    }
    <?php endif; ?>

    _buyCheckInProgress = true;
    var targetHref = btn.href;
    var origHtml = btn.innerHTML;
    var fbBox = document.getElementById('buy-availability-feedback');
    btn.style.opacity = '0.8';
    btn.innerHTML = '<span>⏳ Verificando estoque...</span>';

    var payload = {
        product_id: <?= (int)($product->id ?? 0) ?>,
        slug: <?= json_encode((string)($product->slug ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        sku: activeProductSku || ''
    };

    fetch(<?= json_encode($baseUrl . '/api/drop/check-availability', JSON_UNESCAPED_SLASHES) ?>, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(payload)
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        _buyCheckInProgress = false;
        if (data && data.available === false) {
            btn.setAttribute('data-sold-out', '1');
            btn.style.opacity = '0.55';
            btn.style.cursor = 'not-allowed';
            btn.style.background = '#334155';
            btn.style.color = '#cbd5e1';
            btn.innerHTML = '<span>Estoque Esgotado</span>';

            var soldOutMsg = data.message || 'O estoque deste produto se esgotou recentemente no fornecedor oficial. Para sua total segurança e transparência (em conformidade com o Código de Defesa do Consumidor e Procon), nenhuma cobrança foi realizada no seu cartão ou Pix.';

            if (typeof showDropToast === 'function') {
                showDropToast({
                    title: 'Produto Esgotado / Indisponível',
                    message: soldOutMsg,
                    type: 'warning',
                    duration: 8500
                });
            }

            if (fbBox) {
                fbBox.style.display = 'block';
                fbBox.style.background = 'rgba(239, 68, 68, 0.14)';
                fbBox.style.border = '1px solid rgba(239, 68, 68, 0.45)';
                fbBox.style.color = '#fca5a5';
                fbBox.textContent = '⚠️ ' + soldOutMsg;
            }
            return;
        }

        if (fbBox && data && typeof data.stock === 'number' && data.stock > 0) {
            fbBox.style.display = 'block';
            fbBox.style.background = 'rgba(16, 185, 129, 0.12)';
            fbBox.style.border = '1px solid rgba(16, 185, 129, 0.35)';
            fbBox.style.color = '#6ee7b7';
            fbBox.textContent = '✅ Estoque atual confirmado: ' + data.stock + ' unidade(s) disponíveis.';
        }

        btn.style.opacity = '1';
        btn.innerHTML = origHtml;
        trackProductAction('buy_click');
        proceedBuyNowWithCartCheck(targetHref);
    })
    .catch(function() {
        _buyCheckInProgress = false;
        btn.style.opacity = '1';
        btn.innerHTML = origHtml;
        trackProductAction('buy_click');
        proceedBuyNowWithCartCheck(targetHref);
    });

    return false;
}

async function proceedBuyNowWithCartCheck(singleCheckoutHref) {
    var base = <?= json_encode($baseUrl) ?>;
    var prodId = <?= (int)($product->id ?? 0) ?>;
    var qtyInput = document.getElementById('product-qty-input');
    var qty = qtyInput ? Math.max(1, parseInt(qtyInput.value || '1', 10) || 1) : 1;
    var sku = typeof activeProductSku === 'string' ? activeProductSku : '';
    try {
        var metaRes = await fetch(base + '/api/cart', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        var meta = await metaRes.json();
        if (meta && meta.csrf_token) {
            var items = (meta.cart && Array.isArray(meta.cart.items)) ? meta.cart.items : [];
            // Se o carrinho está vazio, vai direto ao checkout individual (que oferece Sedex/Expresso + Pix + Cartão)
            if (items.length === 0) {
                window.location.href = singleCheckoutHref;
                return;
            }
            var existingItem = null;
            for (var idx = 0; idx < items.length; idx++) {
                if (parseInt(items[idx].item_id, 10) === prodId && String(items[idx].sku || '') === sku) {
                    existingItem = items[idx];
                    break;
                }
            }
            if (existingItem) {
                // Se o item já estava no carrinho e a quantidade mudou, atualiza antes de ir ao checkout
                if (parseInt(existingItem.quantity || '1', 10) !== qty) {
                    var ufd = new FormData();
                    ufd.append('csrf_token', meta.csrf_token);
                    ufd.append('item_type', String(existingItem.item_type || 'dropship_product'));
                    ufd.append('item_id', String(prodId));
                    ufd.append('sku', sku);
                    ufd.append('quantity', String(qty));
                    await fetch(base + '/api/cart/update', { method: 'POST', body: ufd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                }
            } else {
                var fd = new FormData();
                fd.append('csrf_token', meta.csrf_token);
                fd.append('item_type', 'dropship_product');
                fd.append('item_id', String(prodId));
                fd.append('sku', sku);
                fd.append('quantity', String(qty));
                var addRes = await fetch(base + '/api/cart/add', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                var addData = await addRes.json();
                if (!addData || !addData.success) {
                    if (addData && addData.code === 'scope_conflict') {
                        fd.append('clear_on_conflict', '1');
                        addRes = await fetch(base + '/api/cart/add', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                        addData = await addRes.json();
                    }
                    if (!addData || !addData.success) {
                        var errMsg = (addData && addData.message) ? addData.message : 'Não foi possível adicionar o produto ao carrinho.';
                        if (typeof showDropToast === 'function') {
                            showDropToast({ title: 'Atenção', message: errMsg, type: 'warning', duration: 5000 });
                        }
                        var fbEl = document.getElementById('cart-add-feedback');
                        if (fbEl) {
                            fbEl.style.display = 'block';
                            fbEl.style.background = 'rgba(239, 68, 68, 0.14)';
                            fbEl.style.border = '1px solid rgba(239, 68, 68, 0.4)';
                            fbEl.style.color = '#fecaca';
                            fbEl.textContent = errMsg;
                        }
                        return;
                    }
                }
            }
            window.location.href = base + '/checkout/carrinho';
            return;
        }
    } catch (e) {}
    window.location.href = singleCheckoutHref;
}

function openSizeGuideModal() {
    var modal = document.getElementById('sizeGuideModal');
    if (modal) modal.style.display = 'flex';
}

function closeSizeGuideModal() {
    var modal = document.getElementById('sizeGuideModal');
    if (modal) modal.style.display = 'none';
}

// ========================================================
// 🧭 MANIPULADORES DE ABAS & GUIAS ESTILO ALIEXPRESS
// ========================================================
function handleAeTabClick(targetId) {
    var el = document.getElementById(targetId);
    if (!el) return;

    var tabs = document.querySelectorAll('.ae-nav-tab');
    tabs.forEach(function(t) {
        if (t.getAttribute('data-ae-tab') === targetId) {
            t.classList.add('active');
        } else {
            t.classList.remove('active');
        }
    });

    el.scrollIntoView({ behavior: 'smooth', block: 'start' });

    if (history.pushState) {
        history.pushState(null, null, '#' + targetId);
    } else {
        location.hash = '#' + targetId;
    }
}
window.handleAeTabClick = handleAeTabClick;

// ========================================================
// 📑 MANIPULADOR DE ABAS INTERNAS DE MARKDOWN
// ========================================================
function dsSwitchMarkdownTab(groupId, activeIndex, clickedBtn) {
    var wrapper = document.getElementById(groupId);
    if (!wrapper) return;

    var buttons = wrapper.querySelectorAll('.ds-tab-btn');
    var panes = wrapper.querySelectorAll('.ds-tab-pane');

    buttons.forEach(function(btn, i) {
        if (i === activeIndex) {
            btn.classList.add('active');
            btn.setAttribute('aria-selected', 'true');
            btn.style.background = 'linear-gradient(135deg, #F0D060 0%, #D4AF37 100%)';
            btn.style.color = '#0b0f17';
            btn.style.fontWeight = '700';
            btn.style.boxShadow = '0 4px 12px rgba(212,175,55,0.35)';
        } else {
            btn.classList.remove('active');
            btn.setAttribute('aria-selected', 'false');
            btn.style.background = 'rgba(255,255,255,0.04)';
            btn.style.color = '#94a3b8';
            btn.style.fontWeight = '600';
            btn.style.boxShadow = 'none';
        }
    });

    panes.forEach(function(pane, i) {
        if (i === activeIndex) {
            pane.classList.add('active');
            pane.style.display = 'block';
        } else {
            pane.classList.remove('active');
            pane.style.display = 'none';
        }
    });
}
window.dsSwitchMarkdownTab = dsSwitchMarkdownTab;

// Delegação de eventos de clique para Abas AliExpress e Abas Markdown
document.addEventListener('click', function(e) {
    var aeTab = e.target.closest('.ae-nav-tab');
    if (aeTab) {
        e.preventDefault();
        var targetId = aeTab.getAttribute('data-ae-tab');
        if (targetId) handleAeTabClick(targetId);
        return;
    }

    var mdBtn = e.target.closest('[data-ds-tab-trigger="true"]');
    if (mdBtn) {
        e.preventDefault();
        var grp = mdBtn.getAttribute('data-tab-group');
        var idx = parseInt(mdBtn.getAttribute('data-tab-index'), 10);
        dsSwitchMarkdownTab(grp, idx, mdBtn);
    }
});

// Auto-Scroll para hash e ScrollSpy com IntersectionObserver
window.addEventListener('DOMContentLoaded', function() {
    if (window.location.hash) {
        var rawHash = window.location.hash.substring(1);
        if (['nav-specification', 'nav-description', 'nav-review', 'nav-store', 'nav-moretolove'].indexOf(rawHash) !== -1) {
            setTimeout(function() {
                handleAeTabClick(rawHash);
            }, 300);
        }
    }

    var sections = document.querySelectorAll('.ae-nav-anchor-section');
    if ('IntersectionObserver' in window && sections.length > 0) {
        var observer = new IntersectionObserver(function(entries) {
            entries.forEach(function(entry) {
                if (entry.isIntersecting) {
                    var secId = entry.target.id;
                    var tabs = document.querySelectorAll('.ae-nav-tab');
                    tabs.forEach(function(t) {
                        if (t.getAttribute('data-ae-tab') === secId) {
                            t.classList.add('active');
                        } else {
                            t.classList.remove('active');
                        }
                    });
                }
            });
        }, { threshold: 0.2, rootMargin: '-60px 0px -40% 0px' });

        sections.forEach(function(sec) {
            observer.observe(sec);
        });
    }
});
</script>
<?php if ($isAdult): ?>
<meta name="rating" content="adult">
<div id="ddProductAgeGateModal" style="display: none; position: fixed; inset: 0; background: rgba(2,6,23,0.94); z-index: 99999; align-items: center; justify-content: center; backdrop-filter: blur(12px); padding: 16px;">
    <div role="dialog" aria-modal="true" style="background: #0f172a; border: 1px solid rgba(239,68,68,0.55); border-radius: 16px; padding: 28px 24px; max-width: 440px; width: 100%; text-align: center; box-shadow: 0 24px 60px rgba(0,0,0,0.85); color: #f8fafc; font-family: system-ui, -apple-system, sans-serif;">
        <div style="font-size: 42px; margin-bottom: 12px;">🔞</div>
        <h2 style="color: #fff; font-size: 1.25rem; font-weight: 800; margin: 0 0 10px 0;">Produto Exclusivo para Maiores de 18 Anos</h2>
        <p style="color: #cbd5e1; font-size: 0.9rem; line-height: 1.55; margin: 0 0 22px 0;">
            Este item de <strong>Lingerie / Sex Shop</strong> destina-se exclusivamente a maiores de 18 anos. Você confirma ter 18 anos ou mais para visualizar e comprar?
        </p>
        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
            <button type="button" id="ddProductConfirmAge18" style="background: #ef4444; color: #fff; border: none; padding: 11px 20px; border-radius: 9px; font-weight: 800; cursor: pointer; font-size: 0.9rem;">
                Sim, tenho 18+ anos
            </button>
            <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/loja" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.16); color: #e2e8f0; padding: 11px 18px; border-radius: 9px; text-decoration: none; font-size: 0.9rem; font-weight: 700;">
                Não, voltar à Loja
            </a>
        </div>
    </div>
</div>
<script>
(function () {
    var modal = document.getElementById('ddProductAgeGateModal');
    var btn = document.getElementById('ddProductConfirmAge18');
    var target = document.querySelector('.domain-drop-product-page') || document.querySelector('.product-detail-container') || document.querySelector('main');
    var verified = false;
    try { verified = localStorage.getItem('age_verified_18') === 'true'; } catch(e) {}
    if (modal && !verified) {
        modal.style.display = 'flex';
        if (target) { target.style.filter = 'blur(16px)'; target.style.pointerEvents = 'none'; }
        if (btn) {
            btn.addEventListener('click', function () {
                try { localStorage.setItem('age_verified_18', 'true'); } catch(e) {}
                modal.style.display = 'none';
                if (target) { target.style.filter = ''; target.style.pointerEvents = ''; }
            });
        }
    }
})();
</script>
<?php endif; ?>
