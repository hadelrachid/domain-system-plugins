<?php

declare(strict_types=1);

/**
 * @var \DomainSystem\Plugins\domain_blog\DTO\BlogPostDto $post
 * @var string $renderedBlocks
 * @var list<array<string, mixed>> $jsonLdList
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
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $esc($post->title) ?></title>
    <link rel="canonical" href="<?= $esc($canonicalUrl) ?>">
    <?php if ($post->excerpt !== ''): ?>
        <meta name="description" content="<?= $esc($post->excerpt) ?>">
        <meta property="og:description" content="<?= $esc($post->excerpt) ?>">
    <?php endif; ?>
    <meta property="og:type" content="<?= $esc($ogType) ?>">
    <meta property="og:title" content="<?= $esc($post->title) ?>">
    <meta property="og:url" content="<?= $esc($canonicalUrl) ?>">
    <?php if ($absoluteCoverUrl !== ''): ?>
        <meta property="og:image" content="<?= $esc($absoluteCoverUrl) ?>">
        <meta name="twitter:card" content="summary_large_image">
    <?php else: ?>
        <meta name="twitter:card" content="summary">
    <?php endif; ?>
    <?php foreach ($jsonLdList as $ld): ?>
        <script type="application/ld+json"><?= json_encode($ld, $jsonFlags) ?></script>
    <?php endforeach; ?>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; line-height: 1.7; }
        .dblog-article { max-width: 820px; margin: 0 auto; padding: 36px 18px 64px; }
        .dblog-cover { width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 12px; margin: 18px 0 24px; display: block; }
        .dblog-paragraph { font-size: 16.5px; margin: 0 0 16px; color: #1e293b; }
        .dblog-heading { margin: 28px 0 12px; color: #0f172a; }
        .dblog-figure { margin: 22px 0; }
        .dblog-img { width: 100%; height: auto; border-radius: 10px; display: block; }
        .dblog-caption { font-size: 13px; color: #64748b; text-align: center; margin-top: 6px; }
        .dblog-pros-cons { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px; margin: 22px 0; }
        .dblog-pros, .dblog-cons { background: #fff; border: 1px solid rgba(15,23,42,0.1); border-radius: 10px; padding: 14px 16px; }
        .dblog-offer-card { display: flex; flex-wrap: wrap; gap: 18px; align-items: center; background: #fff; border: 2px solid #10b981; border-radius: 14px; padding: 18px; margin: 26px 0; box-shadow: 0 10px 24px rgba(15,23,42,0.06); }
        .dblog-offer-media img { width: 140px; height: 140px; object-fit: cover; border-radius: 10px; display: block; }
        .dblog-offer-body { flex: 1 1 240px; }
        .dblog-offer-badge { display: inline-block; background: #dcfce7; color: #166534; font-size: 11px; font-weight: 800; padding: 3px 8px; border-radius: 6px; margin-bottom: 6px; }
        .dblog-offer-title { margin: 0 0 8px; font-size: 18px; }
        .dblog-offer-prices { display: flex; align-items: baseline; gap: 8px; margin-bottom: 12px; }
        .dblog-offer-was { text-decoration: line-through; color: #64748b; font-size: 13.5px; }
        .dblog-offer-disc { background: #fef3c7; color: #92400e; font-size: 11.5px; font-weight: 800; padding: 2px 6px; border-radius: 4px; }
        .dblog-offer-now { font-size: 22px; color: #059669; }
        .dblog-offer-cta { display: inline-block; background: #059669; color: #fff; text-decoration: none; padding: 10px 18px; border-radius: 8px; font-weight: 800; font-size: 14px; }
        .dblog-cta-banner { background: linear-gradient(135deg, #0f172a, #1e293b); color: #fff; border-radius: 14px; padding: 26px; text-align: center; margin: 28px 0; }
        .dblog-cta-btn { display: inline-block; background: #f59e0b; color: #0f172a; text-decoration: none; padding: 12px 22px; border-radius: 999px; font-weight: 800; margin-top: 8px; }
        .dblog-faq { margin: 28px 0; }
        .dblog-faq-item { background: #fff; border: 1px solid rgba(15,23,42,0.1); border-radius: 8px; padding: 12px 14px; margin-bottom: 8px; }
        .dblog-faq-item summary { font-weight: 700; cursor: pointer; }
    </style>
</head>
<body>
    <article class="dblog-article">
        <?php if ($post->type === 'article'): ?>
            <?php
            $pubBr = $dateFormatter->formatPublishedBr($post->publishedAt ?? $post->createdAt);
            $readMins = $readingTime->estimateMinutes($post);
            $catHref = $categoryDto !== null
                ? ($baseUrl . '/blog/categoria/' . $categoryDto->slug)
                : ($baseUrl . '/blog?cat=' . rawurlencode($post->category));
            ?>
            <div style="margin-bottom: 12px;"><a href="<?= $esc($baseUrl . '/blog') ?>" style="color: #475569; text-decoration: none; font-size: 13px; font-weight: 600;">← Voltar ao Blog</a></div>
            <div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; font-size: 12.5px; color: #64748b; margin-bottom: 6px;">
                <a href="<?= $esc($catHref) ?>" style="background: #fef3c7; color: #92400e; padding: 3px 9px; border-radius: 99px; font-weight: 800; text-transform: uppercase; text-decoration: none; font-size: 11px;"><?= $esc($post->category) ?></a>
                <?php if ($pubBr !== ''): ?><span>📅 Publicado em <?= $esc($pubBr) ?></span><?php endif; ?>
                <span>⏱️ <?= $readMins ?> min de leitura</span>
            </div>
        <?php endif; ?>
        <h1 style="margin: 6px 0 12px; font-size: clamp(26px, 4vw, 38px); line-height: 1.2;"><?= $esc($post->title) ?></h1>
        <?php if ($safeCoverUrl !== ''): ?>
            <img src="<?= $esc($safeCoverUrl) ?>" alt="<?= $esc($post->title) ?>" width="820" height="461" class="dblog-cover">
        <?php endif; ?>

        <div class="dblog-content">
            <?= $renderedBlocks ?>
        </div>

        <?php if (!empty($post->tags)): ?>
            <div style="margin-top: 28px; display: flex; flex-wrap: wrap; gap: 6px;">
                <?php foreach ($post->tags as $t): ?>
                    <span style="background: #e2e8f0; color: #334155; padding: 4px 10px; border-radius: 99px; font-size: 12px; font-weight: 600;">#<?= $esc($t) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($relatedPosts) && is_array($relatedPosts)): ?>
            <section style="margin-top: 44px; padding-top: 24px; border-top: 2px solid rgba(15,23,42,0.08);">
                <h2 style="margin: 0 0 16px; font-size: 20px;">Artigos Relacionados em <?= $esc($post->category) ?></h2>
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 16px;">
                    <?php foreach ($relatedPosts as $rp): ?>
                        <?php $rpUrl = $baseUrl . '/blog/' . $rp->slug; ?>
                        <a href="<?= $esc($rpUrl) ?>" style="display: block; background: #fff; border: 1px solid rgba(15,23,42,0.1); border-radius: 10px; padding: 14px; text-decoration: none; color: #0f172a;">
                            <strong style="display: block; font-size: 15px; line-height: 1.35; margin-bottom: 6px;"><?= $esc($rp->title) ?></strong>
                            <?php if ($rp->excerpt !== ''): ?>
                                <?php $shortExcerpt = mb_strlen($rp->excerpt) > 90 ? (mb_substr($rp->excerpt, 0, 90) . '...') : $rp->excerpt; ?>
                                <span style="font-size: 12.5px; color: #64748b;"><?= $esc($shortExcerpt) ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </article>
</body>
</html>
