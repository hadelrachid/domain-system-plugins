<?php

declare(strict_types=1);

/**
 * @var list<\DomainSystem\Plugins\domain_blog\DTO\BlogPostDto> $posts
 * @var string $baseUrl
 * @var string $csrfToken
 * @var ?string $flashSuccess
 * @var ?string $flashError
 */
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<div style="max-width: 1120px; margin: 0 auto; padding: 24px 18px; color: #f8fafc; font-family: system-ui, -apple-system, sans-serif;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <div>
            <h1 style="margin: 0; font-size: 24px; font-weight: 800;">✍️ DomainBlog — Artigos &amp; Landing Pages</h1>
            <p style="margin: 4px 0 0 0; font-size: 13px; color: #94a3b8;">Motor de conteúdo em blocos com SEO nativo e links UTM para conversão na loja.</p>
        </div>
        <div style="display: flex; gap: 10px;">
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

    <div style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; overflow: hidden;">
        <table style="width: 100%; border-collapse: collapse; font-size: 13.5px;">
            <thead>
                <tr style="background: rgba(255,255,255,0.04); text-align: left; color: #94a3b8;">
                    <th style="padding: 12px 14px;">Título</th>
                    <th style="padding: 12px 14px;">Tipo</th>
                    <th style="padding: 12px 14px;">Status</th>
                    <th style="padding: 12px 14px;">Blocos</th>
                    <th style="padding: 12px 14px; text-align: right;">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($posts === []): ?>
                    <tr><td colspan="5" style="padding: 28px; text-align: center; color: #94a3b8;">Nenhum artigo ou landing page criado ainda.</td></tr>
                <?php else: ?>
                    <?php foreach ($posts as $p): ?>
                        <?php $publicUrl = $baseUrl . ($p->type === 'landing_page' ? '/lp/' : '/blog/') . $p->slug; ?>
                        <tr style="border-top: 1px solid rgba(255,255,255,0.07);">
                            <td style="padding: 12px 14px;">
                                <strong style="color: #fff;"><?= $esc($p->title) ?></strong>
                                <div style="font-size: 11.5px; color: #94a3b8;"><code><?= $esc($publicUrl) ?></code></div>
                            </td>
                            <td style="padding: 12px 14px;"><?= $p->type === 'landing_page' ? '⚡ Landing Page' : '📝 Artigo' ?></td>
                            <td style="padding: 12px 14px;">
                                <?= $p->status === 'published'
                                    ? '<span style="background: rgba(16,185,129,0.2); color: #6ee7b7; padding: 3px 8px; border-radius: 6px; font-size: 11.5px; font-weight: 700;">Publicado</span>'
                                    : '<span style="background: rgba(245,158,11,0.2); color: #fcd34d; padding: 3px 8px; border-radius: 6px; font-size: 11.5px; font-weight: 700;">Rascunho</span>' ?>
                            </td>
                            <td style="padding: 12px 14px;"><?= count($p->blocks) ?></td>
                            <td style="padding: 12px 14px; text-align: right; white-space: nowrap;">
                                <a href="<?= $esc($publicUrl) ?>" target="_blank" rel="noopener" style="color: #7dd3fc; text-decoration: none; margin-right: 10px; font-weight: 600;">Ver</a>
                                <a href="<?= $esc($baseUrl) ?>/admin/blog/<?= (int)$p->id ?>/edit" style="color: #fbbf24; text-decoration: none; margin-right: 10px; font-weight: 700;">Editar</a>
                                <form action="<?= $esc($baseUrl) ?>/admin/blog/<?= (int)$p->id ?>/delete" method="POST" style="display: inline;">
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
