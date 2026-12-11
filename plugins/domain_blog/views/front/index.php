<?php

declare(strict_types=1);

/**
 * Home Editorial do DomainBlog (`/blog` e `/blog/categoria/{slug}`)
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
$pageTitle = $activeCategory !== '' ? "{$activeCategory} — Blog & Guias" : 'Blog & Guias de Compra';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $esc($pageTitle) ?></title>
    <meta name="description" content="<?= $esc($activeCatDto?->description ?: 'Reviews honestos, comparativos e guias de compra organizados por categoria.') ?>">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; background: #f8fafc; color: #0f172a; line-height: 1.6; }
        .dblog-topbar { background: #0f172a; color: #fff; padding: 14px 0; border-bottom: 3px solid #d97706; }
        .wrap { max-width: 1120px; margin: 0 auto; padding: 0 18px; }
        .topbar-inner { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
        .brand { color: #fff; text-decoration: none; font-size: 20px; font-weight: 800; }
        .search-form { display: flex; gap: 6px; flex: 1 1 260px; max-width: 380px; }
        .search-form input { flex: 1; padding: 8px 12px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.2); background: rgba(255,255,255,0.1); color: #fff; font-size: 13.5px; }
        .search-form button { background: #d97706; color: #fff; border: none; padding: 8px 14px; border-radius: 8px; font-weight: 700; cursor: pointer; }
        .store-link { color: #fcd34d; text-decoration: none; font-size: 13px; font-weight: 700; }

        .cat-bar { background: #fff; border-bottom: 1px solid rgba(15,23,42,0.08); padding: 12px 0; }
        .cat-pills { display: flex; gap: 8px; overflow-x: auto; white-space: nowrap; }
        .cat-pill { display: inline-block; padding: 6px 14px; border-radius: 999px; font-size: 13px; font-weight: 700; text-decoration: none; color: #334155; background: #f1f5f9; }
        .cat-pill.active, .cat-pill:hover { background: #0f172a; color: #fff; }

        .main { padding: 32px 0 64px; }
        .hero-post { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 24px; background: #fff; border: 1px solid rgba(15,23,42,0.1); border-radius: 16px; overflow: hidden; margin-bottom: 34px; box-shadow: 0 12px 30px rgba(15,23,42,0.05); }
        .hero-media img { width: 100%; height: 100%; min-height: 260px; max-height: 360px; object-fit: cover; display: block; }
        .hero-body { padding: 26px; display: flex; flex-direction: column; justify-content: center; gap: 10px; }
        .meta { font-size: 12.5px; color: #64748b; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .cat-badge { display: inline-block; font-size: 11px; font-weight: 800; text-transform: uppercase; padding: 3px 9px; border-radius: 99px; background: #fef3c7; color: #92400e; text-decoration: none; }
        .hero-title { margin: 0; font-size: clamp(22px, 3vw, 30px); line-height: 1.2; }
        .hero-title a { color: #0f172a; text-decoration: none; }
        .hero-cta { display: inline-block; align-self: flex-start; background: #0f172a; color: #fff; text-decoration: none; padding: 10px 18px; border-radius: 8px; font-weight: 700; font-size: 14px; margin-top: 4px; }

        .section-head { display: flex; justify-content: space-between; align-items: baseline; margin: 34px 0 16px; border-bottom: 2px solid rgba(15,23,42,0.08); padding-bottom: 8px; }
        .section-head h2 { margin: 0; font-size: 20px; font-weight: 800; }
        .section-head a { color: #d97706; text-decoration: none; font-size: 13.5px; font-weight: 700; }

        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 20px; }
        .card { background: #fff; border: 1px solid rgba(15,23,42,0.1); border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; }
        .card img { width: 100%; aspect-ratio: 16 / 9; object-fit: cover; display: block; }
        .card-body { padding: 16px; display: flex; flex-direction: column; gap: 8px; flex: 1; }
        .card-title { margin: 0; font-size: 17px; line-height: 1.3; }
        .card-title a { color: #0f172a; text-decoration: none; }
        .card-excerpt { margin: 0; font-size: 13.5px; color: #475569; }
        .pagination { display: flex; gap: 8px; justify-content: center; margin-top: 32px; }
        .page-link { padding: 7px 14px; border-radius: 8px; border: 1px solid rgba(15,23,42,0.15); background: #fff; color: #0f172a; text-decoration: none; font-weight: 700; font-size: 13.5px; }
        .page-link.active { background: #0f172a; color: #fff; border-color: #0f172a; }
    </style>
</head>
<body>
    <header class="dblog-topbar">
        <div class="wrap topbar-inner">
            <a href="<?= $esc($baseUrl . '/blog') ?>" class="brand">✍️ Blog &amp; Guias</a>
            <form action="<?= $esc($baseUrl . '/blog') ?>" method="GET" class="search-form" role="search">
                <input type="search" name="q" value="<?= $esc($searchQ) ?>" placeholder="Buscar artigos, reviews...">
                <button type="submit">Buscar</button>
            </form>
            <a href="<?= $esc($baseUrl ?: '/') ?>" class="store-link">🛍️ Ir para a Loja →</a>
        </div>
    </header>

    <?php if ($categories !== []): ?>
    <nav class="cat-bar" aria-label="Categorias do Blog">
        <div class="wrap cat-pills">
            <a href="<?= $esc($baseUrl . '/blog') ?>" class="cat-pill <?= $activeCategory === '' ? 'active' : '' ?>">Todos os Artigos</a>
            <?php foreach ($categories as $cat): ?>
                <a href="<?= $esc($baseUrl . '/blog/categoria/' . $cat->slug) ?>" class="cat-pill <?= strcasecmp($activeCategory, $cat->name) === 0 ? 'active' : '' ?>">
                    <?= $esc($cat->name) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </nav>
    <?php endif; ?>

    <main class="wrap main">
        <?php if ($activeCategory !== '' || $searchQ !== ''): ?>
            <div style="margin-bottom: 22px;">
                <h1 style="margin: 0; font-size: 28px;"><?= $activeCategory !== '' ? $esc($activeCategory) : ('Resultados para: "' . $esc($searchQ) . '"') ?></h1>
                <?php if ($activeCatDto !== null && $activeCatDto->description !== ''): ?>
                    <p style="margin: 6px 0 0; color: #475569;"><?= $esc($activeCatDto->description) ?></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($featuredPost !== null): ?>
            <?php
            $fUrl = $baseUrl . '/blog/' . $featuredPost->slug;
            $fDate = $dateFormatter->formatPublishedBr($featuredPost->publishedAt ?? $featuredPost->createdAt);
            $fMins = $readingTime->estimateMinutes($featuredPost);
            $fCover = BlogUrlSanitizer::sanitizeHttpOrLocalPath($featuredPost->coverImageUrl);
            ?>
            <article class="hero-post">
                <?php if ($fCover !== ''): ?>
                    <a href="<?= $esc($fUrl) ?>" class="hero-media">
                        <img src="<?= $esc($fCover) ?>" alt="<?= $esc($featuredPost->title) ?>" width="640" height="360">
                    </a>
                <?php endif; ?>
                <div class="hero-body">
                    <div class="meta">
                        <span class="cat-badge"><?= $esc($featuredPost->category) ?></span>
                        <?php if ($fDate !== ''): ?><span>📅 <?= $esc($fDate) ?></span><?php endif; ?>
                        <span>⏱️ <?= $fMins ?> min de leitura</span>
                    </div>
                    <h1 class="hero-title"><a href="<?= $esc($fUrl) ?>"><?= $esc($featuredPost->title) ?></a></h1>
                    <?php if ($featuredPost->excerpt !== ''): ?>
                        <p class="card-excerpt"><?= $esc($featuredPost->excerpt) ?></p>
                    <?php endif; ?>
                    <a href="<?= $esc($fUrl) ?>" class="hero-cta">Ler Artigo Completo →</a>
                </div>
            </article>
        <?php endif; ?>

        <?php if ($posts === [] && $featuredPost === null): ?>
            <div style="background: #fff; border: 1px dashed rgba(15,23,42,0.2); border-radius: 12px; padding: 36px; text-align: center; color: #64748b;">
                Nenhum artigo publicado encontrado.
            </div>
        <?php elseif ($posts !== []): ?>
            <div class="section-head">
                <h2><?= $activeCategory !== '' ? 'Artigos em ' . $esc($activeCategory) : 'Últimos Artigos Publicados' ?></h2>
            </div>
            <div class="grid">
                <?php foreach ($posts as $p): ?>
                    <?php
                    $pUrl = $baseUrl . '/blog/' . $p->slug;
                    $pDate = $dateFormatter->formatPublishedBr($p->publishedAt ?? $p->createdAt);
                    $pMins = $readingTime->estimateMinutes($p);
                    $pCover = BlogUrlSanitizer::sanitizeHttpOrLocalPath($p->coverImageUrl);
                    ?>
                    <article class="card">
                        <?php if ($pCover !== ''): ?>
                            <a href="<?= $esc($pUrl) ?>">
                                <img src="<?= $esc($pCover) ?>" alt="<?= $esc($p->title) ?>" width="480" height="270" loading="lazy" decoding="async">
                            </a>
                        <?php endif; ?>
                        <div class="card-body">
                            <div class="meta">
                                <span class="cat-badge"><?= $esc($p->category) ?></span>
                                <span>⏱️ <?= $pMins ?> min</span>
                            </div>
                            <h3 class="card-title"><a href="<?= $esc($pUrl) ?>"><?= $esc($p->title) ?></a></h3>
                            <?php if ($p->excerpt !== ''): ?>
                                <p class="card-excerpt"><?= $esc($p->excerpt) ?></p>
                            <?php endif; ?>
                            <?php if ($pDate !== ''): ?>
                                <div class="meta" style="margin-top: auto; padding-top: 6px;">📅 <?= $esc($pDate) ?></div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Paginação">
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
                    <a href="<?= $esc($pageHref) ?>" class="page-link <?= $pg === $page ? 'active' : '' ?>"><?= $pg ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>

        <!-- Seções Agrupadas por Categoria (Home Editorial) -->
        <?php foreach ($categorySections as $sec): ?>
            <?php $secCat = $sec['category']; $secPosts = $sec['posts']; ?>
            <section>
                <div class="section-head">
                    <h2><span style="display:inline-block;width:10px;height:10px;border-radius:99px;background:<?= $esc($secCat->color) ?>;margin-right:8px;"></span><?= $esc($secCat->name) ?></h2>
                    <a href="<?= $esc($baseUrl . '/blog/categoria/' . $secCat->slug) ?>">Ver todos →</a>
                </div>
                <div class="grid">
                    <?php foreach ($secPosts as $sp): ?>
                        <?php
                        $spUrl = $baseUrl . '/blog/' . $sp->slug;
                        $spDate = $dateFormatter->formatPublishedBr($sp->publishedAt ?? $sp->createdAt);
                        $spCover = BlogUrlSanitizer::sanitizeHttpOrLocalPath($sp->coverImageUrl);
                        ?>
                        <article class="card">
                            <?php if ($spCover !== ''): ?>
                                <a href="<?= $esc($spUrl) ?>">
                                    <img src="<?= $esc($spCover) ?>" alt="<?= $esc($sp->title) ?>" width="480" height="270" loading="lazy" decoding="async">
                                </a>
                            <?php endif; ?>
                            <div class="card-body">
                                <h3 class="card-title"><a href="<?= $esc($spUrl) ?>"><?= $esc($sp->title) ?></a></h3>
                                <?php if ($spDate !== ''): ?>
                                    <div class="meta" style="margin-top: auto;">📅 <?= $esc($spDate) ?></div>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </main>
</body>
</html>
