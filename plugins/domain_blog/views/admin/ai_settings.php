<?php
/**
 * Página dedicada de configuração de IA do DomainBlog (/admin/blog/ai-settings).
 * Permite salvar tokens/API Keys de múltiplos provedores (Gemini, ChatGPT, Claude) uma única vez.
 *
 * @var string $baseUrl
 * @var string $csrfToken
 * @var array<string, mixed> $aiSummary
 * @var ?string $flashSuccess
 * @var ?string $flashError
 */
$esc = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$activeProvider = (string)($aiSummary['active_provider'] ?? 'local');
$providers = is_array($aiSummary['providers'] ?? null) ? $aiSummary['providers'] : [];
?>
<div style="max-width: 960px; margin: 0 auto; padding: 24px 16px; color: #e2e8f0; font-family: system-ui, -apple-system, sans-serif;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <div>
            <h1 style="margin: 0; font-size: 22px; color: #fff;">🤖 Configurar IA do Blog</h1>
            <p style="margin: 4px 0 0; font-size: 13px; color: #94a3b8;">
                Salve suas chaves/tokens uma única vez (Google Gemini, ChatGPT ou Claude) e escolha qual IA o Assistente de Artigos vai usar no editor.
            </p>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="<?= $esc($baseUrl) ?>/admin/blog/new?type=article" style="background: linear-gradient(135deg, #d4af37, #f0d060); color: #111827; padding: 8px 14px; border-radius: 6px; text-decoration: none; font-size: 12.5px; font-weight: 800;">✨ Novo Artigo</a>
            <a href="<?= $esc($baseUrl) ?>/admin/blog" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.14); color: #cbd5e1; padding: 8px 14px; border-radius: 6px; text-decoration: none; font-size: 12.5px; font-weight: 600;">← Todos os Artigos</a>
        </div>
    </div>

    <?php if (!empty($flashSuccess)): ?>
        <div style="background: rgba(16,185,129,0.14); border: 1px solid rgba(16,185,129,0.45); color: #6ee7b7; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;"><?= $esc($flashSuccess) ?></div>
    <?php endif; ?>
    <?php if (!empty($flashError)): ?>
        <div style="background: rgba(239,68,68,0.14); border: 1px solid rgba(239,68,68,0.45); color: #fca5a5; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13.5px;"><?= $esc($flashError) ?></div>
    <?php endif; ?>

    <form action="<?= $esc($baseUrl) ?>/admin/blog/ai-settings/save" method="POST" style="display: grid; gap: 18px;">
        <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">

        <!-- Provedor Ativo -->
        <section style="background: #141a22; border: 1px solid rgba(212,175,55,0.35); border-radius: 10px; padding: 18px;">
            <label style="display: block; font-size: 13px; color: #fde68a; font-weight: 800; margin-bottom: 8px;">⚡ Provedor de IA Ativo no Editor do Blog</label>
            <select name="provider" style="width: 100%; max-width: 440px; background: #0c1117; border: 1px solid rgba(212,175,55,0.45); color: #fff; padding: 10px 12px; border-radius: 6px; font-size: 13.5px; font-weight: 600;">
                <option value="gemini" <?= $activeProvider === 'gemini' ? 'selected' : '' ?>>✨ Google Gemini</option>
                <option value="deepseek" <?= $activeProvider === 'deepseek' ? 'selected' : '' ?>>🐋 DeepSeek (ultra econômico e ótimo em PT-BR)</option>
                <option value="openai" <?= $activeProvider === 'openai' ? 'selected' : '' ?>>💬 OpenAI (ChatGPT / GPT-4o)</option>
                <option value="anthropic" <?= $activeProvider === 'anthropic' ? 'selected' : '' ?>>🧠 Anthropic (Claude)</option>
                <option value="local" <?= $activeProvider === 'local' ? 'selected' : '' ?>>📦 Modo Estruturado Local (sem API Key)</option>
            </select>
            <p style="margin: 8px 0 0; font-size: 12px; color: #94a3b8;">
                Você pode salvar chaves de vários provedores abaixo e alternar entre eles quando quiser — suas chaves ficam armazenadas com segurança no servidor (<code>config/plugins/domain_blog.json</code>) e nunca precisam ser redigitadas.
            </p>
        </section>

        <!-- Cards por Provedor -->
        <?php
        $cards = [
            'gemini' => [
                'icon'        => '✨',
                'title'       => 'Google Gemini',
                'placeholder' => 'AIza... ou AQ....',
                'models'      => 'Ex.: gemini-3.5-flash-lite, gemini-2.0-flash',
                'suggestions' => ['gemini-3.5-flash-lite', 'gemini-3.5-flash', 'gemini-2.0-flash'],
                'hint'        => 'Obtenha sua chave gratuita ou paga no Google AI Studio (aistudio.google.com).',
            ],
            'deepseek' => [
                'icon'        => '🐋',
                'title'       => 'DeepSeek',
                'placeholder' => 'sk-...',
                'models'      => 'Ex.: deepseek-chat, deepseek-reasoner',
                'suggestions' => ['deepseek-chat', 'deepseek-reasoner'],
                'hint'        => 'Obtenha sua API Key em platform.deepseek.com/api_keys.',
            ],
            'openai' => [
                'icon'        => '💬',
                'title'       => 'OpenAI (ChatGPT)',
                'placeholder' => 'sk-...',
                'models'      => 'Ex.: gpt-4o-mini, gpt-4o',
                'suggestions' => ['gpt-4o-mini', 'gpt-4o', 'gpt-4.1-mini'],
                'hint'        => 'Obtenha sua API Key em platform.openai.com/api-keys.',
            ],
            'anthropic' => [
                'icon'        => '🧠',
                'title'       => 'Anthropic (Claude)',
                'placeholder' => 'sk-ant-...',
                'models'      => 'Ex.: claude-sonnet-4-20250514, claude-3-5-haiku-latest',
                'suggestions' => ['claude-sonnet-4-20250514', 'claude-3-5-haiku-latest'],
                'hint'        => 'Obtenha sua API Key em console.anthropic.com.',
            ],
        ];
        ?>
        <?php foreach ($cards as $key => $meta): ?>
            <?php
            $pInfo = is_array($providers[$key] ?? null) ? $providers[$key] : [];
            $hasKey = !empty($pInfo['has_key']);
            $masked = (string)($pInfo['masked_key'] ?? '');
            $modelVal = (string)($pInfo['model'] ?? '');
            $isActive = ($activeProvider === $key);
            ?>
            <section style="background: #141a22; border: 1px solid <?= $isActive ? 'rgba(16,185,129,0.5)' : 'rgba(255,255,255,0.1)' ?>; border-radius: 10px; padding: 18px;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 12px;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <strong style="font-size: 15px; color: #fff;"><?= $meta['icon'] ?> <?= $esc($meta['title']) ?></strong>
                        <?php if ($isActive): ?>
                            <span style="background: rgba(16,185,129,0.2); border: 1px solid rgba(16,185,129,0.5); color: #6ee7b7; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700;">ATIVO</span>
                        <?php endif; ?>
                    </div>
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <span style="font-size: 11.5px; font-weight: 700; padding: 3px 9px; border-radius: 999px; <?= $hasKey ? 'background: rgba(16,185,129,0.16); border: 1px solid rgba(16,185,129,0.45); color: #6ee7b7;' : 'color: #94a3b8;' ?>">
                            <?= $hasKey ? ('🔑 Token salvo: ' . $esc($masked)) : '⚪ Nenhum token salvo' ?>
                        </span>
                        <button type="button" id="dblogTestBtn_<?= $esc($key) ?>" onclick="dblogTestAiProvider('<?= $esc($key) ?>')" style="background: rgba(56,189,248,0.16); border: 1px solid rgba(56,189,248,0.45); color: #7dd3fc; padding: 5px 11px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer;">🔌 Testar Conexão</button>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 12px;">
                    <div>
                        <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">
                            API Key / Token <?= $hasKey ? '(deixe em branco para manter o token já salvo)' : '' ?>
                        </label>
                        <div style="position: relative; display: flex; align-items: center;">
                            <input type="password" id="dblogKey_<?= $esc($key) ?>" name="<?= $esc($key) ?>_api_key" placeholder="<?= $esc($hasKey ? '•••••••• (token guardado — preencha só para trocar)' : $meta['placeholder']) ?>" autocomplete="new-password" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 40px 9px 12px; border-radius: 6px; box-sizing: border-box;">
                            <button type="button" id="dblogEye_<?= $esc($key) ?>" onclick="dblogToggleKeyVisibility('<?= $esc($key) ?>')" title="Mostrar / ocultar chave colada" aria-label="Mostrar ou ocultar chave" style="position: absolute; right: 6px; background: transparent; border: none; color: #94a3b8; cursor: pointer; font-size: 15px; padding: 4px 6px; line-height: 1;">👁️</button>
                        </div>
                    </div>
                    <div>
                        <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Modelo</label>
                        <input type="text" id="dblogModel_<?= $esc($key) ?>" list="dblogModels_<?= $esc($key) ?>" name="<?= $esc($key) ?>_model" value="<?= $esc($modelVal) ?>" placeholder="<?= $esc($meta['models']) ?>" style="width: 100%; background: #0c1117; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 12px; border-radius: 6px; box-sizing: border-box;">
                        <datalist id="dblogModels_<?= $esc($key) ?>">
                            <?php foreach ((array)($meta['suggestions'] ?? []) as $sug): ?>
                                <option value="<?= $esc($sug) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                </div>

                <div id="dblogTestResult_<?= $esc($key) ?>" style="display: none; margin-top: 10px; padding: 8px 12px; border-radius: 6px; font-size: 12px; font-weight: 600;"></div>

                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-top: 8px;">
                    <span style="font-size: 11.5px; color: #94a3b8;"><?= $esc($meta['hint']) ?></span>
                    <?php if ($hasKey): ?>
                        <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; color: #fca5a5; cursor: pointer;">
                            <input type="checkbox" name="clear_<?= $esc($key) ?>_key" value="1">
                            Remover token salvo
                        </label>
                    <?php endif; ?>
                </div>
            </section>
        <?php endforeach; ?>

        <!-- Sincronização Automática com Produtos (DomainDrop) -->
        <?php
        $autoPauseLinked = !array_key_exists('auto_pause_on_product_unavailable', $aiSummary ?? [])
            || !empty($aiSummary['auto_pause_on_product_unavailable']);
        $autoResumeLinked = !array_key_exists('auto_resume_on_product_available', $aiSummary ?? [])
            || !empty($aiSummary['auto_resume_on_product_available']);
        ?>
        <section style="background: #141a22; border: 1px solid rgba(245,158,11,0.35); border-radius: 10px; padding: 16px 18px;">
            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                <strong style="color: #fde68a; font-size: 14px;">🔗 Ponte Automática com Produtos da Loja (DomainDrop)</strong>
            </div>
            <p style="margin: 0 0 12px; font-size: 12.5px; color: #94a3b8; line-height: 1.5;">
                Quando a Sentinela de Fornecedores ou o admin ocultar/pausar um produto fora do ar, o DomainBlog pode pausar automaticamente os artigos vinculados àquele ID de produto (tanto pelo campo <em>ID do Produto Vinculado</em> quanto pelos cards <code>product_offer</code> do artigo).
            </p>
            <div style="display: flex; flex-direction: column; gap: 10px;">
                <label style="display: flex; align-items: center; gap: 9px; font-size: 13px; color: #e2e8f0; cursor: pointer;">
                    <input type="checkbox" name="auto_pause_on_product_unavailable" value="1" <?= $autoPauseLinked ? 'checked' : '' ?>>
                    <span><strong>Pausar automaticamente</strong> artigos publicados quando o produto vinculado sair do ar ou for ocultado</span>
                </label>
                <label style="display: flex; align-items: center; gap: 9px; font-size: 13px; color: #cbd5e1; cursor: pointer;">
                    <input type="checkbox" name="auto_resume_on_product_available" value="1" <?= $autoResumeLinked ? 'checked' : '' ?>>
                    <span><strong>Reativar automaticamente</strong> artigos pausados quando o produto vinculado voltar ao ar</span>
                </label>
            </div>
        </section>

        <div style="display: flex; justify-content: flex-end; gap: 10px;">
            <button type="submit" style="background: linear-gradient(135deg, #10b981, #059669); border: none; color: #fff; padding: 11px 22px; border-radius: 8px; font-size: 13.5px; font-weight: 800; cursor: pointer;">💾 Salvar Configurações</button>
        </div>
    </form>

    <section style="margin-top: 22px; background: rgba(255,255,255,0.02); border: 1px dashed rgba(255,255,255,0.12); border-radius: 10px; padding: 14px 16px; font-size: 12.5px; color: #94a3b8; line-height: 1.6;">
        <strong style="color: #fde68a;">📐 Linguagem da Régua de Blocos ensinada à IA:</strong>
        todos os provedores recebem o contrato formal dos 11 blocos do DomainBlog (<code>heading</code>, <code>paragraph</code>, <code>divider</code>, <code>image</code>, <code>image_carousel</code>, <code>video</code>, <code>table</code>, <code>product_offer</code>, <code>pros_cons</code>, <code>faq</code> e <code>cta_banner</code>), com validação obrigatória pelo <code>ContentBlockValidator</code> e blindagem de URLs/preços reais do produto. O artigo sempre carrega como rascunho no editor para você revisar e editar livremente.
    </section>
