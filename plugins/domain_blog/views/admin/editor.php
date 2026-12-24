<?php

declare(strict_types=1);

/**
 * @var \DomainSystem\Plugins\domain_blog\DTO\BlogPostDto $post
 * @var list<\DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto> $categories
 * @var string $baseUrl
 * @var string $csrfToken
 * @var ?string $flashSuccess
 * @var ?string $flashError
 */
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$blocksArray = array_map(static fn ($b) => $b->toArray(), $post->blocks);
$blocksJson = json_encode($blocksArray, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
$sharedArticleCss = (string)(require dirname(__DIR__) . '/front/_article_styles.php');
?>
<style>
    .dblog-editor-shell { display: grid; grid-template-columns: 240px minmax(0, 1fr); gap: 18px; align-items: start; }
    .dblog-toolbox { position: sticky; top: 18px; background: #141a22; border: 1px solid rgba(255,255,255,0.12); border-radius: 10px; padding: 14px; display: grid; gap: 8px; }
    .dblog-tool-btn { width: 100%; text-align: left; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.14); color: #f8fafc; padding: 8px 10px; border-radius: 7px; font-size: 12.5px; font-weight: 600; cursor: pointer; transition: background 0.15s, border-color 0.15s; }
    .dblog-tool-btn:hover { background: rgba(255,255,255,0.13); border-color: rgba(255,255,255,0.28); }
    .dblog-stylebar { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.09); border-radius: 7px; padding: 6px 8px; margin-bottom: 8px; font-size: 11.5px; color: #cbd5e1; }
    .dblog-stylebar select, .dblog-stylebar button { background: #0c1117; border: 1px solid rgba(255,255,255,0.16); color: #f8fafc; border-radius: 5px; padding: 3px 7px; font-size: 11.5px; cursor: pointer; }
    .dblog-stylebar button.active { background: #f59e0b; color: #0f172a; border-color: #f59e0b; font-weight: 800; }
    .dblog-color-chip { display: inline-flex; align-items: center; gap: 5px; background: #0c1117; border: 1px solid rgba(255,255,255,0.16); border-radius: 5px; padding: 2px 7px; font-weight: 600; }
    .dblog-color-chip input[type="color"] { width: 18px; height: 18px; border: none; background: transparent; padding: 0; cursor: pointer; }
    .dblog-mode-tabs { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; margin-bottom: 14px; border-bottom: 1px solid rgba(255,255,255,0.12); padding-bottom: 10px; }
    .dblog-mode-tab { background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.16); color: #cbd5e1; padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 700; cursor: pointer; }
    .dblog-mode-tab.active { background: #f59e0b; color: #0f172a; border-color: #f59e0b; font-weight: 800; }
    .dblog-pv-themes { display: none; flex-wrap: wrap; gap: 6px; align-items: center; }
    .dblog-pv-theme-btn { background: #0c1117; border: 1px solid rgba(255,255,255,0.2); color: #cbd5e1; padding: 5px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer; }
    .dblog-pv-theme-btn.active { background: #38bdf8; color: #0f172a; border-color: #38bdf8; }
    .dblog-web-preview-wrap { display: none; background: #0b0f17; border-radius: 14px; padding: 12px; border: 1px solid rgba(212,175,55,0.28); text-align: center; }
    .dblog-web-preview-frame { width: 100%; min-height: 540px; border: 0; border-radius: 10px; background: #ffffff; display: block; margin: 0 auto; transition: width 0.25s ease; }
    .dblog-web-preview-frame.is-mobile { width: 390px; max-width: 100%; border: 2px solid rgba(212,175,55,0.55); box-shadow: 0 12px 32px rgba(0,0,0,0.45); }
    .dblog-field-lbl { display: block; font-size: 11px; font-weight: 700; color: #94a3b8; margin-bottom: 3px; }
    .dblog-block-card { position: relative; background: #0f141c; border: 1.5px solid rgba(255,255,255,0.12); border-radius: 8px; padding: 12px; will-change: transform; transition: border-color 0.22s ease, box-shadow 0.22s ease; }
    .dblog-block-card.dblog-block-selected { border-color: #F0D060; box-shadow: 0 0 0 1px rgba(240,208,96,0.55), 0 10px 26px rgba(212,175,55,0.22); }
    .dblog-selected-pill { display: none; font-size: 10.5px; font-weight: 800; color: #0b0f17; background: #F0D060; padding: 2px 7px; border-radius: 99px; margin-left: 6px; letter-spacing: 0.2px; }
    .dblog-block-card.dblog-block-selected .dblog-selected-pill { display: inline-block; }
    .dblog-insert-banner { display: none; align-items: center; justify-content: space-between; gap: 6px; background: rgba(240,208,96,0.14); border: 1px solid rgba(240,208,96,0.5); color: #fde68a; border-radius: 7px; padding: 6px 8px; font-size: 11px; font-weight: 700; }
    .dblog-insert-banner.is-visible { display: flex; }
    .dblog-block-card.dblog-block-moved { border-color: #F0D060 !important; box-shadow: 0 14px 34px rgba(212,175,55,0.34), 0 0 0 2px rgba(240,208,96,0.65); z-index: 5; }
    .dblog-block-card.dblog-block-cloned { animation: dblogClonePop 0.45s cubic-bezier(0.22, 1, 0.36, 1); border-color: #38bdf8 !important; box-shadow: 0 10px 26px rgba(56,189,248,0.28); }
    @keyframes dblogClonePop {
        0% { transform: scale(0.96) translateY(-8px); opacity: 0.55; }
        55% { transform: scale(1.025) translateY(0); opacity: 1; }
        100% { transform: scale(1) translateY(0); opacity: 1; }
    }
    @media (max-width: 860px) {
        .dblog-editor-shell { grid-template-columns: 1fr; }
        .dblog-toolbox { position: sticky; top: 8px; z-index: 20; display: flex; flex-wrap: wrap; gap: 6px; padding: 10px; }
        .dblog-toolbox .dblog-toolbox-head { width: 100%; margin-bottom: 2px; }
        .dblog-tool-btn { width: auto; padding: 6px 9px; font-size: 11.5px; }
    }
</style>
<div style="max-width: 1220px; margin: 0 auto; padding: 24px 18px; color: #f8fafc; font-family: system-ui, -apple-system, sans-serif;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 18px;">
        <h1 style="margin: 0; font-size: 22px; font-weight: 800;">🧱 Editor de Blocos — DomainBlog</h1>
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <?php if (!empty($post->id)): ?>
                <?php if ($post->status === 'published'): ?>
                    <form action="<?= $esc($baseUrl) ?>/admin/blog/<?= (int)$post->id ?>/toggle-pause" method="POST" style="display: inline; margin: 0;">
                        <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                        <input type="hidden" name="return_to" value="edit">
                        <button type="submit" style="background: rgba(249,115,22,0.18); border: 1px solid rgba(249,115,22,0.5); color: #fdba74; padding: 7px 14px; border-radius: 7px; font-size: 12.5px; font-weight: 700; cursor: pointer;">⏸️ Pausar este Post</button>
                    </form>
                <?php elseif ($post->status === 'paused'): ?>
                    <button type="button" onclick="publishBlogNow()" style="background: rgba(16,185,129,0.2); border: 1px solid rgba(16,185,129,0.55); color: #6ee7b7; padding: 7px 14px; border-radius: 7px; font-size: 12.5px; font-weight: 700; cursor: pointer;">▶️ Salvar e Reativar</button>
                <?php endif; ?>
            <?php endif; ?>
            <a href="<?= $esc($baseUrl) ?>/admin/blog" style="color: #94a3b8; text-decoration: none; font-size: 13px;">← Voltar à lista</a>
        </div>
    </div>

    <?php if ($post->status === 'paused'): ?>
        <div style="background: rgba(249,115,22,0.14); border: 1px solid rgba(249,115,22,0.45); color: #fdba74; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;">
            ⏸️ <strong>Este post está PAUSADO</strong> (oculto do blog, da Home e do sitemap). Atualize o link do produto no bloco de oferta e clique em <strong>▶️ Salvar e Reativar</strong> para salvar suas alterações e colocar o artigo de volta no ar.
        </div>
    <?php endif; ?>

    <?php if (!empty($flashSuccess)): ?>
        <div style="background: rgba(16,185,129,0.14); border: 1px solid rgba(16,185,129,0.45); color: #6ee7b7; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;"><?= $esc($flashSuccess) ?></div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div style="background: rgba(239,68,68,0.14); border: 1px solid rgba(239,68,68,0.45); color: #fca5a5; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;"><?= $esc($flashError) ?></div>
    <?php endif; ?>

    <!-- Assistente IA: Gera Rascunho Estruturado pelo Link do Produto (100% editável pelo humano) -->
    <?php
    $aiCfgSummary = (isset($aiSummary) && is_array($aiSummary)) ? $aiSummary : [];
    $aiActiveProvider = (string)($aiCfgSummary['active_provider'] ?? 'local');
    $aiKeyReady = !empty($aiCfgSummary['active_ready']);
    $aiActiveLabel = (string)($aiCfgSummary['active_label'] ?? 'Modo Estruturado Local');
    $aiModelName = (string)($aiCfgSummary['active_model'] ?? ($aiModel ?? 'local'));
    $aiMissingKey = ($aiActiveProvider !== 'local' && !$aiKeyReady);
    $aiBadgeStyle = $aiKeyReady
        ? 'background: rgba(16,185,129,0.18); color: #6ee7b7; border: 1px solid rgba(16,185,129,0.45);'
        : ($aiMissingKey
            ? 'background: rgba(245,158,11,0.18); color: #fcd34d; border: 1px solid rgba(245,158,11,0.45);'
            : 'background: rgba(56,189,248,0.15); color: #7dd3fc; border: 1px solid rgba(56,189,248,0.35);');
    $aiBadgeText = $aiKeyReady
        ? ($aiActiveLabel . ' (' . $aiModelName . ')')
        : ($aiMissingKey ? ($aiActiveLabel . ' — Sem API Key (usando modo local)') : $aiActiveLabel);
    ?>
    <section style="background: linear-gradient(135deg, rgba(124,58,237,0.12), rgba(212,175,55,0.08)); border: 1px solid rgba(212,175,55,0.35); border-radius: 10px; padding: 14px 16px; margin-bottom: 16px;">
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 10px;">
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <strong style="color: #fde68a; font-size: 13.5px;">✨ Assistente IA — Gerar Rascunho pelo Link do Produto</strong>
                <span id="dblogAiStatusBadge" style="font-size: 11px; padding: 2px 8px; border-radius: 999px; font-weight: 700; <?= $aiBadgeStyle ?>">
                    <?= $esc($aiBadgeText) ?>
                </span>
            </div>
            <a href="<?= $esc($baseUrl) ?>/admin/blog/ai-settings" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.16); color: #cbd5e1; padding: 5px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 600; text-decoration: none;">🤖 Configurar IA</a>
        </div>

        <div style="display: grid; grid-template-columns: 2fr 1.2fr auto; gap: 8px; align-items: end;">
            <div>
                <label style="display: block; font-size: 11px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Link do Produto na Loja *</label>
                <input type="text" id="dblogAiProductUrl" placeholder="https://rachidd.com/produto/..." style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 8px 10px; border-radius: 6px; box-sizing: border-box; font-size: 13px;">
            </div>
            <div>
                <label style="display: block; font-size: 11px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Palavras-chave / Foco SEO (opcional)</label>
                <input type="text" id="dblogAiFocusPrompt" placeholder="Ex: cintura alta, disfarça celulite, oferta..." style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 8px 10px; border-radius: 6px; box-sizing: border-box; font-size: 13px;">
            </div>
            <button type="button" id="dblogAiGenerateBtn" onclick="dblogGenerateFromProductLink()" style="background: linear-gradient(135deg, #d4af37, #f0d060); border: none; color: #111827; padding: 9px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 800; cursor: pointer; white-space: nowrap;">✨ Gerar Rascunho</button>
        </div>

        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-top: 10px; padding-top: 10px; border-top: 1px dashed rgba(255,255,255,0.12);">
            <span style="font-size: 11.5px; color: #94a3b8;">
                💡 <strong style="color: #cbd5e1;">Modo Zero-API (Sem API Key):</strong> copie o Prompt Kit pronto, cole no ChatGPT/Gemini/Claude/DeepSeek gratuito e importe o JSON aqui.
            </span>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <button type="button" id="dblogExtraImagesToggleBtn" onclick="dblogToggleExtraImagesBox()" style="background: rgba(168,85,247,0.16); border: 1px solid rgba(168,85,247,0.45); color: #d8b4fe; padding: 6px 11px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer;">🖼️ Fotos p/ Carrossel (<span id="dblogExtraImagesCount">0</span>)</button>
                <button type="button" id="dblogPromptKitBtn" onclick="dblogCopyPromptKit()" style="background: rgba(56,189,248,0.16); border: 1px solid rgba(56,189,248,0.45); color: #7dd3fc; padding: 6px 11px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer;">📋 Copiar Prompt Kit (Zero API)</button>
                <button type="button" onclick="dblogToggleBlueprintBox()" style="background: rgba(16,185,129,0.16); border: 1px solid rgba(16,185,129,0.45); color: #6ee7b7; padding: 6px 11px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer;">📥 Colar JSON da IA</button>
            </div>
        </div>

        <div id="dblogExtraImagesBox" style="display: none; margin-top: 10px; padding: 12px; border-radius: 8px; background: rgba(0,0,0,0.28); border: 1px solid rgba(168,85,247,0.38);">
            <div style="font-size: 11.5px; color: #d8b4fe; font-weight: 700; margin-bottom: 6px;">
                🖼️ Imagens extras para o Carrossel no Prompt Kit (além da Capa e Categoria já preenchidas abaixo):
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                <input type="text" id="dblogExtraImageInput" placeholder="Cole a URL da imagem (https://... ou /uploads/...) e clique em + Adicionar" onkeydown="if(event.key==='Enter'){event.preventDefault();dblogAddExtraImage();}" style="flex: 1; min-width: 240px; background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #e2e8f0; padding: 7px 10px; border-radius: 6px; font-size: 12px;">
                <button type="button" onclick="dblogAddExtraImage()" style="background: linear-gradient(135deg, #9333ea, #7e22ce); border: none; color: #fff; padding: 7px 13px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">+ Adicionar</button>
            </div>
            <div id="dblogExtraImagesList" style="display: flex; flex-direction: column; gap: 6px; margin-top: 8px;"></div>
        </div>

        <div id="dblogBlueprintBox" style="display: none; margin-top: 10px; padding: 12px; border-radius: 8px; background: rgba(0,0,0,0.28); border: 1px solid rgba(16,185,129,0.35);">
            <label for="dblogBlueprintInput" style="display: block; font-size: 11.5px; color: #6ee7b7; font-weight: 700; margin-bottom: 6px;">🧩 Cole o Blueprint JSON retornado pela IA (nada é publicado automaticamente — carrega em rascunho no editor):</label>
            <textarea id="dblogBlueprintInput" rows="6" placeholder='{"schema":"domain_blog.blueprint.v1","title":"...","blocks":[...]}' style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.18); color: #e2e8f0; padding: 9px 10px; border-radius: 6px; box-sizing: border-box; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px;"></textarea>
            <div style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 8px;">
                <button type="button" onclick="dblogToggleBlueprintBox()" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #cbd5e1; padding: 7px 12px; border-radius: 6px; font-size: 12px; cursor: pointer;">Fechar</button>
                <button type="button" id="dblogImportBlueprintBtn" onclick="dblogImportBlueprintJson()" style="background: linear-gradient(135deg, #10b981, #059669); border: none; color: #fff; padding: 7px 14px; border-radius: 6px; font-size: 12px; font-weight: 800; cursor: pointer;">🧩 Montar Blocos no Editor</button>
            </div>
        </div>

        <div id="dblogAiFeedback" style="display: none; margin-top: 10px; padding: 9px 12px; border-radius: 6px; font-size: 12.5px;"></div>
    </section>

    <form id="dblogEditorForm" action="<?= $esc($baseUrl) ?>/admin/blog/save" method="POST" style="display: grid; gap: 18px;">
        <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
        <input type="hidden" name="id" value="<?= (int)($post->id ?? 0) ?>">
        <input type="hidden" name="blocks_json" id="dblogBlocksJson" value="<?= $esc($blocksJson) ?>">

        <section style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 18px; display: grid; gap: 12px;">
            <div style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 12px;">
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Título *</label>
                    <input type="text" name="title" required value="<?= $esc($post->title) ?>" placeholder="Ex: Top 5 Fones Bluetooth Custo-Benefício em 2026" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Tipo</label>
                    <select name="type" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 10px; border-radius: 6px;">
                        <option value="article" <?= $post->type === 'article' ? 'selected' : '' ?>>📝 Artigo (/blog/...)</option>
                        <option value="landing_page" <?= $post->type === 'landing_page' ? 'selected' : '' ?>>⚡ Landing Page (/lp/...)</option>
                    </select>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Status</label>
                    <select name="status" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 10px; border-radius: 6px;">
                        <option value="draft" <?= $post->status === 'draft' ? 'selected' : '' ?>>⏳ Rascunho</option>
                        <option value="published" <?= $post->status === 'published' ? 'selected' : '' ?>>✅ Publicado</option>
                        <option value="paused" <?= $post->status === 'paused' ? 'selected' : '' ?>>⏸️ Pausado (manutenção)</option>
                    </select>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px;">
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Slug (URL amigável)</label>
                    <input type="text" name="slug" value="<?= $esc($post->slug) ?>" placeholder="gerado-automaticamente" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: flex; justify-content: space-between; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">
                        <span>Categoria</span>
                        <a href="<?= $esc($baseUrl) ?>/admin/blog/categories" style="color: #7dd3fc; text-decoration: none; font-size: 11px;">+ Gerenciar</a>
                    </label>
                    <?php
                    $catList = (isset($categories) && is_array($categories)) ? $categories : [];
                    $currentCatName = trim($post->category) !== '' ? $post->category : 'Geral';
                    $hasCurrentInList = false;
                    foreach ($catList as $cObj) {
                        if (strcasecmp($cObj->name, $currentCatName) === 0) {
                            $hasCurrentInList = true;
                            break;
                        }
                    }
                    ?>
                    <select name="category" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 10px; border-radius: 6px; box-sizing: border-box;">
                        <?php if (!$hasCurrentInList): ?>
                            <option value="<?= $esc($currentCatName) ?>" selected><?= $esc($currentCatName) ?></option>
                        <?php endif; ?>
                        <?php foreach ($catList as $cObj): ?>
                            <option value="<?= $esc($cObj->name) ?>" <?= strcasecmp($currentCatName, $cObj->name) === 0 ? 'selected' : '' ?>><?= $esc($cObj->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Imagem de Capa (URL)</label>
                    <input type="text" name="cover_image_url" value="<?= $esc($post->coverImageUrl) ?>" placeholder="https://..." style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 12px;">
                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Tags (separadas por vírgula)</label>
                    <input type="text" name="tags" value="<?= $esc(implode(', ', $post->tags)) ?>" placeholder="meias, moda, review, oferta" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                </div>
                <div>
                    <label style="display: block; font-size: 12px; color: #fbbf24; margin-bottom: 4px; font-weight: 600;">🔗 ID do Produto / Card Vinculado (Opcional)</label>
                    <input type="number" min="1" step="1" name="linked_product_id" value="<?= ($post->linkedProductId !== null && $post->linkedProductId > 0) ? (int)$post->linkedProductId : '' ?>" placeholder="Ex: 1344" style="width: 100%; background: #0c1117; border: 1px solid rgba(245,158,11,0.4); color: #fde68a; padding: 9px 12px; border-radius: 6px; box-sizing: border-box; font-family: monospace;">
                    <div style="font-size: 11px; color: #94a3b8; margin-top: 3px;">Se o produto sair do ar na loja, este artigo pausa automaticamente.</div>
                </div>
            </div>

            <div>
                <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Resumo / Meta Description (SEO)</label>
                <textarea name="excerpt" rows="2" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;"><?= $esc($post->excerpt) ?></textarea>
            </div>
        </section>

        <!-- Área de Blocos com Paleta Fixa Lateral (Estilo Flex Builder / Gutenberg) -->
        <div class="dblog-editor-shell">
            <aside class="dblog-toolbox" aria-label="Paleta de Blocos">
                <div class="dblog-toolbox-head" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                    <strong style="font-size: 12.5px; color: #fbbf24; text-transform: uppercase; letter-spacing: 0.4px;">🧱 Blocos</strong>
                    <span id="dblogBlockCount" style="font-size: 11px; color: #94a3b8; background: rgba(255,255,255,0.07); padding: 2px 7px; border-radius: 99px;">0</span>
                </div>
                <div id="dblogInsertBanner" class="dblog-insert-banner">
                    <span id="dblogInsertLabel">★ Inserir após #1</span>
                    <button type="button" onclick="clearBlockSelection()" title="Voltar a inserir no final" style="background:transparent;border:none;color:#fde68a;cursor:pointer;font-weight:800;padding:0 3px;">✕</button>
                </div>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('heading')">H2 Subtítulo</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('paragraph')">¶ Parágrafo</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('divider')" style="background: rgba(240,208,96,0.12); border-color: rgba(240,208,96,0.38); color: #fde68a;">➖ Separador</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('image')">🖼️ Imagem</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('image_carousel')" style="background: rgba(168,85,247,0.18); border-color: rgba(168,85,247,0.45); color: #e9d5ff;">🎠 Galeria Carrossel</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('video')">🎬 Vídeo (YouTube / Vimeo)</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('table')" style="background: rgba(212,175,55,0.16); border-color: rgba(212,175,55,0.45); color: #fde68a;">📊 Tabela (Medidas / Comparativo)</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('product_offer')" style="background: rgba(16,185,129,0.18); border-color: rgba(16,185,129,0.45); color: #6ee7b7;">🛍️ Card de Oferta (UTM)</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('affiliate_offer')" style="background: rgba(236,72,153,0.18); border-color: rgba(236,72,153,0.45); color: #f9a8d4;">🤝 Card Afiliado (Parceiro)</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('review_verdict')" style="background: rgba(212,175,55,0.2); border-color: rgba(240,208,96,0.5); color: #fde68a;">🏆 Veredito &amp; Nota</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('comparison_grid')" style="background: rgba(99,102,241,0.18); border-color: rgba(129,140,248,0.45); color: #c7d2fe;">⚔️ Comparativo Lado a Lado</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('coupon_box')" style="background: rgba(245,158,11,0.18); border-color: rgba(245,158,11,0.45); color: #fcd34d;">🎟️ Cupom (1 Clique)</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('callout')" style="background: rgba(59,130,246,0.18); border-color: rgba(96,165,250,0.45); color: #bfdbfe;">💡 Caixa de Destaque</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('steps')" style="background: rgba(20,184,166,0.18); border-color: rgba(45,212,191,0.45); color: #99f6e4;">📋 Passo a Passo</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('toc')" style="background: rgba(148,163,184,0.16); border-color: rgba(148,163,184,0.4); color: #e2e8f0;">📑 Sumário Automático</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('pros_cons')">⚖️ Prós &amp; Contras</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('faq')" style="background: rgba(56,189,248,0.14); border-color: rgba(56,189,248,0.4); color: #7dd3fc;">❓ FAQ (Schema.org)</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('cta_banner')" style="background: rgba(245,158,11,0.18); border-color: rgba(245,158,11,0.45); color: #fcd34d;">⚡ Banner CTA</button>
                <hr style="border: none; border-top: 1px solid rgba(255,255,255,0.1); margin: 4px 0; width: 100%;">
                <button type="submit" style="width: 100%; background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18); color: #fff; padding: 9px 14px; border-radius: 8px; font-size: 12.5px; font-weight: 700; cursor: pointer;">💾 Salvar</button>
                <button type="button" onclick="publishBlogNow()" style="width: 100%; background: linear-gradient(135deg, #10b981, #059669); border: none; color: #fff; padding: 10px 14px; border-radius: 8px; font-size: 13px; font-weight: 800; cursor: pointer;">🚀 Publicar Agora</button>
                <?php if ($post->id !== null && $post->status === 'published' && $post->slug !== ''): ?>
                    <?php $viewUrl = $baseUrl . ($post->type === 'landing_page' ? '/lp/' : '/blog/') . $post->slug; ?>
                    <a href="<?= $esc($viewUrl) ?>" target="_blank" rel="noopener" style="display: block; text-align: center; background: rgba(56,189,248,0.14); border: 1px solid rgba(56,189,248,0.4); color: #7dd3fc; text-decoration: none; padding: 8px 12px; border-radius: 8px; font-size: 12px; font-weight: 700;">👁️ Ver no Blog</a>
                <?php endif; ?>
            </aside>

            <section style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 18px;">
                <div class="dblog-mode-tabs" role="tablist">
                    <div style="display: flex; gap: 8px;">
                        <button type="button" id="dblogTabEdit" class="dblog-mode-tab active" onclick="setEditorMode('edit')">Modo Edição</button>
                        <button type="button" id="dblogTabPreview" class="dblog-mode-tab" onclick="setEditorMode('preview')">Visualizar na Web (Ao Vivo)</button>
                    </div>
                    <div id="dblogPvThemes" class="dblog-pv-themes">
                        <span style="font-size: 11.5px; color: #94a3b8;">Leitura:</span>
                        <button type="button" id="dblogPvLight" class="dblog-pv-theme-btn active" onclick="setPreviewTheme('light')">☀️ Claro</button>
                        <button type="button" id="dblogPvDark" class="dblog-pv-theme-btn" onclick="setPreviewTheme('dark')">🌙 Escuro</button>
                        <button type="button" id="dblogPvContrast" class="dblog-pv-theme-btn" onclick="setPreviewTheme('contrast')">👁️ Alto Contraste</button>
                        <span style="font-size: 11.5px; color: #94a3b8; margin-left: 6px;">Tela:</span>
                        <button type="button" id="dblogPvDesktop" class="dblog-pv-theme-btn active" onclick="setPreviewViewport('desktop')">🖥️ Desktop</button>
                        <button type="button" id="dblogPvMobile" class="dblog-pv-theme-btn" onclick="setPreviewViewport('mobile')">📱 Mobile</button>
                    </div>
                </div>
                <div id="dblogBlocksContainer" style="display: grid; gap: 12px;"></div>
                <div id="dblogWebPreview" class="dblog-web-preview-wrap" aria-live="polite">
                    <iframe id="dblogWebPreviewFrame" class="dblog-web-preview-frame" sandbox="allow-same-origin" title="Pré-visualização fiel do artigo na Web"></iframe>
                </div>
            </section>
        </div>

        <div style="display: flex; justify-content: flex-end;">
            <button type="submit" style="background: linear-gradient(135deg, #10b981, #059669); border: none; color: #fff; padding: 12px 26px; border-radius: 8px; font-size: 14px; font-weight: 800; cursor: pointer;">💾 Salvar Conteúdo</button>
        </div>
    </form>
</div>

<script>
(function () {
    let blocks = [];
    try { blocks = JSON.parse(document.getElementById('dblogBlocksJson').value || '[]'); } catch (e) { blocks = []; }

    let selectedIndex = null;

    function syncSelectionUi() {
        const container = document.getElementById('dblogBlocksContainer');
        if (container) {
            Array.from(container.children).forEach(function (el, idx) {
                el.classList.toggle('dblog-block-selected', selectedIndex === idx);
            });
        }
        const banner = document.getElementById('dblogInsertBanner');
        const label = document.getElementById('dblogInsertLabel');
        if (banner && label) {
            if (selectedIndex !== null && selectedIndex >= 0 && selectedIndex < blocks.length) {
                label.textContent = '★ Inserir após #' + (selectedIndex + 1);
                banner.classList.add('is-visible');
            } else {
                banner.classList.remove('is-visible');
            }
        }
    }

    window.selectBlock = function (i) {
        if (i < 0 || i >= blocks.length) return;
        selectedIndex = i;
        syncSelectionUi();
    };

    window.clearBlockSelection = function () {
        selectedIndex = null;
        syncSelectionUi();
    };

    function esc(v) {
        return String(v || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
    }

    function renderStyleBar(i, b) {
        if (!['heading', 'paragraph', 'cta_banner'].includes(b.type)) return '';
        const st = (b.data && typeof b.data.style === 'object' && b.data.style) ? b.data.style : {};
        const tc = st.text_color || '';
        const bc = st.bg_color || '';
        const fw = st.font_weight || '';
        const fs = st.font_style || '';
        const al = st.text_align || '';
        const sz = st.font_size || '';
        const inlineTools = b.type === 'paragraph'
            ? `<span style="opacity:0.35;">|</span>
               <button type="button" title="Aplicar negrito no texto selecionado" onclick="wrapSel(${i},'**','**')"><b>Negrito</b></button>
               <button type="button" title="Aplicar itálico no texto selecionado" onclick="wrapSel(${i},'*','*')"><i>Itálico</i></button>
               <button type="button" title="Destacar texto selecionado com marca-texto" onclick="wrapSel(${i},'==','==')"><span style="background:#fef08a;color:#0f172a;padding:0 4px;border-radius:3px;font-weight:700;">Marca-texto</span></button>
               <button type="button" title="Inserir link no texto selecionado" onclick="wrapLink(${i})">Inserir Link</button>`
            : '';
        const sizeSelect = b.type === 'paragraph'
            ? `<select title="Tamanho do texto" onchange="updStyle(${i},'font_size',this.value)">
                <option value="" ${sz===''?'selected':''}>Tamanho</option>
                <option value="sm" ${sz==='sm'?'selected':''}>Pequeno (14px)</option>
                <option value="md" ${sz==='md'?'selected':''}>Médio (16px)</option>
                <option value="lg" ${sz==='lg'?'selected':''}>Grande (19px)</option>
                <option value="xl" ${sz==='xl'?'selected':''}>Extra (22px)</option>
               </select>`
            : '';
        return `<div class="dblog-stylebar">
            <span class="dblog-color-chip" title="Cor do Texto">Cor Texto
                <input type="color" value="${esc(tc || '#0f172a')}" onchange="updStyle(${i},'text_color',this.value)">
                ${tc ? `<button type="button" style="border:none;padding:0 3px;" title="Limpar cor do texto" onclick="updStyle(${i},'text_color','')">×</button>` : ''}
            </span>
            <span class="dblog-color-chip" title="Cor de Fundo do Bloco">Fundo
                <input type="color" value="${esc(bc || '#fef3c7')}" onchange="updStyle(${i},'bg_color',this.value)">
                ${bc ? `<button type="button" style="border:none;padding:0 3px;" title="Limpar cor de fundo" onclick="updStyle(${i},'bg_color','')">×</button>` : ''}
            </span>
            <select title="Grau de Negrito" onchange="updStyle(${i},'font_weight',this.value)">
                <option value="" ${fw===''?'selected':''}>Peso</option>
                <option value="400" ${fw==='400'?'selected':''}>400 Normal</option>
                <option value="600" ${fw==='600'?'selected':''}>600 Seminegrito</option>
                <option value="700" ${fw==='700'?'selected':''}>700 Negrito</option>
                <option value="800" ${fw==='800'?'selected':''}>800 Extranegrito</option>
                <option value="900" ${fw==='900'?'selected':''}>900 Pesado</option>
            </select>
            <button type="button" class="${fs==='italic'?'active':''}" title="Aplicar itálico em todo este bloco" onclick="updStyle(${i},'font_style','${fs==='italic'?'':'italic'}')"><i>Itálico (Bloco)</i></button>
            <button type="button" class="${al==='left'?'active':''}" onclick="updStyle(${i},'text_align','left')">Esquerda</button>
            <button type="button" class="${al==='center'?'active':''}" onclick="updStyle(${i},'text_align','center')">Centro</button>
            <button type="button" class="${al==='right'?'active':''}" onclick="updStyle(${i},'text_align','right')">Direita</button>
            <button type="button" class="${al==='justify'?'active':''}" onclick="updStyle(${i},'text_align','justify')">Justificado</button>
            ${sizeSelect}
            ${inlineTools}
        </div>`;
    }

    function buildSafeStyleCss(b, forWeb) {
        const st = (b.data && typeof b.data.style === 'object' && b.data.style) ? b.data.style : {};
        const hexRe = /^#[0-9a-f]{6}$/i;
        const okWeights = ['400', '500', '600', '700', '800', '900'];
        const okAligns = ['left', 'center', 'right', 'justify'];
        const sizeMap = { sm: '14px', md: '16.5px', lg: '19px', xl: '22px' };
        let css = '';
        if (typeof st.text_color === 'string' && hexRe.test(st.text_color)) css += 'color:' + st.text_color + ';';
        if (typeof st.bg_color === 'string' && hexRe.test(st.bg_color)) {
            css += (forWeb ? 'background-image:none;background-color:' : 'background:') + st.bg_color + ';';
            if (forWeb) css += 'padding:12px 16px;border-radius:10px;';
        }
        if (typeof st.font_weight === 'string' && okWeights.includes(st.font_weight)) css += 'font-weight:' + st.font_weight + ';';
        if (st.font_style === 'italic' || st.font_style === 'normal') css += 'font-style:' + st.font_style + ';';
        if (typeof st.text_align === 'string' && okAligns.includes(st.text_align)) css += 'text-align:' + st.text_align + ';';
        if (forWeb && typeof st.font_size === 'string' && sizeMap[st.font_size]) css += 'font-size:' + sizeMap[st.font_size] + ';';
        return css;
    }

    function buildPreviewStyle(b) {
        return buildSafeStyleCss(b, false);
    }

    function formatInlinePreview(raw) {
        let s = esc(raw || '');
        const tokens = [];
        s = s.replace(/\[([^\]]{1,160})\]\(([^)\s]{1,500})\)/g, function (_, label, url) {
            const safeUrl = /^(https?:\/\/|\/(?!\/|\\))/i.test(url) ? url : '';
            if (!safeUrl) return label;
            const tok = '\u0000L' + tokens.length + '\u0000';
            tokens.push('<a href="' + safeUrl + '" target="_blank" rel="noopener" class="dblog-inline-link">' + label + '</a>');
            return tok;
        });
        s = s.replace(/==([^=\n]+?)==/g, '<mark style="background:#fef08a;color:#0f172a;padding:1px 5px;border-radius:4px;">$1</mark>');
        s = s.replace(/\*\*([^*\n]+?)\*\*/g, '<strong>$1</strong>');
        s = s.replace(/(^|[^*])\*([^*\n]+?)\*(?!\*)/g, '$1<em>$2</em>');
        tokens.forEach((html, idx) => { s = s.replace('\u0000L' + idx + '\u0000', html); });
        return s.replace(/\n/g, '<br>');
    }

    const BLOG_ARTICLE_CSS = <?= json_encode($sharedArticleCss, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    let currentPreviewTheme = 'light';
    let currentPreviewViewport = 'desktop';

    function renderWebPreview() {
        const frame = document.getElementById('dblogWebPreviewFrame');
        if (!frame) return;
        const form = document.getElementById('dblogEditorForm');
        const title = (form && form.querySelector('input[name="title"]')) ? form.querySelector('input[name="title"]').value : '';
        const excerpt = (form && form.querySelector('textarea[name="excerpt"]')) ? form.querySelector('textarea[name="excerpt"]').value : '';
        const cover = (form && form.querySelector('input[name="cover_image_url"]')) ? form.querySelector('input[name="cover_image_url"]').value.trim() : '';
        const catSel = (form && form.querySelector('select[name="category"]')) ? form.querySelector('select[name="category"]').value : 'Blog';

        let out = '<div class="dblog-meta-bar"><span class="dblog-cat-chip">' + esc(catSel) + '</span><span>📅 Pré-visualização ao vivo</span></div>';
        if (title) out += '<h1 class="dblog-h1">' + esc(title) + '</h1>';
        if (excerpt) out += '<p class="dblog-lead">' + esc(excerpt) + '</p>';
        if (cover && /^(https?:\/\/|\/(?!\/|\\))/i.test(cover)) {
            out += '<img src="' + esc(cover) + '" alt="" class="dblog-cover">';
        }
        if (!blocks.length) {
            out += '<p class="dblog-paragraph" style="text-align:center;padding:24px;border:1px dashed currentColor;border-radius:10px;opacity:0.7;">Adicione blocos para ver a pré-visualização fiel aqui.</p>';
        }
        blocks.forEach((b, bi) => {
            const d = b.data || {};
            const st = buildSafeStyleCss(b, true);
            const stAttr = st ? ' style="' + st + '"' : '';
            if (b.type === 'heading' && (d.text || '').trim()) {
                const lv = [2, 3, 4].includes(Number(d.level)) ? Number(d.level) : 2;
                out += '<h' + lv + ' class="dblog-heading dblog-h' + lv + '"' + stAttr + '>' + esc(d.text) + '</h' + lv + '>';
            } else if (b.type === 'paragraph' && (d.text || '').trim()) {
                out += renderMarkdownBlockPreview(d.text, st);
            } else if (b.type === 'image' && (d.url || '').trim() && /^(https?:\/\/|\/(?!\/|\\))/i.test(d.url.trim())) {
                out += '<figure class="dblog-figure"><img src="' + esc(d.url.trim()) + '" alt="' + esc(d.alt || d.caption || '') + '" class="dblog-img">'
                    + (d.caption ? '<figcaption class="dblog-caption">' + esc(d.caption) + '</figcaption>' : '')
                    + '</figure>';
            } else if (b.type === 'image_carousel') {
                const rawLines = Array.isArray(d.items)
                    ? d.items.map(it => typeof it === 'string' ? it : ((it && it.url) ? it.url + (it.caption ? ' | ' + it.caption : '') : ''))
                    : String(d.items || '').split(/\r?\n/);
                const slides = rawLines.map(l => String(l || '').trim().replace(/^[\*\-•]\s+/, '')).filter(Boolean).map(l => {
                    const p = l.split('|');
                    return { url: (p[0] || '').trim(), caption: (p.slice(1).join('|') || '').trim() };
                }).filter(s => /^(https?:\/\/|\/(?!\/|\\))/i.test(s.url));
                if (slides.length) {
                    const cid = 'dblog-prev-car-' + bi;
                    const navBtns = slides.length > 1
                        ? '<button type="button" class="dblog-car-nav dblog-car-prev" aria-label="Imagem anterior">&#8249;</button>'
                          + '<button type="button" class="dblog-car-nav dblog-car-next" aria-label="Próxima imagem">&#8250;</button>'
                        : '';
                    const dotsHtml = slides.length > 1
                        ? '<div class="dblog-carousel-dots" role="tablist">'
                          + slides.map((_, si) => '<button type="button" class="dblog-car-dot' + (si === 0 ? ' is-active' : '') + '" data-car-dot="' + si + '" aria-label="Ir para foto ' + (si + 1) + '"></button>').join('')
                          + '</div>'
                        : '';
                    out += '<section class="dblog-carousel" id="' + cid + '"><div class="dblog-carousel-head">'
                        + (d.title ? '<h3 class="dblog-carousel-title">' + esc(d.title) + '</h3>' : '<span class="dblog-carousel-hint">Deslize para ver mais fotos</span>')
                        + '<span class="dblog-carousel-counter" data-car-counter>1 / ' + slides.length + '</span></div>'
                        + '<div class="dblog-carousel-viewport">' + navBtns
                        + '<div class="dblog-carousel-track" data-car-track>'
                        + slides.map(s => '<figure class="dblog-carousel-slide"><div class="dblog-carousel-media"><img class="dblog-carousel-img" src="' + esc(s.url) + '" alt="' + esc(s.caption) + '"></div>' + (s.caption ? '<figcaption class="dblog-carousel-caption">' + esc(s.caption) + '</figcaption>' : '') + '</figure>').join('')
                        + '</div></div>' + dotsHtml + '</section>';
                }
            } else if (b.type === 'video' && (d.url || '').trim()) {
                const vu = d.url.trim();
                const yt = vu.match(/(?:youtube\.com\/(?:watch\?(?:.*&)?v=|embed\/|shorts\/)|youtu\.be\/|youtube-nocookie\.com\/embed\/)([a-zA-Z0-9_-]{11})/i);
                const vm = vu.match(/vimeo\.com\/(?:video\/)?(\d{6,15})/i);
                if (yt) {
                    out += '<figure class="dblog-figure"><div class="dblog-video-wrap"><iframe src="https://www.youtube-nocookie.com/embed/' + yt[1] + '" loading="lazy" allowfullscreen></iframe></div>' + (d.caption ? '<figcaption class="dblog-caption">' + esc(d.caption) + '</figcaption>' : '') + '</figure>';
                } else if (vm) {
                    out += '<figure class="dblog-figure"><div class="dblog-video-wrap"><iframe src="https://player.vimeo.com/video/' + vm[1] + '?dnt=1" loading="lazy" allowfullscreen></iframe></div>' + (d.caption ? '<figcaption class="dblog-caption">' + esc(d.caption) + '</figcaption>' : '') + '</figure>';
                } else if (/\.(mp4|webm|ogg)(\?.*)?$/i.test(vu) && /^(https?:\/\/|\/(?!\/|\\))/i.test(vu)) {
                    out += '<figure class="dblog-figure"><div class="dblog-video-wrap"><video controls preload="metadata" playsinline src="' + esc(vu) + '"></video></div>' + (d.caption ? '<figcaption class="dblog-caption">' + esc(d.caption) + '</figcaption>' : '') + '</figure>';
                }
            } else if (b.type === 'table') {
                const splitCells = (line) => String(line || '').trim().replace(/^[\*\-•]\s+/, '').replace(/^\|+|\|+$/g, '').split('|').map(s => s.trim());
                const headers = Array.isArray(d.headers) ? d.headers : (String(d.headers || '').trim() ? splitCells(d.headers) : []);
                const rawRows = Array.isArray(d.rows) ? d.rows : String(d.rows || '').split(/\r?\n/).filter(l => l.trim() !== '').map(splitCells);
                const rows = rawRows.filter(r => r.length && !r.every(c => /^:?-{2,}:?$/.test(c)));
                if (headers.length || rows.length) {
                    out += '<figure class="dblog-block dblog-table-block">';
                    if (d.caption) out += '<div class="dblog-table-caption">' + esc(d.caption) + '</div>';
                    out += '<div class="dblog-table-scroll"><table class="dblog-table">';
                    if (headers.length) {
                        out += '<thead><tr>' + headers.map(h => '<th>' + formatInlinePreview(h) + '</th>').join('') + '</tr></thead>';
                    }
                    out += '<tbody>' + rows.map((r, ri) => '<tr' + (ri % 2 === 1 ? ' class="dblog-table-alt"' : '') + '>' + r.map((c, ci) => '<td' + (ci === 0 ? ' class="dblog-table-key"' : '') + '>' + formatInlinePreview(c) + '</td>').join('') + '</tr>').join('') + '</tbody>';
                    out += '</table></div></figure>';
                }
            } else if (b.type === 'product_offer' && (d.title || '').trim()) {
                const pNow = Number(d.price_brl) || 0;
                const pWas = Number(d.was_price_brl) || 0;
                const pDisc = (pWas > pNow && pNow > 0) ? Math.round(((pWas - pNow) / pWas) * 100) : 0;
                out += '<div class="dblog-offer-card">'
                    + (d.image_url && /^(https?:\/\/|\/(?!\/|\\))/i.test(d.image_url.trim()) ? '<div class="dblog-offer-media"><img src="' + esc(d.image_url.trim()) + '" alt=""></div>' : '')
                    + '<div class="dblog-offer-body"><span class="dblog-offer-badge">' + esc(d.badge || 'Oferta Recomendada') + '</span>'
                    + '<h3 class="dblog-offer-title">' + esc(d.title) + '</h3>'
                    + (pNow > 0 ? '<div class="dblog-offer-prices">'
                        + (pWas > pNow ? '<span class="dblog-offer-was">R$ ' + pWas.toFixed(2).replace('.', ',') + '</span>' : '')
                        + (pDisc > 0 ? '<span class="dblog-offer-disc">-' + pDisc + '%</span>' : '')
                        + '<span class="dblog-offer-now">R$ ' + pNow.toFixed(2).replace('.', ',') + '</span></div>' : '')
                    + '<span class="dblog-offer-cta">' + esc(d.cta_label || 'Comprar na Loja Oficial →') + '</span></div></div>';
            } else if (b.type === 'affiliate_offer' && (d.title || '').trim()) {
                const partner = (d.partner_name || 'Parceiro Oficial').trim();
                out += '<div class="dblog-offer-card dblog-affiliate-card">'
                    + (d.image_url && /^(https?:\/\/|\/(?!\/|\\))/i.test(d.image_url.trim()) ? '<div class="dblog-offer-media"><img src="' + esc(d.image_url.trim()) + '" alt=""></div>' : '')
                    + '<div class="dblog-offer-body"><span class="dblog-offer-badge">' + esc(d.badge || ('Parceiro • ' + partner)) + '</span>'
                    + '<h3 class="dblog-offer-title">' + esc(d.title) + '</h3>'
                    + ((d.price_label || '').trim() ? '<div class="dblog-offer-prices"><span class="dblog-offer-now">' + esc(d.price_label.trim()) + '</span></div>' : '')
                    + '<span class="dblog-offer-cta">' + esc(d.cta_label || ('Ver Oferta em ' + partner + ' ↗')) + '</span>'
                    + ((d.disclosure || '').trim() ? '<p style="margin:8px 0 0;font-size:11px;opacity:.75;">ℹ️ ' + esc(d.disclosure.trim()) + '</p>' : '')
                    + '</div></div>';
            } else if (b.type === 'review_verdict') {
                const rawCritList = Array.isArray(d.criteria)
                    ? d.criteria.map(c => (typeof c === 'string') ? c : ((c.label || c.name || '') + ' | ' + (c.score ?? 8)))
                    : String(d.criteria || '').split('\n');
                const parsedCrits = rawCritList.map(x => String(x).trim()).filter(Boolean).map(ln => {
                    const idx = ln.indexOf('|');
                    const lbl = (idx >= 0 ? ln.slice(0, idx) : ln).trim();
                    const rawSc = idx >= 0 ? parseFloat(ln.slice(idx + 1).trim().replace(',', '.')) : 8;
                    const sc = Number.isFinite(rawSc) ? Math.max(0, Math.min(10, rawSc)) : 8;
                    return { lbl, sc };
                }).filter(c => c.lbl !== '');
                const hasExpScore = d.score !== undefined && d.score !== null && String(d.score).trim() !== '';
                const parsedExp = hasExpScore ? parseFloat(String(d.score).replace(',', '.')) : NaN;
                let scoreNum = 8.5;
                if (Number.isFinite(parsedExp)) {
                    scoreNum = Math.max(0, Math.min(10, parsedExp));
                } else if (parsedCrits.length) {
                    scoreNum = parsedCrits.reduce((acc, c) => acc + c.sc, 0) / parsedCrits.length;
                }
                const critHtml = parsedCrits.map(c =>
                    '<div class="dblog-verdict-crit"><div class="dblog-verdict-crit-head"><span>' + esc(c.lbl) + '</span><strong>' + c.sc.toFixed(1).replace('.', ',') + '/10</strong></div><div class="dblog-verdict-bar"><span style="width:' + Math.round(c.sc * 10) + '%"></span></div></div>'
                ).join('');
                out += '<section class="dblog-verdict"><div class="dblog-verdict-top"><div class="dblog-verdict-score"><span class="dblog-verdict-num">' + scoreNum.toFixed(1).replace('.', ',') + '</span><span class="dblog-verdict-max">/ 10</span></div><div class="dblog-verdict-meta">'
                    + ((d.badge || '').trim() ? '<span class="dblog-verdict-badge">🏆 ' + esc(d.badge.trim()) + '</span>' : '')
                    + '<h3 class="dblog-verdict-title">' + esc(d.title || 'Veredito Final') + '</h3>'
                    + ((d.summary || '').trim() ? '<p class="dblog-verdict-summary">' + esc(d.summary.trim()) + '</p>' : '')
                    + '</div></div>' + (critHtml ? '<div class="dblog-verdict-criteria">' + critHtml + '</div>' : '') + '</section>';
            } else if (b.type === 'comparison_grid' && Array.isArray(d.items)) {
                const validCards = d.items.filter(it => it && (it.name || '').trim());
                if (validCards.length) {
                    out += '<section class="dblog-compare-wrap">'
                        + ((d.title || '').trim() ? '<h3 class="dblog-compare-title">⚔️ ' + esc(d.title.trim()) + '</h3>' : '')
                        + '<div class="dblog-compare-grid">' + validCards.map(it => {
                            const hls = (Array.isArray(it.highlights) ? it.highlights : String(it.highlights || '').split('\n')).map(x => String(x).trim()).filter(Boolean);
                            return '<article class="dblog-compare-card">'
                                + ((it.badge || '').trim() ? '<span class="dblog-compare-badge">' + esc(it.badge.trim()) + '</span>' : '')
                                + (it.image_url && /^(https?:\/\/|\/(?!\/|\\))/i.test(it.image_url.trim()) ? '<div class="dblog-compare-media"><img src="' + esc(it.image_url.trim()) + '" alt=""></div>' : '')
                                + '<h4 class="dblog-compare-name">' + esc(it.name) + '</h4>'
                                + ((it.price_label || '').trim() ? '<div class="dblog-compare-price">' + esc(it.price_label.trim()) + '</div>' : '')
                                + (hls.length ? '<ul class="dblog-compare-list">' + hls.map(h => '<li>✓ ' + esc(h) + '</li>').join('') + '</ul>' : '')
                                + ((it.cta_url || '').trim() ? '<span class="dblog-compare-cta">' + esc(it.cta_label || 'Ver Oferta') + ' →</span>' : '')
                                + '</article>';
                        }).join('') + '</div></section>';
                }
            } else if (b.type === 'coupon_box' && ((d.code || '').trim() || (d.title || '').trim())) {
                out += '<div class="dblog-coupon-box"><div class="dblog-coupon-info"><span class="dblog-coupon-tag">🎟️ Cupom</span>'
                    + '<h4 class="dblog-coupon-title">' + esc(d.title || 'Cupom de Desconto') + '</h4>'
                    + ((d.description || '').trim() ? '<p class="dblog-coupon-desc">' + esc(d.description.trim()) + '</p>' : '')
                    + ((d.expires_label || '').trim() ? '<span class="dblog-coupon-exp">⏳ ' + esc(d.expires_label.trim()) + '</span>' : '')
                    + '</div><div class="dblog-coupon-actions">'
                    + ((d.code || '').trim() ? '<div class="dblog-coupon-code-wrap"><code class="dblog-coupon-code">' + esc(d.code.trim()) + '</code><span class="dblog-coupon-copy">📋 Copiar</span></div>' : '')
                    + ((d.cta_url || '').trim() ? '<span class="dblog-coupon-cta">' + esc(d.cta_label || 'Usar Cupom') + ' →</span>' : '')
                    + '</div></div>';
            } else if (b.type === 'callout' && ((d.text || '').trim() || (d.title || '').trim())) {
                const cv = ['tip', 'warning', 'summary', 'danger'].includes(d.variant) ? d.variant : 'tip';
                const cIcons = { tip: '💡', warning: '⚠️', summary: '✅', danger: '🚫' };
                const cDefs = { tip: 'Dica', warning: 'Atenção', summary: 'Resumo Rápido', danger: 'Cuidado' };
                out += '<aside class="dblog-callout dblog-callout--' + cv + '"><div class="dblog-callout-head"><span>' + cIcons[cv] + '</span><strong class="dblog-callout-title">' + esc((d.title || '').trim() || cDefs[cv]) + '</strong></div>'
                    + ((d.text || '').trim() ? '<div class="dblog-callout-body">' + renderMarkdownBlockPreview(d.text.trim(), '') + '</div>' : '') + '</aside>';
            } else if (b.type === 'steps') {
                const stLines = (Array.isArray(d.items) ? d.items.map(s => (typeof s === 'string') ? s : ((s.title || '') + (s.description || s.text ? ' | ' + (s.description || s.text) : ''))) : String(d.items || '').split('\n')).map(x => String(x).trim()).filter(Boolean);
                if (stLines.length) {
                    out += '<section class="dblog-steps">'
                        + ((d.title || '').trim() ? '<h3 class="dblog-steps-heading">📋 ' + esc(d.title.trim()) + '</h3>' : '')
                        + '<ol class="dblog-steps-list">' + stLines.map((ln, si) => {
                            const sepIdx = ln.indexOf('|');
                            const stTitle = (sepIdx >= 0 ? ln.slice(0, sepIdx) : ln).trim();
                            const stDesc = (sepIdx >= 0 ? ln.slice(sepIdx + 1) : '').trim();
                            return '<li class="dblog-step-item"><span class="dblog-step-num">' + (si + 1) + '</span><div class="dblog-step-body">'
                                + (stTitle ? '<strong class="dblog-step-title">' + esc(stTitle) + '</strong>' : '')
                                + (stDesc ? '<p class="dblog-step-desc">' + esc(stDesc) + '</p>' : '')
                                + '</div></li>';
                        }).join('') + '</ol></section>';
                }
            } else if (b.type === 'toc') {
                const maxL = parseInt(d.max_level || 3, 10) || 3;
                const heads = blocks.filter(hb => hb.type === 'heading' && ((hb.data && hb.data.text) || '').trim() && (parseInt((hb.data && hb.data.level) || 2, 10) || 2) <= maxL);
                out += '<nav class="dblog-toc"><div class="dblog-toc-title">📑 ' + esc((d.title || '').trim() || 'Neste artigo') + '</div>'
                    + (heads.length ? '<ol class="dblog-toc-list">' + heads.map(hb => '<li class="dblog-toc-lvl-' + (parseInt(hb.data.level || 2, 10) || 2) + '"><a href="#preview">' + esc(hb.data.text) + '</a></li>').join('') + '</ol>' : '<p style="margin:0;font-size:13px;opacity:.7;">Adicione blocos de Subtítulo (H2/H3) para preencher o sumário automaticamente.</p>')
                    + '</nav>';
            } else if (b.type === 'pros_cons') {
                const pros = (Array.isArray(d.pros) ? d.pros : String(d.pros || '').split('\n')).map(x => x.trim()).filter(Boolean);
                const cons = (Array.isArray(d.cons) ? d.cons : String(d.cons || '').split('\n')).map(x => x.trim()).filter(Boolean);
                out += '<div class="dblog-pros-cons">'
                    + '<div class="dblog-pros"><strong>Pontos Positivos</strong><ul>' + pros.map(p => '<li>' + esc(p) + '</li>').join('') + '</ul></div>'
                    + '<div class="dblog-cons"><strong>Pontos de Atenção</strong><ul>' + cons.map(c => '<li>' + esc(c) + '</li>').join('') + '</ul></div>'
                    + '</div>';
            } else if (b.type === 'faq' && Array.isArray(d.items)) {
                const faqValid = d.items.filter(it => ((it.q || it.question) || '').trim());
                if (faqValid.length) {
                    out += '<div class="dblog-faq"><h3 class="dblog-faq-title">Perguntas Frequentes</h3>' + faqValid.map(it =>
                        '<details open class="dblog-faq-item"><summary>' + esc(it.q || it.question) + '</summary><p>' + esc(it.a || it.answer || '') + '</p></details>'
                    ).join('') + '</div>';
                }
            } else if (b.type === 'cta_banner' && (d.title || '').trim()) {
                out += '<div class="dblog-cta-banner"' + stAttr + '><h3>' + esc(d.title) + '</h3>'
                    + (d.subtitle ? '<p>' + esc(d.subtitle) + '</p>' : '')
                    + '<span class="dblog-cta-btn">' + esc(d.cta_label || 'Aproveitar Oferta →') + '</span></div>';
            } else if (b.type === 'divider') {
                const v = (d.variant || 'gold');
                if (v === 'dots') {
                    out += '<div class="dblog-divider dblog-divider-dots" role="separator"><span></span><span></span><span></span></div>';
                } else {
                    out += '<hr class="dblog-divider ' + (v === 'subtle' ? 'dblog-divider-subtle' : 'dblog-divider-gold') + '" role="separator">';
                }
            }
        });

        const pageBg = currentPreviewTheme === 'dark' ? '#0b0f17' : (currentPreviewTheme === 'contrast' ? '#000000' : '#f1f5f9');
        const docHtml = '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            + '<style>html,body{margin:0;padding:0;background:' + pageBg + ';}' + BLOG_ARTICLE_CSS + '</style></head>'
            + '<body><div class="dblog-post-page" data-dblog-theme="' + esc(currentPreviewTheme) + '" data-dblog-font="md">'
            + '<div class="dblog-post-wrap"><article class="dblog-article"><div class="dblog-content">' + out + '</div></article></div></div></body></html>';

        frame.onload = function () {
            try {
                const doc = frame.contentDocument;
                if (doc) {
                    doc.querySelectorAll('.dblog-carousel').forEach(function (car) {
                        const track = car.querySelector('[data-car-track]');
                        if (!track) return;
                        const sync = function () {
                            if (!track.clientWidth) return;
                            const n = track.children.length;
                            const cur = Math.max(0, Math.min(n - 1, Math.round(track.scrollLeft / track.clientWidth)));
                            const c = car.querySelector('[data-car-counter]');
                            if (c) c.textContent = (cur + 1) + ' / ' + n;
                            car.querySelectorAll('[data-car-dot]').forEach(function (b, idx) {
                                b.classList.toggle('is-active', idx === cur);
                            });
                        };
                        const go = function (idx) {
                            const n = track.children.length;
                            if (!n) return;
                            const target = ((idx % n) + n) % n;
                            track.scrollTo({ left: target * track.clientWidth, behavior: 'smooth' });
                        };
                        const prev = car.querySelector('.dblog-car-prev');
                        const next = car.querySelector('.dblog-car-next');
                        if (prev) prev.addEventListener('click', function () {
                            const cur = track.clientWidth ? Math.round(track.scrollLeft / track.clientWidth) : 0;
                            go(cur - 1);
                        });
                        if (next) next.addEventListener('click', function () {
                            const cur = track.clientWidth ? Math.round(track.scrollLeft / track.clientWidth) : 0;
                            go(cur + 1);
                        });
                        car.querySelectorAll('[data-car-dot]').forEach(function (dot, idx) {
                            dot.addEventListener('click', function () { go(idx); });
                        });
                        track.addEventListener('scroll', sync, { passive: true });
                    });
                }
                const h = doc && doc.documentElement ? doc.documentElement.scrollHeight : 640;
                frame.style.height = Math.max(540, h + 32) + 'px';
            } catch (e) {}
        };
        frame.srcdoc = docHtml;
    }

    window.setPreviewTheme = function (theme) {
        currentPreviewTheme = (theme === 'dark' || theme === 'contrast') ? theme : 'light';
        ['Light', 'Dark', 'Contrast'].forEach((k) => {
            const btn = document.getElementById('dblogPv' + k);
            if (btn) btn.classList.toggle('active', k.toLowerCase() === currentPreviewTheme);
        });
        renderWebPreview();
    };

    window.setPreviewViewport = function (vp) {
        currentPreviewViewport = vp === 'mobile' ? 'mobile' : 'desktop';
        const frame = document.getElementById('dblogWebPreviewFrame');
        if (frame) frame.classList.toggle('is-mobile', currentPreviewViewport === 'mobile');
        const bDesk = document.getElementById('dblogPvDesktop');
        const bMob = document.getElementById('dblogPvMobile');
        if (bDesk) bDesk.classList.toggle('active', currentPreviewViewport === 'desktop');
        if (bMob) bMob.classList.toggle('active', currentPreviewViewport === 'mobile');
        renderWebPreview();
    };

    window.setEditorMode = function (mode) {
        const boxEdit = document.getElementById('dblogBlocksContainer');
        const boxPrev = document.getElementById('dblogWebPreview');
        const tEdit = document.getElementById('dblogTabEdit');
        const tPrev = document.getElementById('dblogTabPreview');
        const pvThemes = document.getElementById('dblogPvThemes');
        if (mode === 'preview') {
            renderWebPreview();
            if (boxEdit) boxEdit.style.display = 'none';
            if (boxPrev) boxPrev.style.display = 'block';
            if (pvThemes) pvThemes.style.display = 'flex';
            if (tEdit) tEdit.classList.remove('active');
            if (tPrev) tPrev.classList.add('active');
        } else {
            if (boxEdit) boxEdit.style.display = 'grid';
            if (boxPrev) boxPrev.style.display = 'none';
            if (pvThemes) pvThemes.style.display = 'none';
            if (tEdit) tEdit.classList.add('active');
            if (tPrev) tPrev.classList.remove('active');
        }
    };

    function renderBlocks() {
        const container = document.getElementById('dblogBlocksContainer');
        if (!blocks.length) {
            container.innerHTML = '<div style="padding: 24px; text-align: center; color: #64748b; border: 1px dashed rgba(255,255,255,0.15); border-radius: 8px;">Clique nos botões da paleta fixa ao lado para montar seu artigo ou landing page por blocos.</div>';
            syncJson();
            return;
        }
        container.innerHTML = blocks.map((b, i) => {
            const d = b.data || {};
            const pCss = buildPreviewStyle(b);
            const styleBar = renderStyleBar(i, b);
            let fields = '';
            if (b.type === 'heading') {
                const lvl = Number(d.level || 2);
                fields = styleBar + `<div style="display:grid;grid-template-columns:110px 1fr;gap:8px;">
                    <select onchange="updBlock(${i},'level',parseInt(this.value,10))" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">
                        <option value="2" ${lvl===2?'selected':''}>H2</option>
                        <option value="3" ${lvl===3?'selected':''}>H3</option>
                        <option value="4" ${lvl===4?'selected':''}>H4</option>
                    </select>
                    <input type="text" placeholder="Texto do subtítulo..." value="${esc(d.text)}" oninput="updBlock(${i},'text',this.value)" style="width:100%;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;${pCss}">
                </div>`;
            } else if (b.type === 'paragraph') {
                fields = styleBar + `<textarea id="dblogTxt_${i}" rows="3" placeholder="Escreva o parágrafo... (use **negrito**, *itálico*, ==destaque== ou selecione e clique nos botões acima)" oninput="updBlock(${i},'text',this.value)" style="width:100%;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;${pCss}">${esc(d.text)}</textarea>`;
            } else if (b.type === 'image') {
                fields = `<div style="display:grid;gap:6px;">
                    <input type="text" placeholder="URL da imagem (https://... ou /assets/...)" value="${esc(d.url)}" oninput="updBlock(${i},'url',this.value)" style="width:100%;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;">
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                        <input type="text" placeholder="Texto Alternativo (Alt SEO)" value="${esc(d.alt)}" oninput="updBlock(${i},'alt',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;">
                        <input type="text" placeholder="Legenda visível (opcional)" value="${esc(d.caption)}" oninput="updBlock(${i},'caption',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;">
                    </div>
                </div>`;
            } else if (b.type === 'image_carousel') {
                const itemsStr = Array.isArray(d.items)
                    ? d.items.map(it => typeof it === 'string' ? it : ((it && it.url) ? it.url + (it.caption ? ' | ' + it.caption : '') : '')).join('\n')
                    : (d.items || '');
                fields = `<div style="display:grid;gap:8px;">
                    <div>
                        <label class="dblog-field-lbl">Título da Galeria (opcional)</label>
                        <input type="text" placeholder="Ex: Veja Todas as 4 Cores Disponíveis" value="${esc(d.title)}" oninput="updBlock(${i},'title',this.value)" style="width:100%;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;">
                    </div>
                    <div>
                        <label class="dblog-field-lbl">Lista de Imagens (1 por linha: URL | Legenda opcional)</label>
                        <textarea rows="6" placeholder="https://ae01.alicdn.com/...jpg | Cor Preto — Tecido Jacquard&#10;https://ae01.alicdn.com/...jpg | Cor Azul Marinho&#10;https://ae01.alicdn.com/...jpg | Cor Bordô" oninput="updBlock(${i},'items',this.value)" style="width:100%;background:#0c1117;border:1px solid rgba(168,85,247,0.4);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;font-family:monospace;font-size:12px;">${esc(itemsStr)}</textarea>
                    </div>
                </div>`;
            } else if (b.type === 'video') {
                fields = `<div style="display:grid;gap:6px;">
                    <input type="text" placeholder="URL do vídeo (YouTube, YouTube Shorts, Vimeo ou .mp4/.webm)" value="${esc(d.url)}" oninput="updBlock(${i},'url',this.value)" style="width:100%;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;">
                    <input type="text" placeholder="Título / Legenda do vídeo (opcional)" value="${esc(d.caption)}" oninput="updBlock(${i},'caption',this.value)" style="width:100%;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;">
                </div>`;
            } else if (b.type === 'table') {
                const hdrStr = Array.isArray(d.headers) ? d.headers.join(' | ') : (d.headers || '');
                const rowsStr = Array.isArray(d.rows) ? d.rows.map(r => Array.isArray(r) ? r.join(' | ') : r).join('\n') : (d.rows || '');
                fields = `<div style="display:grid;gap:8px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
                        <label class="dblog-field-lbl" style="margin:0;">Título / Legenda da Tabela (opcional)</label>
                        <button type="button" onclick="fillSizeTablePreset(${i})" style="background:rgba(212,175,55,0.18);border:1px solid rgba(212,175,55,0.45);color:#fde68a;padding:4px 10px;border-radius:6px;font-size:11.5px;font-weight:700;cursor:pointer;">📏 Modelo Tabela de Medidas (P–GG)</button>
                    </div>
                    <input type="text" placeholder="Ex: Guia de Medidas em Centímetros" value="${esc(d.caption)}" oninput="updBlock(${i},'caption',this.value)" style="width:100%;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;">
                    <div>
                        <label class="dblog-field-lbl">Colunas (separe com |)</label>
                        <input type="text" placeholder="Tamanho | Cintura | Quadril | Comprimento" value="${esc(hdrStr)}" oninput="updBlock(${i},'headers',this.value)" style="width:100%;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;">
                    </div>
                    <div>
                        <label class="dblog-field-lbl">Linhas (1 linha por registro, colunas separadas por |)</label>
                        <textarea rows="5" placeholder="P | 64–72 cm | 88–96 cm | 98–100 cm&#10;M | 72–80 cm | 96–104 cm | 100–102 cm" oninput="updBlock(${i},'rows',this.value)" style="width:100%;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;font-family:monospace;font-size:12.5px;">${esc(rowsStr)}</textarea>
                    </div>
                </div>`;
            } else if (b.type === 'product_offer') {
                fields = `<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                    <div><label class="dblog-field-lbl">Nome do Produto *</label><input type="text" placeholder="Ex: Calça Feminina Cintura Alta..." value="${esc(d.title)}" oninput="updBlock(${i},'title',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">URL na Loja (https://... ou /produto/...) *</label><input type="text" placeholder="https://rachidd.com/produto/... ou /produto/..." value="${esc(d.product_url)}" oninput="updBlock(${i},'product_url',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">URL da Foto do Produto (https://... ou /uploads/...)</label><input type="text" placeholder="https://... ou /uploads/..." value="${esc(d.image_url)}" oninput="updBlock(${i},'image_url',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">Selo de Destaque</label><input type="text" placeholder="Ex: Envio Brasil • Compra Protegida" value="${esc(d.badge)}" oninput="updBlock(${i},'badge',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">Preço De (R$ riscado - opcional)</label><input type="number" step="0.01" placeholder="129.90" value="${esc(d.was_price_brl)}" oninput="updBlock(${i},'was_price_brl',parseFloat(this.value)||0)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">Preço Por (R$ atual da loja)</label><input type="number" step="0.01" placeholder="92.99" value="${esc(d.price_brl)}" oninput="updBlock(${i},'price_brl',parseFloat(this.value)||0)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div style="grid-column:span 2;"><label class="dblog-field-lbl">Texto do Botão de Compra</label><input type="text" placeholder="Ex: Ver Tamanhos e Comprar Agora →" value="${esc(d.cta_label)}" oninput="updBlock(${i},'cta_label',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                </div>`;
            } else if (b.type === 'affiliate_offer') {
                const knownPartners = ['AliExpress', 'Amazon Brasil', 'Mercado Livre', 'Shopee', 'Magalu', 'Shein', 'Hotmart', 'Eduzz', 'Monetizze', 'Kiwify'];
                const curPartner = (typeof d.partner_name === 'string') ? d.partner_name.trim() : 'AliExpress';
                const isKnownPartner = curPartner !== '' && knownPartners.includes(curPartner);
                const selPartner = isKnownPartner ? curPartner : '__other__';
                const partnerOpts = knownPartners.map(p => `<option value="${esc(p)}" ${selPartner===p?'selected':''}>${esc(p)}</option>`).join('')
                    + `<option value="__other__" ${selPartner==='__other__'?'selected':''}>Outro (personalizado)</option>`;
                fields = `<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                    <div><label class="dblog-field-lbl">Nome do Produto *</label><input type="text" placeholder="Ex: Fone Bluetooth ANC..." value="${esc(d.title)}" oninput="updBlock(${i},'title',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">Link de Afiliado (https://...) *</label><input type="text" placeholder="https://s.click.aliexpress.com/... ou amzn.to/..." value="${esc(d.affiliate_url)}" oninput="updBlock(${i},'affiliate_url',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(236,72,153,0.45);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div>
                        <label class="dblog-field-lbl">Parceiro / Programa de Afiliado</label>
                        <select onchange="updAffiliatePartner(${i}, this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(236,72,153,0.45);color:#f9a8d4;padding:8px;border-radius:6px;font-weight:700;">
                            ${partnerOpts}
                        </select>
                        ${selPartner === '__other__' ? `<input type="text" placeholder="Digite o nome do parceiro..." value="${esc(isKnownPartner ? '' : curPartner)}" oninput="updBlock(${i},'partner_name',this.value)" style="width:100%;margin-top:6px;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.18);color:#fff;padding:7px 8px;border-radius:6px;">` : ''}
                    </div>
                    <div><label class="dblog-field-lbl">URL da Foto (opcional)</label><input type="text" placeholder="https://... ou /uploads/..." value="${esc(d.image_url)}" oninput="updBlock(${i},'image_url',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">Selo de Destaque</label><input type="text" placeholder="Ex: Parceiro Oficial • Shopee" value="${esc(d.badge)}" oninput="updBlock(${i},'badge',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">Preço Estimado (texto opcional)</label><input type="text" placeholder="Ex: A partir de R$ 189,90" value="${esc(d.price_label)}" oninput="updBlock(${i},'price_label',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">Texto do Botão</label><input type="text" placeholder="Ex: Ver Oferta na Shopee ↗" value="${esc(d.cta_label)}" oninput="updBlock(${i},'cta_label',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">Aviso de Transparência (SEO / Google)</label><input type="text" value="${esc(d.disclosure)}" oninput="updBlock(${i},'disclosure',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#cbd5e1;padding:8px;border-radius:6px;font-size:12px;"></div>
                </div>`;
            } else if (b.type === 'review_verdict') {
                const critText = Array.isArray(d.criteria) ? d.criteria.map(c => (typeof c === 'string') ? c : ((c.label || c.name || '') + ' | ' + (c.score ?? 8))).join('\n') : (d.criteria || '');
                fields = `<div style="display:grid;grid-template-columns:2fr 1fr;gap:10px;">
                    <div><label class="dblog-field-lbl">Título do Veredito</label><input type="text" placeholder="Veredito Final" value="${esc(d.title)}" oninput="updBlock(${i},'title',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(212,175,55,0.45);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">Nota Geral (0 a 10)</label><input type="number" step="0.1" min="0" max="10" placeholder="8.8" value="${esc(d.score)}" oninput="updBlock(${i},'score',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(212,175,55,0.45);color:#fde68a;font-weight:800;padding:8px;border-radius:6px;"></div>
                    <div style="grid-column:span 2;"><label class="dblog-field-lbl">Selo de Conclusão</label><input type="text" placeholder="Ex: Vale muito a pena • Melhor Custo-Benefício" value="${esc(d.badge)}" oninput="updBlock(${i},'badge',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div style="grid-column:span 2;"><label class="dblog-field-lbl">Resumo Final</label><textarea rows="2" placeholder="Conclusão direta em 2 ou 3 frases..." oninput="updBlock(${i},'summary',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">${esc(d.summary)}</textarea></div>
                    <div style="grid-column:span 2;"><label class="dblog-field-lbl">Critérios (um por linha no formato: Critério | Nota)</label><textarea rows="3" placeholder="Custo-Benefício | 9.5&#10;Desempenho | 8.5&#10;Acabamento | 8.0" oninput="updBlock(${i},'criteria',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">${esc(critText)}</textarea></div>
                </div>`;
            } else if (b.type === 'comparison_grid') {
                const cItems = (Array.isArray(d.items) && d.items.length) ? d.items : [{ name: '', badge: '', image_url: '', price_label: '', highlights: '', cta_label: 'Ver Oferta', cta_url: '' }];
                fields = `<div style="margin-bottom:8px;"><label class="dblog-field-lbl">Título do Comparativo (opcional)</label><input type="text" placeholder="Ex: Qual escolher? Comparativo Rápido" value="${esc(d.title)}" oninput="updBlock(${i},'title',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(129,140,248,0.45);color:#fff;padding:8px;border-radius:6px;"></div>`
                    + cItems.map((it, ci) => `<div style="margin-bottom:8px;padding:10px;background:rgba(99,102,241,0.08);border:1px solid rgba(129,140,248,0.25);border-radius:8px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                            <strong style="font-size:11.5px;color:#c7d2fe;">Produto #${ci+1}</strong>
                            ${cItems.length > 1 ? `<button type="button" onclick="removeCompareItem(${i},${ci})" style="background:rgba(239,68,68,0.2);border:none;color:#fca5a5;padding:2px 8px;border-radius:4px;cursor:pointer;font-size:11px;">✕ Remover</button>` : ''}
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                            <input type="text" placeholder="Nome do produto *" value="${esc(it.name)}" oninput="updCompareItem(${i},${ci},'name',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:7px;border-radius:6px;">
                            <input type="text" placeholder="Selo (ex: 🏆 Melhor Geral)" value="${esc(it.badge)}" oninput="updCompareItem(${i},${ci},'badge',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:7px;border-radius:6px;">
                            <input type="text" placeholder="Preço (ex: R$ 189,90)" value="${esc(it.price_label)}" oninput="updCompareItem(${i},${ci},'price_label',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:7px;border-radius:6px;">
                            <input type="text" placeholder="URL da foto (opcional)" value="${esc(it.image_url)}" oninput="updCompareItem(${i},${ci},'image_url',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:7px;border-radius:6px;">
                            <input type="text" placeholder="Texto do botão (Ver Oferta)" value="${esc(it.cta_label)}" oninput="updCompareItem(${i},${ci},'cta_label',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:7px;border-radius:6px;">
                            <input type="text" placeholder="URL da oferta (/produto/... ou https://...)" value="${esc(it.cta_url)}" oninput="updCompareItem(${i},${ci},'cta_url',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:7px;border-radius:6px;">
                            <textarea rows="2" placeholder="Destaques (um por linha)" oninput="updCompareItem(${i},${ci},'highlights',this.value)" style="grid-column:span 2;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:7px;border-radius:6px;">${esc(Array.isArray(it.highlights)?it.highlights.join('\n'):it.highlights)}</textarea>
                        </div>
                    </div>`).join('')
                    + (cItems.length < 4 ? `<button type="button" onclick="addCompareItem(${i})" style="background:rgba(99,102,241,0.18);border:1px solid rgba(129,140,248,0.45);color:#c7d2fe;padding:5px 10px;border-radius:5px;font-size:11.5px;cursor:pointer;">+ Adicionar Produto (máx. 4)</button>` : '');
            } else if (b.type === 'coupon_box') {
                fields = `<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                    <div><label class="dblog-field-lbl">Código do Cupom *</label><input type="text" placeholder="Ex: RACHID10" value="${esc(d.code)}" oninput="updBlock(${i},'code',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(245,158,11,0.55);color:#fcd34d;font-weight:800;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">Título do Cupom</label><input type="text" placeholder="Ex: 10% OFF no AliExpress" value="${esc(d.title)}" oninput="updBlock(${i},'title',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div style="grid-column:span 2;"><label class="dblog-field-lbl">Regra / Descrição</label><input type="text" placeholder="Ex: Válido em compras acima de R$ 100" value="${esc(d.description)}" oninput="updBlock(${i},'description',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">Validade (opcional)</label><input type="text" placeholder="Ex: Por tempo limitado" value="${esc(d.expires_label)}" oninput="updBlock(${i},'expires_label',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">Texto do Botão</label><input type="text" placeholder="Usar Cupom" value="${esc(d.cta_label)}" oninput="updBlock(${i},'cta_label',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div style="grid-column:span 2;"><label class="dblog-field-lbl">Link de Destino (loja ou afiliado - opcional)</label><input type="text" placeholder="https://... ou /produto/..." value="${esc(d.cta_url)}" oninput="updBlock(${i},'cta_url',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                </div>`;
            } else if (b.type === 'callout') {
                const cv = d.variant || 'tip';
                fields = `<div style="display:grid;grid-template-columns:1fr 2fr;gap:10px;">
                    <div><label class="dblog-field-lbl">Tipo de Destaque</label><select onchange="updBlock(${i},'variant',this.value);renderBlocks();" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(96,165,250,0.45);color:#bfdbfe;padding:8px;border-radius:6px;font-weight:700;">
                        <option value="tip" ${cv==='tip'?'selected':''}>💡 Dica (Azul)</option>
                        <option value="warning" ${cv==='warning'?'selected':''}>⚠️ Atenção (Amarelo)</option>
                        <option value="summary" ${cv==='summary'?'selected':''}>✅ Resumo Rápido (Verde)</option>
                        <option value="danger" ${cv==='danger'?'selected':''}>🚫 Cuidado (Vermelho)</option>
                    </select></div>
                    <div><label class="dblog-field-lbl">Título (opcional)</label><input type="text" placeholder="Ex: Atenção sobre a voltagem" value="${esc(d.title)}" oninput="updBlock(${i},'title',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div style="grid-column:span 2;"><label class="dblog-field-lbl">Texto do Destaque (aceita **negrito** e listas)</label><textarea rows="3" placeholder="Escreva a dica, aviso ou resumo rápido..." oninput="updBlock(${i},'text',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">${esc(d.text)}</textarea></div>
                </div>`;
            } else if (b.type === 'steps') {
                const stText = Array.isArray(d.items) ? d.items.map(s => (typeof s === 'string') ? s : ((s.title || '') + ((s.description || s.text) ? ' | ' + (s.description || s.text) : ''))).join('\n') : (d.items || '');
                fields = `<div style="display:grid;gap:8px;">
                    <div><label class="dblog-field-lbl">Título do Tutorial (opcional)</label><input type="text" placeholder="Ex: Como configurar em 3 passos" value="${esc(d.title)}" oninput="updBlock(${i},'title',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(45,212,191,0.45);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">Passos (um por linha no formato: Título do Passo | Descrição)</label><textarea rows="4" placeholder="Conecte na energia | Use o adaptador incluso na caixa.&#10;Ligue o cabo HDMI | Conecte no monitor ou TV.&#10;Configure o Wi-Fi | Escolha sua rede 5GHz para máxima velocidade." oninput="updBlock(${i},'items',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">${esc(stText)}</textarea></div>
                </div>`;
            } else if (b.type === 'toc') {
                const ml = String(d.max_level || 3);
                fields = `<div style="display:grid;grid-template-columns:2fr 1fr;gap:10px;align-items:end;">
                    <div><label class="dblog-field-lbl">Título do Sumário</label><input type="text" placeholder="Neste artigo" value="${esc(d.title)}" oninput="updBlock(${i},'title',this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(148,163,184,0.4);color:#fff;padding:8px;border-radius:6px;"></div>
                    <div><label class="dblog-field-lbl">Incluir títulos até</label><select onchange="updBlock(${i},'max_level',parseInt(this.value,10))" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(148,163,184,0.4);color:#e2e8f0;padding:8px;border-radius:6px;">
                        <option value="2" ${ml==='2'?'selected':''}>Apenas H2</option>
                        <option value="3" ${ml==='3'?'selected':''}>H2 e H3 (Recomendado)</option>
                        <option value="4" ${ml==='4'?'selected':''}>H2, H3 e H4</option>
                    </select></div>
                </div>`;
            } else if (b.type === 'pros_cons') {
                fields = `<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                    <textarea rows="3" placeholder="Prós (um por linha)" oninput="updBlock(${i},'pros',this.value)" style="background:#0c1117;border:1px solid rgba(16,185,129,0.4);color:#fff;padding:8px;border-radius:6px;">${esc(Array.isArray(d.pros)?d.pros.join('\n'):d.pros)}</textarea>
                    <textarea rows="3" placeholder="Contras (um por linha)" oninput="updBlock(${i},'cons',this.value)" style="background:#0c1117;border:1px solid rgba(245,158,11,0.4);color:#fff;padding:8px;border-radius:6px;">${esc(Array.isArray(d.cons)?d.cons.join('\n'):d.cons)}</textarea>
                </div>`;
            } else if (b.type === 'cta_banner') {
                fields = styleBar + `<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                    <input type="text" placeholder="Título do Banner CTA" value="${esc(d.title)}" oninput="updBlock(${i},'title',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">
                    <input type="text" placeholder="URL de destino (com UTM automático)" value="${esc(d.cta_url)}" oninput="updBlock(${i},'cta_url',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">
                    <input type="text" placeholder="Subtítulo persuasivo (opcional)" value="${esc(d.subtitle)}" oninput="updBlock(${i},'subtitle',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">
                    <input type="text" placeholder="Texto do Botão (ex: Aproveitar Oferta →)" value="${esc(d.cta_label)}" oninput="updBlock(${i},'cta_label',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">
                </div>`;
            } else if (b.type === 'divider') {
                const dv = (d.variant || 'gold');
                fields = `<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
                    <label class="dblog-field-lbl" style="margin:0;">Estilo do Separador:</label>
                    <select onchange="updBlock(${i},'variant',this.value)" style="background:#0c1117;border:1px solid rgba(240,208,96,0.45);color:#fde68a;padding:6px 10px;border-radius:6px;font-size:12.5px;font-weight:700;">
                        <option value="gold" ${dv==='gold'?'selected':''}>✨ Linha Dourada Elegante</option>
                        <option value="subtle" ${dv==='subtle'?'selected':''}>➖ Linha Discreta</option>
                        <option value="dots" ${dv==='dots'?'selected':''}>••• Três Pontos Ornamentais</option>
                    </select>
                </div>`;
            } else if (b.type === 'faq') {
                const items = (Array.isArray(d.items) && d.items.length) ? d.items : [{q:'',a:''}];
                fields = items.map((it, qi) => `<div style="margin-bottom:8px;padding:8px;background:rgba(255,255,255,0.03);border-radius:6px;">
                    <div style="display:flex;gap:6px;margin-bottom:5px;">
                        <input type="text" placeholder="Pergunta #${qi+1}..." value="${esc(it.q ?? it.question ?? '')}" oninput="updFaq(${i},${qi},'q',this.value)" style="flex:1;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;">
                        ${items.length > 1 ? `<button type="button" onclick="removeFaqItem(${i},${qi})" style="background:rgba(239,68,68,0.2);border:none;color:#fca5a5;padding:0 9px;border-radius:6px;cursor:pointer;" title="Remover pergunta">✕</button>` : ''}
                    </div>
                    <textarea rows="2" placeholder="Resposta #${qi+1}..." oninput="updFaq(${i},${qi},'a',this.value)" style="width:100%;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;">${esc(it.a ?? it.answer ?? '')}</textarea>
                </div>`).join('') + `<button type="button" onclick="addFaqItem(${i})" style="background:rgba(56,189,248,0.14);border:1px solid rgba(56,189,248,0.4);color:#7dd3fc;padding:5px 10px;border-radius:5px;font-size:11.5px;cursor:pointer;">+ Adicionar Pergunta</button>`;
            }
            const selCls = (selectedIndex === i) ? ' dblog-block-selected' : '';
            return `<div class="dblog-block-card${selCls}" onclick="selectBlock(${i})" onfocusin="selectBlock(${i})">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                    <span style="font-size:11.5px;font-weight:800;color:#94a3b8;text-transform:uppercase;">#${i+1} • ${esc(b.type)}<span class="dblog-selected-pill">★ Selecionado</span></span>
                    <div style="display:flex;gap:6px;">
                        <button type="button" onclick="event.stopPropagation();moveBlock(${i},-1)" title="Mover para cima" style="background:rgba(255,255,255,0.08);border:none;color:#cbd5e1;padding:3px 7px;border-radius:4px;cursor:pointer;">↑</button>
                        <button type="button" onclick="event.stopPropagation();moveBlock(${i},1)" title="Mover para baixo" style="background:rgba(255,255,255,0.08);border:none;color:#cbd5e1;padding:3px 7px;border-radius:4px;cursor:pointer;">↓</button>
                        <button type="button" onclick="event.stopPropagation();duplicateBlock(${i})" title="Duplicar bloco" style="background:rgba(56,189,248,0.16);border:1px solid rgba(56,189,248,0.35);color:#7dd3fc;padding:3px 8px;border-radius:4px;font-size:11px;font-weight:700;cursor:pointer;">📋 Duplicar</button>
                        <button type="button" onclick="event.stopPropagation();removeBlock(${i})" style="background:rgba(239,68,68,0.2);border:none;color:#fca5a5;padding:3px 7px;border-radius:4px;cursor:pointer;">✕</button>
                    </div>
                </div>
                ${fields}
            </div>`;
        }).join('');
        syncJson();
    }

    function syncJson() {
        blocks.forEach((b, idx) => { b.position = idx; });
        document.getElementById('dblogBlocksJson').value = JSON.stringify(blocks);
        const badge = document.getElementById('dblogBlockCount');
        if (badge) badge.textContent = String(blocks.length);
    }

    window.publishBlogNow = function () {
        const form = document.getElementById('dblogEditorForm');
        const statusEl = form ? form.querySelector('select[name="status"]') : null;
        if (statusEl) statusEl.value = 'published';
        syncJson();
        if (form) form.requestSubmit ? form.requestSubmit() : form.submit();
    };

    function renderMarkdownBlockPreview(rawText, extraStyle) {
        const text = String(rawText || '').trim();
        const stAttr = extraStyle ? ' style="' + extraStyle + '"' : '';
        if (!/(?:^|\n)\s*(?:#{1,4}\s+|>\s+|(?:\*|-|\d+\.)\s+|\|[^\n]+\|)/.test(text)) {
            return '<p class="dblog-paragraph"' + stAttr + '>' + formatInlinePreview(text) + '</p>';
        }
        const isSep = (l) => {
            const t = String(l || '').trim().replace(/^\|+|\|+$/g, '');
            if (!t || !t.includes('-')) return false;
            return t.split('|').every(c => /^:?-{2,}:?$/.test(c.trim()));
        };
        const splitC = (l) => String(l || '').trim().replace(/^\|+|\|+$/g, '').split('|').map(s => s.trim());
        const lines = text.replace(/\r\n?/g, '\n').split('\n');
        let html = '';
        let i = 0;
        while (i < lines.length) {
            const cur = lines[i].trim();
            if (!cur) { i++; continue; }
            const hm = cur.match(/^(#{1,4})\s+(.+)$/);
            if (hm) {
                const lv = Math.min(4, Math.max(2, hm[1].length));
                html += '<h' + lv + ' class="dblog-heading dblog-h' + lv + '">' + formatInlinePreview(hm[2]) + '</h' + lv + '>';
                i++; continue;
            }
            if ((cur.match(/\|/g) || []).length >= 2 && i + 1 < lines.length && isSep(lines[i + 1])) {
                const hdrs = splitC(lines[i]);
                i += 2;
                const rws = [];
                while (i < lines.length && lines[i].trim() && lines[i].includes('|')) {
                    if (!isSep(lines[i])) rws.push(splitC(lines[i]));
                    i++;
                }
                html += '<figure class="dblog-block dblog-table-block"><div class="dblog-table-scroll"><table class="dblog-table">';
                html += '<thead><tr>' + hdrs.map(h => '<th>' + formatInlinePreview(h) + '</th>').join('') + '</tr></thead>';
                html += '<tbody>' + rws.map((r, ri) => '<tr' + (ri % 2 === 1 ? ' class="dblog-table-alt"' : '') + '>' + r.map((c, ci) => '<td' + (ci === 0 ? ' class="dblog-table-key"' : '') + '>' + formatInlinePreview(c) + '</td>').join('') + '</tr>').join('') + '</tbody></table></div></figure>';
                continue;
            }
            if (/^>\s?/.test(cur)) {
                const ql = [];
                while (i < lines.length && /^>\s?/.test(lines[i].trim())) {
                    ql.push(lines[i].trim().replace(/^>\s?/, ''));
                    i++;
                }
                html += '<blockquote class="dblog-quote">' + formatInlinePreview(ql.join('\n')) + '</blockquote>';
                continue;
            }
            if (/^[\*\-]\s+/.test(cur)) {
                const li = [];
                while (i < lines.length && /^[\*\-]\s+/.test(lines[i].trim())) {
                    li.push('<li>' + formatInlinePreview(lines[i].trim().replace(/^[\*\-]\s+/, '')) + '</li>');
                    i++;
                }
                html += '<ul class="dblog-list">' + li.join('') + '</ul>';
                continue;
            }
            if (/^\d+\.\s+/.test(cur)) {
                const li = [];
                while (i < lines.length && /^\d+\.\s+/.test(lines[i].trim())) {
                    li.push('<li>' + formatInlinePreview(lines[i].trim().replace(/^\d+\.\s+/, '')) + '</li>');
                    i++;
                }
                html += '<ol class="dblog-list">' + li.join('') + '</ol>';
                continue;
            }
            const pl = [];
            while (i < lines.length) {
                const l = lines[i].trim();
                if (!l || /^(?:#{1,4}\s+|>\s?|[\*\-]\s+|\d+\.\s+)/.test(l) || ((l.match(/\|/g) || []).length >= 2 && i + 1 < lines.length && isSep(lines[i + 1]))) break;
                pl.push(lines[i]);
                i++;
            }
            if (pl.length) html += '<p class="dblog-paragraph"' + stAttr + '>' + formatInlinePreview(pl.join('\n')) + '</p>';
        }
        return html;
    }

    window.fillSizeTablePreset = function (idx) {
        if (!blocks[idx]) return;
        blocks[idx].data = {
            caption: 'Guia de Medidas Reais (em cm)',
            headers: 'Tamanho | Cintura | Quadril | Comprimento',
            rows: 'P | 64–72 cm | 88–96 cm | 98–100 cm\nM | 72–80 cm | 96–104 cm | 100–102 cm\nG | 80–88 cm | 104–112 cm | 102–104 cm\nGG | 88–96 cm | 112–120 cm | 104–106 cm'
        };
        renderBlocks();
    };

    window.addBlogBlock = function (type) {
        let initialData = {};
        if (type === 'faq') {
            initialData = { items: [{ q: '', a: '' }] };
        } else if (type === 'image_carousel') {
            initialData = { title: 'Galeria de Fotos (Deslize para ver)', items: '' };
        } else if (type === 'divider') {
            initialData = { variant: 'gold' };
        } else if (type === 'affiliate_offer') {
            initialData = {
                title: '',
                affiliate_url: '',
                partner_name: 'AliExpress',
                image_url: '',
                badge: 'Link Parceiro • Afiliado',
                price_label: '',
                cta_label: 'Ver Oferta no AliExpress ↗',
                disclosure: 'Link de afiliado: podemos receber uma pequena comissão sem nenhum custo extra para você.'
            };
        } else if (type === 'review_verdict') {
            initialData = {
                title: 'Veredito Final',
                score: '8.8',
                badge: 'Vale muito a pena',
                summary: '',
                criteria: 'Custo-Benefício | 9.5\nDesempenho | 8.5\nAcabamento | 8.5'
            };
        } else if (type === 'comparison_grid') {
            initialData = {
                title: 'Qual escolher? Comparativo Rápido',
                items: [
                    { name: 'Opção 1', badge: '🏆 Melhor Geral', image_url: '', price_label: '', highlights: 'Destaque 1\nDestaque 2', cta_label: 'Ver Oferta', cta_url: '' },
                    { name: 'Opção 2', badge: '💰 Mais Barato', image_url: '', price_label: '', highlights: 'Destaque 1\nDestaque 2', cta_label: 'Ver Oferta', cta_url: '' }
                ]
            };
        } else if (type === 'coupon_box') {
            initialData = {
                code: '',
                title: 'Cupom de Desconto',
                description: '',
                expires_label: 'Por tempo limitado',
                cta_label: 'Usar Cupom',
                cta_url: ''
            };
        } else if (type === 'callout') {
            initialData = { variant: 'tip', title: '', text: '' };
        } else if (type === 'steps') {
            initialData = { title: 'Passo a Passo', items: 'Passo 1 | Descreva a primeira etapa.\nPasso 2 | Descreva a segunda etapa.' };
        } else if (type === 'toc') {
            initialData = { title: 'Neste artigo', max_level: 3 };
        } else if (type === 'table') {
            initialData = {
                caption: 'Guia de Medidas Reais (em cm)',
                headers: 'Tamanho | Cintura | Quadril | Comprimento',
                rows: 'P | 64–72 cm | 88–96 cm | 98–100 cm\nM | 72–80 cm | 96–104 cm | 100–102 cm\nG | 80–88 cm | 104–112 cm | 102–104 cm\nGG | 88–96 cm | 112–120 cm | 104–106 cm'
            };
        }
        const insertIdx = (selectedIndex !== null && selectedIndex >= 0 && selectedIndex < blocks.length)
            ? (selectedIndex + 1)
            : blocks.length;
        blocks.splice(insertIdx, 0, { type: type, data: initialData, position: insertIdx });
        selectedIndex = insertIdx;
        renderBlocks();
        syncSelectionUi();
        const container = document.getElementById('dblogBlocksContainer');
        if (container && container.children[insertIdx]) {
            const el = container.children[insertIdx];
            el.classList.add('dblog-block-cloned');
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            const firstInput = el.querySelector('input, textarea, select');
            if (firstInput) firstInput.focus({ preventScroll: true });
            setTimeout(function () { el.classList.remove('dblog-block-cloned'); }, 700);
        }
    };
    window.updBlock = function (i, k, v) { if (!blocks[i].data) blocks[i].data = {}; blocks[i].data[k] = v; syncJson(); };
    window.updAffiliatePartner = function (i, val) {
        const d = blocks[i].data || (blocks[i].data = {});
        if (val === '__other__') {
            d.partner_name = '';
        } else {
            d.partner_name = val;
            if (!d.badge || /^Link Parceiro|^Parceiro/i.test(String(d.badge).trim())) {
                d.badge = 'Parceiro • ' + val;
            }
            if (!d.cta_label || /^Ver Oferta /i.test(String(d.cta_label).trim())) {
                const prep = ['Shopee', 'Amazon Brasil', 'Shein', 'Magalu', 'Hotmart', 'Eduzz', 'Monetizze', 'Kiwify'].includes(val) ? 'na ' : 'no ';
                d.cta_label = 'Ver Oferta ' + prep + val + ' ↗';
            }
        }
        renderBlocks();
    };
    window.updStyle = function (i, k, v) {
        if (!blocks[i].data.style || typeof blocks[i].data.style !== 'object') blocks[i].data.style = {};
        if (v === '') {
            delete blocks[i].data.style[k];
        } else {
            blocks[i].data.style[k] = v;
        }
        renderBlocks();
    };
    window.wrapSel = function (i, before, after) {
        const ta = document.getElementById('dblogTxt_' + i);
        if (!ta) return;
        const s = ta.selectionStart || 0, e = ta.selectionEnd || 0;
        const val = ta.value || '';
        const selected = val.substring(s, e) || 'texto';
        ta.value = val.substring(0, s) + before + selected + after + val.substring(e);
        blocks[i].data.text = ta.value;
        syncJson();
        ta.focus();
    };
    window.wrapLink = async function (i) {
        const url = await DomainBlogDialog.prompt('Cole a URL do link (https://... ou /produto/...):', 'https://', {
            title: 'Inserir Link no Texto',
            confirmText: 'Inserir Link',
            placeholder: 'https://rachidd.com/produto/...'
        });
        if (!url || !url.trim()) return;
        window.wrapSel(i, '[', '](' + url.trim() + ')');
    };
    window.updFaq = function (i, qi, k, v) {
        if (!Array.isArray(blocks[i].data.items)) blocks[i].data.items = [];
        if (!blocks[i].data.items[qi]) blocks[i].data.items[qi] = { q: '', a: '' };
        blocks[i].data.items[qi][k] = v;
        syncJson();
    };
    window.addFaqItem = function (i) {
        if (!Array.isArray(blocks[i].data.items)) blocks[i].data.items = [];
        blocks[i].data.items.push({ q: '', a: '' });
        renderBlocks();
    };
    window.removeFaqItem = function (i, qi) {
        if (!Array.isArray(blocks[i].data.items) || blocks[i].data.items.length <= 1) return;
        blocks[i].data.items.splice(qi, 1);
        renderBlocks();
    };
    window.updCompareItem = function (i, ci, k, v) {
        if (!Array.isArray(blocks[i].data.items)) blocks[i].data.items = [];
        if (!blocks[i].data.items[ci]) blocks[i].data.items[ci] = { name: '', badge: '', image_url: '', price_label: '', highlights: '', cta_label: 'Ver Oferta', cta_url: '' };
        blocks[i].data.items[ci][k] = v;
        syncJson();
    };
    window.addCompareItem = function (i) {
        if (!Array.isArray(blocks[i].data.items)) blocks[i].data.items = [];
        if (blocks[i].data.items.length >= 4) return;
        blocks[i].data.items.push({ name: '', badge: '', image_url: '', price_label: '', highlights: '', cta_label: 'Ver Oferta', cta_url: '' });
        renderBlocks();
    };
    window.removeCompareItem = function (i, ci) {
        if (!Array.isArray(blocks[i].data.items) || blocks[i].data.items.length <= 1) return;
        blocks[i].data.items.splice(ci, 1);
        renderBlocks();
    };
    window.moveBlock = function (i, dir) {
        const t = i + dir;
        if (t < 0 || t >= blocks.length) return;
        const container = document.getElementById('dblogBlocksContainer');
        const oldMovedRect = (container && container.children[i]) ? container.children[i].getBoundingClientRect() : null;
        const oldSwapRect = (container && container.children[t]) ? container.children[t].getBoundingClientRect() : null;

        const tmp = blocks[i]; blocks[i] = blocks[t]; blocks[t] = tmp;
        selectedIndex = t;
        renderBlocks();
        syncSelectionUi();

        if (!container || !oldMovedRect || !oldSwapRect) return;
        const elMoved = container.children[t];
        const elSwapped = container.children[i];
        if (!elMoved || !elSwapped) return;

        const dyMoved = oldMovedRect.top - elMoved.getBoundingClientRect().top;
        const dySwapped = oldSwapRect.top - elSwapped.getBoundingClientRect().top;

        // Fase 1 (Desencaixe): inicia na posição antiga levemente elevado (scale 1.03 + halo dourado)
        elMoved.classList.add('dblog-block-moved');
        elMoved.style.transition = 'none';
        elMoved.style.transform = 'translateY(' + dyMoved + 'px) scale(1.03)';
        elSwapped.style.transition = 'none';
        elSwapped.style.transform = 'translateY(' + dySwapped + 'px)';

        // Força reflow e dispara Fase 2 (Deslize + Encaixe suave na nova posição)
        void elMoved.offsetHeight;
        requestAnimationFrame(function () {
            elMoved.style.transition = 'transform 360ms cubic-bezier(0.22, 1, 0.36, 1), border-color 280ms ease, box-shadow 280ms ease';
            elMoved.style.transform = 'translateY(0) scale(1)';
            elSwapped.style.transition = 'transform 360ms cubic-bezier(0.22, 1, 0.36, 1)';
            elSwapped.style.transform = 'translateY(0)';
            elMoved.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

            setTimeout(function () {
                elMoved.style.transition = '';
                elMoved.style.transform = '';
                elSwapped.style.transition = '';
                elSwapped.style.transform = '';
            }, 380);
            setTimeout(function () {
                elMoved.classList.remove('dblog-block-moved');
            }, 820);
        });
    };
    window.duplicateBlock = function (i) {
        if (!blocks[i]) return;
        const clone = JSON.parse(JSON.stringify(blocks[i]));
        blocks.splice(i + 1, 0, clone);
        selectedIndex = i + 1;
        renderBlocks();
        syncSelectionUi();
        const container = document.getElementById('dblogBlocksContainer');
        if (container && container.children[i + 1]) {
            const el = container.children[i + 1];
            el.classList.add('dblog-block-cloned');
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            setTimeout(function () { el.classList.remove('dblog-block-cloned'); }, 900);
        }
    };
    window.removeBlock = function (i) {
        blocks.splice(i, 1);
        if (selectedIndex === i) {
            selectedIndex = blocks.length ? Math.min(i, blocks.length - 1) : null;
        } else if (selectedIndex !== null && selectedIndex > i) {
            selectedIndex--;
        }
        renderBlocks();
        syncSelectionUi();
    };

    function showAiFeedback(msg, ok, silentToast) {
        if (!silentToast) {
            const t = ok ? 'success' : 'error';
            if (window.DS && window.DS.ui && window.DS.ui.toast) {
                if (typeof window.DS.ui.toast.show === 'function') {
                    window.DS.ui.toast.show(msg, t);
                } else if (typeof window.DS.ui.toast === 'function') {
                    window.DS.ui.toast(msg, t);
                }
            } else if (typeof window.showToastFeedback === 'function') {
                window.showToastFeedback(msg, t);
            }
        }
        const fb = document.getElementById('dblogAiFeedback');
        if (!fb) return;
        fb.style.display = 'block';
        fb.style.background = ok ? 'rgba(16,185,129,0.14)' : 'rgba(239,68,68,0.14)';
        fb.style.border = ok ? '1px solid rgba(16,185,129,0.45)' : '1px solid rgba(239,68,68,0.45)';
        fb.style.color = ok ? '#6ee7b7' : '#fca5a5';
        fb.textContent = msg;
    }

    <?php $dblogJsFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT; ?>
    function applyDraftToEditor(d) {
        const form = document.getElementById('dblogEditorForm');
        if (form) {
            const setVal = function (name, val) {
                const el = form.querySelector('[name="' + name + '"]');
                if (el && val !== undefined && val !== null) el.value = val;
            };
            if (d.title) setVal('title', d.title);
            if (d.slug) setVal('slug', d.slug);
            if (d.excerpt !== undefined) setVal('excerpt', d.excerpt || '');
            if (d.cover_image_url) setVal('cover_image_url', d.cover_image_url);
            if (Array.isArray(d.tags) && d.tags.length) setVal('tags', d.tags.join(', '));
            const catSel = form.querySelector('select[name="category"]');
            if (catSel && d.category) {
                let matched = false;
                Array.from(catSel.options).forEach(function (opt) {
                    if (opt.value.toLowerCase() === String(d.category).toLowerCase()) {
                        catSel.value = opt.value;
                        matched = true;
                    }
                });
                if (!matched) {
                    const opt = document.createElement('option');
                    opt.value = d.category;
                    opt.textContent = d.category;
                    opt.selected = true;
                    catSel.appendChild(opt);
                }
            }
        }
        if (Array.isArray(d.blocks)) {
            blocks = d.blocks;
            selectedIndex = blocks.length ? 0 : null;
            renderBlocks();
            syncSelectionUi();
            const previewWrap = document.getElementById('dblogWebPreview');
            if (previewWrap && previewWrap.style.display !== 'none' && typeof renderWebPreview === 'function') {
                renderWebPreview();
            }
        }
    }

    async function parseJsonSafe(resp) {
        const ct = (resp.headers.get('content-type') || '').toLowerCase();
        if (!ct.includes('application/json')) {
            throw new Error('Sessão expirada ou resposta inesperada do servidor (HTTP ' + resp.status + '). Recarregue a página.');
        }
        return await resp.json();
    }

    window.dblogToggleBlueprintBox = function () {
        const box = document.getElementById('dblogBlueprintBox');
        if (!box) return;
        const willOpen = (box.style.display === 'none' || box.style.display === '');
        box.style.display = willOpen ? 'block' : 'none';
        if (willOpen) {
            const ta = document.getElementById('dblogBlueprintInput');
            if (ta) ta.focus();
        }
    };

    const extraCarouselImages = [];

    function renderExtraCarouselImages() {
        const list = document.getElementById('dblogExtraImagesList');
        const counter = document.getElementById('dblogExtraImagesCount');
        if (counter) counter.textContent = String(extraCarouselImages.length);
        if (!list) return;
        if (extraCarouselImages.length === 0) {
            list.innerHTML = '<div style="font-size:11px;color:#94a3b8;">Nenhuma imagem extra adicionada ainda. A Imagem de Capa e a Categoria do formulário abaixo já são enviadas automaticamente no Prompt Kit.</div>';
            return;
        }
        list.innerHTML = extraCarouselImages.map((u, idx) =>
            '<div style="display:flex;align-items:center;gap:8px;background:rgba(15,23,42,0.85);border:1px solid rgba(255,255,255,0.12);border-radius:6px;padding:5px 8px;">'
            + '<img src="' + esc(u) + '" alt="" style="width:32px;height:32px;object-fit:cover;border-radius:4px;background:#0c1117;flex-shrink:0;" onerror="this.style.display=\'none\'">'
            + '<span style="flex:1;font-size:11.5px;color:#e2e8f0;word-break:break-all;">' + esc(u) + '</span>'
            + '<button type="button" onclick="dblogRemoveExtraImage(' + idx + ')" title="Remover" style="background:rgba(239,68,68,0.2);border:1px solid rgba(239,68,68,0.4);color:#fca5a5;border-radius:5px;padding:2px 7px;font-size:11px;cursor:pointer;">✕</button>'
            + '</div>'
        ).join('');
    }

    window.dblogToggleExtraImagesBox = function () {
        const box = document.getElementById('dblogExtraImagesBox');
        if (!box) return;
        const willOpen = (box.style.display === 'none' || box.style.display === '');
        box.style.display = willOpen ? 'block' : 'none';
        if (willOpen) {
            renderExtraCarouselImages();
            const inp = document.getElementById('dblogExtraImageInput');
            if (inp) inp.focus();
        }
    };

    window.dblogAddExtraImage = function () {
        const inp = document.getElementById('dblogExtraImageInput');
        if (!inp) return;
        const raw = inp.value.trim();
        if (!raw) return;
        const parts = raw.split(/[\r\n,]+/).map(s => s.trim()).filter(Boolean);
        let added = 0;
        parts.forEach(function (u) {
            if ((u.startsWith('http://') || u.startsWith('https://') || u.startsWith('/')) && !extraCarouselImages.includes(u) && extraCarouselImages.length < 20) {
                extraCarouselImages.push(u);
                added++;
            }
        });
        inp.value = '';
        renderExtraCarouselImages();
        if (added > 0 && window.DS && window.DS.ui && window.DS.ui.toast && typeof window.DS.ui.toast.show === 'function') {
            window.DS.ui.toast.show('🖼️ ' + added + ' foto(s) adicionada(s) ao Carrossel do Prompt Kit!', 'success');
        }
    };

    window.dblogRemoveExtraImage = function (idx) {
        if (idx >= 0 && idx < extraCarouselImages.length) {
            extraCarouselImages.splice(idx, 1);
            renderExtraCarouselImages();
        }
    };

    window.dblogCopyPromptKit = async function () {
        const urlEl = document.getElementById('dblogAiProductUrl');
        const focusEl = document.getElementById('dblogAiFocusPrompt');
        const catEl = document.querySelector('#dblogEditorForm select[name="category"]');
        const coverEl = document.querySelector('#dblogEditorForm input[name="cover_image_url"]');
        const btn = document.getElementById('dblogPromptKitBtn');
        if (btn) { btn.disabled = true; btn.textContent = '⏳ Montando Prompt...'; }

        const fd = new FormData();
        fd.append('csrf_token', <?= json_encode($csrfToken, $dblogJsFlags) ?>);
        fd.append('product_url', urlEl ? urlEl.value.trim() : '');
        fd.append('focus_prompt', focusEl ? focusEl.value.trim() : '');
        fd.append('selected_category', catEl ? catEl.value.trim() : '');
        fd.append('cover_image_url', coverEl ? coverEl.value.trim() : '');
        fd.append('extra_images', JSON.stringify(extraCarouselImages));

        try {
            const resp = await fetch(<?= json_encode($baseUrl . '/admin/blog/prompt-kit', $dblogJsFlags) ?>, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            });
            const data = await parseJsonSafe(resp);
            if (!data.success || !data.prompt) {
                showAiFeedback(data.message || 'Não foi possível montar o Prompt Kit.', false);
                return;
            }
            let copied = false;
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                try {
                    await navigator.clipboard.writeText(data.prompt);
                    copied = true;
                } catch (e) {
                    copied = false;
                }
            }
            if (!copied) {
                const tmp = document.createElement('textarea');
                tmp.value = data.prompt;
                tmp.style.position = 'fixed';
                tmp.style.opacity = '0';
                document.body.appendChild(tmp);
                tmp.select();
                try { copied = document.execCommand('copy'); } catch (e) {}
                document.body.removeChild(tmp);
            }
            if (copied) {
                showAiFeedback(data.message || '📋 Prompt Kit copiado! Cole na sua IA preferida.', true);
            } else {
                const box = document.getElementById('dblogBlueprintBox');
                const ta = document.getElementById('dblogBlueprintInput');
                if (box && ta) {
                    box.style.display = 'block';
                    ta.value = data.prompt;
                    ta.focus();
                    ta.select();
                }
                showAiFeedback('⚠️ Seu navegador bloqueou a cópia automática. O Prompt Kit foi aberto na caixa abaixo já selecionado — pressione Ctrl+C.', false);
            }
        } catch (err) {
            showAiFeedback((err && err.message) ? err.message : 'Erro de conexão ao gerar o Prompt Kit.', false);
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = '📋 Copiar Prompt Kit (Zero API)'; }
        }
    };

    window.dblogImportBlueprintJson = async function () {
        const ta = document.getElementById('dblogBlueprintInput');
        const urlEl = document.getElementById('dblogAiProductUrl');
        const btn = document.getElementById('dblogImportBlueprintBtn');
        const raw = ta ? ta.value.trim() : '';
        if (!raw) {
            showAiFeedback('Cole o JSON retornado pela IA na caixa de texto antes de importar.', false);
            return;
        }
        if (blocks.length > 0 && !(await DomainBlogDialog.confirm('Substituir os blocos atuais no editor pelo Blueprint colado? (Nada será salvo no banco até você clicar em Salvar.)', { title: 'Substituir Blocos', confirmText: 'Substituir', danger: true }))) {
            return;
        }
        if (btn) { btn.disabled = true; btn.textContent = '⏳ Validando blocos...'; }

        const fd = new FormData();
        fd.append('csrf_token', <?= json_encode($csrfToken, $dblogJsFlags) ?>);
        fd.append('raw_blueprint', raw);
        fd.append('product_url', urlEl ? urlEl.value.trim() : '');

        try {
            const resp = await fetch(<?= json_encode($baseUrl . '/admin/blog/import-blueprint', $dblogJsFlags) ?>, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            });
            const data = await parseJsonSafe(resp);
            if (!data.success || !data.draft) {
                showAiFeedback(data.message || 'Blueprint JSON inválido.', false);
                return;
            }
            applyDraftToEditor(data.draft);
            const box = document.getElementById('dblogBlueprintBox');
            if (box) box.style.display = 'none';
            if (ta) ta.value = '';
            showAiFeedback(data.message || '🧩 Blueprint montado no editor!', true);
        } catch (err) {
            showAiFeedback((err && err.message) ? err.message : 'Erro de conexão ao validar o Blueprint JSON.', false);
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = '🧩 Montar Blocos no Editor'; }
        }
    };

    window.dblogGenerateFromProductLink = async function () {
        const urlEl = document.getElementById('dblogAiProductUrl');
        const focusEl = document.getElementById('dblogAiFocusPrompt');
        const btn = document.getElementById('dblogAiGenerateBtn');
        const prodUrl = urlEl ? urlEl.value.trim() : '';
        if (!prodUrl) {
            showAiFeedback('Cole o link completo do produto da sua loja antes de gerar.', false);
            return;
        }
        if (blocks.length > 0 && !(await DomainBlogDialog.confirm('Substituir os blocos atuais no editor pelo novo rascunho gerado? (Nada será salvo no banco até você clicar em Salvar.)', { title: 'Substituir Blocos', confirmText: 'Substituir', danger: true }))) {
            return;
        }
        if (btn) { btn.disabled = true; btn.textContent = '⏳ Gerando artigo...'; }
        showAiFeedback('Lendo informações do produto e montando os blocos na régua do DomainBlog...', true, true);

        const fd = new FormData();
        fd.append('csrf_token', <?= json_encode($csrfToken, $dblogJsFlags) ?>);
        fd.append('product_url', prodUrl);
        fd.append('focus_prompt', focusEl ? focusEl.value.trim() : '');

        try {
            const resp = await fetch(<?= json_encode($baseUrl . '/admin/blog/ai-generate', $dblogJsFlags) ?>, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            });
            const data = await parseJsonSafe(resp);
            if (!data.success || !data.draft) {
                showAiFeedback(data.message || 'Não foi possível gerar o rascunho.', false);
                return;
            }
            applyDraftToEditor(data.draft);
            const isFallback = (data.engine === 'structured_fallback');
            showAiFeedback(
                data.message || '✨ Rascunho carregado no editor! Edite livremente e salve quando aprovar.',
                !isFallback
            );
        } catch (err) {
            showAiFeedback((err && err.message) ? err.message : 'Erro de conexão ao gerar rascunho. Tente novamente.', false);
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = '✨ Gerar Rascunho'; }
        }
    };

    const editorForm = document.getElementById('dblogEditorForm');
    if (editorForm) {
        editorForm.addEventListener('submit', syncJson);
    }

    renderBlocks();
})();
</script>
<?php require __DIR__ . '/_modal_dialog.php'; ?>
