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
?>
<style>
    .dblog-editor-shell { display: grid; grid-template-columns: 240px minmax(0, 1fr); gap: 18px; align-items: start; }
    .dblog-toolbox { position: sticky; top: 18px; background: #141a22; border: 1px solid rgba(255,255,255,0.12); border-radius: 10px; padding: 14px; display: grid; gap: 8px; }
    .dblog-tool-btn { width: 100%; text-align: left; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.14); color: #f8fafc; padding: 8px 10px; border-radius: 7px; font-size: 12.5px; font-weight: 600; cursor: pointer; transition: background 0.15s, border-color 0.15s; }
    .dblog-tool-btn:hover { background: rgba(255,255,255,0.13); border-color: rgba(255,255,255,0.28); }
    .dblog-stylebar { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.09); border-radius: 7px; padding: 6px 8px; margin-bottom: 8px; font-size: 11.5px; color: #cbd5e1; }
    .dblog-stylebar select, .dblog-stylebar button { background: #0c1117; border: 1px solid rgba(255,255,255,0.16); color: #f8fafc; border-radius: 5px; padding: 3px 7px; font-size: 11.5px; cursor: pointer; }
    .dblog-stylebar button.active { background: #f59e0b; color: #0f172a; border-color: #f59e0b; font-weight: 800; }
    .dblog-color-chip { display: inline-flex; align-items: center; gap: 4px; background: #0c1117; border: 1px solid rgba(255,255,255,0.16); border-radius: 5px; padding: 2px 5px; }
    .dblog-color-chip input[type="color"] { width: 20px; height: 20px; border: none; background: transparent; padding: 0; cursor: pointer; }
    @media (max-width: 860px) {
        .dblog-editor-shell { grid-template-columns: 1fr; }
        .dblog-toolbox { position: sticky; top: 8px; z-index: 20; display: flex; flex-wrap: wrap; gap: 6px; padding: 10px; }
        .dblog-toolbox .dblog-toolbox-head { width: 100%; margin-bottom: 2px; }
        .dblog-tool-btn { width: auto; padding: 6px 9px; font-size: 11.5px; }
    }
</style>
<div style="max-width: 1220px; margin: 0 auto; padding: 24px 18px; color: #f8fafc; font-family: system-ui, -apple-system, sans-serif;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
        <h1 style="margin: 0; font-size: 22px; font-weight: 800;">🧱 Editor de Blocos — DomainBlog</h1>
        <a href="<?= $esc($baseUrl) ?>/admin/blog" style="color: #94a3b8; text-decoration: none; font-size: 13px;">← Voltar à lista</a>
    </div>

    <?php if (!empty($flashSuccess)): ?>
        <div style="background: rgba(16,185,129,0.14); border: 1px solid rgba(16,185,129,0.45); color: #6ee7b7; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;"><?= $esc($flashSuccess) ?></div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div style="background: rgba(239,68,68,0.14); border: 1px solid rgba(239,68,68,0.45); color: #fca5a5; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;"><?= $esc($flashError) ?></div>
    <?php endif; ?>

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

            <div>
                <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Tags (separadas por vírgula)</label>
                <input type="text" name="tags" value="<?= $esc(implode(', ', $post->tags)) ?>" placeholder="meias, moda, review, oferta" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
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
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('heading')">H2 Subtítulo</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('paragraph')">¶ Parágrafo</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('image')">🖼️ Imagem</button>
                <button type="button" class="dblog-tool-btn" onclick="addBlogBlock('product_offer')" style="background: rgba(16,185,129,0.18); border-color: rgba(16,185,129,0.45); color: #6ee7b7;">🛍️ Card de Oferta (UTM)</button>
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
                <div id="dblogBlocksContainer" style="display: grid; gap: 12px;"></div>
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

    function esc(v) {
        return String(v || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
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
            ? `<span style="opacity:0.4;">|</span>
               <button type="button" title="Negrito (**texto**)" onclick="wrapSel(${i},'**','**')"><b>B</b></button>
               <button type="button" title="Itálico (*texto*)" onclick="wrapSel(${i},'*','*')"><i>I</i></button>
               <button type="button" title="Marca-texto (==texto==)" onclick="wrapSel(${i},'==','==')">🖍️</button>
               <button type="button" title="Link ([texto](https://...))" onclick="wrapLink(${i})">🔗</button>`
            : '';
        const sizeSelect = b.type === 'paragraph'
            ? `<select title="Tamanho" onchange="updStyle(${i},'font_size',this.value)">
                <option value="" ${sz===''?'selected':''}>Tam.</option>
                <option value="sm" ${sz==='sm'?'selected':''}>P (14px)</option>
                <option value="md" ${sz==='md'?'selected':''}>M (16px)</option>
                <option value="lg" ${sz==='lg'?'selected':''}>G (19px)</option>
                <option value="xl" ${sz==='xl'?'selected':''}>GG (22px)</option>
               </select>`
            : '';
        return `<div class="dblog-stylebar">
            <span class="dblog-color-chip" title="Cor do Texto">🎨
                <input type="color" value="${esc(tc || '#0f172a')}" onchange="updStyle(${i},'text_color',this.value)">
                ${tc ? `<button type="button" style="border:none;padding:0 3px;" title="Limpar cor" onclick="updStyle(${i},'text_color','')">×</button>` : ''}
            </span>
            <span class="dblog-color-chip" title="Cor de Fundo">🖍️
                <input type="color" value="${esc(bc || '#fef3c7')}" onchange="updStyle(${i},'bg_color',this.value)">
                ${bc ? `<button type="button" style="border:none;padding:0 3px;" title="Limpar fundo" onclick="updStyle(${i},'bg_color','')">×</button>` : ''}
            </span>
            <select title="Peso / Negrito" onchange="updStyle(${i},'font_weight',this.value)">
                <option value="" ${fw===''?'selected':''}>Peso</option>
                <option value="400" ${fw==='400'?'selected':''}>400 Normal</option>
                <option value="600" ${fw==='600'?'selected':''}>600 Semi</option>
                <option value="700" ${fw==='700'?'selected':''}>700 Negrito</option>
                <option value="800" ${fw==='800'?'selected':''}>800 Extra</option>
                <option value="900" ${fw==='900'?'selected':''}>900 Pesado</option>
            </select>
            <button type="button" class="${fs==='italic'?'active':''}" title="Itálico no bloco" onclick="updStyle(${i},'font_style','${fs==='italic'?'':'italic'}')"><i>I</i></button>
            <button type="button" class="${al==='left'?'active':''}" title="Alinhar à esquerda" onclick="updStyle(${i},'text_align','left')">⬅</button>
            <button type="button" class="${al==='center'?'active':''}" title="Centralizar" onclick="updStyle(${i},'text_align','center')">⬌</button>
            <button type="button" class="${al==='right'?'active':''}" title="Alinhar à direita" onclick="updStyle(${i},'text_align','right')">➡</button>
            <button type="button" class="${al==='justify'?'active':''}" title="Justificar" onclick="updStyle(${i},'text_align','justify')">☰</button>
            ${sizeSelect}
            ${inlineTools}
        </div>`;
    }

    function buildPreviewStyle(b) {
        const st = (b.data && typeof b.data.style === 'object' && b.data.style) ? b.data.style : {};
        const hexRe = /^#[0-9a-f]{6}$/i;
        const okWeights = ['400', '500', '600', '700', '800', '900'];
        const okAligns = ['left', 'center', 'right', 'justify'];
        let css = '';
        if (typeof st.text_color === 'string' && hexRe.test(st.text_color)) css += 'color:' + st.text_color + ';';
        if (typeof st.bg_color === 'string' && hexRe.test(st.bg_color)) css += 'background:' + st.bg_color + ';';
        if (typeof st.font_weight === 'string' && okWeights.includes(st.font_weight)) css += 'font-weight:' + st.font_weight + ';';
        if (st.font_style === 'italic' || st.font_style === 'normal') css += 'font-style:' + st.font_style + ';';
        if (typeof st.text_align === 'string' && okAligns.includes(st.text_align)) css += 'text-align:' + st.text_align + ';';
        return css;
    }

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
            } else if (b.type === 'product_offer') {
                fields = `<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                    <input type="text" placeholder="Nome do Produto" value="${esc(d.title)}" oninput="updBlock(${i},'title',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">
                    <input type="text" placeholder="URL na loja (https://sua-loja.com/produto/...)" value="${esc(d.product_url)}" oninput="updBlock(${i},'product_url',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">
                    <input type="text" placeholder="URL da Foto" value="${esc(d.image_url)}" oninput="updBlock(${i},'image_url',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">
                    <input type="text" placeholder="Selo (ex: Oferta Recomendada)" value="${esc(d.badge)}" oninput="updBlock(${i},'badge',this.value)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">
                    <input type="number" step="0.01" placeholder="Preço De (R$ riscado - opcional)" value="${esc(d.was_price_brl)}" oninput="updBlock(${i},'was_price_brl',parseFloat(this.value)||0)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">
                    <input type="number" step="0.01" placeholder="Preço Por (R$)" value="${esc(d.price_brl)}" oninput="updBlock(${i},'price_brl',parseFloat(this.value)||0)" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">
                    <input type="text" placeholder="Texto do Botão (ex: Comprar na Loja Oficial →)" value="${esc(d.cta_label)}" oninput="updBlock(${i},'cta_label',this.value)" style="grid-column:span 2;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">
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
            } else if (b.type === 'faq') {
                const items = (Array.isArray(d.items) && d.items.length) ? d.items : [{q:'',a:''}];
                fields = items.map((it, qi) => `<div style="margin-bottom:8px;padding:8px;background:rgba(255,255,255,0.03);border-radius:6px;">
                    <div style="display:flex;gap:6px;margin-bottom:5px;">
                        <input type="text" placeholder="Pergunta #${qi+1}..." value="${esc(it.q)}" oninput="updFaq(${i},${qi},'q',this.value)" style="flex:1;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;">
                        ${items.length > 1 ? `<button type="button" onclick="removeFaqItem(${i},${qi})" style="background:rgba(239,68,68,0.2);border:none;color:#fca5a5;padding:0 9px;border-radius:6px;cursor:pointer;" title="Remover pergunta">✕</button>` : ''}
                    </div>
                    <textarea rows="2" placeholder="Resposta #${qi+1}..." oninput="updFaq(${i},${qi},'a',this.value)" style="width:100%;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;">${esc(it.a)}</textarea>
                </div>`).join('') + `<button type="button" onclick="addFaqItem(${i})" style="background:rgba(56,189,248,0.14);border:1px solid rgba(56,189,248,0.4);color:#7dd3fc;padding:5px 10px;border-radius:5px;font-size:11.5px;cursor:pointer;">+ Adicionar Pergunta</button>`;
            }
            return `<div style="background:#0f141c;border:1px solid rgba(255,255,255,0.12);border-radius:8px;padding:12px;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                    <span style="font-size:11.5px;font-weight:800;color:#94a3b8;text-transform:uppercase;">#${i+1} • ${esc(b.type)}</span>
                    <div style="display:flex;gap:6px;">
                        <button type="button" onclick="moveBlock(${i},-1)" style="background:rgba(255,255,255,0.08);border:none;color:#cbd5e1;padding:3px 7px;border-radius:4px;cursor:pointer;">↑</button>
                        <button type="button" onclick="moveBlock(${i},1)" style="background:rgba(255,255,255,0.08);border:none;color:#cbd5e1;padding:3px 7px;border-radius:4px;cursor:pointer;">↓</button>
                        <button type="button" onclick="removeBlock(${i})" style="background:rgba(239,68,68,0.2);border:none;color:#fca5a5;padding:3px 7px;border-radius:4px;cursor:pointer;">✕</button>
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

    window.addBlogBlock = function (type) {
        blocks.push({ type: type, data: type === 'faq' ? { items: [{ q: '', a: '' }] } : {}, position: blocks.length });
        renderBlocks();
        const container = document.getElementById('dblogBlocksContainer');
        if (container && container.lastElementChild) {
            container.lastElementChild.scrollIntoView({ behavior: 'smooth', block: 'center' });
            const firstInput = container.lastElementChild.querySelector('input, textarea');
            if (firstInput) firstInput.focus({ preventScroll: true });
        }
    };
    window.updBlock = function (i, k, v) { blocks[i].data[k] = v; syncJson(); };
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
    window.wrapLink = function (i) {
        const url = window.prompt('Cole a URL do link (https://... ou /produto/...):', 'https://');
        if (!url) return;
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
    window.moveBlock = function (i, dir) {
        const t = i + dir;
        if (t < 0 || t >= blocks.length) return;
        const tmp = blocks[i]; blocks[i] = blocks[t]; blocks[t] = tmp;
        renderBlocks();
    };
    window.removeBlock = function (i) { blocks.splice(i, 1); renderBlocks(); };

    const editorForm = document.getElementById('dblogEditorForm');
    if (editorForm) {
        editorForm.addEventListener('submit', syncJson);
    }

    renderBlocks();
})();
</script>
