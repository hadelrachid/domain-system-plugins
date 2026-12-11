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
<div style="max-width: 1080px; margin: 0 auto; padding: 24px 18px; color: #f8fafc; font-family: system-ui, -apple-system, sans-serif;">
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

        <!-- Barra de Inserção de Blocos -->
        <section style="background: #141a22; border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 18px;">
            <div style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 14px;">
                <strong style="font-size: 13px; color: #fbbf24; margin-right: 6px;">+ Adicionar Bloco:</strong>
                <button type="button" onclick="addBlogBlock('heading')" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 6px 10px; border-radius: 6px; font-size: 12px; cursor: pointer;">H2 Subtítulo</button>
                <button type="button" onclick="addBlogBlock('paragraph')" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 6px 10px; border-radius: 6px; font-size: 12px; cursor: pointer;">¶ Parágrafo</button>
                <button type="button" onclick="addBlogBlock('image')" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 6px 10px; border-radius: 6px; font-size: 12px; cursor: pointer;">🖼️ Imagem</button>
                <button type="button" onclick="addBlogBlock('product_offer')" style="background: rgba(16,185,129,0.2); border: 1px solid rgba(16,185,129,0.5); color: #6ee7b7; padding: 6px 10px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">🛍️ Card de Oferta (UTM)</button>
                <button type="button" onclick="addBlogBlock('pros_cons')" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 6px 10px; border-radius: 6px; font-size: 12px; cursor: pointer;">⚖️ Prós &amp; Contras</button>
                <button type="button" onclick="addBlogBlock('faq')" style="background: rgba(56,189,248,0.16); border: 1px solid rgba(56,189,248,0.45); color: #7dd3fc; padding: 6px 10px; border-radius: 6px; font-size: 12px; cursor: pointer;">❓ FAQ (Schema.org)</button>
                <button type="button" onclick="addBlogBlock('cta_banner')" style="background: rgba(245,158,11,0.2); border: 1px solid rgba(245,158,11,0.5); color: #fcd34d; padding: 6px 10px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">⚡ Banner CTA</button>
            </div>

            <div id="dblogBlocksContainer" style="display: grid; gap: 12px;"></div>
        </section>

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

    function renderBlocks() {
        const container = document.getElementById('dblogBlocksContainer');
        if (!blocks.length) {
            container.innerHTML = '<div style="padding: 24px; text-align: center; color: #64748b; border: 1px dashed rgba(255,255,255,0.15); border-radius: 8px;">Clique nos botões acima para montar seu artigo ou landing page por blocos.</div>';
            syncJson();
            return;
        }
        container.innerHTML = blocks.map((b, i) => {
            const d = b.data || {};
            let fields = '';
            if (b.type === 'heading') {
                const lvl = Number(d.level || 2);
                fields = `<div style="display:grid;grid-template-columns:110px 1fr;gap:8px;">
                    <select onchange="updBlock(${i},'level',parseInt(this.value,10))" style="background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;">
                        <option value="2" ${lvl===2?'selected':''}>H2</option>
                        <option value="3" ${lvl===3?'selected':''}>H3</option>
                        <option value="4" ${lvl===4?'selected':''}>H4</option>
                    </select>
                    <input type="text" placeholder="Texto do subtítulo..." value="${esc(d.text)}" oninput="updBlock(${i},'text',this.value)" style="width:100%;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;">
                </div>`;
            } else if (b.type === 'paragraph') {
                fields = `<textarea rows="3" placeholder="Escreva o parágrafo..." oninput="updBlock(${i},'text',this.value)" style="width:100%;background:#0c1117;border:1px solid rgba(255,255,255,0.15);color:#fff;padding:8px;border-radius:6px;box-sizing:border-box;">${esc(d.text)}</textarea>`;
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
                fields = `<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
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
    }

    window.addBlogBlock = function (type) {
        blocks.push({ type: type, data: type === 'faq' ? { items: [{ q: '', a: '' }] } : {}, position: blocks.length });
        renderBlocks();
    };
    window.updBlock = function (i, k, v) { blocks[i].data[k] = v; syncJson(); };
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

    renderBlocks();
})();
</script>
