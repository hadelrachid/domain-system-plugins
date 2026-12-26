<?php

declare(strict_types=1);

/**
 * Home Editorial do DomainBlog (`/blog` e `/blog/categoria/{slug}`)
 * Renderizado como fragmento semântico envolvido pelo Header & Footer do Tema ativo (RachidD Store / DropStore Theme).
 *
 * @var list<\DomainSystem\Plugins\domain_blog\DTO\BlogPostDto> $posts
 * @var ?\DomainSystem\Plugins\domain_blog\DTO\BlogPostDto $featuredPost
 * @var list<\DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto> $categories
 * @var string $activeCategory
 * @var ?\DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto $activeCatDto
 * @var list<array{category: \DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto, posts: list<\DomainSystem\Plugins\domain_blog\DTO\BlogPostDto>}> $categorySections
 * @var string $searchQ
 * @var int $page
 * @var int $totalPages
 * @var \DomainSystem\Plugins\domain_blog\Services\BlogReadingTimeCalculator $readingTime
 * @var \DomainSystem\Plugins\domain_blog\Services\BlogDateFormatter $dateFormatter
 * @var string $baseUrl
 */
use DomainSystem\Plugins\domain_blog\Services\BlogAdultContentClassifier;
use DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer;

$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$isAdultListing = BlogAdultContentClassifier::isAdultCategory((string)$activeCategory);
?>
<style>
    .dblog-page-bg { background: #0b0f17; color: #f8fafc; min-height: 70vh; width: 100%; }
    .dblog-shell { max-width: 1180px; margin: 0 auto; padding: 28px 16px 64px; font-family: inherit; }
    .dblog-subbar { background: linear-gradient(135deg, rgba(20,26,36,0.98), rgba(15,23,42,0.95)); border: 1px solid rgba(212,175,55,0.32); border-radius: 14px; padding: 18px 20px; margin-bottom: 22px; display: flex; flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between; color: #f8fafc; }
    .dblog-subbar-title { margin: 0; font-size: clamp(20px, 2.8vw, 26px); font-weight: 800; color: #fff; line-height: 1.2; }
    .dblog-subbar-desc { margin: 4px 0 0; font-size: 13.5px; color: #cbd5e1; }
    .dblog-search { display: flex; gap: 8px; flex: 1 1 260px; max-width: 390px; }
    .dblog-search input { flex: 1; min-height: 42px; padding: 8px 14px; border-radius: 9px; border: 1px solid rgba(255,255,255,0.2); background: rgba(11,15,23,0.85); color: #fff; font-size: 14px; }
    .dblog-search button { min-height: 42px; padding: 0 18px; border-radius: 9px; border: none; background: #D4AF37; color: #0b0f17; font-weight: 800; font-size: 13.5px; cursor: pointer; transition: background-color 0.2s ease; }
    .dblog-search button:hover { background: #F0D060; }

    .dblog-cat-pills { display: flex; gap: 8px; overflow-x: auto; padding: 2px 0 14px; margin-bottom: 18px; scrollbar-width: thin; }
    .dblog-cat-pill { display: inline-flex; align-items: center; min-height: 36px; padding: 6px 14px; border-radius: 999px; font-size: 13px; font-weight: 700; text-decoration: none; white-space: nowrap; background: #141a24; color: #e2e8f0; border: 1px solid rgba(255,255,255,0.14); transition: transform 0.2s ease, background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease; }
    .dblog-cat-pill:hover, .dblog-cat-pill.active { background: #D4AF37; color: #0b0f17; border-color: #F0D060; }

    .dblog-hero {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(300px, 100%), 1fr));
        background: #141a24;
        color: #f8fafc;
        border: 1.5px solid rgba(255,255,255,0.1);
        border-radius: 16px;
        overflow: hidden;
        margin-bottom: 32px;
        box-shadow: 0 14px 32px rgba(2,6,23,0.35);
        transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1), background-color 0.28s ease, border-color 0.28s ease, box-shadow 0.28s ease;
    }
    .dblog-hero:hover {
        transform: translateY(-6px) scale(1.012);
        background: #1c2433;
        border-color: #D4AF37;
        box-shadow: 0 20px 42px rgba(212, 175, 55, 0.22), 0 0 0 1px rgba(240, 208, 96, 0.35);
    }
    .dblog-hero-media { display: block; background: #0f172a; overflow: hidden; }
    .dblog-hero-media img { width: 100%; height: 100%; aspect-ratio: 16 / 10; object-fit: cover; display: block; transition: transform 0.38s cubic-bezier(0.22, 1, 0.36, 1); }
    .dblog-hero:hover .dblog-hero-media img { transform: scale(1.04); }
    .dblog-hero-body { padding: 24px 26px; display: flex; flex-direction: column; justify-content: center; gap: 10px; }
    .dblog-meta { font-size: 12px; color: #94a3b8; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
    .dblog-badge { display: inline-block; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; padding: 3px 10px; border-radius: 99px; background: rgba(245,158,11,0.18); color: #fcd34d; text-decoration: none; }
    .dblog-hero-title { margin: 0; font-size: clamp(21px, 3vw, 29px); line-height: 1.22; font-weight: 800; }
    .dblog-hero-title a { color: #ffffff; text-decoration: none; transition: color 0.22s ease; }
    .dblog-hero:hover .dblog-hero-title a { color: #F0D060; }
    .dblog-excerpt { margin: 0; font-size: 13.5px; color: #cbd5e1; line-height: 1.55; }
    .dblog-hero-cta { display: inline-flex; align-items: center; justify-content: center; align-self: flex-start; min-height: 44px; background: #059669; color: #ffffff; text-decoration: none; padding: 10px 20px; border-radius: 10px; font-weight: 800; font-size: 14px; margin-top: 6px; transition: background-color 0.2s ease; }
    .dblog-hero-cta:hover { background: #10b981; }

    .dblog-sec-head { display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; gap: 8px; margin: 32px 0 18px; padding-bottom: 10px; border-bottom: 1.5px solid rgba(212,175,55,0.32); }
    .dblog-sec-head h2 { margin: 0; font-size: 21px; font-weight: 800; color: #ffffff; }
    .dblog-sec-head a { color: #F0D060; text-decoration: none; font-size: 13.5px; font-weight: 700; }

    .dblog-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 22px; }
    .dblog-card {
        background: #141a24;
        color: #f8fafc;
        border: 1.5px solid rgba(255,255,255,0.1);
        border-radius: 14px;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        box-shadow: 0 10px 26px rgba(2,6,23,0.32);
        transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1), background-color 0.28s ease, border-color 0.28s ease, box-shadow 0.28s ease;
    }
    .dblog-card:hover {
        transform: translateY(-6px) scale(1.02);
        background: #1c2433;
        border-color: #D4AF37;
        box-shadow: 0 18px 38px rgba(212, 175, 55, 0.22), 0 0 0 1px rgba(240, 208, 96, 0.35);
    }
    .dblog-card-media { display: block; background: #0f172a; overflow: hidden; }
    .dblog-card img { width: 100%; height: auto; aspect-ratio: 16 / 9; object-fit: cover; display: block; transition: transform 0.38s cubic-bezier(0.22, 1, 0.36, 1); }
    .dblog-card:hover img { transform: scale(1.05); }
    .dblog-card-body { padding: 18px; display: flex; flex-direction: column; gap: 8px; flex: 1; }
    .dblog-card-title { margin: 0; font-size: 17px; line-height: 1.35; font-weight: 800; }
    .dblog-card-title a { color: #ffffff; text-decoration: none; transition: color 0.22s ease; }
    .dblog-card:hover .dblog-card-title a { color: #F0D060; }
    .dblog-card-foot { margin-top: auto; padding-top: 10px; display: flex; justify-content: space-between; align-items: center; font-size: 12px; color: #94a3b8; }
    .dblog-card-more { color: #34d399; font-weight: 800; text-decoration: none; font-size: 12.5px; }
    .dblog-card:hover .dblog-card-more { color: #F0D060; }

    .dblog-empty { background: #141a24; color: #cbd5e1; border: 1px dashed rgba(212,175,55,0.35); border-radius: 14px; padding: 38px 20px; text-align: center; }

    .dblog-pagination { display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; margin-top: 32px; }
    .dblog-page-link { min-width: 40px; min-height: 40px; display: inline-flex; align-items: center; justify-content: center; padding: 6px 12px; border-radius: 9px; border: 1px solid rgba(255,255,255,0.16); background: #141a24; color: #f8fafc; text-decoration: none; font-weight: 800; font-size: 13.5px; transition: background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease; }
    .dblog-page-link:hover, .dblog-page-link.active { background: #D4AF37; color: #0b0f17; border-color: #F0D060; }

    @media (prefers-reduced-motion: reduce) {
        .dblog-card, .dblog-card img, .dblog-hero, .dblog-hero-media img { transition: none; }
        .dblog-card:hover, .dblog-card:hover img, .dblog-hero:hover, .dblog-hero:hover .dblog-hero-media img { transform: none; }
    }
</style>

<div class="dblog-page-bg">
<div class="dblog-shell">
    <section class="dblog-subbar">
        <div>
            <h1 class="dblog-subbar-title">
                <?php if ($activeCategory !== ''): ?>
                    <?= $esc($activeCategory) ?>
                <?php elseif ($searchQ !== ''): ?>
                    Resultados para: "<?= $esc($searchQ) ?>"
                <?php else: ?>
                    ✍️ Blog, Reviews &amp; Guias de Compra
                <?php endif; ?>
            </h1>
            <p class="dblog-subbar-desc">
                <?= $esc($activeCatDto?->description ?: 'Análises honestas, tabelas de medidas e comparativos para você comprar com segurança e o melhor custo-benefício.') ?>
            </p>
        </div>
        <form action="<?= $esc($baseUrl . '/blog') ?>" method="GET" class="dblog-search" role="search">
            <input type="search" name="q" value="<?= $esc($searchQ) ?>" placeholder="Buscar reviews, guias, produtos..." aria-label="Buscar no blog">
            <button type="submit">Buscar</button>
        </form>
    </section>

    <?php if ($categories !== []): ?>
        <nav class="dblog-cat-pills" aria-label="Categorias do Blog">
            <a href="<?= $esc($baseUrl . '/blog') ?>" class="dblog-cat-pill <?= $activeCategory === '' ? 'active' : '' ?>">Todos os Artigos</a>
            <?php foreach ($categories as $cat): ?>
                <a href="<?= $esc($baseUrl . '/blog/categoria/' . $cat->slug) ?>" class="dblog-cat-pill <?= strcasecmp($activeCategory, $cat->name) === 0 ? 'active' : '' ?>">
                    <?= $esc($cat->name) ?>
                </a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <?php if ($featuredPost !== null): ?>
        <?php
        $fUrl = $baseUrl . '/blog/' . $featuredPost->slug;
        $fDate = $dateFormatter->formatPublishedBr($featuredPost->publishedAt ?? $featuredPost->createdAt);
        $fMins = $readingTime->estimateMinutes($featuredPost);
        $fCover = BlogUrlSanitizer::sanitizeHttpOrLocalPath($featuredPost->coverImageUrl);
        $fIsAdult = BlogAdultContentClassifier::isAdultPost($featuredPost);
        ?>
        <article class="dblog-hero">
            <?php if ($fCover !== ''): ?>
                <a href="<?= $esc($fUrl) ?>" class="dblog-hero-media" style="position: relative;">
                    <img src="<?= $esc($fCover) ?>" alt="<?= $esc($featuredPost->title) ?>" width="640" height="400" fetchpriority="high" decoding="async"<?= $fIsAdult ? ' data-adult-blur="1" style="filter: blur(14px);"' : '' ?>>
                    <?php if ($fIsAdult): ?>
                        <span data-adult-badge="1" style="position: absolute; top: 12px; right: 12px; background: rgba(239,68,68,0.92); color: #fff; font-size: 11.5px; font-weight: 800; padding: 4px 10px; border-radius: 99px; box-shadow: 0 4px 12px rgba(0,0,0,0.4);">🔞 +18</span>
                    <?php endif; ?>
                </a>
            <?php endif; ?>
            <div class="dblog-hero-body">
                <div class="dblog-meta">
                    <span class="dblog-badge"><?= $esc($featuredPost->category) ?></span>
                    <?php if ($fDate !== ''): ?><span>📅 <?= $esc($fDate) ?></span><?php endif; ?>
                    <span>⏱️ <?= $fMins ?> min de leitura</span>
                </div>
                <h2 class="dblog-hero-title"><a href="<?= $esc($fUrl) ?>"><?= $esc($featuredPost->title) ?></a></h2>
                <?php if ($featuredPost->excerpt !== ''): ?>
                    <p class="dblog-excerpt"><?= $esc($featuredPost->excerpt) ?></p>
                <?php endif; ?>
                <a href="<?= $esc($fUrl) ?>" class="dblog-hero-cta">Ler Análise Completa →</a>
            </div>
        </article>
    <?php endif; ?>

    <?php if ($posts === [] && $featuredPost === null): ?>
        <div class="dblog-empty">
            Nenhum artigo publicado encontrado neste filtro.
        </div>
    <?php elseif ($posts !== []): ?>
        <div class="dblog-sec-head">
            <h2><?= $activeCategory !== '' ? 'Artigos em ' . $esc($activeCategory) : 'Últimos Artigos Publicados' ?></h2>
        </div>
        <div class="dblog-grid">
            <?php foreach ($posts as $p): ?>
                <?php
                $pUrl = $baseUrl . '/blog/' . $p->slug;
                $pDate = $dateFormatter->formatPublishedBr($p->publishedAt ?? $p->createdAt);
                $pMins = $readingTime->estimateMinutes($p);
                $pCover = BlogUrlSanitizer::sanitizeHttpOrLocalPath($p->coverImageUrl);
                $pIsAdult = BlogAdultContentClassifier::isAdultPost($p);
                ?>
                <article class="dblog-card<?= $pIsAdult ? ' dblog-card-adult' : '' ?>">
                    <?php if ($pCover !== ''): ?>
                        <a href="<?= $esc($pUrl) ?>" class="dblog-card-media" style="position: relative;">
                            <img src="<?= $esc($pCover) ?>" alt="<?= $esc($p->title) ?>" width="480" height="270" loading="lazy" decoding="async"<?= $pIsAdult ? ' data-adult-blur="1" style="filter: blur(12px);"' : '' ?>>
                            <?php if ($pIsAdult): ?>
                                <span data-adult-badge="1" style="position: absolute; top: 10px; right: 10px; background: rgba(239,68,68,0.92); color: #fff; font-size: 11px; font-weight: 800; padding: 3px 9px; border-radius: 99px; box-shadow: 0 4px 12px rgba(0,0,0,0.4);">🔞 +18</span>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>
                    <div class="dblog-card-body">
                        <div class="dblog-meta">
                            <span class="dblog-badge"><?= $esc($p->category) ?></span>
                            <span>⏱️ <?= $pMins ?> min</span>
                        </div>
                        <h3 class="dblog-card-title"><a href="<?= $esc($pUrl) ?>"><?= $esc($p->title) ?></a></h3>
                        <?php if ($p->excerpt !== ''): ?>
                            <p class="dblog-excerpt"><?= $esc($p->excerpt) ?></p>
                        <?php endif; ?>
                        <div class="dblog-card-foot">
                            <span><?= $pDate !== '' ? '📅 ' . $esc($pDate) : '' ?></span>
                            <a href="<?= $esc($pUrl) ?>" class="dblog-card-more">Ler mais →</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($totalPages > 1): ?>
        <nav class="dblog-pagination" aria-label="Paginação">
            <?php for ($pg = 1; $pg <= $totalPages; $pg++): ?>
                <?php
                if ($activeCatDto !== null) {
                    $qs = http_build_query(array_filter(['q' => $searchQ, 'page' => $pg]));
                    $pageHref = $baseUrl . '/blog/categoria/' . $activeCatDto->slug . ($qs !== '' ? '?' . $qs : '');
                } else {
                    $qs = http_build_query(array_filter(['cat' => $activeCategory, 'q' => $searchQ, 'page' => $pg]));
                    $pageHref = $baseUrl . '/blog' . ($qs !== '' ? '?' . $qs : '');
                }
                ?>
                <a href="<?= $esc($pageHref) ?>" class="dblog-page-link <?= $pg === $page ? 'active' : '' ?>"><?= $pg ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>

    <?php foreach ($categorySections as $sec): ?>
        <?php $secCat = $sec['category']; $secPosts = $sec['posts']; ?>
        <section>
            <div class="dblog-sec-head">
                <?php $safeSecColor = \DomainSystem\Plugins\domain_blog\Services\BlogBlockStyleRenderer::sanitizeHexColor($secCat->color) ?: '#D4AF37'; ?>
                <h2><span style="display:inline-block;width:10px;height:10px;border-radius:99px;background:<?= $esc($safeSecColor) ?>;margin-right:8px;"></span><?= $esc($secCat->name) ?></h2>
                <a href="<?= $esc($baseUrl . '/blog/categoria/' . $secCat->slug) ?>">Ver todos →</a>
            </div>
            <div class="dblog-grid">
                <?php foreach ($secPosts as $sp): ?>
                    <?php
                    $spUrl = $baseUrl . '/blog/' . $sp->slug;
                    $spDate = $dateFormatter->formatPublishedBr($sp->publishedAt ?? $sp->createdAt);
                    $spCover = BlogUrlSanitizer::sanitizeHttpOrLocalPath($sp->coverImageUrl);
                    $spIsAdult = BlogAdultContentClassifier::isAdultPost($sp);
                    ?>
                    <article class="dblog-card">
                        <?php if ($spCover !== ''): ?>
                            <a href="<?= $esc($spUrl) ?>" class="dblog-card-media" style="position: relative;">
                                <img src="<?= $esc($spCover) ?>" alt="<?= $esc($sp->title) ?>" width="480" height="270" loading="lazy" decoding="async"<?= $spIsAdult ? ' data-adult-blur="1" style="filter: blur(12px);"' : '' ?>>
                                <?php if ($spIsAdult): ?>
                                    <span data-adult-badge="1" style="position: absolute; top: 10px; right: 10px; background: rgba(239,68,68,0.92); color: #fff; font-size: 11px; font-weight: 800; padding: 3px 9px; border-radius: 99px; box-shadow: 0 4px 12px rgba(0,0,0,0.4);">🔞 +18</span>
                                <?php endif; ?>
                            </a>
                        <?php endif; ?>
                        <div class="dblog-card-body">
                            <h3 class="dblog-card-title"><a href="<?= $esc($spUrl) ?>"><?= $esc($sp->title) ?></a></h3>
                            <div class="dblog-card-foot">
                                <span><?= $spDate !== '' ? '📅 ' . $esc($spDate) : '' ?></span>
                                <a href="<?= $esc($spUrl) ?>" class="dblog-card-more">Ler →</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>
</div>
<?php if ($isAdultListing): ?>
<meta name="rating" content="adult">
<div id="dblogCatAgeGateModal" style="display: none; position: fixed; inset: 0; background: rgba(2,6,23,0.94); z-index: 99999; align-items: center; justify-content: center; backdrop-filter: blur(12px); padding: 16px;">
    <div role="dialog" aria-modal="true" style="background: #0f172a; border: 1px solid rgba(239,68,68,0.55); border-radius: 16px; padding: 28px 24px; max-width: 440px; width: 100%; text-align: center; box-shadow: 0 24px 60px rgba(0,0,0,0.85); color: #f8fafc; font-family: system-ui, -apple-system, sans-serif;">
        <div style="font-size: 42px; margin-bottom: 12px;">🔞</div>
        <h2 style="color: #fff; font-size: 1.25rem; font-weight: 800; margin: 0 0 10px 0;">Categoria Exclusiva para Maiores de 18 Anos</h2>
        <p style="color: #cbd5e1; font-size: 0.9rem; line-height: 1.55; margin: 0 0 22px 0;">
            Esta seção do Blog reúne análises e guias sobre <strong>Lingeries &amp; Sex Shop (+18)</strong>. Você confirma ter 18 anos ou mais para acessar?
        </p>
        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
            <button type="button" id="dblogCatConfirmAge18" style="background: #ef4444; color: #fff; border: none; padding: 11px 20px; border-radius: 9px; font-weight: 800; cursor: pointer; font-size: 0.9rem;">
                Sim, tenho 18+ anos
            </button>
            <a href="<?= $esc($baseUrl . '/blog') ?>" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.16); color: #e2e8f0; padding: 11px 18px; border-radius: 9px; text-decoration: none; font-size: 0.9rem; font-weight: 700;">
                Não, voltar ao Blog
            </a>
        </div>
    </div>
</div>
<?php endif; ?>
<script>
(function () {
    var verified = false;
    try { verified = localStorage.getItem('age_verified_18') === 'true'; } catch(e) {}
    function unblurCards() {
        document.querySelectorAll('[data-adult-blur="1"]').forEach(function (img) {
            img.style.filter = '';
        });
    }
    if (verified) {
        unblurCards();
        return;
    }
    var modal = document.getElementById('dblogCatAgeGateModal');
    var btn = document.getElementById('dblogCatConfirmAge18');
    if (modal) {
        modal.style.display = 'flex';
        if (btn) {
            btn.addEventListener('click', function () {
                try { localStorage.setItem('age_verified_18', 'true'); } catch(e) {}
                modal.style.display = 'none';
                unblurCards();
            });
        }
    }
})();
</script>
