<?php
/**
 * View Administrativa do DomainSEO & Performance Dashboard.
 *
 * @var string $baseUrl
 * @var array|null $latestMobile
 * @var array|null $latestDesktop
 * @var array $history
 * @var string $defaultUrl
 * @var string $publicTestUrl
 * @var string|null $flashMsg
 * @var string|null $flashType
 * @var string $csrfToken
 */

$formatScoreColor = function (int $score): string {
    if ($score >= 90) return '#10b981'; // Verde
    if ($score >= 50) return '#f59e0b'; // Laranja
    return '#ef4444'; // Vermelho
};

$formatBadgeClass = function (int $score): array {
    if ($score >= 90) return ['bg' => 'rgba(16, 185, 129, 0.15)', 'text' => '#10b981', 'label' => 'Bom'];
    if ($score >= 50) return ['bg' => 'rgba(245, 158, 11, 0.15)', 'text' => '#f59e0b', 'label' => 'Precisa de Melhoria'];
    return ['bg' => 'rgba(239, 68, 68, 0.15)', 'text' => '#ef4444', 'label' => 'Crítico'];
};

$renderScoreGauge = function (?int $score, string $color): string {
    $hasScore = $score !== null;
    $pct = $hasScore ? max(0, min(100, $score)) : 0;
    $radius = 42;
    $circumference = 2 * M_PI * $radius; // 263.8938
    $offset = round($circumference * (1 - ($pct / 100)), 2);
    $circStr = number_format($circumference, 2, '.', '');
    $offsetStr = number_format($offset, 2, '.', '');
    $label = $hasScore ? (string)$pct : '--';

    return '<div class="seo-gauge" style="position: relative; width: 96px; height: 96px; flex-shrink: 0;">'
        . '<svg viewBox="0 0 100 100" width="96" height="96" style="display: block; transform: rotate(-90deg);" role="img" aria-label="Pontuação ' . $label . ' de 100">'
        . '<circle cx="50" cy="50" r="' . $radius . '" fill="rgba(0,0,0,0.3)" stroke="rgba(255,255,255,0.10)" stroke-width="7"></circle>'
        . '<circle class="seo-gauge-arc" cx="50" cy="50" r="' . $radius . '" fill="none" stroke="' . htmlspecialchars($color, ENT_QUOTES, 'UTF-8') . '" stroke-width="7" stroke-linecap="butt" stroke-dasharray="' . $circStr . '" stroke-dashoffset="' . $circStr . '" data-target-offset="' . $offsetStr . '" style="transition: stroke-dashoffset 0.9s cubic-bezier(0.22, 1, 0.36, 1);"></circle>'
        . '</svg>'
        . '<div style="position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; pointer-events: none;">'
        . '<span style="font-size: 26px; font-weight: 800; color: ' . htmlspecialchars($color, ENT_QUOTES, 'UTF-8') . '; line-height: 1;">' . $label . '</span>'
        . '<span style="font-size: 10px; color: #94a3b8; margin-top: 2px;">/ 100</span>'
        . '</div>'
        . '</div>';
};
?>

