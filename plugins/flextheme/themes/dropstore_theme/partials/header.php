<?php

declare(strict_types=1);

$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
$brand = (isset($layoutData['brand']) && is_array($layoutData['brand'])) ? $layoutData['brand'] : [];

$storeName = trim((string)($brand['store_name'] ?? 'Minha Loja Oficial')) ?: 'Minha Loja Oficial';
$logoUrl = trim((string)($brand['logo_url_resolved'] ?? ($brand['logo_url'] ?? '')));
$topBarText = trim((string)($brand['top_bar_text'] ?? '🚚 Envio Rastreado para todo o Brasil • Pagamento 100% Protegido'));
$customLinks = is_array($brand['custom_header_links'] ?? null) ? $brand['custom_header_links'] : [];
$currentQ = trim((string)($layoutData['current_q'] ?? ($_GET['q'] ?? '')));

// Departamentos habilitados dinamicamente pelo DomainDrop (opcional / desacoplado)
$departments = [];
if (class_exists(\DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontDepartmentVisibilityService::class)) {
    try {
        $root = defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 5);
        $visSvc = new \DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontDepartmentVisibilityService(
            configFile: $root . '/config/plugins/domain_drop.json'
        );
        $departments = array_slice($visSvc->getVisibleDepartments(), 0, 7);
    } catch (\Throwable $e) {
        $departments = [];
    }
}
?>
<?php
$safeNavUrl = static function (string $u): string {
    $u = trim($u);
    if ($u === '' || preg_match('/[\x00-\x1F\x7F]/', $u) === 1) {
        return '';
    }
    if (preg_match('#^https?://#i', $u) === 1) {
        return $u;
    }
    if (str_starts_with($u, '/') && !str_starts_with($u, '//') && !str_starts_with($u, '/\\')) {
        return $u;
    }
    return '';
};
$i18nData = (isset($layoutData['i18n']) && is_array($layoutData['i18n'])) ? $layoutData['i18n'] : null;
$activeCur = $i18nData !== null ? strtoupper((string)($i18nData['currency'] ?? 'BRL')) : '';
$activeSym = $i18nData !== null ? (string)($i18nData['currency_symbol'] ?? '') : '';
$switchUrl = $i18nData !== null ? $safeNavUrl((string)($i18nData['switch_url'] ?? '/i18n/switch')) : '';
$enabledCurs = ($i18nData !== null && is_array($i18nData['enabled_currencies'] ?? null))
    ? array_map('strtoupper', array_map('strval', $i18nData['enabled_currencies']))
    : ['BRL', 'EUR', 'USD'];
