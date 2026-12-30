<?php
/**
 * View Administrativa: Inteligência de Demanda, Gráfico em Tempo Real e Livro de Presença Mensal
 */
$selectedPeriod = $selectedPeriod ?? date('Y-m');
$selectedDay = $selectedDay ?? '';
$dailyCounts = is_array($dailyCounts ?? null) ? $dailyCounts : [];
$daysInSelectedMonth = (int)date('t', strtotime($selectedPeriod . '-01'));
$todayYmd = date('Y-m-d');
$livePulse = $livePulse ?? [];
$rankings = $rankings ?? [];
$categoryProfile = $categoryProfile ?? [];
$recentActivities = $recentActivities ?? [];
$ipGeoMap = is_array($ipGeoMap ?? null) ? $ipGeoMap : [];
$baseUrl = $baseUrl ?? '';

$currentYear = (int)date('Y');
$previousYear = $currentYear - 1;
$monthsNames = [
    1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
    5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
    9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro'
];
?>
<div class="wrap" style="max-width: 1380px; margin: 20px auto; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #f1f5f9;">

    <?php if (!empty($flashMsg)): ?>
        <div style="margin-bottom: 18px; padding: 14px 18px; border-radius: 10px; font-size: 0.9rem; font-weight: 600; background: <?= ($flashType === 'error') ? 'rgba(239,68,68,0.15)' : 'rgba(16,185,129,0.15)' ?>; border: 1px solid <?= ($flashType === 'error') ? 'rgba(239,68,68,0.4)' : 'rgba(16,185,129,0.4)' ?>; color: <?= ($flashType === 'error') ? '#fca5a5' : '#6ee7b7' ?>;">
            <?= htmlspecialchars((string)$flashMsg, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <!-- Cabeçalho -->
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; margin-bottom: 24px; background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); padding: 24px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.08); box-shadow: 0 4px 20px rgba(0,0,0,0.3);">
        <div>
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px; flex-wrap: wrap;">
                <span style="font-size: 1.8rem;">📊</span>
                <h1 style="font-size: 1.5rem; font-weight: 800; color: #fff; margin: 0; letter-spacing: -0.5px;">Inteligência de Demanda &amp; Livro de Presença</h1>
                <span style="background: rgba(69,243,255,0.12); color: #45f3ff; border: 1px solid rgba(69,243,255,0.3); font-size: 0.75rem; font-weight: 700; padding: 3px 8px; border-radius: 999px;">
                    LIVE AUDIT
                </span>
                <?php if (!empty($periodStorageInfo['is_compressed'])): ?>
                    <span style="background: rgba(16,185,129,0.15); color: #34d399; border: 1px solid rgba(16,185,129,0.35); font-size: 0.75rem; font-weight: 700; padding: 3px 8px; border-radius: 999px;" title="Pasta: <?= htmlspecialchars((string)($periodStorageInfo['folder'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        📦 Compactado (.json.gz • <?= round(((int)($periodStorageInfo['size_bytes'] ?? 0)) / 1024, 1) ?> KB)
                    </span>
                <?php endif; ?>
            </div>
            <p style="color: #94a3b8; margin: 0; font-size: 0.88rem;">
                Auditor autônomo em tempo real: contabiliza cliques, intenção de compra de fundo de funil e mapa de interesses no exato momento da interação do visitante.
            </p>
        </div>

        <!-- Seletor de Período Mensal + Dia do Mês + Ações de Arquivamento / Limpeza de Emergência -->
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <form method="GET" action="<?= htmlspecialchars($baseUrl . '/admin/dropship/demand') ?>" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <label for="period" style="font-size: 0.84rem; color: #cbd5e1; font-weight: 600;">Mês de Fechamento:</label>
                <select id="period" name="period" onchange="var d=document.getElementById('day'); if(d){d.value='';} this.form.submit();" style="background: #0b1120; border: 1px solid rgba(255,255,255,0.2); color: #fff; padding: 7px 12px; border-radius: 8px; font-size: 0.88rem; outline: none; cursor: pointer; font-weight: 600;">
                    <optgroup label="Ano Vigente (<?= $currentYear ?>)" style="background: #1e293b; color: #38bdf8;">
                        <?php for ($m = 12; $m >= 1; $m--): 
                            $val = sprintf('%04d-%02d', $currentYear, $m);
                            $isCurrentMonth = ($val === date('Y-m'));
                        ?>
                            <option value="<?= $val ?>" <?= $selectedPeriod === $val ? 'selected' : '' ?> style="background: #0f172a; color: #fff;">
                                <?= $monthsNames[$m] ?> / <?= $currentYear ?><?= $isCurrentMonth ? ' (Mês Atual)' : '' ?>
                            </option>
                        <?php endfor; ?>
                    </optgroup>
                    <optgroup label="Ano Anterior (<?= $previousYear ?>)" style="background: #1e293b; color: #94a3b8;">
                        <?php for ($m = 12; $m >= 1; $m--): 
                            $val = sprintf('%04d-%02d', $previousYear, $m);
                        ?>
                            <option value="<?= $val ?>" <?= $selectedPeriod === $val ? 'selected' : '' ?> style="background: #0f172a; color: #fff;">
                                <?= $monthsNames[$m] ?> / <?= $previousYear ?>
                            </option>
                        <?php endfor; ?>
                    </optgroup>
                </select>

                <label for="day" style="font-size: 0.84rem; color: #cbd5e1; font-weight: 600;">Dia:</label>
                <select id="day" name="day" onchange="this.form.submit()" style="background: #0b1120; border: 1px solid <?= $selectedDay !== '' ? '#45f3ff' : 'rgba(255,255,255,0.2)' ?>; color: #fff; padding: 7px 12px; border-radius: 8px; font-size: 0.86rem; outline: none; cursor: pointer; font-weight: 600;">
                    <option value="" <?= $selectedDay === '' ? 'selected' : '' ?> style="background: #0f172a; color: #cbd5e1;">
                        Todos os dias (Últimos 50)
                    </option>
                    <?php for ($dNum = 1; $dNum <= $daysInSelectedMonth; $dNum++):
                        $dayYmd = sprintf('%s-%02d', $selectedPeriod, $dNum);
                        $dayBr = date('d/m/Y', strtotime($dayYmd));
                        $dayTotal = (int)($dailyCounts[$dayYmd] ?? 0);
                        $isTodayOpt = ($dayYmd === $todayYmd);
                        $dayLabel = $dayBr . ($isTodayOpt ? ' (Hoje)' : '') . ($dayTotal > 0 ? " • {$dayTotal} ev." : '');
                    ?>
                        <option value="<?= $dayYmd ?>" <?= $selectedDay === $dayYmd ? 'selected' : '' ?> style="background: #0f172a; color: <?= $dayTotal > 0 ? '#45f3ff' : '#94a3b8' ?>;">
                            <?= htmlspecialchars($dayLabel, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endfor; ?>
                </select>

                <button type="submit" style="background: #3b82f6; color: #fff; border: none; padding: 7px 14px; border-radius: 8px; font-size: 0.84rem; font-weight: 600; cursor: pointer;">
                    Filtrar
                </button>
            </form>

            <form method="POST" action="<?= htmlspecialchars($baseUrl . '/admin/dropship/demand/archive', ENT_QUOTES, 'UTF-8') ?>" style="margin: 0;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="period" value="<?= htmlspecialchars($selectedPeriod, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" style="background: rgba(16, 185, 129, 0.14); border: 1px solid rgba(16, 185, 129, 0.4); color: #34d399; padding: 7px 12px; border-radius: 8px; font-size: 0.82rem; font-weight: 700; cursor: pointer;" title="Compacta os logs JSON do mês em .json.gz (mantém disponível para consulta no combobox)">
                    📦 Compactar Mês (.gz)
                </button>
            </form>

            <form method="POST" action="<?= htmlspecialchars($baseUrl . '/admin/dropship/demand/clear', ENT_QUOTES, 'UTF-8') ?>" style="margin: 0;" onsubmit="return confirmClearDemandMonth(event, this, '<?= htmlspecialchars($selectedPeriod, ENT_QUOTES, 'UTF-8') ?>');">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="period" value="<?= htmlspecialchars($selectedPeriod, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" style="background: rgba(239, 68, 68, 0.14); border: 1px solid rgba(239, 68, 68, 0.45); color: #f87171; padding: 7px 12px; border-radius: 8px; font-size: 0.82rem; font-weight: 700; cursor: pointer;" title="Emergência: zera todos os cliques, rankings e arquivos de log do mês selecionado">
                    🗑️ Zerar Mês
                </button>
            </form>
        </div>
    </div>
    <div id="ddDemandConfirmModal" style="display:none; position:fixed; inset:0; background:rgba(2,6,23,0.78); backdrop-filter:blur(4px); z-index:10050; align-items:center; justify-content:center; padding:16px;">
        <div role="dialog" aria-modal="true" style="width:100%; max-width:440px; background:#111827; border:1px solid rgba(239,68,68,0.4); border-radius:14px; box-shadow:0 24px 60px rgba(0,0,0,0.65); overflow:hidden; color:#f8fafc;">
            <div style="padding:15px 18px; border-bottom:1px solid rgba(255,255,255,0.08); font-weight:800; font-size:15px; color:#fca5a5;">⚠️ Confirmar Limpeza do Mês</div>
            <div id="ddDemandConfirmText" style="padding:18px; font-size:13.5px; line-height:1.55; color:#cbd5e1;"></div>
            <div style="padding:12px 18px 16px; display:flex; justify-content:flex-end; gap:10px; background:rgba(0,0,0,0.25);">
                <button type="button" id="ddDemandConfirmCancel" style="background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.16); color:#e2e8f0; padding:8px 14px; border-radius:8px; font-size:13px; font-weight:700; cursor:pointer;">Cancelar</button>
                <button type="button" id="ddDemandConfirmOk" style="background:#ef4444; border:none; color:#fff; padding:8px 16px; border-radius:8px; font-size:13px; font-weight:800; cursor:pointer;">Sim, Zerar Mês</button>
            </div>
        </div>
    </div>
    <script>
    function confirmClearDemandMonth(ev, form, period) {
        ev.preventDefault();
        var msg = 'Deseja ZERAR todos os cliques, rankings e logs do Livro de Presença do mês ' + period + '? Esta ação não pode ser desfeita.';
        if (window.MessageToast && typeof window.MessageToast.confirm === 'function') {
            window.MessageToast.confirm(msg, { confirmText: 'Sim, Zerar Mês', danger: true }).then(function(ok) {
                if (ok) form.submit();
            });
            return false;
        }
        var modal = document.getElementById('ddDemandConfirmModal');
        var txt = document.getElementById('ddDemandConfirmText');
        var okBtn = document.getElementById('ddDemandConfirmOk');
        var cancelBtn = document.getElementById('ddDemandConfirmCancel');
        if (!modal || !txt || !okBtn || !cancelBtn) return false;
        txt.textContent = msg;
        modal.style.display = 'flex';
        cancelBtn.onclick = function() { modal.style.display = 'none'; };
        modal.onclick = function(e) { if (e.target === modal) modal.style.display = 'none'; };
        okBtn.onclick = function() { modal.style.display = 'none'; form.submit(); };
        return false;
    }
    </script>

    <!-- Cards de Pulso em Tempo Real -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 24px;">
        <div style="background: #1e293b; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 18px; position: relative; overflow: hidden;">
            <div style="font-size: 0.78rem; text-transform: uppercase; color: #94a3b8; font-weight: 700; letter-spacing: 0.5px;">Produtos com Engajamento</div>
            <div style="font-size: 1.8rem; font-weight: 800; color: #fff; margin-top: 6px;"><?= number_format((int)($livePulse['active_products_count'] ?? 0)) ?></div>
            <div style="font-size: 0.74rem; color: #45f3ff; margin-top: 4px;">Na vitrine ativa</div>
        </div>

        <div style="background: #1e293b; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 18px; position: relative; overflow: hidden;">
            <div style="font-size: 0.78rem; text-transform: uppercase; color: #94a3b8; font-weight: 700; letter-spacing: 0.5px;">Curiosidade (Ver Detalhes)</div>
            <div style="font-size: 1.8rem; font-weight: 800; color: #38bdf8; margin-top: 6px;"><?= number_format((int)($livePulse['total_detail_clicks'] ?? 0)) ?></div>
            <div style="font-size: 0.74rem; color: #94a3b8; margin-top: 4px;">Cliques no card/abertura de página</div>
        </div>

        <div style="background: #1e293b; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 18px; position: relative; overflow: hidden; border-left: 4px solid #10b981;">
            <div style="font-size: 0.78rem; text-transform: uppercase; color: #94a3b8; font-weight: 700; letter-spacing: 0.5px;">Intenção Máxima (Comprar)</div>
            <div style="font-size: 1.8rem; font-weight: 800; color: #10b981; margin-top: 6px;"><?= number_format((int)($livePulse['total_buy_clicks'] ?? 0)) ?></div>
            <div style="font-size: 0.74rem; color: #34d399; margin-top: 4px;">Fundo de funil / Ida ao checkout</div>
        </div>

        <div style="background: #1e293b; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 18px; position: relative; overflow: hidden;">
            <div style="font-size: 0.78rem; text-transform: uppercase; color: #94a3b8; font-weight: 700; letter-spacing: 0.5px;">Vendas Concluídas</div>
            <div style="font-size: 1.8rem; font-weight: 800; color: #f59e0b; margin-top: 6px;"><?= number_format((int)($livePulse['total_conversions'] ?? 0)) ?></div>
            <div style="font-size: 0.74rem; color: #fbbf24; margin-top: 4px;">Pagamentos confirmados</div>
        </div>

        <div style="background: #1e293b; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 18px; position: relative; overflow: hidden; background: linear-gradient(135deg, rgba(69,243,255,0.08), rgba(99,102,241,0.08));">
            <div style="font-size: 0.78rem; text-transform: uppercase; color: #cbd5e1; font-weight: 700; letter-spacing: 0.5px;">Score Geral de Demanda</div>
            <div style="font-size: 1.8rem; font-weight: 800; color: #45f3ff; margin-top: 6px;"><?= number_format((int)($livePulse['total_demand_score'] ?? 0)) ?></div>
            <div style="font-size: 0.74rem; color: #94a3b8; margin-top: 4px;">(Conv × 10) + (Buy × 4) + (Ver × 1)</div>
        </div>
    </div>

    <!-- Seção de Gráficos de Colunas em Tempo Real -->
    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px; margin-bottom: 24px;">
        
        <!-- Gráfico de Colunas: Top Produtos Mais Clicados -->
        <div style="background: #1e293b; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 22px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
                <h3 style="font-size: 1.05rem; font-weight: 700; color: #fff; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <span>📊</span> Gráfico de Colunas: Produtos Mais Quentes (Tempo Real)
                </h3>
                <span style="font-size: 0.78rem; color: #94a3b8;">Base: <?= htmlspecialchars((string)($livePulse['period'] ?? date('Y-m')), ENT_QUOTES, 'UTF-8') ?></span>
            </div>

            <?php if (empty($livePulse['top_products'])): ?>
                <div style="padding: 40px; text-align: center; color: #94a3b8; font-size: 0.9rem;">
                    Nenhum clique registrado no período ainda. Os dados surgem em tempo real conforme os visitantes interagem na vitrine.
                </div>
            <?php else: ?>
                <?php
                $maxScore = 1;
                foreach ($livePulse['top_products'] as $p) {
                    if ((int)$p['demand_score'] > $maxScore) {
                        $maxScore = (int)$p['demand_score'];
                    }
                }
                ?>
                <div style="display: flex; flex-direction: column; gap: 14px;">
                    <?php foreach ($livePulse['top_products'] as $item): ?>
                        <?php
                        $score = (int)$item['demand_score'];
                        $pct = min(100, max(6, round(($score / $maxScore) * 100)));
                        ?>
                        <div>
                            <div style="display: flex; justify-content: space-between; align-items: baseline; font-size: 0.82rem; margin-bottom: 5px;">
                                <span style="font-weight: 600; color: #e2e8f0; max-width: 420px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                    <?= htmlspecialchars($item['product_title']) ?>
                                </span>
                                <span style="color: #45f3ff; font-weight: 700;">
                                    <?= $score ?> pts 
                                    <span style="color: #94a3b8; font-weight: 400; font-size: 0.76rem;">(<?= (int)$item['buy_clicks'] ?> comprar / <?= (int)$item['detail_clicks'] ?> detalhes)</span>
                                </span>
                            </div>
                            <!-- Barra de Progresso / Coluna Horizontal -->
                            <div style="height: 14px; background: #0f172a; border-radius: 999px; overflow: hidden; display: flex; border: 1px solid rgba(255,255,255,0.06);">
                                <div style="width: <?= $pct ?>%; background: linear-gradient(90deg, #38bdf8, #10b981); border-radius: 999px; transition: width 0.4s ease;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Perfil de Categorias da Audiência -->
        <div style="background: #1e293b; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 22px;">
            <h3 style="font-size: 1.05rem; font-weight: 700; color: #fff; margin: 0 0 16px 0; display: flex; align-items: center; gap: 8px;">
                <span>🎯</span> Perfil dos Compradores
            </h3>
            <p style="font-size: 0.8rem; color: #94a3b8; margin: 0 0 16px 0; line-height: 1.4;">
                Revela em quais categorias o público da sua loja tem maior tendência de compra no mês.
            </p>

            <?php if (empty($categoryProfile)): ?>
                <div style="padding: 30px; text-align: center; color: #94a3b8; font-size: 0.85rem;">
                    Aguardando interações da audiência.
                </div>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <?php foreach ($categoryProfile as $catSlug => $cData): ?>
                        <div style="background: #0f172a; padding: 12px 14px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.04); display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <span style="font-weight: 700; color: #fff; text-transform: capitalize; font-size: 0.88rem;"><?= htmlspecialchars($catSlug) ?></span>
                                <div style="font-size: 0.74rem; color: #94a3b8; margin-top: 2px;">
                                    <?= (int)$cData['buy_clicks'] ?> intenções de compra • <?= (int)$cData['detail_clicks'] ?> visitas
                                </div>
                            </div>
                            <span style="font-size: 0.95rem; font-weight: 800; color: #10b981;">
                                <?= (int)$cData['score'] ?> pts
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Tabela: Livro de Presença e Fechamento Mensal -->
    <div style="background: #1e293b; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 22px; box-shadow: 0 4px 20px rgba(0,0,0,0.2);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 12px;">
            <div>
                <h3 style="font-size: 1.15rem; font-weight: 700; color: #fff; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <span>📖</span> Livro de Presença de Produtos: Auditoria do Mês (<?= htmlspecialchars($selectedPeriod) ?>)
                </h3>
                <span style="font-size: 0.82rem; color: #94a3b8;">
                    Ranking dos itens com maior demanda contabilizado em tempo real. Identifica os produtos mais desejados no exato momento da interação da audiência.
                </span>
            </div>
        </div>

        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.86rem;">
                <thead>
                    <tr style="border-bottom: 2px solid rgba(255,255,255,0.1); color: #94a3b8; text-transform: uppercase; font-size: 0.72rem; letter-spacing: 0.5px;">
                        <th style="padding: 12px 14px;">Posição</th>
                        <th style="padding: 12px 14px;">Produto / SKU</th>
                        <th style="padding: 12px 14px;">Categoria</th>
                        <th style="padding: 12px 14px; text-align: center;">Curiosidade (Detalhes)</th>
                        <th style="padding: 12px 14px; text-align: center;">Fundo de Funil (Comprar)</th>
                        <th style="padding: 12px 14px; text-align: center;">Vendas Reais</th>
                        <th style="padding: 12px 14px; text-align: center;">Taxa Intenção (CTR)</th>
                        <th style="padding: 12px 14px; text-align: right;">Demand Score</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rankings)): ?>
                        <tr>
                            <td colspan="8" style="padding: 30px; text-align: center; color: #94a3b8;">
                                Nenhum registro localizado para o período <?= htmlspecialchars($selectedPeriod) ?>.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $pos = 1; foreach ($rankings as $row): ?>
                            <tr style="border-bottom: 1px solid rgba(255,255,255,0.04); transition: background 0.2s;" onmouseover="this.style.background='rgba(255,255,255,0.02)'" onmouseout="this.style.background='transparent'">
                                <td style="padding: 14px; font-weight: 800; color: <?= $pos <= 3 ? '#45f3ff' : '#94a3b8' ?>;">
                                    #<?= $pos ?> <?= $pos === 1 ? '🥇' : ($pos === 2 ? '🥈' : ($pos === 3 ? '🥉' : '')) ?>
                                </td>
                                <td style="padding: 14px;">
                                    <div style="font-weight: 700; color: #fff; max-width: 320px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                        <?= htmlspecialchars($row['product_title']) ?>
                                    </div>
                                    <span style="font-size: 0.72rem; color: #64748b; font-family: monospace;">ID: <?= htmlspecialchars($row['product_id']) ?></span>
                                </td>
                                <td style="padding: 14px;">
                                    <span style="background: rgba(255,255,255,0.06); padding: 3px 8px; border-radius: 6px; font-size: 0.74rem; text-transform: capitalize; color: #cbd5e1;">
                                        <?= htmlspecialchars($row['category_slug'] ?? 'geral') ?>
                                    </span>
                                </td>
                                <td style="padding: 14px; text-align: center; color: #38bdf8; font-weight: 600;">
                                    <?= number_format((int)$row['detail_clicks']) ?>
                                </td>
                                <td style="padding: 14px; text-align: center; color: #10b981; font-weight: 700;">
                                    <?= number_format((int)$row['buy_clicks']) ?>
                                </td>
                                <td style="padding: 14px; text-align: center; color: #f59e0b; font-weight: 700;">
                                    <?= number_format((int)$row['conversions']) ?>
                                </td>
                                <td style="padding: 14px; text-align: center; font-weight: 600; color: #a855f7;">
                                    <?= number_format((float)($row['buy_intent_ratio'] ?? 0), 1) ?>%
                                </td>
                                <td style="padding: 14px; text-align: right;">
                                    <span style="background: rgba(69,243,255,0.1); border: 1px solid rgba(69,243,255,0.3); color: #45f3ff; font-weight: 800; padding: 4px 10px; border-radius: 999px; font-size: 0.85rem;">
                                        <?= number_format((int)$row['demand_score']) ?> pts
                                    </span>
                                </td>
                            </tr>
                        <?php $pos++; endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Tabela: Trilha de Acessos Recentes & Identificação de Visitantes (Pessoas vs Robôs SEO) -->
    <?php
    $isBotActivity = static function (array $act): bool {
        if (($act['user_type'] ?? '') === 'bot_crawler') {
            return true;
        }
        $ip = (string)($act['ip_address'] ?? '');
        return $ip !== '' && \DomainSystem\Plugins\domain_drop\Services\BotUserAgentDetector::isBot('', $ip);
    };
    $loggedActivities = array_filter($recentActivities, static fn($a) => !$isBotActivity($a) && ($a['user_type'] ?? '') === 'cliente_logado' && !empty($a['customer_email']));
    $botActivities = array_filter($recentActivities, $isBotActivity);
    $loggedCount = count($loggedActivities);
    $botCount = count($botActivities);
    $humanTotalCount = count($recentActivities) - $botCount;
    $anonCount = max(0, $humanTotalCount - $loggedCount);
    $uniqueLeadEmails = array_values(array_unique(array_filter(array_column($loggedActivities, 'customer_email'))));
    $allEmailsJson = json_encode(implode(', ', $uniqueLeadEmails));
    ?>
    <div style="background: #1e293b; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 22px; margin-top: 24px; box-shadow: 0 4px 20px rgba(0,0,0,0.2);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 12px;">
            <div>
                <h3 style="font-size: 1.15rem; font-weight: 700; color: #fff; margin: 0; display: flex; align-items: center; gap: 8px;">
                    <span>🕵️</span> Trilha de Interações Recentes: Identificação de Usuários &amp; Leads
                </h3>
                <span style="font-size: 0.82rem; color: #94a3b8;">
                    Monitoramento individual de quem clicou em <strong>Ver Detalhes</strong> ou <strong>Comprar</strong>. Destaque para clientes com e-mail cadastrado (potenciais compradores para campanhas de e-mail marketing).
                </span>
            </div>
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <?php if (!empty($uniqueLeadEmails)): ?>
                    <button type="button" onclick="navigator.clipboard.writeText(<?= htmlspecialchars($allEmailsJson, ENT_QUOTES) ?>); this.innerText='✅ E-mails Copiados!'; setTimeout(()=>this.innerText='📋 Copiar <?= count($uniqueLeadEmails) ?> E-mails de Leads', 2000);" style="background: rgba(56,189,248,0.15); border: 1px solid #38bdf8; color: #38bdf8; padding: 6px 12px; border-radius: 8px; font-size: 0.78rem; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: all 0.2s;" onmouseover="this.style.background='rgba(56,189,248,0.25)'" onmouseout="this.style.background='rgba(56,189,248,0.15)'">
                        📋 Copiar <?= count($uniqueLeadEmails) ?> E-mails de Leads
                    </button>
                <?php endif; ?>
                <span style="background: rgba(16,185,129,0.12); color: #34d399; border: 1px solid rgba(16,185,129,0.25); font-size: 0.74rem; font-weight: 700; padding: 5px 10px; border-radius: 999px;">
                    <?= count($recentActivities) ?> eventos
                </span>
            </div>
        </div>

        <!-- Filtros Rápidos de Exibição: Pessoas Reais vs Robôs/SEO -->
        <div style="display: flex; gap: 8px; margin-bottom: 16px; flex-wrap: wrap; align-items: center;">
            <span style="font-size: 0.8rem; color: #94a3b8; font-weight: 600; margin-right: 4px;">Filtro de Audiência:</span>
            <button type="button" onclick="filterActivityLogs('humans', this)" class="btn-act-filter" style="background: #10b981; color: #05140e; border: 1px solid #10b981; padding: 6px 13px; border-radius: 8px; font-size: 0.78rem; font-weight: 800; cursor: pointer; transition: all 0.2s;">
                👤 Pessoas Reais (<?= $humanTotalCount ?>)
            </button>
            <button type="button" onclick="filterActivityLogs('logged', this)" class="btn-act-filter" style="background: #0f172a; color: #38bdf8; border: 1px solid rgba(56,189,248,0.4); padding: 6px 13px; border-radius: 8px; font-size: 0.78rem; font-weight: 700; cursor: pointer; transition: all 0.2s; display: inline-flex; align-items: center; gap: 5px;">
                <span>⭐</span> Apenas Leads com E-mail (<?= $loggedCount ?>)
            </button>
            <button type="button" onclick="filterActivityLogs('anon', this)" class="btn-act-filter" style="background: #0f172a; color: #94a3b8; border: 1px solid rgba(255,255,255,0.1); padding: 6px 13px; border-radius: 8px; font-size: 0.78rem; font-weight: 600; cursor: pointer; transition: all 0.2s;">
                ⚪ Visitantes Humanos (<?= $anonCount ?>)
            </button>
            <button type="button" onclick="filterActivityLogs('bot', this)" class="btn-act-filter" style="background: #0f172a; color: #c084fc; border: 1px solid rgba(192,132,252,0.35); padding: 6px 13px; border-radius: 8px; font-size: 0.78rem; font-weight: 700; cursor: pointer; transition: all 0.2s;">
                🤖 Robôs / SEO (<?= $botCount ?>)
            </button>
            <button type="button" onclick="filterActivityLogs('all', this)" class="btn-act-filter" style="background: #0f172a; color: #cbd5e1; border: 1px solid rgba(255,255,255,0.12); padding: 6px 13px; border-radius: 8px; font-size: 0.78rem; font-weight: 600; cursor: pointer; transition: all 0.2s;">
                Todos (<?= count($recentActivities) ?>)
            </button>
        </div>

        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.84rem;">
                <thead>
                    <tr style="border-bottom: 2px solid rgba(255,255,255,0.1); color: #94a3b8; text-transform: uppercase; font-size: 0.72rem; letter-spacing: 0.5px;">
                        <th style="padding: 11px 12px;">Ação &amp; Hora</th>
                        <th style="padding: 11px 12px;">Produto / Categoria</th>
                        <th style="padding: 11px 12px;">Visitante / Lead</th>
                        <th style="padding: 11px 12px; text-align: right;">Contato</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($recentActivities)): ?>
                        <tr>
                            <td colspan="4" style="padding: 30px; text-align: center; color: #94a3b8;">
                                Nenhuma interação recente capturada ainda. Conforme os visitantes navegarem ou comprarem, o histórico aparecerá aqui.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($recentActivities as $act): ?>
                            <?php 
                                $isBot = $isBotActivity($act);
                                $isLogged = !$isBot && ($act['user_type'] ?? '') === 'cliente_logado';
                                $actType = $act['action_type'] ?? '';
                                $rowClass = $isBot ? 'row-bot' : ($isLogged ? 'row-logged row-human' : 'row-anon row-human');
                            ?>
                            <tr class="activity-row <?= $rowClass ?>" style="<?= $isBot ? 'display: none;' : '' ?> border-bottom: 1px solid rgba(255,255,255,0.05); <?= $isLogged ? 'background: rgba(56,189,248,0.03); border-left: 3px solid #38bdf8;' : ($isBot ? 'background: rgba(168,85,247,0.04); border-left: 3px solid #a855f7;' : 'border-left: 3px solid transparent;') ?> transition: background 0.2s;">
                                <td style="padding: 12px; white-space: nowrap; vertical-align: top;">
                                    <?php if ($actType === 'buy_click'): ?>
                                        <span style="background: rgba(16,185,129,0.15); color: #34d399; border: 1px solid rgba(16,185,129,0.3); padding: 3px 8px; border-radius: 6px; font-size: 0.74rem; font-weight: 700; display: inline-block;">
                                            🛒 Intenção de Compra
                                        </span>
                                    <?php elseif ($actType === 'conversion'): ?>
                                        <span style="background: rgba(245,158,11,0.15); color: #fbbf24; border: 1px solid rgba(245,158,11,0.3); padding: 3px 8px; border-radius: 6px; font-size: 0.74rem; font-weight: 700; display: inline-block;">
                                            💰 Venda Confirmada
                                        </span>
                                    <?php else: ?>
                                        <span style="background: rgba(56,189,248,0.15); color: #38bdf8; border: 1px solid rgba(56,189,248,0.3); padding: 3px 8px; border-radius: 6px; font-size: 0.74rem; font-weight: 700; display: inline-block;">
                                            👁️ Ver Detalhes
                                        </span>
                                    <?php endif; ?>
                                    <div style="font-family: monospace; font-size: 0.74rem; color: #94a3b8; margin-top: 5px;">
                                        <?= htmlspecialchars(date('d/m/Y H:i:s', strtotime($act['created_at'] ?? 'now'))) ?>
                                    </div>
                                </td>
                                <td style="padding: 12px; vertical-align: top; max-width: 280px;">
                                    <div style="font-weight: 700; color: #fff; line-height: 1.35;">
                                        <?= htmlspecialchars(mb_strimwidth((string)($act['product_title'] ?? 'Sem título'), 0, 62, '...')) ?>
                                    </div>
                                    <div style="font-size: 0.71rem; color: #64748b; text-transform: uppercase; margin-top: 3px;">
                                        <?= htmlspecialchars($act['category_slug'] ?? 'geral') ?> • SKU: <?= htmlspecialchars($act['product_id'] ?? '') ?>
                                    </div>
                                </td>
                                <td style="padding: 12px; vertical-align: top;">
                                    <?php if ($isLogged && !empty($act['customer_email'])): ?>
                                        <div style="background: rgba(56, 189, 248, 0.08); border: 1px solid rgba(56, 189, 248, 0.32); border-radius: 8px; padding: 7px 10px;">
                                            <div style="font-weight: 700; color: #fff; font-size: 0.82rem; display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                                <span>🟢 <?= htmlspecialchars($act['customer_name'] ?: 'Cliente Cadastrado') ?></span>
                                                <span style="background: rgba(34,197,94,0.16); color: #4ade80; border: 1px solid rgba(34,197,94,0.35); font-size: 0.62rem; font-weight: 800; padding: 1px 6px; border-radius: 4px;">Cliente Cadastrado</span>
                                                <span style="background: #10b981; color: #0b0f17; font-size: 0.62rem; font-weight: 800; padding: 1px 6px; border-radius: 4px; text-transform: uppercase;">Lead Potencial</span>
                                            </div>
                                            <div style="margin-top: 4px; display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                                <span style="color: #38bdf8; font-weight: 700; font-family: monospace; font-size: 0.8rem; word-break: break-all;">
                                                    <?= htmlspecialchars($act['customer_email']) ?>
                                                </span>
                                                <button type="button" onclick="navigator.clipboard.writeText(<?= htmlspecialchars((string)json_encode((string)$act['customer_email'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>); this.innerText='Copiado!'; setTimeout(()=>this.innerText='Copiar', 1500);" style="background: rgba(56, 189, 248, 0.2); border: 1px solid #38bdf8; color: #fff; font-size: 0.68rem; padding: 2px 7px; border-radius: 4px; cursor: pointer; font-weight: 700;">
                                                    Copiar
                                                </button>
                                            </div>
                                            <?php if (!empty($act['ip_address'])): ?>
                                                <?php $geo = $ipGeoMap[$act['ip_address']] ?? null; ?>
                                                <div style="font-size: 0.69rem; color: #94a3b8; font-family: monospace; margin-top: 3px; word-break: break-all;">
                                                    IP: <?= htmlspecialchars($act['ip_address']) ?>
                                                </div>
                                                <?php if (is_array($geo) && !empty($geo['label'])): ?>
                                                    <div style="font-size: 0.7rem; color: <?= ($geo['country_code'] ?? '') === 'BR' ? '#34d399' : '#94a3b8' ?>; margin-top: 2px;">
                                                        <?= htmlspecialchars((string)$geo['label'], ENT_QUOTES, 'UTF-8') ?>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php elseif ($isBot): ?>
                                        <span style="background: rgba(168,85,247,0.16); color: #c084fc; border: 1px solid rgba(168,85,247,0.35); padding: 2px 8px; border-radius: 999px; font-size: 0.72rem; font-weight: 700; display: inline-block;">
                                            🤖 Robô / Indexador SEO
                                        </span>
                                        <?php if (!empty($act['ip_address'])): ?>
                                            <?php $geo = $ipGeoMap[$act['ip_address']] ?? null; ?>
                                            <div style="font-size: 0.7rem; color: #94a3b8; font-family: monospace; margin-top: 4px; word-break: break-all;">
                                                IP: <?= htmlspecialchars($act['ip_address']) ?>
                                            </div>
                                            <?php if (is_array($geo) && !empty($geo['label'])): ?>
                                                <div style="font-size: 0.7rem; color: #c084fc; margin-top: 2px;">
                                                    <?= htmlspecialchars((string)$geo['label'], ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span style="background: rgba(148,163,184,0.14); color: #cbd5e1; border: 1px solid rgba(148,163,184,0.25); padding: 2px 8px; border-radius: 999px; font-size: 0.72rem; font-weight: 600; display: inline-block;">
                                            👤 Visitante Humano
                                        </span>
                                        <?php if (!empty($act['ip_address'])): ?>
                                            <?php $geo = $ipGeoMap[$act['ip_address']] ?? null; ?>
                                            <div style="font-size: 0.7rem; color: #64748b; font-family: monospace; margin-top: 4px; word-break: break-all;">
                                                IP: <?= htmlspecialchars($act['ip_address']) ?>
                                            </div>
                                            <?php if (is_array($geo) && !empty($geo['label'])): ?>
                                                <div style="font-size: 0.7rem; color: <?= ($geo['country_code'] ?? '') === 'BR' ? '#34d399' : '#fbbf24' ?>; margin-top: 2px;">
                                                    <?= htmlspecialchars((string)$geo['label'], ENT_QUOTES, 'UTF-8') ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 12px; text-align: right; white-space: nowrap; vertical-align: top;">
                                    <?php if ($isLogged && !empty($act['customer_email'])): ?>
                                        <?php 
                                            $subject = 'Vimos seu interesse em: ' . ($act['product_title'] ?? 'produto da nossa loja');
                                            $body = "Olá " . ($act['customer_name'] ?: 'cliente') . ",\n\nNotamos seu interesse no produto '" . ($act['product_title'] ?? '') . "'. Temos condições especiais e cupom de desconto para você hoje!";
                                            $mailUrl = 'mailto:' . rawurlencode($act['customer_email']) . '?subject=' . rawurlencode($subject) . '&body=' . rawurlencode($body);
                                        ?>
                                        <a href="<?= htmlspecialchars($mailUrl) ?>" title="Enviar E-mail Marketing Direto" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); color: #fff; padding: 7px 12px; border-radius: 7px; font-size: 0.76rem; font-weight: 700; text-decoration: none; display: inline-flex; align-items: center; gap: 5px;">
                                            ✉️ E-mail
                                        </a>
                                    <?php else: ?>
                                        <span style="color: #64748b; font-size: 0.74rem;">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div id="activity-pagination" style="display: none; margin-top: 14px; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; font-size: 0.8rem; color: #94a3b8;">
            <span id="activity-page-info"></span>
            <div id="activity-page-buttons" style="display: flex; gap: 6px; flex-wrap: wrap;"></div>
        </div>
    </div>

    <!-- Script de Filtro + Paginação Limpa (15 eventos/página) -->
    <script>
    var _actFilter = 'humans';
    var _actPage = 1;
    var _actPerPage = 15;

    function renderActivityPage() {
        var rows = Array.prototype.slice.call(document.querySelectorAll('.activity-row'));
        var matched = rows.filter(function(row) {
            if (_actFilter === 'all') return true;
            if (_actFilter === 'humans') return row.classList.contains('row-human');
            if (_actFilter === 'logged') return row.classList.contains('row-logged');
            if (_actFilter === 'anon') return row.classList.contains('row-anon');
            if (_actFilter === 'bot') return row.classList.contains('row-bot');
            return true;
        });
        var total = matched.length;
        var totalPages = Math.max(1, Math.ceil(total / _actPerPage));
        if (_actPage > totalPages) _actPage = totalPages;
        if (_actPage < 1) _actPage = 1;
        var startIdx = (_actPage - 1) * _actPerPage;
        var endIdx = startIdx + _actPerPage;

        rows.forEach(function(r) { r.style.display = 'none'; });
        matched.forEach(function(r, idx) {
            if (idx >= startIdx && idx < endIdx) r.style.display = '';
        });

        var wrap = document.getElementById('activity-pagination');
        var info = document.getElementById('activity-page-info');
        var btns = document.getElementById('activity-page-buttons');
        if (wrap && info && btns) {
            if (totalPages <= 1) {
                wrap.style.display = 'none';
            } else {
                wrap.style.display = 'flex';
                info.textContent = 'Exibindo ' + (startIdx + 1) + '–' + Math.min(endIdx, total) + ' de ' + total + ' eventos (Página ' + _actPage + ' de ' + totalPages + ')';
                btns.innerHTML = '';
                function mkBtn(label, target, isActive, isDisabled) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.textContent = label;
                    b.disabled = !!isDisabled;
                    b.style.cssText = 'padding: 5px 10px; border-radius: 6px; font-size: 0.76rem; font-weight: 700; cursor: ' + (isDisabled ? 'not-allowed' : 'pointer') + '; border: 1px solid ' + (isActive ? '#38bdf8' : 'rgba(255,255,255,0.14)') + '; background: ' + (isActive ? 'rgba(56,189,248,0.2)' : 'rgba(255,255,255,0.05)') + '; color: ' + (isActive ? '#38bdf8' : (isDisabled ? '#475569' : '#e2e8f0')) + ';';
                    if (!isDisabled) { b.onclick = function() { _actPage = target; renderActivityPage(); }; }
                    btns.appendChild(b);
                }
                mkBtn('« Anterior', _actPage - 1, false, _actPage <= 1);
                for (var p = 1; p <= totalPages; p++) {
                    if (p === 1 || p === totalPages || Math.abs(p - _actPage) <= 2) {
                        mkBtn(String(p), p, p === _actPage, false);
                    }
                }
                mkBtn('Próxima »', _actPage + 1, false, _actPage >= totalPages);
            }
        }
    }

    function filterActivityLogs(filterType, btn) {
        document.querySelectorAll('.btn-act-filter').forEach(function(b) {
            b.style.background = '#0f172a';
            b.style.color = '#94a3b8';
            b.style.borderColor = 'rgba(255,255,255,0.1)';
        });
        btn.style.background = '#3b82f6';
        btn.style.color = '#fff';
        btn.style.borderColor = '#3b82f6';
        _actFilter = filterType;
        _actPage = 1;
        renderActivityPage();
    }
    document.addEventListener('DOMContentLoaded', renderActivityPage);
    </script>
</div>
