<?php

declare(strict_types=1);

/**
 * Artigo / Landing Page do DomainBlog (`/blog/{slug}` e `/lp/{slug}`)
 * Renderizado como fragmento semântico envolvido pelo Header & Footer do Tema ativo (RachidD Store / DropStore Theme).
 *
 * @var \DomainSystem\Plugins\domain_blog\DTO\BlogPostDto $post
 * @var string $renderedBlocks
 * @var list<array<string, mixed>> $jsonLdList
 * @var bool $seoInjected
 * @var list<\DomainSystem\Plugins\domain_blog\DTO\BlogPostDto> $relatedPosts
 * @var ?\DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto $categoryDto
 * @var \DomainSystem\Plugins\domain_blog\Services\BlogReadingTimeCalculator $readingTime
 * @var \DomainSystem\Plugins\domain_blog\Services\BlogDateFormatter $dateFormatter
 * @var string $baseUrl
 * @var string $canonicalUrl
 * @var string $safeCoverUrl
 * @var string $absoluteCoverUrl
 */
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$ogType = $post->type === 'landing_page' ? 'website' : 'article';
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<?php if (empty($seoInjected)): ?>
    <link rel="canonical" href="<?= $esc($canonicalUrl) ?>">
    <meta property="og:type" content="<?= $esc($ogType) ?>">
    <meta property="og:title" content="<?= $esc($post->title) ?>">
    <meta property="og:url" content="<?= $esc($canonicalUrl) ?>">
    <?php if ($absoluteCoverUrl !== ''): ?>
        <meta property="og:image" content="<?= $esc($absoluteCoverUrl) ?>">
    <?php endif; ?>
    <?php foreach ($jsonLdList as $ld): ?>
        <script type="application/ld+json"><?= json_encode($ld, $jsonFlags) ?></script>
    <?php endforeach; ?>
