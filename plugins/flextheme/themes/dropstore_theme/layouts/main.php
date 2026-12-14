<?php

declare(strict_types=1);

/**
 * Layout Principal — DropStore White-Label (`dropstore_theme`)
 * 100% desacoplado de marca: consome `$layoutData['brand']` (injetado pelo `store_customizer`)
 * com fallback neutro automático caso o plugin não esteja ativo.
 */

$layoutData = (isset($layoutData) && is_array($layoutData)) ? $layoutData : [];
$brand = (isset($layoutData['brand']) && is_array($layoutData['brand'])) ? $layoutData['brand'] : [];

$storeName = trim((string)($brand['store_name'] ?? 'Minha Loja Oficial')) ?: 'Minha Loja Oficial';
$tagline = trim((string)($brand['tagline'] ?? 'Curadoria Exclusiva & Envio Rastreado'));
$themeMode = (($brand['theme_mode'] ?? 'light') === 'dark') ? 'dark' : 'light';
$primaryColor = preg_match('/^#([a-f0-9]{3}|[a-f0-9]{6})$/i', (string)($brand['primary_color'] ?? ''))
    ? (string)$brand['primary_color']
    : '#111827';
$accentColor = preg_match('/^#([a-f0-9]{3}|[a-f0-9]{6})$/i', (string)($brand['accent_color'] ?? ''))
    ? (string)$brand['accent_color']
    : '#d97706';
$gtmId = strtoupper(trim((string)($brand['gtm_id'] ?? '')));

if (!empty($title)) {
    $seo->setTitle($title);
} elseif ($seo->getTitle() === 'Domain System OS') {
    $seo->setTitle($storeName . ($tagline !== '' ? ' | ' . $tagline : ''))
        ->setDescription($tagline !== '' ? $tagline : ($storeName . ' — Loja online com envio rastreado e pagamento protegido.'));
}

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

$canonicalUrl = rtrim($originUrl, '/') . ($requestPath === '/' ? '' : $requestPath);
if ($currentCat !== '') {
    $canonicalUrl .= '?cat=' . rawurlencode($currentCat);
}

$faviconUrl = trim((string)($brand['favicon_url_resolved'] ?? ($brand['favicon_url'] ?? '')));
$ogImageUrl = trim((string)($brand['og_image_url_resolved'] ?? ($brand['og_image_url'] ?? '')));
$logoUrl = trim((string)($brand['logo_url_resolved'] ?? ($brand['logo_url'] ?? '')));

$seo->setCanonical($canonicalUrl)
    ->addMeta('theme-color', $primaryColor);
if ($faviconUrl !== '') {
    $seo->setFavicon($faviconUrl);
}
if ($currentQ !== '' || $currentSort !== '') {
    $seo->addMeta('robots', 'noindex,follow');
}

$hasSocialCard = method_exists($seo, 'hasSocialCard') ? (bool)$seo->hasSocialCard() : false;
if (!$hasSocialCard) {
    $currentDesc = method_exists($seo, 'getDescription') ? (string)$seo->getDescription() : $tagline;
    $card = [
        'type'        => 'website',
        'locale'      => 'pt_BR',
        'site_name'   => $storeName,
        'title'       => $seo->getTitle(),
        'description' => $currentDesc !== '' ? $currentDesc : $storeName,
        'url'         => $canonicalUrl,
    ];
    if ($ogImageUrl !== '') {
        $card['image'] = preg_match('#^https?://#i', $ogImageUrl) ? $ogImageUrl : (rtrim($originUrl, '/') . '/' . ltrim($ogImageUrl, '/'));
        $card['image_alt'] = $storeName;
    }
    $seo->setSocialCard($card);
}

$hasJsonLd = method_exists($seo, 'hasJsonLd') ? (bool)$seo->hasJsonLd() : false;
if (($requestPath === '/' || !$hasJsonLd) && $originUrl !== '') {
    $cleanOrigin = rtrim($originUrl, '/');
    $org = [
        '@context' => 'https://schema.org',
        '@type'    => 'Organization',
        'name'     => $storeName,
        'url'      => $cleanOrigin,
    ];
    if ($logoUrl !== '') {
        $org['logo'] = preg_match('#^https?://#i', $logoUrl) ? $logoUrl : ($cleanOrigin . '/' . ltrim($logoUrl, '/'));
    }
    $seo->addJsonLd($org);

    if ($requestPath === '/') {
        $seo->addJsonLd([
            '@context'        => 'https://schema.org',
            '@type'           => 'WebSite',
            'name'            => $storeName,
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

$themeDir = dirname(__DIR__);
$seo->enqueueCss($themeDir . '/assets/css/dropstore.css')
    ->enqueueJs($themeDir . '/assets/js/dropstore.js');
?>
<!DOCTYPE html>
<html lang="pt-BR" data-theme="<?= htmlspecialchars($themeMode, ENT_QUOTES, 'UTF-8') ?>">
<head>
    <?php if ($gtmId !== '' && str_starts_with($gtmId, 'GTM-')): ?>
    <script async src="https://www.googletagmanager.com/gtm.js?id=<?= htmlspecialchars($gtmId, ENT_QUOTES, 'UTF-8') ?>"></script>
    <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());</script>
    <?php elseif ($gtmId !== '' && str_starts_with($gtmId, 'G-')): ?>
    <script async src="https://www.googletagmanager.com/gtag/js?id=<?= htmlspecialchars($gtmId, ENT_QUOTES, 'UTF-8') ?>"></script>
    <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','<?= htmlspecialchars($gtmId, ENT_QUOTES, 'UTF-8') ?>');</script>
    <?php endif; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= $seo->generateTags() ?>
    <style>
        :root {
            --ds-primary: <?= htmlspecialchars($primaryColor, ENT_QUOTES, 'UTF-8') ?>;
            --ds-accent: <?= htmlspecialchars($accentColor, ENT_QUOTES, 'UTF-8') ?>;
        }
    </style>
    <?= $seo->renderStyles() ?>
</head>
<body class="ds-body">
    <?php include $themeDir . '/partials/header.php'; ?>

    <main id="ds-main-content" class="ds-main">
        <?= $content ?? '' ?>
    </main>

    <?php include $themeDir . '/partials/footer.php'; ?>
    <?= $seo->renderScripts() ?>
</body>
</html>
