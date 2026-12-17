<?php
/**
 * Painel Administrativo — DomainMCP (Servidor MCP Oficial do DomainSystem)
 * Estilizado no padrão Dark Cockpit (alto contraste em todos os cards, inputs e tabelas).
 *
 * @var string $baseUrl
 * @var string $endpointUrl
 * @var list<array<string, mixed>> $tokens
 * @var array<string, string> $availableScopes
 * @var array<string, array{tools: list<string>, resources: list<string>, prompts: list<string>}> $plugSummary
 * @var list<array<string, mixed>> $auditEntries
 * @var ?array<string, mixed> $newToken
 * @var string $flashSuccess
 * @var string $flashError
 * @var string $csrfToken
 */

$esc = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$mcpSnippet = json_encode([
    'mcpServers' => [
        'domainsystem' => [
            'url'     => $endpointUrl,
            'headers' => [
                'Authorization' => 'Bearer ' . (is_array($newToken) && !empty($newToken['token']) ? (string)$newToken['token'] : 'dsmcp_COLE_SEU_TOKEN_AQUI'),
            ],
        ],
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
?>
<style>
.dmcp-wrap { max-width: 1180px; margin: 0 auto; padding: 24px 16px; color: #e2e8f0; }
.dmcp-card { background: #141a22; border: 1px solid rgba(255,255,255,0.12); border-radius: 12px; padding: 20px; margin-bottom: 20px; color: #e2e8f0; }
.dmcp-subcard { background: #0c1117; border: 1px solid rgba(255,255,255,0.14); border-radius: 10px; padding: 14px; color: #e2e8f0; }
.dmcp-title { margin: 0 0 12px; font-size: 1.08rem; font-weight: 800; color: #f8fafc; }
.dmcp-label { display: block; font-weight: 700; font-size: .86rem; margin-bottom: 6px; color: #f1f5f9; }
.dmcp-input { width: 100%; box-sizing: border-box; padding: 10px 12px; background: #0c1117 !important; color: #f8fafc !important; border: 1px solid rgba(255,255,255,0.22) !important; border-radius: 8px; font-size: .9rem; }
.dmcp-input::placeholder { color: #94a3b8; }
.dmcp-code { background: #0c1117; color: #7dd3fc; border: 1px solid rgba(56,189,248,0.3); padding: 9px 12px; border-radius: 8px; font-size: .85rem; word-break: break-all; }
.dmcp-scope-item { display: flex; align-items: flex-start; gap: 10px; padding: 11px 12px; border: 1px solid rgba(255,255,255,0.14); border-radius: 8px; cursor: pointer; background: #0c1117; color: #cbd5e1; transition: border-color .15s; }
.dmcp-scope-item:hover { border-color: rgba(212,175,55,0.55); }
.dmcp-scope-item strong { color: #fde68a; display: block; margin-bottom: 2px; font-size: .86rem; }
.dmcp-table { width: 100%; border-collapse: collapse; font-size: .86rem; color: #e2e8f0; }
.dmcp-table th { text-align: left; padding: 10px 8px; border-bottom: 2px solid rgba(255,255,255,0.14); color: #94a3b8; font-weight: 700; }
.dmcp-table td { padding: 10px 8px; border-bottom: 1px solid rgba(255,255,255,0.08); color: #e2e8f0; vertical-align: top; }
.dmcp-pill { display: inline-block; background: rgba(56,189,248,0.16); color: #7dd3fc; border: 1px solid rgba(56,189,248,0.35); padding: 2px 8px; border-radius: 999px; font-size: .75rem; font-weight: 600; margin: 2px; }
</style>

<div class="dmcp-wrap">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:20px;">
        <div>
            <h1 style="margin:0;font-size:1.6rem;font-weight:800;color:#f8fafc;">🔌 DomainMCP — Servidor MCP do Ecossistema</h1>
            <p style="margin:6px 0 0;color:#cbd5e1;font-size:.94rem;">
                Conecte agentes de IA (Antigravity, Claude Desktop, Cursor) via JSON-RPC 2.0 sobre HTTPS com tokens escopados e auditoria completa.
            </p>
        </div>
        <span style="background:rgba(16,185,129,0.18);color:#6ee7b7;border:1px solid rgba(16,185,129,0.45);padding:6px 13px;border-radius:999px;font-size:.82rem;font-weight:700;">
            ● MCP 2025-03-26 · Streamable HTTP
        </span>
    </div>

    <?php if ($flashSuccess !== ''): ?>
        <div style="background:rgba(16,185,129,0.16);border:1px solid rgba(16,185,129,0.48);color:#6ee7b7;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-weight:600;">
            ✅ <?= $esc($flashSuccess) ?>
        </div>
    <?php endif; ?>
    <?php if ($flashError !== ''): ?>
        <div style="background:rgba(239,68,68,0.16);border:1px solid rgba(239,68,68,0.48);color:#fca5a5;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-weight:600;">
            ❌ <?= $esc($flashError) ?>
        </div>
    <?php endif; ?>

    <?php if (is_array($newToken) && !empty($newToken['token'])): ?>
        <div style="background:rgba(245,158,11,0.14);border:2px solid #f59e0b;border-radius:12px;padding:18px;margin-bottom:20px;">
            <div style="font-weight:800;color:#fde68a;margin-bottom:8px;">🔑 Novo Token MCP gerado (exibido apenas uma vez — copie agora!):</div>
            <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
                <code id="dmcpNewTokenValue" style="flex:1;min-width:260px;background:#0c1117;border:1px solid #f59e0b;padding:10px 12px;border-radius:8px;font-size:.88rem;word-break:break-all;color:#fef3c7;"><?= $esc($newToken['token']) ?></code>
                <button type="button" onclick="dmcpCopyText('dmcpNewTokenValue', 'Token MCP copiado!')" style="background:#d97706;color:#fff;border:none;padding:10px 16px;border-radius:8px;font-weight:700;cursor:pointer;">
                    📋 Copiar Token
                </button>
            </div>
        </div>
    <?php endif; ?>

    <!-- Endpoint + Snippet -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin-bottom:20px;">
        <div class="dmcp-card" style="margin-bottom:0;">
            <h2 class="dmcp-title">🌐 Endpoint MCP</h2>
            <div style="display:flex;gap:8px;align-items:center;margin-bottom:12px;flex-wrap:wrap;">
                <code id="dmcpEndpointUrl" class="dmcp-code" style="flex:1;min-width:200px;"><?= $esc($endpointUrl) ?></code>
                <button type="button" onclick="dmcpCopyText('dmcpEndpointUrl', 'URL do endpoint copiada!')" style="background:#2563eb;color:#fff;border:none;padding:9px 14px;border-radius:8px;font-weight:700;cursor:pointer;">📋 Copiar</button>
            </div>
            <div style="font-size:.84rem;color:#cbd5e1;line-height:1.55;">
                <strong style="color:#f8fafc;">Segurança ativa:</strong> Bearer SHA-256 · Rate Limit 60 req/min · Limite 512 KB · Hard-Deny financeiro (sem Auto Pay, sem reembolsos, criações apenas em <code style="color:#fde68a;">draft</code>).
            </div>
        </div>

        <div class="dmcp-card" style="margin-bottom:0;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;gap:8px;">
                <h2 class="dmcp-title" style="margin:0;">🧩 Configuração pronta (Cliente MCP)</h2>
                <button type="button" onclick="dmcpCopyText('dmcpClientSnippet', 'JSON de configuração copiado!')" style="background:#2563eb;color:#fff;border:none;padding:6px 12px;border-radius:7px;font-size:.8rem;font-weight:700;cursor:pointer;">📋 Copiar JSON</button>
            </div>
            <pre id="dmcpClientSnippet" style="margin:0;background:#0c1117;color:#e2e8f0;border:1px solid rgba(255,255,255,0.14);padding:12px;border-radius:8px;font-size:.78rem;overflow-x:auto;"><?= $esc($mcpSnippet) ?></pre>
        </div>
    </div>

    <!-- Plugues Conectados -->
    <div class="dmcp-card">
        <h2 class="dmcp-title">🧩 Plugues Conectados no Ecossistema</h2>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;">
            <?php foreach ($plugSummary as $pluginSlug => $caps): ?>
                <div class="dmcp-subcard">
                    <div style="font-weight:800;color:#fde68a;margin-bottom:8px;font-size:.95rem;">📦 <?= $esc($pluginSlug) ?></div>
                    <?php if (!empty($caps['tools'])): ?>
                        <div style="font-size:.82rem;color:#cbd5e1;margin-bottom:6px;line-height:1.45;">
                            <strong style="color:#f8fafc;">Tools:</strong> <?= $esc(implode(', ', $caps['tools'])) ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($caps['resources'])): ?>
                        <div style="font-size:.82rem;color:#cbd5e1;margin-bottom:6px;line-height:1.45;">
                            <strong style="color:#f8fafc;">Resources:</strong> <?= $esc(implode(', ', $caps['resources'])) ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($caps['prompts'])): ?>
                        <div style="font-size:.82rem;color:#cbd5e1;line-height:1.45;">
                            <strong style="color:#f8fafc;">Prompts:</strong> <?= $esc(implode(', ', $caps['prompts'])) ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Criar Novo Token -->
    <div class="dmcp-card">
        <h2 class="dmcp-title">➕ Criar Novo Token MCP</h2>
        <form method="POST" action="<?= $esc($baseUrl) ?>/admin/mcp/tokens/create">
            <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px;margin-bottom:16px;">
                <div>
                    <label class="dmcp-label">Nome do Token *</label>
                    <input type="text" name="label" required maxlength="80" placeholder="Ex.: Antigravity Editorial, Claude Desktop..." class="dmcp-input">
                </div>
                <div>
                    <label class="dmcp-label">Expiração (dias, opcional)</label>
                    <input type="number" name="expires_days" min="1" max="3650" placeholder="90 (vazio = sem expiração)" class="dmcp-input">
                </div>
            </div>
            <div style="margin-bottom:18px;">
                <div class="dmcp-label" style="margin-bottom:8px;">Escopos Permitidos (Menor Privilégio)</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));gap:10px;">
                    <?php foreach ($availableScopes as $scopeKey => $scopeDesc): ?>
                        <label class="dmcp-scope-item">
                            <input type="checkbox" name="scopes[]" value="<?= $esc($scopeKey) ?>" <?= in_array($scopeKey, ['ecosystem:read', 'catalog:read', 'blog:read', 'blog:draft'], true) ? 'checked' : '' ?> style="margin-top:3px;accent-color:#d4af37;">
                            <span style="font-size:.82rem;line-height:1.4;">
                                <strong><?= $esc($scopeKey) ?></strong>
                                <?= $esc($scopeDesc) ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <button type="submit" style="background:linear-gradient(135deg,#10b981,#059669);color:#fff;border:none;padding:11px 20px;border-radius:8px;font-weight:800;font-size:.9rem;cursor:pointer;">
                🔐 Gerar Token SHA-256
            </button>
        </form>
    </div>

    <!-- Lista de Tokens -->
    <div class="dmcp-card">
        <h2 class="dmcp-title">🔑 Tokens Emitidos (<?= count($tokens) ?>)</h2>
        <?php if ($tokens === []): ?>
            <p style="color:#94a3b8;margin:0;">Nenhum token MCP criado ainda.</p>
        <?php else: ?>
            <div style="overflow-x:auto;">
                <table class="dmcp-table">
                    <thead>
                        <tr>
                            <th>Rótulo / ID</th>
                            <th>Escopos</th>
                            <th>Criado / Expira</th>
                            <th>Status</th>
                            <th style="text-align:right;">Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tokens as $tok): ?>
                            <tr>
                                <td>
                                    <strong style="color:#f8fafc;"><?= $esc($tok['label'] ?? '') ?></strong><br>
                                    <code style="font-size:.76rem;color:#94a3b8;"><?= $esc($tok['id'] ?? '') ?></code>
                                </td>
                                <td>
                                    <?php foreach ((array)($tok['scopes'] ?? []) as $sc): ?>
                                        <span class="dmcp-pill"><?= $esc($sc) ?></span>
                                    <?php endforeach; ?>
                                </td>
                                <td style="color:#cbd5e1;font-size:.8rem;">
                                    <?= $esc($tok['created_at'] ?? '') ?><br>
                                    <?= !empty($tok['expires_at']) ? 'Expira: ' . $esc($tok['expires_at']) : 'Sem expiração' ?>
                                </td>
                                <td>
                                    <?php
                                    $isExpired = false;
                                    if (!empty($tok['expires_at']) && is_string($tok['expires_at'])) {
                                        $expTs = strtotime($tok['expires_at']);
                                        $isExpired = ($expTs === false || $expTs <= time());
                                    }
                                    ?>
                                    <?php if (!empty($tok['revoked'])): ?>
                                        <span style="background:rgba(239,68,68,0.18);color:#fca5a5;border:1px solid rgba(239,68,68,0.4);padding:3px 9px;border-radius:999px;font-size:.76rem;font-weight:700;">Revogado</span>
                                    <?php elseif ($isExpired): ?>
                                        <span style="background:rgba(245,158,11,0.18);color:#fcd34d;border:1px solid rgba(245,158,11,0.45);padding:3px 9px;border-radius:999px;font-size:.76rem;font-weight:700;">Expirado</span>
                                    <?php else: ?>
                                        <span style="background:rgba(16,185,129,0.18);color:#6ee7b7;border:1px solid rgba(16,185,129,0.4);padding:3px 9px;border-radius:999px;font-size:.76rem;font-weight:700;">Ativo</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:right;">
                                    <?php if (empty($tok['revoked'])): ?>
                                        <form method="POST" action="<?= $esc($baseUrl) ?>/admin/mcp/tokens/<?= $esc($tok['id'] ?? '') ?>/revoke" onsubmit="return confirm('Revogar este token MCP imediatamente?');" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                                            <button type="submit" style="background:#dc2626;color:#fff;border:none;padding:6px 12px;border-radius:7px;font-size:.8rem;font-weight:700;cursor:pointer;">Revogar</button>
                                        </form>
                                    <?php else: ?>
                                        <span style="color:#64748b;">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Auditoria Recente -->
    <div class="dmcp-card">
        <h2 class="dmcp-title">📜 Auditoria Recente (JSONL)</h2>
        <?php if ($auditEntries === []): ?>
            <p style="color:#94a3b8;margin:0;">Nenhuma requisição MCP registrada ainda.</p>
        <?php else: ?>
            <?php
            $brTz = new \DateTimeZone('America/Sao_Paulo');
            $formatBrasilia = static function (mixed $rawTs) use ($brTz): string {
                $ts = trim((string)$rawTs);
                if ($ts === '') {
                    return '—';
                }
                try {
                    return (new \DateTimeImmutable($ts))->setTimezone($brTz)->format('d/m/Y H:i:s');
                } catch (\Throwable) {
                    return '—';
                }
            };
            ?>
            <div style="overflow-x:auto;">
                <table class="dmcp-table" style="font-size:.82rem;">
                    <thead>
                        <tr>
                            <th>Data (UTC)</th>
                            <th>Horário (Brasília)</th>
                            <th>Token</th>
                            <th>Método / Alvo</th>
                            <th>Status</th>
                            <th>Latência</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($auditEntries as $ev): ?>
                            <tr>
                                <td style="color:#94a3b8;font-family:monospace;font-size:.78rem;"><?= $esc($ev['timestamp'] ?? '') ?></td>
                                <td style="color:#f8fafc;font-weight:700;white-space:nowrap;"><?= $esc($formatBrasilia($ev['timestamp'] ?? '')) ?></td>
                                <td><code style="color:#7dd3fc;"><?= $esc($ev['token_id'] ?? '') ?></code></td>
                                <td>
                                    <strong style="color:#f8fafc;"><?= $esc($ev['method'] ?? '') ?></strong>
                                    <?php if (!empty($ev['target'])): ?>
                                        <span style="color:#94a3b8;">→ <?= $esc($ev['target']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php $st = (string)($ev['status'] ?? ''); ?>
                                    <span style="font-weight:700;color:<?= $st === 'ok' ? '#6ee7b7' : ($st === 'denied' ? '#fcd34d' : '#fca5a5') ?>;"><?= $esc($st) ?></span>
                                </td>
                                <td style="color:#cbd5e1;"><?= (int)($ev['latency_ms'] ?? 0) ?> ms</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function dmcpCopyText(elementId, successMsg) {
    const el = document.getElementById(elementId);
    if (!el) return;
    const text = el.innerText || el.textContent || '';
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () {
            if (window.DS && window.DS.ui && window.DS.ui.toast && typeof window.DS.ui.toast.show === 'function') {
                window.DS.ui.toast.show(successMsg, 'success');
            }
        });
    }
}
</script>
