<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_theme_studio\Services;

use DomainSystem\Plugins\domain_theme_studio\Contracts\ThemeDraftWorkspaceInterface;
use DomainSystem\Plugins\domain_theme_studio\Contracts\ThemeSecurityGuardInterface;
use InvalidArgumentException;

/**
 * Compilador LEGO de Temas (SRP):
 * Converte um Blueprint JSON (`domain_theme.blueprint.v1`) em um tema completo,
 * particionado (header, footer, layout, home, CSS mobile-first e JS) e seguro.
 */
final class ThemeBlueprintCompilerService
{
    public function __construct(
        private readonly ThemeDraftWorkspaceInterface $workspace,
        private readonly ThemeSecurityGuardInterface $guard
    ) {
    }

    /**
     * @param array<string, mixed> $blueprint
     * @return array<string, mixed>
     */
    public function compile(array $blueprint, string $actorHash = 'system'): array
    {
        $slug = strtolower(trim((string)($blueprint['slug'] ?? ($blueprint['theme_slug'] ?? ''))));
        if ($slug === '') {
            throw new InvalidArgumentException('O blueprint precisa informar "slug" (ex: pizzaria-bella-napoli).');
        }

        $title = trim((string)($blueprint['title'] ?? ucwords(str_replace(['_', '-'], ' ', $slug))));
        $description = trim((string)($blueprint['description'] ?? "Tema responsivo '{$title}' gerado via DomainThemeStudio LEGO."));
        $niche = strtolower(trim((string)($blueprint['niche'] ?? 'general')));
        $tokens = $this->normalizeTokens(is_array($blueprint['tokens'] ?? null) ? $blueprint['tokens'] : []);
        $header = is_array($blueprint['header'] ?? null) ? $blueprint['header'] : [];
        $footer = is_array($blueprint['footer'] ?? null) ? $blueprint['footer'] : [];
        $sections = is_array($blueprint['sections'] ?? null) ? $blueprint['sections'] : [];

        if ($sections === []) {
            $sections = [
                [
                    'type'      => 'hero_banner',
                    'title'     => $title,
                    'subtitle'  => $description,
                    'cta_label' => 'Explorar Agora',
                    'cta_url'   => '#conteudo',
                ],
            ];
        }

        $draftInfo = $this->workspace->createDraft($slug, [
            'title'                     => $title,
            'description'               => $description,
            'author'                    => (string)($blueprint['author'] ?? 'DomainThemeStudio AI'),
            'version'                   => (string)($blueprint['version'] ?? '1.0.0'),
            'niche'                     => $niche,
            'studio_mode'               => 'lego',
            'supports_store_customizer' => !empty($blueprint['supports_store_customizer']),
            'actor_hash'                => $actorHash,
        ]);

        $writtenFiles = ['theme.json'];

        $filesToWrite = [
            'blueprint.json'      => (string)json_encode($blueprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'assets/css/theme.css'=> $this->buildCss($tokens),
            'assets/js/theme.js'  => $this->buildJs(),
            'partials/header.php' => $this->buildHeaderPhp($title, $header),
            'partials/footer.php' => $this->buildFooterPhp($title, $footer),
            'templates/home.php'  => $this->buildHomePhp($sections),
            'layouts/main.php'    => $this->buildLayoutPhp($slug, $title),
            'index.php'           => $this->buildIndexPhp(),
        ];

        foreach ($filesToWrite as $relPath => $content) {
            $this->workspace->writeFile($slug, $relPath, $content, $actorHash);
            $writtenFiles[] = $relPath;
        }

        return [
            'success'       => true,
            'slug'          => $slug,
            'title'         => $title,
            'status'        => 'draft',
            'is_active'     => false,
            'files_written' => $writtenFiles,
            'sections_count'=> count($sections),
            'preview_url'   => $draftInfo['preview_url'],
            'message'       => "Tema '{$title}' compilado em rascunho com " . count($sections) . ' seções LEGO responsivas. Execute theme_validate_and_preview para inspecionar.',
        ];
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, string>
     */
    private function normalizeTokens(array $raw): array
    {
        $isDark = strtolower((string)($raw['mode'] ?? 'light')) === 'dark';
        $safeHex = static function (mixed $v, string $fallback): string {
            $s = trim((string)($v ?? ''));
            return preg_match('/^#[0-9a-fA-F]{3,8}$/', $s) ? $s : $fallback;
        };
        $safeRadius = trim((string)($raw['radius'] ?? '12px'));
        if (!preg_match('/^\d{1,2}px$/', $safeRadius)) {
            $safeRadius = '12px';
        }

        return [
            'mode'        => $isDark ? 'dark' : 'light',
            'primary'     => $safeHex($raw['primary'] ?? null, $isDark ? '#38bdf8' : '#2563eb'),
            'accent'      => $safeHex($raw['accent'] ?? null, '#f59e0b'),
            'bg'          => $safeHex($raw['bg'] ?? null, $isDark ? '#0b1120' : '#f8fafc'),
            'surface'     => $safeHex($raw['surface'] ?? null, $isDark ? '#111827' : '#ffffff'),
            'text'        => $safeHex($raw['text'] ?? null, $isDark ? '#f1f5f9' : '#0f172a'),
            'muted'       => $safeHex($raw['muted'] ?? null, $isDark ? '#94a3b8' : '#475569'),
            'border'      => $isDark ? 'rgba(255,255,255,0.10)' : 'rgba(15,23,42,0.10)',
            'radius'      => $safeRadius,
            'font_family' => 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
        ];
    }

    /**
     * @param array<string, string> $t
     */
    private function buildCss(array $t): string
    {
        return <<<CSS
/* DomainThemeStudio — Mobile-First Responsive Stylesheet */
:root {
    --dts-primary: {$t['primary']};
    --dts-accent: {$t['accent']};
    --dts-bg: {$t['bg']};
    --dts-surface: {$t['surface']};
    --dts-text: {$t['text']};
    --dts-muted: {$t['muted']};
    --dts-border: {$t['border']};
    --dts-radius: {$t['radius']};
    --dts-font: {$t['font_family']};
}
*, *::before, *::after { box-sizing: border-box; }
html { scroll-behavior: smooth; }
body {
    margin: 0;
    font-family: var(--dts-font);
    background: var(--dts-bg);
    color: var(--dts-text);
    line-height: 1.6;
    overflow-x: clip;
}
img { max-width: 100%; height: auto; display: block; }
a { color: inherit; }
.dts-container { width: 100%; max-width: 1200px; margin: 0 auto; padding: 0 18px; }
.dts-header {
    position: sticky; top: 0; z-index: 60;
    background: var(--dts-surface);
    border-bottom: 1px solid var(--dts-border);
    backdrop-filter: blur(10px);
}
.dts-header-inner {
    display: flex; align-items: center; justify-content: space-between;
    gap: 14px; min-height: 68px;
}
.dts-brand { font-size: 1.15rem; font-weight: 800; text-decoration: none; display: inline-flex; align-items: center; gap: 10px; }
.dts-nav-toggle {
    display: inline-flex; align-items: center; justify-content: center;
    width: 42px; height: 42px; border-radius: 10px;
    border: 1px solid var(--dts-border); background: transparent; color: var(--dts-text);
    cursor: pointer; font-size: 1.25rem;
}
.dts-nav {
    display: none; flex-direction: column; gap: 10px;
    position: absolute; top: 68px; left: 0; right: 0;
    background: var(--dts-surface); border-bottom: 1px solid var(--dts-border);
    padding: 16px 18px; box-shadow: 0 12px 30px rgba(0,0,0,0.14);
}
.dts-nav.is-open { display: flex; }
.dts-nav a { text-decoration: none; font-weight: 600; padding: 6px 4px; color: var(--dts-text); }
.dts-nav a:hover { color: var(--dts-primary); }
.dts-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    padding: 11px 20px; border-radius: var(--dts-radius); font-weight: 700;
    text-decoration: none; border: 1px solid transparent; cursor: pointer;
    transition: transform 0.2s ease, box-shadow 0.2s ease, opacity 0.2s ease;
}
.dts-btn-primary { background: var(--dts-primary); color: #ffffff; }
.dts-btn-primary:hover { transform: translateY(-2px); box-shadow: 0 10px 22px rgba(0,0,0,0.18); }
.dts-btn-outline { background: transparent; border-color: var(--dts-border); color: var(--dts-text); }
.dts-section { padding: 48px 0; }
.dts-section-head { margin-bottom: 26px; }
.dts-section-title { font-size: clamp(1.5rem, 3vw, 2.1rem); font-weight: 800; margin: 0 0 8px 0; line-height: 1.2; }
.dts-section-sub { color: var(--dts-muted); margin: 0; max-width: 680px; }
.dts-hero { padding: 54px 0 44px; }
.dts-hero-grid { display: grid; grid-template-columns: 1fr; gap: 28px; align-items: center; }
.dts-badge {
    display: inline-block; padding: 5px 12px; border-radius: 999px;
    background: color-mix(in srgb, var(--dts-primary) 14%, transparent);
    color: var(--dts-primary); font-size: 0.78rem; font-weight: 700; margin-bottom: 14px;
}
.dts-hero h1 { font-size: clamp(1.9rem, 4.5vw, 3rem); line-height: 1.12; margin: 0 0 14px 0; font-weight: 900; }
.dts-hero p { font-size: 1.05rem; color: var(--dts-muted); margin: 0 0 22px 0; }
.dts-actions { display: flex; flex-wrap: wrap; gap: 12px; }
.dts-grid { display: grid; grid-template-columns: 1fr; gap: 20px; }
.dts-card {
    background: var(--dts-surface); border: 1px solid var(--dts-border);
    border-radius: var(--dts-radius); overflow: hidden; padding: 20px;
    transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
}
.dts-card:hover { transform: translateY(-4px); box-shadow: 0 16px 32px rgba(0,0,0,0.12); border-color: var(--dts-primary); }
.dts-card-media { aspect-ratio: 4 / 3; overflow: hidden; border-radius: calc(var(--dts-radius) - 4px); margin-bottom: 14px; background: rgba(148,163,184,0.12); }
.dts-card-media img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.35s ease; }
.dts-card:hover .dts-card-media img { transform: scale(1.04); }
.dts-price { font-size: 1.25rem; font-weight: 800; color: var(--dts-primary); margin: 8px 0 14px; }
.dts-faq-item { border: 1px solid var(--dts-border); border-radius: var(--dts-radius); background: var(--dts-surface); margin-bottom: 10px; overflow: hidden; }
.dts-faq-q { width: 100%; text-align: left; background: transparent; border: 0; padding: 15px 18px; color: var(--dts-text); font-weight: 700; font-size: 0.98rem; cursor: pointer; display: flex; justify-content: space-between; align-items: center; }
.dts-faq-a { padding: 0 18px 16px; color: var(--dts-muted); display: none; }
.dts-faq-item.is-open .dts-faq-a { display: block; }
.dts-cta-box {
    background: linear-gradient(135deg, var(--dts-primary), var(--dts-accent));
    color: #ffffff; border-radius: calc(var(--dts-radius) + 4px); padding: 36px 24px; text-align: center;
}
.dts-footer { border-top: 1px solid var(--dts-border); background: var(--dts-surface); padding: 36px 0 24px; margin-top: 40px; }
.dts-footer-grid { display: grid; grid-template-columns: 1fr; gap: 24px; }
.dts-footer-copy { margin-top: 24px; padding-top: 16px; border-top: 1px solid var(--dts-border); font-size: 0.85rem; color: var(--dts-muted); text-align: center; }

@media (min-width: 768px) {
    .dts-nav-toggle { display: none; }
    .dts-nav {
        display: flex !important; position: static; flex-direction: row; align-items: center;
        gap: 20px; padding: 0; border: 0; box-shadow: none; background: transparent;
    }
    .dts-hero-grid { grid-template-columns: 1.15fr 0.85fr; }
    .dts-grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .dts-grid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .dts-footer-grid { grid-template-columns: 1.4fr 1fr 1fr; }
}
@media (min-width: 1024px) {
    .dts-grid-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}
@media (prefers-reduced-motion: reduce) {
    .dts-card, .dts-btn, .dts-card-media img { transition: none !important; transform: none !important; }
}
CSS;
    }

    private function buildJs(): string
    {
        return <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    var toggle = document.querySelector('[data-dts-nav-toggle]');
    var nav = document.querySelector('[data-dts-nav]');
    if (toggle && nav) {
        toggle.addEventListener('click', function () {
            var open = nav.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }
    document.querySelectorAll('[data-dts-faq-btn]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var item = btn.closest('.dts-faq-item');
            if (item) {
                item.classList.toggle('is-open');
            }
        });
    });
});
JS;
    }

    /**
     * @param array<string, mixed> $header
     */
    private function buildHeaderPhp(string $defaultTitle, array $header): string
    {
        $variant = strtolower(trim((string)($header['variant'] ?? 'store')));
        $brandName = trim((string)($header['brand_name'] ?? $defaultTitle));
        $menu = is_array($header['menu'] ?? null) ? $header['menu'] : [
            ['label' => 'Início', 'url' => '/'],
            ['label' => 'Ofertas', 'url' => '/loja'],
            ['label' => 'Blog', 'url' => '/blog'],
        ];
        $ctaLabel = trim((string)($header['cta_label'] ?? ($variant === 'delivery' ? 'Pedir Agora' : ($variant === 'store' ? 'Carrinho' : ''))));
        $ctaUrl = trim((string)($header['cta_url'] ?? ($variant === 'store' ? '/carrinho' : '#contato')));

        $menuPhp = var_export($this->normalizeLinks($menu), true);
        $brandEsc = var_export($brandName, true);
        $ctaLabelEsc = var_export($ctaLabel, true);
        $ctaUrlEsc = var_export($ctaUrl, true);

        return <<<PHP
<?php
\$dtsBase = isset(\$baseUrl) ? rtrim((string)\$baseUrl, '/') : '';
\$dtsBrand = (string)((\$layoutData['brand']['store_name'] ?? '') ?: {$brandEsc});
\$dtsMenu = {$menuPhp};
\$dtsCtaLabel = {$ctaLabelEsc};
\$dtsCtaUrl = {$ctaUrlEsc};
?>
<header class="dts-header">
    <div class="dts-container dts-header-inner">
        <a class="dts-brand" href="<?= htmlspecialchars(\$dtsBase !== '' ? \$dtsBase . '/' : '/', ENT_QUOTES, 'UTF-8') ?>">
            <span><?= htmlspecialchars(\$dtsBrand, ENT_QUOTES, 'UTF-8') ?></span>
        </a>
        <button type="button" class="dts-nav-toggle" data-dts-nav-toggle aria-expanded="false" aria-label="Abrir menu">☰</button>
        <nav class="dts-nav" data-dts-nav aria-label="Navegação principal">
            <?php foreach (\$dtsMenu as \$item): ?>
                <?php \$href = str_starts_with(\$item['url'], 'http') || str_starts_with(\$item['url'], '#') ? \$item['url'] : (\$dtsBase . \$item['url']); ?>
                <a href="<?= htmlspecialchars(\$href, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(\$item['label'], ENT_QUOTES, 'UTF-8') ?></a>
            <?php endforeach; ?>
            <?php if (\$dtsCtaLabel !== ''): ?>
                <?php \$ctaHref = str_starts_with(\$dtsCtaUrl, 'http') || str_starts_with(\$dtsCtaUrl, '#') ? \$dtsCtaUrl : (\$dtsBase . \$dtsCtaUrl); ?>
                <a class="dts-btn dts-btn-primary" href="<?= htmlspecialchars(\$ctaHref, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(\$dtsCtaLabel, ENT_QUOTES, 'UTF-8') ?></a>
            <?php endif; ?>
        </nav>
    </div>
</header>
PHP;
    }

    /**
     * @param array<string, mixed> $footer
     */
    private function buildFooterPhp(string $defaultTitle, array $footer): string
    {
        $brandName = trim((string)($footer['brand_name'] ?? $defaultTitle));
        $tagline = trim((string)($footer['tagline'] ?? 'Qualidade, transparência e atendimento dedicado.'));
        $address = trim((string)($footer['address'] ?? ''));
        $hours = trim((string)($footer['hours'] ?? ''));
        $links = $this->normalizeLinks(is_array($footer['links'] ?? null) ? $footer['links'] : [
            ['label' => 'Sobre', 'url' => '/sobre'],
            ['label' => 'Privacidade', 'url' => '/privacidade'],
            ['label' => 'Termos', 'url' => '/termos'],
        ]);

        $brandExp = var_export($brandName, true);
        $taglineExp = var_export($tagline, true);
        $addressExp = var_export($address, true);
        $hoursExp = var_export($hours, true);
        $linksExp = var_export($links, true);

        return <<<PHP
<?php
\$dtsBase = isset(\$baseUrl) ? rtrim((string)\$baseUrl, '/') : '';
\$dtsBrand = (string)((\$layoutData['brand']['store_name'] ?? '') ?: {$brandExp});
\$dtsTagline = {$taglineExp};
\$dtsAddress = {$addressExp};
\$dtsHours = {$hoursExp};
\$dtsFooterLinks = {$linksExp};
?>
<footer class="dts-footer">
    <div class="dts-container">
        <div class="dts-footer-grid">
            <div>
                <strong style="font-size: 1.05rem;"><?= htmlspecialchars(\$dtsBrand, ENT_QUOTES, 'UTF-8') ?></strong>
                <p style="color: var(--dts-muted); margin: 8px 0 0;"><?= htmlspecialchars(\$dtsTagline, ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div>
                <strong>Links Úteis</strong>
                <div style="display: flex; flex-direction: column; gap: 6px; margin-top: 8px;">
                    <?php foreach (\$dtsFooterLinks as \$lnk): ?>
                        <?php \$href = str_starts_with(\$lnk['url'], 'http') || str_starts_with(\$lnk['url'], '#') ? \$lnk['url'] : (\$dtsBase . \$lnk['url']); ?>
                        <a href="<?= htmlspecialchars(\$href, ENT_QUOTES, 'UTF-8') ?>" style="color: var(--dts-muted); text-decoration: none;"><?= htmlspecialchars(\$lnk['label'], ENT_QUOTES, 'UTF-8') ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <strong>Atendimento</strong>
                <?php if (\$dtsAddress !== ''): ?><p style="color: var(--dts-muted); margin: 8px 0 4px;">📍 <?= htmlspecialchars(\$dtsAddress, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                <?php if (\$dtsHours !== ''): ?><p style="color: var(--dts-muted); margin: 4px 0;">🕒 <?= htmlspecialchars(\$dtsHours, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
            </div>
        </div>
        <div class="dts-footer-copy">
            &copy; <?= date('Y') ?> <?= htmlspecialchars(\$dtsBrand, ENT_QUOTES, 'UTF-8') ?>. Todos os direitos reservados.
        </div>
    </div>
</footer>
PHP;
    }

    /**
     * @param array<int, mixed> $sections
     */
    private function buildHomePhp(array $sections): string
    {
        $sanitizedSections = [];
        foreach ($sections as $sec) {
            if (!is_array($sec)) {
                continue;
            }
            $type = strtolower(trim((string)($sec['type'] ?? '')));
            if ($type === 'custom_html') {
                $sec['html'] = $this->guard->sanitizeCustomHtml((string)($sec['html'] ?? ''));
            }
            $sanitizedSections[] = $sec;
        }

        $sectionsExp = var_export($sanitizedSections, true);

        return <<<PHP
<?php
\$dtsBase = isset(\$baseUrl) ? rtrim((string)\$baseUrl, '/') : '';
\$dtsProducts = is_array(\$homeData['products'] ?? null) ? \$homeData['products'] : [];
\$dtsPosts = is_array(\$homeData['blog_posts'] ?? null) ? \$homeData['blog_posts'] : [];
\$dtsSections = {$sectionsExp};
?>
<div id="conteudo">
<?php foreach (\$dtsSections as \$sec): ?>
    <?php \$type = strtolower((string)(\$sec['type'] ?? '')); ?>
    <?php if (\$type === 'hero_banner'): ?>
        <section class="dts-hero">
            <div class="dts-container dts-hero-grid">
                <div>
                    <?php if (!empty(\$sec['badge'])): ?>
                        <span class="dts-badge"><?= htmlspecialchars((string)\$sec['badge'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                    <h1><?= htmlspecialchars((string)(\$sec['title'] ?? 'Bem-vindo'), ENT_QUOTES, 'UTF-8') ?></h1>
                    <?php if (!empty(\$sec['subtitle'])): ?>
                        <p><?= htmlspecialchars((string)\$sec['subtitle'], ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>
                    <div class="dts-actions">
                        <?php if (!empty(\$sec['cta_label'])): ?>
                            <a class="dts-btn dts-btn-primary" href="<?= htmlspecialchars((string)(\$sec['cta_url'] ?? '#conteudo'), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)\$sec['cta_label'], ENT_QUOTES, 'UTF-8') ?></a>
                        <?php endif; ?>
                        <?php if (!empty(\$sec['secondary_cta_label'])): ?>
                            <a class="dts-btn dts-btn-outline" href="<?= htmlspecialchars((string)(\$sec['secondary_cta_url'] ?? '#'), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)\$sec['secondary_cta_label'], ENT_QUOTES, 'UTF-8') ?></a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!empty(\$sec['image_url'])): ?>
                    <div class="dts-card" style="padding: 10px;">
                        <img src="<?= htmlspecialchars((string)\$sec['image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars((string)(\$sec['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" style="border-radius: calc(var(--dts-radius) - 4px); width: 100%; aspect-ratio: 4/3; object-fit: cover;">
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php elseif (\$type === 'product_grid'): ?>
        <?php \$limit = max(1, min(24, (int)(\$sec['limit'] ?? 8))); \$slice = array_slice(\$dtsProducts, 0, \$limit); ?>
        <section class="dts-section">
            <div class="dts-container">
                <div class="dts-section-head">
                    <h2 class="dts-section-title"><?= htmlspecialchars((string)(\$sec['title'] ?? 'Produtos em Destaque'), ENT_QUOTES, 'UTF-8') ?></h2>
                    <?php if (!empty(\$sec['subtitle'])): ?><p class="dts-section-sub"><?= htmlspecialchars((string)\$sec['subtitle'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                </div>
                <div class="dts-grid dts-grid-2 dts-grid-4">
                    <?php foreach (\$slice as \$p): ?>
                        <?php
                            \$pTitle = is_array(\$p) ? (string)(\$p['title'] ?? 'Produto') : (string)(\$p->title ?? 'Produto');
                            \$pSlug  = is_array(\$p) ? (string)(\$p['slug'] ?? '') : (string)(\$p->slug ?? '');
                            \$pImg   = is_array(\$p) ? (string)(\$p['main_image_url'] ?? (\$p['image'] ?? '')) : (string)(\$p->mainImageUrl ?? '');
                            \$pPrice = is_array(\$p) ? (float)(\$p['sale_price_brl'] ?? (\$p['price_brl'] ?? 0)) : (float)(\$p->salePriceBrl ?? 0);
                            \$pUrl   = \$dtsBase . '/produto/' . rawurlencode(\$pSlug);
                        ?>
                        <article class="dts-card">
                            <?php if (\$pImg !== ''): ?><div class="dts-card-media"><img src="<?= htmlspecialchars(\$pImg, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars(\$pTitle, ENT_QUOTES, 'UTF-8') ?>" loading="lazy"></div><?php endif; ?>
                            <h3 style="margin: 0 0 6px; font-size: 1rem;"><?= htmlspecialchars(\$pTitle, ENT_QUOTES, 'UTF-8') ?></h3>
                            <div class="dts-price">R\$ <?= number_format(\$pPrice, 2, ',', '.') ?></div>
                            <a class="dts-btn dts-btn-primary" style="width: 100%;" href="<?= htmlspecialchars(\$pUrl, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)(\$sec['cta_label'] ?? 'Comprar'), ENT_QUOTES, 'UTF-8') ?></a>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php elseif (\$type === 'blog_magazine'): ?>
        <?php \$limit = max(1, min(12, (int)(\$sec['limit'] ?? 6))); \$slice = array_slice(\$dtsPosts, 0, \$limit); ?>
        <section class="dts-section">
            <div class="dts-container">
                <div class="dts-section-head">
                    <h2 class="dts-section-title"><?= htmlspecialchars((string)(\$sec['title'] ?? 'Últimos Artigos'), ENT_QUOTES, 'UTF-8') ?></h2>
                </div>
                <div class="dts-grid dts-grid-3">
                    <?php foreach (\$slice as \$post): ?>
                        <?php
                            \$bTitle = is_array(\$post) ? (string)(\$post['title'] ?? 'Artigo') : (string)(\$post->title ?? 'Artigo');
                            \$bSlug  = is_array(\$post) ? (string)(\$post['slug'] ?? '') : (string)(\$post->slug ?? '');
                            \$bExc   = is_array(\$post) ? (string)(\$post['excerpt'] ?? '') : (string)(\$post->excerpt ?? '');
                        ?>
                        <article class="dts-card">
                            <h3 style="margin: 0 0 8px; font-size: 1.05rem;"><?= htmlspecialchars(\$bTitle, ENT_QUOTES, 'UTF-8') ?></h3>
                            <?php if (\$bExc !== ''): ?><p style="color: var(--dts-muted); font-size: 0.92rem;"><?= htmlspecialchars(\$bExc, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                            <a class="dts-btn dts-btn-outline" href="<?= htmlspecialchars(\$dtsBase . '/blog/' . rawurlencode(\$bSlug), ENT_QUOTES, 'UTF-8') ?>">Ler Artigo →</a>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php elseif (\$type === 'menu_cardapio'): ?>
        <section class="dts-section" id="cardapio">
            <div class="dts-container">
                <div class="dts-section-head">
                    <h2 class="dts-section-title"><?= htmlspecialchars((string)(\$sec['title'] ?? 'Nosso Cardápio'), ENT_QUOTES, 'UTF-8') ?></h2>
                    <?php if (!empty(\$sec['subtitle'])): ?><p class="dts-section-sub"><?= htmlspecialchars((string)\$sec['subtitle'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                </div>
                <?php \$wa = preg_replace('/\D+/', '', (string)(\$sec['whatsapp_number'] ?? '')); ?>
                <?php foreach ((array)(\$sec['categories'] ?? []) as \$cat): ?>
                    <h3 style="margin: 24px 0 12px; font-size: 1.25rem;"><?= htmlspecialchars((string)(\$cat['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h3>
                    <div class="dts-grid dts-grid-2 dts-grid-3">
                        <?php foreach ((array)(\$cat['items'] ?? []) as \$it): ?>
                            <article class="dts-card">
                                <?php if (!empty(\$it['badge'])): ?><span class="dts-badge"><?= htmlspecialchars((string)\$it['badge'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                                <h4 style="margin: 0 0 6px; font-size: 1.05rem;"><?= htmlspecialchars((string)(\$it['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h4>
                                <?php if (!empty(\$it['description'])): ?><p style="color: var(--dts-muted); font-size: 0.9rem; margin: 0 0 10px;"><?= htmlspecialchars((string)\$it['description'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                                <div class="dts-price"><?= htmlspecialchars((string)(\$it['price'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                <?php if (\$wa !== ''): ?>
                                    <a class="dts-btn dts-btn-primary" style="width: 100%;" target="_blank" rel="noopener" href="https://wa.me/<?= htmlspecialchars(\$wa, ENT_QUOTES, 'UTF-8') ?>?text=<?= rawurlencode('Olá! Quero pedir: ' . (string)(\$it['name'] ?? '')) ?>">Pedir no WhatsApp</a>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php elseif (\$type === 'features_grid'): ?>
        <section class="dts-section">
            <div class="dts-container">
                <div class="dts-section-head">
                    <h2 class="dts-section-title"><?= htmlspecialchars((string)(\$sec['title'] ?? 'Diferenciais'), ENT_QUOTES, 'UTF-8') ?></h2>
                </div>
                <div class="dts-grid dts-grid-3">
                    <?php foreach ((array)(\$sec['items'] ?? []) as \$it): ?>
                        <div class="dts-card">
                            <div style="font-size: 1.8rem; margin-bottom: 8px;"><?= htmlspecialchars((string)(\$it['icon'] ?? '✨'), ENT_QUOTES, 'UTF-8') ?></div>
                            <h3 style="margin: 0 0 6px; font-size: 1.05rem;"><?= htmlspecialchars((string)(\$it['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h3>
                            <p style="color: var(--dts-muted); margin: 0; font-size: 0.92rem;"><?= htmlspecialchars((string)(\$it['description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php elseif (\$type === 'pricing_table'): ?>
        <section class="dts-section">
            <div class="dts-container">
                <div class="dts-section-head">
                    <h2 class="dts-section-title"><?= htmlspecialchars((string)(\$sec['title'] ?? 'Planos'), ENT_QUOTES, 'UTF-8') ?></h2>
                </div>
                <div class="dts-grid dts-grid-3">
                    <?php foreach ((array)(\$sec['plans'] ?? []) as \$pl): ?>
                        <div class="dts-card" style="<?= !empty(\$pl['featured']) ? 'border-color: var(--dts-primary); box-shadow: 0 12px 28px rgba(0,0,0,0.12);' : '' ?>">
                            <h3 style="margin: 0 0 6px;"><?= htmlspecialchars((string)(\$pl['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h3>
                            <div class="dts-price"><?= htmlspecialchars((string)(\$pl['price'] ?? ''), ENT_QUOTES, 'UTF-8') ?> <small style="font-size: 0.8rem; color: var(--dts-muted);"><?= htmlspecialchars((string)(\$pl['period'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></div>
                            <ul style="padding-left: 18px; color: var(--dts-muted); margin: 0 0 16px;">
                                <?php foreach ((array)(\$pl['features'] ?? []) as \$f): ?>
                                    <li><?= htmlspecialchars((string)\$f, ENT_QUOTES, 'UTF-8') ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <a class="dts-btn dts-btn-primary" style="width: 100%;" href="<?= htmlspecialchars((string)(\$pl['cta_url'] ?? '#contato'), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)(\$pl['cta_label'] ?? 'Escolher'), ENT_QUOTES, 'UTF-8') ?></a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php elseif (\$type === 'testimonials'): ?>
        <section class="dts-section">
            <div class="dts-container">
                <div class="dts-section-head">
                    <h2 class="dts-section-title"><?= htmlspecialchars((string)(\$sec['title'] ?? 'Depoimentos'), ENT_QUOTES, 'UTF-8') ?></h2>
                </div>
                <div class="dts-grid dts-grid-3">
                    <?php foreach ((array)(\$sec['items'] ?? []) as \$it): ?>
                        <blockquote class="dts-card" style="margin: 0;">
                            <p style="margin: 0 0 12px; color: var(--dts-text);">"<?= htmlspecialchars((string)(\$it['text'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"</p>
                            <footer style="font-size: 0.88rem; color: var(--dts-muted);"><strong><?= htmlspecialchars((string)(\$it['author'] ?? 'Cliente'), ENT_QUOTES, 'UTF-8') ?></strong><?= !empty(\$it['role']) ? ' • ' . htmlspecialchars((string)\$it['role'], ENT_QUOTES, 'UTF-8') : '' ?></footer>
                        </blockquote>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php elseif (\$type === 'faq_accordion'): ?>
        <section class="dts-section">
            <div class="dts-container" style="max-width: 820px;">
                <div class="dts-section-head">
                    <h2 class="dts-section-title"><?= htmlspecialchars((string)(\$sec['title'] ?? 'Perguntas Frequentes'), ENT_QUOTES, 'UTF-8') ?></h2>
                </div>
                <?php foreach ((array)(\$sec['items'] ?? []) as \$qa): ?>
                    <div class="dts-faq-item">
                        <button type="button" class="dts-faq-q" data-dts-faq-btn>
                            <span><?= htmlspecialchars((string)(\$qa['q'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span><span>+</span>
                        </button>
                        <div class="dts-faq-a"><?= htmlspecialchars((string)(\$qa['a'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php elseif (\$type === 'cta_banner'): ?>
        <section class="dts-section">
            <div class="dts-container">
                <div class="dts-cta-box">
                    <h2 style="margin: 0 0 10px; font-size: clamp(1.4rem, 3vw, 2rem);"><?= htmlspecialchars((string)(\$sec['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h2>
                    <?php if (!empty(\$sec['subtitle'])): ?><p style="margin: 0 auto 20px; max-width: 640px; opacity: 0.94;"><?= htmlspecialchars((string)\$sec['subtitle'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                    <a class="dts-btn" style="background: #ffffff; color: #0f172a;" href="<?= htmlspecialchars((string)(\$sec['cta_url'] ?? '#'), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)(\$sec['cta_label'] ?? 'Começar Agora'), ENT_QUOTES, 'UTF-8') ?></a>
                </div>
            </div>
        </section>
    <?php elseif (\$type === 'contact_info'): ?>
        <section class="dts-section" id="contato">
            <div class="dts-container">
                <div class="dts-card">
                    <h2 class="dts-section-title" style="margin-bottom: 12px;"><?= htmlspecialchars((string)(\$sec['title'] ?? 'Contato & Localização'), ENT_QUOTES, 'UTF-8') ?></h2>
                    <?php if (!empty(\$sec['address'])): ?><p>📍 <strong>Endereço:</strong> <?= htmlspecialchars((string)\$sec['address'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                    <?php if (!empty(\$sec['hours'])): ?><p>🕒 <strong>Horário:</strong> <?= htmlspecialchars((string)\$sec['hours'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                    <?php if (!empty(\$sec['phone'])): ?><p>📞 <strong>Telefone:</strong> <?= htmlspecialchars((string)\$sec['phone'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                    <?php if (!empty(\$sec['email'])): ?><p>✉️ <strong>E-mail:</strong> <?= htmlspecialchars((string)\$sec['email'], ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                </div>
            </div>
        </section>
    <?php elseif (\$type === 'custom_html' && !empty(\$sec['html'])): ?>
        <section class="dts-section">
            <div class="dts-container">
                <?php if (!empty(\$sec['title'])): ?><h2 class="dts-section-title"><?= htmlspecialchars((string)\$sec['title'], ENT_QUOTES, 'UTF-8') ?></h2><?php endif; ?>
                <?= (string)\$sec['html'] ?>
            </div>
        </section>
    <?php endif; ?>
<?php endforeach; ?>
</div>
PHP;
    }

    private function buildLayoutPhp(string $slug, string $defaultTitle): string
    {
        $slugExp = var_export($slug, true);
        $titleExp = var_export($defaultTitle, true);

        return <<<PHP
<?php
\$dtsBase = isset(\$baseUrl) ? rtrim((string)\$baseUrl, '/') : '';
\$dtsSlug = {$slugExp};
\$dtsPageTitle = trim((string)(\$title ?? '')) !== '' ? (string)\$title : {$titleExp};
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars(\$dtsPageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <?php if (isset(\$seo) && is_object(\$seo) && method_exists(\$seo, 'renderMetaTags')) { echo \$seo->renderMetaTags(); } ?>
    <link rel="stylesheet" href="<?= htmlspecialchars(\$dtsBase . '/themes/' . rawurlencode(\$dtsSlug) . '/assets/css/theme.css', ENT_QUOTES, 'UTF-8') ?>">
    <?php if (isset(\$seo) && is_object(\$seo) && method_exists(\$seo, 'renderCssTags')) { echo \$seo->renderCssTags(); } ?>
</head>
<body>
    <?php include dirname(__DIR__) . '/partials/header.php'; ?>
    <main>
        <?= (string)(\$content ?? '') ?>
    </main>
    <?php include dirname(__DIR__) . '/partials/footer.php'; ?>
    <script defer src="<?= htmlspecialchars(\$dtsBase . '/themes/' . rawurlencode(\$dtsSlug) . '/assets/js/theme.js', ENT_QUOTES, 'UTF-8') ?>"></script>
    <?php if (isset(\$seo) && is_object(\$seo) && method_exists(\$seo, 'renderJsTags')) { echo \$seo->renderJsTags(); } ?>
</body>
</html>
PHP;
    }

    private function buildIndexPhp(): string
    {
        return <<<'PHP'
<?php
ob_start();
include __DIR__ . '/templates/home.php';
$content = (string)ob_get_clean();
include __DIR__ . '/layouts/main.php';
PHP;
    }

    /**
     * @param array<int, mixed> $links
     * @return list<array{label: string, url: string}>
     */
    private function normalizeLinks(array $links): array
    {
        $out = [];
        foreach ($links as $item) {
            if (is_string($item) && trim($item) !== '') {
                $out[] = ['label' => trim($item), 'url' => '#'];
            } elseif (is_array($item) && !empty($item['label'])) {
                $out[] = [
                    'label' => trim((string)$item['label']),
                    'url'   => trim((string)($item['url'] ?? '#')),
                ];
            }
        }
        return $out;
    }
}
