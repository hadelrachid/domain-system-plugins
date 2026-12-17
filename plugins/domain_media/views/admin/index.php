<?php
/**
 * Painel Administrativo — DomainMedia (Container de Cache de Imagens sob Demanda)
 * Padrão Dark Cockpit com alto contraste.
 *
 * @var string $baseUrl
 * @var array{enabled: bool, max_cache_mb: int, ttl_days: int, extra_hosts: list<string>} $config
 * @var array{files: int, total_bytes: int, total_mb: float, max_mb: int, ttl_days: int} $stats
 * @var int $mappedCount
 * @var list<string> $allowedHosts
 * @var string $flashSuccess
 * @var string $flashError
 * @var string $csrfToken
 */

$esc = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<style>
.dmed-wrap { max-width: 1120px; margin: 0 auto; padding: 24px 16px; color: #e2e8f0; }
.dmed-card { background: #141a22; border: 1px solid rgba(255,255,255,0.12); border-radius: 12px; padding: 20px; margin-bottom: 20px; color: #e2e8f0; }
.dmed-stat { background: #0c1117; border: 1px solid rgba(255,255,255,0.14); border-radius: 10px; padding: 14px; }
.dmed-label { display: block; font-weight: 700; font-size: .86rem; margin-bottom: 6px; color: #f1f5f9; }
.dmed-input { width: 100%; box-sizing: border-box; padding: 10px 12px; background: #0c1117 !important; color: #f8fafc !important; border: 1px solid rgba(255,255,255,0.22) !important; border-radius: 8px; font-size: .9rem; }
.dmed-pill { display: inline-block; background: rgba(56,189,248,0.16); color: #7dd3fc; border: 1px solid rgba(56,189,248,0.35); padding: 3px 9px; border-radius: 999px; font-size: .76rem; font-weight: 600; margin: 2px; }
</style>

<div class="dmed-wrap">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:20px;">
        <div>
            <h1 style="margin:0;font-size:1.55rem;font-weight:800;color:#f8fafc;">🖼️ DomainMedia — Container de Cache de Imagens</h1>
            <p style="margin:6px 0 0;color:#cbd5e1;font-size:.92rem;">
                Reescreve imagens de CDNs externas confiáveis para <code>/media/cache/...</code> sob o domínio da sua loja, com proteção anti-SSRF e GC automático. Se desativado, o site volta instantaneamente às URLs originais.
            </p>
        </div>
        <span style="background:<?= !empty($config['enabled']) ? 'rgba(16,185,129,0.18);color:#6ee7b7;border:1px solid rgba(16,185,129,0.45)' : 'rgba(245,158,11,0.18);color:#fcd34d;border:1px solid rgba(245,158,11,0.45)' ?>;padding:6px 13px;border-radius:999px;font-size:.82rem;font-weight:700;">
            <?= !empty($config['enabled']) ? '● Reescrita Ativa' : '● Pausado (Fallback Original)' ?>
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

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px;margin-bottom:20px;">
        <div class="dmed-stat">
            <div style="font-size:.8rem;color:#94a3b8;">Imagens em Cache (Disco)</div>
            <div style="font-size:1.6rem;font-weight:800;color:#f8fafc;margin-top:4px;"><?= (int)($stats['files'] ?? 0) ?></div>
        </div>
        <div class="dmed-stat">
            <div style="font-size:.8rem;color:#94a3b8;">Uso de Disco / Limite GC</div>
            <div style="font-size:1.6rem;font-weight:800;color:#7dd3fc;margin-top:4px;"><?= number_format((float)($stats['total_mb'] ?? 0), 2, ',', '.') ?> / <?= (int)($stats['max_mb'] ?? 80) ?> MB</div>
        </div>
        <div class="dmed-stat">
            <div style="font-size:.8rem;color:#94a3b8;">URLs Registradas no Índice</div>
            <div style="font-size:1.6rem;font-weight:800;color:#fde68a;margin-top:4px;"><?= (int)$mappedCount ?></div>
        </div>
        <div class="dmed-stat">
            <div style="font-size:.8rem;color:#94a3b8;">TTL do Cache</div>
            <div style="font-size:1.6rem;font-weight:800;color:#6ee7b7;margin-top:4px;"><?= (int)($config['ttl_days'] ?? 30) ?> dias</div>
        </div>
    </div>

    <?php $ing = is_array($ingestionStats ?? null) ? $ingestionStats : []; ?>
    <div class="dmed-card">
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px;">
            <div>
                <h2 style="margin:0;font-size:1.05rem;font-weight:800;color:#f8fafc;">⚡ Ingestão Antecipada &amp; Variantes WebP Estáticas (LiteSpeed ~2 ms)</h2>
                <p style="margin:4px 0 0;font-size:.84rem;color:#cbd5e1;">
                    Gera <code>thumb</code> (160×160), <code>gallery</code> (800×800) e <code>original</code> em <code>public/assets/media/products/</code>. Nunca são apagados ao limpar o cache temporário.
                </p>
            </div>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:16px;">
            <div class="dmed-stat">
                <div style="font-size:.78rem;color:#94a3b8;">Prontas (WebP Estático)</div>
                <div style="font-size:1.45rem;font-weight:800;color:#6ee7b7;margin-top:3px;"><?= (int)($ing['ready'] ?? 0) ?></div>
            </div>
            <div class="dmed-stat">
                <div style="font-size:.78rem;color:#94a3b8;">Na Fila (Pendentes)</div>
                <div style="font-size:1.45rem;font-weight:800;color:#fde68a;margin-top:3px;"><?= (int)($ing['pending'] ?? 0) ?></div>
            </div>
            <div class="dmed-stat">
                <div style="font-size:.78rem;color:#94a3b8;">Falhas / Expiradas</div>
                <div style="font-size:1.45rem;font-weight:800;color:#fca5a5;margin-top:3px;"><?= (int)($ing['failed'] ?? 0) + (int)($ing['source_expired'] ?? 0) ?></div>
            </div>
            <div class="dmed-stat">
                <div style="font-size:.78rem;color:#94a3b8;">Arquivos Permanentes</div>
                <div style="font-size:1.45rem;font-weight:800;color:#7dd3fc;margin-top:3px;"><?= (int)($ing['permanent_files'] ?? 0) ?> (<?= number_format((float)($ing['permanent_mb'] ?? 0), 2, ',', '.') ?> MB)</div>
            </div>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:10px;">
            <form method="POST" action="<?= $esc($baseUrl) ?>/admin/media/sync-catalog" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                <button type="submit" style="background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;border:none;padding:10px 16px;border-radius:8px;font-weight:800;cursor:pointer;">
                    🔄 Enfileirar Catálogo + Processar 20 Imagens
                </button>
            </form>
            <form method="POST" action="<?= $esc($baseUrl) ?>/admin/media/ingest" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                <button type="submit" style="background:linear-gradient(135deg,#d97706,#b45309);color:#fff;border:none;padding:10px 16px;border-radius:8px;font-weight:800;cursor:pointer;">
                    ⚡ Processar Próximo Lote (20)
                </button>
            </form>
        </div>
    </div>

    <div class="dmed-card">
        <h2 style="margin:0 0 14px;font-size:1.05rem;font-weight:800;color:#f8fafc;">⚙️ Configurações do Container de Mídia</h2>
        <form method="POST" action="<?= $esc($baseUrl) ?>/admin/media/settings">
            <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:14px;">
                <div>
                    <label class="dmed-label">Status do Proxy de Mídia</label>
                    <select name="enabled" class="dmed-input">
                        <option value="1" <?= !empty($config['enabled']) ? 'selected' : '' ?>>Ativo (Servir sob o domínio da loja)</option>
                        <option value="0" <?= empty($config['enabled']) ? 'selected' : '' ?>>Pausado (Usar URLs originais dos CDNs)</option>
                    </select>
                </div>
                <div>
                    <label class="dmed-label">Limite Máximo de Disco (MB)</label>
                    <input type="number" name="max_cache_mb" min="20" max="500" value="<?= (int)($config['max_cache_mb'] ?? 80) ?>" class="dmed-input">
                </div>
                <div>
                    <label class="dmed-label">TTL do Cache (dias)</label>
                    <input type="number" name="ttl_days" min="1" max="180" value="<?= (int)($config['ttl_days'] ?? 30) ?>" class="dmed-input">
                </div>
            </div>
            <div style="margin-bottom:16px;">
                <label class="dmed-label">CDNs Extras Autorizados (opcional, um domínio por linha)</label>
                <textarea name="extra_hosts" rows="3" placeholder="ex.: cdn.minhaloja.com" class="dmed-input"><?= $esc(implode("\n", $config['extra_hosts'] ?? [])) ?></textarea>
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
                <button type="submit" style="background:linear-gradient(135deg,#10b981,#059669);color:#fff;border:none;padding:10px 18px;border-radius:8px;font-weight:800;cursor:pointer;">
                    💾 Salvar Configurações
                </button>
            </div>
        </form>

        <form method="POST" action="<?= $esc($baseUrl) ?>/admin/media/purge" style="margin-top:14px;padding-top:14px;border-top:1px solid rgba(255,255,255,0.1);">
            <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
            <button type="submit" style="background:#dc2626;color:#fff;border:none;padding:9px 16px;border-radius:8px;font-weight:700;cursor:pointer;">
                🧹 Limpar Cache em Disco Agora
            </button>
        </form>
    </div>

    <div class="dmed-card">
        <h2 style="margin:0 0 10px;font-size:1.05rem;font-weight:800;color:#f8fafc;">🛡️ Whitelist Anti-SSRF (CDNs Autorizados)</h2>
        <div>
            <?php foreach ($allowedHosts as $h): ?>
                <span class="dmed-pill"><?= $esc($h) ?></span>
            <?php endforeach; ?>
        </div>
    </div>
</div>
