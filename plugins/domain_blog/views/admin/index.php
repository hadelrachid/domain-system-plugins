<?php

declare(strict_types=1);

/**
 * @var list<\DomainSystem\Plugins\domain_blog\DTO\BlogPostDto> $posts
 * @var list<\DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto> $categories
 * @var string $baseUrl
 * @var string $filterCat
 * @var string $filterType
 * @var string $filterStatus
 * @var string $filterQ
 * @var \DomainSystem\Plugins\domain_blog\Services\BlogReadingTimeCalculator $readingTime
 * @var \DomainSystem\Plugins\domain_blog\Services\BlogDateFormatter $dateFormatter
 * @var string $csrfToken
 * @var ?string $flashSuccess
 * @var ?string $flashError
 */
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<div style="max-width: 1160px; margin: 0 auto; padding: 24px 18px; color: #f8fafc; font-family: system-ui, -apple-system, sans-serif;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 18px;">
        <div>
            <h1 style="margin: 0; font-size: 24px; font-weight: 800;">✍️ DomainBlog — Artigos &amp; Landing Pages</h1>
            <p style="margin: 4px 0 0 0; font-size: 13px; color: #94a3b8;">Gerencie artigos por categoria, landing pages com UTM e acompanhe sua Home Editorial em <code><?= $esc($baseUrl) ?>/blog</code>.</p>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="<?= $esc($baseUrl) ?>/blog" target="_blank" rel="noopener" style="background: rgba(56,189,248,0.14); border: 1px solid rgba(56,189,248,0.45); color: #7dd3fc; text-decoration: none; padding: 9px 14px; border-radius: 8px; font-size: 13px; font-weight: 700;">👁️ Ver Blog</a>
            <a href="<?= $esc($baseUrl) ?>/admin/blog/categories" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18); color: #e2e8f0; text-decoration: none; padding: 9px 14px; border-radius: 8px; font-size: 13px; font-weight: 700;">🏷️ Categorias (<?= count($categories) ?>)</a>
            <a href="<?= $esc($baseUrl) ?>/admin/blog/new?type=article" style="background: linear-gradient(135deg, #10b981, #059669); color: #fff; text-decoration: none; padding: 9px 16px; border-radius: 8px; font-size: 13px; font-weight: 700;">+ Novo Artigo</a>
            <a href="<?= $esc($baseUrl) ?>/admin/blog/new?type=landing_page" style="background: linear-gradient(135deg, #f59e0b, #d97706); color: #0f172a; text-decoration: none; padding: 9px 16px; border-radius: 8px; font-size: 13px; font-weight: 800;">⚡ Nova Landing Page</a>
        </div>
    </div>

    <?php if (!empty($flashSuccess)): ?>
        <div style="background: rgba(16,185,129,0.14); border: 1px solid rgba(16,185,129,0.45); color: #6ee7b7; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;"><?= $esc($flashSuccess) ?></div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div style="background: rgba(239,68,68,0.14); border: 1px solid rgba(239,68,68,0.45); color: #fca5a5; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;"><?= $esc($flashError) ?></div>
    <?php endif; ?>

    <?php
    $totalHumanViews = 0;
    $totalOfferClicks = 0;
    foreach ($posts as $metricPost) {
        $totalHumanViews += $metricPost->viewsCount;
        $totalOfferClicks += $metricPost->offerClicksCount;
    }
    $avgCtr = $totalHumanViews > 0 ? round(($totalOfferClicks / $totalHumanViews) * 100, 1) : 0.0;
    ?>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; margin-bottom: 16px;">
        <div style="background: #141a22; border: 1px solid rgba(56,189,248,0.28); border-radius: 10px; padding: 14px 16px;">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                <div style="font-size: 11.5px; color: #94a3b8; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">👁️ Leituras Humanas</div>
                <?php if ($totalHumanViews > 0 || $totalOfferClicks > 0): ?>
                    <form action="<?= $esc($baseUrl) ?>/admin/blog/metrics/reset" method="POST" style="margin: 0;" onsubmit="return DomainBlogDialog.confirmForm(event, this, 'Zerar todas as leituras e cliques registrados no Blog?', { title: 'Zerar Visitas do Blog', confirmText: 'Sim, zerar', danger: true });">
                        <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                        <button type="submit" title="Zerar contadores de visitas e cliques de teste" style="background: rgba(239,68,68,0.14); border: 1px solid rgba(239,68,68,0.4); color: #fca5a5; padding: 2px 8px; border-radius: 5px; font-size: 11px; font-weight: 700; cursor: pointer;">🧹 Zerar Visitas</button>
                    </form>
                <?php endif; ?>
            </div>
            <div style="font-size: 24px; font-weight: 800; color: #7dd3fc; margin-top: 4px;"><?= number_format($totalHumanViews, 0, ',', '.') ?></div>
            <div style="font-size: 11px; color: #64748b; margin-top: 2px;">Robôs e visitas do admin filtrados automaticamente</div>
        </div>
        <div style="background: #141a22; border: 1px solid rgba(16,185,129,0.28); border-radius: 10px; padding: 14px 16px;">
            <div style="font-size: 11.5px; color: #94a3b8; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">🛒 Cliques nas Ofertas</div>
            <div style="font-size: 24px; font-weight: 800; color: #6ee7b7; margin-top: 4px;"><?= number_format($totalOfferClicks, 0, ',', '.') ?></div>
            <div style="font-size: 11px; color: #64748b; margin-top: 2px;">Cards de produto, CTAs e links para a loja</div>
        </div>
        <div style="background: #141a22; border: 1px solid rgba(245,158,11,0.28); border-radius: 10px; padding: 14px 16px;">
            <div style="font-size: 11.5px; color: #94a3b8; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px;">📈 CTR Médio (Blog → Loja)</div>
            <div style="font-size: 24px; font-weight: 800; color: #fcd34d; margin-top: 4px;"><?= number_format($avgCtr, 1, ',', '.') ?>%</div>
            <div style="font-size: 11px; color: #64748b; margin-top: 2px;">Cliques em ofertas ÷ leituras humanas</div>
        </div>
    </div>

    <!-- Barra de Filtros -->
    <form method="GET" action="<?= $esc($baseUrl) ?>/admin/blog" style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 14px; margin-bottom: 16px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
        <input type="text" name="q" value="<?= $esc($filterQ) ?>" placeholder="Buscar por título ou resumo..." style="flex: 1 1 220px; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px;">
        <select name="category" style="background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
            <option value="">Todas as Categorias</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= $esc($cat->name) ?>" <?= strcasecmp($filterCat, $cat->name) === 0 ? 'selected' : '' ?>><?= $esc($cat->name) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="type" style="background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
            <option value="">Todos os Tipos</option>
            <option value="article" <?= $filterType === 'article' ? 'selected' : '' ?>>📝 Artigos</option>
            <option value="landing_page" <?= $filterType === 'landing_page' ? 'selected' : '' ?>>⚡ Landing Pages</option>
        </select>
        <select name="status" style="background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
            <option value="">Todos os Status</option>
            <option value="published" <?= $filterStatus === 'published' ? 'selected' : '' ?>>✅ Publicados</option>
            <option value="paused" <?= $filterStatus === 'paused' ? 'selected' : '' ?>>⏸️ Pausados</option>
            <option value="draft" <?= $filterStatus === 'draft' ? 'selected' : '' ?>>⏳ Rascunhos</option>
        </select>
        <button type="submit" style="background: #2563eb; border: none; color: #fff; padding: 8px 16px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer;">Filtrar</button>
        <?php if ($filterCat !== '' || $filterType !== '' || $filterStatus !== '' || $filterQ !== ''): ?>
            <a href="<?= $esc($baseUrl) ?>/admin/blog" style="color: #94a3b8; text-decoration: none; font-size: 12.5px;">Limpar</a>
        <?php endif; ?>
    </form>

    <div style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; overflow: hidden;">
        <table style="width: 100%; border-collapse: collapse; font-size: 13.5px;">
            <thead>
                <tr style="background: rgba(255,255,255,0.04); text-align: left; color: #94a3b8;">
                    <th style="padding: 12px 14px;">Título &amp; URL</th>
                    <th style="padding: 12px 14px;">Categoria</th>
                    <th style="padding: 12px 14px;">Tipo / Status</th>
                    <th style="padding: 12px 14px;">📊 Leituras / Cliques</th>
                    <th style="padding: 12px 14px;">Publicação</th>
                    <th style="padding: 12px 14px; text-align: right;">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($posts === []): ?>
                    <tr><td colspan="6" style="padding: 28px; text-align: center; color: #94a3b8;">Nenhum conteúdo encontrado com os filtros atuais.</td></tr>
                <?php else: ?>
                    <?php foreach ($posts as $p): ?>
                        <?php
                        $publicUrl = $baseUrl . ($p->type === 'landing_page' ? '/lp/' : '/blog/') . $p->slug;
                        $dateBr = $dateFormatter->formatPublishedBr($p->publishedAt ?? $p->createdAt);
                        $readMins = $readingTime->estimateMinutes($p);
                        ?>
                        <tr style="border-top: 1px solid rgba(255,255,255,0.07);">
                            <td style="padding: 12px 14px;">
                                <strong style="color: #fff;"><?= $esc($p->title) ?></strong>
                                <div style="font-size: 11.5px; color: #94a3b8;"><code><?= $esc($publicUrl) ?></code> • <?= count($p->blocks) ?> blocos • <?= $readMins ?> min</div>
                            </td>
                            <td style="padding: 12px 14px;">
                                <span style="background: rgba(245,158,11,0.16); color: #fcd34d; padding: 3px 8px; border-radius: 6px; font-size: 11.5px; font-weight: 700;"><?= $esc($p->category) ?></span>
                            </td>
                            <td style="padding: 12px 14px;">
                                <div><?= $p->type === 'landing_page' ? '⚡ Landing Page' : '📝 Artigo' ?></div>
                                <div style="margin-top: 4px;">
                                    <?php if ($p->status === 'published'): ?>
                                        <span style="background: rgba(16,185,129,0.2); color: #6ee7b7; padding: 2px 7px; border-radius: 5px; font-size: 11px; font-weight: 700;">✅ Publicado</span>
                                    <?php elseif ($p->status === 'paused'): ?>
                                        <span style="background: rgba(249,115,22,0.22); border: 1px solid rgba(249,115,22,0.45); color: #fdba74; padding: 2px 7px; border-radius: 5px; font-size: 11px; font-weight: 700;">⏸️ Pausado</span>
                                    <?php else: ?>
                                        <span style="background: rgba(245,158,11,0.2); color: #fcd34d; padding: 2px 7px; border-radius: 5px; font-size: 11px; font-weight: 700;">⏳ Rascunho</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="padding: 12px 14px; font-size: 12px; color: #cbd5e1; white-space: nowrap;">
                                <?php $postCtr = $p->getOfferCtrPercent(); ?>
                                <div style="font-weight: 700; color: #7dd3fc;">👁️ <?= number_format($p->viewsCount, 0, ',', '.') ?> leituras</div>
                                <div style="margin-top: 3px; display: flex; align-items: center; gap: 6px;">
                                    <span style="color: #6ee7b7; font-weight: 600;">🛒 <?= number_format($p->offerClicksCount, 0, ',', '.') ?></span>
                                    <span style="background: rgba(245,158,11,0.16); color: #fcd34d; padding: 1px 6px; border-radius: 4px; font-size: 10.5px; font-weight: 700;"><?= number_format($postCtr, 1, ',', '.') ?>% CTR</span>
                                </div>
                            </td>
                            <td style="padding: 12px 14px; font-size: 12px; color: #cbd5e1; white-space: nowrap;">
                                <?= $esc($dateBr ?: '—') ?>
                            </td>
                            <td style="padding: 12px 14px; text-align: right; white-space: nowrap;">
                                <?php if ($p->status === 'published'): ?>
                                    <a href="<?= $esc($publicUrl) ?>" target="_blank" rel="noopener" style="color: #7dd3fc; text-decoration: none; margin-right: 10px; font-weight: 600;">Ver</a>
                                <?php endif; ?>
                                <form action="<?= $esc($baseUrl) ?>/admin/blog/<?= (int)$p->id ?>/toggle-pause" method="POST" style="display: inline; margin-right: 10px;">
                                    <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                                    <input type="hidden" name="return_to" value="list">
                                    <?php if ($p->status === 'published'): ?>
                                        <button type="submit" title="Pausar este post temporariamente para trocar o fornecedor/link" style="background: rgba(249,115,22,0.16); border: 1px solid rgba(249,115,22,0.45); color: #fdba74; padding: 3px 9px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">⏸️ Pausar</button>
                                    <?php elseif ($p->status === 'paused'): ?>
                                        <button type="submit" title="Reativar e colocar este post novamente no ar" style="background: rgba(16,185,129,0.16); border: 1px solid rgba(16,185,129,0.45); color: #6ee7b7; padding: 3px 9px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">▶️ Reativar</button>
                                    <?php else: ?>
                                        <button type="submit" title="Publicar este rascunho no blog" style="background: rgba(56,189,248,0.16); border: 1px solid rgba(56,189,248,0.45); color: #7dd3fc; padding: 3px 9px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">🚀 Publicar</button>
                                    <?php endif; ?>
                                </form>
                                <a href="<?= $esc($baseUrl) ?>/admin/blog/<?= (int)$p->id ?>/edit" style="color: #fbbf24; text-decoration: none; margin-right: 10px; font-weight: 700;">Editar</a>
                                <form action="<?= $esc($baseUrl) ?>/admin/blog/<?= (int)$p->id ?>/delete" method="POST" style="display: inline;" onsubmit="return DomainBlogDialog.confirmForm(event, this, 'Excluir este conteúdo permanentemente?', { title: 'Excluir Conteúdo', confirmText: 'Excluir', danger: true });">
                                    <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                                    <button type="submit" style="background: transparent; border: none; color: #f87171; cursor: pointer; font-weight: 700;">Excluir</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/_modal_dialog.php'; ?>