$currentReqUri = $safeNavUrl((string)($layoutData['request_path'] ?? ($_SERVER['REQUEST_URI'] ?? '/'))) ?: '/';
$visibleI18nOpts = array_values(array_filter([
    ['loc' => 'pt-BR', 'cur' => 'BRL', 'lbl' => '🇧🇷 PT • BRL (R$)'],
    ['loc' => 'es-ES', 'cur' => 'EUR', 'lbl' => '🇪🇸 ES • EUR (€)'],
    ['loc' => 'en-US', 'cur' => 'GBP', 'lbl' => '🇬🇧 EN • GBP (£)'],
    ['loc' => 'en-US', 'cur' => 'USD', 'lbl' => '🇺🇸 EN • USD ($)'],
], static fn (array $o): bool => in_array($o['cur'], $enabledCurs, true)));
?>
<?php if ($topBarText !== '' || $i18nData !== null): ?>
<div class="ds-topbar">
    <div class="ds-container ds-topbar-inner" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
        <span><?= $esc($topBarText) ?></span>
        <?php if ($i18nData !== null && $switchUrl !== '' && count($visibleI18nOpts) > 1): ?>
            <details style="position: relative; display: inline-block;">
                <summary style="list-style: none; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; padding: 2px 9px; border-radius: 99px; border: 1px solid rgba(255,255,255,0.28); font-size: 12px; font-weight: 700;">
                    <span>🌐 <?= $esc($activeCur . ' (' . $activeSym . ')') ?> ▾</span>
                </summary>
                <div style="position: absolute; right: 0; top: calc(100% + 6px); min-width: 170px; background: #0f172a; border: 1px solid rgba(255,255,255,0.2); border-radius: 10px; padding: 6px; box-shadow: 0 12px 26px rgba(0,0,0,0.4); z-index: 9999; display: grid; gap: 4px;">
                    <?php
                    foreach ($visibleI18nOpts as $opt):
                        $optUrl = $baseUrl . $switchUrl . '?locale=' . rawurlencode($opt['loc']) . '&currency=' . rawurlencode($opt['cur']) . '&redirect=' . rawurlencode($currentReqUri);
                        $isAct = ($activeCur === $opt['cur']);
                    ?>
                        <a href="<?= $esc($optUrl) ?>" style="display: block; padding: 6px 10px; border-radius: 7px; text-decoration: none; font-size: 12px; font-weight: 700; color: <?= $isAct ? '#0f172a' : '#f8fafc' ?>; background: <?= $isAct ? '#f59e0b' : 'transparent' ?>;">
                            <?= $esc($opt['lbl']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<header class="ds-header">
    <div class="ds-container ds-header-main">
        <a href="<?= $esc($baseUrl ?: '/') ?>" class="ds-brand-link" aria-label="<?= $esc($storeName) ?>">
            <?php $safeLogoUrl = $safeNavUrl($logoUrl); ?>
            <?php if ($safeLogoUrl !== ''): ?>
                <img src="<?= $esc($safeLogoUrl) ?>" alt="<?= $esc($storeName) ?>" width="40" height="40" fetchpriority="high" decoding="async" class="ds-brand-logo">
            <?php endif; ?>
            <span class="ds-brand-name"><?= $esc($storeName) ?></span>
        </a>

        <form action="<?= $esc($baseUrl) ?>/loja" method="GET" class="ds-search-form" role="search">
            <input type="search" name="q" value="<?= $esc($currentQ) ?>" placeholder="Buscar produtos..." aria-label="Buscar produtos" class="ds-search-input">
            <button type="submit" class="ds-search-btn" aria-label="Pesquisar">Buscar</button>
        </form>

        <div class="ds-header-actions">
            <a href="<?= $esc($baseUrl) ?>/rastrear" class="ds-action-link">Rastrear</a>
            <a href="<?= $esc($baseUrl) ?>/minha-conta" class="ds-action-link">Conta</a>
            <a href="<?= $esc($baseUrl) ?>/carrinho" class="ds-cart-btn" aria-label="Carrinho de compras">🛒 Carrinho</a>
            <button type="button" class="ds-mobile-toggle" id="dsMobileToggle" aria-expanded="false" aria-controls="dsNavBar" aria-label="Abrir menu">☰</button>
        </div>
    </div>

    <nav class="ds-nav" id="dsNavBar" aria-label="Navegação principal">
        <div class="ds-container ds-nav-inner">
            <a href="<?= $esc($baseUrl ?: '/') ?>" class="ds-nav-link">Início</a>
            <a href="<?= $esc($baseUrl) ?>/loja" class="ds-nav-link">Catálogo</a>
            <?php foreach ($departments as $dept): ?>
                <?php
                $dName = (string)($dept['name'] ?? ($dept['label'] ?? ''));
                if ($dName === '') {
                    continue;
                }
                ?>
                <a href="<?= $esc($baseUrl . '/loja?cat=' . rawurlencode($dName)) ?>" class="ds-nav-link"><?= $esc($dName) ?></a>
            <?php endforeach; ?>
            <?php
            $navExtensions = (isset($layoutData['nav_extensions']) && is_array($layoutData['nav_extensions']))
                ? $layoutData['nav_extensions']
                : [];
            foreach ($navExtensions as $navExt):
                if (!is_array($navExt) || empty($navExt['label']) || empty($navExt['url'])) {
                    continue;
                }
                $extHref = $safeNavUrl((string)$navExt['url']);
                if ($extHref === '') {
                    continue;
                }
                $extIcon = !empty($navExt['icon']) ? ((string)$navExt['icon'] . ' ') : '';
            ?>
                <a href="<?= $esc($extHref) ?>" class="ds-nav-link"><?= $esc($extIcon . (string)$navExt['label']) ?></a>
            <?php endforeach; ?>
            <?php foreach ($customLinks as $lnk): ?>
                <?php
                $lbl = trim((string)($lnk['label'] ?? ''));
                $href = $safeNavUrl((string)($lnk['url'] ?? ''));
                if ($lbl === '' || $href === '') {
                    continue;
                }
                $resolvedHref = str_starts_with($href, '/') ? ($baseUrl . $href) : $href;
                ?>
                <a href="<?= $esc($resolvedHref) ?>" class="ds-nav-link"><?= $esc($lbl) ?></a>
            <?php endforeach; ?>
        </div>
    </nav>
</header>
