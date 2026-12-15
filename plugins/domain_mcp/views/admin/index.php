<?php
/**
 * Painel Administrativo — DomainMCP (Servidor MCP Oficial do DomainSystem)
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
<div class="dmcp-wrap" style="max-width:1180px;margin:0 auto;padding:24px 16px;">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:20px;">
        <div>
            <h1 style="margin:0;font-size:1.65rem;font-weight:800;color:#0f172a;">🔌 DomainMCP — Servidor MCP do Ecossistema</h1>
            <p style="margin:6px 0 0;color:#475569;font-size:.95rem;">
                Conecte agentes de IA (Antigravity, Claude Desktop, Cursor) via JSON-RPC 2.0 sobre HTTPS com tokens escopados e auditoria completa.
            </p>
        </div>
        <span style="background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;padding:6px 12px;border-radius:999px;font-size:.82rem;font-weight:700;">
            ● MCP 2025-03-26 · Streamable HTTP
        </span>
    </div>

    <?php if ($flashSuccess !== ''): ?>
        <div style="background:#ecfdf5;border:1px solid #6ee7b7;color:#065f46;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-weight:600;">
            ✅ <?= $esc($flashSuccess) ?>
        </div>
    <?php endif; ?>
    <?php if ($flashError !== ''): ?>
        <div style="background:#fef2f2;border:1px solid #fca5a5;color:#991b1b;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-weight:600;">
            ❌ <?= $esc($flashError) ?>
        </div>
    <?php endif; ?>

    <?php if (is_array($newToken) && !empty($newToken['token'])): ?>
        <div style="background:#fffbeb;border:2px solid #f59e0b;border-radius:12px;padding:18px;margin-bottom:20px;">
            <div style="font-weight:800;color:#92400e;margin-bottom:8px;">🔑 Novo Token MCP gerado (exibido apenas uma vez):</div>
            <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
                <code id="dmcpNewTokenValue" style="flex:1;min-width:260px;background:#fff;border:1px solid #fcd34d;padding:10px 12px;border-radius:8px;font-size:.88rem;word-break:break-all;color:#0f172a;"><?= $esc($newToken['token']) ?></code>
                <button type="button" onclick="dmcpCopyText('dmcpNewTokenValue', 'Token MCP copiado!')" style="background:#d97706;color:#fff;border:none;padding:10px 16px;border-radius:8px;font-weight:700;cursor:pointer;">
                    📋 Copiar Token
                </button>
            </div>
        </div>
    <?php endif; ?>

    <!-- Endpoint + Snippet -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin-bottom:24px;">
        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:18px;">
            <h2 style="margin:0 0 10px;font-size:1.05rem;color:#0f172a;">🌐 Endpoint MCP</h2>
            <div style="display:flex;gap:8px;align-items:center;margin-bottom:12px;">
                <code id="dmcpEndpointUrl" style="flex:1;background:#f8fafc;border:1px solid #cbd5e1;padding:9px 12px;border-radius:8px;font-size:.86rem;word-break:break-all;"><?= $esc($endpointUrl) ?></code>
                <button type="button" onclick="dmcpCopyText('dmcpEndpointUrl', 'URL do endpoint copiada!')" style="background:#0f172a;color:#fff;border:none;padding:9px 14px;border-radius:8px;font-weight:600;cursor:pointer;">Copiar</button>
            </div>
            <div style="font-size:.84rem;color:#475569;line-height:1.5;">
                <strong>Segurança ativa:</strong> Bearer SHA-256 · Rate Limit 60 req/min · Limite 512 KB · Hard-Deny financeiro (sem Auto Pay, sem reembolsos, criações apenas em <code>draft</code>).
            </div>
        </div>

        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:18px;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                <h2 style="margin:0;font-size:1.05rem;color:#0f172a;">🧩 Configuração pronta (Cliente MCP)</h2>
                <button type="button" onclick="dmcpCopyText('dmcpClientSnippet', 'JSON de configuração copiado!')" style="background:#2563eb;color:#fff;border:none;padding:6px 12px;border-radius:7px;font-size:.8rem;font-weight:700;cursor:pointer;">📋 Copiar JSON</button>
            </div>
            <pre id="dmcpClientSnippet" style="margin:0;background:#0f172a;color:#e2e8f0;padding:12px;border-radius:8px;font-size:.78rem;overflow-x:auto;"><?= $esc($mcpSnippet) ?></pre>
        </div>
    </div>

    <!-- Plugues Conectados -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:18px;margin-bottom:24px;">
        <h2 style="margin:0 0 12px;font-size:1.1rem;color:#0f172a;">🧩 Plugues Conectados no Ecossistema</h2>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px;">
            <?php foreach ($plugSummary as $pluginSlug => $caps): ?>
                <div style="border:1px solid #e2e8f0;border-radius:10px;padding:14px;background:#f8fafc;">
                    <div style="font-weight:800;color:#0f172a;margin-bottom:8px;">📦 <?= $esc($pluginSlug) ?></div>
                    <?php if (!empty($caps['tools'])): ?>
                        <div style="font-size:.8rem;color:#334155;margin-bottom:6px;">
                            <strong>Tools:</strong> <?= $esc(implode(', ', $caps['tools'])) ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($caps['resources'])): ?>
                        <div style="font-size:.8rem;color:#334155;margin-bottom:6px;">
                            <strong>Resources:</strong> <?= $esc(implode(', ', $caps['resources'])) ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($caps['prompts'])): ?>
                        <div style="font-size:.8rem;color:#334155;">
                            <strong>Prompts:</strong> <?= $esc(implode(', ', $caps['prompts'])) ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Criar Novo Token -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:20px;margin-bottom:24px;">
        <h2 style="margin:0 0 14px;font-size:1.1rem;color:#0f172a;">➕ Criar Novo Token MCP</h2>
        <form method="POST" action="<?= $esc($baseUrl) ?>/admin/mcp/tokens/create">
            <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
            <div style="display:grid;grid-template-columns:2fr 1fr;gap:14px;margin-bottom:14px;">
                <div>
                    <label style="display:block;font-weight:700;font-size:.86rem;margin-bottom:6px;color:#1e293b;">Nome do Token</label>
                    <input type="text" name="label" required maxlength="80" placeholder="Ex.: Antigravity Editorial, Claude Desktop..." style="width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;">
                </div>
                <div>
                    <label style="display:block;font-weight:700;font-size:.86rem;margin-bottom:6px;color:#1e293b;">Expiração (dias, opcional)</label>
                    <input type="number" name="expires_days" min="1" max="3650" placeholder="90 (vazio = sem expiração)" style="width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;">
                </div>
            </div>
            <div style="margin-bottom:16px;">
                <div style="font-weight:700;font-size:.86rem;margin-bottom:8px;color:#1e293b;">Escopos Permitidos (Menor Privilégio)</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:8px;">
                    <?php foreach ($availableScopes as $scopeKey => $scopeDesc): ?>
                        <label style="display:flex;align-items:flex-start;gap:8px;padding:10px;border:1px solid #e2e8f0;border-radius:8px;cursor:pointer;background:#f8fafc;">
                            <input type="checkbox" name="scopes[]" value="<?= $esc($scopeKey) ?>" <?= in_array($scopeKey, ['ecosystem:read', 'catalog:read', 'blog:read', 'blog:draft'], true) ? 'checked' : '' ?> style="margin-top:3px;">
                            <span style="font-size:.82rem;color:#334155;">
                                <strong style="color:#0f172a;"><?= $esc($scopeKey) ?></strong><br><?= $esc($scopeDesc) ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <button type="submit" style="background:#059669;color:#fff;border:none;padding:11px 20px;border-radius:8px;font-weight:700;cursor:pointer;">
                🔐 Gerar Token SHA-256
            </button>
        </form>
    </div>

    <!-- Lista de Tokens -->
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:20px;margin-bottom:24px;">
        <h2 style="margin:0 0 12px;font-size:1.1rem;color:#0f172a;">🔑 Tokens Emitidos (<?= count($tokens) ?>)</h2>
        <?php if ($tokens === []): ?>
            <p style="color:#64748b;margin:0;">Nenhum token MCP criado ainda.</p>
        <?php else: ?>
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:.86rem;">
                    <thead>
                        <tr style="text-align:left;border-bottom:2px solid #e2e8f0;color:#475569;">
                            <th style="padding:10px 8px;">Rótulo / ID</th>
                            <th style="padding:10px 8px;">Escopos</th>
                            <th style="padding:10px 8px;">Criado / Expira</th>
                            <th style="padding:10px 8px;">Status</th>
                            <th style="padding:10px 8px;text-align:right;">Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tokens as $tok): ?>
                            <tr style="border-bottom:1px solid #f1f5f9;">
                                <td style="padding:10px 8px;">
                                    <strong><?= $esc($tok['label'] ?? '') ?></strong><br>
                                    <code style="font-size:.76rem;color:#64748b;"><?= $esc($tok['id'] ?? '') ?></code>
                                </td>
                                <td style="padding:10px 8px;">
                                    <?php foreach ((array)($tok['scopes'] ?? []) as $sc): ?>
                                        <span style="display:inline-block;background:#eff6ff;color:#1d4ed8;padding:2px 7px;border-radius:999px;font-size:.75rem;margin:2px;"><?= $esc($sc) ?></span>
                                    <?php endforeach; ?>
                                </td>
                                <td style="padding:10px 8px;color:#475569;font-size:.8rem;">
                                    <?= $esc($tok['created_at'] ?? '') ?><br>
                                    <?= !empty($tok['expires_at']) ? 'Expira: ' . $esc($tok['expires_at']) : 'Sem expiração' ?>
                                </td>
                                <td style="padding:10px 8px;">
                                    <?php if (!empty($tok['revoked'])): ?>
                                        <span style="background:#fef2f2;color:#b91c1c;padding:3px 9px;border-radius:999px;font-size:.76rem;font-weight:700;">Revogado</span>
                                    <?php else: ?>
                                        <span style="background:#ecfdf5;color:#047857;padding:3px 9px;border-radius:999px;font-size:.76rem;font-weight:700;">Ativo</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding:10px 8px;text-align:right;">
                                    <?php if (empty($tok['revoked'])): ?>
                                        <form method="POST" action="<?= $esc($baseUrl) ?>/admin/mcp/tokens/<?= $esc($tok['id'] ?? '') ?>/revoke" onsubmit="return confirm('Revogar este token MCP imediatamente?');" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                                            <button type="submit" style="background:#dc2626;color:#fff;border:none;padding:6px 12px;border-radius:7px;font-size:.8rem;font-weight:700;cursor:pointer;">Revogar</button>
                                        </form>
                                    <?php else: ?>
                                        <span style="color:#94a3b8;">—</span>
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
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:20px;">
        <h2 style="margin:0 0 12px;font-size:1.1rem;color:#0f172a;">📜 Auditoria Recente (JSONL)</h2>
        <?php if ($auditEntries === []): ?>
            <p style="color:#64748b;margin:0;">Nenhuma requisição MCP registrada ainda.</p>
        <?php else: ?>
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:.82rem;">
                    <thead>
                        <tr style="text-align:left;border-bottom:2px solid #e2e8f0;color:#475569;">
                            <th style="padding:8px;">Data (UTC)</th>
                            <th style="padding:8px;">Token</th>
                            <th style="padding:8px;">Método / Alvo</th>
                            <th style="padding:8px;">Status</th>
                            <th style="padding:8px;">Latência</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($auditEntries as $ev): ?>
                            <tr style="border-bottom:1px solid #f1f5f9;">
                                <td style="padding:8px;color:#475569;"><?= $esc($ev['timestamp'] ?? '') ?></td>
                                <td style="padding:8px;"><code><?= $esc($ev['token_id'] ?? '') ?></code></td>
                                <td style="padding:8px;">
                                    <strong><?= $esc($ev['method'] ?? '') ?></strong>
                                    <?php if (!empty($ev['target'])): ?>
                                        <span style="color:#64748b;">→ <?= $esc($ev['target']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding:8px;">
                                    <?php $st = (string)($ev['status'] ?? ''); ?>
                                    <span style="font-weight:700;color:<?= $st === 'ok' ? '#047857' : ($st === 'denied' ? '#b45309' : '#b91c1c') ?>;"><?= $esc($st) ?></span>
                                </td>
                                <td style="padding:8px;color:#475569;"><?= (int)($ev['latency_ms'] ?? 0) ?> ms</td>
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
