<?php

declare(strict_types=1);

/**
 * @var list<\DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto> $categories
 * @var array<string, int> $postCounts
 * @var ?\DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto $editingCategory
 * @var string $baseUrl
 * @var string $csrfToken
 * @var ?string $flashSuccess
 * @var ?string $flashError
 */
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$isEditing = $editingCategory !== null;
?>
<div style="max-width: 1020px; margin: 0 auto; padding: 24px 18px; color: #f8fafc; font-family: system-ui, -apple-system, sans-serif;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <div>
            <h1 style="margin: 0; font-size: 24px; font-weight: 800;">🏷️ Categorias do Blog</h1>
            <p style="margin: 4px 0 0 0; font-size: 13px; color: #94a3b8;">Organize seus artigos por assunto (ex.: Eletrônicos, Moda &amp; Roupas, Pet Shop) para gerar hubs de SEO em <code>/blog/categoria/{slug}</code>.</p>
        </div>
        <a href="<?= $esc($baseUrl) ?>/admin/blog" style="color: #94a3b8; text-decoration: none; font-size: 13px; font-weight: 600;">← Voltar para Artigos</a>
    </div>

    <?php if (!empty($flashSuccess)): ?>
        <div style="background: rgba(16,185,129,0.14); border: 1px solid rgba(16,185,129,0.45); color: #6ee7b7; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;"><?= $esc($flashSuccess) ?></div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div style="background: rgba(239,68,68,0.14); border: 1px solid rgba(239,68,68,0.45); color: #fca5a5; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;"><?= $esc($flashError) ?></div>
    <?php endif; ?>

    <!-- Criar / Editar Categoria -->
    <form action="<?= $esc($baseUrl) ?>/admin/blog/categories/save" method="POST" style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 18px; margin-bottom: 20px; display: grid; gap: 12px;">
        <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
        <input type="hidden" name="id" value="<?= (int)($editingCategory?->id ?? 0) ?>">
        <div style="display: grid; grid-template-columns: 2fr 1.5fr 110px; gap: 12px;">
            <div>
                <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Nome da Categoria *</label>
                <input type="text" name="name" required value="<?= $esc($editingCategory?->name ?? '') ?>" placeholder="Ex: Coleiras & Acessórios Pet" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
            </div>
            <div>
                <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Slug (opcional)</label>
                <input type="text" name="slug" value="<?= $esc($editingCategory?->slug ?? '') ?>" placeholder="coleiras-acessorios-pet" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
            </div>
            <div>
                <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Cor do Selo</label>
                <input type="color" name="color" value="<?= $esc($editingCategory?->color ?? '#d97706') ?>" style="width: 100%; height: 38px; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; cursor: pointer;">
            </div>
        </div>
        <div>
            <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Descrição SEO da Categoria</label>
            <input type="text" name="description" value="<?= $esc($editingCategory?->description ?? '') ?>" placeholder="Guias, comparativos e dicas práticas sobre..." style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
        </div>
        <div style="display: flex; justify-content: flex-end; gap: 10px; align-items: center;">
            <?php if ($isEditing): ?>
                <a href="<?= $esc($baseUrl) ?>/admin/blog/categories" style="color: #94a3b8; text-decoration: none; font-size: 13px;">Cancelar edição</a>
            <?php endif; ?>
            <button type="submit" style="background: linear-gradient(135deg, #10b981, #059669); border: none; color: #fff; padding: 9px 18px; border-radius: 7px; font-size: 13px; font-weight: 800; cursor: pointer;">
                <?= $isEditing ? '💾 Atualizar Categoria' : '+ Criar Categoria' ?>
            </button>
        </div>
    </form>

    <!-- Lista de Categorias -->
    <div style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; overflow: hidden;">
        <table style="width: 100%; border-collapse: collapse; font-size: 13.5px;">
            <thead>
                <tr style="background: rgba(255,255,255,0.04); text-align: left; color: #94a3b8;">
                    <th style="padding: 12px 14px;">Categoria</th>
                    <th style="padding: 12px 14px;">Artigos</th>
                    <th style="padding: 12px 14px;">URL Pública</th>
                    <th style="padding: 12px 14px;">Descrição</th>
                    <th style="padding: 12px 14px; text-align: right;">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($categories === []): ?>
                    <tr><td colspan="5" style="padding: 24px; text-align: center; color: #94a3b8;">Nenhuma categoria cadastrada.</td></tr>
                <?php else: ?>
                    <?php foreach ($categories as $cat): ?>
                        <?php
                        $catUrl = $baseUrl . '/blog/categoria/' . $cat->slug;
                        $catCount = $postCounts[mb_strtolower(trim($cat->name), 'UTF-8')] ?? 0;
                        ?>
                        <tr style="border-top: 1px solid rgba(255,255,255,0.07);">
                            <td style="padding: 12px 14px;">
                                <span style="display: inline-block; width: 10px; height: 10px; border-radius: 99px; background: <?= $esc($cat->color) ?>; margin-right: 6px;"></span>
                                <strong><?= $esc($cat->name) ?></strong>
                            </td>
                            <td style="padding: 12px 14px; color: #cbd5e1;"><?= $catCount ?></td>
                            <td style="padding: 12px 14px;"><a href="<?= $esc($catUrl) ?>" target="_blank" rel="noopener" style="color: #7dd3fc; text-decoration: none;"><code><?= $esc($catUrl) ?></code></a></td>
                            <td style="padding: 12px 14px; color: #94a3b8;"><?= $esc($cat->description) ?></td>
                            <td style="padding: 12px 14px; text-align: right; white-space: nowrap;">
                                <a href="<?= $esc($baseUrl) ?>/admin/blog/categories?edit=<?= (int)$cat->id ?>" style="color: #fbbf24; text-decoration: none; margin-right: 10px; font-weight: 700;">Editar</a>
                                <form action="<?= $esc($baseUrl) ?>/admin/blog/categories/<?= (int)$cat->id ?>/delete" method="POST" style="display: inline;" data-name="<?= $esc($cat->name) ?>" onsubmit="return DomainBlogDialog.confirmForm(event, this, 'Excluir a categoria &quot;' + this.dataset.name + '&quot;?', { title: 'Excluir Categoria', confirmText: 'Excluir', danger: true });">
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