<div style="max-width: 1360px; margin: 0 auto; padding: 24px 20px; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #f1f5f9;">

    <!-- FLASH MESSAGES -->
    <?php if (!empty($flashMsg)): ?>
        <div style="background: <?= $flashType === 'success' ? 'rgba(16, 185, 129, 0.15)' : 'rgba(239, 68, 68, 0.15)' ?>; border: 1px solid <?= $flashType === 'success' ? 'rgba(16, 185, 129, 0.4)' : 'rgba(239, 68, 68, 0.4)' ?>; color: <?= $flashType === 'success' ? '#10b981' : '#ef4444' ?>; padding: 14px 18px; border-radius: 8px; margin-bottom: 24px; font-size: 14px; display: flex; align-items: center; justify-content: space-between;">
            <div><?= htmlspecialchars($flashMsg, ENT_QUOTES, 'UTF-8') ?></div>
            <button type="button" onclick="this.parentElement.remove()" style="background: none; border: none; color: inherit; cursor: pointer; font-size: 16px;">&times;</button>
        </div>
    <?php endif; ?>
    <div id="seo_inline_toast" style="display: none; padding: 14px 18px; border-radius: 8px; margin-bottom: 24px; font-size: 14px; align-items: center; justify-content: space-between;"></div>

    <!-- CABEÇALHO -->
    <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 28px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 20px;">
        <div>
            <div style="display: flex; align-items: center; gap: 10px;">
                <span style="font-size: 28px;">⚡</span>
                <h1 style="font-size: 24px; font-weight: 700; margin: 0; color: #fff;">DomainSEO & Performance Hub</h1>
                <span style="background: rgba(69, 243, 255, 0.12); color: #45f3ff; border: 1px solid rgba(69, 243, 255, 0.3); font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 4px; text-transform: uppercase;">
                    Google PageSpeed API v5
                </span>
            </div>
            <p style="margin: 6px 0 0 0; color: #94a3b8; font-size: 14px;">
                Auditorias contínuas de Core Web Vitals (4 pilares Lighthouse) e feeds públicos SEO para crawlers &amp; I.A.
            </p>
            <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-top: 8px; font-size: 12px;">
                <a href="<?= htmlspecialchars($baseUrl . '/sitemap.xml', ENT_QUOTES, 'UTF-8') ?>" target="_blank" style="color: #38bdf8; text-decoration: none;">🗺️ /sitemap.xml</a>
                <span style="color: #475569;">•</span>
                <a href="<?= htmlspecialchars($baseUrl . '/robots.txt', ENT_QUOTES, 'UTF-8') ?>" target="_blank" style="color: #38bdf8; text-decoration: none;">🤖 /robots.txt</a>
                <span style="color: #475569;">•</span>
                <a href="<?= htmlspecialchars($baseUrl . '/feed/google-shopping.xml', ENT_QUOTES, 'UTF-8') ?>" target="_blank" style="color: #38bdf8; text-decoration: none;">🛍️ /feed/google-shopping.xml</a>
            </div>
        </div>
        <div style="display: flex; gap: 12px; flex-wrap: wrap;">
            <button type="button" id="btn_clear_seo_cache" onclick="clearSeoAssetCache()" style="background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.35); color: #fbbf24; padding: 10px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: background 0.2s;" onmouseover="this.style.background='rgba(245, 158, 11, 0.22)'" onmouseout="this.style.background='rgba(245, 158, 11, 0.12)'">
                <span>🧹</span> <span id="seo_cache_label">Limpar Cache (<?= (int)($cacheStats['file_count'] ?? 0) ?> arq • <?= htmlspecialchars((string)($cacheStats['formatted_size'] ?? '0 B'), ENT_QUOTES, 'UTF-8') ?>)</span>
            </button>
            <a href="<?= htmlspecialchars($publicTestUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 10px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; transition: background 0.2s;" onmouseover="this.style.background='rgba(255,255,255,0.12)'" onmouseout="this.style.background='rgba(255,255,255,0.06)'">
                <span>🌐</span> Ver no PageSpeed Web Dev
            </a>
            <button type="button" onclick="openAuditModal()" style="background: linear-gradient(135deg, #0ea5e9 0%, #2563eb 100%); color: #fff; border: none; padding: 10px 20px; border-radius: 8px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 14px rgba(14, 165, 233, 0.3); transition: transform 0.15s ease;" onmouseover="this.style.transform='translateY(-1px)'" onmouseout="this.style.transform='translateY(0)'">
                <span>🚀</span> Executar Auditoria do Google
            </button>
        </div>
    </div>

    <!-- CONFIGURAÇÃO RÁPIDA: GOOGLE PAGESPEED API KEY -->
    <div style="background: #0f172a; border: 1px solid rgba(56, 189, 248, 0.25); border-radius: 10px; padding: 14px 18px; margin-bottom: 22px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px;">
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <span style="font-size: 16px;">🔑</span>
            <strong style="font-size: 13px; color: #e2e8f0;">Google PageSpeed API Key (Gratuita)</strong>
            <?php if (!empty($hasApiKey)): ?>
                <span style="background: rgba(16, 185, 129, 0.15); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.35); font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 20px;">✓ Configurada</span>
            <?php else: ?>
                <span style="background: rgba(245, 158, 11, 0.15); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.35); font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 20px;">Cota anônima (pode cair em HTTP 429)</span>
            <?php endif; ?>
        </div>
        <form action="<?= htmlspecialchars($baseUrl . '/admin/seo/settings', ENT_QUOTES, 'UTF-8') ?>" method="POST" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; flex: 1; max-width: 520px; justify-content: flex-end;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="password" id="seo_psi_api_key" name="pagespeed_api_key" value="<?= htmlspecialchars((string)($pagespeedApiKey ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="AIzaSy..." autocomplete="off" style="flex: 1; min-width: 220px; background: #1e293b; border: 1px solid rgba(255,255,255,0.15); color: #f8fafc; padding: 7px 12px; border-radius: 6px; font-size: 13px; font-family: monospace;">
            <button type="button" onclick="var i=document.getElementById('seo_psi_api_key'); i.type=(i.type==='password'?'text':'password');" title="Mostrar/ocultar chave" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #cbd5e1; padding: 7px 10px; border-radius: 6px; cursor: pointer; font-size: 13px;">👁️</button>
            <button type="submit" style="background: rgba(56, 189, 248, 0.15); border: 1px solid rgba(56, 189, 248, 0.4); color: #38bdf8; padding: 7px 14px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer;">Salvar Chave</button>
        </form>
    </div>

    <!-- CARDS DE PONTUAÇÃO (MOBILE & DESKTOP) -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px; margin-bottom: 28px;">

        <!-- CARD MOBILE -->
        <?php
        $mScore = $latestMobile ? (int)$latestMobile['score'] : 0;
        $mColor = $latestMobile ? $formatScoreColor($mScore) : '#64748b';
        $mBadge = $latestMobile ? $formatBadgeClass($mScore) : ['bg' => 'rgba(255,255,255,0.05)', 'text' => '#94a3b8', 'label' => 'Sem Dados'];
        ?>
        <div style="background: #0f172a; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 22px; position: relative; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.25);">
            <div style="position: absolute; top: 0; left: 0; right: 0; height: 3px; background: <?= $mColor ?>;"></div>
            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 16px;">
                <div>
                    <span style="font-size: 12px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px;">Estratégia Mobile</span>
                    <h3 style="font-size: 18px; font-weight: 700; margin: 4px 0 0 0; color: #fff;">📱 Experiência no Celular</h3>
                </div>
                <span style="background: <?= $mBadge['bg'] ?>; color: <?= $mBadge['text'] ?>; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 20px;">
                    <?= $mBadge['label'] ?>
                </span>
            </div>

            <div style="display: flex; align-items: center; gap: 20px; margin: 18px 0;">
                <?= $renderScoreGauge($latestMobile ? $mScore : null, $mColor) ?>
                <div style="flex: 1; font-size: 13px; color: #94a3b8; line-height: 1.6;">
                    <?php if ($latestMobile): ?>
                        <div><strong>URL:</strong> <?= htmlspecialchars($latestMobile['url'], ENT_QUOTES, 'UTF-8') ?></div>
                        <div><strong>Data:</strong> <?= date('d/m/Y H:i', strtotime($latestMobile['created_at'])) ?></div>
                        <div style="color: #cbd5e1;"><strong>Fonte:</strong> <?= $latestMobile['source'] === 'google_pagespeed_api' ? 'Google PageSpeed Oficial' : 'Profiler Nativo Local' ?></div>
                        <?php
                        $mMetrics = is_array($latestMobile['metrics'] ?? null) ? $latestMobile['metrics'] : [];
                        $mLhVer = trim((string)($mMetrics['lighthouse_version'] ?? ''));
                        $mFinalUrl = trim((string)($mMetrics['final_url'] ?? ''));
                        if ($mLhVer !== '' || $mFinalUrl !== ''):
                        ?>
                            <div style="font-size: 11px; color: #64748b; margin-top: 2px;">
                                <?= $mLhVer !== '' ? 'Lighthouse ' . htmlspecialchars($mLhVer, ENT_QUOTES, 'UTF-8') : '' ?>
                                <?= ($mLhVer !== '' && $mFinalUrl !== '') ? ' • ' : '' ?>
                                <?= $mFinalUrl !== '' ? 'URL final: ' . htmlspecialchars($mFinalUrl, ENT_QUOTES, 'UTF-8') : '' ?>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div>Nenhuma auditoria móvel realizada ainda. Clique em "Executar Auditoria" para analisar.</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 4 PILARES LIGHTHOUSE MOBILE -->
            <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 12px; text-align: center;">
                <?php
                $mPillars = [
                    'Perf.' => $latestMobile['score'] ?? null,
                    'SEO' => $latestMobile['seo_score'] ?? null,
                    'Acess.' => $latestMobile['accessibility_score'] ?? null,
                    'Práticas' => $latestMobile['best_practices_score'] ?? null,
                ];
                foreach ($mPillars as $pLabel => $pVal):
                    $pColor = $pVal !== null ? $formatScoreColor((int)$pVal) : '#64748b';
                ?>
                    <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.06); border-radius: 6px; padding: 6px 4px;">
                        <div style="font-size: 10px; color: #94a3b8; text-transform: uppercase;"><?= $pLabel ?></div>
                        <div style="font-size: 14px; font-weight: 800; color: <?= $pColor ?>;"><?= $pVal !== null ? (int)$pVal : '--' ?></div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- CORE WEB VITALS MOBILE -->
            <div style="background: rgba(0,0,0,0.25); border-radius: 8px; padding: 12px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; text-align: center; border: 1px solid rgba(255,255,255,0.04);">
                <div>
                    <div style="font-size: 10px; color: #94a3b8; text-transform: uppercase;">LCP (Maior Bloco)</div>
                    <div style="font-size: 14px; font-weight: 700; color: #fff; margin-top: 2px;"><?= htmlspecialchars((string)($latestMobile['lcp'] ?? '--'), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div>
                    <div style="font-size: 10px; color: #94a3b8; text-transform: uppercase;">CLS (Estabilidade)</div>
                    <div style="font-size: 14px; font-weight: 700; color: #fff; margin-top: 2px;"><?= htmlspecialchars((string)($latestMobile['cls'] ?? '--'), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div>
                    <div style="font-size: 10px; color: #94a3b8; text-transform: uppercase;">TTFB (Servidor)</div>
                    <div style="font-size: 14px; font-weight: 700; color: #fff; margin-top: 2px;"><?= htmlspecialchars((string)($latestMobile['ttfb'] ?? '--'), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
        </div>

        <!-- CARD DESKTOP -->
        <?php
        $dScore = $latestDesktop ? (int)$latestDesktop['score'] : 0;
        $dColor = $latestDesktop ? $formatScoreColor($dScore) : '#64748b';
        $dBadge = $latestDesktop ? $formatBadgeClass($dScore) : ['bg' => 'rgba(255,255,255,0.05)', 'text' => '#94a3b8', 'label' => 'Sem Dados'];
        ?>
        <div style="background: #0f172a; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 22px; position: relative; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.25);">
            <div style="position: absolute; top: 0; left: 0; right: 0; height: 3px; background: <?= $dColor ?>;"></div>
            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 16px;">
                <div>
                    <span style="font-size: 12px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px;">Estratégia Desktop</span>
                    <h3 style="font-size: 18px; font-weight: 700; margin: 4px 0 0 0; color: #fff;">💻 Experiência no Computador</h3>
                </div>
                <span style="background: <?= $dBadge['bg'] ?>; color: <?= $dBadge['text'] ?>; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 20px;">
                    <?= $dBadge['label'] ?>
                </span>
            </div>

            <div style="display: flex; align-items: center; gap: 20px; margin: 18px 0;">
                <?= $renderScoreGauge($latestDesktop ? $dScore : null, $dColor) ?>
                <div style="flex: 1; font-size: 13px; color: #94a3b8; line-height: 1.6;">
                    <?php if ($latestDesktop): ?>
                        <div><strong>URL:</strong> <?= htmlspecialchars($latestDesktop['url'], ENT_QUOTES, 'UTF-8') ?></div>
                        <div><strong>Data:</strong> <?= date('d/m/Y H:i', strtotime($latestDesktop['created_at'])) ?></div>
                        <div style="color: #cbd5e1;"><strong>Fonte:</strong> <?= $latestDesktop['source'] === 'google_pagespeed_api' ? 'Google PageSpeed Oficial' : 'Profiler Nativo Local' ?></div>
                        <?php
                        $dMetrics = is_array($latestDesktop['metrics'] ?? null) ? $latestDesktop['metrics'] : [];
                        $dLhVer = trim((string)($dMetrics['lighthouse_version'] ?? ''));
                        $dFinalUrl = trim((string)($dMetrics['final_url'] ?? ''));
                        if ($dLhVer !== '' || $dFinalUrl !== ''):
                        ?>
                            <div style="font-size: 11px; color: #64748b; margin-top: 2px;">
                                <?= $dLhVer !== '' ? 'Lighthouse ' . htmlspecialchars($dLhVer, ENT_QUOTES, 'UTF-8') : '' ?>
                                <?= ($dLhVer !== '' && $dFinalUrl !== '') ? ' • ' : '' ?>
                                <?= $dFinalUrl !== '' ? 'URL final: ' . htmlspecialchars($dFinalUrl, ENT_QUOTES, 'UTF-8') : '' ?>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div>Nenhuma auditoria desktop realizada ainda. Clique em "Executar Auditoria" para analisar.</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 4 PILARES LIGHTHOUSE DESKTOP -->
            <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 12px; text-align: center;">
                <?php
                $dPillars = [
                    'Perf.' => $latestDesktop['score'] ?? null,
                    'SEO' => $latestDesktop['seo_score'] ?? null,
                    'Acess.' => $latestDesktop['accessibility_score'] ?? null,
                    'Práticas' => $latestDesktop['best_practices_score'] ?? null,
                ];
                foreach ($dPillars as $pLabel => $pVal):
                    $pColor = $pVal !== null ? $formatScoreColor((int)$pVal) : '#64748b';
                ?>
                    <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.06); border-radius: 6px; padding: 6px 4px;">
                        <div style="font-size: 10px; color: #94a3b8; text-transform: uppercase;"><?= $pLabel ?></div>
                        <div style="font-size: 14px; font-weight: 800; color: <?= $pColor ?>;"><?= $pVal !== null ? (int)$pVal : '--' ?></div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- CORE WEB VITALS DESKTOP -->
            <div style="background: rgba(0,0,0,0.25); border-radius: 8px; padding: 12px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; text-align: center; border: 1px solid rgba(255,255,255,0.04);">
                <div>
                    <div style="font-size: 10px; color: #94a3b8; text-transform: uppercase;">LCP (Maior Bloco)</div>
                    <div style="font-size: 14px; font-weight: 700; color: #fff; margin-top: 2px;"><?= htmlspecialchars((string)($latestDesktop['lcp'] ?? '--'), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div>
                    <div style="font-size: 10px; color: #94a3b8; text-transform: uppercase;">CLS (Estabilidade)</div>
                    <div style="font-size: 14px; font-weight: 700; color: #fff; margin-top: 2px;"><?= htmlspecialchars((string)($latestDesktop['cls'] ?? '--'), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div>
                    <div style="font-size: 10px; color: #94a3b8; text-transform: uppercase;">TTFB (Servidor)</div>
                    <div style="font-size: 14px; font-weight: 700; color: #fff; margin-top: 2px;"><?= htmlspecialchars((string)($latestDesktop['ttfb'] ?? '--'), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
        </div>

    </div>

    <!-- SEÇÃO PRINCIPAL EM 2 COLUNAS -->
    <div style="display: grid; grid-template-columns: 1.2fr 0.8fr; gap: 24px; margin-bottom: 28px;">

        <!-- COLUNA 1: OPORTUNIDADES TÉCNICAS DO LIGHTHOUSE -->
        <div style="background: #0f172a; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 22px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
                <h3 style="font-size: 16px; font-weight: 700; margin: 0; color: #fff; display: flex; align-items: center; gap: 8px;">
                    <span>🔍</span> Oportunidades de Otimização Identificadas
                </h3>
                <span style="font-size: 12px; color: #94a3b8;">Baseado na última auditoria Mobile</span>
            </div>

            <?php
            $activeAudit = $latestMobile ?: $latestDesktop;
            $opportunities = $activeAudit['opportunities'] ?? [];
            ?>

            <?php if (!empty($opportunities)): ?>
                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <?php
                    $catBadges = [
                        'seo'            => ['label' => 'SEO', 'bg' => 'rgba(245,158,11,0.16)', 'color' => '#fbbf24'],
                        'accessibility'  => ['label' => 'ACESS.', 'bg' => 'rgba(56,189,248,0.16)', 'color' => '#38bdf8'],
                        'best-practices' => ['label' => 'PRÁTICAS', 'bg' => 'rgba(168,85,247,0.16)', 'color' => '#c084fc'],
                        'cls'            => ['label' => 'CLS', 'bg' => 'rgba(239,68,68,0.16)', 'color' => '#f87171'],
                        'performance'    => ['label' => 'PERF.', 'bg' => 'rgba(16,185,129,0.16)', 'color' => '#34d399'],
                    ];
                    foreach ($opportunities as $op):
                        $opCat = strtolower((string)($op['category'] ?? 'performance'));
                        $cStyle = $catBadges[$opCat] ?? $catBadges['performance'];
                    ?>
                        <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 14px 16px;">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px;">
                                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                    <span style="background: <?= $cStyle['bg'] ?>; color: <?= $cStyle['color'] ?>; font-size: 10px; font-weight: 800; padding: 2px 7px; border-radius: 4px; letter-spacing: 0.4px;"><?= $cStyle['label'] ?></span>
                                    <strong style="color: #f8fafc; font-size: 14px;"><?= htmlspecialchars((string)$op['title'], ENT_QUOTES, 'UTF-8') ?></strong>
                                </div>
                                <?php if (!empty($op['savings'])): ?>
                                    <span style="background: rgba(245, 158, 11, 0.15); color: #f59e0b; font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 4px; white-space: nowrap;">
                                        <?= htmlspecialchars((string)$op['savings'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <p style="margin: 6px 0 8px 0; font-size: 12.5px; color: #94a3b8; line-height: 1.5;">
                                <?= htmlspecialchars((string)$op['description'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                            <?php if (!empty($op['files'])): ?>
                                <div style="font-family: monospace; font-size: 11px; background: rgba(0,0,0,0.4); padding: 8px 10px; border-radius: 4px; color: #cbd5e1; word-break: break-all;">
                                    <?php foreach ($op['files'] as $f): ?>
                                        <div>📄 <?= htmlspecialchars((string)$f, ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div style="text-align: center; padding: 36px 20px; color: #94a3b8;">
                    <span style="font-size: 32px; display: block; margin-bottom: 8px;">🎉</span>
                    <strong style="color: #fff; font-size: 15px;">Nenhum gargalo crítico detectado!</strong>
                    <p style="font-size: 13px; margin: 6px 0 0 0;">O código atual atende aos padrões de alta velocidade e carregamento rápido.</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- COLUNA 2: CENTRAL DE OTIMIZAÇÃO SEMANAL PARA A I.A. -->
        <div style="background: linear-gradient(145deg, #1e1b4b 0%, #0f172a 100%); border: 1px solid rgba(129, 140, 248, 0.25); border-radius: 12px; padding: 22px; position: relative;">
            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
                <span style="font-size: 20px;">🤖</span>
                <h3 style="font-size: 16px; font-weight: 700; margin: 0; color: #a5b4fc;">Central de Otimização I.A.</h3>
            </div>
            <p style="font-size: 13px; color: #cbd5e1; line-height: 1.6; margin-top: 0;">
                O DomainSEO gera automaticamente instruções executáveis para que a I.A. (Antigravity / Gemini) realize correções semanais de CSS, JavaScript, imagens e template sem você precisar escrever código.
            </p>

            <div style="background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 14px; margin: 16px 0;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <span style="font-size: 11px; font-weight: 700; color: #45f3ff; text-transform: uppercase;">Prompt de Auditoria para a I.A.</span>
                    <button type="button" onclick="copyAiPrompt()" id="copy_btn" style="background: rgba(69, 243, 255, 0.1); border: 1px solid rgba(69, 243, 255, 0.3); color: #45f3ff; font-size: 11px; padding: 4px 8px; border-radius: 4px; cursor: pointer;">
                        📋 Copiar Prompt
                    </button>
                </div>
                <textarea id="ai_prompt_text" readonly style="width: 100%; height: 110px; background: transparent; border: none; color: #94a3b8; font-family: monospace; font-size: 12px; resize: none; outline: none; line-height: 1.5;">Olá I.A.! Por favor, leia a última auditoria de performance do DomainSEO (em /admin/seo/ai-feed) para o site <?= htmlspecialchars($defaultUrl, ENT_QUOTES, 'UTF-8') ?>. Verifique as oportunidades de melhoria identificadas no PageSpeed e aplique as otimizações necessárias nos arquivos CSS, scripts e imagens para elevar o score dos 4 pilares Lighthouse.</textarea>
            </div>

            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="<?= $baseUrl ?>/admin/seo/report.md" style="flex: 1; text-align: center; background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.4); color: #10b981; padding: 8px 12px; border-radius: 6px; font-size: 12px; text-decoration: none; font-weight: 700;">
                    📝 Baixar Relatório (.md)
                </a>
                <a href="<?= $baseUrl ?>/admin/seo/ai-feed" download="pagespeed-relatorio.json" style="flex: 1; text-align: center; background: rgba(56, 189, 248, 0.14); border: 1px solid rgba(56, 189, 248, 0.35); color: #38bdf8; padding: 8px 12px; border-radius: 6px; font-size: 12px; text-decoration: none; font-weight: 600;">
                    📥 Baixar JSON
                </a>
                <a href="<?= $baseUrl ?>/admin/seo/ai-feed" target="_blank" style="flex: 1; text-align: center; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #e2e8f0; padding: 8px 12px; border-radius: 6px; font-size: 12px; text-decoration: none; font-weight: 600;">
                    Visualizar JSON
                </a>
            </div>
        </div>

    </div>

    <!-- TABELA DE HISTÓRICO DAS AUDITORIAS -->
    <div style="background: #0f172a; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 22px;">
        <h3 style="font-size: 16px; font-weight: 700; margin: 0 0 16px 0; color: #fff; display: flex; align-items: center; gap: 8px;">
            <span>📜</span> Histórico Recente de Auditorias
        </h3>

        <?php if (!empty($history)): ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 13px; text-align: left;">
                    <thead>
                        <tr style="border-bottom: 1px solid rgba(255,255,255,0.08); color: #94a3b8; font-size: 11px; text-transform: uppercase;">
                            <th style="padding: 10px 12px;">Data & Hora</th>
                            <th style="padding: 10px 12px;">Estratégia</th>
                            <th style="padding: 10px 12px;">Score</th>
                            <th style="padding: 10px 12px;">LCP</th>
                            <th style="padding: 10px 12px;">CLS</th>
                            <th style="padding: 10px 12px;">TTFB</th>
                            <th style="padding: 10px 12px;">Origem</th>
                            <th style="padding: 10px 12px; text-align: right;">Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $h): ?>
                            <?php
                            $rowColor = $formatScoreColor((int)$h['score']);
                            ?>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.04);">
                                <td style="padding: 12px; color: #f1f5f9;"><?= date('d/m/Y H:i:s', strtotime((string)$h['created_at'])) ?></td>
                                <td style="padding: 12px;">
                                    <span style="font-size: 12px; font-weight: 600; color: #cbd5e1;">
                                        <?= $h['strategy'] === 'mobile' ? '📱 Mobile' : '💻 Desktop' ?>
                                    </span>
                                </td>
                                <td style="padding: 12px;">
                                    <span style="display: inline-block; width: 32px; height: 32px; line-height: 32px; text-align: center; border-radius: 50%; font-weight: 800; font-size: 13px; background: rgba(0,0,0,0.3); border: 2px solid <?= $rowColor ?>; color: <?= $rowColor ?>;">
                                        <?= (int)$h['score'] ?>
                                    </span>
                                </td>
                                <td style="padding: 12px; color: #cbd5e1;"><?= htmlspecialchars((string)($h['lcp'] ?? '--'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td style="padding: 12px; color: #cbd5e1;"><?= htmlspecialchars((string)($h['cls'] ?? '--'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td style="padding: 12px; color: #cbd5e1;"><?= htmlspecialchars((string)($h['ttfb'] ?? '--'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td style="padding: 12px; font-size: 12px; color: #94a3b8;">
                                    <?= $h['source'] === 'google_pagespeed_api' ? 'Google PageSpeed' : 'Profiler Nativo' ?>
                                </td>
                                <td style="padding: 12px; text-align: right;">
                                    <?php if (!empty($h['raw_report_url'])): ?>
                                        <a href="<?= htmlspecialchars((string)$h['raw_report_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" style="color: #45f3ff; text-decoration: none; font-size: 12px; font-weight: 600;">
                                            Ver no Google &rarr;
                                        </a>
                                    <?php else: ?>
                                        <span style="color: #64748b;">--</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p style="font-size: 13px; color: #94a3b8; margin: 0;">Nenhum histórico disponível ainda. Dispare a primeira auditoria acima.</p>
        <?php endif; ?>
    </div>

    <!-- GESTÃO DE REDIRECIONAMENTOS 301/302 (ANTI-404) -->
    <div id="redirects" style="background: #0f172a; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 22px; margin-top: 24px;">
        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px;">
            <div>
                <h3 style="font-size: 16px; font-weight: 700; margin: 0; color: #fff; display: flex; align-items: center; gap: 8px;">
                    <span>🔀</span> Redirecionamentos 301 / 302 (Anti-404)
                </h3>
                <p style="margin: 4px 0 0 0; font-size: 12px; color: #94a3b8;">
                    Preserve o ranqueamento SEO ao renomear URLs. Proteção ativa contra loops circulares e destinos inseguros.
                </p>
            </div>
        </div>

        <form action="<?= $baseUrl ?>/admin/seo/redirects/save" method="POST" style="display: grid; grid-template-columns: 1fr 1.2fr 120px auto; gap: 10px; align-items: end; margin-bottom: 18px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <div>
                <label style="display: block; font-size: 11px; color: #94a3b8; margin-bottom: 4px; text-transform: uppercase;">Origem (Path Antigo)</label>
                <input type="text" name="source_path" placeholder="/produto-antigo" required style="width: 100%; background: #06090e; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 9px 10px; color: #fff; font-size: 13px; box-sizing: border-box;">
            </div>
            <div>
                <label style="display: block; font-size: 11px; color: #94a3b8; margin-bottom: 4px; text-transform: uppercase;">Destino (Novo Path ou URL HTTPS)</label>
                <input type="text" name="target_url" placeholder="/produto/novo-slug" required style="width: 100%; background: #06090e; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 9px 10px; color: #fff; font-size: 13px; box-sizing: border-box;">
            </div>
            <div>
                <label style="display: block; font-size: 11px; color: #94a3b8; margin-bottom: 4px; text-transform: uppercase;">Código</label>
                <select name="status_code" style="width: 100%; background: #06090e; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 9px 10px; color: #fff; font-size: 13px; box-sizing: border-box;">
                    <option value="301" selected>301 (Perm.)</option>
                    <option value="302">302 (Temp.)</option>
                </select>
            </div>
            <button type="submit" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: #fff; border: none; padding: 10px 16px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer;">
                + Salvar Regra
            </button>
        </form>

        <?php $redirectRows = is_array($redirects ?? null) ? $redirects : []; ?>
        <?php if (!empty($redirectRows)): ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 13px; text-align: left;">
                    <thead>
                        <tr style="border-bottom: 1px solid rgba(255,255,255,0.08); color: #94a3b8; font-size: 11px; text-transform: uppercase;">
                            <th style="padding: 8px 10px;">Origem</th>
                            <th style="padding: 8px 10px;">Destino</th>
                            <th style="padding: 8px 10px;">Tipo</th>
                            <th style="padding: 8px 10px;">Hits</th>
                            <th style="padding: 8px 10px; text-align: right;">Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($redirectRows as $r): ?>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.04);">
                                <td style="padding: 10px; color: #f8fafc; font-family: monospace;"><?= htmlspecialchars((string)$r['source_path'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td style="padding: 10px; color: #38bdf8; font-family: monospace;"><?= htmlspecialchars((string)$r['target_url'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td style="padding: 10px;">
                                    <span style="background: rgba(56, 189, 248, 0.14); color: #38bdf8; padding: 2px 8px; border-radius: 10px; font-size: 11px; font-weight: 700;">
                                        <?= (int)$r['status_code'] ?>
                                    </span>
                                </td>
                                <td style="padding: 10px; color: #cbd5e1;"><?= (int)$r['hits'] ?></td>
                                <td style="padding: 10px; text-align: right;">
                                    <form action="<?= $baseUrl ?>/admin/seo/redirects/delete" method="POST" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" style="background: rgba(239, 68, 68, 0.14); border: 1px solid rgba(239, 68, 68, 0.35); color: #f87171; padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 600; cursor: pointer;">
                                            Remover
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p style="font-size: 13px; color: #94a3b8; margin: 0;">Nenhuma regra de redirecionamento cadastrada ainda.</p>
        <?php endif; ?>
    </div>

</div>

<!-- MODAL EXECUTAR AUDITORIA -->
<div id="audit_modal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.75); backdrop-filter: blur(4px); z-index: 9999; align-items: center; justify-content: center;">
    <div style="background: #0f172a; border: 1px solid rgba(255,255,255,0.15); border-radius: 14px; max-width: 480px; width: 90%; padding: 26px; box-shadow: 0 10px 40px rgba(0,0,0,0.6);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
            <h3 style="margin: 0; font-size: 18px; font-weight: 700; color: #fff;">Executar Nova Auditoria</h3>
            <button type="button" onclick="closeAuditModal()" style="background: none; border: none; color: #94a3b8; font-size: 20px; cursor: pointer;">&times;</button>
        </div>

        <form id="seo_audit_form" action="<?= $baseUrl ?>/admin/seo/audit" method="POST" onsubmit="return submitGoogleAuditAjax(event, this)">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

            <div style="margin-bottom: 16px;">
                <label style="display: block; font-size: 13px; font-weight: 600; color: #cbd5e1; margin-bottom: 6px;">URL para Análise</label>
                <input type="url" id="audit_target_url" name="url" value="<?= htmlspecialchars($defaultUrl, ENT_QUOTES, 'UTF-8') ?>" required style="width: 100%; background: #06090e; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 10px 12px; color: #fff; font-size: 13px; box-sizing: border-box;">
                <div style="display: flex; gap: 6px; flex-wrap: wrap; margin-top: 6px;">
                    <button type="button" onclick="document.getElementById('audit_target_url').value=<?= htmlspecialchars(json_encode($defaultUrl), ENT_QUOTES, 'UTF-8') ?>" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 3px 8px; border-radius: 4px; font-size: 11px; cursor: pointer;">🏠 Home</button>
                    <button type="button" onclick="document.getElementById('audit_target_url').value=<?= htmlspecialchars(json_encode(rtrim($defaultUrl, '/') . '/loja'), ENT_QUOTES, 'UTF-8') ?>" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 3px 8px; border-radius: 4px; font-size: 11px; cursor: pointer;">🛍️ Loja</button>
                    <button type="button" onclick="document.getElementById('audit_target_url').value=<?= htmlspecialchars(json_encode(rtrim($defaultUrl, '/') . '/cursos'), ENT_QUOTES, 'UTF-8') ?>" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 3px 8px; border-radius: 4px; font-size: 11px; cursor: pointer;">🎓 Cursos</button>
                </div>
                <span style="font-size: 11px; color: #94a3b8; display: block; margin-top: 4px;">Padrão detectado: <?= htmlspecialchars($defaultUrl, ENT_QUOTES, 'UTF-8') ?></span>
            </div>

            <div style="margin-bottom: 22px;">
                <label style="display: block; font-size: 13px; font-weight: 600; color: #cbd5e1; margin-bottom: 6px;">Dispositivo / Estratégia</label>
                <select name="strategy" style="width: 100%; background: #06090e; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 10px 12px; color: #fff; font-size: 13px; box-sizing: border-box;">
                    <option value="both" selected>📱 Mobile + 💻 Desktop (Ambos)</option>
                    <option value="mobile">📱 Somente Mobile (Celular)</option>
                    <option value="desktop">💻 Somente Desktop (Computador)</option>
                </select>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" onclick="closeAuditModal()" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 10px 16px; border-radius: 6px; font-size: 13px; cursor: pointer;">
                    Cancelar
                </button>
                <button type="submit" id="btn_submit_audit" style="background: linear-gradient(135deg, #0ea5e9 0%, #2563eb 100%); color: #fff; border: none; padding: 10px 20px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer;">
                    🚀 Iniciar Auditoria
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openAuditModal() {
    var m = document.getElementById('audit_modal');
    if (m) m.style.display = 'flex';
}

function closeAuditModal() {
    var m = document.getElementById('audit_modal');
    if (m) m.style.display = 'none';
}

function showLoadingState(form) {
    var btn = document.getElementById('btn_submit_audit');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '⏳ Auditando via Google... Aguarde.';
    }
}

function resetLoadingState() {
    var btn = document.getElementById('btn_submit_audit');
    if (btn) {
        btn.disabled = false;
        btn.innerHTML = '🚀 Iniciar Auditoria';
    }
}

function submitGoogleAuditAjax(event, form) {
    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
    }
    showLoadingState(form);

    var formData = new FormData(form);
    fetch(form.action, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
        },
        body: formData
    })
    .then(function(res) {
        return res.json().catch(function() {
            return { success: false, message: 'Resposta inesperada do servidor (HTTP ' + res.status + ').' };
        });
    })
    .then(function(data) {
        closeAuditModal();
        resetLoadingState();
        if (data && data.success) {
            showSeoToast((data.message || 'Auditoria Google PageSpeed executada com sucesso!') + ' Buscando relatórios atualizados...', true);
            setTimeout(function() {
                window.location.href = window.location.pathname + '?updated=' + Date.now();
            }, 700);
        } else {
            showSeoToast((data && data.message) ? data.message : 'Falha ao consultar a API do Google PageSpeed.', false);
        }
    })
    .catch(function() {
        closeAuditModal();
        resetLoadingState();
        showSeoToast('Erro de comunicação ao executar a auditoria do Google PageSpeed.', false);
    });

    return false;
}

function copyAiPrompt() {
    var txt = document.getElementById('ai_prompt_text');
    var btn = document.getElementById('copy_btn');
    if (txt) {
        txt.select();
        txt.setSelectionRange(0, 99999);
        navigator.clipboard.writeText(txt.value).then(function() {
            if (btn) {
                btn.innerHTML = '✓ Copiado!';
                setTimeout(function() { btn.innerHTML = '📋 Copiar Prompt'; }, 2000);
            }
        });
    }
}

function showSeoToast(message, isSuccess) {
    var toast = document.getElementById('seo_inline_toast');
    if (toast) {
        toast.style.display = 'flex';
        toast.style.background = isSuccess ? 'rgba(16, 185, 129, 0.15)' : 'rgba(239, 68, 68, 0.15)';
        toast.style.border = isSuccess ? '1px solid rgba(16, 185, 129, 0.4)' : '1px solid rgba(239, 68, 68, 0.4)';
        toast.style.color = isSuccess ? '#10b981' : '#f87171';
        toast.innerHTML = '<div></div><button type="button" onclick="this.parentElement.style.display=\'none\'" style="background:none;border:none;color:inherit;cursor:pointer;font-size:16px;margin-left:12px;">&times;</button>';
        toast.firstChild.textContent = message;
    }

    var floating = document.getElementById('seo_floating_toast');
    if (!floating) {
        floating = document.createElement('div');
        floating.id = 'seo_floating_toast';
        floating.style.cssText = 'position:fixed;top:20px;right:20px;z-index:10050;max-width:460px;padding:14px 18px;border-radius:10px;font-size:13.5px;line-height:1.45;display:flex;align-items:flex-start;justify-content:space-between;gap:12px;box-shadow:0 12px 32px rgba(0,0,0,0.45);backdrop-filter:blur(8px);';
        document.body.appendChild(floating);
    }
    floating.style.display = 'flex';
    floating.style.background = isSuccess ? 'rgba(6, 78, 59, 0.96)' : 'rgba(127, 29, 29, 0.96)';
    floating.style.border = isSuccess ? '1px solid rgba(16, 185, 129, 0.6)' : '1px solid rgba(248, 113, 113, 0.6)';
    floating.style.color = '#f8fafc';
    floating.innerHTML = '<div></div><button type="button" onclick="this.parentElement.style.display=\'none\'" style="background:none;border:none;color:#f8fafc;cursor:pointer;font-size:18px;line-height:1;padding:0;">&times;</button>';
    floating.firstChild.textContent = message;

    if (window._seoToastTimer) clearTimeout(window._seoToastTimer);
    window._seoToastTimer = setTimeout(function() {
        if (floating) floating.style.display = 'none';
    }, isSuccess ? 4000 : 12000);
}

function clearSeoAssetCache() {
    var btn = document.getElementById('btn_clear_seo_cache');
    var label = document.getElementById('seo_cache_label');
    if (btn) btn.disabled = true;
    if (label) label.textContent = 'Limpando cache...';

    var formData = new FormData();
    formData.append('csrf_token', <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);

    fetch(<?= json_encode($baseUrl . '/admin/seo/clear-cache', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
        },
        body: formData
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (data && data.success) {
            showSeoToast(data.message || 'Cache limpo com sucesso!', true);
            if (label && data.stats) {
                label.textContent = 'Limpar Cache (' + (data.stats.file_count || 0) + ' arq • ' + (data.stats.formatted_size || '0 B') + ')';
            }
        } else {
            showSeoToast((data && data.message) ? data.message : 'Não foi possível limpar o cache.', false);
            if (label) label.textContent = 'Limpar Cache';
        }
    })
    .catch(function() {
        showSeoToast('Erro de comunicação ao limpar o cache de assets.', false);
        if (label) label.textContent = 'Limpar Cache';
    })
    .finally(function() {
        if (btn) btn.disabled = false;
    });
}

(function animateSeoGauges() {
    var apply = function() {
        requestAnimationFrame(function() {
            document.querySelectorAll('.seo-gauge-arc[data-target-offset]').forEach(function(arc) {
                arc.style.strokeDashoffset = arc.getAttribute('data-target-offset');
            });
        });
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', apply);
    } else {
        apply();
    }
})();
</script>