</div>

<script>
function dblogNotifyToast(msg, type) {
    const t = type || 'info';
    if (window.DS && window.DS.ui && window.DS.ui.toast) {
        if (typeof window.DS.ui.toast.show === 'function') {
            window.DS.ui.toast.show(msg, t);
            return;
        }
        if (typeof window.DS.ui.toast === 'function') {
            window.DS.ui.toast(msg, t);
            return;
        }
    }
    if (typeof window.showToastFeedback === 'function') {
        window.showToastFeedback(msg, t);
    }
}

<?php $jsonFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT; ?>
<?php if (!empty($flashSuccess)): ?>
document.addEventListener('DOMContentLoaded', function () {
    dblogNotifyToast(<?= json_encode((string)$flashSuccess, $jsonFlags) ?>, 'success');
});
<?php endif; ?>
<?php if (!empty($flashError)): ?>
document.addEventListener('DOMContentLoaded', function () {
    dblogNotifyToast(<?= json_encode((string)$flashError, $jsonFlags) ?>, 'error');
});
<?php endif; ?>

window.dblogToggleKeyVisibility = function (provider) {
    const input = document.getElementById('dblogKey_' + provider);
    const btn = document.getElementById('dblogEye_' + provider);
    if (!input) return;
    const isHidden = input.type === 'password';
    input.type = isHidden ? 'text' : 'password';
    if (btn) {
        btn.textContent = isHidden ? '🙈' : '👁️';
        btn.style.color = isHidden ? '#fde68a' : '#94a3b8';
    }
};

