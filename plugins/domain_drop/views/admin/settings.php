<?php
/**
 * View Administrativa: Configurações do Hub DomainDrop
 *
 * @var array<string, mixed> $config
 * @var float $rate
 * @var string $csrfToken
 * @var string $baseUrl
 * @var string|null $flashType
 * @var string|null $flashMsg
 */
?>
<div class="domain-drop-settings" style="max-width: 900px; margin: 0 auto;">

    <!-- Top Header & Breadcrumbs -->
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 15px;">
        <div>
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
                <a href="<?= $baseUrl ?>/admin/dropship" style="color: var(--text-muted, #94a3b8); text-decoration: none; font-size: 13px; display: inline-flex; align-items: center; gap: 4px;">
                    <i class="fas fa-satellite-dish"></i> DomainDrop
                </a>
                <span style="color: var(--text-muted, #94a3b8); font-size: 12px;">/</span>
                <span style="color: #ff4747; font-size: 13px; font-weight: 600;">Configurações</span>
            </div>
            <h1 style="margin: 0; font-size: 26px; font-weight: 700; color: #fff; display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-sliders-h" style="color: #ff4747;"></i>
                Configurações da API &amp; Conexão AliExpress
            </h1>
            <p style="margin: 6px 0 0 0; color: var(--text-muted, #94a3b8); font-size: 13px;">
                Gerenciamento de credenciais oficiais do AliExpress Open Platform e conectividade do Gateway.
            </p>
        </div>

        <div>
            <a href="<?= $baseUrl ?>/admin/dropship" class="btn" style="background: rgba(255,255,255,0.06); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;">
                <i class="fas fa-arrow-left"></i> Voltar ao Catálogo
            </a>
        </div>
    </div>

    <!-- Flash Alerts -->
    <?php if (!empty($flashMsg) && $flashType === 'error'): ?>
        <div style="background: rgba(220,50,50,0.15); border: 1px solid #dc3232; color: #ff8080; padding: 14px 18px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-exclamation-circle" style="font-size: 18px;"></i> <?= htmlspecialchars((string)$flashMsg) ?>
        </div>
    <?php elseif (!empty($flashMsg) && $flashType === 'success'): ?>
        <div style="background: rgba(40,167,69,0.15); border: 1px solid #28a745; color: #5cd67d; padding: 14px 18px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-check-circle" style="font-size: 18px;"></i> <?= htmlspecialchars((string)$flashMsg) ?>
        </div>
    <?php endif; ?>

    <?php
    // Variáveis analíticas de telemetria e validade
    $nowTs = time();
    $atExpiresAt = (int)($config['access_token_expires_at'] ?? 0);
    $hasAccessToken = trim((string)($config['access_token'] ?? '')) !== '';
    $atRemaining = $atExpiresAt > 0 ? max(0, $atExpiresAt - $nowTs) : 0;
    $atDays = (int)floor($atRemaining / 86400);
    $atHours = (int)floor(($atRemaining % 86400) / 3600);
    $atMinutes = (int)floor(($atRemaining % 3600) / 60);

    $rtExpiresAt = (int)($config['refresh_token_expires_at'] ?? 0);
    $rtRemaining = $rtExpiresAt > 0 ? max(0, $rtExpiresAt - $nowTs) : 0;
    $rtDays = (int)floor($rtRemaining / 86400);

    $tokenState = 'missing';
    if ($hasAccessToken) {
        if ($atExpiresAt <= 0) {
            $tokenState = 'manual';
        } elseif ($atRemaining > 0) {
            $tokenState = 'active';
        } else {
            $tokenState = 'expired';
        }
    }

    $requestsUsed = (int)($apiUsage['requests_this_month'] ?? 0);
    $requestsTotal = (int)($apiUsage['requests_total'] ?? $requestsUsed);
    $quotaLimit = max(1, (int)($apiUsage['monthly_quota_limit'] ?? 1000000));
    $pctUsed = (float)($apiUsage['percentage_used'] ?? (($requestsUsed / $quotaLimit) * 100));
    $pctFree = (float)($apiUsage['percentage_available'] ?? max(0.0, 100.0 - $pctUsed));
    $lastRequestAt = isset($apiUsage['last_request_at']) && is_numeric($apiUsage['last_request_at']) ? (int)$apiUsage['last_request_at'] : 0;

    if ($requestsUsed > 0 && $pctUsed < 0.01) {
        $pctUsedFormatted = number_format($pctUsed, 4, ',', '.');
        $pctFreeFormatted = number_format($pctFree, 4, ',', '.');
    } else {
        $pctUsedFormatted = number_format($pctUsed, 2, ',', '.');
        $pctFreeFormatted = number_format($pctFree, 2, ',', '.');
    }

    // Ciclos Operacionais (usa dados oficiais de ProductMiningService quando injetados)
    $dailyEnabled = is_array($dailyCycleInfo ?? null)
        ? (bool)($dailyCycleInfo['auto_sync_enabled'] ?? true)
        : (!isset($config['auto_sync_enabled']) || !empty($config['auto_sync_enabled']));
    $lastDaily = is_array($dailyCycleInfo ?? null)
        ? (int)($dailyCycleInfo['last_cycle_at'] ?? 0)
        : (int)($config['last_daily_cycle_at'] ?? 0);
    $nextDailySec = is_array($dailyCycleInfo ?? null)
        ? (int)($dailyCycleInfo['seconds_remaining'] ?? 0)
        : ($lastDaily > 0 ? max(0, 86400 - ($nowTs - $lastDaily)) : 0);
    $dailyIsDue = is_array($dailyCycleInfo ?? null)
        ? (bool)($dailyCycleInfo['is_due'] ?? ($nextDailySec === 0))
        : ($nextDailySec === 0);
    $dailyLastDate = $lastDaily > 0 ? date('d/m/Y H:i', $lastDaily) : 'Nunca executado';
    $dailyH = (int)floor($nextDailySec / 3600);
    $dailyM = (int)floor(($nextDailySec % 3600) / 60);
    $dailyS = (int)($nextDailySec % 60);

    $priceEnabled = is_array($priceSyncInfo ?? null)
        ? (bool)($priceSyncInfo['auto_sync_enabled'] ?? true)
        : (!isset($config['price_sync_enabled']) || !empty($config['price_sync_enabled']));
    $syncHours = max(1, (int)($config['price_sync_interval_hours'] ?? 6));
    $lastPriceSync = is_array($priceSyncInfo ?? null)
        ? (int)($priceSyncInfo['last_sync_at'] ?? 0)
        : (int)($config['last_price_sync_at'] ?? 0);
    $nextPriceSec = is_array($priceSyncInfo ?? null)
        ? (int)($priceSyncInfo['seconds_remaining'] ?? 0)
        : ($lastPriceSync > 0 ? max(0, ($syncHours * 3600) - ($nowTs - $lastPriceSync)) : 0);
    $priceIsDue = is_array($priceSyncInfo ?? null)
        ? (bool)($priceSyncInfo['is_due'] ?? ($nextPriceSec === 0))
        : ($nextPriceSec === 0);
    $priceLastDate = $lastPriceSync > 0 ? date('d/m/Y H:i', $lastPriceSync) : 'Nunca executado';
    $priceH = (int)floor($nextPriceSec / 3600);
    $priceM = (int)floor(($nextPriceSec % 3600) / 60);
    $priceS = (int)($nextPriceSec % 60);
    ?>

    <!-- Painel Executivo: Telemetria de Quota, Token e Ciclos Operacionais -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(270px, 1fr)); gap: 18px; margin-bottom: 24px;">

        <!-- Widget 1: Contador Mensal de Requisições (Quota API) -->
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid var(--border, rgba(255,255,255,0.15)); border-radius: 8px; padding: 20px; box-shadow: 0 4px 16px rgba(0,0,0,0.2);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; gap: 6px; flex-wrap: wrap;">
                <span style="font-size: 13px; font-weight: 700; color: #fff; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-chart-line" style="color: #45f3ff;"></i> Requisições da API
                </span>
                <div style="display: flex; align-items: center; gap: 6px;">
                    <span id="ddQuotaUsedBadge" style="font-size: 11px; font-weight: 700; color: #45f3ff; background: rgba(69,243,255,0.12); border: 1px solid rgba(69,243,255,0.3); padding: 2px 8px; border-radius: 10px;">
                        <?= $pctUsedFormatted ?>% Usado
                    </span>
                    <span id="ddQuotaFreeBadge" style="font-size: 11px; font-weight: 700; color: #4ade80; background: rgba(34,197,94,0.15); border: 1px solid rgba(34,197,94,0.3); padding: 2px 8px; border-radius: 10px;">
                        <?= $pctFreeFormatted ?>% Livre
                    </span>
                </div>
            </div>

            <div style="display: flex; align-items: baseline; gap: 8px; margin-bottom: 4px; flex-wrap: wrap;">
                <div id="ddQuotaCount" style="font-size: 24px; font-weight: 800; color: #fff; font-family: monospace;">
                    <?= number_format($requestsUsed, 0, ',', '.') ?> <span style="font-size: 14px; font-weight: 500; color: #94a3b8;">/ <?= number_format($quotaLimit, 0, ',', '.') ?></span>
                </div>
                <span id="ddQuotaPctLabel" style="font-size: 15px; font-weight: 700; color: #45f3ff; font-family: monospace;">
                    (<?= $pctUsedFormatted ?>%)
                </span>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: center; font-size: 11px; color: #94a3b8; margin-bottom: 8px;">
                <span>Cota oficial do mês (<?= htmlspecialchars((string)($apiUsage['current_month'] ?? date('Y-m'))) ?>)</span>
                <span id="ddQuotaPctOf" style="color: #60a5fa; font-weight: 600; font-family: monospace;"><?= $pctUsedFormatted ?>% de 100%</span>
            </div>

            <!-- Barra de Progresso Visual (0% a 100%) -->
            <div style="width: 100%; height: 10px; background: rgba(255,255,255,0.08); border-radius: 5px; overflow: hidden; margin-bottom: 8px; border: 1px solid rgba(255,255,255,0.05); position: relative;">
                <div id="ddQuotaBar" style="width: <?= $requestsUsed > 0 ? min(100.0, max(2.0, $pctUsed)) : 0 ?>%; height: 100%; background: linear-gradient(90deg, #45f3ff 0%, #10b981 100%); border-radius: 5px; box-shadow: 0 0 10px rgba(69,243,255,0.4); transition: width 0.4s ease;"></div>
            </div>

            <div style="font-size: 11px; color: #94a3b8; display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap;">
                <span>Total histórico: <strong id="ddQuotaTotal" style="color: #fff;"><?= number_format($requestsTotal, 0, ',', '.') ?></strong></span>
                <span style="color: <?= $pctUsed >= 85 ? '#f87171' : '#4ade80' ?>; font-weight: 600;"><i class="fas fa-shield-alt"></i> <?= $pctUsed >= 85 ? 'Atenção à Cota' : 'Quota Saudável' ?></span>
            </div>
            <div id="ddQuotaLastReq" style="font-size: 10px; color: #64748b; margin-top: 6px;">
                Última requisição: <?= $lastRequestAt > 0 ? date('d/m/Y H:i:s', $lastRequestAt) : 'Nenhuma registrada ainda' ?>
            </div>
        </div>

        <!-- Widget 2: Validade do Access Token & Renovação Automática -->
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid var(--border, rgba(255,255,255,0.15)); border-radius: 8px; padding: 20px; box-shadow: 0 4px 16px rgba(0,0,0,0.2);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                <span style="font-size: 13px; font-weight: 700; color: #fff; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-key" style="color: #f97316;"></i> Validade do Token
                </span>
                <?php if ($tokenState === 'active'): ?>
                    <span style="font-size: 11px; font-weight: 700; color: #4ade80; background: rgba(34,197,94,0.15); border: 1px solid rgba(34,197,94,0.3); padding: 2px 8px; border-radius: 10px;">
                        🟢 Ativo
                    </span>
                <?php elseif ($tokenState === 'manual'): ?>
                    <span style="font-size: 11px; font-weight: 700; color: #38bdf8; background: rgba(56,189,248,0.15); border: 1px solid rgba(56,189,248,0.3); padding: 2px 8px; border-radius: 10px;">
                        🔵 Manual
                    </span>
                <?php elseif ($tokenState === 'expired'): ?>
                    <span style="font-size: 11px; font-weight: 700; color: #f87171; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.3); padding: 2px 8px; border-radius: 10px;">
                        🔴 Expirado
                    </span>
                <?php else: ?>
                    <span style="font-size: 11px; font-weight: 700; color: #f59e0b; background: rgba(245,158,11,0.15); border: 1px solid rgba(245,158,11,0.3); padding: 2px 8px; border-radius: 10px;">
                        ⚠️ Pendente
                    </span>
                <?php endif; ?>
            </div>

            <?php if ($tokenState === 'active'): ?>
                <div id="ddTokenCountdown" data-remaining="<?= $atRemaining ?>" style="font-size: 24px; font-weight: 800; color: #fff; margin-bottom: 4px; font-family: monospace;">
                    <?= $atDays ?><span style="font-size: 14px; font-weight: 600; color: #94a3b8;">d</span>
                    <?= $atHours ?><span style="font-size: 14px; font-weight: 600; color: #94a3b8;">h</span>
                    <?= $atMinutes ?><span style="font-size: 14px; font-weight: 600; color: #94a3b8;">m</span>
                </div>

                <div style="font-size: 11px; color: #94a3b8; margin-bottom: 10px;">
                    Expira em <?= date('d/m/Y \à\s H:i', $atExpiresAt) ?>
                    <?php if ($rtDays > 0): ?>
                        • Refresh: <strong style="color: #cbd5e1;"><?= $rtDays ?>d</strong>
                    <?php endif; ?>
                </div>

                <div style="background: rgba(34,197,94,0.08); border: 1px solid rgba(34,197,94,0.25); border-radius: 6px; padding: 7px 10px; font-size: 11px; color: #4ade80; display: flex; align-items: center; gap: 7px;">
                    <i class="fas fa-sync-alt fa-spin"></i>
                    <span>Renovação automática ativa (30 min antes)</span>
                </div>
            <?php elseif ($tokenState === 'manual'): ?>
                <div style="font-size: 15px; font-weight: 700; color: #38bdf8; margin-bottom: 6px;">
                    Token configurado manualmente
                </div>
                <div style="font-size: 12px; color: #94a3b8; margin-bottom: 10px; line-height: 1.45;">
                    O Access Token está salvo. Para exibir a contagem regressiva de validade e ativar a renovação automática, conecte via OAuth2 abaixo.
                </div>
            <?php elseif ($tokenState === 'expired'): ?>
                <div style="font-size: 15px; font-weight: 700; color: #f87171; margin-bottom: 6px;">
                    Token Expirado
                </div>
                <div style="font-size: 12px; color: #fca5a5; margin-bottom: 10px;">
                    Venceu em <?= date('d/m/Y \à\s H:i', $atExpiresAt) ?>. Clique em Conectar via OAuth2 abaixo para renovar.
                </div>
            <?php else: ?>
                <div style="font-size: 15px; font-weight: 700; color: #f59e0b; margin-bottom: 8px;">
                    Token não configurado
                </div>
                <div style="font-size: 12px; color: #94a3b8; margin-bottom: 12px;">
                    Clique no botão de conexão OAuth2 abaixo para autenticar.
                </div>
            <?php endif; ?>
        </div>

        <!-- Widget 3: Harmonização de Ciclos (Sentinela vs Ofertas 24h) -->
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid var(--border, rgba(255,255,255,0.15)); border-radius: 8px; padding: 20px; box-shadow: 0 4px 16px rgba(0,0,0,0.2);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                <span style="font-size: 13px; font-weight: 700; color: #fff; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-clock" style="color: #FFE082;"></i> Ciclos Operacionais
                </span>
                <span style="font-size: 11px; font-weight: 700; color: #38bdf8; background: rgba(56,189,248,0.15); border: 1px solid rgba(56,189,248,0.3); padding: 2px 8px; border-radius: 10px;">
                    <?= ($dailyEnabled && $priceEnabled) ? 'Harmonizados' : 'Parcial' ?>
                </span>
            </div>

            <!-- Ciclo 24 Horas -->
            <div style="margin-bottom: 10px; padding-bottom: 8px; border-bottom: 1px solid rgba(255,255,255,0.07);">
                <div style="display: flex; justify-content: space-between; align-items: center; font-size: 12px; margin-bottom: 2px;">
                    <span style="color: #FFE082; font-weight: 700;">🔥 Ofertas 24 Horas:</span>
                    <?php if (!$dailyEnabled): ?>
                        <strong style="color: #94a3b8; font-size: 11px;">Pausado</strong>
                    <?php elseif ($dailyIsDue): ?>
                        <strong style="color: #4ade80; font-size: 11px;">Pronto p/ executar</strong>
                    <?php else: ?>
                        <strong id="ddDailyCountdown" data-remaining="<?= $nextDailySec ?>" style="color: #fff; font-family: monospace;"><?= sprintf('%02dh %02dm %02ds', $dailyH, $dailyM, $dailyS) ?></strong>
                    <?php endif; ?>
                </div>
                <div style="font-size: 10px; color: #94a3b8;">
                    Última execução: <span style="color: #cbd5e1;"><?= htmlspecialchars($dailyLastDate) ?></span>
                </div>
            </div>

            <!-- Sentinela de Preços -->
            <div>
                <div style="display: flex; justify-content: space-between; align-items: center; font-size: 12px; margin-bottom: 2px;">
                    <span style="color: #38bdf8; font-weight: 700;">🛡️ Sentinela (<?= $syncHours ?>h):</span>
                    <?php if (!$priceEnabled): ?>
                        <strong style="color: #94a3b8; font-size: 11px;">Pausado</strong>
                    <?php elseif ($priceIsDue): ?>
                        <strong style="color: #4ade80; font-size: 11px;">Pronto p/ executar</strong>
                    <?php else: ?>
                        <strong id="ddPriceCountdown" data-remaining="<?= $nextPriceSec ?>" style="color: #fff; font-family: monospace;"><?= sprintf('%02dh %02dm %02ds', $priceH, $priceM, $priceS) ?></strong>
                    <?php endif; ?>
                </div>
                <div style="font-size: 10px; color: #94a3b8;">
                    Última execução: <span style="color: #cbd5e1;"><?= htmlspecialchars($priceLastDate) ?></span>
                </div>
            </div>
        </div>

    </div>

    <!-- Live Test Connection Card -->
    <div id="aliexpressConnCard" style="background: var(--bg-panel, #1d2327); border: 1px solid var(--border, rgba(255,255,255,0.15)); border-radius: 8px; padding: 20px 24px; margin-bottom: 24px; box-shadow: 0 4px 16px rgba(0,0,0,0.2);">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
            <div style="display: flex; align-items: center; gap: 14px;">
                <div id="connIconBadge" style="width: 44px; height: 44px; border-radius: 50%; background: rgba(69,243,255,0.15); border: 1px solid rgba(69,243,255,0.3); display: flex; align-items: center; justify-content: center; color: #45f3ff; font-size: 20px; flex-shrink: 0;">
                    <i class="fas fa-satellite-dish"></i>
                </div>
                <div>
                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 3px;">
                        <span id="connTitle" style="color: #fff; font-weight: 700; font-size: 15px;">Diagnóstico do Servidor AliExpress</span>
                        <span id="connBadge" style="background: rgba(255,255,255,0.1); color: #cbd5e1; padding: 2px 8px; border-radius: 10px; font-size: 11px; font-weight: 600; text-transform: uppercase;">Pronto para Testar</span>
                    </div>
                    <div id="connSubtext" style="color: var(--text-muted, #94a3b8); font-size: 12px;">
                        Gateway Oficial: <code style="color: #45f3ff;">api-sg.aliexpress.com/sync</code> • Protocolo: HMAC-SHA256 • App: <?= htmlspecialchars((string)($config['app_key'] ?? '558628')) ?>
                    </div>
                </div>
            </div>

            <button type="button" id="btnTestAliExpressConn" style="background: linear-gradient(135deg, #45f3ff 0%, #0099ff 100%); color: #0b0f17; border: none; padding: 10px 20px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(69,243,255,0.25); transition: all 0.2s ease;">
                <i class="fas fa-bolt"></i> Testar Conexão com o Servidor
            </button>
        </div>

        <!-- Live Result Banner -->
        <div id="connResultBox" style="display: none; margin-top: 16px; padding: 14px 18px; border-radius: 6px; font-size: 13px; line-height: 1.5;"></div>
    </div>

    <!-- Main Settings Form -->
    <form action="<?= $baseUrl ?>/admin/dropship/settings" method="POST" style="background: var(--bg-panel, #1d2327); border: 1px solid var(--border, rgba(255,255,255,0.1)); border-radius: 8px; padding: 26px;">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

        <h3 style="margin: 0 0 18px 0; font-size: 16px; font-weight: 600; color: #fff; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 10px;">
            <i class="fas fa-key" style="color: #ff4747; margin-right: 6px;"></i> Credenciais da Aplicação (AliExpress Open Platform)
        </h3>

        <div style="margin-bottom: 18px;">
            <label style="display: block; font-size: 13px; font-weight: 500; color: #fff; margin-bottom: 6px;">
                AppKey
            </label>
            <input type="text" name="app_key" value="<?= htmlspecialchars((string)($config['app_key'] ?? '558628')) ?>" required style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 10px 14px; border-radius: 6px; font-size: 13px; box-sizing: border-box; font-family: monospace;">
            <span style="font-size: 11px; color: var(--text-muted, #94a3b8); display: block; margin-top: 4px;">
                Identificador da sua aplicação no painel openservice.aliexpress.com.
            </span>
        </div>

        <div style="margin-bottom: 18px;">
            <label style="display: block; font-size: 13px; font-weight: 500; color: #fff; margin-bottom: 6px;">
                App Secret
            </label>
            <?php
            $rawSecret = trim((string)($config['app_secret'] ?? ''));
            $maskedSecret = $rawSecret !== '' ? ('••••••••••••••••' . substr($rawSecret, -4)) : '';
            ?>
            <div style="display: flex; align-items: stretch;">
                <input type="password" id="input_app_secret" name="app_secret" value="<?= htmlspecialchars($maskedSecret, ENT_QUOTES, 'UTF-8') ?>" placeholder="Cole seu App Secret aqui" style="flex: 1; min-width: 0; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); border-right: none; border-top-left-radius: 6px; border-bottom-left-radius: 6px; border-top-right-radius: 0; border-bottom-right-radius: 0; color: #fff; padding: 10px 14px; font-size: 13px; box-sizing: border-box; font-family: monospace;">
                <button type="button" onclick="ddToggleSecret('input_app_secret', this)" style="background: rgba(255,255,255,0.06); border: 1px solid var(--border, rgba(255,255,255,0.15)); border-left: 1px solid rgba(255,255,255,0.08); border-top-right-radius: 6px; border-bottom-right-radius: 6px; border-top-left-radius: 0; border-bottom-left-radius: 0; padding: 0 14px; cursor: pointer; font-size: 17px; display: inline-flex; align-items: center; justify-content: center; color: #cbd5e1; transition: background 0.15s ease;" onmouseover="this.style.background='rgba(255,255,255,0.12)'" onmouseout="this.style.background='rgba(255,255,255,0.06)'" title="Revelar ou ocultar App Secret" aria-label="Mostrar ou ocultar chave">👁️</button>
            </div>
            <span style="font-size: 11px; color: var(--text-muted, #94a3b8); display: block; margin-top: 4px;">
                Armazenado com segurança e mascarado (protegido contra vazamento). Deixe o valor mascarado para manter o atual, ou cole um novo App Secret.
            </span>
        </div>

        <div style="margin-bottom: 18px;">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 6px;">
                <label style="font-size: 13px; font-weight: 500; color: #fff; margin: 0;">
                    Access Token OAuth2 (Sessão do Dropshipper)
                </label>
                <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/admin/dropship/oauth/authorize" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 6px; background: linear-gradient(135deg, #f97316 0%, #ea580c 100%); color: #fff; font-size: 12px; font-weight: 700; text-decoration: none; box-shadow: 0 2px 8px rgba(249, 115, 22, 0.35);">
                    🔗 Conectar Conta AliExpress (OAuth2)
                </a>
            </div>
            <?php
            $rawAccessToken = trim((string)($config['access_token'] ?? ''));
            $maskedAccessToken = $rawAccessToken !== '' ? ('••••••••••••••••' . substr($rawAccessToken, -4)) : '';
            ?>
            <div style="display: flex; align-items: stretch;">
                <input type="password" id="input_access_token" name="access_token" value="<?= htmlspecialchars($maskedAccessToken, ENT_QUOTES, 'UTF-8') ?>" placeholder="Cole o Access Token ou clique em Conectar Conta AliExpress (OAuth2)" style="flex: 1; min-width: 0; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); border-right: none; border-top-left-radius: 6px; border-bottom-left-radius: 6px; border-top-right-radius: 0; border-bottom-right-radius: 0; color: #fff; padding: 10px 14px; font-size: 13px; box-sizing: border-box; font-family: monospace;">
                <button type="button" onclick="ddToggleSecret('input_access_token', this)" style="background: rgba(255,255,255,0.06); border: 1px solid var(--border, rgba(255,255,255,0.15)); border-left: 1px solid rgba(255,255,255,0.08); border-top-right-radius: 6px; border-bottom-right-radius: 6px; border-top-left-radius: 0; border-bottom-left-radius: 0; padding: 0 14px; cursor: pointer; font-size: 17px; display: inline-flex; align-items: center; justify-content: center; color: #cbd5e1; transition: background 0.15s ease;" onmouseover="this.style.background='rgba(255,255,255,0.12)'" onmouseout="this.style.background='rgba(255,255,255,0.06)'" title="Revelar ou ocultar Access Token" aria-label="Mostrar ou ocultar token">👁️</button>
            </div>
            <?php
            $oauthIsHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
                || (int)($_SERVER['SERVER_PORT'] ?? 80) === 443;
            $oauthScheme = $oauthIsHttps ? 'https' : 'http';
            $oauthHost = (string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost'));
            $oauthCallbackDisplay = (str_starts_with($baseUrl, 'http://') || str_starts_with($baseUrl, 'https://'))
                ? rtrim($baseUrl, '/') . '/admin/dropship/callback'
                : ($oauthScheme . '://' . $oauthHost . $baseUrl . '/admin/dropship/callback');
            ?>
            <span style="font-size: 11px; color: var(--text-muted, #94a3b8); display: block; margin-top: 6px; line-height: 1.5;">
                Cadastre no App Console do AliExpress (<strong>Callback URL</strong>): <code style="color: #45f3ff; user-select: all;"><?= htmlspecialchars($oauthCallbackDisplay, ENT_QUOTES, 'UTF-8') ?></code>
            </span>
        </div>

        <div style="margin-bottom: 24px;">
            <label style="display: block; font-size: 13px; font-weight: 500; color: #fff; margin-bottom: 6px;">
                Gateway Oficial da API (AliExpress IOP)
            </label>
            <input type="text" readonly value="https://api-sg.aliexpress.com/sync" style="width: 100%; background: rgba(0,0,0,0.4); border: 1px solid var(--border, rgba(255,255,255,0.1)); color: #94a3b8; padding: 10px 14px; border-radius: 6px; font-size: 13px; box-sizing: border-box; font-family: monospace;">
            <span style="font-size: 11px; color: var(--text-muted, #94a3b8); display: block; margin-top: 4px;">
                Endpoint global HMAC-SHA256 utilizado para sincronização de catálogo, rastreio e pedidos.
            </span>
        </div>

        <div style="margin-bottom: 24px;">
            <label style="display: block; font-size: 13px; font-weight: 500; color: #fff; margin-bottom: 6px;">
                <i class="fas fa-warehouse" style="color: #F0D060; margin-right: 4px;"></i> Entreposto Padrão para Mineração &amp; Rotação 24h
            </label>
            <select name="mining_warehouse_origin" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 10px 14px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                <option value="ALL" <?= (($config['mining_warehouse_origin'] ?? 'ALL') === 'ALL') ? 'selected' : '' ?>>🌐 Global: China (CN) + Brasil (BR) [Recomendado — Máxima Variedade]</option>
                <option value="BR" <?= (($config['mining_warehouse_origin'] ?? '') === 'BR') ? 'selected' : '' ?>>🇧🇷 Apenas Estoque no Brasil (Nacional — Entrega Rápida 3 a 7 dias)</option>
                <option value="CN" <?= (($config['mining_warehouse_origin'] ?? '') === 'CN') ? 'selected' : '' ?>>🇨🇳 Apenas Entrepostos na China (Importação Direta DDP Remessa Conforme)</option>
            </select>
            <span style="font-size: 11px; color: var(--text-muted, #94a3b8); display: block; margin-top: 4px;">
                Define a política padrão de origem de mercadorias. Quando "Global" estiver selecionado, a inteligência de mineração conecta tanto fornecedores centrais da China quanto estoques locais no Brasil, com rota 100% elegível e rastreada para o país.
            </span>
        </div>

        <!-- Controle de Nicho / Departamentos Ativos na Vitrine -->
        <?php
        $deptSvc = new \DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontDepartmentVisibilityService();
        $allDepts = $deptSvc->getAllDepartments();
        $enabledDeptCodes = $deptSvc->getEnabledDepartmentCodes($config);
        $filterCatalogByDepts = $deptSvc->shouldFilterCatalogProducts($config);
        ?>
        <div style="margin: 24px 0; background: rgba(15, 23, 42, 0.72); border: 1px solid rgba(240, 208, 96, 0.28); border-radius: 8px; padding: 20px;">
            <input type="hidden" name="departments_config_submitted" value="1">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px; margin-bottom: 12px;">
                <div>
                    <h4 style="margin: 0 0 4px 0; color: #fff; font-size: 15px; font-weight: 700; display: flex; align-items: center; gap: 8px;">
                        <i class="fas fa-store" style="color: #F0D060;"></i>
                        Departamentos Ativos na Vitrine (Menus &amp; Nicho da Loja)
                    </h4>
                    <p style="margin: 0; color: #94a3b8; font-size: 12px; line-height: 1.5;">
                        Escolha quais categorias aparecem na <strong>barra superior</strong>, no <strong>menu toggle lateral</strong> e no <strong>rodapé</strong> do site. Desmarcar uma categoria <strong>não apaga</strong> seus produtos do banco.
                    </p>
                </div>
                <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                    <button type="button" onclick="ddToggleAllDepts(true)" style="background: rgba(92,214,125,0.14); border: 1px solid rgba(92,214,125,0.35); color: #5cd67d; padding: 5px 10px; border-radius: 5px; font-size: 11px; font-weight: 700; cursor: pointer;">Marcar Todos</button>
                    <button type="button" onclick="ddSelectFashionOnly()" style="background: rgba(240,208,96,0.14); border: 1px solid rgba(240,208,96,0.35); color: #F0D060; padding: 5px 10px; border-radius: 5px; font-size: 11px; font-weight: 700; cursor: pointer;">👗 Só Moda &amp; Roupas</button>
                    <button type="button" onclick="ddToggleAllDepts(false)" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #cbd5e1; padding: 5px 10px; border-radius: 5px; font-size: 11px; font-weight: 600; cursor: pointer;">Limpar</button>
                </div>
            </div>

            <div id="ddDepartmentsGrid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 10px; margin-bottom: 14px;">
                <?php foreach ($allDepts as $deptCode => $deptDto):
                    $isChecked = in_array($deptCode, $enabledDeptCodes, true);
                ?>
                    <label style="display: flex; align-items: center; gap: 10px; background: rgba(0,0,0,0.3); border: 1px solid <?= $isChecked ? 'rgba(240,208,96,0.4)' : 'rgba(255,255,255,0.08)' ?>; border-radius: 6px; padding: 10px 12px; cursor: pointer; font-size: 12.5px; color: #f1f5f9;">
                        <input type="checkbox" class="dd-dept-checkbox" name="enabled_departments[]" value="<?= htmlspecialchars($deptCode, ENT_QUOTES, 'UTF-8') ?>" <?= $isChecked ? 'checked' : '' ?> style="width: 16px; height: 16px; accent-color: #F0D060; cursor: pointer;">
                        <span style="font-size: 16px; line-height: 1;"><?= htmlspecialchars($deptDto->icon, ENT_QUOTES, 'UTF-8') ?></span>
                        <span style="font-weight: 600; line-height: 1.3;"><?= htmlspecialchars($deptDto->name, ENT_QUOTES, 'UTF-8') ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <label style="display: flex; align-items: center; gap: 10px; background: rgba(69,243,255,0.06); border: 1px solid rgba(69,243,255,0.22); border-radius: 6px; padding: 10px 14px; cursor: pointer; font-size: 12.5px; color: #e2e8f0;">
                <input type="checkbox" name="filter_catalog_by_enabled_departments" value="1" <?= $filterCatalogByDepts ? 'checked' : '' ?> style="width: 16px; height: 16px; accent-color: #45f3ff; cursor: pointer;">
                <span><strong>Ocultar também os produtos</strong> de departamentos desabilitados na Home e em <code>/loja</code> (mantendo-os salvos no banco para reativar depois).</span>
            </label>
        </div>

        <script>
        function ddToggleAllDepts(checked) {
            document.querySelectorAll('.dd-dept-checkbox').forEach(function(cb) { cb.checked = !!checked; });
        }
        function ddSelectFashionOnly() {
            var fashionSet = { fashion: true, lingerie: true, fitness: true };
            document.querySelectorAll('.dd-dept-checkbox').forEach(function(cb) { cb.checked = !!fashionSet[cb.value]; });
        }
        </script>

        <!-- Card de Supervisão de Mineração & Proteção de Preços -->
        <?php
        $currentMiningMode = strtolower(trim((string)($config['auto_mining_publish_mode'] ?? 'draft')));
        if (!in_array($currentMiningMode, ['draft', 'published'], true)) {
            $currentMiningMode = 'draft';
        }
        $currentAutoPriceOverwrite = !empty($config['auto_price_overwrite']);
        $blockedDeletedCount = (new \DomainSystem\Plugins\domain_drop\Services\DeletedProductBlocklist())->count();
        ?>
        <div style="margin: 24px 0 20px 0; background: rgba(16, 185, 129, 0.06); border: 1.5px solid rgba(16, 185, 129, 0.3); border-radius: 8px; padding: 20px 24px;">
            <input type="hidden" name="supervision_config_submitted" value="1">
            <h4 style="margin: 0 0 6px 0; color: #fff; font-size: 15px; font-weight: 700; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-user-shield" style="color: #10b981;"></i>
                Fila de Supervisão &amp; Proteção de Preços (Mineração Automática)
            </h4>
            <p style="margin: 0 0 14px 0; font-size: 12.5px; color: #94a3b8; line-height: 1.5;">
                Controla se produtos minerados automaticamente ficam <strong>ocultos em Rascunho</strong> aguardando sua aprovação e impede alterações de preço sem sua revisão.
                <?php if ($blockedDeletedCount > 0): ?>
                    <span style="color: #6ee7b7; font-weight: 700;">🛡️ <?= $blockedDeletedCount ?> produto(s) excluído(s) bloqueado(s) contra re-importação automática.</span>
                <?php endif; ?>
            </p>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; align-items: start;">
                <div>
                    <label for="ddAutoMiningMode" style="display: block; font-size: 12px; font-weight: 700; color: #e2e8f0; margin-bottom: 6px;">Destino de Toda Mineração (Manual e em Massa)</label>
                    <select id="ddAutoMiningMode" name="auto_mining_publish_mode" style="width: 100%; background: #0d1117; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 12px; border-radius: 6px; font-size: 13px;">
                        <option value="draft" <?= $currentMiningMode === 'draft' ? 'selected' : '' ?>>📝 Fila de Supervisão / Rascunho (oculto do site até aprovar — Recomendado)</option>
                        <option value="published" <?= $currentMiningMode === 'published' ? 'selected' : '' ?>>🌐 Publicar automaticamente na vitrine</option>
                    </select>
                </div>
                <div style="padding-top: 22px;">
                    <label style="display: flex; align-items: flex-start; gap: 10px; font-size: 12.5px; color: #e2e8f0; cursor: pointer; line-height: 1.45;">
                        <input type="checkbox" name="auto_price_overwrite" value="1" <?= $currentAutoPriceOverwrite ? 'checked' : '' ?> style="width: 17px; height: 17px; margin-top: 2px;">
                        <span><strong>Permitir alteração automática de preços no sync de 6h</strong><br><span style="font-size: 11.5px; color: #94a3b8;">Desmarcado (recomendado): mantém seus preços revisados intactos e nunca sobrescreve sem sua aprovação.</span></span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Card de Despacho Automático & Auto Pay AliExpress -->
        <?php
        $currentDispatchMode = strtolower(trim((string)($config['dispatch_mode'] ?? 'manual')));
        if (!in_array($currentDispatchMode, ['manual', 'automatic'], true)) {
            $currentDispatchMode = 'manual';
        }
        $currentAlertEmail = trim((string)($config['dispatch_alert_email'] ?? ''));
        ?>
        <div style="margin: 24px 0 20px 0; background: rgba(56, 189, 248, 0.06); border: 1.5px solid rgba(56, 189, 248, 0.3); border-radius: 8px; padding: 20px 24px;">
            <h4 style="margin: 0 0 6px 0; color: #fff; font-size: 15px; font-weight: 700; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-bolt" style="color: #38bdf8;"></i>
                Despacho Automático &amp; Auto Pay no AliExpress
            </h4>
            <p style="margin: 0 0 14px 0; color: #94a3b8; font-size: 12.5px; line-height: 1.5;">
                No modo <strong>Automático</strong>, assim que o Mercado Pago aprovar um pagamento, o DomainDrop cria o pedido no AliExpress com <code>try_to_pay: true</code> (debitando o cartão cadastrado no Auto Pay da sua conta AliExpress). Agende <code>bin/dispatch_orders.php</code> no cron do servidor (a cada 2 min).
            </p>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px;">
                <div>
                    <label for="ddDispatchMode" style="display: block; font-size: 12px; font-weight: 700; color: #e2e8f0; margin-bottom: 6px;">Modo de Despacho</label>
                    <select id="ddDispatchMode" name="dispatch_mode" style="width: 100%; background: #0d1117; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 12px; border-radius: 6px; font-size: 13px;">
                        <option value="manual" <?= $currentDispatchMode === 'manual' ? 'selected' : '' ?>>🛡️ Manual (revisar e clicar em Despachar no painel)</option>
                        <option value="automatic" <?= $currentDispatchMode === 'automatic' ? 'selected' : '' ?>>⚡ Automático + Auto Pay (despachar fila automaticamente após pagamento)</option>
                    </select>
                </div>
                <div>
                    <label for="ddDispatchAlertEmail" style="display: block; font-size: 12px; font-weight: 700; color: #e2e8f0; margin-bottom: 6px;">E-mail de Alerta de Despacho (falha Auto Pay / Estoque)</label>
                    <input id="ddDispatchAlertEmail" type="email" name="dispatch_alert_email" value="<?= htmlspecialchars($currentAlertEmail, ENT_QUOTES, 'UTF-8') ?>" placeholder="ex.: seu-email@dominio.com" style="width: 100%; box-sizing: border-box; background: #0d1117; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 12px; border-radius: 6px; font-size: 13px;">
                </div>
            </div>
        </div>

        <!-- Card de Redirecionamento da Estratégia de Precificação -->
        <div style="margin: 28px 0 20px 0; background: linear-gradient(135deg, rgba(16, 185, 129, 0.08) 0%, rgba(6, 78, 59, 0.15) 100%); border: 1.5px solid rgba(16, 185, 129, 0.35); border-radius: 8px; padding: 20px 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
            <div style="display: flex; align-items: center; gap: 14px; max-width: 580px;">
                <div style="width: 44px; height: 44px; border-radius: 8px; background: rgba(16, 185, 129, 0.2); border: 1px solid rgba(16, 185, 129, 0.4); display: flex; align-items: center; justify-content: center; color: #10b981; font-size: 20px; flex-shrink: 0;">
                    <i class="fas fa-coins"></i>
                </div>
                <div>
                    <h4 style="margin: 0 0 4px 0; color: #fff; font-size: 15px; font-weight: 700; display: flex; align-items: center; gap: 8px;">
                        Margens de Lucro &amp; Sentinela de Volatilidade
                        <span style="font-size: 11px; background: rgba(16, 185, 129, 0.2); color: #5cd67d; padding: 2px 8px; border-radius: 10px; font-weight: 600;">Centralizado no Catálogo</span>
                    </h4>
                    <p style="margin: 0; color: #cbd5e1; font-size: 12.5px; line-height: 1.5;">
                        Os controles comerciais de <strong>Markup %</strong>, <strong>Lucro Mínimo (Piso)</strong>, <strong>Índice de Volatilidade (12%)</strong> e o combobox de <strong>Varredura da Sentinela (3h, 4h, 6h, 12h)</strong> foram centralizados diretamente na tela de <strong>Catálogo &amp; Mineração</strong> para operação rápida do dropshipper.
                    </p>
                </div>
            </div>
            <a href="<?= $baseUrl ?>/admin/dropship" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: #fff; text-decoration: none; padding: 11px 20px; border-radius: 6px; font-size: 13px; font-weight: 700; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.25); transition: all 0.2s ease;">
                <i class="fas fa-calculator"></i> Ajustar Margens no Catálogo &rarr;
            </a>
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 10px; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 18px;">
            <button type="submit" style="background: linear-gradient(135deg, #ff4747 0%, #e02424 100%); border: none; color: #fff; padding: 10px 20px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px;">
                <i class="fas fa-save"></i> Salvar Configurações
            </button>
        </div>
    </form>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var btnTest = document.getElementById('btnTestAliExpressConn');
        var resultBox = document.getElementById('connResultBox');
        var badge = document.getElementById('connBadge');
        var iconBadge = document.getElementById('connIconBadge');
        var title = document.getElementById('connTitle');

        if (!btnTest) return;

        btnTest.addEventListener('click', function() {
            var appKeyInput = document.querySelector('input[name="app_key"]');
            var appSecretInput = document.querySelector('input[name="app_secret"]');
            var accessTokenInput = document.querySelector('input[name="access_token"]');
            var csrfInput = document.querySelector('input[name="csrf_token"]');

            var originalHtml = btnTest.innerHTML;
            btnTest.disabled = true;
            btnTest.style.opacity = '0.7';
            btnTest.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Testando Conexão...';

            resultBox.style.display = 'block';
            resultBox.style.background = 'rgba(69,243,255,0.08)';
            resultBox.style.border = '1px solid rgba(69,243,255,0.25)';
            resultBox.style.color = '#cbd5e1';
            resultBox.innerHTML = '<i class="fas fa-sync fa-spin" style="color: #45f3ff;"></i> Enviando pacote criptográfico assinado com HMAC-SHA256 para o gateway api-sg.aliexpress.com...';

            var formData = new FormData();
            formData.append('csrf_token', csrfInput ? csrfInput.value : '');
            formData.append('app_key', appKeyInput ? appKeyInput.value : '');
            formData.append('app_secret', appSecretInput ? appSecretInput.value : '');
            formData.append('access_token', accessTokenInput ? accessTokenInput.value : '');
            formData.append('ajax', '1');

            fetch('<?= $baseUrl ?>/admin/dropship/test-connection', {
                method: 'POST',
                body: formData,
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(function(res) {
                return res.json().catch(function() {
                    return { success: false, status: 'error', message: 'Erro na resposta HTTP (' + res.status + ')' };
                });
            })
            .then(function(data) {
                btnTest.disabled = false;
                btnTest.style.opacity = '1';
                btnTest.innerHTML = originalHtml;

                if (data && data.api_usage) {
                    ddUpdateQuotaWidget(data.api_usage);
                }

                if (data.status === 'ok' || data.success === true) {
                    // ✔️ Conexão OK
                    badge.textContent = '✔️ Conectado & Operante';
                    badge.style.background = 'rgba(40,167,69,0.2)';
                    badge.style.color = '#5cd67d';
                    badge.style.border = '1px solid rgba(40,167,69,0.4)';

                    iconBadge.style.background = 'rgba(40,167,69,0.2)';
                    iconBadge.style.borderColor = 'rgba(40,167,69,0.4)';
                    iconBadge.style.color = '#5cd67d';
                    iconBadge.innerHTML = '<i class="fas fa-check-circle"></i>';

                    resultBox.style.background = 'rgba(40,167,69,0.12)';
                    resultBox.style.border = '1px solid #28a745';
                    resultBox.style.color = '#5cd67d';
                    resultBox.innerHTML = '<div style="font-weight: 700; margin-bottom: 4px; font-size: 14px;">✔️ Sucesso: Sincronização Estabelecida!</div>' + ddEscHtml(data.message);
                } else if (data.status === 'warning') {
                    // ⚠️ Modo Test / Access Token
                    badge.textContent = '⚠️ Modo Test / Requer Token';
                    badge.style.background = 'rgba(234,179,8,0.2)';
                    badge.style.color = '#facc15';
                    badge.style.border = '1px solid rgba(234,179,8,0.4)';

                    iconBadge.style.background = 'rgba(234,179,8,0.2)';
                    iconBadge.style.borderColor = 'rgba(234,179,8,0.4)';
                    iconBadge.style.color = '#facc15';
                    iconBadge.innerHTML = '<i class="fas fa-exclamation-triangle"></i>';

                    resultBox.style.background = 'rgba(234,179,8,0.1)';
                    resultBox.style.border = '1px solid #eab308';
                    resultBox.style.color = '#fef08a';
                    resultBox.innerHTML = '<div style="font-weight: 700; margin-bottom: 4px; font-size: 14px;">⚠️ Servidor Alcançado — Ação Requerida</div>' + 
                        ddEscHtml(data.message) + 
                        '<div style="margin-top: 10px; font-size: 12px; background: rgba(0,0,0,0.3); padding: 8px 12px; border-radius: 4px; border-left: 3px solid #eab308;">' +
                        '<strong>Dica:</strong> Se sua aplicação já foi aprovada em <em>Apply Online</em>, gere o <em>Access Token</em> permanente no console do AliExpress e cole-o no campo de token abaixo antes de salvar.' +
                        '</div>';
                } else {
                    // ❌ Erro de Chave / Token / Rede
                    badge.textContent = '❌ Falha de Autenticação';
                    badge.style.background = 'rgba(239,68,68,0.2)';
                    badge.style.color = '#f87171';
                    badge.style.border = '1px solid rgba(239,68,68,0.4)';

                    iconBadge.style.background = 'rgba(239,68,68,0.2)';
                    iconBadge.style.borderColor = 'rgba(239,68,68,0.4)';
                    iconBadge.style.color = '#f87171';
                    iconBadge.innerHTML = '<i class="fas fa-times-circle"></i>';

                    resultBox.style.background = 'rgba(220,50,50,0.12)';
                    resultBox.style.border = '1px solid #dc3232';
                    resultBox.style.color = '#fca5a5';
                    resultBox.innerHTML = '<div style="font-weight: 700; margin-bottom: 4px; font-size: 14px;">❌ Erro de Ligação com o Servidor</div>' + 
                        ddEscHtml(data.message || 'Falha ao validar credenciais com o servidor do AliExpress.') +
                        '<div style="margin-top: 10px; font-size: 12px; background: rgba(0,0,0,0.3); padding: 8px 12px; border-radius: 4px; border-left: 3px solid #dc3232;">' +
                        '<strong>Solução:</strong> Verifique se digitou o <em>AppKey</em> e o <em>App Secret</em> corretamente sem espaços ou acesse seu painel em <strong>openservice.aliexpress.com</strong> para redefinir as credenciais.' +
                        '</div>';
                }
            })
            .catch(function(err) {
                btnTest.disabled = false;
                btnTest.style.opacity = '1';
                btnTest.innerHTML = originalHtml;

                badge.textContent = '❌ Erro de Rede';
                badge.style.background = 'rgba(239,68,68,0.2)';
                badge.style.color = '#f87171';

                resultBox.style.background = 'rgba(220,50,50,0.12)';
                resultBox.style.border = '1px solid #dc3232';
                resultBox.style.color = '#fca5a5';
                resultBox.innerHTML = '❌ Falha de comunicação de rede: ' + ddEscHtml(err && err.message ? err.message : 'Erro desconhecido');
            });
        });
    });

    function ddEscHtml(str) {
        var div = document.createElement('div');
        div.textContent = String(str || '');
        return div.innerHTML;
    }

    function ddToggleSecret(id, btn) {
        var input = document.getElementById(id);
        if (!input) return;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.textContent = show ? '🙈' : '👁️';
        btn.style.transform = show ? 'scale(1.15)' : 'scale(1)';
    }

    function ddUpdateQuotaWidget(usage) {
        if (!usage) return;
        var used = Number(usage.requests_this_month || 0);
        var limit = Math.max(1, Number(usage.monthly_quota_limit || 1000000));
        var total = Number(usage.requests_total || used);
        var pctUsed = Number(usage.percentage_used || 0);
        var pctFree = Number(usage.percentage_available || Math.max(0, 100 - pctUsed));
        var decimals = (used > 0 && pctUsed < 0.01) ? 4 : 2;
        var fmtPctUsed = pctUsed.toFixed(decimals).replace('.', ',');
        var fmtPctFree = pctFree.toFixed(decimals).replace('.', ',');

        var elUsedBadge = document.getElementById('ddQuotaUsedBadge');
        var elFreeBadge = document.getElementById('ddQuotaFreeBadge');
        var elCount = document.getElementById('ddQuotaCount');
        var elPctLabel = document.getElementById('ddQuotaPctLabel');
        var elPctOf = document.getElementById('ddQuotaPctOf');
        var elBar = document.getElementById('ddQuotaBar');
        var elTotal = document.getElementById('ddQuotaTotal');
        var elLastReq = document.getElementById('ddQuotaLastReq');

        if (elUsedBadge) elUsedBadge.textContent = fmtPctUsed + '% Usado';
        if (elFreeBadge) elFreeBadge.textContent = fmtPctFree + '% Livre';
        if (elCount) elCount.innerHTML = used.toLocaleString('pt-BR') + ' <span style="font-size: 14px; font-weight: 500; color: #94a3b8;">/ ' + limit.toLocaleString('pt-BR') + '</span>';
        if (elPctLabel) elPctLabel.textContent = '(' + fmtPctUsed + '%)';
        if (elPctOf) elPctOf.textContent = fmtPctUsed + '% de 100%';
        if (elBar) elBar.style.width = (used > 0 ? Math.min(100, Math.max(2, pctUsed)) : 0) + '%';
        if (elTotal) elTotal.textContent = total.toLocaleString('pt-BR');
        if (elLastReq && usage.last_request_at) {
            var d = new Date(Number(usage.last_request_at) * 1000);
            elLastReq.textContent = 'Última requisição: ' + d.toLocaleDateString('pt-BR') + ' ' + d.toLocaleTimeString('pt-BR');
        }
    }

    // Cronômetros ao vivo para Ciclos Operacionais e Validade do Token
    (function initTelemetryCountdowns() {
        var cronTickSent = false;
        function triggerBackgroundCronTick() {
            if (cronTickSent) return;
            cronTickSent = true;
            fetch('<?= $baseUrl ?>/dropship/cron-tick', {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).catch(function() {});
        }
        <?php if ($priceEnabled && $priceIsDue): ?>
        triggerBackgroundCronTick();
        <?php endif; ?>

        function pad2(n) { return n < 10 ? '0' + n : String(n); }
        setInterval(function() {
            ['ddDailyCountdown', 'ddPriceCountdown'].forEach(function(id) {
                var el = document.getElementById(id);
                if (!el) return;
                var rem = parseInt(el.getAttribute('data-remaining') || '0', 10);
                if (rem <= 0) {
                    el.textContent = 'Pronto p/ executar';
                    el.style.color = '#4ade80';
                    triggerBackgroundCronTick();
                    return;
                }
                rem -= 1;
                el.setAttribute('data-remaining', String(rem));
                var h = Math.floor(rem / 3600);
                var m = Math.floor((rem % 3600) / 60);
                var s = rem % 60;
                el.textContent = pad2(h) + 'h ' + pad2(m) + 'm ' + pad2(s) + 's';
            });

            var tokEl = document.getElementById('ddTokenCountdown');
            if (tokEl) {
                var tRem = parseInt(tokEl.getAttribute('data-remaining') || '0', 10);
                if (tRem > 0) {
                    tRem -= 1;
                    tokEl.setAttribute('data-remaining', String(tRem));
                    var d = Math.floor(tRem / 86400);
                    var th = Math.floor((tRem % 86400) / 3600);
                    var tm = Math.floor((tRem % 3600) / 60);
                    tokEl.innerHTML = d + '<span style="font-size: 14px; font-weight: 600; color: #94a3b8;">d</span> ' +
                        th + '<span style="font-size: 14px; font-weight: 600; color: #94a3b8;">h</span> ' +
                        tm + '<span style="font-size: 14px; font-weight: 600; color: #94a3b8;">m</span>';
                }
            }
        }, 1000);
    })();
    </script>

</div>
