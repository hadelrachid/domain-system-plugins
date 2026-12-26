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
$isAdultPost = \DomainSystem\Plugins\domain_blog\Services\BlogAdultContentClassifier::isAdultPost($post);
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$articleCss = (string)(require __DIR__ . '/_article_styles.php');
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
<?= $articleCss ?>
</style>

<div id="dblogPostPage" class="dblog-post-page" data-dblog-theme="light" data-dblog-font="md">
<script>
(function(){
    var root = document.getElementById('dblogPostPage');
    if (!root) return;
    try {
        var t = localStorage.getItem('dblog_reader_theme');
        var f = localStorage.getItem('dblog_reader_font');
        if (t === 'dark' || t === 'contrast') root.setAttribute('data-dblog-theme', t);
        if (f === 'sm' || f === 'lg') root.setAttribute('data-dblog-font', f);
    } catch(e){}
})();
</script>
<div class="dblog-post-wrap">
    <article class="dblog-article">
        <div class="dblog-a11y-bar" role="region" aria-label="Acessibilidade e conforto de leitura">
            <div class="dblog-a11y-group">
                <span class="dblog-a11y-label">Leitura:</span>
                <button type="button" class="dblog-a11y-btn active" aria-pressed="true" data-set-theme="light" onclick="dblogSetReaderTheme('light')">☀️ Claro</button>
                <button type="button" class="dblog-a11y-btn" aria-pressed="false" data-set-theme="dark" onclick="dblogSetReaderTheme('dark')">🌙 Escuro</button>
                <button type="button" class="dblog-a11y-btn" aria-pressed="false" data-set-theme="contrast" onclick="dblogSetReaderTheme('contrast')">👁️ Alto Contraste</button>
            </div>
            <div class="dblog-a11y-group">
                <span class="dblog-a11y-label">Fonte:</span>
                <button type="button" class="dblog-a11y-btn" aria-pressed="false" data-set-font="sm" onclick="dblogSetReaderFont('sm')" title="Diminuir fonte">A-</button>
                <button type="button" class="dblog-a11y-btn active" aria-pressed="true" data-set-font="md" onclick="dblogSetReaderFont('md')" title="Fonte padrão">A</button>
                <button type="button" class="dblog-a11y-btn" aria-pressed="false" data-set-font="lg" onclick="dblogSetReaderFont('lg')" title="Aumentar fonte">A+</button>
            </div>
        </div>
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
            <div class="dblog-tags-wrap">
                <?php foreach ($post->tags as $t): ?>
                    <span class="dblog-tag-pill">#<?= $esc($t) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($relatedPosts) && is_array($relatedPosts)): ?>
            <section class="dblog-related">
                <h2>Artigos Relacionados em <?= $esc($post->category) ?></h2>
                <div class="dblog-related-grid">
                    <?php foreach ($relatedPosts as $rp): ?>
                        <?php $rpUrl = $baseUrl . '/blog/' . $rp->slug; ?>
                        <a href="<?= $esc($rpUrl) ?>" class="dblog-related-card">
                            <strong style="display: block; font-size: 15px; line-height: 1.35; margin-bottom: 6px;"><?= $esc($rp->title) ?></strong>
                            <?php if ($rp->excerpt !== ''): ?>
                                <?php $shortExcerpt = mb_strlen($rp->excerpt) > 90 ? (mb_substr($rp->excerpt, 0, 90) . '...') : $rp->excerpt; ?>
                                <span style="font-size: 12.5px; opacity: 0.82;"><?= $esc($shortExcerpt) ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </article>
