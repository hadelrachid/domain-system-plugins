<?php

declare(strict_types=1);

if (!empty($title)) {
    $seo->setTitle($title);
} elseif ($seo->getTitle() === 'Domain System OS') {
    $seo->setTitle('RachidD.com | Curadoria Inteligente & Ofertas Selecionadas')
        ->setDescription('Descubra produtos selecionados com curadoria especializada na RachidD.com. Envio direto de centros parceiros no Brasil e no exterior, rastreamento oficial e pagamento protegido com Pix, Cartão, Mercado Pago, Stripe e PayPal.');
}

$layoutData = (isset($layoutData) && is_array($layoutData)) ? $layoutData : [];
$baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
$originUrl = trim((string)($layoutData['origin_url'] ?? ''));
if ($originUrl === '') {
    if (preg_match('#^https?://#i', $baseUrl)) {
        $originUrl = $baseUrl;
    } else {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        $originUrl = $host !== '' ? ($scheme . '://' . $host . $baseUrl) : $baseUrl;
    }
}

$requestPath = (string)($layoutData['request_path'] ?? (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
$currentCat = trim((string)($layoutData['current_cat'] ?? ($_GET['cat'] ?? '')));
$currentQ = trim((string)($layoutData['current_q'] ?? ($_GET['q'] ?? '')));
$currentSort = trim((string)($layoutData['current_sort'] ?? ($_GET['sort'] ?? '')));

$existingCanonical = method_exists($seo, 'getCanonical') ? trim((string)$seo->getCanonical()) : '';
$canonicalUrl = $existingCanonical;
if ($existingCanonical === '') {
    $canonicalUrl = rtrim($originUrl, '/') . ($requestPath === '/' ? '' : $requestPath);
    if ($currentCat !== '' && $requestPath === '/loja') {
        $canonicalUrl .= '?cat=' . rawurlencode($currentCat);
    }
    $seo->setCanonical($canonicalUrl);
}

$seo->setFavicon($baseUrl . '/assets/img/site-home/logo-lampada.svg')
    ->addMeta('theme-color', '#06090e');

if ($currentQ !== '' || $currentSort !== '') {
    $seo->addMeta('robots', 'noindex,follow');
}

// Fallback automático de OpenGraph / Twitter Cards para páginas que não definiram um card específico
$assetOrigin = rtrim($originUrl !== '' ? $originUrl : $baseUrl, '/');
$defaultLogoAbs = $assetOrigin . '/assets/img/site-home/logo-lampada.svg';
$defaultOgImageAbs = $assetOrigin . '/assets/img/og-default.jpg';
$hasSocialCard = method_exists($seo, 'hasSocialCard') ? (bool)$seo->hasSocialCard() : false;
if (!$hasSocialCard) {
    $currentDesc = method_exists($seo, 'getDescription') ? (string)$seo->getDescription() : '';
    $seo->setSocialCard([
        'type'         => 'website',
        'locale'       => 'pt_BR',
        'site_name'    => 'RachidD.com',
        'title'        => $seo->getTitle(),
        'description'  => $currentDesc !== '' ? $currentDesc : 'Produtos selecionados com curadoria especializada na RachidD.com. Envio rastreado Brasil e Global e pagamento protegido.',
        'url'          => $canonicalUrl,
        'image'        => $defaultOgImageAbs,
        'image_type'   => 'image/jpeg',
        'image_width'  => 1200,
        'image_height' => 630,
        'image_alt'    => 'RachidD.com — Curadoria Especializada & Ofertas Selecionadas',
    ]);
}

// Schema.org Organization + WebSite (SearchAction) na Home e como fallback institucional
$hasJsonLd = method_exists($seo, 'hasJsonLd') ? (bool)$seo->hasJsonLd() : false;
if (($requestPath === '/' || !$hasJsonLd) && $originUrl !== '') {
    $cleanOrigin = rtrim($originUrl, '/');
    $seo->addJsonLd([
        '@context' => 'https://schema.org',
        '@type'    => 'Organization',
        'name'     => 'RachidD.com',
        'url'      => $cleanOrigin,
        'logo'     => $defaultLogoAbs,
    ]);
    if ($requestPath === '/') {
        $seo->addJsonLd([
            '@context'        => 'https://schema.org',
            '@type'           => 'WebSite',
            'name'            => 'RachidD.com',
            'url'             => $cleanOrigin,
            'potentialAction' => [
                '@type'       => 'SearchAction',
                'target'      => [
                    '@type'       => 'EntryPoint',
                    'urlTemplate' => $cleanOrigin . '/loja?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ]);
    }
}

// Registra os arquivos CSS e JS do tema no AssetPipeline do DomainSEO
$themeDir = dirname(__DIR__);
$seo->enqueueCss($themeDir . '/assets/css/hero-stars.css')
    ->enqueueCss($themeDir . '/assets/css/theme-rachidd.css')
    ->enqueueJs($themeDir . '/assets/js/theme-rachidd.js');

$googleFontsHref = 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Fira+Code:wght@600;700&display=optional';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <!-- Google Tag (GTM-M7G6LHQM) -->
    <script async src="https://www.googletagmanager.com/gtm.js?id=GTM-M7G6LHQM"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
    </script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= $seo->generateTags() ?>
    
    <!-- Preload da imagem LCP (Lâmpada Hero) para eliminação de atraso mobile -->
    <link rel="preload" as="image" href="<?= $baseUrl ?>/assets/img/site-home/logo-lampada.svg" fetchpriority="high">

    <!-- Modern Fonts com Preconnect + Carregamento Não-Bloqueante (PageSpeed FCP/LCP) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="<?= $googleFontsHref ?>">
    <link href="<?= $googleFontsHref ?>" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="<?= $googleFontsHref ?>" rel="stylesheet"></noscript>
    
    <!-- CSS Otimizado e Minificado pelo DomainSEO AssetPipeline -->
    <?= $seo->renderCssTags() ?>
</head>
<body data-base-url="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>">

    <?php require __DIR__ . '/../partials/header.php'; ?>

    <main>
        <?= $content ?>
    </main>

    <?php require __DIR__ . '/../partials/footer.php'; ?>

    <!-- JavaScript Otimizado com carregamento não-bloqueante (defer) -->
    <?= $seo->renderJsTags() ?>

</body>
</html>
