<?php
/**
 * Painel Administrativo do DomainMail (`/admin/mail`) — Configuração Global SMTP & Monitor de Envios.
 *
 * @var array<string, mixed> $config
 * @var bool $isConfigured
 * @var array<int, array<string, mixed>> $logs
 * @var string $flashSuccess
 * @var string $flashError
 * @var string $csrfToken
 * @var string $baseUrl
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<div style="max-width: 1120px; margin: 0 auto; color: #e2e8f0;">

    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
        <div>
            <h1 style="margin: 0; font-size: 24px; font-weight: 800; color: #fff; display: flex; align-items: center; gap: 10px;">
                <span>📧 DomainMail — Central SMTP Global</span>
                <span style="font-size: 11.5px; padding: 3px 10px; border-radius: 999px; font-weight: 700; background: <?= $isConfigured ? 'rgba(16,185,129,0.16)' : 'rgba(245,158,11,0.18)' ?>; color: <?= $isConfigured ? '#6ee7b7' : '#fcd34d' ?>; border: 1px solid <?= $isConfigured ? 'rgba(16,185,129,0.4)' : 'rgba(245,158,11,0.45)' ?>;">
                    <?= $isConfigured ? '✅ SMTP Configurado' : '⚠️ Pendente de Configuração' ?>
                </span>
            </h1>
            <p style="margin: 6px 0 0; font-size: 13px; color: #94a3b8;">
                Alimenta o <code>core.mailer</code> de todo o DomainSystem (DomainDrop 4 etapas, DomainCommerce, Auth e Disputas) com senha criptografada via AES-256-GCM.
            </p>
        </div>
    </div>

    <?php if ($flashSuccess !== ''): ?>
        <div style="background: rgba(16,185,129,0.14); border: 1px solid rgba(16,185,129,0.4); color: #6ee7b7; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; font-weight: 600;">
            <?= $e($flashSuccess) ?>
        </div>
    <?php endif; ?>

    <?php if ($flashError !== ''): ?>
        <div style="background: rgba(239,68,68,0.14); border: 1px solid rgba(239,68,68,0.45); color: #fca5a5; padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; font-weight: 600;">
            <?= $e($flashError) ?>
        </div>
    <?php endif; ?>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); gap: 20px; margin-bottom: 24px;">

        <!-- CARD 1: CONFIGURAÇÃO SMTP -->
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 20px;">
            <h2 style="margin: 0 0 12px; font-size: 16px; color: #fff; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 10px;">
                ⚙️ Credenciais do Servidor SMTP
            </h2>

            <!-- Presets 1-clique -->
            <div style="margin-bottom: 14px;">
                <div style="font-size: 11.5px; color: #94a3b8; margin-bottom: 6px; font-weight: 700;">Atalhos rápidos de provedor:</div>
                <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                    <button type="button" onclick="applyMailPreset('hostinger','smtp.hostinger.com',465,'ssl')" style="padding: 5px 10px; border-radius: 6px; border: 1px solid rgba(56,189,248,0.45); background: rgba(56,189,248,0.14); color: #7dd3fc; font-size: 11.5px; font-weight: 700; cursor: pointer;">🚀 Hostinger (465 SSL)</button>
                    <button type="button" onclick="applyMailPreset('gmail','smtp.gmail.com',587,'tls')" style="padding: 5px 10px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.16); background: rgba(255,255,255,0.05); color: #cbd5e1; font-size: 11.5px; font-weight: 700; cursor: pointer;">Gmail (587 TLS)</button>
                    <button type="button" onclick="applyMailPreset('brevo','smtp-relay.brevo.com',587,'tls')" style="padding: 5px 10px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.16); background: rgba(255,255,255,0.05); color: #cbd5e1; font-size: 11.5px; font-weight: 700; cursor: pointer;">Brevo (587 TLS)</button>
                    <button type="button" onclick="applyMailPreset('resend','smtp.resend.com',465,'ssl')" style="padding: 5px 10px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.16); background: rgba(255,255,255,0.05); color: #cbd5e1; font-size: 11.5px; font-weight: 700; cursor: pointer;">Resend (465 SSL)</button>
                </div>
            </div>

            <form action="<?= $e($baseUrl) ?>/admin/mail/save" method="POST" style="display: flex; flex-direction: column; gap: 12px;">
                <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                <input type="hidden" id="dm_provider" name="provider" value="<?= $e($config['provider'] ?? 'hostinger') ?>">

                <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: #f8fafc; cursor: pointer;">
                    <input type="checkbox" name="enabled" value="1" <?= !empty($config['enabled']) ? 'checked' : '' ?> style="width: 16px; height: 16px;">
                    <span><strong>Ativar DomainMail</strong> como transporte SMTP principal do sistema</span>
                </label>

                <div style="display: grid; grid-template-columns: 2fr 90px 110px; gap: 8px;">
                    <div>
                        <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Host SMTP *</label>
                        <input id="dm_host" type="text" name="smtp_host" required value="<?= $e($config['smtp_host'] ?? '') ?>" placeholder="smtp.hostinger.com" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
                    </div>
                    <div>
                        <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Porta *</label>
                        <input id="dm_port" type="number" name="smtp_port" required value="<?= (int)($config['smtp_port'] ?? 465) ?>" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
                    </div>
                    <div>
                        <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Segurança</label>
                        <select id="dm_enc" name="smtp_encryption" style="width: 100%; box-sizing: border-box; background: #0f172a; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 8px; border-radius: 6px; font-size: 13px;">
                            <option value="ssl" <?= ($config['smtp_encryption'] ?? 'ssl') === 'ssl' ? 'selected' : '' ?>>SSL (465)</option>
                            <option value="tls" <?= ($config['smtp_encryption'] ?? '') === 'tls' ? 'selected' : '' ?>>STARTTLS (587)</option>
                            <option value="none" <?= ($config['smtp_encryption'] ?? '') === 'none' ? 'selected' : '' ?>>Nenhuma</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Usuário SMTP (E-mail ou Login) *</label>
                    <input type="text" name="smtp_user" required value="<?= $e($config['smtp_user'] ?? '') ?>" placeholder="contato@rachidd.com" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
                </div>

                <div>
                    <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">
                        Senha SMTP <?= !empty($config['has_password']) ? '<span style="color:#6ee7b7;">(🔒 salva e criptografada — deixe em branco para manter)</span>' : '*' ?>
                    </label>
                    <div style="position: relative; display: flex; align-items: center;">
                        <input id="dm_smtp_pass" type="password" name="smtp_pass" autocomplete="new-password" placeholder="<?= !empty($config['has_password']) ? '•••••••••••• (mantida)' : 'Senha da conta de e-mail' ?>" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 42px 8px 10px; border-radius: 6px; font-size: 13px;">
                        <button type="button" id="dm_toggle_pass_btn" onclick="toggleDomainMailPass()" aria-label="Mostrar ou ocultar senha" title="Mostrar ou ocultar senha" style="position: absolute; right: 6px; background: transparent; border: none; color: #94a3b8; font-size: 16px; cursor: pointer; padding: 4px 6px; line-height: 1;">👁️</button>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                    <div>
                        <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">Nome do Remetente (From)</label>
                        <input type="text" name="mail_from_name" value="<?= $e($config['mail_from_name'] ?? 'RachidD Store') ?>" placeholder="RachidD Store" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
                    </div>
                    <div>
                        <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">E-mail Remetente (From)</label>
                        <input type="email" name="mail_from_address" value="<?= $e($config['mail_from_address'] ?? '') ?>" placeholder="contato@rachidd.com" style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 13px;">
                    </div>
                </div>

                <button type="submit" style="margin-top: 4px; padding: 10px 16px; border: none; border-radius: 7px; background: linear-gradient(135deg, #10b981, #059669); color: #fff; font-size: 13px; font-weight: 800; cursor: pointer;">
                    💾 Salvar Configuração SMTP
                </button>
            </form>
        </div>

        <!-- CARD 2: TESTE AO VIVO -->
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid rgba(56,189,248,0.28); border-radius: 10px; padding: 20px; display: flex; flex-direction: column; justify-content: space-between; gap: 14px;">
            <div>
                <h2 style="margin: 0 0 12px; font-size: 16px; color: #fff; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 10px;">
                    📨 Testar Conexão &amp; Entrega SMTP
                </h2>
                <p style="font-size: 13px; color: #94a3b8; line-height: 1.5; margin: 0 0 14px;">
                    Envia um e-mail real autenticado agora pelo servidor configurado e mostra o diagnóstico exato do SMTP (250 OK ou motivo da recusa).
                </p>

                <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 700;">E-mail de destino para o teste</label>
                <div style="display: flex; gap: 8px;">
                    <input id="dm_test_email" type="email" value="<?= $e($config['smtp_user'] ?? '') ?>" placeholder="seu-email@gmail.com" style="flex: 1; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 10px; border-radius: 6px; font-size: 13px;">
                    <button id="dm_test_btn" type="button" onclick="sendDomainMailTest()" style="padding: 9px 16px; border: none; border-radius: 6px; background: linear-gradient(135deg, #38bdf8, #0284c7); color: #fff; font-size: 12.5px; font-weight: 800; cursor: pointer; white-space: nowrap;">
                        📨 Enviar Teste
                    </button>
                </div>

                <div id="dm_test_result" style="display: none; margin-top: 12px; padding: 11px 13px; border-radius: 7px; font-size: 12.5px; line-height: 1.45; word-break: break-word;"></div>
            </div>

            <div style="background: rgba(15,23,42,0.7); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 12px 14px; font-size: 12px; color: #94a3b8; line-height: 1.55;">
                <strong style="color: #e2e8f0;">💡 Dica para Hostinger:</strong><br>
                Use <code>smtp.hostinger.com</code>, porta <strong>465 (SSL)</strong>, Usuário e Remetente (<code>From</code>) idênticos à caixa criada no hPanel (ex.: <code>contato@rachidd.com</code>).
            </div>
        </div>
    </div>

    <!-- CARD 3: MONITOR GLOBAL DE ENVIOS -->
    <div style="background: var(--bg-panel, #1d2327); border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 10px; margin-bottom: 14px;">
            <h2 style="margin: 0; font-size: 16px; color: #fff;">📋 Histórico Global de Envios SMTP (Últimos <?= count($logs) ?>)</h2>
            <?php if ($logs !== []): ?>
                <form action="<?= $e($baseUrl) ?>/admin/mail/log/clear" method="POST" style="margin: 0;">
                    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
                    <button type="submit" style="padding: 5px 11px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.16); background: rgba(255,255,255,0.05); color: #cbd5e1; font-size: 11.5px; font-weight: 700; cursor: pointer;">
                        🧹 Limpar Histórico
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($logs === []): ?>
            <div style="font-size: 13px; color: #94a3b8; padding: 12px; background: rgba(0,0,0,0.2); border-radius: 8px;">
                Nenhum disparo SMTP registrado ainda. Salve as credenciais acima e clique em <strong>📨 Enviar Teste</strong>.
            </div>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 12.5px;">
                    <thead>
                        <tr style="text-align: left; color: #94a3b8; border-bottom: 1px solid rgba(255,255,255,0.08);">
                            <th style="padding: 8px;">Data/Hora</th>
                            <th style="padding: 8px;">Status</th>
                            <th style="padding: 8px;">Destinatário</th>
                            <th style="padding: 8px;">Assunto / Diagnóstico</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $row): ?>
                            <?php
                            $ok = ($row['status'] ?? '') === 'sent';
                            $dtRaw = (string)($row['sent_at'] ?? '');
                            $dtFmt = ($dtRaw !== '' && ($ts = strtotime($dtRaw)) !== false) ? date('d/m/Y H:i:s', $ts) : $dtRaw;
                            ?>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.05);">
                                <td style="padding: 8px; color: #94a3b8; white-space: nowrap; font-family: monospace;"><?= $e($dtFmt) ?></td>
                                <td style="padding: 8px; white-space: nowrap;">
                                    <span style="padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; background: <?= $ok ? 'rgba(16,185,129,0.16)' : 'rgba(239,68,68,0.16)' ?>; color: <?= $ok ? '#6ee7b7' : '#fca5a5' ?>;">
                                        <?= $ok ? '✅ Enviado' : '❌ Falhou' ?>
                                    </span>
                                </td>
                                <td style="padding: 8px; color: #38bdf8;"><?= $e($row['to'] ?? '') ?></td>
                                <td style="padding: 8px; color: #e2e8f0;">
                                    <div><?= $e($row['subject'] ?? '') ?></div>
                                    <?php if (!empty($row['error'])): ?>
                                        <div style="font-size: 11px; color: #fca5a5; margin-top: 3px;">⚠️ <?= $e($row['error']) ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function toggleDomainMailPass() {
    var inp = document.getElementById('dm_smtp_pass');
    var btn = document.getElementById('dm_toggle_pass_btn');
    if (!inp || !btn) return;
    if (inp.type === 'password') {
        inp.type = 'text';
        btn.textContent = '🙈';
        btn.title = 'Ocultar senha';
    } else {
        inp.type = 'password';
        btn.textContent = '👁️';
        btn.title = 'Mostrar senha';
    }
}
function applyMailPreset(provider, host, port, enc) {
    var p = document.getElementById('dm_provider');
    var h = document.getElementById('dm_host');
    var pt = document.getElementById('dm_port');
    var en = document.getElementById('dm_enc');
    if (p) p.value = provider;
    if (h) h.value = host;
    if (pt) pt.value = port;
    if (en) en.value = enc;
}
function sendDomainMailTest() {
    var btn = document.getElementById('dm_test_btn');
    var inp = document.getElementById('dm_test_email');
    var box = document.getElementById('dm_test_result');
    if (!btn || !inp || !box) return;
    var email = (inp.value || '').trim();
    if (!email) {
        box.style.display = 'block';
        box.style.background = 'rgba(239,68,68,0.14)';
        box.style.border = '1px solid rgba(239,68,68,0.45)';
        box.style.color = '#fca5a5';
        box.textContent = 'Informe um e-mail de destino para o teste.';
        return;
    }

    btn.disabled = true;
    btn.textContent = '⏳ Enviando...';

    var body = new URLSearchParams();
    body.append('csrf_token', <?= json_encode($csrfToken) ?>);
    body.append('test_email', email);

    fetch(<?= json_encode($baseUrl . '/admin/mail/test', JSON_UNESCAPED_SLASHES) ?>, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: body.toString()
    })
    .then(function(r) { return r.json().then(function(j) { return { ok: r.ok, data: j }; }); })
    .then(function(res) {
        box.style.display = 'block';
        var ok = !!(res.ok && res.data && res.data.success);
        var notif = (res.data && res.data.notification) ? res.data.notification : {
            level: ok ? 'success' : 'error',
            title: ok ? 'E-mail de teste entregue!' : 'Falha no envio SMTP',
            message: (res.data && res.data.message) || (ok ? 'Enviado com sucesso.' : 'Falha ao enviar e-mail de teste.')
        };
        if (window.DS && typeof window.DS.Notify === 'function') {
            window.DS.Notify(notif, ok ? 'success' : 'error');
        } else if (window.OS && typeof window.OS.notify === 'function') {
            window.OS.notify((notif.title ? notif.title + ' — ' : '') + (notif.message || ''), notif.level || (ok ? 'success' : 'error'));
        }
        if (ok) {
            box.style.background = 'rgba(16,185,129,0.14)';
            box.style.border = '1px solid rgba(16,185,129,0.45)';
            box.style.color = '#6ee7b7';
            box.textContent = notif.title + ' — ' + notif.message;
        } else {
            box.style.background = 'rgba(239,68,68,0.14)';
            box.style.border = '1px solid rgba(239,68,68,0.45)';
            box.style.color = '#fca5a5';
            box.textContent = notif.title + ' — ' + notif.message;
        }
    })
    .catch(function(err) {
        box.style.display = 'block';
        box.style.background = 'rgba(239,68,68,0.14)';
        box.style.border = '1px solid rgba(239,68,68,0.45)';
        box.style.color = '#fca5a5';
        box.textContent = 'Erro de rede: ' + (err && err.message ? err.message : 'desconhecido');
    })
    .finally(function() {
        btn.disabled = false;
        btn.textContent = '📨 Enviar Teste';
    });
}
</script>
