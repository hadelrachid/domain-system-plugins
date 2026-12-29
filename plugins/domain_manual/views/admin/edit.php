<?php
/**
 * Editor Visual em Blocos do DomainManual (`/admin/manuals/edit`).
 *
 * @var \DomainSystem\Plugins\domain_manual\DTO\ManualArticleDto $article
 * @var bool $isNew
 * @var array<string, array<string, mixed>> $installedPlugins
 * @var string $flashError
 * @var string $csrfToken
 * @var string $baseUrl
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$blocksJson = json_encode($article->blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
?>
<style>
    .dme-wrap { max-width: 1080px; margin: 0 auto; color: #e2e8f0; }
    .dme-top { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 18px; }
    .dme-card { background: rgba(15, 23, 42, 0.78); border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; padding: 20px; margin-bottom: 18px; }
    .dme-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; }
    .dme-field label { display: block; font-size: 12px; font-weight: 700; color: #94a3b8; margin-bottom: 5px; }
    .dme-input, .dme-select, .dme-textarea { width: 100%; box-sizing: border-box; padding: 9px 11px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.14); background: rgba(2, 6, 23, 0.75); color: #f8fafc; font-size: 13.5px; font-family: inherit; }
    .dme-textarea { min-height: 110px; resize: vertical; line-height: 1.55; }
    .dme-input:focus, .dme-select:focus, .dme-textarea:focus { outline: none; border-color: #38bdf8; }

    .dme-btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 13px; border-radius: 8px; font-size: 13px; font-weight: 600; text-decoration: none; border: 1px solid rgba(255,255,255,0.14); background: rgba(255,255,255,0.06); color: #e2e8f0; cursor: pointer; }
    .dme-btn:hover { background: rgba(255,255,255,0.12); color: #fff; }
    .dme-btn-primary { background: #10b981; border-color: #10b981; color: #052e16; font-weight: 800; }
    .dme-btn-primary:hover { background: #34d399; color: #052e16; }
    .dme-btn-danger { background: rgba(239,68,68,0.14); border-color: rgba(239,68,68,0.4); color: #fca5a5; }

    .dme-add-bar { display: flex; flex-wrap: wrap; gap: 8px; padding: 12px; background: rgba(2,6,23,0.5); border: 1px dashed rgba(56,189,248,0.4); border-radius: 10px; margin-bottom: 16px; align-items: center; }
    .dme-block-item { background: rgba(2, 6, 23, 0.65); border: 1px solid rgba(255,255,255,0.12); border-radius: 10px; padding: 14px 16px; margin-bottom: 12px; }
    .dme-block-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; padding-bottom: 8px; border-bottom: 1px solid rgba(255,255,255,0.08); }
    .dme-block-badge { font-size: 12px; font-weight: 800; color: #38bdf8; }
    .dme-block-ctrls { display: flex; gap: 6px; }
    .dme-mini-btn { padding: 4px 8px; font-size: 12px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.15); background: rgba(255,255,255,0.06); color: #e2e8f0; cursor: pointer; }
    .dme-mini-btn:hover { background: rgba(255,255,255,0.14); }
</style>

<div class="dme-wrap">
    <div class="dme-top">
        <div>
            <h1 style="margin: 0; font-size: 22px; color: #fff;">
                <?= $isNew ? '✨ Criar Novo Manual' : '✏️ Editar Manual: ' . $e($article->title) ?>
            </h1>
            <div style="font-size: 12.5px; color: #94a3b8; margin-top: 3px;">
                Monte o tutorial combinando blocos de Texto/Markdown, Vídeos do YouTube, Prints de Tela, Destaques e Checklists.
            </div>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="<?= $e($baseUrl) ?>/admin/manuals<?= $article->slug !== '' ? '?doc=' . $e(urlencode($article->slug)) : '' ?>" class="dme-btn">← Voltar</a>
            <?php if (!$isNew && $article->slug !== ''): ?>
                <form method="POST" action="<?= $e($baseUrl) ?>/admin/manuals/delete" style="margin:0;" onsubmit="return confirm('Tem certeza que deseja excluir este manual?');">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="slug" value="<?= $e($article->slug) ?>">
                    <button type="submit" class="dme-btn dme-btn-danger">🗑️ Excluir</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($flashError !== ''): ?>
        <div style="background: rgba(239,68,68,0.14); border: 1px solid rgba(239,68,68,0.4); color: #fecaca; padding: 11px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;">
            <?= $e($flashError) ?>
        </div>
    <?php endif; ?>

    <form id="dmeForm" method="POST" action="<?= $e($baseUrl) ?>/admin/manuals/save">
        <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="blocks_json" id="dmeBlocksJson" value="<?= $e($blocksJson) ?>">

        <div class="dme-card">
            <div class="dme-grid" style="margin-bottom: 12px;">
                <div class="dme-field" style="grid-column: span 2;">
                    <label for="dmeTitle">Título do Manual *</label>
                    <input id="dmeTitle" name="title" class="dme-input" required value="<?= $e($article->title) ?>" placeholder="Ex.: Store Customizer — Identidade Visual e Paletas">
                </div>
                <div class="dme-field">
                    <label for="dmeSlug">Slug (URL interna) *</label>
                    <input id="dmeSlug" name="slug" class="dme-input" required value="<?= $e($article->slug) ?>" placeholder="ex: store_customizer">
                </div>
                <div class="dme-field">
                    <label for="dmeIcon">Ícone / Emoji</label>
                    <input id="dmeIcon" name="icon" class="dme-input" value="<?= $e($article->icon) ?>" placeholder="📘">
                </div>
            </div>

            <div class="dme-field" style="margin-bottom: 12px;">
                <label for="dmeSubtitle">Subtítulo / Resumo curto</label>
                <input id="dmeSubtitle" name="subtitle" class="dme-input" value="<?= $e($article->subtitle) ?>" placeholder="Uma frase explicando o que o usuário aprende neste guia.">
            </div>

            <div class="dme-grid">
                <div class="dme-field">
                    <label for="dmeCategory">Seção na Central</label>
                    <select id="dmeCategory" name="category" class="dme-select">
                        <option value="plugin" <?= $article->category === 'plugin' ? 'selected' : '' ?>>🔌 Manual de Plugin</option>
                        <option value="core" <?= $article->category === 'core' ? 'selected' : '' ?>>🖥️ Sistema Base (Core OS)</option>
                    </select>
                </div>
                <div class="dme-field">
                    <label for="dmePluginSlug">Plugin Vinculado (Referência)</label>
                    <select id="dmePluginSlug" name="plugin_slug" class="dme-select">
                        <option value="">— Nenhum (Guia Geral) —</option>
                        <?php foreach ($installedPlugins as $pSlug => $pMeta): ?>
                            <option value="<?= $e($pSlug) ?>" <?= $article->pluginSlug === $pSlug ? 'selected' : '' ?>>
                                <?= $e($pMeta['icon'] . ' ' . $pMeta['title'] . ' (' . $pSlug . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="dme-field">
                    <label for="dmeAdminUrl">Atalho do Painel Admin (Opcional)</label>
                    <input id="dmeAdminUrl" name="admin_url" class="dme-input" value="<?= $e($article->adminUrl) ?>" placeholder="/admin/store-customizer">
                </div>
                <div class="dme-field">
                    <label for="dmeStatus">Status</label>
                    <select id="dmeStatus" name="status" class="dme-select">
                        <option value="published" <?= $article->status === 'published' ? 'selected' : '' ?>>● Publicado</option>
                        <option value="draft" <?= $article->status === 'draft' ? 'selected' : '' ?>>○ Rascunho</option>
                    </select>
                </div>
                <div class="dme-field">
                    <label for="dmeOrder">Ordem</label>
                    <input id="dmeOrder" type="number" name="sort_order" class="dme-input" value="<?= $e($article->sortOrder) ?>">
                </div>
            </div>
        </div>

        <!-- EDITOR EM BLOCOS -->
        <div class="dme-card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                <h2 style="margin: 0; font-size: 16px; color: #fff;">🧱 Blocos do Tutorial</h2>
                <button type="submit" class="dme-btn dme-btn-primary">💾 Salvar Manual</button>
            </div>

            <div class="dme-add-bar">
                <span style="font-size: 12px; font-weight: 700; color: #38bdf8; margin-right: 4px;">+ Adicionar Bloco:</span>
                <button type="button" class="dme-btn" onclick="dmeAddBlock('markdown')">📝 Texto / Markdown</button>
                <button type="button" class="dme-btn" onclick="dmeAddBlock('youtube')">🎬 Vídeo YouTube</button>
                <button type="button" class="dme-btn" onclick="dmeAddBlock('image')">🖼️ Imagem / Print</button>
                <button type="button" class="dme-btn" onclick="dmeAddBlock('callout')">💡 Dica / Aviso</button>
                <button type="button" class="dme-btn" onclick="dmeAddBlock('checklist')">✅ Passo a Passo</button>
                <button type="button" class="dme-btn" onclick="dmeAddBlock('code')">💻 Código / Shortcode</button>
            </div>

            <div id="dmeBlocksContainer"></div>

            <div style="display: flex; justify-content: flex-end; margin-top: 16px;">
                <button type="submit" class="dme-btn dme-btn-primary" style="padding: 10px 22px; font-size: 14px;">💾 Salvar Manual</button>
            </div>
        </div>
    </form>
</div>

<script>
const DME_CSRF = <?= json_encode($csrfToken) ?>;
const DME_UPLOAD_URL = <?= json_encode($baseUrl . '/admin/manuals/upload-image') ?>;
let dmeBlocks = <?= $blocksJson ?>;
if (!Array.isArray(dmeBlocks)) dmeBlocks = [];

function dmeEsc(str) {
    return String(str ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function dmeAddBlock(type) {
    const templates = {
        markdown:  { type: 'markdown', heading: '', content: '' },
        youtube:   { type: 'youtube', title: 'Vídeo Tutorial', url: '', caption: '' },
        image:     { type: 'image', url: '', alt: '', caption: '' },
        callout:   { type: 'callout', tone: 'tip', title: 'Dica Importante', content: '' },
        checklist: { type: 'checklist', title: 'Passo a Passo', items: ['Primeiro passo', 'Segundo passo'] },
        code:      { type: 'code', title: 'Shortcode / Comando', language: 'text', content: '' }
    };
    dmeBlocks.push(templates[type] || templates.markdown);
    dmeRender();
}

function dmeMove(idx, dir) {
    const target = idx + dir;
    if (target < 0 || target >= dmeBlocks.length) return;
    const tmp = dmeBlocks[idx];
    dmeBlocks[idx] = dmeBlocks[target];
    dmeBlocks[target] = tmp;
    dmeRender();
}

function dmeRemove(idx) {
    dmeBlocks.splice(idx, 1);
    dmeRender();
}

function dmeUpdate(idx, key, val) {
    if (!dmeBlocks[idx]) return;
    if (key === 'items') {
        dmeBlocks[idx].items = String(val).split(/\r?\n/).map(s => s.trim()).filter(Boolean);
    } else {
        dmeBlocks[idx][key] = val;
    }
}

async function dmeUploadImage(idx, fileInput) {
    if (!fileInput.files || !fileInput.files[0]) return;
    const fd = new FormData();
    fd.append('csrf_token', DME_CSRF);
    fd.append('image', fileInput.files[0]);
    try {
        const res = await fetch(DME_UPLOAD_URL, { method: 'POST', body: fd });
        const data = await res.json();
        if (data.ok && data.url) {
            dmeBlocks[idx].url = data.url;
            dmeRender();
        } else {
            alert(data.error || 'Falha no upload da imagem.');
        }
    } catch (e) {
        alert('Erro de rede ao enviar imagem.');
    }
}

function dmeRender() {
    const box = document.getElementById('dmeBlocksContainer');
    if (!box) return;
    if (dmeBlocks.length === 0) {
        box.innerHTML = '<div style="text-align:center; padding: 28px; color: #94a3b8; font-size: 13.5px;">Nenhum bloco ainda. Clique em um dos botões acima para adicionar conteúdo.</div>';
        return;
    }

    const labels = {
        markdown: '📝 Texto / Markdown',
        youtube: '🎬 Vídeo do YouTube',
        image: '🖼️ Imagem / Print de Tela',
        callout: '💡 Caixa de Destaque',
        checklist: '✅ Checklist / Passo a Passo',
        code: '💻 Código / Shortcode'
    };

    box.innerHTML = dmeBlocks.map((b, i) => {
        let fields = '';
        if (b.type === 'markdown') {
            fields = `
                <div class="dme-field" style="margin-bottom:8px;">
                    <label>Título da Seção (opcional)</label>
                    <input class="dme-input" value="${dmeEsc(b.heading)}" oninput="dmeUpdate(${i},'heading',this.value)" placeholder="Ex.: 1. Como configurar...">
                </div>
                <div class="dme-field">
                    <label>Conteúdo (Markdown suportado: **negrito**, listas com -, [links](https://...))</label>
                    <textarea class="dme-textarea" oninput="dmeUpdate(${i},'content',this.value)">${dmeEsc(b.content)}</textarea>
                </div>`;
        } else if (b.type === 'youtube') {
            fields = `
                <div class="dme-grid" style="margin-bottom:8px;">
                    <div class="dme-field">
                        <label>Título da Aula / Vídeo</label>
                        <input class="dme-input" value="${dmeEsc(b.title)}" oninput="dmeUpdate(${i},'title',this.value)">
                    </div>
                    <div class="dme-field">
                        <label>URL do YouTube (watch, youtu.be ou shorts)</label>
                        <input class="dme-input" value="${dmeEsc(b.url)}" oninput="dmeUpdate(${i},'url',this.value)" placeholder="https://www.youtube.com/watch?v=...">
                    </div>
                </div>
                <div class="dme-field">
                    <label>Legenda abaixo do vídeo (opcional)</label>
                    <input class="dme-input" value="${dmeEsc(b.caption)}" oninput="dmeUpdate(${i},'caption',this.value)">
                </div>`;
        } else if (b.type === 'image') {
            fields = `
                <div class="dme-grid" style="margin-bottom:8px;">
                    <div class="dme-field" style="grid-column: span 2;">
                        <label>URL da Imagem (ou envie um print pelo botão ao lado)</label>
                        <div style="display:flex; gap:8px;">
                            <input class="dme-input" value="${dmeEsc(b.url)}" oninput="dmeUpdate(${i},'url',this.value)" placeholder="/uploads/manuals/... ou https://...">
                            <label class="dme-btn" style="white-space:nowrap; margin:0;">
                                📤 Enviar Print
                                <input type="file" accept="image/png,image/jpeg,image/webp,image/gif" style="display:none;" onchange="dmeUploadImage(${i}, this)">
                            </label>
                        </div>
                    </div>
                </div>
                <div class="dme-grid">
                    <div class="dme-field">
                        <label>Texto Alternativo (Alt)</label>
                        <input class="dme-input" value="${dmeEsc(b.alt)}" oninput="dmeUpdate(${i},'alt',this.value)">
                    </div>
                    <div class="dme-field">
                        <label>Legenda (opcional)</label>
                        <input class="dme-input" value="${dmeEsc(b.caption)}" oninput="dmeUpdate(${i},'caption',this.value)">
                    </div>
                </div>`;
        } else if (b.type === 'callout') {
            fields = `
                <div class="dme-grid" style="margin-bottom:8px;">
                    <div class="dme-field">
                        <label>Estilo do Destaque</label>
                        <select class="dme-select" onchange="dmeUpdate(${i},'tone',this.value)">
                            <option value="tip" ${b.tone==='tip'?'selected':''}>💡 Dica (Azul)</option>
                            <option value="info" ${b.tone==='info'?'selected':''}>ℹ️ Informação (Roxo)</option>
                            <option value="warning" ${b.tone==='warning'?'selected':''}>⚠️ Atenção (Âmbar)</option>
                            <option value="success" ${b.tone==='success'?'selected':''}>✅ Sucesso (Verde)</option>
                        </select>
                    </div>
                    <div class="dme-field">
                        <label>Título do Destaque</label>
                        <input class="dme-input" value="${dmeEsc(b.title)}" oninput="dmeUpdate(${i},'title',this.value)">
                    </div>
                </div>
                <div class="dme-field">
                    <label>Mensagem</label>
                    <textarea class="dme-textarea" style="min-height:72px;" oninput="dmeUpdate(${i},'content',this.value)">${dmeEsc(b.content)}</textarea>
                </div>`;
        } else if (b.type === 'checklist') {
            const joined = Array.isArray(b.items) ? b.items.join('\n') : '';
            fields = `
                <div class="dme-field" style="margin-bottom:8px;">
                    <label>Título do Checklist</label>
                    <input class="dme-input" value="${dmeEsc(b.title)}" oninput="dmeUpdate(${i},'title',this.value)">
                </div>
                <div class="dme-field">
                    <label>Itens (1 passo por linha)</label>
                    <textarea class="dme-textarea" oninput="dmeUpdate(${i},'items',this.value)">${dmeEsc(joined)}</textarea>
                </div>`;
        } else if (b.type === 'code') {
            fields = `
                <div class="dme-grid" style="margin-bottom:8px;">
                    <div class="dme-field">
                        <label>Título</label>
                        <input class="dme-input" value="${dmeEsc(b.title)}" oninput="dmeUpdate(${i},'title',this.value)">
                    </div>
                    <div class="dme-field">
                        <label>Linguagem</label>
                        <input class="dme-input" value="${dmeEsc(b.language || 'text')}" oninput="dmeUpdate(${i},'language',this.value)">
                    </div>
                </div>
                <div class="dme-field">
                    <label>Código / Shortcode</label>
                    <textarea class="dme-textarea" style="font-family:monospace;" oninput="dmeUpdate(${i},'content',this.value)">${dmeEsc(b.content)}</textarea>
                </div>`;
        }

        return `
            <div class="dme-block-item">
                <div class="dme-block-head">
                    <span class="dme-block-badge">#${i + 1} • ${labels[b.type] || b.type}</span>
                    <div class="dme-block-ctrls">
                        <button type="button" class="dme-mini-btn" onclick="dmeMove(${i}, -1)" title="Subir">↑</button>
                        <button type="button" class="dme-mini-btn" onclick="dmeMove(${i}, 1)" title="Descer">↓</button>
                        <button type="button" class="dme-mini-btn" style="color:#fca5a5;" onclick="dmeRemove(${i})" title="Remover">✕</button>
                    </div>
                </div>
                ${fields}
            </div>`;
    }).join('');
}

document.getElementById('dmeForm')?.addEventListener('submit', () => {
    document.getElementById('dmeBlocksJson').value = JSON.stringify(dmeBlocks);
});

dmeRender();
</script>
