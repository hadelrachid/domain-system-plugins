<?php
/**
 * Central de Manuais & Tutoriais em 2 Colunas (`/admin/manuals`).
 *
 * @var array<int, \DomainSystem\Plugins\domain_manual\DTO\ManualArticleDto> $coreArticles
 * @var array<string, \DomainSystem\Plugins\domain_manual\DTO\ManualArticleDto> $pluginArticlesBySlug
 * @var array<string, \DomainSystem\Plugins\domain_manual\DTO\ManualArticleDto> $articlesBySlug
 * @var array<string, array<string, mixed>> $installedPlugins
 * @var ?\DomainSystem\Plugins\domain_manual\DTO\ManualArticleDto $activeArticle
 * @var ?array<string, mixed> $selectedMissingPlugin
 * @var string $renderedHtml
 * @var string $flashSuccess
 * @var string $flashError
 * @var string $csrfToken
 * @var string $baseUrl
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$activeSlug = $activeArticle?->slug ?? ($selectedMissingPlugin['slug'] ?? '');

$writtenCount = 0;
foreach ($installedPlugins as $pSlug => $pMeta) {
    if (isset($pluginArticlesBySlug[$pSlug]) || isset($articlesBySlug[$pMeta['manual_slug']])) {
        $writtenCount++;
    }
}
?>
<style>
    .dm-shell { max-width: 1320px; margin: 0 auto; color: #e2e8f0; }
    .dm-topbar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 18px; }
    .dm-topbar h1 { margin: 0; font-size: 22px; font-weight: 800; color: #fff; display: flex; align-items: center; gap: 10px; }
    .dm-topbar-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .dm-btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 13px; border-radius: 8px; font-size: 13px; font-weight: 600; text-decoration: none; border: 1px solid rgba(255,255,255,0.14); background: rgba(255,255,255,0.05); color: #e2e8f0; cursor: pointer; transition: all .15s; }
    .dm-btn:hover { background: rgba(255,255,255,0.1); border-color: rgba(255,255,255,0.28); color: #fff; }
    .dm-btn-primary { background: #0ea5e9; border-color: #0ea5e9; color: #082f49; font-weight: 700; }
    .dm-btn-primary:hover { background: #38bdf8; border-color: #38bdf8; color: #082f49; }

    .dm-layout { display: grid; grid-template-columns: 290px minmax(0, 1fr); gap: 20px; align-items: start; }
    @media (max-width: 960px) { .dm-layout { grid-template-columns: 1fr; } }

    .dm-sidebar { background: rgba(15, 23, 42, 0.72); border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; padding: 14px; position: sticky; top: 16px; max-height: calc(100vh - 110px); overflow-y: auto; }
    .dm-search { width: 100%; box-sizing: border-box; padding: 9px 12px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.14); background: rgba(2, 6, 23, 0.7); color: #f8fafc; font-size: 13px; margin-bottom: 14px; }
    .dm-search:focus { outline: none; border-color: #38bdf8; }
    .dm-group-title { font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.7px; color: #94a3b8; margin: 14px 6px 6px; display: flex; justify-content: space-between; align-items: center; }
    .dm-nav-item { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 10px; border-radius: 8px; text-decoration: none; color: #cbd5e1; font-size: 13px; margin-bottom: 3px; border: 1px solid transparent; transition: all .14s; }
    .dm-nav-item:hover { background: rgba(255,255,255,0.06); color: #fff; }
    .dm-nav-item.is-active { background: rgba(14, 165, 233, 0.16); border-color: rgba(56, 189, 248, 0.45); color: #fff; font-weight: 700; }
    .dm-nav-left { display: flex; align-items: center; gap: 8px; min-width: 0; }
    .dm-nav-label { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .dm-dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
    .dm-dot-ready { background: #10b981; box-shadow: 0 0 6px rgba(16,185,129,0.55); }
    .dm-dot-empty { background: rgba(148,163,184,0.35); }

    .dm-reader { background: rgba(15, 23, 42, 0.72); border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; padding: 28px 32px; min-height: 520px; }
    @media (max-width: 640px) { .dm-reader { padding: 18px; } }
    .dm-reader-head { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 14px; border-bottom: 1px solid rgba(255,255,255,0.1); padding-bottom: 18px; margin-bottom: 24px; }
    .dm-breadcrumb { font-size: 12px; color: #94a3b8; margin-bottom: 6px; }
    .dm-reader-title { margin: 0; font-size: 24px; font-weight: 800; color: #fff; display: flex; align-items: center; gap: 10px; }
    .dm-reader-sub { margin: 8px 0 0; font-size: 14px; color: #94a3b8; line-height: 1.55; max-width: 720px; }
    .dm-meta-row { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; font-size: 11.5px; color: #94a3b8; }
    .dm-pill { padding: 2px 9px; border-radius: 999px; font-weight: 700; border: 1px solid rgba(255,255,255,0.14); }
    .dm-pill-pub { background: rgba(16,185,129,0.14); color: #6ee7b7; border-color: rgba(16,185,129,0.35); }
    .dm-pill-draft { background: rgba(245,158,11,0.15); color: #fcd34d; border-color: rgba(245,158,11,0.4); }

    /* Blocos renderizados */
    .dm-block { margin-bottom: 24px; }
    .dm-block-heading { font-size: 17px; font-weight: 700; color: #38bdf8; margin: 0 0 10px; }
    .dm-prose { font-size: 14.5px; line-height: 1.78; color: #cbd5e1; }
    .dm-prose h2, .dm-prose h3, .dm-prose h4 { color: #fff; margin: 18px 0 8px; }
    .dm-prose p { margin: 0 0 12px; }
    .dm-prose ul, .dm-prose ol { margin: 0 0 14px; padding-left: 22px; }
    .dm-prose li { margin-bottom: 6px; }
    .dm-prose code { background: rgba(2,6,23,0.7); border: 1px solid rgba(255,255,255,0.12); padding: 1px 6px; border-radius: 5px; font-size: 13px; color: #7dd3fc; }
    .dm-prose a { color: #38bdf8; text-decoration: underline; }
    .dm-prose blockquote { border-left: 3px solid #38bdf8; margin: 12px 0; padding: 6px 14px; background: rgba(56,189,248,0.06); color: #e2e8f0; border-radius: 0 6px 6px 0; }

    .dm-video-wrap { position: relative; padding-bottom: 56.25%; height: 0; overflow: hidden; border-radius: 10px; border: 1px solid rgba(255,255,255,0.12); background: #020617; }
    .dm-video-wrap iframe { position: absolute; top: 0; left: 0; width: 100%; height: 100%; }
    .dm-block-image { margin: 0 0 24px; }
    .dm-block-image img { max-width: 100%; height: auto; border-radius: 10px; border: 1px solid rgba(255,255,255,0.12); display: block; }
    .dm-caption { margin: 8px 0 0; font-size: 12.5px; color: #94a3b8; font-style: italic; }

    .dm-callout { border-radius: 10px; padding: 14px 18px; border-left: 4px solid #38bdf8; background: rgba(56,189,248,0.08); }
    .dm-callout-tip { border-left-color: #38bdf8; background: rgba(56,189,248,0.08); }
    .dm-callout-info { border-left-color: #818cf8; background: rgba(129,140,248,0.09); }
    .dm-callout-warning { border-left-color: #f59e0b; background: rgba(245,158,11,0.1); }
    .dm-callout-success { border-left-color: #10b981; background: rgba(16,185,129,0.1); }
    .dm-callout-title { font-weight: 800; font-size: 14px; color: #fff; margin-bottom: 6px; }
    .dm-callout-body p:last-child { margin-bottom: 0; }

    .dm-checklist { background: rgba(2, 6, 23, 0.5); border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 16px 18px; }
    .dm-checklist-title { font-weight: 800; font-size: 14px; color: #6ee7b7; margin-bottom: 12px; }
    .dm-check-item { display: flex; align-items: flex-start; gap: 10px; margin-bottom: 9px; cursor: pointer; font-size: 13.5px; color: #e2e8f0; }
    .dm-check-item input:checked + span { text-decoration: line-through; color: #64748b; }

    .dm-code-block { border: 1px solid rgba(255,255,255,0.12); border-radius: 10px; overflow: hidden; background: #020617; }
    .dm-code-head { display: flex; justify-content: space-between; align-items: center; padding: 8px 14px; background: rgba(255,255,255,0.04); border-bottom: 1px solid rgba(255,255,255,0.08); font-size: 12px; font-weight: 700; color: #94a3b8; }
    .dm-copy-btn { background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.15); color: #e2e8f0; font-size: 11.5px; padding: 3px 9px; border-radius: 6px; cursor: pointer; }
    .dm-code-block pre { margin: 0; padding: 14px; overflow-x: auto; font-size: 13px; color: #7dd3fc; line-height: 1.55; }

    .dm-empty-state { text-align: center; padding: 54px 20px; }
    .dm-flash-ok { background: rgba(16,185,129,0.14); border: 1px solid rgba(16,185,129,0.4); color: #a7f3d0; padding: 11px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px; }
    .dm-flash-err { background: rgba(239,68,68,0.14); border: 1px solid rgba(239,68,68,0.4); color: #fecaca; padding: 11px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px; }
</style>

<div class="dm-shell">
    <div class="dm-topbar">
        <div>
            <h1>📖 Central de Manuais &amp; Tutoriais</h1>
            <div style="font-size: 13px; color: #94a3b8; margin-top: 3px;">
                Documentação organizada por assunto e por plugin — editável com blocos de texto, prints e vídeos do YouTube.
            </div>
        </div>
        <div class="dm-topbar-actions">
            <a href="<?= $e($baseUrl) ?>/admin/manuals/edit?category=core" class="dm-btn dm-btn-primary">+ Novo Manual</a>
            <a href="<?= $e($baseUrl) ?>/admin/manuals/export" class="dm-btn" title="Exportar todos os manuais em JSON">⬇ Exportar JSON</a>
            <form method="POST" action="<?= $e($baseUrl) ?>/admin/manuals/import" enctype="multipart/form-data" style="margin:0; display:inline-flex;">
                <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                <label class="dm-btn" style="margin:0;">
                    ⬆ Importar JSON
                    <input type="file" name="import_json" accept=".json,application/json" style="display:none;" onchange="if(this.files.length) this.form.submit();">
                </label>
            </form>
        </div>
    </div>

    <?php if ($flashSuccess !== ''): ?>
        <div class="dm-flash-ok"><?= $e($flashSuccess) ?></div>
    <?php endif; ?>
    <?php if ($flashError !== ''): ?>
        <div class="dm-flash-err"><?= $e($flashError) ?></div>
    <?php endif; ?>

    <div class="dm-layout">
        <!-- SIDEBAR -->
        <aside class="dm-sidebar">
            <input type="search" id="dmSearchInput" class="dm-search" placeholder="🔎 Filtrar manuais ou plugins..." oninput="dmFilterNav(this.value)">

            <div class="dm-group-title">
                <span>🖥️ Sistema Base (Core OS)</span>
                <span><?= count($coreArticles) ?></span>
            </div>
            <?php foreach ($coreArticles as $cArt): ?>
                <a href="<?= $e($baseUrl) ?>/admin/manuals?doc=<?= $e(urlencode($cArt->slug)) ?>"
                   class="dm-nav-item <?= $activeSlug === $cArt->slug ? 'is-active' : '' ?>"
                   data-search="<?= $e(strtolower($cArt->title . ' ' . $cArt->slug . ' core')) ?>">
                    <span class="dm-nav-left">
                        <span><?= $e($cArt->icon) ?></span>
                        <span class="dm-nav-label"><?= $e($cArt->title) ?></span>
                    </span>
                    <span class="dm-dot dm-dot-ready" title="Manual publicado"></span>
                </a>
            <?php endforeach; ?>

            <div class="dm-group-title" style="margin-top: 18px;">
                <span>🔌 Plugins Instalados</span>
                <span><?= $writtenCount ?>/<?= count($installedPlugins) ?></span>
            </div>
            <?php foreach ($installedPlugins as $pSlug => $pMeta):
                $linked = $pluginArticlesBySlug[$pSlug] ?? ($articlesBySlug[$pMeta['manual_slug']] ?? null);
                $targetDoc = $linked ? $linked->slug : $pSlug;
                $isActiveItem = ($activeSlug === $targetDoc || $activeSlug === $pSlug);
            ?>
                <a href="<?= $e($baseUrl) ?>/admin/manuals?doc=<?= $e(urlencode($targetDoc)) ?>"
                   class="dm-nav-item <?= $isActiveItem ? 'is-active' : '' ?>"
                   data-search="<?= $e(strtolower($pMeta['title'] . ' ' . $pSlug . ' plugin')) ?>">
                    <span class="dm-nav-left">
                        <span><?= $e($linked ? $linked->icon : $pMeta['icon']) ?></span>
                        <span class="dm-nav-label"><?= $e($pMeta['title']) ?></span>
                    </span>
                    <span class="dm-dot <?= $linked ? 'dm-dot-ready' : 'dm-dot-empty' ?>" title="<?= $linked ? 'Manual escrito' : 'Manual ainda não criado' ?>"></span>
                </a>
            <?php endforeach; ?>
        </aside>

        <!-- LEITOR FOCADO -->
        <main class="dm-reader">
            <?php if ($activeArticle !== null): ?>
                <div class="dm-reader-head">
                    <div>
                        <div class="dm-breadcrumb">
                            Central de Manuais › <?= $activeArticle->category === 'core' ? 'Sistema Base (Core OS)' : 'Plugins' ?> › <?= $e($activeArticle->slug) ?>
                        </div>
                        <h2 class="dm-reader-title">
                            <span><?= $e($activeArticle->icon) ?></span>
                            <span><?= $e($activeArticle->title) ?></span>
                        </h2>
                        <?php if ($activeArticle->subtitle !== ''): ?>
                            <p class="dm-reader-sub"><?= $e($activeArticle->subtitle) ?></p>
                        <?php endif; ?>
                        <div class="dm-meta-row">
                            <span class="dm-pill <?= $activeArticle->status === 'published' ? 'dm-pill-pub' : 'dm-pill-draft' ?>">
                                <?= $activeArticle->status === 'published' ? '● Publicado' : '○ Rascunho' ?>
                            </span>
                            <span><?= count($activeArticle->blocks) ?> bloco(s)</span>
                            <span>Atualizado em <?= $e($activeArticle->updatedAt) ?></span>
                        </div>
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <?php if ($activeArticle->adminUrl !== ''): ?>
                            <a href="<?= $e($baseUrl . $activeArticle->adminUrl) ?>" class="dm-btn">⚙️ Abrir Painel ↗</a>
                        <?php endif; ?>
                        <a href="<?= $e($baseUrl) ?>/admin/manuals/edit?doc=<?= $e(urlencode($activeArticle->slug)) ?>" class="dm-btn dm-btn-primary">✏️ Editar Manual</a>
                    </div>
                </div>

                <?= $renderedHtml ?>

            <?php elseif ($selectedMissingPlugin !== null): ?>
                <div class="dm-empty-state">
                    <div style="font-size: 46px; margin-bottom: 12px;"><?= $e($selectedMissingPlugin['icon']) ?></div>
                    <h2 style="margin: 0 0 8px; color: #fff; font-size: 22px;"><?= $e($selectedMissingPlugin['title']) ?> <span style="font-size: 13px; color: #38bdf8;">v<?= $e($selectedMissingPlugin['version']) ?></span></h2>
                    <p style="color: #94a3b8; max-width: 560px; margin: 0 auto 22px; font-size: 14px; line-height: 1.6;">
                        <?= $selectedMissingPlugin['description'] !== '' ? $e($selectedMissingPlugin['description']) : 'Este plugin ainda não possui um manual editado na Central de Manuais.' ?>
                    </p>
                    <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                        <a href="<?= $e($baseUrl) ?>/admin/manuals/edit?plugin=<?= $e(urlencode((string)$selectedMissingPlugin['slug'])) ?>" class="dm-btn dm-btn-primary">
                            ✏️ Criar Manual deste Plugin
                        </a>
                        <?php if (!empty($selectedMissingPlugin['admin_url'])): ?>
                            <a href="<?= $e($baseUrl . $selectedMissingPlugin['admin_url']) ?>" class="dm-btn">⚙️ Abrir Painel do Plugin ↗</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="dm-empty-state">
                    <div style="font-size: 42px; margin-bottom: 10px;">📖</div>
                    <h2 style="margin: 0 0 8px; color: #fff;">Nenhum manual selecionado</h2>
                    <p style="color: #94a3b8; margin-bottom: 20px;">Escolha um item no menu lateral ou crie seu primeiro manual.</p>
                    <a href="<?= $e($baseUrl) ?>/admin/manuals/edit?category=core" class="dm-btn dm-btn-primary">+ Criar Primeiro Manual</a>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<script>
function dmFilterNav(q) {
    const term = (q || '').toLowerCase().trim();
    document.querySelectorAll('.dm-nav-item').forEach(el => {
        const hay = el.getAttribute('data-search') || '';
        el.style.display = (term === '' || hay.includes(term)) ? 'flex' : 'none';
    });
}

function dmCopyCode(btn) {
    const pre = btn.closest('.dm-code-block')?.querySelector('pre code');
    if (!pre) return;
    navigator.clipboard.writeText(pre.textContent || '').then(() => {
        const old = btn.textContent;
        btn.textContent = '✓ Copiado!';
        setTimeout(() => { btn.textContent = old; }, 1800);
    });
}

(function initManualChecklists() {
    const KEY = 'dm_manual_checks_v1';
    let state = {};
    try { state = JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) {}
    document.querySelectorAll('.dm-check-input').forEach(cb => {
        const k = cb.getAttribute('data-check-key');
        if (k && state[k] === true) cb.checked = true;
        cb.addEventListener('change', () => {
            if (!k) return;
            state[k] = cb.checked;
            try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {}
        });
    });
})();
</script>
