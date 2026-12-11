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
use DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer;

$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<style>
    .dblog-shell { max-width: 1180px; margin: 0 auto; padding: 24px 16px 56px; font-family: inherit; }
    .dblog-subbar { background: linear-gradient(135deg, rgba(15,23,42,0.96), rgba(30,41,59,0.94)); border: 1px solid rgba(245,158,11,0.28); border-radius: 14px; padding: 18px 20px; margin-bottom: 22px; display: flex; flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between; color: #f8fafc; }
    .dblog-subbar-title { margin: 0; font-size: clamp(20px, 2.8vw, 26px); font-weight: 800; color: #fff; line-height: 1.2; }
    .dblog-subbar-desc { margin: 4px 0 0; font-size: 13.5px; color: #cbd5e1; }
    .dblog-search { display: flex; gap: 8px; flex: 1 1 260px; max-width: 390px; }
    .dblog-search input { flex: 1; min-height: 42px; padding: 8px 14px; border-radius: 9px; border: 1px solid rgba(255,255,255,0.22); background: rgba(15,23,42,0.75); color: #fff; font-size: 14px; }
    .dblog-search button { min-height: 42px; padding: 0 18px; border-radius: 9px; border: none; background: #f59e0b; color: #0f172a; font-weight: 800; font-size: 13.5px; cursor: pointer; }

    .dblog-cat-pills { display: flex; gap: 8px; overflow-x: auto; padding: 2px 0 14px; margin-bottom: 18px; scrollbar-width: thin; }
    .dblog-cat-pill { display: inline-flex; align-items: center; min-height: 36px; padding: 6px 14px; border-radius: 999px; font-size: 13px; font-weight: 700; text-decoration: none; white-space: nowrap; background: #ffffff; color: #0f172a; border: 1px solid rgba(15,23,42,0.14); transition: transform 0.15s, background 0.15s; }
    .dblog-cat-pill:hover, .dblog-cat-pill.active { background: #f59e0b; color: #0f172a; border-color: #f59e0b; }

    .dblog-hero { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); background: #ffffff; color: #0f172a; border: 1px solid rgba(15,23,42,0.12); border-radius: 16px; overflow: hidden; margin-bottom: 32px; box-shadow: 0 14px 32px rgba(2,6,23,0.16); }
    .dblog-hero-media { display: block; background: #0f172a; }
    .dblog-hero-media img { width: 100%; height: 100%; aspect-ratio: 16 / 10; object-fit: cover; display: block; }
    .dblog-hero-body { padding: 24px 26px; display: flex; flex-direction: column; justify-content: center; gap: 10px; }
    .dblog-meta { font-size: 12.5px; color: #475569; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
    .dblog-badge { display: inline-block; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; padding: 4px 10px; border-radius: 99px; background: #fef3c7; color: #92400e; text-decoration: none; }
    .dblog-hero-title { margin: 0; font-size: clamp(21px, 3vw, 29px); line-height: 1.22; font-weight: 800; }
    .dblog-hero-title a { color: #0f172a; text-decoration: none; }
    .dblog-hero-title a:hover { color: #b45309; }
    .dblog-excerpt { margin: 0; font-size: 14px; color: #334155; line-height: 1.55; }
    .dblog-hero-cta { display: inline-flex; align-items: center; justify-content: center; align-self: flex-start; min-height: 44px; background: #059669; color: #ffffff; text-decoration: none; padding: 10px 20px; border-radius: 10px; font-weight: 800; font-size: 14px; margin-top: 6px; }
    .dblog-hero-cta:hover { background: #047857; }

    .dblog-sec-head { display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; gap: 8px; margin: 32px 0 16px; padding-bottom: 8px; border-bottom: 2px solid rgba(245,158,11,0.35); }
    .dblog-sec-head h2 { margin: 0; font-size: 20px; font-weight: 800; }
    .dblog-sec-head a { color: #f59e0b; text-decoration: none; font-size: 13.5px; font-weight: 700; }

    .dblog-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 20px; }
    .dblog-card { background: #ffffff; color: #0f172a; border: 1px solid rgba(15,23,42,0.12); border-radius: 14px; overflow: hidden; display: flex; flex-direction: column; box-shadow: 0 8px 22px rgba(2,6,23,0.1); }
    .dblog-card-media { display: block; background: #0f172a; }
    .dblog-card img { width: 100%; height: auto; aspect-ratio: 16 / 9; object-fit: cover; display: block; }
    .dblog-card-body { padding: 16px 18px; display: flex; flex-direction: column; gap: 8px; flex: 1; }
    .dblog-card-title { margin: 0; font-size: 17px; line-height: 1.32; font-weight: 800; }
    .dblog-card-title a { color: #0f172a; text-decoration: none; }
    .dblog-card-title a:hover { color: #b45309; }
    .dblog-card-foot { margin-top: auto; padding-top: 8px; display: flex; justify-content: space-between; align-items: center; font-size: 12px; color: #475569; }
    .dblog-card-more { color: #059669; font-weight: 800; text-decoration: none; font-size: 12.5px; }

    .dblog-pagination { display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; margin-top: 32px; }
    .dblog-page-link { min-width: 40px; min-height: 40px; display: inline-flex; align-items: center; justify-content: center; padding: 6px 12px; border-radius: 9px; border: 1px solid rgba(255,255,255,0.2); background: #ffffff; color: #0f172a; text-decoration: none; font-weight: 800; font-size: 13.5px; }
    .dblog-page-link.active { background: #f59e0b; color: #0f172a; border-color: #f59e0b; }
</style>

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
        ?>
        <article class="dblog-hero">
            <?php if ($fCover !== ''): ?>
                <a href="<?= $esc($fUrl) ?>" class="dblog-hero-media">
                    <img src="<?= $esc($fCover) ?>" alt="<?= $esc($featuredPost->title) ?>" width="640" height="400" fetchpriority="high" decoding="async">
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
        <div style="background: #ffffff; color: #334155; border: 1px dashed rgba(15,23,42,0.22); border-radius: 14px; padding: 38px 20px; text-align: center;">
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
                ?>
                <article class="dblog-card">
                    <?php if ($pCover !== ''): ?>
                        <a href="<?= $esc($pUrl) ?>" class="dblog-card-media">
                            <img src="<?= $esc($pCover) ?>" alt="<?= $esc($p->title) ?>" width="480" height="270" loading="lazy" decoding="async">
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
                <h2><span style="display:inline-block;width:10px;height:10px;border-radius:99px;background:<?= $esc($secCat->color) ?>;margin-right:8px;"></span><?= $esc($secCat->name) ?></h2>
                <a href="<?= $esc($baseUrl . '/blog/categoria/' . $secCat->slug) ?>">Ver todos →</a>
            </div>
            <div class="dblog-grid">
                <?php foreach ($secPosts as $sp): ?>
                    <?php
                    $spUrl = $baseUrl . '/blog/' . $sp->slug;
                    $spDate = $dateFormatter->formatPublishedBr($sp->publishedAt ?? $sp->createdAt);
                    $spCover = BlogUrlSanitizer::sanitizeHttpOrLocalPath($sp->coverImageUrl);
                    ?>
                    <article class="dblog-card">
                        <?php if ($spCover !== ''): ?>
                            <a href="<?= $esc($spUrl) ?>" class="dblog-card-media">
                                <img src="<?= $esc($spCover) ?>" alt="<?= $esc($sp->title) ?>" width="480" height="270" loading="lazy" decoding="async">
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