window.dblogTestAiProvider = async function (provider) {
    const btn = document.getElementById('dblogTestBtn_' + provider);
    const box = document.getElementById('dblogTestResult_' + provider);
    const keyEl = document.getElementById('dblogKey_' + provider);
    const modelEl = document.getElementById('dblogModel_' + provider);

    if (btn) { btn.disabled = true; btn.textContent = '⏳ Testando...'; }
    if (box) {
        box.style.display = 'block';
        box.style.background = 'rgba(56,189,248,0.12)';
        box.style.border = '1px solid rgba(56,189,248,0.35)';
        box.style.color = '#7dd3fc';
        box.textContent = 'Consultando API de IA...';
    }

    const fd = new FormData();
    fd.append('csrf_token', <?= json_encode($csrfToken, $jsonFlags) ?>);
    fd.append('provider', provider);
    fd.append('api_key', keyEl ? keyEl.value.trim() : '');
    fd.append('model', modelEl ? modelEl.value.trim() : '');

    try {
        const resp = await fetch(<?= json_encode($baseUrl . '/admin/blog/ai-settings/test', $jsonFlags) ?>, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        });
        const ct = (resp.headers.get('content-type') || '').toLowerCase();
        if (!ct.includes('application/json')) {
            throw new Error('Sessão expirada ou resposta inesperada do servidor (HTTP ' + resp.status + '). Recarregue a página.');
        }
        const data = await resp.json();
        const msg = data.message || (data.success ? '✅ Conexão OK!' : '❌ Falha na conexão.');
        dblogNotifyToast(msg, data.success ? 'success' : 'error');
        if (box) {
            box.style.background = data.success ? 'rgba(16,185,129,0.14)' : 'rgba(239,68,68,0.14)';
            box.style.border = data.success ? '1px solid rgba(16,185,129,0.45)' : '1px solid rgba(239,68,68,0.45)';
            box.style.color = data.success ? '#6ee7b7' : '#fca5a5';
            box.textContent = msg;
        }
    } catch (err) {
        const errMsg = (err && err.message) ? ('❌ ' + err.message) : '❌ Erro de rede ao testar conexão.';
        dblogNotifyToast(errMsg, 'error');
        if (box) {
            box.style.background = 'rgba(239,68,68,0.14)';
            box.style.border = '1px solid rgba(239,68,68,0.45)';
            box.style.color = '#fca5a5';
            box.textContent = errMsg;
        }
    } finally {
        if (btn) { btn.disabled = false; btn.textContent = '🔌 Testar Conexão'; }
    }
};
</script>