</div>
</div>
<script>
(function(){
    var root = document.getElementById('dblogPostPage');
    if (!root) return;
    function apply(theme, font) {
        var t = (theme === 'dark' || theme === 'contrast') ? theme : 'light';
        var f = (font === 'sm' || font === 'lg') ? font : 'md';
        root.setAttribute('data-dblog-theme', t);
        root.setAttribute('data-dblog-font', f);
        root.querySelectorAll('[data-set-theme]').forEach(function(b){
            var act = b.getAttribute('data-set-theme') === t;
            b.classList.toggle('active', act);
            b.setAttribute('aria-pressed', act ? 'true' : 'false');
        });
        root.querySelectorAll('[data-set-font]').forEach(function(b){
            var act = b.getAttribute('data-set-font') === f;
            b.classList.toggle('active', act);
            b.setAttribute('aria-pressed', act ? 'true' : 'false');
        });
    }
    window.dblogSetReaderTheme = function(t){
        try { localStorage.setItem('dblog_reader_theme', t); } catch(e){}
        apply(t, root.getAttribute('data-dblog-font'));
    };
    window.dblogSetReaderFont = function(f){
        try { localStorage.setItem('dblog_reader_font', f); } catch(e){}
        apply(root.getAttribute('data-dblog-theme'), f);
    };
    try {
        apply(localStorage.getItem('dblog_reader_theme') || 'light', localStorage.getItem('dblog_reader_font') || 'md');
    } catch(e){}
    root.addEventListener('click', function(ev) {
        var btn = ev.target && ev.target.closest ? ev.target.closest('[data-dblog-copy]') : null;
        if (!btn) return;
        var code = btn.getAttribute('data-dblog-copy') || '';
        if (!code) return;
        if (!btn.dataset.origLabel) btn.dataset.origLabel = btn.textContent;
        var orig = btn.dataset.origLabel;
        var done = function() {
            btn.textContent = '✅ Copiado!';
            if (btn._copyTimer) clearTimeout(btn._copyTimer);
            btn._copyTimer = setTimeout(function(){ btn.textContent = orig; }, 2000);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(code).then(done).catch(done);
        } else {
            try {
                var ta = document.createElement('textarea');
                ta.value = code;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
            } catch(e){}
            done();
        }
    });
    <?php if (!empty($post->id) && $post->status === 'published'): ?>
    var trackEndpoint = <?= json_encode($baseUrl . '/api/blog/' . (int)$post->id . '/event', $jsonFlags) ?>;
    var sendMetric = function(evtType) {
        try {
            var body = new URLSearchParams();
            body.append('type', evtType);
            var sent = false;
            if (navigator.sendBeacon) {
                sent = navigator.sendBeacon(trackEndpoint, body);
            }
            if (!sent && window.fetch) {
                fetch(trackEndpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: body.toString(),
                    keepalive: true,
                    credentials: 'same-origin'
                }).catch(function(){});
            }
        } catch(e){}
    };
    try {
        var viewKey = 'dblog_viewed_' + <?= (int)$post->id ?>;
        if (!sessionStorage.getItem(viewKey)) {
            sessionStorage.setItem(viewKey, '1');
            sendMetric('view');
        }
    } catch(e) {
        sendMetric('view');
    }
    root.addEventListener('click', function(ev) {
        var link = ev.target && ev.target.closest
            ? ev.target.closest('.dblog-offer-cta, .dblog-cta-btn, .dblog-compare-cta, .dblog-coupon-cta, .dblog-content a[href*="/produto/"]')
            : null;
        if (link) {
            sendMetric('offer_click');
        }
    });
    <?php endif; ?>
})();
</script>
<?php if ($isAdultPost): ?>
<meta name="rating" content="adult">
<div id="dblogAgeGateModal" style="display: none; position: fixed; inset: 0; background: rgba(2,6,23,0.94); z-index: 99999; align-items: center; justify-content: center; backdrop-filter: blur(12px); padding: 16px;">
    <div role="dialog" aria-modal="true" style="background: #0f172a; border: 1px solid rgba(239,68,68,0.55); border-radius: 16px; padding: 28px 24px; max-width: 440px; width: 100%; text-align: center; box-shadow: 0 24px 60px rgba(0,0,0,0.85); color: #f8fafc; font-family: system-ui, -apple-system, sans-serif;">
        <div style="font-size: 42px; margin-bottom: 12px;">🔞</div>
        <h2 style="color: #fff; font-size: 1.25rem; font-weight: 800; margin: 0 0 10px 0;">Review Exclusivo para Maiores de 18 Anos</h2>
        <p style="color: #cbd5e1; font-size: 0.9rem; line-height: 1.55; margin: 0 0 22px 0;">
            Este guia/review aborda produtos de <strong>Lingerie / Sex Shop</strong> e destina-se exclusivamente a maiores de 18 anos. Você confirma ter 18 anos ou mais?
        </p>
        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
            <button type="button" id="dblogConfirmAge18" style="background: #ef4444; color: #fff; border: none; padding: 11px 20px; border-radius: 9px; font-weight: 800; cursor: pointer; font-size: 0.9rem;">
                Sim, tenho 18+ anos
            </button>
            <a href="<?= $esc($baseUrl . '/blog') ?>" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.16); color: #e2e8f0; padding: 11px 18px; border-radius: 9px; text-decoration: none; font-size: 0.9rem; font-weight: 700;">
                Não, voltar ao Blog
            </a>
        </div>
    </div>
</div>
<script>
(function () {
    var modal = document.getElementById('dblogAgeGateModal');
    var btn = document.getElementById('dblogConfirmAge18');
    var page = document.getElementById('dblogPostPage');
    var verified = false;
    try { verified = localStorage.getItem('age_verified_18') === 'true'; } catch(e) {}
    if (modal && !verified) {
        modal.style.display = 'flex';
        if (page) { page.style.filter = 'blur(16px)'; page.style.pointerEvents = 'none'; }
        if (btn) {
            btn.addEventListener('click', function () {
                try { localStorage.setItem('age_verified_18', 'true'); } catch(e) {}
                modal.style.display = 'none';
                if (page) { page.style.filter = ''; page.style.pointerEvents = ''; }
            });
        }
    }
})();
</script>
<?php endif; ?>
