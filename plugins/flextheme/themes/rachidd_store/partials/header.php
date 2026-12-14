<?php

declare(strict_types=1);

$baseUrl = isset($baseUrl) && is_string($baseUrl)
    ? rtrim($baseUrl, '/')
    : (defined('BASE_URL') ? rtrim(BASE_URL, '/') : '');

$layoutData = (isset($layoutData) && is_array($layoutData)) ? $layoutData : [];
$currentUri = (string)($layoutData['request_path'] ?? (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
$currentCat = trim((string)($layoutData['current_cat'] ?? ($_GET['cat'] ?? '')));
$currentQ = trim((string)($layoutData['current_q'] ?? ($_GET['q'] ?? '')));
$currentSort = trim((string)($layoutData['current_sort'] ?? ($_GET['sort'] ?? '')));
$currentDeptCode = trim((string)($layoutData['current_dept_code'] ?? ($currentCat !== '' ? strtolower($currentCat) : '')));

$customerLoggedId = (int)($layoutData['customer_id'] ?? 0);
$customerLoggedName = (string)($layoutData['customer_name'] ?? '');
$headerCsrfToken = (string)($layoutData['csrf_token'] ?? '');
$headerIsAdmin = (bool)($layoutData['is_admin'] ?? false);

$defaultDepartments = [
    ['code' => 'tech', 'name' => 'Eletrônicos & Telefonia', 'icon' => '📱'],
    ['code' => 'smartwatch', 'name' => 'Relógios & Smartwatches', 'icon' => '⌚'],
    ['code' => 'home', 'name' => 'Casa, Iluminação & Eletro', 'icon' => '🏠'],
    ['code' => 'tools', 'name' => 'Ferramentas & Utilidades', 'icon' => '🛠️'],
    ['code' => 'beauty', 'name' => 'Beleza, Saúde & Maquiagem', 'icon' => '✨'],
    ['code' => 'pets', 'name' => 'Pet Shop', 'icon' => '🐾'],
    ['code' => 'auto', 'name' => 'Peças & Acessórios Automotivos', 'icon' => '🚗'],
    ['code' => 'fashion', 'name' => 'Roupas, Bolsas & Calçados', 'icon' => '👗'],
    ['code' => 'fitness', 'name' => 'Moda Fitness, Leggings & Academia', 'icon' => '🏃‍♀️'],
    ['code' => 'lingerie', 'name' => 'Roupa Íntima & Pijamas', 'icon' => '👙'],
];

$visibleDepartments = null;
if (isset($layoutData['visible_departments']) && is_array($layoutData['visible_departments']) && $layoutData['visible_departments'] !== []) {
    $visibleDepartments = $layoutData['visible_departments'];
} elseif (class_exists(\DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontDepartmentVisibilityService::class)) {
    try {
        $visibleDepartments = (new \DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontDepartmentVisibilityService())->getVisibleDepartments();
    } catch (\Throwable $e) {
        $visibleDepartments = null;
    }
}
if (!is_array($visibleDepartments) || $visibleDepartments === []) {
    $visibleDepartments = $defaultDepartments;
}
?>
<!-- Top Utility Bar (Marketplace Internacional) -->
<div style="background: #06090e; border-bottom: 1px solid rgba(212, 175, 55, 0.15); font-size: 11px; color: #94a3b8; padding: 6px 0;">
    <div class="container" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <span style="color: #F0D060; font-weight: 600;">✨ O Gênio das Ofertas Internacionais</span>
            <span style="opacity: 0.4;">|</span>
            <span class="hide-mobile">🚚 Envio com código rastreado para todo o Brasil</span>
        </div>
        <div style="display: flex; align-items: center; gap: 14px;">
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
            $activeCur = $i18nData !== null ? strtoupper((string)($i18nData['currency'] ?? 'BRL')) : 'BRL';
            $activeSym = $i18nData !== null ? (string)($i18nData['currency_symbol'] ?? 'R$') : 'R$';
            $switchUrl = $i18nData !== null ? $safeNavUrl((string)($i18nData['switch_url'] ?? '/i18n/switch')) : '';
            $enabledCurs = ($i18nData !== null && is_array($i18nData['enabled_currencies'] ?? null))
                ? array_map('strtoupper', array_map('strval', $i18nData['enabled_currencies']))
                : ['BRL', 'EUR', 'USD'];
            $currentReqUri = $safeNavUrl((string)($layoutData['request_path'] ?? ($_SERVER['REQUEST_URI'] ?? '/'))) ?: '/';
            $allI18nOpts = [
                'BRL' => ['loc' => 'pt-BR', 'cur' => 'BRL', 'lbl' => '🇧🇷 PT • BRL (R$)'],
                'EUR' => ['loc' => 'es-ES', 'cur' => 'EUR', 'lbl' => '🇪🇸 ES • EUR (€)'],
                'GBP' => ['loc' => 'en-US', 'cur' => 'GBP', 'lbl' => '🇬🇧 EN • GBP (£)'],
                'USD' => ['loc' => 'en-US', 'cur' => 'USD', 'lbl' => '🇺🇸 EN • USD ($)'],
            ];
            $visibleI18nOpts = array_values(array_filter(
                $allI18nOpts,
                static fn (array $o): bool => in_array($o['cur'], $enabledCurs, true)
            ));
            ?>
            <?php if ($i18nData !== null && $switchUrl !== '' && count($visibleI18nOpts) > 1): ?>
                <details style="position: relative; display: inline-block;">
                    <summary style="list-style: none; cursor: pointer; display: flex; align-items: center; gap: 5px; background: rgba(255,255,255,0.06); padding: 2px 9px; border-radius: 10px; border: 1px solid rgba(212,175,55,0.35); color: #fff; font-weight: 600;" title="Alterar Idioma e Moeda">
                        <span>🌐</span>
                        <span><?= htmlspecialchars($activeCur . ' (' . $activeSym . ')', ENT_QUOTES, 'UTF-8') ?></span>
                        <span style="font-size: 10px; opacity: 0.8;">▾</span>
                    </summary>
                    <div style="position: absolute; right: 0; top: calc(100% + 6px); min-width: 175px; background: #141a24; border: 1px solid rgba(212,175,55,0.4); border-radius: 10px; padding: 6px; box-shadow: 0 12px 28px rgba(0,0,0,0.45); z-index: 9999; display: grid; gap: 4px;">
                        <?php
                        foreach ($visibleI18nOpts as $opt):
                            $optUrl = $baseUrl . $switchUrl . '?locale=' . rawurlencode($opt['loc']) . '&currency=' . rawurlencode($opt['cur']) . '&redirect=' . rawurlencode($currentReqUri);
                            $isOptActive = ($activeCur === $opt['cur']);
                        ?>
                            <a href="<?= htmlspecialchars($optUrl, ENT_QUOTES, 'UTF-8') ?>" rel="nofollow" style="display: block; padding: 6px 10px; border-radius: 7px; text-decoration: none; font-size: 12px; font-weight: 700; color: <?= $isOptActive ? '#0b0f17' : '#e2e8f0' ?>; background: <?= $isOptActive ? '#D4AF37' : 'transparent' ?>;">
                                <?= htmlspecialchars($opt['lbl'], ENT_QUOTES, 'UTF-8') ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php else: ?>
                <div style="display: flex; align-items: center; gap: 5px; background: rgba(255,255,255,0.05); padding: 2px 8px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.1);" title="Moeda e Região">
                    <span>🌐</span>
                    <span style="color: #fff; font-weight: 600;"><?= htmlspecialchars($activeCur . ' (' . $activeSym . ')', ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>
            <a href="<?= $baseUrl ?>/meus-pedidos" rel="nofollow" class="utility-link">Meus Pedidos</a>
            <a href="<?= $baseUrl ?>/rastrear" rel="nofollow" class="utility-link">Rastrear</a>
            <?php
            $navExtensions = (isset($layoutData['nav_extensions']) && is_array($layoutData['nav_extensions']))
                ? $layoutData['nav_extensions']
                : [];
            ?>
            <?php if ($headerIsAdmin): ?>
                <a href="<?= $baseUrl ?>/admin/dropship" style="color: #D4AF37; text-decoration: none; font-weight: 600;">Seller</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Main Header -->
<header class="site-header">
    <div class="container">
        
        <!-- Row 1: Logo & Brand + Right Action Buttons (Totalmente responsivos) -->
        <div class="header-top-row">
            <a href="<?= $baseUrl ?>/" class="header-logo-wrap">
                <img src="<?= $baseUrl ?>/assets/img/site-home/logo-lampada.svg" alt="RachidD Lâmpada de Aladim" width="44" height="44" fetchpriority="high" decoding="async" class="header-logo-img">
                <div>
                    <div class="header-logo-title">
                        Rachid<span style="background: linear-gradient(135deg, #FFE082 0%, #D4AF37 50%, #B8962E 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">D.com</span>
                    </div>
                    <div class="header-logo-sub">
                        Curadoria &amp; Ofertas
                    </div>
                </div>
            </a>

            <!-- Right Quick Actions: Responsivos e compactos para nunca quebrar a linha -->
            <div class="header-actions">
                <a href="<?= $baseUrl ?>/#desejos" class="btn-desejos">
                    <span>✨</span>
                    <span class="btn-label-text">Desejos do Dia</span>
                </a>
                <?php
                foreach ($navExtensions as $navExt):
                    if (!is_array($navExt) || empty($navExt['label']) || empty($navExt['url'])) {
                        continue;
                    }
                    $cleanExtUrl = $safeNavUrl((string)$navExt['url']);
                    if ($cleanExtUrl === '') {
                        continue;
                    }
                    $extHref = htmlspecialchars($cleanExtUrl, ENT_QUOTES, 'UTF-8');
                    $extLbl = htmlspecialchars((string)$navExt['label'], ENT_QUOTES, 'UTF-8');
                    $extIcon = !empty($navExt['icon']) ? htmlspecialchars((string)$navExt['icon'], ENT_QUOTES, 'UTF-8') : '✍️';
                ?>
                    <a href="<?= $extHref ?>" class="btn-desejos" title="<?= $extLbl ?>">
                        <span><?= $extIcon ?></span>
                        <span class="btn-label-text"><?= $extLbl ?></span>
                    </a>
                <?php endforeach; ?>
                <?php if ($customerLoggedId > 0): ?>
                    <a href="<?= $baseUrl ?>/meus-pedidos#meus-pedidos" rel="nofollow" class="btn-desejos" title="Meus Pedidos (Pendentes, Pagos e Cancelados)">
                        <span>📦</span>
                        <span class="btn-label-text">Meus Pedidos</span>
                    </a>
                    <a href="<?= $baseUrl ?>/minha-conta" rel="nofollow" class="btn-desejos" title="Minha Conta e Endereço">
                        <span>👤</span>
                        <span class="btn-label-text"><?= htmlspecialchars(explode(' ', trim($customerLoggedName))[0] ?: 'Conta', ENT_QUOTES, 'UTF-8') ?></span>
                    </a>
                <?php else: ?>
                    <a href="<?= $baseUrl ?>/meus-pedidos" rel="nofollow" class="btn-desejos" title="Acompanhar Meus Pedidos">
                        <span>📦</span>
                        <span class="btn-label-text">Meus Pedidos</span>
                    </a>
                    <a href="<?= $baseUrl ?>/cadastro" rel="nofollow" class="btn-desejos" title="Criar Conta Grátis">
                        <span>👤</span>
                        <span class="btn-label-text">Cadastrar</span>
                    </a>
                    <a href="<?= $baseUrl ?>/entrar" rel="nofollow" class="btn-desejos" title="Acessar Minha Conta">
                        <span>🔐</span>
                        <span class="btn-label-text">Acessar</span>
                    </a>
                <?php endif; ?>
                <a href="<?= $baseUrl ?>/carrinho" rel="nofollow" class="btn-desejos" title="Meu Carrinho de Compras" style="position: relative;">
                    <span>🛒</span>
                    <span class="btn-label-text">Carrinho</span>
                    <span id="headerCartBadge" class="header-cart-badge" style="display: none;">0</span>
                </a>
                <a href="<?= $baseUrl ?>/loja" class="btn-loja">
                    <span>🛍️</span>
                    <span class="btn-label-text">Ver Loja</span>
                </a>
            </div>

            <!-- Toggle Hambúrguer Mobile / Tablet (substitui os botões laterais para não vazar da tela) -->
            <button type="button" id="btnMobileHeaderToggle" class="btn-mobile-actions-toggle" aria-label="Abrir menu e conta" aria-expanded="false" aria-controls="catDrawerPanel">
                <span style="font-size: 16px; line-height: 1;">☰</span>
                <span>Menu</span>
            </button>
        </div>

        <!-- Row 2: Barra de Busca Oficial Ampla e Responsiva (Sem encurtamento!) -->
        <div class="header-search-row">
            <form action="<?= $baseUrl ?>/loja" method="GET" class="header-search-form">
                <input type="text" name="q" value="<?= htmlspecialchars($currentQ) ?>" placeholder="O que o Gênio pode encontrar para você hoje? Digite o produto..." class="header-search-input">
                <button type="submit" class="header-search-btn">
                    <span>🔍</span>
                    <span>Buscar</span>
                </button>
            </form>
        </div>

        <!-- Row 3: Barra de Filtragem com Botão Hambúrguer / Lapela Popup -->
        <div class="header-filter-strip">
            <!-- Botão Toggle / Hambúrguer que abre a Lapela de Categorias -->
            <button type="button" id="btnToggleCatDrawer" class="btn-toggle-hamburguer" aria-label="Abrir Categorias e Filtros" aria-expanded="false" aria-controls="catDrawerPanel">
                <span class="icon-bar">☰</span>
                <span>Departamentos & Categorias</span>
                <span style="font-size: 11px; opacity: 0.8;">▾</span>
            </button>

            <!-- Quick Chips Rápidos com Botões Deslizantes (Esquerda / Direita) -->
            <div class="header-chips-carousel">
                <button type="button" id="btnChipsScrollLeft" class="chips-nav-btn" aria-label="Deslizar categorias para a esquerda" title="Anterior">‹</button>
                <div class="header-quick-chips" id="headerQuickChipsTrack">
                    <a href="<?= $baseUrl ?>/loja" class="<?= (empty($currentCat) && empty($currentSort)) ? 'active' : '' ?>">🔥 Super Ofertas</a>
                    <?php foreach ($visibleDepartments as $deptItem):
                        $dCode = (string)($deptItem['code'] ?? '');
                        $dName = (string)($deptItem['name'] ?? '');
                        if ($dName === '') continue;
                        $isActiveChip = ($currentDeptCode !== '' && $currentDeptCode === $dCode)
                            || ($currentCat !== '' && strcasecmp($currentCat, $dName) === 0);
                    ?>
                        <a href="<?= $baseUrl ?>/loja?cat=<?= urlencode($dName) ?>" class="<?= $isActiveChip ? 'active' : '' ?>"><?= htmlspecialchars($dName, ENT_QUOTES, 'UTF-8') ?></a>
                    <?php endforeach; ?>
                    <a href="<?= $baseUrl ?>/loja?sort=sales" class="<?= ($currentSort === 'sales') ? 'active' : '' ?>">🏆 Mais Vendidos</a>
                </div>
                <button type="button" id="btnChipsScrollRight" class="chips-nav-btn" aria-label="Deslizar categorias para a direita" title="Próximo">›</button>
            </div>
        </div>
    </div>
</header>

<!-- LAPELA / POPUP DRAWER LATERAL DE CATEGORIAS & DEPARTAMENTOS -->
<div id="catDrawerOverlay" class="cat-drawer-overlay" aria-hidden="true"></div>
<aside id="catDrawerPanel" class="cat-drawer-panel" role="dialog" aria-modal="true" aria-label="Menu de Departamentos e Categorias" inert>
    <div class="cat-drawer-header">
        <div style="display: flex; align-items: center; gap: 10px;">
            <span style="font-size: 22px;">🧞</span>
            <div>
                <div style="font-size: 11px; font-weight: 700; color: #F0D060; text-transform: uppercase; letter-spacing: 1px;">Menu de Ofertas</div>
                <div style="font-size: 15px; font-weight: 800; color: #fff;">Departamentos & Filtros</div>
            </div>
        </div>
        <button type="button" id="btnCloseCatDrawer" class="cat-drawer-close" aria-label="Fechar Menu">✕</button>
    </div>

    <!-- Acesso Rápido: Loja & Conta do Cliente (visível no menu toggle/hambúrguer) -->
    <div class="drawer-account-block">
        <div style="font-size: 11px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.6px; margin-bottom: 2px;">
            Conta &amp; Navegação Rápida
        </div>
        <div class="drawer-account-grid">
            <a href="<?= $baseUrl ?>/loja" class="drawer-action-btn primary">🛍️ Ver Loja Oficial</a>
            <a href="<?= $baseUrl ?>/carrinho" rel="nofollow" class="drawer-action-btn">🛒 Meu Carrinho <span id="drawerCartBadge" class="header-cart-badge" style="display: none; margin-left: 4px;">0</span></a>
            <a href="<?= $baseUrl ?>/meus-pedidos#meus-pedidos" rel="nofollow" class="drawer-action-btn">📦 Meus Pedidos</a>
            <?php if ($customerLoggedId > 0): ?>
                <a href="<?= $baseUrl ?>/minha-conta" rel="nofollow" class="drawer-action-btn">👤 <?= htmlspecialchars(explode(' ', trim($customerLoggedName))[0] ?: 'Minha Conta', ENT_QUOTES, 'UTF-8') ?></a>
                <form method="POST" action="<?= $baseUrl ?>/sair" class="drawer-logout-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($headerCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <button type="submit" class="drawer-action-btn">🚪 Sair</button>
                </form>
            <?php else: ?>
                <a href="<?= $baseUrl ?>/cadastro" rel="nofollow" class="drawer-action-btn">👤 Cadastrar</a>
                <a href="<?= $baseUrl ?>/entrar" rel="nofollow" class="drawer-action-btn">🔐 Acessar</a>
            <?php endif; ?>
            <a href="<?= $baseUrl ?>/#desejos" class="drawer-action-btn">✨ Desejos</a>
            <a href="<?= $baseUrl ?>/rastrear" rel="nofollow" class="drawer-action-btn">📦 Rastrear</a>
            <?php
            foreach ($navExtensions as $navExt):
                if (!is_array($navExt) || empty($navExt['label']) || empty($navExt['url'])) {
                    continue;
                }
                $cleanExtUrl = $safeNavUrl((string)$navExt['url']);
                if ($cleanExtUrl === '') {
                    continue;
                }
                $extHref = htmlspecialchars($cleanExtUrl, ENT_QUOTES, 'UTF-8');
                $extLbl = htmlspecialchars((string)$navExt['label'], ENT_QUOTES, 'UTF-8');
                $extIcon = !empty($navExt['icon']) ? (htmlspecialchars((string)$navExt['icon'], ENT_QUOTES, 'UTF-8') . ' ') : '✍️ ';
            ?>
                <a href="<?= $extHref ?>" class="drawer-action-btn"><?= $extIcon . $extLbl ?></a>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="cat-drawer-list">
        <!-- Todas as Categorias -->
        <a href="<?= $baseUrl ?>/loja#produtos" class="cat-drawer-item <?= (empty($currentCat) && empty($currentSort)) ? 'active' : '' ?>">
            <div style="display: flex; align-items: center;">
                <span class="item-icon">🌐</span>
                <span>Todas as Categorias (Ver Tudo)</span>
            </div>
            <span>➔</span>
        </a>

        <!-- Mais Vendidos -->
        <a href="<?= $baseUrl ?>/loja?sort=sales#produtos" class="cat-drawer-item <?= ($currentSort === 'sales' && empty($currentCat)) ? 'active' : '' ?>">
            <div style="display: flex; align-items: center;">
                <span class="item-icon">🏆</span>
                <span>Mais Vendidos (Best Sellers)</span>
            </div>
            <span>➔</span>
        </a>

        <!-- Departamentos Dinâmicos (controlados pelas Configurações do DomainDrop) -->
        <?php foreach ($visibleDepartments as $deptItem):
            $dCode = (string)($deptItem['code'] ?? '');
            $dName = (string)($deptItem['name'] ?? '');
            $dIcon = (string)($deptItem['icon'] ?? '🏷️');
            if ($dName === '') continue;
            $isActiveDrawer = ($currentDeptCode !== '' && $currentDeptCode === $dCode)
                || ($currentCat !== '' && strcasecmp($currentCat, $dName) === 0);
        ?>
            <a href="<?= $baseUrl ?>/loja?cat=<?= urlencode($dName) ?>#produtos" class="cat-drawer-item <?= $isActiveDrawer ? 'active' : '' ?>">
                <div style="display: flex; align-items: center;">
                    <span class="item-icon"><?= htmlspecialchars($dIcon, ENT_QUOTES, 'UTF-8') ?></span>
                    <span><?= htmlspecialchars($dName, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <span>➔</span>
            </a>
        <?php endforeach; ?>
    </div>
</aside>