<?php endif; ?>
<style>
    .dblog-post-wrap { max-width: 880px; margin: 24px auto 56px; padding: 0 14px; font-family: inherit; }
    .dblog-article { background: #ffffff; color: #0f172a; border: 1px solid rgba(15,23,42,0.12); border-radius: 18px; padding: clamp(20px, 4vw, 42px); box-shadow: 0 16px 40px rgba(2,6,23,0.16); line-height: 1.75; }
    .dblog-crumb { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; font-size: 13px; color: #475569; margin-bottom: 14px; }
    .dblog-crumb a { color: #0f172a; font-weight: 700; text-decoration: none; }
    .dblog-crumb a:hover { color: #b45309; }
    .dblog-meta-bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; font-size: 12.5px; color: #475569; margin-bottom: 10px; }
    .dblog-cat-chip { background: #fef3c7; color: #92400e; padding: 4px 11px; border-radius: 99px; font-weight: 800; text-transform: uppercase; text-decoration: none; font-size: 11px; letter-spacing: 0.4px; }
    .dblog-h1 { margin: 6px 0 14px; font-size: clamp(24px, 4vw, 36px); line-height: 1.22; font-weight: 800; color: #0f172a; }
    .dblog-lead { margin: 0 0 20px; font-size: 16.5px; color: #334155; line-height: 1.6; }
    .dblog-cover { width: 100%; height: auto; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 14px; margin: 14px 0 26px; display: block; background: #0f172a; }

    .dblog-paragraph { font-size: 16.5px; margin: 0 0 18px; color: #1e293b; }
    .dblog-heading { margin: 30px 0 12px; color: #0f172a; font-weight: 800; line-height: 1.3; }
    .dblog-h2 { font-size: clamp(20px, 2.8vw, 25px); }
    .dblog-h3 { font-size: clamp(18px, 2.4vw, 21px); }
    .dblog-figure { margin: 24px 0; }
    .dblog-img { width: 100%; height: auto; border-radius: 12px; display: block; }
    .dblog-video-wrap { position: relative; width: 100%; aspect-ratio: 16 / 9; border-radius: 14px; overflow: hidden; background: #0f172a; box-shadow: 0 10px 26px rgba(2,6,23,0.16); }
    .dblog-video-wrap iframe, .dblog-video-wrap video { width: 100%; height: 100%; border: 0; display: block; }
    .dblog-caption { font-size: 13px; color: #475569; text-align: center; margin-top: 8px; }

    .dblog-table-block { margin: 26px 0; }
    .dblog-table-caption { font-size: 14.5px; font-weight: 800; color: #0f172a; margin-bottom: 8px; display: flex; align-items: center; gap: 6px; }
    .dblog-table-scroll { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; border-radius: 12px; border: 1.5px solid rgba(212,175,55,0.45); box-shadow: 0 8px 22px rgba(2,6,23,0.08); background: #ffffff; }
    .dblog-table { width: 100%; border-collapse: collapse; min-width: 440px; font-size: 14.5px; color: #1e293b; }
    .dblog-table thead th { background: #0f172a; color: #F0D060; font-weight: 800; text-align: left; padding: 13px 16px; border-bottom: 2px solid #D4AF37; white-space: nowrap; font-size: 13px; text-transform: uppercase; letter-spacing: 0.4px; }
    .dblog-table tbody td { padding: 12px 16px; border-bottom: 1px solid rgba(15,23,42,0.08); line-height: 1.45; }
    .dblog-table tbody tr.dblog-table-alt td { background: #f8fafc; }
    .dblog-table tbody tr:last-child td { border-bottom: none; }
    .dblog-table tbody tr:hover td { background: #fefce8; }
    .dblog-table td.dblog-table-key { font-weight: 800; color: #0f172a; white-space: nowrap; }

    .dblog-quote { margin: 22px 0; padding: 16px 20px; background: #fffbeb; border-left: 4px solid #D4AF37; border-radius: 0 12px 12px 0; color: #1e293b; font-size: 15.5px; line-height: 1.65; }
    .dblog-list { margin: 0 0 18px; padding-left: 24px; color: #1e293b; font-size: 16px; line-height: 1.75; }
    .dblog-list li { margin-bottom: 6px; }

    .dblog-pros-cons { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px; margin: 24px 0; }
    .dblog-pros { background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 12px; padding: 16px 18px; color: #064e3b; }
    .dblog-cons { background: #fffbeb; border: 1px solid #fde68a; border-radius: 12px; padding: 16px 18px; color: #78350f; }
    .dblog-pros ul, .dblog-cons ul { margin: 10px 0 0; padding-left: 18px; }
    .dblog-pros li, .dblog-cons li { margin-bottom: 6px; font-size: 14.5px; }

    .dblog-offer-card { display: flex; flex-wrap: wrap; gap: 18px; align-items: center; background: linear-gradient(135deg, #f8fafc, #ecfdf5); border: 2px solid #059669; border-radius: 16px; padding: 20px; margin: 28px 0; box-shadow: 0 12px 26px rgba(5,150,105,0.12); }
    .dblog-offer-media img { width: 150px; height: 150px; object-fit: cover; border-radius: 12px; display: block; }
    .dblog-offer-body { flex: 1 1 240px; }
    .dblog-offer-badge { display: inline-block; background: #059669; color: #ffffff; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; padding: 4px 10px; border-radius: 99px; margin-bottom: 8px; }
    .dblog-offer-title { margin: 0 0 8px; font-size: 19px; font-weight: 800; color: #0f172a; line-height: 1.3; }
    .dblog-offer-prices { display: flex; align-items: baseline; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; }
    .dblog-offer-was { text-decoration: line-through; color: #64748b; font-size: 14px; }
    .dblog-offer-disc { background: #fef3c7; color: #92400e; font-size: 12px; font-weight: 800; padding: 3px 8px; border-radius: 6px; }
    .dblog-offer-now { font-size: 26px; font-weight: 900; color: #047857; }
    .dblog-offer-cta { display: inline-flex; align-items: center; justify-content: center; min-height: 46px; background: #059669; color: #ffffff; text-decoration: none; padding: 11px 22px; border-radius: 10px; font-weight: 800; font-size: 15px; box-shadow: 0 6px 16px rgba(5,150,105,0.28); }
    .dblog-offer-cta:hover { background: #047857; }

    .dblog-cta-banner { background: linear-gradient(135deg, #0f172a, #1e293b); color: #ffffff; border: 2px solid rgba(245,158,11,0.5); border-radius: 16px; padding: 28px 22px; text-align: center; margin: 30px 0; }
    .dblog-cta-banner h3 { margin: 0 0 8px; font-size: 22px; color: inherit; }
    .dblog-cta-banner p { margin: 0 0 14px; font-size: 15px; color: inherit; opacity: 0.88; }
    .dblog-cta-btn { display: inline-flex; align-items: center; justify-content: center; min-height: 46px; background: #f59e0b; color: #0f172a; text-decoration: none; padding: 12px 26px; border-radius: 999px; font-weight: 900; font-size: 15px; }
    .dblog-cta-btn:hover { background: #fbbf24; }

    .dblog-faq { margin: 30px 0; }
    .dblog-faq h2, .dblog-faq h3 { color: #0f172a; margin-bottom: 12px; }
    .dblog-faq-item { background: #f8fafc; border: 1px solid rgba(15,23,42,0.12); border-radius: 10px; padding: 14px 16px; margin-bottom: 10px; }
    .dblog-faq-item summary { font-weight: 800; color: #0f172a; cursor: pointer; font-size: 15.5px; }
    .dblog-faq-item p { margin: 10px 0 0; color: #334155; font-size: 14.5px; }

    .dblog-related { margin-top: 38px; padding-top: 24px; border-top: 2px solid rgba(15,23,42,0.08); }
    .dblog-related-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 14px; }
    .dblog-related-card { display: block; background: #f8fafc; border: 1px solid rgba(15,23,42,0.12); border-radius: 12px; padding: 14px 16px; text-decoration: none; color: #0f172a; }
    .dblog-related-card:hover { border-color: #f59e0b; }

    @media (max-width: 600px) {
        .dblog-offer-media img { width: 100%; height: auto; aspect-ratio: 1 / 1; max-width: 240px; margin: 0 auto; }
        .dblog-offer-cta, .dblog-cta-btn { width: 100%; }
    }
</style>

<div class="dblog-post-wrap">
    <article class="dblog-article">
        <?php if ($post->type === 'article'): ?>
            <?php
            $pubBr = $dateFormatter->formatPublishedBr($post->publishedAt ?? $post->createdAt);
            $readMins = $readingTime->estimateMinutes($post);
            $catHref = $categoryDto !== null
                ? ($baseUrl . '/blog/categoria/' . $categoryDto->slug)
                : ($baseUrl . '/blog?cat=' . rawurlencode($post->category));
            ?>
            <nav class="dblog-crumb" aria-label="Navegação estrutural">
                <a href="<?= $esc($baseUrl ?: '/') ?>">Início</a>
                <span>›</span>
                <a href="<?= $esc($baseUrl . '/blog') ?>">Blog</a>
                <span>›</span>
                <a href="<?= $esc($catHref) ?>"><?= $esc($post->category) ?></a>
            </nav>
            <div class="dblog-meta-bar">
                <a href="<?= $esc($catHref) ?>" class="dblog-cat-chip"><?= $esc($post->category) ?></a>
                <?php if ($pubBr !== ''): ?><span>📅 Publicado em <?= $esc($pubBr) ?></span><?php endif; ?>
                <span>⏱️ <?= $readMins ?> min de leitura</span>
            </div>
        <?php endif; ?>

        <h1 class="dblog-h1"><?= $esc($post->title) ?></h1>

        <?php if ($post->excerpt !== ''): ?>
            <p class="dblog-lead"><?= $esc($post->excerpt) ?></p>
        <?php endif; ?>

        <?php if ($safeCoverUrl !== ''): ?>
            <img src="<?= $esc($safeCoverUrl) ?>" alt="<?= $esc($post->title) ?>" width="820" height="461" fetchpriority="high" decoding="async" class="dblog-cover">
        <?php endif; ?>

        <div class="dblog-content">
            <?= $renderedBlocks ?>
        </div>

        <?php if (!empty($post->tags)): ?>
            <div style="margin-top: 28px; display: flex; flex-wrap: wrap; gap: 6px;">
                <?php foreach ($post->tags as $t): ?>
                    <span style="background: #f1f5f9; color: #334155; border: 1px solid rgba(15,23,42,0.1); padding: 4px 11px; border-radius: 99px; font-size: 12px; font-weight: 700;">#<?= $esc($t) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($relatedPosts) && is_array($relatedPosts)): ?>
            <section class="dblog-related">
                <h2 style="margin: 0 0 16px; font-size: 20px; font-weight: 800; color: #0f172a;">Artigos Relacionados em <?= $esc($post->category) ?></h2>
                <div class="dblog-related-grid">
                    <?php foreach ($relatedPosts as $rp): ?>
                        <?php $rpUrl = $baseUrl . '/blog/' . $rp->slug; ?>
                        <a href="<?= $esc($rpUrl) ?>" class="dblog-related-card">
                            <strong style="display: block; font-size: 15px; line-height: 1.35; margin-bottom: 6px;"><?= $esc($rp->title) ?></strong>
                            <?php if ($rp->excerpt !== ''): ?>
                                <?php $shortExcerpt = mb_strlen($rp->excerpt) > 90 ? (mb_substr($rp->excerpt, 0, 90) . '...') : $rp->excerpt; ?>
                                <span style="font-size: 12.5px; color: #475569;"><?= $esc($shortExcerpt) ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </article>
</div>
