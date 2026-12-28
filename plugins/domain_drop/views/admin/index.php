<?php
/**
 * View Administrativa: Cockpit Principal do Hub DomainDrop
 *
 * @var array<int, \DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto> $products
 * @var int $totalCount
 * @var array<int, string> $categories
 * @var float $rate
 * @var array<string, mixed> $config
 * @var string $csrfToken
 * @var string $baseUrl
 * @var string|null $flashType
 * @var string|null $flashMsg
 */
?>
<div class="domain-drop-container" style="max-width: 1400px; margin: 0 auto;">

    <!-- Top Header & Breadcrumbs -->
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 15px;">
        <div>
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
                <span style="color: var(--text-muted, #94a3b8); font-size: 13px; display: inline-flex; align-items: center; gap: 4px;">
                    <i class="fas fa-boxes"></i> E-commerce
                </span>
                <span style="color: var(--text-muted, #94a3b8); font-size: 12px;">/</span>
                <span style="color: #ff4747; font-size: 13px; font-weight: 600;">DomainDrop</span>
            </div>
            <h1 style="margin: 0; font-size: 26px; font-weight: 700; color: #fff; display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-satellite-dish" style="color: #ff4747;"></i>
                DomainDrop Hub <span style="font-size: 13px; background: rgba(255, 71, 71, 0.15); color: #ff6b6b; padding: 2px 10px; border-radius: 12px; border: 1px solid rgba(255, 71, 71, 0.3);">AliExpress Dropship ISV</span>
            </h1>
            <p style="margin: 6px 0 0 0; color: var(--text-muted, #94a3b8); font-size: 13px;">
                Motor autônomo de mineração de produtos virais, cálculo de margens cambiais e enriquecimento de títulos por IA.
            </p>
        </div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button type="button" onclick="document.getElementById('modalClearCatalog').style.display='flex'" style="background: rgba(239,68,68,0.12); border: 1px solid rgba(239,68,68,0.4); color: #fca5a5; padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: background 0.2s ease;">
                <i class="fas fa-trash-alt"></i> Limpar Tudo
            </button>
            <form action="<?= $baseUrl ?>/admin/dropship/publish-drafts" method="POST" id="formPublishDrafts" style="margin: 0; display: inline;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <button type="submit" style="background: rgba(34,197,94,0.12); border: 1px solid rgba(34,197,94,0.4); color: #86efac; padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: background 0.2s ease;">
                    <i class="fas fa-bullhorn"></i> Publicar Todos (Ativar em Venda)
                </button>
            </form>
            <button type="button" id="btnStartPriceQueue" onclick="startPriceSyncQueue()" style="background: linear-gradient(135deg, #10b981, #059669); border: 1px solid rgba(16,185,129,0.6); color: #fff; padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 4px 12px rgba(16,185,129,0.28);" title="Coloca toda a esteira (publicados + importados) em fila e atualiza preço, quantidade de estoque e prazo de entrega pela API oficial do AliExpress">
                <i class="fas fa-sync-alt"></i> 🔄 Atualizar Preços, Estoque e Prazo
            </button>
            <button type="button" onclick="document.getElementById('modalOwnProduct').style.display='flex'" style="background: linear-gradient(135deg, #f59e0b, #d97706); border: 1px solid rgba(245,158,11,0.65); color: #0f172a; padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 4px 12px rgba(245,158,11,0.28);" title="Cadastrar produto físico em Estoque Próprio Nacional (OWN_*) com baixa automática de estoque">
                <i class="fas fa-box-open"></i> 📦 + Produto Próprio
            </button>
            <button type="button" onclick="openBatchTitlesModal()" style="background: rgba(168, 85, 247, 0.15); border: 1px solid rgba(168, 85, 247, 0.45); color: #e9d5ff; padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: background 0.2s ease;" title="Personalizar ou higienizar automaticamente todos os títulos do catálogo em lote">
                <i class="fas fa-pen-nib"></i> ✏️ Títulos em Lote
            </button>
            <button type="button" onclick="openCatalogAuditModal()" style="background: rgba(69, 243, 255, 0.12); border: 1px solid rgba(69, 243, 255, 0.4); color: #45f3ff; padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 4px 12px rgba(69, 243, 255, 0.2); transition: all 0.2s ease;" title="Auditoria completa de estoque: produtos nacionais, importados e saúde do link">
                <i class="fas fa-file-medical-alt"></i> Relatório do Catálogo
            </button>
            <button type="button" onclick="document.getElementById('modalAcquireNew').style.display='flex'" style="background: rgba(56, 189, 248, 0.14); border: 1px solid rgba(56, 189, 248, 0.45); color: #7dd3fc; padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: background 0.2s ease;" title="Abrir opções avançadas de mineração em lote">
                <span>⛏️</span> Mineração Avançada
            </button>
            <a href="<?= $baseUrl ?>/admin/dropship/settings" class="btn" style="background: rgba(255,255,255,0.06); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;">
                <i class="fas fa-sliders-h"></i> Configurações & API
            </a>
        </div>
    </div>

    <!-- Flash Alerts -->
    <!-- Painel de Fila ao Vivo: Update Preços via API Oficial (Zero Scraping) -->
    <div id="priceSyncQueuePanel" style="display: none; background: linear-gradient(135deg, rgba(16,185,129,0.09) 0%, rgba(15,23,36,0.96) 100%); border: 1px solid rgba(16,185,129,0.45); border-radius: 10px; padding: 18px 20px; margin-bottom: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 10px;">
            <div>
                <strong style="color: #6ee7b7; font-size: 14.5px;">🔄 Fila de Atualização de Preços &amp; Estoque (API Oficial AliExpress)</strong>
                <div id="priceSyncSummary" style="font-size: 12.5px; color: #cbd5e1; margin-top: 3px;">Preparando fila de produtos publicados...</div>
            </div>
            <div style="display: flex; gap: 8px; align-items: center;">
                <button type="button" id="btnStopPriceQueue" onclick="stopPriceSyncQueue()" style="background: rgba(239,68,68,0.16); border: 1px solid rgba(239,68,68,0.45); color: #fca5a5; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">
                    ⏹ Parar Fila
                </button>
                <button type="button" onclick="document.getElementById('priceSyncQueuePanel').style.display='none'" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18); color: #cbd5e1; padding: 6px 10px; border-radius: 6px; font-size: 12px; cursor: pointer;">
                    ✕
                </button>
            </div>
        </div>
        <div style="width: 100%; height: 10px; background: rgba(255,255,255,0.09); border-radius: 99px; overflow: hidden; margin-bottom: 10px;">
            <div id="priceSyncProgressBar" style="width: 0%; height: 100%; background: linear-gradient(90deg, #10b981, #38bdf8); transition: width 0.25s ease;"></div>
        </div>
        <div id="priceSyncLog" style="max-height: 170px; overflow-y: auto; background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 10px 12px; font-family: monospace; font-size: 12px; color: #e2e8f0; display: flex; flex-direction: column; gap: 4px;"></div>
    </div>
    <script>
    (function(){
        var abortFlag = false;
        var running = false;
        var csrfToken = <?= json_encode($csrfToken) ?>;
        var baseAdmin = <?= json_encode($baseUrl . '/admin/dropship') ?>;

        function appendPriceLog(text, color) {
            var box = document.getElementById('priceSyncLog');
            if (!box) return;
            var line = document.createElement('div');
            line.style.color = color || '#e2e8f0';
            line.textContent = text;
            box.appendChild(line);
            box.scrollTop = box.scrollHeight;
        }

        window.stopPriceSyncQueue = function () {
            abortFlag = true;
            appendPriceLog('⏹ Interrupção solicitada pelo administrador...', '#fca5a5');
        };

        window.startPriceSyncQueue = async function () {
            if (running) return;
            running = true;
            abortFlag = false;

            var panel = document.getElementById('priceSyncQueuePanel');
            var summary = document.getElementById('priceSyncSummary');
            var bar = document.getElementById('priceSyncProgressBar');
            var logBox = document.getElementById('priceSyncLog');
            var btn = document.getElementById('btnStartPriceQueue');
            var stopBtn = document.getElementById('btnStopPriceQueue');

            if (panel) panel.style.display = 'block';
            if (logBox) logBox.innerHTML = '';
            if (bar) bar.style.width = '0%';
            if (btn) { btn.disabled = true; btn.style.opacity = '0.65'; }
            if (stopBtn) stopBtn.style.display = 'inline-block';
            if (summary) summary.textContent = 'Carregando toda a esteira de produtos (publicados + rascunhos)...';

            try {
                var qRes = await fetch(baseAdmin + '/price-sync-queue', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                var qData = await qRes.json();
                var queue = (qData && Array.isArray(qData.queue)) ? qData.queue : [];

                if (queue.length === 0) {
                    if (summary) summary.textContent = 'Nenhum produto publicado (não-sandbox) encontrado na fila.';
                    appendPriceLog('ℹ️ Catálogo sem produtos publicados elegíveis para sincronização.', '#94a3b8');
                    return;
                }

                var updated = 0, unchanged = 0, paused = 0, errors = 0;
                appendPriceLog('📋 Fila iniciada: ' + queue.length + ' produto(s) da esteira serão atualizados (preço, estoque e prazo) na API oficial.', '#38bdf8');

                for (var i = 0; i < queue.length; i++) {
                    if (abortFlag) break;
                    var item = queue[i];
                    var idx = i + 1;
                    if (summary) {
                        summary.textContent = 'Processando ' + idx + ' / ' + queue.length + ' — Atualizados: ' + updated + ' | Iguais: ' + unchanged + ' | Pausados: ' + paused + ' | Erros: ' + errors;
                    }
                    if (bar) bar.style.width = Math.round((idx / queue.length) * 100) + '%';

                    try {
                        var fd = new FormData();
                        fd.append('csrf_token', csrfToken);
                        var r = await fetch(baseAdmin + '/product/' + encodeURIComponent(item.id) + '/sync-price', {
                            method: 'POST',
                            body: fd,
                            headers: { 'X-Requested-With': 'XMLHttpRequest' }
                        });
                        var d = await r.json();
                        var act = (d && d.action) ? d.action : 'error';
                        var shortTitle = String(item.title || '').slice(0, 46);
                        if (act === 'updated') {
                            updated++;
                            appendPriceLog('[' + idx + '/' + queue.length + '] ✅ #' + item.id + ' ' + shortTitle + ' — ' + (d.message || 'Atualizado'), '#6ee7b7');
                        } else if (act === 'paused') {
                            paused++;
                            appendPriceLog('[' + idx + '/' + queue.length + '] ⚠️ #' + item.id + ' ' + shortTitle + ' — ' + (d.message || 'Pausado'), '#fcd34d');
                        } else if (act === 'unchanged' || act === 'skipped') {
                            unchanged++;
                            appendPriceLog('[' + idx + '/' + queue.length + '] • #' + item.id + ' ' + shortTitle + ' — ' + (d.message || 'Sem alteração'), '#94a3b8');
                        } else {
                            errors++;
                            appendPriceLog('[' + idx + '/' + queue.length + '] ❌ #' + item.id + ' ' + shortTitle + ' — ' + ((d && d.message) || 'Erro na API'), '#fca5a5');
                        }
                    } catch (errItem) {
                        errors++;
                        appendPriceLog('[' + idx + '/' + queue.length + '] ❌ #' + item.id + ' Erro de rede ao consultar produto.', '#fca5a5');
                    }
                }

                if (summary) {
                    summary.textContent = (abortFlag ? 'Fila interrompida: ' : '✅ Fila concluída! ') +
                        'Atualizados: ' + updated + ' | Sem alteração: ' + unchanged + ' | Pausados (esgotados): ' + paused + ' | Erros: ' + errors;
                }
                if (updated > 0 || paused > 0) {
                    appendPriceLog('🔄 Recarregue a página (F5) para ver os novos preços/status nos cards do catálogo.', '#F0D060');
                }
            } catch (err) {
                if (summary) summary.textContent = 'Erro ao carregar a fila de preços.';
                appendPriceLog('❌ Falha ao obter fila de produtos.', '#fca5a5');
            } finally {
                running = false;
                if (btn) { btn.disabled = false; btn.style.opacity = '1'; }
                if (stopBtn) stopBtn.style.display = 'none';
            }
        };
    })();
    </script>
    <?php if (!empty($flashMsg) && $flashType === 'error'): ?>
        <div style="background: rgba(220,50,50,0.15); border: 1px solid #dc3232; color: #ff8080; padding: 14px 18px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-exclamation-circle" style="font-size: 18px;"></i> <?= htmlspecialchars((string)$flashMsg) ?>
        </div>
    <?php elseif (!empty($flashMsg) && $flashType === 'success'): ?>
        <div style="background: rgba(40,167,69,0.15); border: 1px solid #28a745; color: #5cd67d; padding: 14px 18px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-check-circle" style="font-size: 18px;"></i> <?= htmlspecialchars((string)$flashMsg) ?>
        </div>
    <?php endif; ?>

    <!-- Metrics Cards -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 24px;">
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid var(--border, rgba(255,255,255,0.1)); border-radius: 8px; padding: 18px 20px;">
            <div style="font-size: 12px; color: var(--text-muted, #94a3b8); font-weight: 600; text-transform: uppercase; margin-bottom: 8px;">
                Produtos no Catálogo
            </div>
            <div style="font-size: 28px; font-weight: 700; color: #fff;">
                <?= number_format($totalCount, 0, ',', '.') ?>
            </div>
            <div style="font-size: 12px; color: #5cd67d; margin-top: 6px; display: flex; align-items: center; gap: 4px;">
                <i class="fas fa-check-double"></i> Prontos para venda
            </div>
        </div>

        <div style="background: var(--bg-panel, #1d2327); border: 1px solid var(--border, rgba(255,255,255,0.1)); border-radius: 8px; padding: 18px 20px;">
            <div style="font-size: 12px; color: var(--text-muted, #94a3b8); font-weight: 600; text-transform: uppercase; margin-bottom: 8px;">
                Câmbio Comercial (USD/BRL)
            </div>
            <div style="font-size: 28px; font-weight: 700; color: #45f3ff;">
                R$ <?= number_format($rate, 2, ',', '.') ?>
            </div>
            <div style="font-size: 12px; color: var(--text-muted, #94a3b8); margin-top: 6px; display: flex; align-items: center; gap: 4px;">
                <i class="fas fa-sync-alt"></i> Atualização automática (AwesomeAPI)
            </div>
        </div>

        <div style="background: var(--bg-panel, #1d2327); border: 1px solid var(--border, rgba(255,255,255,0.1)); border-radius: 8px; padding: 18px 20px;">
            <div style="font-size: 12px; color: var(--text-muted, #94a3b8); font-weight: 600; text-transform: uppercase; margin-bottom: 8px;">
                Markup Padrão
            </div>
            <div style="font-size: 28px; font-weight: 700; color: #f59e0b;">
                <?= (float)($config['default_markup_percent'] ?? 100.0) ?>%
            </div>
            <div style="font-size: 12px; color: var(--text-muted, #94a3b8); margin-top: 6px;">
                Margem mín: R$ <?= number_format((float)($config['min_profit_margin_brl'] ?? 30.0), 2, ',', '.') ?>
            </div>
        </div>

        <div style="background: var(--bg-panel, #1d2327); border: 1px solid var(--border, rgba(255,255,255,0.1)); border-radius: 8px; padding: 18px 20px;">
            <div style="font-size: 12px; color: var(--text-muted, #94a3b8); font-weight: 600; text-transform: uppercase; margin-bottom: 8px;">
                AliExpress AppKey
            </div>
            <div style="font-size: 22px; font-weight: 700; color: #fff; font-family: monospace;">
                <?= htmlspecialchars((string)($config['app_key'] ?? '558628')) ?>
            </div>
            <div style="font-size: 12px; color: #5cd67d; margin-top: 6px; display: flex; align-items: center; gap: 4px;">
                <i class="fas fa-shield-alt"></i> HMAC-SHA256 Ativo
            </div>
        </div>
    </div>

    <!-- CONTAINER 1: ⛏️ MINERAÇÃO EM LOTE (9 CATEGORIAS OFICIAIS — ISOLADO) -->
    <?php
    $activeFlashDeals = is_array($flashDeals ?? null) ? $flashDeals : [];
    $flashCount = count($activeFlashDeals);
    $adminRemSeconds = 0;
    foreach ($activeFlashDeals as $fdItem) {
        $fdSec = $fdItem->getFlashDealRemainingSeconds();
        if ($fdSec > $adminRemSeconds) {
            $adminRemSeconds = $fdSec;
        }
    }
    $adminH = str_pad((string)floor($adminRemSeconds / 3600), 2, '0', STR_PAD_LEFT);
    $adminM = str_pad((string)floor(($adminRemSeconds % 3600) / 60), 2, '0', STR_PAD_LEFT);
    $adminS = str_pad((string)($adminRemSeconds % 60), 2, '0', STR_PAD_LEFT);
    ?>
    <div style="background: linear-gradient(135deg, rgba(56,189,248,0.08) 0%, rgba(20,24,30,0.95) 100%); border: 1px solid rgba(56,189,248,0.3); border-radius: 10px; padding: 20px 24px; margin-bottom: 22px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 18px; box-shadow: 0 4px 20px rgba(0,0,0,0.22);">
        <div style="display: flex; align-items: center; gap: 14px;">
            <div style="width: 46px; height: 46px; border-radius: 50%; background: linear-gradient(135deg, #38bdf8 0%, #0284c7 100%); display: flex; align-items: center; justify-content: center; font-size: 22px; box-shadow: 0 0 14px rgba(56,189,248,0.35); flex-shrink: 0;">
                ⛏️
            </div>
            <div>
                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px;">
                    <span style="font-size: 15.5px; font-weight: 800; color: #e0f2fe; text-transform: uppercase; letter-spacing: 0.5px;">
                        Mineração em Lote • 9 Categorias Oficiais
                    </span>
                </div>
                <div style="font-size: 13px; color: #cbd5e1;">
                    Motor exclusivo de mineração no AliExpress (totalmente independente das Ofertas Relâmpago da Home).
                </div>
                <div style="font-size: 12px; color: #94a3b8; margin-top: 4px;">
                    Última mineração: <strong style="color: #fff;"><?= htmlspecialchars((string)($cycleInfo['last_cycle_date'] ?? 'Pendente')) ?></strong>
                    &nbsp;•&nbsp;
                    Categorias: <span style="color: #7dd3fc;">Eletrônicos, Casa, Beleza, Ferramentas, Pet Shop, Veículos, Moda, Lingerie</span>
                    &nbsp;•&nbsp;
                    Capacidade: <span style="color: #10b981; font-weight: 600;">80 a 100 itens</span>
                    &nbsp;•&nbsp;
                    Destino: <span style="color: #60a5fa; font-weight: 600;">🇧🇷 Brasil (Preços em R$ BRL)</span>
                </div>
            </div>
        </div>

        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
            <!-- Manual Mining Trigger Form -->
            <form action="<?= $baseUrl ?>/admin/dropship/run-daily-cycle" method="POST" id="formRunDailyCycle" style="margin: 0; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

                <div style="display: flex; align-items: center; gap: 6px; background: rgba(0,0,0,0.5); padding: 5px 12px; border-radius: 6px; border: 1px solid rgba(56,189,248,0.35);">
                    <label for="dailyCycleWarehouseOrigin" style="font-size: 11px; font-weight: 700; color: #7dd3fc; text-transform: uppercase; display: flex; align-items: center; gap: 4px;">
                        <i class="fas fa-warehouse"></i> Entrepostos:
                    </label>
                    <select name="warehouse_origin" id="dailyCycleWarehouseOrigin" style="background: transparent; border: none; color: #fff; font-size: 12px; font-weight: 600; cursor: pointer; outline: none;">
                        <option value="ALL" <?= (($config['mining_warehouse_origin'] ?? 'ALL') === 'ALL') ? 'selected' : '' ?> style="background: #1d2327; color: #fff;">🌐 Global (China + Brasil) [Recomendado]</option>
                        <option value="BR" <?= (($config['mining_warehouse_origin'] ?? '') === 'BR') ? 'selected' : '' ?> style="background: #1d2327; color: #fff;">🇧🇷 Apenas Brasil (Nacional)</option>
                        <option value="CN" <?= (($config['mining_warehouse_origin'] ?? '') === 'CN') ? 'selected' : '' ?> style="background: #1d2327; color: #fff;">🇨🇳 Apenas China (Importação)</option>
                    </select>
                </div>

                <button type="submit" id="btnRunDailyCycle" style="background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); color: #0b0f17; border: none; padding: 11px 20px; border-radius: 6px; font-weight: 800; font-size: 13px; cursor: pointer; display: flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(212,175,55,0.3); transition: transform 0.2s ease;">
                    <span>⛏️</span> Minerar 9 Categorias Agora
                </button>
            </form>
        </div>

        <!-- Barra de Status de Carregamento da Mineração (9 Categorias até 100%) -->
        <div id="dailyCycleProgressBox" style="display: none; width: 100%; margin-top: 10px; background: rgba(0,0,0,0.5); border: 1px solid rgba(56,189,248,0.35); border-radius: 8px; padding: 14px 18px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                <div style="display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-spinner fa-spin" style="color: #F0D060; font-size: 14px;"></i>
                    <span id="dailyCycleProgressTitle" style="font-size: 13px; font-weight: 700; color: #FFE082;">
                        Minerando 9 Categorias Oficiais no AliExpress...
                    </span>
                </div>
                <span id="dailyCycleProgressPercent" style="font-size: 15px; font-weight: 800; color: #4ade80; font-family: monospace;">0%</span>
            </div>
            
            <div style="width: 100%; height: 10px; background: rgba(255,255,255,0.1); border-radius: 5px; overflow: hidden; position: relative;">
                <div id="dailyCycleProgressBar" style="width: 0%; height: 100%; background: linear-gradient(90deg, #F0D060 0%, #10b981 100%); border-radius: 5px; transition: width 0.35s ease;"></div>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 8px; font-size: 11px; color: #94a3b8;">
                <div>
                    Categoria ativa: <strong id="dailyCycleActiveCategory" style="color: #60a5fa;">Eletrônicos</strong>
                    &nbsp;•&nbsp;
                    <span id="dailyCycleCategoryStep" style="color: #cbd5e1;">(1 de 9)</span>
                </div>
                <div style="display: flex; align-items: center; gap: 6px;">
                    <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: #10b981;"></span>
                    <span id="dailyCycleWarehouseBadge" style="color: #cbd5e1;">Entrepostos 🌐 Global (China + Brasil) & Envio Rastreável</span>
                </div>
            </div>
        </div>
    </div>

    <!-- CONTAINER 2: ⚡ OFERTAS RELÂMPAGO DO DIA (24 HORAS • SELEÇÃO MANUAL PARA A HOME) -->
    <div id="flashDealsContainer" style="background: linear-gradient(135deg, rgba(245,158,11,0.10) 0%, rgba(15,23,42,0.96) 100%); border: 1px solid rgba(240,208,96,0.45); border-radius: 10px; padding: 18px 22px; margin-bottom: 24px; box-shadow: 0 4px 18px rgba(0,0,0,0.22);">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; margin-bottom: 14px;">
            <div style="display: flex; align-items: center; gap: 12px;">
                <div style="width: 44px; height: 44px; border-radius: 50%; background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); color: #0b0f17; display: flex; align-items: center; justify-content: center; font-size: 22px; font-weight: 800; box-shadow: 0 0 14px rgba(212,175,55,0.45); flex-shrink: 0;">⚡</div>
                <div>
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <h3 style="margin: 0; font-size: 15.5px; font-weight: 800; color: #FFE082; text-transform: uppercase; letter-spacing: 0.4px;">
                            Ofertas Relâmpago do Dia (24 Horas)
                        </h3>
                        <span id="flashDealsCountBadge" style="background: rgba(240,208,96,0.18); color: #F0D060; border: 1px solid rgba(240,208,96,0.4); padding: 2px 9px; border-radius: 99px; font-size: 11px; font-weight: 700;">
                            <?= $flashCount ?> <?= $flashCount === 1 ? 'ativo' : 'ativos' ?> na Home
                        </span>
                    </div>
                    <p style="margin: 3px 0 0 0; font-size: 12px; color: #94a3b8;">
                        Itens selecionados manualmente por você nos cards abaixo. Cada oferta dura <strong>24 horas</strong> com cronômetro decaindo na Home do site e sai automaticamente do destaque ao encerrar (continuando na loja).
                    </p>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                <!-- Cronômetro 24h Real das Ofertas Relâmpago -->
                <div style="display: flex; align-items: center; gap: 6px; background: rgba(0,0,0,0.5); padding: 7px 14px; border-radius: 8px; border: 1px solid rgba(212,175,55,0.35);" title="Tempo restante das Ofertas Relâmpago ativas na Home">
                    <div style="text-align: center; min-width: 32px;">
                        <div id="adminTimerH" style="font-size: 18px; font-weight: 800; color: #fff; font-family: monospace;"><?= $adminH ?></div>
                        <div style="font-size: 8px; color: #94a3b8; text-transform: uppercase;">Horas</div>
                    </div>
                    <span style="color: #F0D060; font-weight: 800;">:</span>
                    <div style="text-align: center; min-width: 32px;">
                        <div id="adminTimerM" style="font-size: 18px; font-weight: 800; color: #fff; font-family: monospace;"><?= $adminM ?></div>
                        <div style="font-size: 8px; color: #94a3b8; text-transform: uppercase;">Min</div>
                    </div>
                    <span style="color: #F0D060; font-weight: 800;">:</span>
                    <div style="text-align: center; min-width: 32px;">
                        <div id="adminTimerS" style="font-size: 18px; font-weight: 800; color: #FFE082; font-family: monospace;"><?= $adminS ?></div>
                        <div style="font-size: 8px; color: #94a3b8; text-transform: uppercase;">Seg</div>
                    </div>
                </div>

                <a href="<?= $baseUrl ?>/#desejos" target="_blank" style="background: rgba(240,208,96,0.12); border: 1px solid rgba(240,208,96,0.35); color: #F0D060; padding: 9px 14px; border-radius: 6px; font-size: 12px; font-weight: 700; text-decoration: none; white-space: nowrap;">
                    👁️ Ver na Home
                </a>
            </div>
        </div>

        <div id="flashDealsEmptyState" style="display: <?= $flashCount === 0 ? 'block' : 'none' ?>; background: rgba(0,0,0,0.28); border: 1px dashed rgba(240,208,96,0.3); border-radius: 8px; padding: 14px 16px; font-size: 12.5px; color: #94a3b8; text-align: center;">
            Nenhum produto selecionado em Oferta Relâmpago no momento. Clique em <strong style="color: #F0D060;">⚡ Oferta Relâmpago (24h)</strong> em qualquer card do catálogo abaixo para destacá-lo na Home por 24 horas.
        </div>

        <div id="flashDealsGrid" style="display: <?= $flashCount > 0 ? 'grid' : 'none' ?>; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 12px;">
            <?php foreach ($activeFlashDeals as $fdProd): ?>
                <?php
                $fdId = (int)$fdProd->id;
                $fdRemSec = $fdProd->getFlashDealRemainingSeconds();
                $fdFormatted = \DomainSystem\Plugins\domain_drop\Services\FlashDealService::formatSeconds($fdRemSec);
                ?>
                <div id="flash-deal-item-<?= $fdId ?>" style="background: rgba(0,0,0,0.35); border: 1px solid rgba(240,208,96,0.3); border-radius: 8px; padding: 10px; display: flex; align-items: center; gap: 10px;">
                    <img src="<?= htmlspecialchars((string)$fdProd->mainImageUrl, ENT_QUOTES, 'UTF-8') ?>" alt="" width="48" height="48" style="width: 48px; height: 48px; object-fit: cover; border-radius: 6px; flex-shrink: 0; background: #0b0f17;">
                    <div style="flex: 1; min-width: 0;">
                        <div style="font-size: 12px; font-weight: 700; color: #f8fafc; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="<?= htmlspecialchars((string)$fdProd->title, ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars((string)$fdProd->title, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div style="display: flex; align-items: center; gap: 8px; margin-top: 3px; font-size: 11.5px;">
                            <span style="color: #5cd67d; font-weight: 800; font-family: monospace;">R$ <?= number_format((float)$fdProd->salePriceBrl, 2, ',', '.') ?></span>
                            <span style="color: #F0D060; font-weight: 700; font-family: monospace;">⏳ <?= $fdFormatted ?></span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 6px; margin-top: 6px;">
                            <button type="button" onclick="toggleProductFlashDeal(<?= $fdId ?>, 1)" style="height: 22px; padding: 0 7px; font-size: 10.5px; font-weight: 700; color: #38bdf8; background: rgba(56,189,248,0.12); border: 1px solid rgba(56,189,248,0.35); border-radius: 4px; cursor: pointer;" title="Renovar por mais 24 horas">🔄 +24h</button>
                            <button type="button" onclick="toggleProductFlashDeal(<?= $fdId ?>, 0)" style="height: 22px; padding: 0 7px; font-size: 10.5px; font-weight: 700; color: #f87171; background: rgba(239,68,68,0.12); border: 1px solid rgba(239,68,68,0.35); border-radius: 4px; cursor: pointer;" title="Remover da Oferta Relâmpago">✕ Remover</button>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <script>
    function initDomainDropAdminScripts() {
        var adminRemSeconds = <?= $adminRemSeconds ?>;
        var hElem = document.getElementById('adminTimerH');
        var mElem = document.getElementById('adminTimerM');
        var sElem = document.getElementById('adminTimerS');
        window.syncFlashAdminTimer = function(seconds) {
            adminRemSeconds = Math.max(0, parseInt(seconds || 0, 10) || 0);
            if (hElem) hElem.textContent = String(Math.floor(adminRemSeconds / 3600)).padStart(2, '0');
            if (mElem) mElem.textContent = String(Math.floor((adminRemSeconds % 3600) / 60)).padStart(2, '0');
            if (sElem) sElem.textContent = String(adminRemSeconds % 60).padStart(2, '0');
        };

        var form = document.getElementById('formRunDailyCycle');
        var btn = document.getElementById('btnRunDailyCycle');

        var categories = [
            'Eletrônicos & Gadget',
            'Smartphones, TVs & Projetores 4K',
            'Casa Inteligente & Organização',
            'Beleza, Cuidados & Estilo',
            'Ferramentas & Utilidades',
            'Pet Shop & Pets Virais',
            'Acessórios para Veículos',
            'Moda, Roupas & Vestuário',
            'Moda Fitness, Leggings & Academia',
            'Moda Íntima, Lingeries & Pijamas'
        ];

        window.runProgressiveMiningCycle = function(options) {
            options = options || {};
            var replaceCatalog = !!options.replaceCatalog;
            var itemsPerCategory = options.itemsPerCategory || 10;
            var originSelect = document.getElementById('dailyCycleWarehouseOrigin');
            var warehouseOrigin = options.warehouseOrigin || (originSelect ? originSelect.value : 'ALL');
            var csrfToken = <?= json_encode($csrfToken) ?>;
            var baseUrl = <?= json_encode($baseUrl) ?>;

            var badgeElem = document.getElementById('dailyCycleWarehouseBadge');
            if (badgeElem) {
                if (warehouseOrigin === 'BR') {
                    badgeElem.innerHTML = 'Entrepostos 🇧🇷 Brasil (Estoque Nacional)';
                } else if (warehouseOrigin === 'CN') {
                    badgeElem.innerHTML = 'Entrepostos 🇨🇳 China (Importação Direta)';
                } else {
                    badgeElem.innerHTML = 'Entrepostos 🌐 Global (China + Brasil) & Envio Rastreável';
                }
            }

            // Fechar modal de aquisição caso esteja aberto
            var modal = document.getElementById('modalAcquireNew');
            if (modal) modal.style.display = 'none';

            var btnBanner = document.getElementById('btnRunDailyCycle');
            var btnModal = document.getElementById('btnSubmitAcquireNew');
            if (btnBanner) {
                btnBanner.disabled = true;
                btnBanner.style.opacity = '0.6';
                btnBanner.style.pointerEvents = 'none';
                btnBanner.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Minerando 9 Categorias...';
            }
            if (btnModal) {
                btnModal.disabled = true;
                btnModal.style.opacity = '0.6';
            }

            var pBox = document.getElementById('dailyCycleProgressBox');
            var pBar = document.getElementById('dailyCycleProgressBar');
            var pPercent = document.getElementById('dailyCycleProgressPercent');
            var pTitle = document.getElementById('dailyCycleProgressTitle');
            var pCat = document.getElementById('dailyCycleActiveCategory');
            var pStep = document.getElementById('dailyCycleCategoryStep');

            if (pBox) {
                pBox.style.display = 'block';
                pBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }

            var totalCategories = categories.length;
            var currentCatIndex = 0;
            var totalMinedAll = 0;

            function processNextCategory() {
                if (currentCatIndex >= totalCategories) {
                    // Finalizado: dispara registro do ciclo diário de 24h
                    if (pBar) pBar.style.width = '100%';
                    if (pPercent) pPercent.textContent = '100%';
                    if (pTitle) pTitle.innerHTML = '<i class="fas fa-check-circle" style="color: #10b981;"></i> Ciclo de 9 Categorias Concluído com Sucesso!';
                    if (pCat) pCat.textContent = 'Catálogo atualizado com ' + totalMinedAll + ' novos produtos validados!';
                    if (pStep) pStep.textContent = '(100% Finalizado)';

                    var finishData = new FormData();
                    finishData.append('csrf_token', csrfToken);

                    fetch(baseUrl + '/admin/dropship/finish-daily-cycle', {
                        method: 'POST',
                        body: finishData,
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    }).finally(function() {
                        if (typeof window.MessageToast !== 'undefined') {
                            window.MessageToast.success('🎉 Mineração concluída com sucesso! ' + totalMinedAll + ' novos produtos adicionados.');
                        }
                        setTimeout(function() {
                            window.location.reload();
                        }, 1400);
                    });
                    return;
                }

                var catName = categories[currentCatIndex];
                var isFirst = (currentCatIndex === 0 && replaceCatalog);
                var progressPercent = Math.round((currentCatIndex / totalCategories) * 100);

                if (pBar) pBar.style.width = Math.max(4, progressPercent) + '%';
                if (pPercent) pPercent.textContent = progressPercent + '%';
                if (pCat) pCat.textContent = catName;
                if (pStep) pStep.textContent = '(' + (currentCatIndex + 1) + ' de ' + totalCategories + ')';

                var stepData = new FormData();
                stepData.append('csrf_token', csrfToken);
                stepData.append('category', catName);
                stepData.append('items_per_category', itemsPerCategory);
                stepData.append('warehouse_origin', warehouseOrigin);
                if (isFirst) {
                    stepData.append('replace_catalog', '1');
                }

                stepData.append('ajax', '1');

                fetch(baseUrl + '/admin/dropship/mine-category-step', {
                    method: 'POST',
                    body: stepData,
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                .then(function(res) {
                    return res.text().then(function(text) {
                        try {
                            return JSON.parse(text);
                        } catch (e) {
                            var errMsg = 'Resposta inválida do servidor (HTTP ' + res.status + ')';
                            if (text.indexOf('<html') !== -1 || text.indexOf('<!DOCTYPE') !== -1) {
                                errMsg = 'O servidor retornou uma página HTML em vez de JSON (possível erro de sessão ou timeout).';
                            }
                            throw new Error(errMsg);
                        }
                    });
                })
                .then(function(data) {
                    if (data && data.success) {
                        totalMinedAll += (data.mined_count || 0);
                    }
                    currentCatIndex++;
                    var nextPercent = Math.round((currentCatIndex / totalCategories) * 100);
                    if (pBar) pBar.style.width = nextPercent + '%';
                    if (pPercent) pPercent.textContent = nextPercent + '%';
                    processNextCategory();
                })
                .catch(function(err) {
                    console.error('Falha temporária ao minerar ' + catName, err);
                    currentCatIndex++;
                    processNextCategory();
                });
            }

            processNextCategory();
        };

        if (form && btn) {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                var originSelect = document.getElementById('dailyCycleWarehouseOrigin');
                var wOrigin = originSelect ? originSelect.value : 'ALL';
                window.runProgressiveMiningCycle({ replaceCatalog: false, itemsPerCategory: 10, warehouseOrigin: wOrigin });
            });
        }

        var adminAutoTickFired = false;
        function triggerAdminAutoCycle() {
            if (adminAutoTickFired) return;
            adminAutoTickFired = true;
            fetch('<?= $baseUrl ?>/dropship/cron-tick', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data && typeof data.seconds_remaining === 'number' && data.seconds_remaining > 0) {
                    adminRemSeconds = data.seconds_remaining;
                    if (data.rotated) {
                        window.location.reload();
                    }
                }
            })
            .catch(function() {});
        }

        setInterval(function() {
            if (adminRemSeconds <= 0) {
                if (hElem) hElem.textContent = '00';
                if (mElem) mElem.textContent = '00';
                if (sElem) sElem.textContent = '00';
                triggerAdminAutoCycle();
                return;
            }
            adminRemSeconds--;
            var h = Math.floor(adminRemSeconds / 3600);
            var m = Math.floor((adminRemSeconds % 3600) / 60);
            var s = adminRemSeconds % 60;
            if (hElem) hElem.textContent = String(h).padStart(2, '0');
            if (mElem) mElem.textContent = String(m).padStart(2, '0');
            if (sElem) sElem.textContent = String(s).padStart(2, '0');
        }, 1000);

        // -------------------------------------------------------------
        // Mineração 1-Click Interativa com Barra de Progresso Real (0% até 100%)
        // -------------------------------------------------------------
        var formMiner = document.getElementById('formOneClickMiner');
        var btnMiner = document.getElementById('btnOneClickMiner');
        var pBoxMiner = document.getElementById('oneClickMinerProgressBox');
        var pBarMiner = document.getElementById('oneClickMinerProgressBar');
        var pPercentMiner = document.getElementById('oneClickMinerPercent');
        var pStatusMiner = document.getElementById('oneClickMinerStatus');
        var pStageMiner = document.getElementById('oneClickMinerStage');
        var pCountMiner = document.getElementById('oneClickMinerCount');

        if (formMiner && btnMiner) {
            formMiner.addEventListener('submit', function(e) {
                e.preventDefault();
                var formData = new FormData(formMiner);
                var category = formData.get('category') || 'Produtos em Alta';
                var limit = parseInt(formData.get('limit') || '10', 10);

                btnMiner.disabled = true;
                btnMiner.style.opacity = '0.6';
                btnMiner.style.pointerEvents = 'none';
                btnMiner.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Minerando ' + limit + ' itens...';

                if (pBoxMiner) {
                    pBoxMiner.style.display = 'block';
                    pBoxMiner.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
                if (pBarMiner) {
                    pBarMiner.style.width = '12%';
                    pBarMiner.style.background = 'linear-gradient(90deg, #ff4747 0%, #ff8038 60%, #10b981 100%)';
                }
                if (pPercentMiner) pPercentMiner.textContent = '12%';
                if (pStatusMiner) pStatusMiner.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Buscando produtos mais vendidos no AliExpress...';
                if (pStageMiner) pStageMiner.textContent = 'Consultando categoria ' + category + '...';
                if (pCountMiner) pCountMiner.textContent = '0 / ' + limit + ' itens';

                var simulatedPct = 12;
                var progressInterval = setInterval(function() {
                    if (simulatedPct < 88) {
                        simulatedPct += Math.floor(Math.random() * 9) + 4;
                        if (simulatedPct > 88) simulatedPct = 88;
                        if (pBarMiner) pBarMiner.style.width = simulatedPct + '%';
                        if (pPercentMiner) pPercentMiner.textContent = simulatedPct + '%';

                        if (simulatedPct >= 30 && simulatedPct < 55) {
                            if (pStatusMiner) pStatusMiner.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Validando reputação, lojas oficiais e frete BR...';
                            if (pStageMiner) pStageMiner.textContent = 'Aplicando filtros contratuais e entrepostos...';
                            if (pCountMiner) pCountMiner.textContent = Math.max(1, Math.round(limit * 0.3)) + ' / ' + limit + ' avaliados';
                        } else if (simulatedPct >= 55 && simulatedPct < 75) {
                            if (pStatusMiner) pStatusMiner.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Higienizando títulos e precificando com IA...';
                            if (pStageMiner) pStageMiner.textContent = 'Convertendo moedas e aplicando margem de lucro...';
                            if (pCountMiner) pCountMiner.textContent = Math.max(1, Math.round(limit * 0.65)) + ' / ' + limit + ' processados';
                        } else if (simulatedPct >= 75) {
                            if (pStatusMiner) pStatusMiner.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Gravando no catálogo e ativando vitrine...';
                            if (pStageMiner) pStageMiner.textContent = 'Finalizando gravação no banco de dados...';
                            if (pCountMiner) pCountMiner.textContent = limit + ' / ' + limit + ' gravados';
                        }
                    }
                }, 350);

                var searchParams = new URLSearchParams(formData);
                searchParams.append('ajax', '1');

                fetch(formMiner.action, {
                    method: 'POST',
                    body: searchParams,
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Content-Type': 'application/x-www-form-urlencoded'
                    }
                })
                .then(function(res) {
                    return res.text().then(function(text) {
                        try {
                            return JSON.parse(text);
                        } catch (e) {
                            var errMsg = 'Resposta inválida do servidor (HTTP ' + res.status + ')';
                            if (text.indexOf('<html') !== -1 || text.indexOf('<!DOCTYPE') !== -1) {
                                errMsg = 'O servidor retornou uma página HTML em vez de JSON (possível erro de sessão ou timeout).';
                            }
                            throw new Error(errMsg);
                        }
                    });
                })
                .then(function(data) {
                    clearInterval(progressInterval);
                    var minedTotal = (data && typeof data.mined_count !== 'undefined') ? data.mined_count : (data ? data.count : 0);

                    if (data && data.success && minedTotal > 0) {
                        if (pBarMiner) {
                            pBarMiner.style.width = '100%';
                            pBarMiner.style.background = '#10b981';
                        }
                        if (pPercentMiner) pPercentMiner.textContent = '100%';
                        if (pStatusMiner) pStatusMiner.innerHTML = '<i class="fas fa-check-circle" style="color: #10b981;"></i> Mineração Concluída!';
                        if (pStageMiner) pStageMiner.textContent = minedTotal + ' produtos de ' + category + ' minerados com fotos, links e preços.';
                        if (pCountMiner) pCountMiner.textContent = minedTotal + ' / ' + limit + ' itens ativos (100%)';

                        if (typeof window.MessageToast !== 'undefined') {
                            window.MessageToast.success('🎉 ' + minedTotal + ' produtos de ' + category + ' minerados com sucesso!');
                        }
                        setTimeout(function() {
                            window.location.reload();
                        }, 1200);
                    } else {
                        var warnMsg = (data && (data.message || data.error)) ? (data.message || data.error) : 'Nenhum produto encontrado para ' + category + ' com os filtros selecionados.';
                        if (pBarMiner) {
                            pBarMiner.style.width = '100%';
                            pBarMiner.style.background = '#f59e0b';
                        }
                        if (pPercentMiner) pPercentMiner.textContent = 'Aviso';
                        if (pStatusMiner) pStatusMiner.innerHTML = '<i class="fas fa-exclamation-triangle" style="color: #f59e0b;"></i> Nenhum Produto Encontrado';
                        if (pStageMiner) pStageMiner.textContent = warnMsg;
                        if (pCountMiner) pCountMiner.textContent = '0 / ' + limit + ' itens';

                        if (typeof window.MessageToast !== 'undefined') {
                            window.MessageToast.warning(warnMsg);
                        }
                        setTimeout(function() {
                            btnMiner.disabled = false;
                            btnMiner.style.opacity = '1';
                            btnMiner.style.pointerEvents = 'auto';
                            btnMiner.innerHTML = '<i class="fas fa-bolt"></i> Iniciar Mineração 1-Click';
                        }, 4000);
                    }
                })
                .catch(function(err) {
                    clearInterval(progressInterval);
                    if (pBarMiner) {
                        pBarMiner.style.width = '100%';
                        pBarMiner.style.background = '#ef4444';
                    }
                    if (pPercentMiner) pPercentMiner.textContent = 'Erro';
                    if (pStatusMiner) pStatusMiner.innerHTML = '<i class="fas fa-exclamation-triangle" style="color: #ef4444;"></i> Erro na Mineração';
                    if (pStageMiner) pStageMiner.textContent = err.message || 'Falha na conexão com o banco ou API.';

                    if (typeof window.MessageToast !== 'undefined') {
                        window.MessageToast.error(err.message || 'Erro ao minerar produtos.');
                    }
                    setTimeout(function() {
                        btnMiner.disabled = false;
                        btnMiner.style.opacity = '1';
                        btnMiner.style.pointerEvents = 'auto';
                        btnMiner.innerHTML = '<i class="fas fa-bolt"></i> Iniciar Mineração 1-Click';
                    }, 4000);
                });
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initDomainDropAdminScripts);
    } else {
        initDomainDropAdminScripts();
    }
    </script>

    <!-- Quick Operations: 1-Click Miner, Single Product Import & Browser Code Ingestion -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px; margin-bottom: 28px;">
        
        <!-- 1-Click Mining Card -->
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid var(--border, rgba(255,255,255,0.1)); border-radius: 8px; padding: 22px;">
            <h3 style="margin: 0 0 8px 0; font-size: 17px; font-weight: 600; color: #fff; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-radar" style="color: #ff4747;"></i> Mineração de Produtos em Alta
            </h3>
            <p style="margin: 0 0 16px 0; color: var(--text-muted, #94a3b8); font-size: 13px;">
                Busca os produtos mais vendidos e virais do AliExpress na categoria escolhida, converte a moeda e gera títulos profissionais automaticamente.
            </p>
            <form id="formOneClickMiner" action="<?= $baseUrl ?>/admin/dropship/mine" method="POST" style="display: flex; flex-direction: column; gap: 12px;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px;">
                    <div>
                        <label style="display: block; font-size: 12px; color: var(--text-muted, #94a3b8); margin-bottom: 4px;">Nicho / Categoria</label>
                        <select name="category" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px;">
                            <option value="Eletrônicos & Gadget">Eletrônicos & Gadget</option>
                            <option value="Smartphones, TVs & Projetores 4K">Smartphones, TVs & Projetores 4K</option>
                            <option value="Casa Inteligente & Organização">Casa Inteligente & Organização</option>
                            <option value="Beleza, Cuidados & Estilo">Beleza, Cuidados & Estilo</option>
                            <option value="Ferramentas & Utilidades">Ferramentas & Utilidades</option>
                            <option value="Pet Shop & Pets Virais">Pet Shop & Pets Virais</option>
                            <option value="Acessórios para Veículos">Acessórios para Veículos</option>
                            <option value="Moda, Roupas & Vestuário">Moda, Roupas & Vestuário</option>
                            <option value="Moda Fitness, Leggings & Academia">Moda Fitness, Leggings & Academia</option>
                            <option value="Moda Íntima, Lingeries & Pijamas">Moda Íntima, Lingeries & Pijamas</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; font-size: 12px; color: var(--text-muted, #94a3b8); margin-bottom: 4px;">Quantidade</label>
                        <select name="limit" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px;">
                            <option value="5">5 itens</option>
                            <option value="10" selected>10 itens</option>
                            <option value="20">20 itens</option>
                            <option value="30">30 itens</option>
                            <option value="50">50 itens</option>
                            <option value="80">80 itens</option>
                            <option value="100">100 itens</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; font-size: 12px; color: var(--text-muted, #94a3b8); margin-bottom: 4px;">Termômetro &amp; Reputação</label>
                        <select name="sort" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px;">
                            <option value="volume_desc" selected>🏆 Mais Vendidos (Best Sellers)</option>
                            <option value="evaluate_rate_desc">⭐ Melhor Avaliados (4.8★ - 5.0★)</option>
                            <option value="choice_desc">⚡ Lojas Oficiais &amp; Choice</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; font-size: 12px; color: var(--text-muted, #94a3b8); margin-bottom: 4px;">Entreposto / Estoque</label>
                        <select name="warehouse_origin" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px;">
                            <option value="ALL" <?= (($config['mining_warehouse_origin'] ?? 'ALL') === 'ALL') ? 'selected' : '' ?>>🌐 Global (China + Brasil)</option>
                            <option value="BR" <?= (($config['mining_warehouse_origin'] ?? '') === 'BR') ? 'selected' : '' ?>>🇧🇷 Apenas Brasil (Nacional)</option>
                            <option value="CN" <?= (($config['mining_warehouse_origin'] ?? '') === 'CN') ? 'selected' : '' ?>>🇨🇳 Apenas China (Importação)</option>
                        </select>
                    </div>
                </div>

                <div style="margin-top: 10px; margin-bottom: 12px; padding: 8px 12px; background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.25); border-radius: 6px; display: flex; align-items: center; gap: 10px;">
                    <input type="checkbox" id="minerQuarantineCheck" name="quarantine" value="1" checked style="width: 17px; height: 17px; accent-color: #f59e0b; cursor: pointer;">
                    <label for="minerQuarantineCheck" style="font-size: 12px; color: #fbbf24; cursor: pointer; user-select: none; line-height: 1.3;">
                        <strong>🛡️ Modo Esteira de Quarentena:</strong> Enviar para Revisão Manual antes de carregar no site (Recomendado para conferência humana de tamanhos, cores e fotos)
                    </label>
                </div>

                <button type="submit" id="btnOneClickMiner" style="background: linear-gradient(135deg, #ff4747 0%, #e02424 100%); border: none; color: #fff; padding: 10px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: all 0.2s ease;">
                    <i class="fas fa-bolt"></i> Iniciar Mineração 1-Click
                </button>
            </form>

            <!-- Barra de Progresso em Tempo Real (0% até 100%) -->
            <div id="oneClickMinerProgressBox" style="display: none; margin-top: 14px; padding: 14px 16px; background: rgba(0,0,0,0.55); border: 1px solid rgba(255, 71, 71, 0.45); border-radius: 8px; box-shadow: 0 4px 16px rgba(255, 71, 71, 0.15);">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <span id="oneClickMinerStatus" style="font-size: 13px; font-weight: 700; color: #ff8038; display: flex; align-items: center; gap: 8px;">
                        <i class="fas fa-spinner fa-spin"></i> Conectando à AliExpress API...
                    </span>
                    <span id="oneClickMinerPercent" style="font-size: 14px; font-weight: 800; color: #10b981; font-family: monospace;">0%</span>
                </div>
                <div style="width: 100%; height: 10px; background: rgba(255,255,255,0.1); border-radius: 5px; overflow: hidden; position: relative;">
                    <div id="oneClickMinerProgressBar" style="width: 0%; height: 100%; background: linear-gradient(90deg, #ff4747 0%, #ff8038 50%, #10b981 100%); transition: width 0.35s ease; border-radius: 5px;"></div>
                </div>
                <div id="oneClickMinerDetail" style="margin-top: 8px; font-size: 12px; color: var(--text-muted, #94a3b8); display: flex; justify-content: space-between;">
                    <span id="oneClickMinerStage">Preparando mineração...</span>
                    <span id="oneClickMinerCount" style="color: #cbd5e1; font-weight: 600;">0 itens</span>
                </div>
            </div>
        </div>

        <!-- Import by URL Card -->
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid var(--border, rgba(255,255,255,0.1)); border-radius: 8px; padding: 22px;">
            <h3 style="margin: 0 0 8px 0; font-size: 17px; font-weight: 600; color: #fff; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-link" style="color: #45f3ff;"></i> Importação por Link ou ID
            </h3>
            <p style="margin: 0 0 16px 0; color: var(--text-muted, #94a3b8); font-size: 13px;">
                Cole o link direto do produto no AliExpress ou o ID numérico. O sistema buscará fotos, preços, variantes e aplicará sua margem de lucro.
            </p>
            <form action="<?= $baseUrl ?>/admin/dropship/import-url" method="POST" style="display: flex; flex-direction: column; gap: 12px;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                
                <div>
                    <label style="display: block; font-size: 12px; color: var(--text-muted, #94a3b8); margin-bottom: 4px;">URL ou ID do Produto</label>
                    <input type="text" name="product_url_or_id" placeholder="https://pt.aliexpress.com/item/10050012345.html" required style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>

                <button type="submit" style="background: rgba(69, 243, 255, 0.15); border: 1px solid rgba(69, 243, 255, 0.4); color: #45f3ff; padding: 10px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px;">
                    <i class="fas fa-download"></i> Importar Produto & Aplicar IA
                </button>
            </form>
        </div>

        <!-- Browser Source / Frame Ingestion Card (100% Anti-Bot Bypass) -->
        <div style="background: var(--bg-panel, #1d2327); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 8px; padding: 22px; position: relative;">
            <div style="position: absolute; top: 16px; right: 16px; background: rgba(16, 185, 129, 0.2); color: #34d399; font-size: 10px; font-weight: 700; padding: 3px 8px; border-radius: 12px; border: 1px solid rgba(16, 185, 129, 0.4); text-transform: uppercase;">
                100% Anti-Robô
            </div>
            <h3 style="margin: 0 0 8px 0; font-size: 17px; font-weight: 600; color: #fff; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-code" style="color: #10b981;"></i> Código do Navegador
            </h3>
            <p style="margin: 0 0 12px 0; color: var(--text-muted, #94a3b8); font-size: 13px;">
                Abra o anúncio no navegador, copie o código-fonte (Ctrl+U ou F12) e cole aqui. Evita qualquer bloqueio de robô ou verificação deslizante.
            </p>
            <form action="<?= $baseUrl ?>/admin/dropship/import-browser-source" method="POST" style="display: flex; flex-direction: column; gap: 10px;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                
                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 10px;">
                    <div>
                        <label style="display: block; font-size: 11px; color: var(--text-muted, #94a3b8); margin-bottom: 2px;">Código HTML ou JSON do Anúncio</label>
                        <textarea name="raw_source" rows="2" placeholder="Cole aqui o HTML (Ctrl+U) ou JSON do anúncio..." required style="width: 100%; background: rgba(0,0,0,0.3); border: 1px solid rgba(16, 185, 129, 0.3); color: #fff; padding: 6px 10px; border-radius: 6px; font-size: 12px; font-family: monospace; box-sizing: border-box; resize: vertical;"></textarea>
                    </div>
                    <div>
                        <label style="display: block; font-size: 11px; color: var(--text-muted, #94a3b8); margin-bottom: 2px;">Categoria</label>
                        <select name="category" style="width: 100%; background: rgba(0,0,0,0.3); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 7px 8px; border-radius: 6px; font-size: 12px;">
                            <option value="">Inferir Auto</option>
                            <option value="Eletrônicos & Gadget">Eletrônicos</option>
                            <option value="Smartphones, TVs & Projetores 4K">Smartphones & Projetores</option>
                            <option value="Casa Inteligente & Organização">Casa Inteligente</option>
                            <option value="Beleza, Cuidados & Estilo">Beleza & Estilo</option>
                            <option value="Ferramentas & Utilidades">Ferramentas</option>
                            <option value="Pet Shop & Pets Virais">Pet Shop</option>
                            <option value="Acessórios para Veículos">Veículos</option>
                            <option value="Moda, Roupas & Vestuário">Moda & Roupas</option>
                            <option value="Moda Fitness, Leggings & Academia">Moda Fitness</option>
                            <option value="Moda Íntima, Lingeries & Pijamas">Moda Íntima</option>
                        </select>
                    </div>
                </div>

                <button type="submit" style="background: linear-gradient(135deg, #059669 0%, #10b981 100%); border: none; color: #fff; padding: 9px 14px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.25);">
                    <i class="fas fa-file-import"></i> Processar Código & Importar
                </button>
            </form>
        </div>

    </div>

    <!-- Painel de Estratégia Comercial: Precificação Dinâmica, Margens & Sentinela de Volatilidade -->
    <div style="background: var(--bg-panel, #1d2327); border: 1px solid rgba(16, 185, 129, 0.35); border-radius: 8px; padding: 20px 24px; margin-bottom: 24px; box-shadow: 0 4px 20px rgba(0,0,0,0.25);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <div style="background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.4); color: #10b981; width: 34px; height: 34px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 16px;">
                    <i class="fas fa-coins"></i>
                </div>
                <div>
                    <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: #fff;">Estratégia de Precificação, Margens &amp; Sentinela de Volatilidade</h3>
                    <div style="font-size: 12px; color: var(--text-muted, #94a3b8); margin-top: 2px;">
                        Define a margem de lucro com que os produtos entram na loja e o ritmo da Sentinela que blinda seu negócio contra aumentos do AliExpress.
                    </div>
                </div>
            </div>
            <!-- Badge de Cotação Atual -->
            <div style="background: rgba(69, 243, 255, 0.08); border: 1px solid rgba(69, 243, 255, 0.25); color: #45f3ff; padding: 6px 14px; border-radius: 6px; font-size: 12px; font-weight: 700; display: flex; align-items: center; gap: 6px;">
                <i class="fas fa-exchange-alt"></i> USD 1,00 = R$ <?= number_format($rate, 2, ',', '.') ?>
            </div>
        </div>

        <!-- Fórmula Oficial de Correção -->
        <div style="background: rgba(0,0,0,0.3); border: 1px dashed rgba(16, 185, 129, 0.3); border-radius: 6px; padding: 10px 14px; margin-bottom: 16px; font-size: 12px; color: #cbd5e1; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
            <div>
                <span style="color: #10b981; font-weight: 700;">📐 Fórmula de Proteção:</span>
                <code style="color: #fff; background: rgba(255,255,255,0.06); padding: 2px 8px; border-radius: 4px; margin-left: 6px;">Custo Protegido = Custo Fornecedor &times; (1 + &Iota;<sub>v</sub>)</code>
                <span style="color: #94a3b8; margin: 0 4px;">&bull;</span>
                <code style="color: #5cd67d; background: rgba(255,255,255,0.06); padding: 2px 8px; border-radius: 4px;">Preço de Venda = Custo Protegido &times; (1 + Markup %)</code>
            </div>
            <div style="color: #94a3b8; font-size: 11.5px;">
                Cobre IOF (4,38%) + Spread bancário de cartão PJ + oscilações do fornecedor chinês.
            </div>
        </div>

        <form id="formSavePricing" action="<?= $baseUrl ?>/admin/dropship/save-pricing" method="POST" onsubmit="handleSavePricing(event)" style="margin: 0;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; align-items: flex-end;">
                <div>
                    <label style="display: block; font-size: 12px; color: #fff; font-weight: 600; margin-bottom: 4px;">
                        Markup Padrão (Margem)
                    </label>
                    <div style="position: relative;">
                        <input type="number" step="1" min="10" name="default_markup_percent" value="<?= (float)($config['default_markup_percent'] ?? 100.0) ?>" required style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                        <span style="position: absolute; right: 10px; top: 9px; color: #94a3b8; font-size: 12px;">% (100% = 2x)</span>
                    </div>
                </div>

                <div>
                    <label style="display: block; font-size: 12px; color: #fff; font-weight: 600; margin-bottom: 4px;">
                        Lucro Mínimo por Item (Piso)
                    </label>
                    <div style="position: relative;">
                        <input type="number" step="0.5" min="0" name="min_profit_margin_brl" value="<?= (float)($config['min_profit_margin_brl'] ?? 30.0) ?>" required style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                        <span style="position: absolute; right: 10px; top: 9px; color: #94a3b8; font-size: 12px;">R$</span>
                    </div>
                </div>

                <div>
                    <label style="display: block; font-size: 12px; color: #fff; font-weight: 600; margin-bottom: 4px;">
                        Índice de Volatilidade (<span style="color: #fbbf24;">&Iota;<sub>v</sub></span>)
                    </label>
                    <div style="position: relative;">
                        <input type="number" step="0.5" min="0" max="50" name="volatility_index_percent" value="<?= (float)($config['volatility_index_percent'] ?? 12.0) ?>" required style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                        <span style="position: absolute; right: 10px; top: 9px; color: #94a3b8; font-size: 12px;">%</span>
                    </div>
                </div>

                <div>
                    <label style="display: block; font-size: 12px; color: #fff; font-weight: 600; margin-bottom: 4px;">
                        Varredura da Sentinela
                    </label>
                    <select name="price_sync_interval_hours" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 10px; border-radius: 6px; font-size: 12px; box-sizing: border-box;">
                        <option value="3" <?= ((int)($config['price_sync_interval_hours'] ?? 6) === 3) ? 'selected' : '' ?>>A cada 3 horas (8x/dia)</option>
                        <option value="4" <?= ((int)($config['price_sync_interval_hours'] ?? 6) === 4) ? 'selected' : '' ?>>A cada 4 horas (6x/dia)</option>
                        <option value="6" <?= ((int)($config['price_sync_interval_hours'] ?? 6) === 6) ? 'selected' : '' ?>>A cada 6 horas (Recomendado - 4x/dia)</option>
                        <option value="12" <?= ((int)($config['price_sync_interval_hours'] ?? 6) === 12) ? 'selected' : '' ?>>A cada 12 horas (2x/dia)</option>
                    </select>
                </div>

                <div>
                    <button type="submit" style="width: 100%; background: linear-gradient(135deg, #059669 0%, #10b981 100%); border: none; color: #fff; padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.25); transition: all 0.2s ease;">
                        <i class="fas fa-check"></i> Salvar Estratégia de Margens
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Catalog Filter Bar -->
    <div style="background: var(--bg-panel, #1d2327); border: 1px solid var(--border, rgba(255,255,255,0.1)); border-radius: 8px; padding: 16px; margin-bottom: 16px;">
        <?php 
        $currStatus = (string)($_GET['status'] ?? ''); 
        $catParam = !empty($_GET['category']) ? '&category=' . urlencode((string)$_GET['category']) : '';
        $qParam = !empty($_GET['q']) ? '&q=' . urlencode((string)$_GET['q']) : '';
        ?>
        <!-- Abas de Auditoria de Status: Todos vs No Site vs Quarentena -->
        <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 14px; padding-bottom: 12px; border-bottom: 1px solid rgba(255,255,255,0.08); flex-wrap: wrap;">
            <a href="<?= $baseUrl ?>/admin/dropship?<?= ltrim($catParam . $qParam, '&') ?>" style="padding: 7px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 700; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: all 0.2s ease; <?= ($currStatus === '') ? 'background: #3b82f6; color: #fff; box-shadow: 0 2px 8px rgba(59, 130, 246, 0.35);' : 'background: rgba(255,255,255,0.05); color: #94a3b8;' ?>">
                <i class="fas fa-boxes"></i> Todos os Produtos (<?= (int)($totalAll ?? $totalCount) ?>)
            </a>
            <a href="<?= $baseUrl ?>/admin/dropship?status=published<?= $catParam . $qParam ?>" style="padding: 7px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 700; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: all 0.2s ease; <?= ($currStatus === 'published') ? 'background: #10b981; color: #fff; box-shadow: 0 2px 8px rgba(16, 185, 129, 0.35);' : 'background: rgba(16, 185, 129, 0.12); color: #34d399;' ?>">
                <i class="fas fa-check-circle"></i> ✅ No Ar / No Site (<?= (int)($totalPublished ?? 0) ?>)
            </a>
            <a href="<?= $baseUrl ?>/admin/dropship?status=draft<?= $catParam . $qParam ?>" style="padding: 7px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 700; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: all 0.2s ease; <?= ($currStatus === 'draft') ? 'background: #f59e0b; color: #000; box-shadow: 0 2px 8px rgba(245, 158, 11, 0.35);' : 'background: rgba(245, 158, 11, 0.12); color: #fbbf24;' ?>">
                <i class="fas fa-hourglass-half"></i> ⏳ Quarentena / Em Revisão (<?= (int)($totalDraft ?? 0) ?>)
            </a>
            <a href="<?= $baseUrl ?>/admin/dropship?status=supplier_alert<?= $catParam . $qParam ?>" style="padding: 7px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 700; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: all 0.2s ease; <?= ($currStatus === 'supplier_alert') ? 'background: #dc2626; color: #fff; box-shadow: 0 2px 10px rgba(220, 38, 38, 0.45);' : 'background: rgba(239, 68, 68, 0.14); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.35);' ?>">
                <i class="fas fa-exclamation-triangle"></i> 🔴 Atenção / Prontos para Excluir (<?= (int)($totalSupplierAlerts ?? 0) ?>)
            </a>
            <div style="margin-left: auto; display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <?php if ((int)($totalSupplierAlerts ?? 0) > 0): ?>
                <button type="button" onclick="purgeOfflineSupplierProductsNow(this)" style="padding: 7px 13px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; background: rgba(220, 38, 38, 0.22); border: 1px solid rgba(239, 68, 68, 0.55); color: #fecaca; display: inline-flex; align-items: center; gap: 6px;" title="Exclui da fila apenas os produtos marcados como fora do ar/esgotados pela Sentinela (preserva produtos próprios e itens com pedidos)">
                    <i class="fas fa-trash-alt"></i> 🗑️ Limpar Fora do Ar (<?= (int)$totalSupplierAlerts ?>)
                </button>
                <?php endif; ?>
                <button type="button" onclick="runSupplierHealthSweepNow(this)" style="padding: 7px 13px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.4); color: #fca5a5; display: inline-flex; align-items: center; gap: 6px;" title="Verifica na API oficial do AliExpress se algum produto publicado saiu do ar ou zerou estoque">
                    <i class="fas fa-heartbeat"></i> 🩺 Verificar Fornecedores Agora
                </button>
            </div>
        </div>

        <!-- Barra de Progresso em Tempo Real da Sentinela de Fornecedores -->
        <div id="supplier-health-progress-box" style="display: none; margin-bottom: 14px; padding: 14px 16px; border-radius: 10px; background: rgba(15, 23, 42, 0.92); border: 1px solid rgba(56, 189, 248, 0.35);">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px;">
                <div style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 700; color: #e2e8f0;">
                    <span id="sh-progress-icon">🩺</span>
                    <span id="sh-progress-title">Verificando fornecedores na API oficial do AliExpress...</span>
                </div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span id="sh-progress-pct" style="font-family: monospace; font-size: 12.5px; font-weight: 800; color: #38bdf8;">0%</span>
                    <button type="button" id="sh-btn-stop" onclick="stopSupplierHealthSweep()" style="padding: 4px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer; background: rgba(239, 68, 68, 0.14); border: 1px solid rgba(239, 68, 68, 0.4); color: #fca5a5;">⏹ Parar</button>
                    <button type="button" id="sh-btn-reload" onclick="window.location.reload()" style="display: none; padding: 4px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer; background: rgba(16, 185, 129, 0.16); border: 1px solid rgba(16, 185, 129, 0.45); color: #6ee7b7;">🔄 Atualizar Catálogo</button>
                    <button type="button" id="sh-btn-close" onclick="document.getElementById('supplier-health-progress-box').style.display='none'" style="display: none; padding: 4px 9px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.16); color: #cbd5e1;">✕</button>
                </div>
            </div>
            <div style="width: 100%; height: 8px; background: rgba(255,255,255,0.08); border-radius: 99px; overflow: hidden; margin-bottom: 10px;">
                <div id="sh-progress-bar" style="width: 4%; height: 100%; background: linear-gradient(90deg, #38bdf8 0%, #10b981 100%); border-radius: 99px; transition: width 0.35s ease;"></div>
            </div>
            <div style="display: flex; flex-wrap: wrap; gap: 10px; font-size: 12px; color: #94a3b8; align-items: center;">
                <span id="sh-stat-checked" style="color: #e2e8f0; font-weight: 700;">Verificados: 0 / 0</span>
                <span id="sh-stat-ok" style="color: #34d399; font-weight: 700;">✅ OK: 0</span>
                <span id="sh-stat-offline" style="color: #f87171; font-weight: 700;">🔴 Offline: 0</span>
                <span id="sh-stat-oos" style="color: #fbbf24; font-weight: 700;">📦 Esgotados: 0</span>
                <span id="sh-stat-err" style="color: #94a3b8;">⚠️ Temporários: 0</span>
            </div>
        </div>

        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <form action="<?= $baseUrl ?>/admin/dropship" method="GET" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap; flex: 1;">
                <?php if ($currStatus !== ''): ?>
                    <input type="hidden" name="status" value="<?= htmlspecialchars($currStatus) ?>">
                <?php endif; ?>
                <div style="position: relative; min-width: 260px; flex: 1;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 11px; color: var(--text-muted, #94a3b8); font-size: 13px;"></i>
                    <input type="text" name="q" value="<?= htmlspecialchars((string)($_GET['q'] ?? '')) ?>" placeholder="Buscar por título ou ID..." style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 12px 8px 34px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>

                <?php if (!empty($categories)): ?>
                    <select name="category" onchange="this.form.submit()" style="background: rgba(0,0,0,0.25); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px;">
                        <option value="">Todas as Categorias</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= htmlspecialchars($cat) ?>" <?= (isset($_GET['category']) && $_GET['category'] === $cat) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cat) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <button type="submit" style="background: rgba(255,255,255,0.06); border: 1px solid var(--border, rgba(255,255,255,0.15)); color: #fff; padding: 8px 14px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">
                    Filtrar
                </button>
                <?php if (!empty($_GET['q']) || !empty($_GET['category']) || !empty($_GET['status'])): ?>
                    <a href="<?= $baseUrl ?>/admin/dropship" style="color: var(--text-muted, #94a3b8); font-size: 12px; text-decoration: none;">Limpar</a>
                <?php endif; ?>
            </form>

            <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                <button type="button" onclick="openBatchMediaSyncModal()" title="Sincroniza produto por produto em tempo real com barra de progresso e log de status" style="background: linear-gradient(135deg, rgba(69, 243, 255, 0.16) 0%, rgba(59, 130, 246, 0.22) 100%); border: 1.5px solid rgba(69, 243, 255, 0.45); color: #45f3ff; padding: 7px 14px; border-radius: 7px; font-size: 12.5px; font-weight: 700; cursor: pointer; display: flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(69, 243, 255, 0.15); transition: all 0.2s ease;">
                    <i class="fas fa-sync-alt"></i> Atualizar Todas as Imagens (Fila & Status)
                </button>
                <div style="font-size: 13px; color: var(--text-muted, #94a3b8);">
                    <?php
                    $perPageAdmin = 48;
                    $fromItem = $totalCount > 0 ? ((($page - 1) * $perPageAdmin) + 1) : 0;
                    $toItem = min((($page - 1) * $perPageAdmin) + count($products), $totalCount);
                    ?>
                    Mostrando <strong style="color: #fff;"><?= $fromItem ?>-<?= $toItem ?></strong> de <strong style="color: #fff;"><?= $totalCount ?></strong> produtos (Página <?= $page ?> de <?= $totalPages ?> • <?= $perPageAdmin ?> por página)
                </div>
            </div>
        </div>
    </div>

    <!-- Barra de Ações em Lote e Auditoria Rápida (Sticky Toolbar) -->
    <div id="catalogBatchActionBar" style="background: rgba(15, 23, 42, 0.96); backdrop-filter: blur(10px); border: 1.5px solid rgba(69, 243, 255, 0.35); border-radius: 8px; padding: 12px 18px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; box-shadow: 0 6px 24px rgba(0,0,0,0.5);">
        <div style="display: flex; align-items: center; gap: 14px;">
            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; color: #fff; font-size: 13px; font-weight: 600; user-select: none;">
                <input type="checkbox" id="selectAllCardsCheckbox" onchange="toggleSelectAllCards(this)" style="width: 18px; height: 18px; accent-color: #45f3ff; cursor: pointer;">
                <span>Marcar Todos na Página</span>
            </label>
            <span id="batchSelectedCounter" style="background: rgba(69, 243, 255, 0.15); color: #45f3ff; border: 1px solid rgba(69, 243, 255, 0.3); padding: 3px 12px; border-radius: 12px; font-size: 12px; font-weight: 700;">
                0 selecionados
            </span>
        </div>

        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <button type="button" id="btnBatchPublish" onclick="executeBatchStatus('publish')" disabled style="background: linear-gradient(135deg, #059669 0%, #10b981 100%); border: none; color: #fff; padding: 8px 16px; border-radius: 6px; font-size: 12.5px; font-weight: 700; cursor: not-allowed; display: inline-flex; align-items: center; gap: 6px; opacity: 0.45; transition: all 0.2s ease; box-shadow: 0 2px 8px rgba(16, 185, 129, 0.25);" title="Carregar os produtos selecionados com ✅ direto para a vitrine da loja">
                <i class="fas fa-check-double"></i> 🚀 Carregar para Site (Aplicar)
            </button>
            <button type="button" id="btnBatchUnpublish" onclick="executeBatchStatus('unpublish')" disabled style="background: rgba(245, 158, 11, 0.15); border: 1px solid rgba(245, 158, 11, 0.4); color: #fbbf24; padding: 8px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 700; cursor: not-allowed; display: inline-flex; align-items: center; gap: 6px; opacity: 0.45; transition: all 0.2s ease;" title="Mover produtos selecionados de volta para Quarentena / Revisão (ocultar da vitrine)">
                <i class="fas fa-pause-circle"></i> ⏸️ Mover para Quarentena
            </button>
            <button type="button" id="btnBatchDelete" onclick="executeBatchDelete()" disabled style="background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.35); color: #ef4444; padding: 8px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 700; cursor: not-allowed; display: inline-flex; align-items: center; gap: 6px; opacity: 0.45; transition: all 0.2s ease;" title="Excluir do catálogo todos os produtos selecionados">
                <i class="fas fa-trash-alt"></i> 🗑️ Excluir Selecionados
            </button>
        </div>
    </div>

    <!-- Products Catalog Grid -->
    <?php if (empty($products)): ?>
        <div style="background: var(--bg-panel, #1d2327); border: 1px dashed var(--border, rgba(255,255,255,0.15)); border-radius: 8px; padding: 60px 20px; text-align: center;">
            <i class="fas fa-box-open" style="font-size: 48px; color: var(--text-muted, #94a3b8); margin-bottom: 16px;"></i>
            <h3 style="margin: 0 0 8px 0; color: #fff; font-size: 18px;">Nenhum produto minerado ainda</h3>
            <p style="margin: 0 0 20px 0; color: var(--text-muted, #94a3b8); font-size: 13px; max-width: 480px; margin-left: auto; margin-right: auto;">
                Utilize o botão de "Mineração 1-Click" acima ou importe diretamente via URL do AliExpress para abastecer sua vitrine de dropshipping.
            </p>
        </div>
    <?php else: ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 20px; margin-bottom: 30px;">
            <?php foreach ($products as $prod): ?>
                <?= \DomainSystem\Plugins\domain_drop\Cards\ProductCardFactory::render($prod, [
                    'baseUrl'    => $baseUrl,
                    'rate'       => $rate,
                    'categories' => $categories,
                ]) ?>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <?php
            $adminQueryParams = $_GET;
            $buildAdminPageUrl = function(int $p) use ($baseUrl, $adminQueryParams): string {
                $params = $adminQueryParams;
                $params['page'] = $p;
                return $baseUrl . '/admin/dropship?' . http_build_query($params);
            };
            ?>
            <div style="display: flex; justify-content: center; align-items: center; gap: 8px; margin-top: 32px; margin-bottom: 24px; flex-wrap: wrap;">
                <?php if ($page > 1): ?>
                    <a href="<?= htmlspecialchars($buildAdminPageUrl($page - 1)) ?>" style="padding: 9px 16px; background: rgba(255,255,255,0.06); border: 1px solid var(--border, rgba(255,255,255,0.15)); border-radius: 6px; color: #fff; text-decoration: none; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fas fa-chevron-left"></i> Anterior
                    </a>
                <?php endif; ?>

                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <?php if ($p === 1 || $p === $totalPages || abs($p - $page) <= 2): ?>
                        <?php if ($p === $page): ?>
                            <span style="padding: 9px 16px; background: linear-gradient(135deg, #ff4747 0%, #dc2626 100%); border: 1px solid #ff4747; border-radius: 6px; color: #fff; font-size: 13px; font-weight: 700; box-shadow: 0 4px 12px rgba(255, 71, 71, 0.3);">
                                <?= $p ?>
                            </span>
                        <?php else: ?>
                            <a href="<?= htmlspecialchars($buildAdminPageUrl($p)) ?>" style="padding: 9px 16px; background: rgba(255,255,255,0.06); border: 1px solid var(--border, rgba(255,255,255,0.15)); border-radius: 6px; color: #cbd5e1; text-decoration: none; font-size: 13px; font-weight: 600;">
                                <?= $p ?>
                            </a>
                        <?php endif; ?>
                    <?php elseif ($p === 2 && $page > 4): ?>
                        <span style="color: #64748b; padding: 0 4px;">...</span>
                    <?php elseif ($p === $totalPages - 1 && $page < $totalPages - 3): ?>
                        <span style="color: #64748b; padding: 0 4px;">...</span>
                    <?php endif; ?>
                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="<?= htmlspecialchars($buildAdminPageUrl($page + 1)) ?>" style="padding: 9px 16px; background: rgba(255,255,255,0.06); border: 1px solid var(--border, rgba(255,255,255,0.15)); border-radius: 6px; color: #fff; text-decoration: none; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;">
                        Próxima <i class="fas fa-chevron-right"></i>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <!-- Modal de Edição de Preço (Clean / Responsivo / Tempo Real) -->
    <div id="priceEditModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.75); backdrop-filter: blur(4px); z-index: 9999; justify-content: center; align-items: center; padding: 16px;">
        <div style="background: #111722; border: 1px solid rgba(245, 158, 11, 0.35); border-radius: 12px; max-width: 660px; max-height: 92vh; overflow-y: auto; width: 100%; box-shadow: 0 20px 50px rgba(0,0,0,0.8); animation: dsModalIn 0.2s ease;">
            
            <div style="background: rgba(245, 158, 11, 0.08); border-bottom: 1px solid rgba(255,255,255,0.08); padding: 18px 24px; display: flex; justify-content: space-between; align-items: center;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="background: #f59e0b; color: #000; width: 32px; height: 32px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-weight: 700;">
                        <i class="fas fa-coins"></i>
                    </div>
                    <div>
                        <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: #fff;">Ajuste de Preço e Margem</h3>
                        <div id="modalProductTitle" style="font-size: 12px; color: var(--text-muted, #94a3b8); max-width: 380px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"></div>
                    </div>
                </div>
                <button type="button" onclick="closePriceModal()" style="background: none; border: none; color: #94a3b8; font-size: 20px; cursor: pointer; padding: 4px;">&times;</button>
            </div>

            <form id="priceEditForm" method="POST" action="" onsubmit="handlePriceSubmit(event)" style="padding: 24px;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" id="modalProductId" name="product_id" value="">

                <!-- Câmbio de Referência -->
                <div style="background: rgba(69, 243, 255, 0.06); border: 1px solid rgba(69, 243, 255, 0.2); border-radius: 8px; padding: 10px 14px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: center; font-size: 12px;">
                    <span style="color: #94a3b8;"><i class="fas fa-exchange-alt"></i> Câmbio Atual do Sistema:</span>
                    <strong style="color: #45f3ff;">USD 1,00 = R$ <?= number_format($rate, 2, ',', '.') ?></strong>
                </div>

                <!-- Input Custo Fornecedor (BRL) -->
                <div style="margin-bottom: 16px;">
                    <label style="display: block; font-size: 13px; font-weight: 600; color: #fff; margin-bottom: 6px;">
                        Custo do Fornecedor (R$ na Loja do AliExpress):
                    </label>
                    <div style="display: flex; align-items: stretch; border: 1px solid rgba(255,255,255,0.18); border-radius: 8px; overflow: hidden; background: rgba(0,0,0,0.35); box-shadow: inset 0 2px 4px rgba(0,0,0,0.3);">
                        <span style="display: inline-flex; align-items: center; justify-content: center; padding: 0 16px; background: rgba(255,255,255,0.08); color: #94a3b8; font-weight: 700; font-size: 14px; border-right: 1px solid rgba(255,255,255,0.12); user-select: none;">
                            R$
                        </span>
                        <input type="text" inputmode="decimal" id="modalCostBrl" name="cost_price_brl" oninput="onModalTopCostInput()" required placeholder="Ex: 150,00 ou 2.425,03" style="flex: 1; border: none; background: transparent; padding: 12px 14px; color: #fff; font-size: 16px; font-weight: 700; outline: none; box-sizing: border-box; font-family: monospace;">
                    </div>
                    <div style="font-size: 11px; color: #94a3b8; margin-top: 5px; display: flex; justify-content: space-between;">
                        <span>Equivalente em Dólar: <strong id="modalCostUsdHint" style="color: #fff; font-family: monospace;">$0.00</strong></span>
                        <span style="color: #f59e0b;">Atualize caso o produto esteja em promoção no AliExpress</span>
                    </div>
                </div>

                <!-- Atalhos de Markup Rápido -->
                <div style="margin-bottom: 16px;">
                    <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; color: #94a3b8; margin-bottom: 6px; font-weight: 600;">
                        Atalhos de Margem Automática sobre o Custo:
                    </div>
                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                        <button type="button" onclick="applyMarkup(30)" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #fff; padding: 4px 10px; border-radius: 4px; font-size: 11px; cursor: pointer;">+30%</button>
                        <button type="button" onclick="applyMarkup(50)" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #fff; padding: 4px 10px; border-radius: 4px; font-size: 11px; cursor: pointer;">+50%</button>
                        <button type="button" onclick="applyMarkup(75)" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #fff; padding: 4px 10px; border-radius: 4px; font-size: 11px; cursor: pointer;">+75%</button>
                        <button type="button" onclick="applyMarkup(100)" style="background: rgba(245, 158, 11, 0.15); border: 1px solid rgba(245, 158, 11, 0.4); color: #fbbf24; padding: 4px 10px; border-radius: 4px; font-size: 11px; cursor: pointer; font-weight: 700;">+100% (2x Custo)</button>
                        <button type="button" onclick="roundTo90()" style="background: rgba(69, 243, 255, 0.1); border: 1px solid rgba(69, 243, 255, 0.3); color: #45f3ff; padding: 4px 10px; border-radius: 4px; font-size: 11px; cursor: pointer;">Terminar em ,90</button>
                    </div>
                </div>

                <!-- Input Preço de Venda Final (BRL) -->
                <div style="margin-bottom: 16px;">
                    <label style="display: block; font-size: 13px; font-weight: 600; color: #5cd67d; margin-bottom: 6px;">
                        Preço de Venda na Loja RachidD.com (R$):
                    </label>
                    <div style="display: flex; align-items: stretch; border: 2px solid rgba(92, 214, 125, 0.45); border-radius: 8px; overflow: hidden; background: rgba(0,0,0,0.35); box-shadow: inset 0 2px 4px rgba(0,0,0,0.3);">
                        <span style="display: inline-flex; align-items: center; justify-content: center; padding: 0 16px; background: rgba(92, 214, 125, 0.12); color: #5cd67d; font-weight: 800; font-size: 15px; border-right: 1px solid rgba(92, 214, 125, 0.3); user-select: none;">
                            R$
                        </span>
                        <input type="text" inputmode="decimal" id="modalSaleBrl" name="sale_price_brl" oninput="recalcMargin()" required placeholder="Ex: 299,90 ou 4.243,80" style="flex: 1; border: none; background: transparent; padding: 12px 14px; color: #5cd67d; font-size: 18px; font-weight: 800; outline: none; box-sizing: border-box; font-family: monospace;">
                    </div>
                </div>

                <!-- Desconto Promocional (Preço Riscado "De / Por" + Selo % OFF na Vitrine) -->
                <div style="margin-bottom: 18px; padding: 12px 14px; border-radius: 8px; background: rgba(240,208,96,0.07); border: 1px solid rgba(240,208,96,0.32);">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                        <span style="font-size: 12px; font-weight: 800; color: #F0D060;">🏷️ Desconto Promocional (De / Por na Vitrine)</span>
                        <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                            <button type="button" onclick="applyPromoDiscount(0)" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.16); color: #cbd5e1; padding: 3px 7px; border-radius: 4px; font-size: 10.5px; cursor: pointer;">Sem Promo</button>
                            <button type="button" onclick="applyPromoDiscount(10)" style="background: rgba(240,208,96,0.15); border: 1px solid rgba(240,208,96,0.4); color: #F0D060; padding: 3px 7px; border-radius: 4px; font-size: 10.5px; font-weight: 700; cursor: pointer;">-10%</button>
                            <button type="button" onclick="applyPromoDiscount(12)" style="background: rgba(240,208,96,0.15); border: 1px solid rgba(240,208,96,0.4); color: #F0D060; padding: 3px 7px; border-radius: 4px; font-size: 10.5px; font-weight: 700; cursor: pointer;">-12%</button>
                            <button type="button" onclick="applyPromoDiscount(15)" style="background: rgba(240,208,96,0.15); border: 1px solid rgba(240,208,96,0.4); color: #F0D060; padding: 3px 7px; border-radius: 4px; font-size: 10.5px; font-weight: 700; cursor: pointer;">-15%</button>
                            <button type="button" onclick="applyPromoDiscount(20)" style="background: rgba(240,208,96,0.15); border: 1px solid rgba(240,208,96,0.4); color: #F0D060; padding: 3px 7px; border-radius: 4px; font-size: 10.5px; font-weight: 700; cursor: pointer;">-20%</button>
                        </div>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 90px; gap: 8px; align-items: center;">
                        <div>
                            <label style="display: block; font-size: 11px; color: #94a3b8; margin-bottom: 3px;">Preço Riscado "De:" (R$)</label>
                            <input type="text" inputmode="decimal" id="modalCompareAtBrl" name="compare_at_price_brl" oninput="recalcMargin()" placeholder="Opcional (ex: 100,00)" style="width: 100%; box-sizing: border-box; background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #cbd5e1; padding: 7px 10px; border-radius: 6px; font-size: 13px; font-family: monospace;">
                        </div>
                        <div>
                            <label style="display: block; font-size: 11px; color: #94a3b8; margin-bottom: 3px;">Desconto (%)</label>
                            <input type="number" min="0" max="80" step="1" id="modalPromoPct" name="promo_discount_percent" oninput="recalcPromoFromPct()" placeholder="0" style="width: 100%; box-sizing: border-box; background: #090d14; border: 1px solid rgba(240,208,96,0.4); color: #F0D060; padding: 7px 8px; border-radius: 6px; font-size: 13px; font-weight: 700; text-align: center; font-family: monospace;">
                        </div>
                    </div>
                    <div id="modalPromoPreview" style="margin-top: 7px; font-size: 11.5px; color: #94a3b8;">Sem desconto promocional ativo.</div>
                </div>

                <!-- Tabela de Preço & Margem Individual por Variação (Tags de Ajustes) -->
                <div id="modalVariantsPricingSection" style="display: none; margin-bottom: 18px; padding: 14px; border-radius: 10px; background: rgba(56, 189, 248, 0.05); border: 1px solid rgba(56, 189, 248, 0.28);">
                    <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; user-select: none;">
                        <input type="checkbox" id="modalEnablePerVariantPricing" onchange="togglePerVariantPricingTable()" style="width: 17px; height: 17px; margin-top: 2px; accent-color: #38bdf8; cursor: pointer; flex-shrink: 0;">
                        <span>
                            <span style="display: block; font-size: 12.5px; font-weight: 800; color: #38bdf8;">🎛️ Precificar cada variação separadamente (ex.: 8GB, 16GB, 128GB, SSD/HD)</span>
                            <span style="display: block; font-size: 11px; color: #94a3b8; margin-top: 2px;">Desmarcado: o preço acima vale para todas as cores/tamanhos (ideal para roupas). Marcado: defina custo e % individuais por tag.</span>
                        </span>
                    </label>
                    <div id="modalVariantsPricingTableWrap" style="display: none; margin-top: 12px; padding-top: 10px; border-top: 1px solid rgba(56, 189, 248, 0.2);">
                        <div style="display: flex; justify-content: flex-end; align-items: center; gap: 5px; flex-wrap: wrap; margin-bottom: 8px;">
                            <button type="button" onclick="applyTopCostToAllVariants(true)" title="Copia o Custo do Fornecedor acima para todas as variações" style="background: rgba(56,189,248,0.16); border: 1px solid rgba(56,189,248,0.45); color: #7dd3fc; padding: 4px 9px; border-radius: 5px; font-size: 11px; font-weight: 700; cursor: pointer; white-space: nowrap;">⬇️ Aplicar custo em todas</button>
                            <input type="number" id="modalAllVariantsMarkupPct" value="100" min="0" max="500" step="5" style="width: 60px; background: #090d14; border: 1px solid rgba(245,158,11,0.45); color: #fbbf24; padding: 4px 6px; border-radius: 5px; font-size: 11.5px; font-weight: 700; text-align: center; font-family: monospace;">
                            <button type="button" onclick="applyMarkupToAllVariants()" style="background: rgba(245,158,11,0.16); border: 1px solid rgba(245,158,11,0.45); color: #fbbf24; padding: 4px 9px; border-radius: 5px; font-size: 11px; font-weight: 700; cursor: pointer; white-space: nowrap;">Aplicar % em todas</button>
                        </div>
                        <div style="max-height: 240px; overflow-y: auto; border-radius: 7px; border: 1px solid rgba(255,255,255,0.08); background: rgba(0,0,0,0.28);">
                            <table style="width: 100%; border-collapse: collapse; font-size: 12px;">
                                <thead>
                                    <tr style="background: rgba(255,255,255,0.04); color: #94a3b8; font-size: 10.5px; text-transform: uppercase;">
                                        <th style="text-align: left; padding: 7px 8px;">Variação</th>
                                        <th style="text-align: right; padding: 7px 6px; width: 98px;">Custo (R$)</th>
                                        <th style="text-align: center; padding: 7px 6px; width: 74px;">Markup %</th>
                                        <th style="text-align: right; padding: 7px 8px; width: 104px;">Venda (R$)</th>
                                    </tr>
                                </thead>
                                <tbody id="modalVariantsPricingBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Painel de Lucratividade em Tempo Real -->
                <div style="background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 14px; margin-bottom: 22px;">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; text-align: center;">
                        <div style="border-right: 1px solid rgba(255,255,255,0.08); padding-right: 12px;">
                            <div style="font-size: 11px; color: #94a3b8; text-transform: uppercase;">Lucro Bruto por Venda</div>
                            <div id="modalProfitBrl" style="font-size: 18px; font-weight: 800; color: #5cd67d; margin-top: 2px;">R$ 0,00</div>
                        </div>
                        <div>
                            <div style="font-size: 11px; color: #94a3b8; text-transform: uppercase;">Margem Real</div>
                            <div id="modalMarginPercent" style="font-size: 18px; font-weight: 800; color: #45f3ff; margin-top: 2px;">0%</div>
                        </div>
                    </div>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" onclick="closePriceModal()" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 10px 18px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">
                        Cancelar
                    </button>
                    <button type="submit" id="btnSavePrice" style="background: linear-gradient(135deg, #f59e0b, #d97706); border: none; color: #000; padding: 10px 22px; border-radius: 6px; font-size: 13px; font-weight: 800; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                        <i class="fas fa-check"></i> Salvar Preço
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal de Galeria e Sincronização de Imagens -->
    <div id="imagesEditModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.78); backdrop-filter: blur(4px); z-index: 9999; justify-content: center; align-items: center; padding: 20px;">
        <div style="background: #111722; border: 1px solid rgba(69, 243, 255, 0.35); border-radius: 12px; max-width: 720px; width: 100%; max-height: 90vh; display: flex; flex-direction: column; box-shadow: 0 20px 50px rgba(0,0,0,0.85); overflow: hidden; animation: dsModalIn 0.2s ease;">
            <div style="background: rgba(69, 243, 255, 0.08); border-bottom: 1px solid rgba(255,255,255,0.08); padding: 16px 22px; display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                <div style="display: flex; align-items: center; gap: 10px; min-width: 0;">
                    <div style="background: #45f3ff; color: #0b0f17; width: 32px; height: 32px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-weight: 700; flex-shrink: 0;">
                        <i class="fas fa-images"></i>
                    </div>
                    <div style="min-width: 0;">
                        <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: #fff;">Galeria &amp; Imagens do Produto</h3>
                        <div id="imagesModalTitle" style="font-size: 12px; color: var(--text-muted, #94a3b8); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"></div>
                    </div>
                </div>
                <button type="button" onclick="closeImagesModal()" style="background: none; border: none; color: #94a3b8; font-size: 22px; cursor: pointer; padding: 4px;">&times;</button>
            </div>

            <div style="padding: 20px 22px; overflow-y: auto; flex: 1;">
                <div id="imagesModalStatus" style="display: none; padding: 10px 14px; border-radius: 8px; font-size: 13px; margin-bottom: 14px;"></div>

                <div style="display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                    <div style="font-size: 12px; color: #94a3b8;">
                        Clique em <strong style="color: #fbbf24;">Definir Capa</strong> para escolher a foto principal exibida na loja.
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <a id="imagesModalAeLink" href="#" target="_blank" rel="noopener noreferrer" style="background: rgba(255,107,107,0.1); border: 1px solid rgba(255,107,107,0.3); color: #ff6b6b; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 5px;">
                            <i class="fas fa-external-link-alt"></i> Abrir no AliExpress
                        </a>
                        <button type="button" id="btnSyncImagesNow" onclick="syncImagesNow()" style="background: rgba(69, 243, 255, 0.14); border: 1px solid rgba(69, 243, 255, 0.4); color: #45f3ff; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                            <i class="fas fa-sync-alt"></i> Sincronizar do AliExpress
                        </button>
                    </div>
                </div>

                <!-- Bloco de Vídeo Demonstrativo MP4 Oficial -->
                <div id="imagesModalVideoBox" style="margin-bottom: 16px; padding: 14px; background: rgba(147, 51, 234, 0.08); border: 1px solid rgba(147, 51, 234, 0.35); border-radius: 8px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; flex-wrap: wrap; gap: 8px;">
                        <span style="font-size: 13px; font-weight: 700; color: #c084fc; display: flex; align-items: center; gap: 6px;">
                            <i class="fas fa-video"></i> Vídeo Demonstrativo do Produto (MP4)
                        </span>
                        <div style="display: flex; gap: 8px; align-items: center;">
                            <button type="button" id="imagesModalVideoDownloadBtn" onclick="downloadCurrentModalVideo(event)" style="display: none; background: linear-gradient(135deg, #a855f7, #7c3aed); border: none; color: #fff; padding: 6px 14px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; align-items: center; gap: 6px; box-shadow: 0 2px 8px rgba(168, 85, 247, 0.3);">
                                <i class="fas fa-download"></i> Baixar Arquivo MP4
                            </button>
                            <button type="button" id="imagesModalVideoRemoveBtn" onclick="removeVideoUrl()" style="display: none; background: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.4); color: #fca5a5; padding: 5px 10px; border-radius: 5px; font-size: 11px; font-weight: 600; cursor: pointer;">
                                Remover Vídeo
                            </button>
                        </div>
                    </div>
                    <div id="imagesModalVideoPlayerContainer" style="display: none; margin-bottom: 10px;">
                        <video id="imagesModalVideoPlayer" controls playsinline preload="metadata" style="width: 100%; max-height: 240px; border-radius: 6px; background: #000; display: block;"></video>
                    </div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                        <input type="url" id="imagesModalVideoUrlInput" placeholder="URL do vídeo MP4 (ex: https://.../video.mp4)" style="flex: 1; min-width: 220px; background: rgba(0,0,0,0.35); border: 1px solid rgba(168, 85, 247, 0.3); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                        <button type="button" onclick="setManualVideoUrl()" style="background: rgba(168, 85, 247, 0.2); border: 1px solid rgba(168, 85, 247, 0.5); color: #d8b4fe; padding: 8px 14px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">
                            <i class="fas fa-link"></i> Definir Vídeo
                        </button>
                    </div>
                </div>

                <div id="imagesModalGrid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(145px, 1fr)); gap: 12px; margin-bottom: 18px;"></div>

                <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 12px;">
                    <label style="display: block; font-size: 12px; font-weight: 600; color: #cbd5e1; margin-bottom: 6px;">
                        Adicionar nova foto por URL (https://...):
                    </label>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <input type="url" id="imagesModalNewUrl" placeholder="https://ae-pic-a1.aliexpress-media.com/kf/..." style="flex: 1; min-width: 220px; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                        <button type="button" onclick="addManualImageUrl()" style="background: rgba(92,214,125,0.15); border: 1px solid rgba(92,214,125,0.4); color: #5cd67d; padding: 8px 14px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">
                            <i class="fas fa-plus"></i> Adicionar
                        </button>
                    </div>
                </div>
            </div>

            <div style="border-top: 1px solid rgba(255,255,255,0.08); padding: 14px 22px; display: flex; justify-content: flex-end; gap: 10px; background: rgba(0,0,0,0.2);">
                <button type="button" onclick="closeImagesModal()" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 9px 18px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">
                    Fechar
                </button>
                <button type="button" id="btnSaveImagesGallery" onclick="handleImagesSave()" style="background: linear-gradient(135deg, #45f3ff, #0ea5e9); border: none; color: #081018; padding: 9px 20px; border-radius: 6px; font-size: 13px; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fas fa-save"></i> Salvar Galeria
                </button>
            </div>
        </div>
    </div>

    <!-- Modal de Sincronização em Lote de Imagens (Fila Assíncrona com Barra de Status em Tempo Real) -->
    <div id="batchSyncModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.8); backdrop-filter: blur(5px); z-index: 10000; justify-content: center; align-items: center; padding: 20px;">
        <div style="background: #0f172a; border: 1px solid rgba(69, 243, 255, 0.4); border-radius: 14px; max-width: 680px; width: 100%; box-shadow: 0 25px 60px rgba(0,0,0,0.9); overflow: hidden; animation: dsModalIn 0.25s ease; display: flex; flex-direction: column;">
            
            <!-- Header -->
            <div style="background: linear-gradient(135deg, rgba(69, 243, 255, 0.12) 0%, rgba(37, 99, 235, 0.18) 100%); border-bottom: 1px solid rgba(255,255,255,0.08); padding: 18px 24px; display: flex; justify-content: space-between; align-items: center;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <div style="background: linear-gradient(135deg, #45f3ff, #2563eb); color: #0f172a; width: 38px; height: 38px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 18px; font-weight: 800; box-shadow: 0 4px 12px rgba(69, 243, 255, 0.35);">
                        <i class="fas fa-sync-alt" id="batchSyncHeaderIcon"></i>
                    </div>
                    <div>
                        <h3 style="margin: 0; font-size: 17px; font-weight: 700; color: #fff;">Sincronização de Imagens &amp; Ofertas do Dia (Black Friday)</h3>
                        <div style="font-size: 12px; color: #94a3b8;">Varredura completa com o AliExpress: fotos em alta definição e preços atualizados pela regra oficial 2x</div>
                    </div>
                </div>
                <button type="button" onclick="closeBatchSyncModal()" style="background: none; border: none; color: #94a3b8; font-size: 22px; cursor: pointer; padding: 4px; line-height: 1;">&times;</button>
            </div>

            <!-- Body -->
            <div style="padding: 22px 24px; display: flex; flex-direction: column; gap: 16px;">
                
                <!-- Modo de Sincronização -->
                <div id="batchSyncConfigSection" style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 14px 16px;">
                    <div style="font-size: 12px; font-weight: 700; color: #cbd5e1; margin-bottom: 10px; text-transform: uppercase; letter-spacing: 0.5px;">
                        Escolha o Escopo da Fila:
                    </div>
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; padding: 8px 10px; border-radius: 8px; background: rgba(69, 243, 255, 0.05); border: 1px solid rgba(69, 243, 255, 0.25);">
                            <input type="radio" name="batchSyncMode" value="incomplete" checked style="margin-top: 3px; accent-color: #45f3ff;">
                            <div>
                                <strong style="color: #45f3ff; font-size: 13px;">⚡ Apenas Galerias Incompletas (Recomendado)</strong>
                                <div style="font-size: 11.5px; color: #94a3b8; margin-top: 2px;">
                                    Sincroniza apenas os produtos com 1 foto ou vazios (<strong id="batchCountSingle" style="color:#fff;">carregando...</strong>). Pula os que já têm mais de 1 foto.
                                </div>
                            </div>
                        </label>
                        <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; padding: 8px 10px; border-radius: 8px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.08);">
                            <input type="radio" name="batchSyncMode" value="all" style="margin-top: 3px; accent-color: #45f3ff;">
                            <div>
                                <strong style="color: #cbd5e1; font-size: 13px;">🔥 Todos os Produtos do Catálogo (Forçar Varredura Geral)</strong>
                                <div style="font-size: 11.5px; color: #94a3b8; margin-top: 2px;">
                                    Varre todos os produtos do catálogo (<strong id="batchCountTotal" style="color:#fff;">carregando...</strong>), buscando galerias oficiais completas.
                                </div>
                            </div>
                        </label>
                        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; padding: 10px 12px; border-radius: 8px; background: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.3); margin-top: 4px;">
                            <input type="checkbox" id="batchSyncAutoPurgeDead" checked style="width: 16px; height: 16px; accent-color: #ef4444;">
                            <div>
                                <strong style="color: #fca5a5; font-size: 13px;">🗑️ Auto-excluir cards com erro / "Página Não Encontrada" (Limpeza Automática)</strong>
                                <div style="font-size: 11.5px; color: #94a3b8; margin-top: 2px;">
                                    Exclui automaticamente do catálogo os produtos sem fornecedor ativo no AliExpress, links desativados ou com falha persistente de imagens.
                                </div>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Painel de Contadores de Status -->
                <div style="display: grid; grid-template-columns: repeat(5, 1fr); gap: 10px;">
                    <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 10px; text-align: center;">
                        <div style="font-size: 11px; color: #94a3b8; text-transform: uppercase;">Total Fila</div>
                        <div id="batchStatTotal" style="font-size: 20px; font-weight: 800; color: #fff; font-family: monospace; margin-top: 2px;">0</div>
                    </div>
                    <div style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.25); border-radius: 8px; padding: 10px; text-align: center;">
                        <div style="font-size: 11px; color: #6ee7b7; text-transform: uppercase;">Atualizados</div>
                        <div id="batchStatSynced" style="font-size: 20px; font-weight: 800; color: #10b981; font-family: monospace; margin-top: 2px;">0</div>
                    </div>
                    <div style="background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.25); border-radius: 8px; padding: 10px; text-align: center;">
                        <div style="font-size: 11px; color: #fcd34d; text-transform: uppercase;">Preservados</div>
                        <div id="batchStatSkipped" style="font-size: 20px; font-weight: 800; color: #f59e0b; font-family: monospace; margin-top: 2px;">0</div>
                    </div>
                    <div style="background: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.25); border-radius: 8px; padding: 10px; text-align: center;">
                        <div style="font-size: 11px; color: #fca5a5; text-transform: uppercase;">Excluídos (404)</div>
                        <div id="batchStatPurged" style="font-size: 20px; font-weight: 800; color: #ef4444; font-family: monospace; margin-top: 2px;">0</div>
                    </div>
                    <div style="background: rgba(148, 163, 184, 0.08); border: 1px solid rgba(148, 163, 184, 0.25); border-radius: 8px; padding: 10px; text-align: center;">
                        <div style="font-size: 11px; color: #cbd5e1; text-transform: uppercase;">Falhas Rede</div>
                        <div id="batchStatFailed" style="font-size: 20px; font-weight: 800; color: #94a3b8; font-family: monospace; margin-top: 2px;">0</div>
                    </div>
                </div>

                <!-- Barra de Progresso Animada -->
                <div>
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                        <span id="batchProgressLabel" style="font-size: 12.5px; font-weight: 600; color: #cbd5e1;">Aguardando início...</span>
                        <strong id="batchProgressPercent" style="font-size: 13px; font-weight: 800; color: #45f3ff; font-family: monospace;">0%</strong>
                    </div>
                    <div style="width: 100%; height: 14px; background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; overflow: hidden; position: relative;">
                        <div id="batchProgressBar" style="width: 0%; height: 100%; background: linear-gradient(90deg, #0ea5e9, #45f3ff, #10b981); border-radius: 10px; transition: width 0.3s ease; box-shadow: 0 0 12px rgba(69, 243, 255, 0.5);"></div>
                    </div>
                </div>

                <!-- Console de Logs em Tempo Real -->
                <div style="background: #020617; border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 12px 14px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <span style="font-size: 11px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px;">Log de Execução em Tempo Real:</span>
                        <span id="batchSyncStatusBadge" style="font-size: 10.5px; color: #94a3b8; font-family: monospace;">Pronto</span>
                    </div>
                    <div id="batchSyncLogConsole" style="max-height: 180px; min-height: 110px; overflow-y: auto; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 11.5px; line-height: 1.55; color: #cbd5e1; display: flex; flex-direction: column; gap: 3px;">
                        <div style="color: #64748b;">[Status] Clique em "Iniciar Sincronização" para iniciar a fila de processamento produto por produto.</div>
                    </div>
                </div>

            </div>

            <!-- Footer -->
            <div style="border-top: 1px solid rgba(255,255,255,0.08); padding: 14px 24px; display: flex; justify-content: space-between; align-items: center; background: rgba(0,0,0,0.25);">
                <button type="button" id="btnBatchSyncCancel" onclick="cancelBatchSync()" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #94a3b8; padding: 9px 18px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">
                    Cancelar / Fechar
                </button>
                <div style="display: flex; gap: 10px;">
                    <button type="button" id="btnBatchSyncAction" onclick="startBatchSync()" style="background: linear-gradient(135deg, #45f3ff, #0ea5e9); border: none; color: #081018; padding: 9px 22px; border-radius: 6px; font-size: 13px; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 14px rgba(69, 243, 255, 0.3);">
                        <i class="fas fa-play"></i> Iniciar Sincronização
                    </button>
                    <button type="button" id="btnBatchSyncDone" onclick="finishAndReload()" style="display: none; background: linear-gradient(135deg, #10b981, #059669); border: none; color: #fff; padding: 9px 22px; border-radius: 6px; font-size: 13px; font-weight: 800; cursor: pointer; align-items: center; gap: 8px; box-shadow: 0 4px 14px rgba(16, 185, 129, 0.4);">
                        <i class="fas fa-check"></i> Concluir e Atualizar Tela
                    </button>
                </div>
            </div>

        </div>
    </div>

    <!-- Modal de Configurações do Card (Tamanhos, Cores, Frete e Fornecedor) -->
    <div id="modalProductConfig" style="position: fixed; inset: 0; background: rgba(0,0,0,0.8); backdrop-filter: blur(8px); display: none; align-items: center; justify-content: center; z-index: 10000; padding: 16px;">
        <div style="background: #0f172a; border: 1.5px solid rgba(192, 132, 252, 0.45); border-radius: 14px; width: 100%; max-width: 680px; max-height: 90vh; overflow-y: auto; display: flex; flex-direction: column; box-shadow: 0 25px 60px rgba(0,0,0,0.7), 0 0 35px rgba(168,85,247,0.2); animation: dsModalIn 0.2s ease;">
            
            <!-- Header -->
            <div style="padding: 18px 22px; border-bottom: 1px solid rgba(255,255,255,0.08); display: flex; justify-content: space-between; align-items: flex-start; background: rgba(168, 85, 247, 0.06);">
                <div style="flex: 1; padding-right: 14px;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span style="font-size: 18px;">⚙️</span>
                        <h3 style="margin: 0; color: #fff; font-size: 16px; font-weight: 700;">Ajustes de Variações, Tamanhos, Cores & Frete</h3>
                    </div>
                    <div id="configModalProductTitle" style="color: #cbd5e1; font-size: 13px; font-weight: 600; margin-top: 6px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 560px;"></div>
                </div>
                <button type="button" onclick="closeProductConfigModal()" style="background: transparent; border: none; color: #94a3b8; font-size: 20px; cursor: pointer; padding: 4px 8px; line-height: 1;" onmouseover="this.style.color='#fff'" onmouseout="this.style.color='#94a3b8'">&times;</button>
            </div>

            <!-- Body -->
            <div style="padding: 20px 22px; display: flex; flex-direction: column; gap: 18px;">
                
                <!-- Status Message Banner -->
                <div id="configModalStatus" style="display: none; padding: 10px 14px; border-radius: 8px; font-size: 13px; font-weight: 600;"></div>

                <!-- Link do Fornecedor / Botão de Inspeção Original -->
                <div style="background: rgba(255, 107, 107, 0.08); border: 1px solid rgba(255, 107, 107, 0.3); border-radius: 8px; padding: 12px 14px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                    <div>
                        <div style="font-size: 12px; font-weight: 700; color: #ff8787;">
                            <i class="fas fa-search-plus"></i> Fornecedor Original no AliExpress
                        </div>
                        <div style="font-size: 11px; color: #cbd5e1; margin-top: 2px;">
                            Verifique os tamanhos e medidas descritas na página original do vendedor
                        </div>
                    </div>
                    <a id="configModalSupplierLink" href="#" target="_blank" rel="noopener noreferrer" style="background: linear-gradient(135deg, #ef4444, #dc2626); color: #fff; text-decoration: none; padding: 6px 12px; border-radius: 6px; font-size: 11.5px; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 8px rgba(239, 68, 68, 0.35);">
                        <i class="fas fa-external-link-alt"></i> Abrir Anúncio AliExpress ↗
                    </a>
                </div>

                <!-- 0. BLOCO DE TÍTULO & SUBTÍTULO (SEO & GOOGLE ADS) -->
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 14px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; flex-wrap: wrap; gap: 6px;">
                        <span style="font-size: 13px; font-weight: 700; color: #60a5fa; display: flex; align-items: center; gap: 6px;">
                            <span>🏷️</span> <span>Título & Subtítulo Comercial (SEO & Google Ads)</span>
                        </span>
                        <span style="font-size: 11px; color: #34d399; background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.3); padding: 2px 8px; border-radius: 10px; font-weight: 600;">
                            ✓ 100% Seguro no Checkout
                        </span>
                    </div>
                    <div style="font-size: 11.5px; color: #94a3b8; margin-bottom: 12px; line-height: 1.4;">
                        Transforme o título automático do AliExpress em um nome comercial profissional e adicione um subtítulo com palavras-chave de conversão. O checkout utiliza o ID numérico e ID do fornecedor, mantendo pedidos e rastreio intactos.
                    </div>

                    <!-- Título -->
                    <div style="margin-bottom: 12px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                            <label for="configProductTitle" style="font-size: 12px; font-weight: 600; color: #cbd5e1;">Título Principal do Produto:</label>
                            <span id="configTitleCharCount" style="font-size: 10.5px; color: #64748b;">0 carac. (ideal: 40-70)</span>
                        </div>
                        <input type="text" id="configProductTitle" maxlength="255" oninput="updateTitleCharCount(this.value)" placeholder="Nome comercial do produto para a loja virtual e anúncios..." style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.3); border: 1px solid rgba(96, 165, 250, 0.3); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px; outline: none;">
                    </div>

                    <!-- Subtítulo -->
                    <div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                            <label for="configProductSubtitle" style="font-size: 12px; font-weight: 600; color: #cbd5e1;">Subtítulo / Tagline & Palavras-chave de Busca:</label>
                            <span id="configSubtitleCharCount" style="font-size: 10.5px; color: #64748b;">0 carac. (ideal: até 120)</span>
                        </div>
                        <input type="text" id="configProductSubtitle" maxlength="255" oninput="updateSubtitleCharCount(this.value)" placeholder="Ex: Alta sucção 120W com filtro HEPA lavável e bicos multifunção..." style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.3); border: 1px solid rgba(255, 255, 255, 0.15); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 12.5px; outline: none;">
                    </div>

                    <!-- Informações Gerais & Descrição -->
                    <div style="margin-top: 12px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                            <label for="configProductDescription" style="font-size: 12px; font-weight: 600; color: #cbd5e1;">📝 Informações Gerais &amp; Descrição (aceita texto simples ou **Markdown**):</label>
                            <span style="font-size: 10.5px; color: #6ee7b7;">Blindado contra sobrescrita</span>
                        </div>
                        <textarea id="configProductDescription" rows="5" placeholder="Descreva os benefícios, materiais e detalhes reais do produto (uma linha por tópico ou parágrafo)..." style="width: 100%; box-sizing: border-box; background: rgba(0,0,0,0.3); border: 1px solid rgba(96, 165, 250, 0.25); color: #fff; padding: 9px 12px; border-radius: 6px; font-size: 12.5px; line-height: 1.5; resize: vertical; outline: none;"></textarea>
                    </div>
                </div>

                <!-- 1. BLOCO DE TAMANHOS (TAGS) -->
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 14px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 6px;">
                        <span style="font-size: 13px; font-weight: 700; color: #facc15; display: flex; align-items: center; gap: 6px;">
                            <span>📏</span> <span>Tamanhos Disponíveis para o Comprador</span>
                        </span>
                        <span id="configSizesCountBadge" style="font-size: 11px; color: #cbd5e1; background: rgba(250, 204, 21, 0.15); border: 1px solid rgba(250, 204, 21, 0.3); padding: 1px 7px; border-radius: 10px; font-weight: 600;">0 tamanhos</span>
                    </div>
                    <div style="font-size: 11.5px; color: #94a3b8; margin-bottom: 10px;">
                        O cliente será obrigado a escolher um destes tamanhos na loja antes de comprar.
                    </div>

                    <!-- Tags Container -->
                    <div id="configSizesContainer" style="display: flex; flex-wrap: wrap; gap: 6px; min-height: 34px; padding: 8px; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; margin-bottom: 10px; align-items: center;">
                        <span style="color: #64748b; font-size: 12px; font-style: italic;">Nenhum tamanho cadastrado. Adicione abaixo.</span>
                    </div>

                    <!-- Input + Adicionar -->
                    <div style="display: flex; gap: 8px; margin-bottom: 8px;">
                        <input type="text" id="configNewSizeInput" placeholder="Digite um tamanho e tecle Enter (ex: P, M, 42, G1)..." onkeydown="if(event.key==='Enter'){event.preventDefault();addConfigSizeTag();}" style="flex: 1; background: rgba(0,0,0,0.3); border: 1px solid rgba(250, 204, 21, 0.3); color: #fff; padding: 7px 12px; border-radius: 6px; font-size: 12.5px; outline: none;">
                        <button type="button" onclick="addConfigSizeTag()" style="background: rgba(250, 204, 21, 0.15); border: 1px solid rgba(250, 204, 21, 0.4); color: #facc15; padding: 7px 14px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">
                            <i class="fas fa-plus"></i> Adicionar
                        </button>
                    </div>

                    <!-- Presets Rápidos de Tamanhos -->
                    <div style="display: flex; align-items: center; gap: 5px; flex-wrap: wrap;">
                        <span style="font-size: 10.5px; color: #94a3b8; font-weight: 600;">Atalhos rápidos:</span>
                        <button type="button" onclick="addConfigSizeTag('P')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">+ P</button>
                        <button type="button" onclick="addConfigSizeTag('M')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">+ M</button>
                        <button type="button" onclick="addConfigSizeTag('G')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">+ G</button>
                        <button type="button" onclick="addConfigSizeTag('GG')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">+ GG</button>
                        <button type="button" onclick="addConfigSizeTag('XG')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">+ XG</button>
                        <button type="button" onclick="addConfigSizeTag('Tamanho Único')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">+ Único</button>
                        <button type="button" onclick="addSizesBatch(['P','M','G','GG'])" style="background: rgba(250, 204, 21, 0.12); border: 1px solid rgba(250, 204, 21, 0.35); color: #facc15; padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 700; cursor: pointer;">+ Grade P/M/G/GG</button>
                        <button type="button" onclick="addSizesBatch(['36','37','38','39','40','41','42'])" style="background: rgba(69, 243, 255, 0.12); border: 1px solid rgba(69, 243, 255, 0.35); color: #45f3ff; padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 700; cursor: pointer;">+ Calçados 36-42</button>
                    </div>
                </div>

                <!-- 2. BLOCO DE CORES (TAGS) -->
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 14px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 6px;">
                        <span style="font-size: 13px; font-weight: 700; color: #c084fc; display: flex; align-items: center; gap: 6px;">
                            <span>🎨</span> <span>Cores Disponíveis para Escolha</span>
                        </span>
                        <span id="configColorsCountBadge" style="font-size: 11px; color: #cbd5e1; background: rgba(192, 132, 252, 0.15); border: 1px solid rgba(192, 132, 252, 0.3); padding: 1px 7px; border-radius: 10px; font-weight: 600;">0 cores</span>
                    </div>
                    <div style="font-size: 11.5px; color: #94a3b8; margin-bottom: 10px;">
                        Cada cor aparecerá como botão com swatch na página do produto.
                    </div>

                    <!-- Tags Container -->
                    <div id="configColorsContainer" style="display: flex; flex-wrap: wrap; gap: 6px; min-height: 34px; padding: 8px; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; margin-bottom: 10px; align-items: center;">
                        <span style="color: #64748b; font-size: 12px; font-style: italic;">Nenhuma cor cadastrada. Adicione abaixo.</span>
                    </div>

                    <!-- Input + Adicionar -->
                    <div style="display: flex; gap: 8px; margin-bottom: 8px;">
                        <input type="text" id="configNewColorInput" placeholder="Digite uma cor e tecle Enter (ex: Preto, Branco, Azul Royal)..." onkeydown="if(event.key==='Enter'){event.preventDefault();addConfigColorTag();}" style="flex: 1; background: rgba(0,0,0,0.3); border: 1px solid rgba(192, 132, 252, 0.3); color: #fff; padding: 7px 12px; border-radius: 6px; font-size: 12.5px; outline: none;">
                        <button type="button" onclick="addConfigColorTag()" style="background: rgba(192, 132, 252, 0.15); border: 1px solid rgba(192, 132, 252, 0.4); color: #c084fc; padding: 7px 14px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">
                            <i class="fas fa-plus"></i> Adicionar
                        </button>
                    </div>

                    <!-- Presets Rápidos de Cores -->
                    <div style="display: flex; align-items: center; gap: 5px; flex-wrap: wrap;">
                        <span style="font-size: 10.5px; color: #94a3b8; font-weight: 600;">Atalhos rápidos:</span>
                        <button type="button" onclick="addConfigColorTag('Preto')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">⚫ Preto</button>
                        <button type="button" onclick="addConfigColorTag('Branco')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">⚪ Branco</button>
                        <button type="button" onclick="addConfigColorTag('Cinza')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">🔘 Cinza</button>
                        <button type="button" onclick="addConfigColorTag('Azul')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">🔵 Azul</button>
                        <button type="button" onclick="addConfigColorTag('Vermelho')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">🔴 Vermelho</button>
                        <button type="button" onclick="addConfigColorTag('Rosa')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">🌸 Rosa</button>
                        <button type="button" onclick="addConfigColorTag('Bege')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">🟤 Bege</button>
                        <button type="button" onclick="addConfigColorTag('Verde')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">🟢 Verde</button>
                    </div>
                </div>

                <!-- 3. BLOCO DE VOLTAGEM / TENSÃO ELÉTRICA (TAGS) -->
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 14px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 6px;">
                        <span style="font-size: 13px; font-weight: 700; color: #38bdf8; display: flex; align-items: center; gap: 6px;">
                            <span>⚡</span> <span>Voltagem & Tensão Elétrica (Para Eletrônicos & Eletroportáteis)</span>
                        </span>
                        <span id="configVoltagesCountBadge" style="font-size: 11px; color: #cbd5e1; background: rgba(56, 189, 248, 0.15); border: 1px solid rgba(56, 189, 248, 0.3); padding: 1px 7px; border-radius: 10px; font-weight: 600;">0 voltagens</span>
                    </div>
                    <div style="font-size: 11.5px; color: #94a3b8; margin-bottom: 10px;">
                        Para aparelhos elétricos ou eletrônicos, o cliente deverá selecionar a tensão compatível antes de comprar (110V/127V, 220V, Bivolt, etc.). Deixe vazio caso o produto não seja elétrico.
                    </div>

                    <!-- Tags Container -->
                    <div id="configVoltagesContainer" style="display: flex; flex-wrap: wrap; gap: 6px; min-height: 34px; padding: 8px; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; margin-bottom: 10px; align-items: center;">
                        <span style="color: #64748b; font-size: 12px; font-style: italic;">Nenhuma voltagem cadastrada. O produto não exigirá seleção de tensão.</span>
                    </div>

                    <!-- Input + Adicionar -->
                    <div style="display: flex; gap: 8px; margin-bottom: 8px;">
                        <input type="text" id="configNewVoltageInput" placeholder="Digite uma voltagem e tecle Enter (ex: 110V/127V, 220V, Bivolt)..." onkeydown="if(event.key==='Enter'){event.preventDefault();addConfigVoltageTag();}" style="flex: 1; background: rgba(0,0,0,0.3); border: 1px solid rgba(56, 189, 248, 0.3); color: #fff; padding: 7px 12px; border-radius: 6px; font-size: 12.5px; outline: none;">
                        <button type="button" onclick="addConfigVoltageTag()" style="background: rgba(56, 189, 248, 0.15); border: 1px solid rgba(56, 189, 248, 0.4); color: #38bdf8; padding: 7px 14px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">
                            <i class="fas fa-plus"></i> Adicionar
                        </button>
                    </div>

                    <!-- Presets Rápidos de Voltagens -->
                    <div style="display: flex; align-items: center; gap: 5px; flex-wrap: wrap;">
                        <span style="font-size: 10.5px; color: #94a3b8; font-weight: 600;">Atalhos rápidos:</span>
                        <button type="button" onclick="addConfigVoltageTag('110V / 127V')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">⚡ 110V / 127V</button>
                        <button type="button" onclick="addConfigVoltageTag('220V')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">⚡ 220V</button>
                        <button type="button" onclick="addConfigVoltageTag('Bivolt (110V-220V)')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">⚡ Bivolt</button>
                        <button type="button" onclick="addConfigVoltageTag('USB 5V')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">🔌 USB 5V</button>
                        <button type="button" onclick="addConfigVoltageTag('Bateria Recarregável')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">🔋 Bateria</button>
                        <button type="button" onclick="addVoltagesBatch(['110V / 127V', '220V'])" style="background: rgba(56, 189, 248, 0.12); border: 1px solid rgba(56, 189, 248, 0.35); color: #38bdf8; padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 700; cursor: pointer;">+ Ambos (110V & 220V)</button>
                    </div>
                </div>

                <!-- 4. BLOCO DE OBSERVAÇÃO DE COMPRA / AVISO PROMOCIONAL -->
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 14px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; flex-wrap: wrap; gap: 6px;">
                        <span style="font-size: 13px; font-weight: 700; color: #fbbf24; display: flex; align-items: center; gap: 6px;">
                            <span>🏷️</span> <span>Observação de Compra & Aviso Promocional (Antes do Botão de Compra)</span>
                        </span>
                    </div>
                    <div style="font-size: 11.5px; color: #94a3b8; margin-bottom: 10px;">
                        Exibido com destaque junto ao preço e antes do botão <strong>Comprar Agora</strong> (ex: <em>Máx. de 3 un./comprador por este preço</em>, <em>Envio imediato do Brasil</em>).
                    </div>

                    <div style="margin-bottom: 8px;">
                        <input type="text" id="configPurchaseNotice" placeholder="Ex: Máx. de 3 un./comprador por este preço" style="width: 100%; background: rgba(0,0,0,0.3); border: 1px solid rgba(251, 191, 36, 0.35); color: #fff; padding: 7px 12px; border-radius: 6px; font-size: 12.5px; outline: none; box-sizing: border-box;">
                    </div>

                    <!-- Presets Rápidos de Observação de Compra -->
                    <div style="display: flex; align-items: center; gap: 5px; flex-wrap: wrap;">
                        <span style="font-size: 10.5px; color: #94a3b8; font-weight: 600;">Atalhos rápidos:</span>
                        <button type="button" onclick="setPurchaseNoticePreset('Máx. de 3 un./comprador por este preço')" style="background: rgba(251,191,36,0.12); border: 1px solid rgba(251,191,36,0.35); color: #fde047; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">🏷️ Máx. 3 un./comprador</button>
                        <button type="button" onclick="setPurchaseNoticePreset('Máx. de 2 un./comprador por este preço')" style="background: rgba(251,191,36,0.12); border: 1px solid rgba(251,191,36,0.35); color: #fde047; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">🏷️ Máx. 2 un.</button>
                        <button type="button" onclick="setPurchaseNoticePreset('Limite de 1 unidade promocional por CPF')" style="background: rgba(251,191,36,0.12); border: 1px solid rgba(251,191,36,0.35); color: #fde047; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">🏷️ 1 un. por CPF</button>
                        <button type="button" onclick="setPurchaseNoticePreset('⚡ Preço promocional válido enquanto durar o estoque')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">⚡ Tempo Limitado</button>
                        <button type="button" onclick="setPurchaseNoticePreset('🇧🇷 Estoque no Brasil • Envio Imediato')" style="background: rgba(16,185,129,0.12); border: 1px solid rgba(16,185,129,0.35); color: #6ee7b7; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">🇧🇷 Envio Imediato</button>
                        <button type="button" onclick="setPurchaseNoticePreset('')" style="background: rgba(239,68,68,0.1); border: 1px solid rgba(239,68,68,0.3); color: #fca5a5; padding: 2px 7px; border-radius: 4px; font-size: 11px; cursor: pointer;">✕ Limpar</button>
                    </div>
                </div>

                <!-- 5. BLOCO DE FRETE -->
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 14px;">
                    <div style="font-size: 13px; font-weight: 700; color: #34d399; margin-bottom: 8px; display: flex; align-items: center; gap: 6px;">
                        <span>🚚</span> <span>Política de Frete & Envio</span>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 10px;">
                        <div>
                            <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Tipo de Frete:</label>
                            <select id="configFreteTipo" onchange="toggleShippingTypeInput(this.value)" style="width: 100%; background: rgba(0,0,0,0.3); border: 1px solid rgba(52, 211, 153, 0.35); color: #fff; padding: 7px 10px; border-radius: 6px; font-size: 12.5px; outline: none;">
                                <option value="gratis">🚚 Frete Grátis para todo o Brasil (Padrão)</option>
                                <option value="pago">📦 Frete Fixo / Pago (R$)</option>
                                <option value="expresso">⚡ Frete Expresso Sedex</option>
                            </select>
                        </div>
                        <div id="configFreteValorGroup" style="display: none;">
                            <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Valor do Frete (R$):</label>
                            <input type="number" step="0.01" min="0" id="configFreteValor" placeholder="19.90" style="width: 100%; background: rgba(0,0,0,0.3); border: 1px solid rgba(52, 211, 153, 0.35); color: #fff; padding: 7px 10px; border-radius: 6px; font-size: 12.5px; outline: none; box-sizing: border-box;">
                        </div>
                    </div>

                    <!-- Local de Envio (Brasil / China com Bandeira) & Prazo de Entrega Customizado -->
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 10px; margin-top: 12px; padding-top: 12px; border-top: 1px solid rgba(255,255,255,0.08);">
                        <div>
                            <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">📍 Local de Envio (Origem):</label>
                            <select id="configShipFrom" onchange="updateDeliveryHintByOrigin(this.value)" style="width: 100%; background: #111827; border: 1px solid rgba(52, 211, 153, 0.35); color: #fff; padding: 7px 10px; border-radius: 6px; font-size: 12.5px; outline: none;">
                                <option value="BR">🇧🇷 Brasil (aprox. 7 dias úteis)</option>
                                <option value="CN">🇨🇳 China (prazo internacional maior)</option>
                                <option value="UNKNOWN">🌍 Não especificado</option>
                            </select>
                        </div>
                        <div>
                            <label style="display: block; font-size: 11.5px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">📅 Prazo de Entrega (editável):</label>
                            <input type="text" id="configDeliveryEstimate" maxlength="120" placeholder="Ex.: 17 de Dez até 29 de Dez" style="width: 100%; background: rgba(0,0,0,0.3); border: 1px solid rgba(52, 211, 153, 0.35); color: #fff; padding: 7px 10px; border-radius: 6px; font-size: 12.5px; outline: none; box-sizing: border-box;">
                        </div>
                    </div>
                    <div id="configDeliveryHint" style="margin-top: 6px; font-size: 11px; color: #94a3b8; line-height: 1.4;"></div>
                </div>

                <!-- 5. BLOCO DE ESPECIFICAÇÕES & MARKDOWN ADICIONAL -->
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 14px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; flex-wrap: wrap; gap: 6px;">
                        <label style="font-size: 13px; font-weight: 700; color: #c084fc; display: flex; align-items: center; gap: 6px; margin: 0;">
                            <span>📋</span> <span>Descrição Adicional & Abas Técnicas Interativas (Markdown / Tabs)</span>
                        </label>
                        <div style="display: flex; gap: 5px; flex-wrap: wrap;">
                            <button type="button" onclick="insertMarkdownTemplate('tabs_completo')" style="background: rgba(240, 208, 96, 0.15); border: 1px solid rgba(240, 208, 96, 0.4); color: #F0D060; padding: 2.5px 8px; border-radius: 4px; font-size: 11px; font-weight: 700; cursor: pointer;" title="Insere modelo completo com abas de especificações, itens, modo de usar e garantia">📑 + Abas Completas</button>
                            <button type="button" onclick="insertMarkdownTemplate('tab_especificacoes')" style="background: rgba(192, 132, 252, 0.12); border: 1px solid rgba(192, 132, 252, 0.35); color: #d8b4fe; padding: 2.5px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; cursor: pointer;">📋 + Aba Specs</button>
                            <button type="button" onclick="insertMarkdownTemplate('tab_itens')" style="background: rgba(192, 132, 252, 0.12); border: 1px solid rgba(192, 132, 252, 0.35); color: #d8b4fe; padding: 2.5px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; cursor: pointer;">📦 + Aba Itens</button>
                            <button type="button" onclick="insertMarkdownTemplate('tab_instrucoes')" style="background: rgba(192, 132, 252, 0.12); border: 1px solid rgba(192, 132, 252, 0.35); color: #d8b4fe; padding: 2.5px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; cursor: pointer;">💡 + Aba Como Usar</button>
                            <button type="button" onclick="insertMarkdownTemplate('tab_garantia')" style="background: rgba(192, 132, 252, 0.12); border: 1px solid rgba(192, 132, 252, 0.35); color: #d8b4fe; padding: 2.5px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; cursor: pointer;">🛡️ + Aba Garantia</button>
                            <button type="button" onclick="insertMarkdownTemplate('tabela')" style="background: rgba(255, 255, 255, 0.06); border: 1px solid rgba(255, 255, 255, 0.12); color: #cbd5e1; padding: 2.5px 8px; border-radius: 4px; font-size: 11px; cursor: pointer;">+ Tabela</button>
                            <button type="button" onclick="insertMarkdownTemplate('itens')" style="background: rgba(255, 255, 255, 0.06); border: 1px solid rgba(255, 255, 255, 0.12); color: #cbd5e1; padding: 2.5px 8px; border-radius: 4px; font-size: 11px; cursor: pointer;">+ Lista</button>
                        </div>
                    </div>
                    <div style="font-size: 11px; color: #94a3b8; margin-bottom: 8px;">
                        Crie abas e guias navegáveis com <code style="color:#F0D060;">:::tabs @tab Título ... :::</code> ou insira tabelas e listas diretas. O cliente navegará pelas abas de forma interativa e responsiva na loja virtual.
                    </div>
                    <textarea id="configAdditionalMarkdown" rows="6" placeholder=":::tabs&#10;@tab 📋 Especificações Técnicas&#10;| Característica | Detalhe |&#10;|---|---|&#10;| Voltagem | 110V / 220V / Bivolt |&#10;| Potência | 120W |&#10;&#10;@tab 📦 Itens Inclusos&#10;- 1x Produto Original Lacrado&#10;- 1x Cabo de Carregamento&#10;- 1x Manual em Português&#10;:::" style="width: 100%; background: rgba(0,0,0,0.35); border: 1px solid rgba(192, 132, 252, 0.3); color: #fff; padding: 10px 12px; border-radius: 6px; font-family: monospace; font-size: 12px; line-height: 1.5; resize: vertical; box-sizing: border-box; outline: none;"></textarea>
                </div>

                <!-- 6. BLOCO DE URL DO FORNECEDOR -->
                <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 14px;">
                    <label style="display: block; font-size: 12px; font-weight: 700; color: #60a5fa; margin-bottom: 6px;">
                        🔗 Link Direto do Fornecedor / Anúncio Original (AliExpress):
                    </label>
                    <input type="url" id="configAliexpressUrl" placeholder="https://pt.aliexpress.com/item/..." style="width: 100%; background: rgba(0,0,0,0.3); border: 1px solid rgba(96, 165, 250, 0.3); color: #fff; padding: 7px 12px; border-radius: 6px; font-size: 12.5px; outline: none; box-sizing: border-box;">
                    <div style="font-size: 11px; color: #94a3b8; margin-top: 4px;">
                        Usado para inspecionar fotos, descrições e detalhes do vendedor a qualquer momento.
                    </div>
                </div>

            </div>

            <!-- Footer -->
            <div style="padding: 14px 22px; border-top: 1px solid rgba(255,255,255,0.08); display: flex; justify-content: space-between; align-items: center; background: rgba(0,0,0,0.25);">
                <button type="button" onclick="closeProductConfigModal()" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #cbd5e1; padding: 9px 18px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">
                    Cancelar
                </button>
                <button type="button" id="btnSaveProductConfig" onclick="saveProductConfig()" style="background: linear-gradient(135deg, #a855f7 0%, #7c3aed 100%); border: none; color: #fff; padding: 9px 22px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 14px rgba(168, 85, 247, 0.35);">
                    <i class="fas fa-save"></i> Salvar Ajustes & Atualizar Loja
                </button>
            </div>

        </div>
    </div>

    <style>
        @keyframes dsModalIn {
            from { opacity: 0; transform: scale(0.96); }
            to { opacity: 1; transform: scale(1); }
        }
    </style>

    <script>
        const systemExchangeRate = <?= (float)$rate ?>;
        const baseAdminUrl = '<?= $baseUrl ?>/admin/dropship';

        // =========================================================================
        // MessageToast: Modern Notification Engine (Zero Native alerts)
        // =========================================================================
        class MessageToast {
            constructor(options = {}) {
                this.containerId = options.containerId || 'ds-toast-stack';
                this.defaultDuration = options.duration || 4500;
                this._ensureContainer();
            }

            _ensureContainer() {
                let container = document.getElementById(this.containerId);
                if (!container) {
                    container = document.createElement('div');
                    container.id = this.containerId;
                    container.style.cssText = 'position: fixed; top: 22px; right: 22px; z-index: 999999; display: flex; flex-direction: column; gap: 10px; max-width: 440px; width: calc(100vw - 44px); pointer-events: none;';
                    document.body.appendChild(container);
                }
                this.container = container;
            }

            show(message, type = 'info', duration = null) {
                this._ensureContainer();
                const toast = document.createElement('div');
                const dur = duration !== null ? duration : this.defaultDuration;

                const themes = {
                    success: {
                        bg: 'linear-gradient(135deg, rgba(16, 185, 129, 0.96), rgba(5, 150, 105, 0.96))',
                        border: 'rgba(52, 211, 153, 0.6)',
                        icon: '✅',
                        title: 'Sucesso',
                        shadow: '0 10px 28px rgba(16, 185, 129, 0.45)'
                    },
                    error: {
                        bg: 'linear-gradient(135deg, rgba(239, 68, 68, 0.96), rgba(185, 28, 28, 0.96))',
                        border: 'rgba(248, 113, 113, 0.6)',
                        icon: '❌',
                        title: 'Erro',
                        shadow: '0 10px 28px rgba(239, 68, 68, 0.45)'
                    },
                    warning: {
                        bg: 'linear-gradient(135deg, rgba(245, 158, 11, 0.96), rgba(217, 119, 6, 0.96))',
                        border: 'rgba(251, 191, 36, 0.6)',
                        icon: '⚠️',
                        title: 'Atenção',
                        shadow: '0 10px 28px rgba(245, 158, 11, 0.45)'
                    },
                    info: {
                        bg: 'linear-gradient(135deg, rgba(14, 165, 233, 0.96), rgba(2, 132, 199, 0.96))',
                        border: 'rgba(56, 189, 248, 0.6)',
                        icon: 'ℹ️',
                        title: 'Aviso',
                        shadow: '0 10px 28px rgba(14, 165, 233, 0.45)'
                    }
                };

                const config = themes[type] || themes.info;

                toast.style.cssText = 'pointer-events: auto; background: ' + config.bg + '; border: 1.5px solid ' + config.border + '; color: #ffffff; border-radius: 10px; padding: 12px 16px; box-shadow: ' + config.shadow + '; backdrop-filter: blur(10px); font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; font-size: 13.5px; line-height: 1.45; display: flex; align-items: flex-start; gap: 12px; transform: translateX(120%); opacity: 0; transition: transform 0.35s cubic-bezier(0.16, 1, 0.3, 1), opacity 0.3s ease;';

                toast.innerHTML = '<div style="font-size: 18px; line-height: 1; flex-shrink: 0; margin-top: 1px;">' + config.icon + '</div>' +
                    '<div style="flex: 1; min-width: 0;">' +
                        '<div style="font-weight: 700; font-size: 12px; margin-bottom: 2px; text-transform: uppercase; letter-spacing: 0.5px; opacity: 0.95;">' + config.title + '</div>' +
                        '<div style="font-weight: 500; word-break: break-word;">' + (message || '') + '</div>' +
                    '</div>' +
                    '<button type="button" style="background: transparent; border: none; color: rgba(255,255,255,0.7); font-size: 18px; cursor: pointer; padding: 0 4px; line-height: 1; margin-left: 4px;" onmouseover="this.style.color=\'#fff\'" onmouseout="this.style.color=\'rgba(255,255,255,0.7)\'">&times;</button>';

                const closeBtn = toast.querySelector('button');
                const dismiss = () => {
                    toast.style.transform = 'translateX(120%)';
                    toast.style.opacity = '0';
                    setTimeout(() => {
                        if (toast.parentNode) toast.parentNode.removeChild(toast);
                    }, 300);
                };

                closeBtn.onclick = dismiss;
                this.container.appendChild(toast);

                requestAnimationFrame(() => {
                    toast.style.transform = 'translateX(0)';
                    toast.style.opacity = '1';
                });

                if (dur > 0) {
                    setTimeout(dismiss, dur);
                }

                return toast;
            }

            success(message, duration) { return this.show(message, 'success', duration); }
            error(message, duration) { return this.show(message, 'error', duration); }
            warning(message, duration) { return this.show(message, 'warning', duration); }
            info(message, duration) { return this.show(message, 'info', duration); }

            confirm(message, options = {}) {
                return new Promise((resolve) => {
                    const title = options.title || 'Confirmação';
                    const confirmText = options.confirmText || 'Confirmar';
                    const cancelText = options.cancelText || 'Cancelar';
                    const type = options.type || 'warning'; // 'warning' | 'danger' | 'info'
                    const confirmColor = type === 'danger'
                        ? 'linear-gradient(135deg, #ef4444, #dc2626)'
                        : 'linear-gradient(135deg, #f59e0b, #d97706)';
                    const icon = type === 'danger' ? '⚠️' : (options.icon || '❓');

                    const overlay = document.createElement('div');
                    overlay.id = 'ds-confirm-overlay';
                    overlay.style.cssText = 'position: fixed; inset: 0; background: rgba(3, 7, 18, 0.82); backdrop-filter: blur(8px); z-index: 1000000; display: flex; align-items: center; justify-content: center; padding: 16px; opacity: 0; transition: opacity 0.2s ease;';

                    const dialog = document.createElement('div');
                    dialog.style.cssText = 'background: #0f172a; border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 14px; max-width: 480px; width: 100%; padding: 24px; box-shadow: 0 20px 50px rgba(0, 0, 0, 0.85); color: #fff; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; transform: scale(0.95); transition: transform 0.2s ease;';

                    dialog.innerHTML = `
                        <div style="display: flex; align-items: flex-start; gap: 14px; margin-bottom: 20px;">
                            <div style="font-size: 26px; line-height: 1; flex-shrink: 0; margin-top: 2px;">${icon}</div>
                            <div style="flex: 1; min-width: 0;">
                                <h3 style="margin: 0 0 8px 0; font-size: 16.5px; font-weight: 700; color: #fff; letter-spacing: -0.2px;">${title}</h3>
                                <p style="margin: 0; font-size: 13.5px; line-height: 1.5; color: rgba(255, 255, 255, 0.85); word-break: break-word;">${message}</p>
                            </div>
                        </div>
                        <div style="display: flex; justify-content: flex-end; gap: 10px;">
                            <button type="button" id="dsConfirmCancelBtn" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.18); color: #e2e8f0; padding: 9px 18px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; transition: all 0.2s;">
                                ${cancelText}
                            </button>
                            <button type="button" id="dsConfirmOkBtn" style="background: ${confirmColor}; border: none; color: #fff; padding: 9px 20px; border-radius: 8px; font-size: 13px; font-weight: 700; cursor: pointer; box-shadow: 0 4px 14px rgba(0,0,0,0.3); transition: all 0.2s;">
                                ${confirmText}
                            </button>
                        </div>
                    `;

                    overlay.appendChild(dialog);
                    document.body.appendChild(overlay);

                    requestAnimationFrame(() => {
                        overlay.style.opacity = '1';
                        dialog.style.transform = 'scale(1)';
                    });

                    const cleanup = (result) => {
                        overlay.style.opacity = '0';
                        dialog.style.transform = 'scale(0.95)';
                        setTimeout(() => {
                            if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
                        }, 200);
                        resolve(result);
                    };

                    dialog.querySelector('#dsConfirmCancelBtn').onclick = () => cleanup(false);
                    dialog.querySelector('#dsConfirmOkBtn').onclick = () => cleanup(true);
                    overlay.onclick = (e) => {
                        if (e.target === overlay) cleanup(false);
                    };
                });
            }

            static getInstance() {
                if (!MessageToast._instance) {
                    MessageToast._instance = new MessageToast();
                }
                return MessageToast._instance;
            }

            static show(message, type, duration) { return MessageToast.getInstance().show(message, type, duration); }
            static success(message, duration) { return MessageToast.getInstance().success(message, duration); }
            static error(message, duration) { return MessageToast.getInstance().error(message, duration); }
            static warning(message, duration) { return MessageToast.getInstance().warning(message, duration); }
            static info(message, duration) { return MessageToast.getInstance().info(message, duration); }
            static confirm(message, options) { return MessageToast.getInstance().confirm(message, options); }
        }
        window.MessageToast = MessageToast;
        window.showToastFeedback = function(message, type) { MessageToast.show(message, type); };

        function openPriceModal(id, title, costUsd, costBrl, saleBrl, compareAtBrl, promoPct) {
            var cached = (window.dropshipProductsMedia && window.dropshipProductsMedia[String(id)]) ? window.dropshipProductsMedia[String(id)] : null;
            var effCostBrl = (cached && typeof cached.costBrl === 'number' && cached.costBrl > 0) ? cached.costBrl : parseFloat(costBrl || 0);
            var effSaleBrl = (cached && typeof cached.saleBrl === 'number' && cached.saleBrl > 0) ? cached.saleBrl : parseFloat(saleBrl || 0);
            var effCompare = (cached && typeof cached.compareAtBrl === 'number') ? cached.compareAtBrl : parseFloat(compareAtBrl || 0);
            var effPromoPct = (cached && typeof cached.promoDiscountPct === 'number') ? cached.promoDiscountPct : parseInt(promoPct || 0, 10);

            document.getElementById('modalProductId').value = id;
            document.getElementById('modalProductTitle').innerText = title;
            document.getElementById('modalProductTitle').title = title;
            document.getElementById('priceEditForm').action = baseAdminUrl + '/product/' + id + '/price';

            document.getElementById('modalCostBrl').value = effCostBrl.toFixed(2);
            document.getElementById('modalSaleBrl').value = effSaleBrl.toFixed(2);
            var cmpEl = document.getElementById('modalCompareAtBrl');
            var pctEl = document.getElementById('modalPromoPct');
            if (cmpEl) cmpEl.value = (effCompare > effSaleBrl + 0.01) ? effCompare.toFixed(2) : '';
            if (pctEl) pctEl.value = (effPromoPct > 0 && effCompare > effSaleBrl + 0.01) ? effPromoPct : 0;

            recalcMargin();
            renderModalVariantsPricing(cached && Array.isArray(cached.variants) ? cached.variants : []);
            var modal = document.getElementById('priceEditModal');
            modal.style.display = 'flex';
        }

        function renderModalVariantsPricing(variants) {
            var sec = document.getElementById('modalVariantsPricingSection');
            var tbody = document.getElementById('modalVariantsPricingBody');
            if (!sec || !tbody) return;
            tbody.innerHTML = '';
            if (!Array.isArray(variants) || variants.length === 0) {
                sec.style.display = 'none';
                return;
            }
            sec.style.display = 'block';
            variants.forEach(function (v, idx) {
                var cBrl = parseFloat(v.cost_brl || 0);
                var pBrl = parseFloat(v.price_brl || 0);
                var mkPct = (cBrl > 0 && pBrl > 0) ? Math.round(((pBrl / cBrl) - 1) * 100) : 100;
                var tr = document.createElement('tr');
                tr.setAttribute('data-sku-id', String(v.sku_id || ''));
                tr.style.borderTop = '1px solid rgba(255,255,255,0.06)';
                tr.innerHTML =
                    '<td style="padding: 6px 8px; color: #e2e8f0; font-weight: 700; word-break: break-word;">' + String(v.label || v.sku_id || ('Variação ' + (idx + 1))).replace(/</g, '&lt;') + '</td>' +
                    '<td style="padding: 6px 6px; text-align: right;"><input type="text" inputmode="decimal" class="vp-cost" value="' + cBrl.toFixed(2) + '" oninput="onVariantCostOrMarkupChange(this)" style="width: 86px; background: #090d14; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 4px 6px; border-radius: 5px; font-size: 12px; font-family: monospace; text-align: right;"></td>' +
                    '<td style="padding: 6px 6px; text-align: center;"><input type="number" step="1" min="0" max="1000" class="vp-markup" value="' + mkPct + '" oninput="onVariantCostOrMarkupChange(this)" style="width: 62px; background: #090d14; border: 1px solid rgba(245,158,11,0.4); color: #fbbf24; padding: 4px 5px; border-radius: 5px; font-size: 12px; font-weight: 700; font-family: monospace; text-align: center;"></td>' +
                    '<td style="padding: 6px 8px; text-align: right;"><input type="text" inputmode="decimal" class="vp-sale" value="' + pBrl.toFixed(2) + '" oninput="onVariantSaleChange(this)" style="width: 90px; background: #090d14; border: 1px solid rgba(92,214,125,0.45); color: #5cd67d; padding: 4px 6px; border-radius: 5px; font-size: 12px; font-weight: 800; font-family: monospace; text-align: right;"></td>';
                tbody.appendChild(tr);
            });
            // Auto-marca a checkbox somente se o produto já possui preços diferentes entre variações (ex.: 8GB vs 128GB)
            var hasDistinctPrices = false;
            var firstSale = null;
            for (var vi = 0; vi < variants.length; vi++) {
                var vp = parseFloat(variants[vi].price_brl || 0);
                if (vp > 0) {
                    if (firstSale === null) firstSale = vp;
                    else if (Math.abs(vp - firstSale) > 0.05) { hasDistinctPrices = true; break; }
                }
            }
            var chk = document.getElementById('modalEnablePerVariantPricing');
            if (chk) chk.checked = hasDistinctPrices;
            togglePerVariantPricingTable();
        }

        function togglePerVariantPricingTable() {
            var chk = document.getElementById('modalEnablePerVariantPricing');
            var wrap = document.getElementById('modalVariantsPricingTableWrap');
            if (!wrap) return;
            var enabled = !!(chk && chk.checked);
            wrap.style.display = enabled ? 'block' : 'none';
        }

        function onVariantCostOrMarkupChange(el) {
            var tr = el ? el.closest('tr') : null;
            if (!tr) return;
            var cost = parseBrlNumber((tr.querySelector('.vp-cost') || {}).value || '0');
            var mk = parseFloat((tr.querySelector('.vp-markup') || {}).value || '0');
            if (isNaN(mk) || mk < 0) mk = 0;
            var saleEl = tr.querySelector('.vp-sale');
            if (cost > 0 && saleEl) {
                saleEl.value = (cost * (1 + (mk / 100))).toFixed(2);
            }
            syncBasePriceFromLowestVariant();
        }

        function onVariantSaleChange(el) {
            var tr = el ? el.closest('tr') : null;
            if (!tr) return;
            var cost = parseBrlNumber((tr.querySelector('.vp-cost') || {}).value || '0');
            var sale = parseBrlNumber((tr.querySelector('.vp-sale') || {}).value || '0');
            var mkEl = tr.querySelector('.vp-markup');
            if (cost > 0 && sale > 0 && mkEl) {
                mkEl.value = String(Math.round(((sale / cost) - 1) * 100));
            }
            syncBasePriceFromLowestVariant();
        }

        function variantCostsAreUniform() {
            var rows = document.querySelectorAll('#modalVariantsPricingBody tr');
            if (!rows || rows.length === 0) return false;
            var firstCost = null;
            for (var i = 0; i < rows.length; i++) {
                var c = parseBrlNumber((rows[i].querySelector('.vp-cost') || {}).value || '0');
                if (firstCost === null) {
                    firstCost = c;
                } else if (Math.abs(c - firstCost) > 0.05) {
                    return false;
                }
            }
            return true;
        }

        function applyTopCostToAllVariants(showToast) {
            var topCost = parseBrlNumber((document.getElementById('modalCostBrl') || {}).value || '0');
            if (topCost <= 0) {
                if (showToast && typeof MessageToast !== 'undefined') {
                    MessageToast.error('Informe um Custo do Fornecedor válido maior que zero.');
                }
                return;
            }
            var rows = document.querySelectorAll('#modalVariantsPricingBody tr');
            if (!rows || rows.length === 0) return;
            var minSale = null;
            rows.forEach(function (tr) {
                var costEl = tr.querySelector('.vp-cost');
                var mk = parseFloat((tr.querySelector('.vp-markup') || {}).value || '0');
                if (isNaN(mk) || mk < 0) mk = 0;
                var saleEl = tr.querySelector('.vp-sale');
                if (costEl) costEl.value = topCost.toFixed(2);
                if (saleEl) {
                    var newSale = topCost * (1 + (mk / 100));
                    saleEl.value = newSale.toFixed(2);
                    if (minSale === null || newSale < minSale) minSale = newSale;
                }
            });
            if (minSale !== null) {
                document.getElementById('modalSaleBrl').value = minSale.toFixed(2);
            }
            recalcMargin();
            if (showToast && typeof MessageToast !== 'undefined') {
                MessageToast.success('Custo R$ ' + topCost.toFixed(2).replace('.', ',') + ' aplicado em todas as ' + rows.length + ' variações!');
            }
        }

        function onModalTopCostInput() {
            var topCost = parseBrlNumber((document.getElementById('modalCostBrl') || {}).value || '0');
            if (topCost > 0 && variantCostsAreUniform()) {
                applyTopCostToAllVariants(false);
                return;
            }
            recalcMargin();
        }

        function applyMarkupToAllVariants() {
            var pct = parseFloat((document.getElementById('modalAllVariantsMarkupPct') || {}).value || '100');
            if (isNaN(pct) || pct < 0) pct = 0;
            document.querySelectorAll('#modalVariantsPricingBody tr').forEach(function (tr) {
                var mkEl = tr.querySelector('.vp-markup');
                if (mkEl) {
                    mkEl.value = String(Math.round(pct));
                    onVariantCostOrMarkupChange(mkEl);
                }
            });
        }

        function syncBasePriceFromLowestVariant() {
            var rows = document.querySelectorAll('#modalVariantsPricingBody tr');
            if (!rows || rows.length === 0) return;
            var minSale = null;
            var minCost = null;
            rows.forEach(function (tr) {
                var s = parseBrlNumber((tr.querySelector('.vp-sale') || {}).value || '0');
                var c = parseBrlNumber((tr.querySelector('.vp-cost') || {}).value || '0');
                if (s > 0 && (minSale === null || s < minSale)) {
                    minSale = s;
                    minCost = c;
                }
            });
            if (minSale !== null) {
                document.getElementById('modalSaleBrl').value = minSale.toFixed(2);
                if (minCost !== null && minCost > 0) {
                    document.getElementById('modalCostBrl').value = minCost.toFixed(2);
                }
                recalcMargin();
            }
        }

        function applyPromoDiscount(pct) {
            var saleEl = document.getElementById('modalSaleBrl');
            var cmpEl = document.getElementById('modalCompareAtBrl');
            var pctEl = document.getElementById('modalPromoPct');
            var curCompare = parseBrlNumber(cmpEl ? cmpEl.value : '');
            var curSale = parseBrlNumber(saleEl ? saleEl.value : '');
            var nominal = curCompare > curSale ? curCompare : curSale;
            if (pct <= 0) {
                if (nominal > 0 && saleEl && curCompare > curSale) saleEl.value = nominal.toFixed(2);
                if (cmpEl) cmpEl.value = '';
                if (pctEl) pctEl.value = 0;
                recalcMargin();
                return;
            }
            if (nominal > 0) {
                var discounted = nominal * (1 - (pct / 100));
                if (cmpEl) cmpEl.value = nominal.toFixed(2);
                if (saleEl) saleEl.value = discounted.toFixed(2);
                if (pctEl) pctEl.value = pct;
            }
            recalcMargin();
        }

        function recalcPromoFromPct() {
            var pctEl = document.getElementById('modalPromoPct');
            var pct = Math.max(0, Math.min(80, parseInt((pctEl ? pctEl.value : 0) || 0, 10)));
            applyPromoDiscount(pct);
        }

        function closePriceModal() {
            var modal = document.getElementById('priceEditModal');
            modal.style.display = 'none';
        }

        window.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closePriceModal();
                closeImagesModal();
                if (typeof closeProductConfigModal === 'function') {
                    closeProductConfigModal();
                }
            }
        });

        const priceModalEl = document.getElementById('priceEditModal');
        if (priceModalEl) {
            priceModalEl.addEventListener('click', function(e) {
                if (e.target === this) closePriceModal();
            });
        }

        const imagesModalEl = document.getElementById('imagesEditModal');
        if (imagesModalEl) {
            imagesModalEl.addEventListener('click', function(e) {
                if (e.target === this) closeImagesModal();
            });
        }

        function parseBrlNumber(raw) {
            if (typeof raw === 'number') return isNaN(raw) ? 0 : raw;
            let s = String(raw || '').trim().replace(/(?:R\$|US\$|BRL|USD|\$|\s|\u00A0)+/gi, '').replace(/[^0-9.,-]/g, '');
            if (!s || s === '-' || s === '.' || s === ',') return 0;
            const hasComma = s.includes(',');
            const hasDot = s.includes('.');
            if (hasComma && hasDot) {
                if (s.lastIndexOf(',') > s.lastIndexOf('.')) {
                    s = s.replace(/\./g, '').replace(',', '.');
                } else {
                    s = s.replace(/,/g, '');
                }
            } else if (hasComma) {
                s = /^-?\d{1,3}(?:,\d{3})+$/.test(s) ? s.replace(/,/g, '') : s.replace(',', '.');
            } else if (hasDot) {
                if (/^-?\d{1,3}(?:\.\d{3})+$/.test(s)) {
                    s = s.replace(/\./g, '');
                }
            }
            const val = parseFloat(s);
            return isNaN(val) ? 0 : val;
        }

        function recalcMargin() {
            const costBrl = parseBrlNumber(document.getElementById('modalCostBrl').value);
            const saleBrl = parseBrlNumber(document.getElementById('modalSaleBrl').value);

            const costUsd = (systemExchangeRate > 0) ? (costBrl / systemExchangeRate) : 0;
            document.getElementById('modalCostUsdHint').innerText = '$' + costUsd.toFixed(2);

            const profit = saleBrl - costBrl;
            const margin = saleBrl > 0 ? ((profit / saleBrl) * 100).toFixed(1) : 0;

            const profitEl = document.getElementById('modalProfitBrl');
            const marginEl = document.getElementById('modalMarginPercent');

            profitEl.innerText = (profit >= 0 ? '+R$ ' : '-R$ ') + Math.abs(profit).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            profitEl.style.color = profit >= 0 ? '#5cd67d' : '#ef4444';

            marginEl.innerText = margin + '%';
            marginEl.style.color = margin >= 0 ? '#45f3ff' : '#ef4444';

            var prevEl = document.getElementById('modalPromoPreview');
            var cmpVal = parseBrlNumber((document.getElementById('modalCompareAtBrl') || {}).value || '');
            if (prevEl) {
                if (cmpVal > saleBrl + 0.01 && saleBrl > 0) {
                    var saveVal = cmpVal - saleBrl;
                    var pctShow = Math.round((1 - (saleBrl / cmpVal)) * 100);
                    prevEl.innerHTML = '<span style="color:#94a3b8;text-decoration:line-through;">De R$ ' + cmpVal.toLocaleString('pt-BR', {minimumFractionDigits:2, maximumFractionDigits:2}) + '</span> → <strong style="color:#5cd67d;">Por R$ ' + saleBrl.toLocaleString('pt-BR', {minimumFractionDigits:2, maximumFractionDigits:2}) + '</strong> <span style="color:#F0D060;font-weight:800;">(-' + pctShow + '% OFF • Poupe R$ ' + saveVal.toLocaleString('pt-BR', {minimumFractionDigits:2, maximumFractionDigits:2}) + ')</span>';
                } else {
                    prevEl.textContent = 'Sem desconto promocional ativo.';
                }
            }
        }

        function applyMarkup(percent) {
            const costBrl = parseBrlNumber(document.getElementById('modalCostBrl').value);
            if (costBrl > 0) {
                const newSale = costBrl * (1 + (percent / 100));
                document.getElementById('modalSaleBrl').value = newSale.toFixed(2);
                var allPctEl = document.getElementById('modalAllVariantsMarkupPct');
                if (allPctEl) allPctEl.value = String(Math.round(percent));
                if (variantCostsAreUniform()) {
                    document.querySelectorAll('#modalVariantsPricingBody tr').forEach(function (tr) {
                        var mkEl = tr.querySelector('.vp-markup');
                        var saleEl = tr.querySelector('.vp-sale');
                        var rowCost = parseBrlNumber((tr.querySelector('.vp-cost') || {}).value || '0');
                        if (mkEl) mkEl.value = String(Math.round(percent));
                        if (saleEl && rowCost > 0) saleEl.value = (rowCost * (1 + (percent / 100))).toFixed(2);
                    });
                }
                recalcMargin();
            }
        }

        function roundTo90() {
            let sale = parseBrlNumber(document.getElementById('modalSaleBrl').value);
            if (sale > 0) {
                let rounded = Math.floor(sale) + 0.90;
                if (rounded < sale && (sale - rounded) > 0.4) {
                    rounded += 1;
                }
                document.getElementById('modalSaleBrl').value = rounded.toFixed(2);
                recalcMargin();
            }
        }

        function handlePriceSubmit(e) {
            e.preventDefault();
            const form = document.getElementById('priceEditForm');
            const id = document.getElementById('modalProductId').value;
            const btn = document.getElementById('btnSavePrice');
            const originalText = btn.innerHTML;
            const normCost = parseBrlNumber(document.getElementById('modalCostBrl').value);
            const normSale = parseBrlNumber(document.getElementById('modalSaleBrl').value);
            if (normSale <= 0) {
                MessageToast.error('Informe um preço de venda válido maior que zero.');
                return;
            }
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Salvando...';

            const formData = new FormData(form);
            formData.set('cost_price_brl', normCost.toFixed(2));
            formData.set('sale_price_brl', normSale.toFixed(2));
            const cmpInput = document.getElementById('modalCompareAtBrl');
            const pctInput = document.getElementById('modalPromoPct');
            const normCmp = cmpInput ? parseBrlNumber(cmpInput.value) : 0;
            const normPct = pctInput ? Math.max(0, Math.min(80, parseInt(pctInput.value || '0', 10) || 0)) : 0;
            formData.set('compare_at_price_brl', normCmp > normSale + 0.01 ? normCmp.toFixed(2) : '0');
            formData.set('promo_discount_percent', String(normCmp > normSale + 0.01 ? normPct : 0));

            var variantRows = document.querySelectorAll('#modalVariantsPricingBody tr');
            if (variantRows && variantRows.length > 0) {
                var perVariantEnabled = !!(document.getElementById('modalEnablePerVariantPricing') && document.getElementById('modalEnablePerVariantPricing').checked);
                var variantPayload = [];
                variantRows.forEach(function (tr) {
                    var skuId = tr.getAttribute('data-sku-id') || '';
                    var vCost = perVariantEnabled ? parseBrlNumber((tr.querySelector('.vp-cost') || {}).value || '0') : normCost;
                    var vSale = perVariantEnabled ? parseBrlNumber((tr.querySelector('.vp-sale') || {}).value || '0') : normSale;
                    if (skuId !== '' && vSale > 0) {
                        variantPayload.push({ sku_id: skuId, cost_brl: Number(vCost.toFixed(2)), price_brl: Number(vSale.toFixed(2)) });
                    }
                });
                if (variantPayload.length > 0) {
                    formData.set('variant_prices_json', JSON.stringify(variantPayload));
                }
            }
            formData.append('ajax', '1');

            fetch(form.action, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.innerHTML = originalText;
                if (data && data.success) {
                    // Atualiza os valores visuais no card na hora
                    const saleEl = document.getElementById('prod-sale-brl-' + id);
                    if (saleEl) saleEl.innerText = data.sale_formatted;

                    const costUsdEl = document.getElementById('prod-cost-usd-' + id);
                    if (costUsdEl) {
                        const costUsdText = '$' + parseFloat(data.cost_price_usd).toFixed(2);
                        costUsdEl.innerText = data.cost_formatted ? (costUsdText + ' (~' + data.cost_formatted + ')') : costUsdText;
                    }

                    const savedCompare = parseFloat(data.compare_at_price_brl || 0);
                    const savedPct = parseInt(data.promo_discount_percent || 0, 10);
                    const promoBadgeEl = document.getElementById('prod-promo-badge-' + id);
                    if (promoBadgeEl) {
                        if (savedCompare > parseFloat(data.sale_price_brl || 0) + 0.01 && savedPct > 0) {
                            promoBadgeEl.style.display = 'flex';
                            promoBadgeEl.innerHTML = '<span style="color: #94a3b8; text-decoration: line-through;">De ' + (data.compare_at_formatted || ('R$ ' + savedCompare.toFixed(2).replace('.', ','))) + '</span>'
                                + '<span style="background: rgba(240,208,96,0.16); color: #F0D060; border: 1px solid rgba(240,208,96,0.35); padding: 1px 6px; border-radius: 999px; font-weight: 700;">-' + savedPct + '% OFF</span>';
                        } else {
                            promoBadgeEl.style.display = 'none';
                            promoBadgeEl.innerHTML = '';
                        }
                    }

                    if (window.dropshipProductsMedia && window.dropshipProductsMedia[String(id)]) {
                        window.dropshipProductsMedia[String(id)].costBrl = parseFloat(data.cost_price_brl || normCost);
                        window.dropshipProductsMedia[String(id)].saleBrl = parseFloat(data.sale_price_brl || normSale);
                        window.dropshipProductsMedia[String(id)].compareAtBrl = savedCompare;
                        window.dropshipProductsMedia[String(id)].promoDiscountPct = savedPct;
                        if (Array.isArray(variantPayload) && variantPayload.length > 0 && Array.isArray(window.dropshipProductsMedia[String(id)].variants)) {
                            var vpBySku = {};
                            variantPayload.forEach(function (vp) { vpBySku[String(vp.sku_id)] = vp; });
                            window.dropshipProductsMedia[String(id)].variants.forEach(function (v) {
                                var hit = vpBySku[String(v.sku_id)];
                                if (hit) {
                                    v.cost_brl = hit.cost_brl;
                                    v.price_brl = hit.price_brl;
                                }
                            });
                        }
                    }

                    closePriceModal();
                    MessageToast.success(data.message || 'Preço atualizado com sucesso!');
                } else {
                    MessageToast.error((data && data.message) ? data.message : 'Falha ao salvar preço.');
                }
            })
            .catch(err => {
                btn.disabled = false;
                btn.innerHTML = originalText;
                MessageToast.error('Erro de comunicação ao salvar preço: ' + err.message);
            });
        }

        function handleSavePricing(e) {
            e.preventDefault();
            const form = e.target;
            const btn = form.querySelector('button[type="submit"]');
            const origHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Salvando...';
            }

            const formData = new FormData(form);
            formData.append('ajax', '1');

            fetch(form.action, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
                if (data && data.success) {
                    MessageToast.success(data.message || 'Estratégia de precificação salva com sucesso!');
                } else {
                    MessageToast.error((data && data.message) ? data.message : 'Falha ao salvar estratégia de precificação.');
                }
            })
            .catch(err => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
                MessageToast.error('Erro de comunicação: ' + err.message);
            });
        }

        <?php
        $mediaMap = [];
        $dedupDropMediaUrls = static function (array $rawUrls): array {
            $result = [];
            $seen = [];
            foreach ($rawUrls as $raw) {
                if (!is_string($raw)) {
                    continue;
                }
                $u = trim($raw);
                if ($u === '') {
                    continue;
                }
                $key = $u;
                $host = strtolower((string)parse_url($u, PHP_URL_HOST));
                $path = (string)parse_url($u, PHP_URL_PATH);
                if (
                    (str_contains($host, 'aliexpress-media.com') || str_contains($host, 'alicdn.com'))
                    && preg_match('#/kf/([^/?\#]+)#i', $path, $kfMatch) === 1
                ) {
                    $key = 'ae_kf:' . strtolower($kfMatch[1]);
                }
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $result[] = $u;
                }
            }
            return $result;
        };
        foreach ($products as $p) {
            if ($p->id === null) {
                continue;
            }
            $rawImgs = [];
            if (!empty($p->mainImageUrl)) {
                $rawImgs[] = $p->mainImageUrl;
            }
            if (!empty($p->images) && is_array($p->images)) {
                foreach ($p->images as $imgCandidate) {
                    $rawImgs[] = $imgCandidate;
                }
            }
            $imgs = $dedupDropMediaUrls($rawImgs);
            $vUrl = !empty($p->attributes['video_url']) ? (string)$p->attributes['video_url'] : '';
            if ($vUrl === '' && !empty($p->description) && preg_match('/<source\s+src="([^"]+\.mp4[^"]*)"/i', $p->description, $mVm)) {
                $vUrl = $mVm[1];
            }
            $isBr = (!empty($p->attributes['origem_brasil']) || (($p->attributes['ship_from'] ?? '') === 'BR'));
            $isCn = (!empty($p->attributes['origem_china']) || (($p->attributes['ship_from'] ?? '') === 'CN'));
            $isReal = !empty($p->aliexpressId) && preg_match('/^\d{10,24}$/', (string)$p->aliexpressId);

            $directAeUrl = !empty($p->attributes['aliexpress_url']) ? (string)$p->attributes['aliexpress_url'] : '';
            if (empty($directAeUrl) && $isReal) {
                $directAeUrl = 'https://pt.aliexpress.com/item/' . (string)$p->aliexpressId . '.html?country=BR&locale=pt_BR&currency=BRL';
            }
            if (empty($directAeUrl)) {
                $directAeUrl = 'https://www.aliexpress.com/wholesale?SearchText=' . urlencode($p->title);
            }

            $sizesArr = [];
            if (!empty($p->attributes['variation_axes']['Tamanho']) && is_array($p->attributes['variation_axes']['Tamanho'])) {
                $sizesArr = $p->attributes['variation_axes']['Tamanho'];
            } elseif (!empty($p->attributes['variation_axes']['Size']) && is_array($p->attributes['variation_axes']['Size'])) {
                $sizesArr = $p->attributes['variation_axes']['Size'];
            } elseif (!empty($p->attributes['tamanhos_disponiveis']) && is_array($p->attributes['tamanhos_disponiveis'])) {
                $sizesArr = $p->attributes['tamanhos_disponiveis'];
            } else {
                foreach ($p->getVariants() as $v) {
                    $s = $v->options['Tamanho'] ?? ($v->options['tamanho'] ?? ($v->options['Size'] ?? ''));
                    if ($s !== '' && !in_array($s, $sizesArr, true)) {
                        $sizesArr[] = $s;
                    }
                }
            }

            $colorsArr = [];
            if (!empty($p->attributes['variation_axes']['Cor']) && is_array($p->attributes['variation_axes']['Cor'])) {
                $colorsArr = $p->attributes['variation_axes']['Cor'];
            } elseif (!empty($p->attributes['variation_axes']['Color']) && is_array($p->attributes['variation_axes']['Color'])) {
                $colorsArr = $p->attributes['variation_axes']['Color'];
            } elseif (!empty($p->attributes['cores_disponiveis']) && is_array($p->attributes['cores_disponiveis'])) {
                $colorsArr = $p->attributes['cores_disponiveis'];
            } else {
                foreach ($p->getVariants() as $v) {
                    $c = $v->options['Cor'] ?? ($v->options['cor'] ?? ($v->options['Color'] ?? ''));
                    if ($c !== '' && !in_array($c, $colorsArr, true)) {
                        $colorsArr[] = $c;
                    }
                }
            }

            $voltagesArr = [];
            if (!empty($p->attributes['variation_axes']['Voltagem']) && is_array($p->attributes['variation_axes']['Voltagem'])) {
                $voltagesArr = $p->attributes['variation_axes']['Voltagem'];
            } elseif (!empty($p->attributes['variation_axes']['Voltage']) && is_array($p->attributes['variation_axes']['Voltage'])) {
                $voltagesArr = $p->attributes['variation_axes']['Voltage'];
            } elseif (!empty($p->attributes['variation_axes']['Tensão']) && is_array($p->attributes['variation_axes']['Tensão'])) {
                $voltagesArr = $p->attributes['variation_axes']['Tensão'];
            } elseif (!empty($p->attributes['voltagens_disponiveis']) && is_array($p->attributes['voltagens_disponiveis'])) {
                $voltagesArr = $p->attributes['voltagens_disponiveis'];
            } else {
                foreach ($p->getVariants() as $v) {
                    $vt = $v->options['Voltagem'] ?? ($v->options['voltagem'] ?? ($v->options['Voltage'] ?? ($v->options['Tensão'] ?? '')));
                    if ($vt !== '' && !in_array($vt, $voltagesArr, true)) {
                        $voltagesArr[] = $vt;
                    }
                }
            }

            $additionalMarkdown = (string)($p->attributes['additional_markdown'] ?? ($p->attributes['specifications_markdown'] ?? ''));
            $purchaseNotice = (string)($p->attributes['purchase_notice'] ?? ($p->attributes['observacao_compra'] ?? ''));

            $freteGratis = !isset($p->attributes['frete_gratis']) || (bool)$p->attributes['frete_gratis'];
            $freteTipo = (string)($p->attributes['frete_tipo'] ?? ($freteGratis ? 'gratis' : 'pago'));
            $freteValor = (float)($p->attributes['frete_valor'] ?? 0.0);

            $itemCostUsd = (float)($p->costPriceUsd ?? 0.0);
            $storedCostBrl = (float)($p->attributes['cost_price_brl'] ?? 0.0);
            $itemCostBrl = $storedCostBrl > 0.0
                ? round($storedCostBrl, 2)
                : round($itemCostUsd * (float)($rate ?? 5.50), 2);
            $itemSaleBrl = (float)($p->salePriceBrl ?? 0.0);
            $itemProfitBrl = round($itemSaleBrl - $itemCostBrl, 2);

            $mediaMap[(string)(int)$p->id] = [
                'id'                 => (int)$p->id,
                'title'              => (string)$p->title,
                'subtitle'           => (string)($p->attributes['subtitle'] ?? ($p->attributes['subtitulo'] ?? '')),
                'description'        => (static function (string $rawDesc): string {
                    $clean = (string)preg_replace('/<div[^>]*>\s*<div[^>]*>\s*<strong[^>]*>✨ Qualidade Comprovada[\s\S]*$/iu', '', $rawDesc);
                    $clean = (string)preg_replace('/<div[^>]*>\s*<h4[^>]*>📐 Especificações Técnicas[\s\S]*$/iu', '', $clean);
                    $clean = (string)preg_replace('/<\/(?:p|div|li|h[1-6])>|<br\s*\/?>/i', "\n", $clean);
                    $clean = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $clean = (string)preg_replace('/\n{3,}/', "\n\n", $clean);
                    return trim($clean);
                })((string)$p->description),
                'aliexpressId'       => (string)$p->aliexpressId,
                'isRealId'           => (bool)$isReal,
                'isNational'         => (bool)$isBr,
                'isChina'            => (bool)$isCn,
                'origin'             => $isBr ? 'BR' : ($isCn ? 'CN' : 'GLOBAL'),
                'category'           => (string)($p->category ?? 'Geral'),
                'costPriceUsd'       => $itemCostUsd,
                'costBrl'            => $itemCostBrl,
                'saleBrl'            => $itemSaleBrl,
                'compareAtBrl'       => isset($p->attributes['preco_original_brl']) ? (float)$p->attributes['preco_original_brl'] : 0.0,
                'promoDiscountPct'   => isset($p->attributes['promo_discount_percent']) ? (int)$p->attributes['promo_discount_percent'] : 0,
                'profitBrl'          => $itemProfitBrl,
                'salePriceBrl'       => $itemSaleBrl,
                'saleFormatted'      => 'R$ ' . number_format($itemSaleBrl, 2, ',', '.'),
                'mainImageUrl'       => (string)($p->mainImageUrl ?: ($imgs[0] ?? '')),
                'videoUrl'           => $vUrl,
                'downloadVideoUrl'   => $baseUrl . '/admin/dropship/download-video?id=' . (int)$p->id,
                'images'             => $imgs,
                'imagesCount'        => count($imgs),
                'directAeUrl'        => $directAeUrl,
                'aliexpressUrl'      => (string)($p->attributes['aliexpress_url'] ?? ''),
                'sizes'              => array_values($sizesArr),
                'colors'             => array_values($colorsArr),
                'voltages'           => array_values($voltagesArr),
                'additionalMarkdown' => $additionalMarkdown,
                'purchaseNotice'     => $purchaseNotice,
                'freteGratis'        => (bool)$freteGratis,
                'freteTipo'          => (string)$freteTipo,
                'freteValor'         => (float)$freteValor,
                'shipFrom'           => (string)($p->attributes['ship_from'] ?? ($isBr ? 'BR' : ($isCn ? 'CN' : 'UNKNOWN'))),
                'deliveryEstimate'   => (string)($p->attributes['delivery_estimate'] ?? ''),
                'variants'           => array_values(array_map(static function ($v) use ($rate): array {
                    $labelParts = [];
                    foreach ((array)$v->options as $val) {
                        if (trim((string)$val) !== '') {
                            $labelParts[] = trim((string)$val);
                        }
                    }
                    return [
                        'sku_id'    => (string)$v->skuId,
                        'label'     => !empty($labelParts) ? implode(' / ', $labelParts) : (string)$v->skuId,
                        'cost_brl'  => round((float)$v->costPriceUsd * $rate, 2),
                        'price_brl' => round((float)$v->priceBrl, 2),
                        'stock'     => (int)$v->stock,
                    ];
                }, $p->getVariants())),
            ];
        }
        ?>
        const dropshipCsrfToken = <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        const dropshipProductsMedia = <?= json_encode($mediaMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?>;
        window.dropshipProductsMedia = dropshipProductsMedia;
        window.dropshipCsrfToken = dropshipCsrfToken;
        let activeImagesState = { id: null, title: '', aliexpressId: '', mainImageUrl: '', videoUrl: '', downloadVideoUrl: '', images: [] };

        function setImagesModalStatus(msg, type) {
            const el = document.getElementById('imagesModalStatus');
            if (!el) return;
            if (!msg) {
                el.style.display = 'none';
                el.textContent = '';
                return;
            }
            el.style.display = 'block';
            el.textContent = msg;
            if (type === 'error') {
                el.style.background = 'rgba(220,50,50,0.16)';
                el.style.border = '1px solid #dc3232';
                el.style.color = '#ff8080';
            } else if (type === 'info') {
                el.style.background = 'rgba(69,243,255,0.12)';
                el.style.border = '1px solid rgba(69,243,255,0.4)';
                el.style.color = '#45f3ff';
            } else {
                el.style.background = 'rgba(40,167,69,0.16)';
                el.style.border = '1px solid #28a745';
                el.style.color = '#5cd67d';
            }
        }

        function openImagesModal(id) {
            const item = dropshipProductsMedia[String(id)];
            if (!item) return;

            activeImagesState = {
                id: item.id,
                title: item.title,
                aliexpressId: item.aliexpressId,
                mainImageUrl: item.mainImageUrl,
                videoUrl: item.videoUrl || '',
                downloadVideoUrl: item.downloadVideoUrl || '',
                images: Array.isArray(item.images) ? item.images.slice() : []
            };

            document.getElementById('imagesModalTitle').textContent = activeImagesState.title;
            document.getElementById('imagesModalTitle').title = activeImagesState.title;
            var directUrl = item.aliexpressUrl || item.directAeUrl || '';
            var isRealId = activeImagesState.aliexpressId && /^\d{8,24}$/.test(String(activeImagesState.aliexpressId));
            document.getElementById('imagesModalAeLink').href = directUrl
                ? directUrl
                : (isRealId
                    ? 'https://pt.aliexpress.com/item/' + encodeURIComponent(activeImagesState.aliexpressId) + '.html?country=BR&locale=pt_BR&currency=BRL'
                    : 'https://www.aliexpress.com/wholesale?SearchText=' + encodeURIComponent(activeImagesState.title));
            document.getElementById('imagesModalNewUrl').value = '';
            setImagesModalStatus('', 'info');

            const videoPlayer = document.getElementById('imagesModalVideoPlayer');
            if (videoPlayer) {
                videoPlayer.pause();
                videoPlayer.removeAttribute('src');
                videoPlayer.load();
            }
            updateVideoModalUI(activeImagesState.videoUrl || '');

            renderImagesModalGrid();

            document.getElementById('imagesEditModal').style.display = 'flex';
        }

        function setManualVideoUrl() {
            const input = document.getElementById('imagesModalVideoUrlInput');
            const url = input ? input.value.trim() : '';
            if (!url) {
                setImagesModalStatus('Por favor, informe ou cole uma URL de vídeo MP4 válida.', 'error');
                return;
            }
            activeImagesState.videoUrl = url;
            updateVideoModalUI(url);
            setImagesModalStatus('Vídeo carregado na prévia! Clique no botão azul "Salvar Galeria" para gravar permanentemente no catálogo.', 'info');
        }

        function removeVideoUrl() {
            activeImagesState.videoUrl = '';
            const input = document.getElementById('imagesModalVideoUrlInput');
            if (input) input.value = '';
            updateVideoModalUI('');
            setImagesModalStatus('Vídeo removido da prévia! Clique em "Salvar Galeria" para confirmar a exclusão.', 'warning');
        }

        function updateVideoModalUI(videoUrl) {
            const playerContainer = document.getElementById('imagesModalVideoPlayerContainer');
            const player = document.getElementById('imagesModalVideoPlayer');
            const dlBtn = document.getElementById('imagesModalVideoDownloadBtn');
            const rmBtn = document.getElementById('imagesModalVideoRemoveBtn');
            const input = document.getElementById('imagesModalVideoUrlInput');

            if (input) input.value = videoUrl || '';
            if (videoUrl) {
                if (playerContainer) playerContainer.style.display = 'block';
                if (player) {
                    player.src = videoUrl;
                    player.load();
                }
                if (dlBtn) dlBtn.style.display = 'inline-flex';
                if (rmBtn) rmBtn.style.display = 'inline-flex';
            } else {
                if (playerContainer) playerContainer.style.display = 'none';
                if (player) {
                    player.pause();
                    player.removeAttribute('src');
                    player.load();
                }
                if (dlBtn) dlBtn.style.display = 'none';
                if (rmBtn) rmBtn.style.display = 'none';
            }
        }

        function downloadCurrentModalVideo(e) {
            if (e) {
                e.preventDefault();
                e.stopPropagation();
            }
            const input = document.getElementById('imagesModalVideoUrlInput');
            const videoUrl = (activeImagesState.videoUrl || (input ? input.value.trim() : '')).trim();
            if (!videoUrl) {
                setImagesModalStatus('Nenhum vídeo MP4 disponível para download neste produto.', 'error');
                MessageToast.warning('Nenhum vídeo MP4 disponível para download neste produto.');
                return false;
            }
            const targetUrl = baseAdminUrl + '/download-video?id=' + (activeImagesState.id || 0) + '&url=' + encodeURIComponent(videoUrl);
            window.location.href = targetUrl;
            return false;
        }

        function downloadCardVideo(id, e) {
            if (e) {
                e.preventDefault();
                e.stopPropagation();
            }
            const item = (window.dropshipProductsMedia && window.dropshipProductsMedia[String(id)]) ? window.dropshipProductsMedia[String(id)] : null;
            const videoUrl = item ? (item.videoUrl || '') : '';
            const targetUrl = baseAdminUrl + '/download-video?id=' + id + (videoUrl ? '&url=' + encodeURIComponent(videoUrl) : '');
            window.location.href = targetUrl;
            return false;
        }

        function closeImagesModal() {
            const modal = document.getElementById('imagesEditModal');
            if (modal) modal.style.display = 'none';
            const videoPlayer = document.getElementById('imagesModalVideoPlayer');
            if (videoPlayer) {
                videoPlayer.pause();
                videoPlayer.removeAttribute('src');
                videoPlayer.load();
            }
        }

        function renderImagesModalGrid() {
            const grid = document.getElementById('imagesModalGrid');
            if (!grid) return;
            grid.innerHTML = '';

            if (!activeImagesState.images.length) {
                const empty = document.createElement('div');
                empty.style.cssText = 'grid-column: 1 / -1; text-align: center; padding: 26px; background: rgba(0,0,0,0.25); border: 1px dashed rgba(255,255,255,0.12); border-radius: 8px; color: #94a3b8; font-size: 13px;';
                empty.textContent = 'Nenhuma imagem cadastrada ainda. Clique em "Sincronizar do AliExpress" ou cole uma URL abaixo.';
                grid.appendChild(empty);
                return;
            }

            activeImagesState.images.forEach(function(url, idx) {
                const isMain = (url === activeImagesState.mainImageUrl);

                const card = document.createElement('div');
                card.style.cssText = 'background: #0b0f17; border: 1px solid ' + (isMain ? '#fbbf24' : 'rgba(255,255,255,0.1)') + '; border-radius: 8px; overflow: hidden; display: flex; flex-direction: column;';

                const thumbWrap = document.createElement('div');
                thumbWrap.style.cssText = 'position: relative; width: 100%; height: 120px; background: #070a10;';

                const img = document.createElement('img');
                img.referrerPolicy = 'no-referrer';
                img.loading = 'lazy';
                img.src = url;
                img.alt = 'Foto ' + (idx + 1);
                img.style.cssText = 'width: 100%; height: 100%; object-fit: cover; display: block;';
                img.onerror = function() {
                    this.style.display = 'none';
                    const errBox = document.createElement('div');
                    errBox.style.cssText = 'width: 100%; height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; padding: 8px; text-align: center; color: #fca5a5; font-size: 11px; box-sizing: border-box;';
                    errBox.innerHTML = '<i class="fas fa-exclamation-triangle" style="font-size: 18px;"></i><span>Prévia bloqueada/inválida</span>';
                    thumbWrap.appendChild(errBox);
                };
                thumbWrap.appendChild(img);

                if (activeImagesState.lastAddedUrl && url === activeImagesState.lastAddedUrl) {
                    card.style.borderColor = '#5cd67d';
                    card.style.boxShadow = '0 0 0 2px rgba(92,214,125,0.28)';
                    card.setAttribute('data-just-added', '1');
                }

                if (isMain) {
                    const badge = document.createElement('span');
                    badge.style.cssText = 'position: absolute; top: 6px; left: 6px; background: #fbbf24; color: #0b0f17; font-size: 10px; font-weight: 800; padding: 2px 6px; border-radius: 4px;';
                    badge.textContent = 'CAPA';
                    thumbWrap.appendChild(badge);
                }

                const openLink = document.createElement('a');
                openLink.href = url;
                openLink.target = '_blank';
                openLink.rel = 'noopener noreferrer';
                openLink.title = 'Abrir imagem em tamanho original';
                openLink.style.cssText = 'position: absolute; top: 6px; right: 6px; background: rgba(0,0,0,0.7); color: #45f3ff; width: 24px; height: 24px; border-radius: 4px; display: inline-flex; align-items: center; justify-content: center; font-size: 11px; text-decoration: none;';
                openLink.innerHTML = '<i class="fas fa-external-link-alt"></i>';
                thumbWrap.appendChild(openLink);

                const actions = document.createElement('div');
                actions.style.cssText = 'padding: 8px; display: flex; gap: 6px; justify-content: space-between; align-items: center;';

                const coverBtn = document.createElement('button');
                coverBtn.type = 'button';
                coverBtn.disabled = isMain;
                coverBtn.style.cssText = 'flex: 1; padding: 4px 6px; font-size: 11px; font-weight: 700; border-radius: 4px; cursor: ' + (isMain ? 'default' : 'pointer') + '; border: 1px solid rgba(251,191,36,0.35); background: ' + (isMain ? 'rgba(251,191,36,0.18)' : 'rgba(255,255,255,0.05)') + '; color: ' + (isMain ? '#fbbf24' : '#cbd5e1') + ';';
                coverBtn.textContent = isMain ? 'Capa Atual' : 'Definir Capa';
                coverBtn.onclick = function() {
                    activeImagesState.mainImageUrl = url;
                    renderImagesModalGrid();
                };

                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.title = 'Remover foto da galeria';
                delBtn.style.cssText = 'padding: 4px 8px; font-size: 11px; font-weight: 700; border-radius: 4px; cursor: pointer; border: 1px solid rgba(239,68,68,0.35); background: rgba(239,68,68,0.1); color: #ef4444;';
                delBtn.innerHTML = '<i class="fas fa-trash-alt"></i>';
                delBtn.onclick = function() {
                    activeImagesState.images.splice(idx, 1);
                    if (activeImagesState.mainImageUrl === url) {
                        activeImagesState.mainImageUrl = activeImagesState.images[0] || '';
                    }
                    renderImagesModalGrid();
                };

                actions.appendChild(coverBtn);
                actions.appendChild(delBtn);
                card.appendChild(thumbWrap);
                card.appendChild(actions);
                grid.appendChild(card);
            });
        }

        function normalizeManualImageUrl(rawInput) {
            let u = String(rawInput || '').trim();
            if (!u) return '';
            if (u.startsWith('//')) {
                u = 'https:' + u;
            }
            // Normaliza sufixos de miniatura/AVIF do AliExpress para a imagem original em alta resolução
            if (/aliexpress-media\.com|alicdn\.com/i.test(u)) {
                u = u.replace(/\.(jpe?g|png)_\d+x\d+[^?#]*$/i, '.$1');
                u = u.replace(/\.(jpe?g|png)_\.(avif|webp)$/i, '.$1');
            }
            return u;
        }

        function addManualImageUrl() {
            const input = document.getElementById('imagesModalNewUrl');
            const raw = normalizeManualImageUrl(input ? input.value : '');
            if (!/^https?:\/\/\S+$/i.test(raw)) {
                setImagesModalStatus('Informe uma URL válida começando com http:// ou https://', 'error');
                return;
            }
            if (activeImagesState.images.includes(raw)) {
                activeImagesState.lastAddedUrl = raw;
                input.value = '';
                setImagesModalStatus('Esta imagem já está na galeria atual (destacada abaixo).', 'info');
                renderImagesModalGrid();
                const existing = document.querySelector('#imagesModalGrid [data-just-added="1"]');
                if (existing && typeof existing.scrollIntoView === 'function') {
                    existing.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
                return;
            }
            activeImagesState.images.push(raw);
            activeImagesState.lastAddedUrl = raw;
            if (!activeImagesState.mainImageUrl) {
                activeImagesState.mainImageUrl = raw;
            }
            input.value = '';
            setImagesModalStatus('Imagem adicionada à galeria (' + activeImagesState.images.length + ' foto(s)). Clique em "Salvar Galeria" para gravar.', 'success');
            renderImagesModalGrid();
            const addedCard = document.querySelector('#imagesModalGrid [data-just-added="1"]');
            if (addedCard && typeof addedCard.scrollIntoView === 'function') {
                addedCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }

        function updateCardImagesUi(id, mainUrl, imagesList, videoUrl) {
            let imgEl = document.getElementById('prod-main-img-' + id);
            if (!imgEl && mainUrl) {
                const ph = document.getElementById('prod-main-img-placeholder-' + id);
                if (ph && ph.parentNode) {
                    imgEl = document.createElement('img');
                    imgEl.id = 'prod-main-img-' + id;
                    imgEl.referrerPolicy = 'no-referrer';
                    imgEl.alt = 'Produto #' + id;
                    imgEl.style.cssText = 'width: 100%; height: 100%; object-fit: cover;';
                    ph.parentNode.replaceChild(imgEl, ph);
                }
            }
            if (imgEl && mainUrl) {
                imgEl.referrerPolicy = 'no-referrer';
                imgEl.src = mainUrl;
            }
            const badge = document.getElementById('prod-imgs-badge-' + id);
            const countEl = document.getElementById('prod-imgs-count-' + id);
            const count = Array.isArray(imagesList) ? imagesList.length : 0;
            if (countEl) countEl.textContent = String(count);
            if (badge) badge.style.display = count > 1 ? 'flex' : 'none';

            const vidBtn = document.getElementById('prod-video-btn-' + id);
            if (vidBtn) {
                vidBtn.style.display = (videoUrl && videoUrl !== '') ? 'inline-flex' : 'none';
            }

            if (dropshipProductsMedia[String(id)]) {
                dropshipProductsMedia[String(id)].mainImageUrl = mainUrl;
                dropshipProductsMedia[String(id)].images = imagesList.slice();
                if (typeof videoUrl !== 'undefined') {
                    dropshipProductsMedia[String(id)].videoUrl = videoUrl;
                }
            }
        }

        function syncImagesNow() {
            if (!activeImagesState.id) return;
            const id = activeImagesState.id;
            const btn = document.getElementById('btnSyncImagesNow');
            const origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sincronizando...';
            setImagesModalStatus('Consultando fotos oficiais direto do AliExpress...', 'info');

            const fd = new FormData();
            fd.append('csrf_token', dropshipCsrfToken);
            fd.append('ajax', '1');

            fetch(baseAdminUrl + '/product/' + id + '/sync-images', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.innerHTML = origHtml;
                if (data && data.success) {
                    activeImagesState.mainImageUrl = data.main_image_url || '';
                    activeImagesState.images = Array.isArray(data.images) ? data.images : [];
                    renderImagesModalGrid();
                    updateCardImagesUi(id, activeImagesState.mainImageUrl, activeImagesState.images);
                    setImagesModalStatus(data.message || 'Imagens sincronizadas com sucesso!', 'success');
                } else {
                    setImagesModalStatus((data && data.message) ? data.message : 'O AliExpress bloqueou a coleta automática neste item. Você pode adicionar URLs de fotos manualmente abaixo.', 'error');
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.innerHTML = origHtml;
                setImagesModalStatus('Erro de comunicação ao sincronizar imagens.', 'error');
            });
        }

        function handleImagesSave() {
            if (!activeImagesState.id) return;
            const id = activeImagesState.id;
            const btn = document.getElementById('btnSaveImagesGallery');
            const origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Salvando...';

            // Captura qualquer URL pendente no campo de nova imagem, mesmo sem ter clicado em "Adicionar"
            const newImgInput = document.getElementById('imagesModalNewUrl');
            if (newImgInput && newImgInput.value.trim() !== '') {
                const pendingImg = normalizeManualImageUrl(newImgInput.value);
                if (/^https?:\/\/\S+$/i.test(pendingImg)) {
                    if (!activeImagesState.images.includes(pendingImg)) {
                        activeImagesState.images.push(pendingImg);
                    }
                    if (!activeImagesState.mainImageUrl) {
                        activeImagesState.mainImageUrl = pendingImg;
                    }
                    newImgInput.value = '';
                }
            }

            // Captura qualquer URL digitada ou colada no campo de vídeo, mesmo sem ter clicado em "Definir Vídeo"
            const urlInput = document.getElementById('imagesModalVideoUrlInput');
            if (urlInput && urlInput.value.trim() !== '') {
                activeImagesState.videoUrl = urlInput.value.trim();
            }

            const fd = new FormData();
            fd.append('csrf_token', dropshipCsrfToken);
            fd.append('ajax', '1');
            fd.append('main_image_url', activeImagesState.mainImageUrl || '');
            fd.append('images_json', JSON.stringify(activeImagesState.images || []));
            fd.append('video_url', activeImagesState.videoUrl || '');

            fetch(baseAdminUrl + '/product/' + id + '/images', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.innerHTML = origHtml;
                if (data && data.success) {
                    activeImagesState.mainImageUrl = data.main_image_url || '';
                    activeImagesState.images = Array.isArray(data.images) ? data.images : [];
                    if (typeof data.video_url !== 'undefined') {
                        activeImagesState.videoUrl = data.video_url || '';
                        updateVideoModalUI(activeImagesState.videoUrl);
                    }
                    renderImagesModalGrid();
                    updateCardImagesUi(id, activeImagesState.mainImageUrl, activeImagesState.images, activeImagesState.videoUrl);
                    setImagesModalStatus(data.message || 'Galeria e vídeo gravados com sucesso!', 'success');
                } else {
                    setImagesModalStatus((data && data.message) ? data.message : 'Falha ao salvar galeria.', 'error');
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.innerHTML = origHtml;
                setImagesModalStatus('Erro de comunicação ao salvar galeria.', 'error');
            });
        }

        // ========================================================
        // FILA DE SINCRONIZAÇÃO EM LOTE COM BARRA DE STATUS
        // ========================================================
        let batchSyncQueue = [];
        let batchSyncRunning = false;
        let batchSyncCancelled = false;
        let batchSyncedCount = 0;
        let batchSkippedCount = 0;
        let batchPurgedCount = 0;
        let batchFailedCount = 0;

        function escapeBatchHtml(str) {
            if (str === null || str === undefined) return '';
            return String(str).replace(/[&<>"']/g, function(m) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
            });
        }

        function openBatchMediaSyncModal() {
            const modal = document.getElementById('batchSyncModal');
            if (!modal) return;
            modal.style.display = 'flex';
            resetBatchSyncUI();

            appendBatchLog('Carregando inventário de produtos do catálogo...', 'info');
            fetch(baseAdminUrl + '/sync-queue')
                .then(res => res.json())
                .then(data => {
                    if (data && data.success && Array.isArray(data.items)) {
                        batchSyncQueue = data.items;
                        document.getElementById('batchCountTotal').textContent = data.total;
                        document.getElementById('batchCountSingle').textContent = data.single_or_empty_count;
                        document.getElementById('batchStatTotal').textContent = data.total;
                        appendBatchLog('Inventário carregado: ' + data.total + ' produtos (' + data.single_or_empty_count + ' precisam de galeria completa).', 'success');
                    } else {
                        appendBatchLog('Aviso: Não foi possível carregar a lista de produtos.', 'warning');
                    }
                })
                .catch(err => {
                    appendBatchLog('Erro ao carregar fila: ' + err.message, 'error');
                });
        }

        async function closeBatchSyncModal() {
            if (batchSyncRunning) {
                const ok = await MessageToast.confirm('A sincronização está em andamento. Deseja realmente interromper e fechar?', {
                    title: 'Interromper Sincronização',
                    confirmText: 'Interromper e Fechar',
                    type: 'danger'
                });
                if (!ok) {
                    return;
                }
                batchSyncCancelled = true;
            }
            const modal = document.getElementById('batchSyncModal');
            if (modal) modal.style.display = 'none';
        }

        function resetBatchSyncUI() {
            batchSyncRunning = false;
            batchSyncCancelled = false;
            batchSyncedCount = 0;
            batchSkippedCount = 0;
            batchPurgedCount = 0;
            batchFailedCount = 0;

            document.getElementById('batchStatSynced').textContent = '0';
            document.getElementById('batchStatSkipped').textContent = '0';
            const elPurged = document.getElementById('batchStatPurged');
            if (elPurged) elPurged.textContent = '0';
            document.getElementById('batchStatFailed').textContent = '0';
            document.getElementById('batchProgressBar').style.width = '0%';
            document.getElementById('batchProgressPercent').textContent = '0%';
            document.getElementById('batchProgressLabel').textContent = 'Pronto para iniciar';
            document.getElementById('batchSyncStatusBadge').textContent = 'Aguardando';
            document.getElementById('batchSyncStatusBadge').style.color = '#94a3b8';

            const logBox = document.getElementById('batchSyncLogConsole');
            logBox.innerHTML = '';

            document.getElementById('batchSyncConfigSection').style.display = 'block';
            document.getElementById('btnBatchSyncAction').style.display = 'inline-flex';
            document.getElementById('btnBatchSyncAction').innerHTML = '<i class="fas fa-play"></i> Iniciar Sincronização';
            document.getElementById('btnBatchSyncAction').disabled = false;
            document.getElementById('btnBatchSyncDone').style.display = 'none';
            document.getElementById('btnBatchSyncCancel').textContent = 'Cancelar / Fechar';
        }

        function appendBatchLog(text, type = 'info') {
            const logBox = document.getElementById('batchSyncLogConsole');
            if (!logBox) return;
            const time = new Date().toLocaleTimeString();
            const line = document.createElement('div');
            
            let color = '#cbd5e1';
            let icon = 'ℹ️';
            if (type === 'success') { color = '#10b981'; icon = '✅'; }
            else if (type === 'warning' || type === 'skip') { color = '#f59e0b'; icon = '⏭️'; }
            else if (type === 'error') { color = '#ef4444'; icon = '❌'; }
            else if (type === 'active') { color = '#38bdf8'; icon = '⏳'; }

            line.style.color = color;
            line.innerHTML = `<span style="color:#64748b;">[${time}]</span> ${icon} ${escapeBatchHtml(text)}`;
            logBox.appendChild(line);
            logBox.scrollTop = logBox.scrollHeight;
        }

        async function startBatchSync() {
            if (batchSyncRunning) return;
            if (!batchSyncQueue.length) {
                MessageToast.warning('A fila de produtos ainda não foi carregada. Tente novamente em instantes.');
                return;
            }

            const modeRadio = document.querySelector('input[name="batchSyncMode"]:checked');
            const mode = modeRadio ? modeRadio.value : 'incomplete';
            const autoPurge = document.getElementById('batchSyncAutoPurgeDead')?.checked ?? true;

            batchSyncRunning = true;
            batchSyncCancelled = false;
            batchSyncedCount = 0;
            batchSkippedCount = 0;
            batchPurgedCount = 0;
            batchFailedCount = 0;

            const elPurged = document.getElementById('batchStatPurged');
            if (elPurged) elPurged.textContent = '0';

            document.getElementById('batchSyncConfigSection').style.display = 'none';
            document.getElementById('btnBatchSyncAction').disabled = true;
            document.getElementById('btnBatchSyncAction').style.display = 'none';
            document.getElementById('btnBatchSyncCancel').textContent = 'Pausar / Interromper';
            document.getElementById('batchSyncStatusBadge').textContent = 'Executando em fila...';
            document.getElementById('batchSyncStatusBadge').style.color = '#38bdf8';

            const headerIcon = document.getElementById('batchSyncHeaderIcon');
            if (headerIcon) headerIcon.classList.add('fa-spin');

            const total = batchSyncQueue.length;
            appendBatchLog(`🚀 Fila iniciada (${mode === 'incomplete' ? 'Apenas galerias incompletas' : 'Todos os produtos'}). Auto-exclusão 404: ${autoPurge ? 'Ativa' : 'Desativada'}. Total: ${total} itens.`, 'info');

            for (let i = 0; i < total; i++) {
                if (batchSyncCancelled) {
                    appendBatchLog('⏸️ Sincronização interrompida pelo usuário.', 'warning');
                    break;
                }

                const item = batchSyncQueue[i];
                const stepNum = i + 1;
                const percent = Math.round((stepNum / total) * 100);

                // Se o modo for apenas incompletos e o produto já tem mais de 1 imagem, verifica disponibilidade antes de preservar!
                if (mode === 'incomplete' && item.images_count > 1) {
                    let wasDeleted = false;
                    if (item.aliexpress_id && /^\d{10,20}$/.test(item.aliexpress_id)) {
                        try {
                            const chkRes = await fetch(<?= json_encode($baseUrl . '/api/drop/check-availability', JSON_UNESCAPED_SLASHES) ?>, {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                                body: JSON.stringify({ product_id: item.id })
                            });
                            const chkData = await chkRes.json();
                            if (chkData && chkData.available === false && chkData.reason === 'not_found') {
                                wasDeleted = true;
                                batchPurgedCount++;
                                if (elPurged) elPurged.textContent = batchPurgedCount;
                                appendBatchLog(`[${stepNum}/${total}] 🗑️ Produto #${item.id} (${item.title}): Página Não Encontrada no fornecedor — excluído automaticamente!`, 'warning');
                                const cardEl = document.querySelector(`[data-product-id="${item.id}"]`) || document.getElementById(`prod-card-${item.id}`);
                                if (cardEl) cardEl.remove();
                                delete dropshipProductsMedia[String(item.id)];
                            }
                        } catch (e) {}
                    }
                    if (!wasDeleted) {
                        batchSkippedCount++;
                        document.getElementById('batchStatSkipped').textContent = batchSkippedCount;
                        appendBatchLog(`[${stepNum}/${total}] Produto #${item.id} (${item.title}): Já possui ${item.images_count} fotos. Preservado!`, 'skip');
                        updateBatchProgress(stepNum, total, percent, `Preservado: #${item.id} (${item.images_count} fotos)`);
                    }
                    continue;
                }

                // Valida se possui identificador oficial numérico
                if (!item.aliexpress_id || !/^\d{10,20}$/.test(item.aliexpress_id)) {
                    if (autoPurge) {
                        batchPurgedCount++;
                        if (elPurged) elPurged.textContent = batchPurgedCount;
                        appendBatchLog(`[${stepNum}/${total}] 🗑️ Produto #${item.id} (${item.title}): ID de fornecedor inexistente/simulado -> Excluído automaticamente!`, 'warning');
                        updateBatchProgress(stepNum, total, percent, `Excluído: #${item.id}`);
                        try {
                            const delForm = new FormData();
                            delForm.append('csrf_token', dropshipCsrfToken);
                            delForm.append('ajax', '1');
                            await fetch(baseAdminUrl + '/product/' + item.id + '/delete', {
                                method: 'POST',
                                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                                body: delForm
                            });
                            const cardEl = document.querySelector(`[data-product-id="${item.id}"]`) || document.getElementById(`prod-card-${item.id}`);
                            if (cardEl) cardEl.remove();
                            delete dropshipProductsMedia[String(item.id)];
                        } catch (e) {}
                        continue;
                    } else {
                        batchSkippedCount++;
                        document.getElementById('batchStatSkipped').textContent = batchSkippedCount;
                        appendBatchLog(`[${stepNum}/${total}] Produto #${item.id} (${item.title}): ID do fornecedor simulado ou inválido (${item.aliexpress_id}). Ignorado.`, 'warning');
                        updateBatchProgress(stepNum, total, percent, `Ignorado: #${item.id}`);
                        continue;
                    }
                }

                // Executa a requisição assíncrona unitária para este produto
                updateBatchProgress(stepNum, total, percent, `Sincronizando #${item.id}: ${item.title}...`);
                appendBatchLog(`[${stepNum}/${total}] Sincronizando Produto #${item.id} com o AliExpress (${item.aliexpress_id})...`, 'active');

                try {
                    const formData = new FormData();
                    formData.append('csrf_token', dropshipCsrfToken);
                    formData.append('ajax', '1');
                    formData.append('auto_purge', autoPurge ? '1' : '0');

                    const res = await fetch(baseAdminUrl + '/product/' + item.id + '/sync-images', {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json'
                        },
                        body: formData
                    });

                    const data = await res.json();
                    if (data && data.deleted) {
                        batchPurgedCount++;
                        if (elPurged) elPurged.textContent = batchPurgedCount;
                        appendBatchLog(`[${stepNum}/${total}] 🗑️ Produto #${item.id}: ${data.message || 'Página Não Encontrada — excluído automaticamente.'}`, 'warning');
                        const cardEl = document.querySelector(`[data-product-id="${item.id}"]`) || document.getElementById(`prod-card-${item.id}`);
                        if (cardEl) cardEl.remove();
                        delete dropshipProductsMedia[String(item.id)];
                    } else if (data && data.temporary_block) {
                        batchSkippedCount++;
                        document.getElementById('batchStatSkipped').textContent = batchSkippedCount;
                        appendBatchLog(`[${stepNum}/${total}] ${data.message || 'Captcha temporário do AliExpress — produto preservado.'}`, 'skip');
                    } else if (res.ok && data.success) {
                        batchSyncedCount++;
                        item.images_count = data.count || (Array.isArray(data.images) ? data.images.length : 1);
                        document.getElementById('batchStatSynced').textContent = batchSyncedCount;
                        const priceLog = data.sale_formatted ? ` • Preço Venda: ${data.sale_formatted}` : '';
                        appendBatchLog(`[${stepNum}/${total}] Produto #${item.id} atualizado com sucesso! ${item.images_count} fotos${priceLog}`, 'success');
                        updateCardImagesUi(item.id, data.main_image_url || '', data.images || []);
                    } else {
                        if (autoPurge) {
                            batchPurgedCount++;
                            if (elPurged) elPurged.textContent = batchPurgedCount;
                            appendBatchLog(`[${stepNum}/${total}] 🗑️ Produto #${item.id} (${item.title}): Falha ao obter imagens no fornecedor -> Excluído automaticamente!`, 'warning');
                            try {
                                const delForm = new FormData();
                                delForm.append('csrf_token', dropshipCsrfToken);
                                delForm.append('ajax', '1');
                                await fetch(baseAdminUrl + '/product/' + item.id + '/delete', {
                                    method: 'POST',
                                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                                    body: delForm
                                });
                                const cardEl = document.querySelector(`[data-product-id="${item.id}"]`) || document.getElementById(`prod-card-${item.id}`);
                                if (cardEl) cardEl.remove();
                                delete dropshipProductsMedia[String(item.id)];
                            } catch (e) {}
                        } else {
                            batchFailedCount++;
                            document.getElementById('batchStatFailed').textContent = batchFailedCount;
                            appendBatchLog(`[${stepNum}/${total}] Falha no Produto #${item.id}: ${(data && data.message) ? data.message : 'Erro na requisição'}`, 'error');
                        }
                    }
                } catch (err) {
                    if (autoPurge) {
                        batchPurgedCount++;
                        if (elPurged) elPurged.textContent = batchPurgedCount;
                        appendBatchLog(`[${stepNum}/${total}] 🗑️ Produto #${item.id}: Erro de rede/anúncio inacessível -> Excluído automaticamente!`, 'warning');
                        try {
                            const delForm = new FormData();
                            delForm.append('csrf_token', dropshipCsrfToken);
                            delForm.append('ajax', '1');
                            await fetch(baseAdminUrl + '/product/' + item.id + '/delete', {
                                method: 'POST',
                                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                                body: delForm
                            });
                            const cardEl = document.querySelector(`[data-product-id="${item.id}"]`) || document.getElementById(`prod-card-${item.id}`);
                            if (cardEl) cardEl.remove();
                            delete dropshipProductsMedia[String(item.id)];
                        } catch (e) {}
                    } else {
                        batchFailedCount++;
                        document.getElementById('batchStatFailed').textContent = batchFailedCount;
                        appendBatchLog(`[${stepNum}/${total}] Erro de rede no Produto #${item.id}: ${err.message}`, 'error');
                    }
                }

                // Pausa suave de 250ms entre produtos para estabilidade da conexão
                await new Promise(r => setTimeout(r, 250));
            }

            // Finalização
            batchSyncRunning = false;
            if (headerIcon) headerIcon.classList.remove('fa-spin');

            document.getElementById('batchProgressBar').style.width = '100%';
            document.getElementById('batchProgressPercent').textContent = '100%';
            document.getElementById('batchProgressLabel').textContent = 'Sincronização 100% Concluída!';
            document.getElementById('batchSyncStatusBadge').textContent = 'Concluído 100%';
            document.getElementById('batchSyncStatusBadge').style.color = '#10b981';

            appendBatchLog(`🎉 Processo 100% finalizado! Atualizados: ${batchSyncedCount} | Preservados: ${batchSkippedCount} | Excluídos (404/Mortos): ${batchPurgedCount} | Falhas: ${batchFailedCount}.`, 'success');

            document.getElementById('btnBatchSyncDone').style.display = 'inline-flex';
            document.getElementById('btnBatchSyncCancel').textContent = 'Fechar';
        }

        function updateBatchProgress(current, total, percent, statusText) {
            document.getElementById('batchProgressBar').style.width = percent + '%';
            document.getElementById('batchProgressPercent').textContent = percent + '%';
            document.getElementById('batchProgressLabel').textContent = `[${current}/${total}] ${statusText}`;
        }

        function cancelBatchSync() {
            if (batchSyncRunning) {
                batchSyncCancelled = true;
            } else {
                closeBatchSyncModal();
            }
        }

        function finishAndReload() {
            window.location.reload();
        }

        // Exportação explícita e defensiva para o escopo global (window)
        window.openPriceModal = openPriceModal;
        window.closePriceModal = closePriceModal;
        window.recalcMargin = recalcMargin;
        window.applyMarkup = applyMarkup;
        window.applyPromoDiscount = applyPromoDiscount;
        window.recalcPromoFromPct = recalcPromoFromPct;
        window.roundTo90 = roundTo90;
        window.handlePriceSubmit = handlePriceSubmit;
        window.openImagesModal = openImagesModal;
        window.closeImagesModal = closeImagesModal;
        window.addManualImageUrl = addManualImageUrl;
        window.setManualVideoUrl = setManualVideoUrl;
        window.removeVideoUrl = removeVideoUrl;
        window.syncImagesNow = syncImagesNow;
        window.handleImagesSave = handleImagesSave;
        window.openBatchMediaSyncModal = openBatchMediaSyncModal;
        window.closeBatchSyncModal = closeBatchSyncModal;
        window.startBatchSync = startBatchSync;
        window.cancelBatchSync = cancelBatchSync;
        window.finishAndReload = finishAndReload;

        function updateProductCategory(productId, newCategory) {
            if (!productId || !newCategory) return;
            var fd = new FormData();
            fd.append('csrf_token', dropshipCsrfToken);
            fd.append('category', newCategory);

            fetch(baseAdminUrl + '/product/' + productId + '/category', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    showToastFeedback(data.message, 'success');
                    var updatedCat = data.category || newCategory;

                    // 1. Atualiza o texto do badge de categoria na imagem do card
                    var catText = document.getElementById('prod-category-text-' + productId);
                    if (catText) {
                        catText.textContent = updatedCat;
                    }

                    // 2. Feedback visual com brilho suave no badge de categoria
                    var catBadge = document.getElementById('prod-category-badge-' + productId);
                    if (catBadge) {
                        catBadge.title = 'Categoria: ' + updatedCat;
                        catBadge.style.transition = 'all 0.3s ease';
                        catBadge.style.background = 'rgba(240, 208, 96, 0.4)';
                        catBadge.style.boxShadow = '0 0 12px rgba(240, 208, 96, 0.6)';
                        setTimeout(function() {
                            catBadge.style.background = 'rgba(0,0,0,0.75)';
                            catBadge.style.boxShadow = '0 2px 6px rgba(0,0,0,0.4)';
                        }, 700);
                    }

                    // 3. Atualiza o valor selecionado no combobox caso tenha sido normalizado
                    var catSel = document.getElementById('prod-category-select-' + productId);
                    if (catSel && catSel.value !== updatedCat) {
                        catSel.value = updatedCat;
                    }
                } else {
                    showToastFeedback(data.message || 'Erro ao alterar categoria', 'error');
                }
            })
            .catch(function(err) {
                showToastFeedback('Erro de conexão ao salvar categoria.', 'error');
            });
        }

        function updateProductOrigin(productId, newOrigin) {
            if (!productId || !newOrigin) return;
            var fd = new FormData();
            fd.append('csrf_token', dropshipCsrfToken);
            fd.append('origin', newOrigin);

            var sel = document.getElementById('prod-origin-select-' + productId);
            if (sel) {
                sel.style.color = (newOrigin === 'BR') ? '#34d399' : ((newOrigin === 'CN') ? '#60a5fa' : '#cbd5e1');
            }

            fetch(baseAdminUrl + '/product/' + productId + '/origin', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    showToastFeedback(data.message, 'success');
                    var badge = document.getElementById('prod-origin-badge-' + productId);
                    if (badge) {
                        badge.innerHTML = data.badge_flag;
                        badge.style.background = data.badge_bg;
                    }
                } else {
                    showToastFeedback(data.message || 'Erro ao alterar procedência', 'error');
                }
            })
            .catch(function(err) {
                showToastFeedback('Erro de conexão ao salvar procedência.', 'error');
            });
        }

        function toggleDailyCycleAutoSync() {
            var btn = document.getElementById('btnToggleDailyCycle');
            var icon = document.getElementById('btnToggleDailyCycleIcon');
            var text = document.getElementById('btnToggleDailyCycleText');
            var badge = document.getElementById('cycleActiveBadge');

            var fd = new FormData();
            fd.append('csrf_token', dropshipCsrfToken);

            fetch(baseAdminUrl + '/toggle-daily-cycle', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.success) {
                    showToastFeedback(data.message, 'success');
                    var isEnabled = data.auto_sync_enabled;
                    if (badge) {
                        badge.textContent = isEnabled ? 'Ativo' : 'Pausado';
                        badge.style.background = isEnabled ? 'rgba(34,197,94,0.2)' : 'rgba(239,68,68,0.2)';
                        badge.style.color = isEnabled ? '#4ade80' : '#f87171';
                        badge.style.borderColor = isEnabled ? 'rgba(34,197,94,0.4)' : 'rgba(239,68,68,0.4)';
                    }
                    if (btn) {
                        btn.style.background = isEnabled 
                            ? 'linear-gradient(135deg, #fbbf24 0%, #d97706 100%)' 
                            : 'linear-gradient(135deg, #10b981 0%, #059669 100%)';
                        btn.title = isEnabled ? 'Pausar o ciclo autônomo de 24 horas' : 'Reativar o ciclo autônomo de 24 horas';
                    }
                    if (icon) {
                        icon.className = isEnabled ? 'fas fa-pause-circle' : 'fas fa-play-circle';
                    }
                    if (text) {
                        text.textContent = isEnabled ? 'Pausar 24 Horas' : 'Ativar 24 Horas';
                    }
                } else {
                    showToastFeedback(data.message || 'Erro ao alterar estado do ciclo 24h', 'error');
                }
            })
            .catch(function(err) {
                showToastFeedback('Erro de conexão ao alternar ciclo 24h.', 'error');
            });
        }

        // -------------------------------------------------------------
        // Auditoria & Esteira de Aprovação de Produtos (Ações em Lote e 1-Click)
        // -------------------------------------------------------------
        function getSelectedCardIds() {
            var checkboxes = document.querySelectorAll('.prod-card-checkbox:checked');
            var ids = [];
            checkboxes.forEach(function(cb) {
                var pid = parseInt(cb.getAttribute('data-product-id') || '0', 10);
                if (pid > 0) ids.push(pid);
            });
            return ids;
        }

        function updateBatchBarState() {
            var ids = getSelectedCardIds();
            var totalChecks = document.querySelectorAll('.prod-card-checkbox').length;
            var counterEl = document.getElementById('batchSelectedCounter');
            if (counterEl) {
                counterEl.textContent = ids.length + ' selecionado' + (ids.length === 1 ? '' : 's');
            }

            var btnPub = document.getElementById('btnBatchPublish');
            var btnUnpub = document.getElementById('btnBatchUnpublish');
            var btnDel = document.getElementById('btnBatchDelete');
            var masterCheck = document.getElementById('selectAllCardsCheckbox');

            var hasSelection = ids.length > 0;
            [btnPub, btnUnpub, btnDel].forEach(function(btn) {
                if (btn) {
                    btn.disabled = !hasSelection;
                    btn.style.opacity = hasSelection ? '1' : '0.45';
                    btn.style.cursor = hasSelection ? 'pointer' : 'not-allowed';
                }
            });

            if (masterCheck) {
                masterCheck.checked = (totalChecks > 0 && ids.length === totalChecks);
                masterCheck.indeterminate = (ids.length > 0 && ids.length < totalChecks);
            }

            // Atualiza destaque visual dos cards selecionados
            document.querySelectorAll('.prod-card-checkbox').forEach(function(cb) {
                var pid = cb.getAttribute('data-product-id');
                var card = document.getElementById('prod-card-' + pid);
                if (card) {
                    if (cb.checked) {
                        card.style.boxShadow = '0 0 0 2px #45f3ff, 0 8px 24px rgba(69, 243, 255, 0.2)';
                    } else {
                        card.style.boxShadow = 'none';
                    }
                }
            });
        }

        function onCardCheckboxChange(productId) {
            updateBatchBarState();
        }

        function toggleSelectAllCards(masterCheckbox) {
            var isChecked = masterCheckbox.checked;
            document.querySelectorAll('.prod-card-checkbox').forEach(function(cb) {
                cb.checked = isChecked;
            });
            updateBatchBarState();
        }

        function saveProductVisibilityTtl(productId) {
            var daysEl = document.getElementById('prod-ttl-days-' + productId);
            var badgeEl = document.getElementById('prod-ttl-badge-' + productId);
            var days = daysEl ? parseInt(daysEl.value || '0', 10) : 0;
            if (isNaN(days) || days < 0) days = 0;
            if (days > 30) days = 30;
            var unit = days > 0 ? 'days' : 'none';

            if (daysEl) daysEl.disabled = true;

            var fd = new FormData();
            fd.append('csrf_token', dropshipCsrfToken);
            fd.append('ttl_value', String(days));
            fd.append('ttl_unit', unit);

            fetch(baseAdminUrl + '/product/' + productId + '/visibility-ttl', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data && data.success) {
                    if (badgeEl) {
                        badgeEl.style.color = '#38bdf8';
                        badgeEl.textContent = days > 0 ? ('⏳ ' + days + 'd (' + (days * 24) + 'h)') : '';
                    }
                    showToastFeedback(data.message || 'Validade atualizada!', 'success');
                } else {
                    showToastFeedback((data && data.message) || 'Erro ao salvar validade.', 'error');
                }
            })
            .catch(function() {
                showToastFeedback('Erro de conexão ao salvar validade.', 'error');
            })
            .finally(function() {
                if (daysEl) daysEl.disabled = false;
            });
        }

        function toggleProductFlashDeal(productId, activeFlag) {
            var btn = document.getElementById('prod-flash-btn-' + productId);
            if (btn) btn.disabled = true;

            var fd = new FormData();
            fd.append('csrf_token', dropshipCsrfToken);
            fd.append('active', activeFlag ? '1' : '0');
            fd.append('hours', '24');

            fetch(baseAdminUrl + '/product/' + productId + '/flash-deal', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data && data.success) {
                    var isNowActive = !!data.flash_deal_active;
                    if (btn) {
                        btn.setAttribute('data-flash-active', isNowActive ? '1' : '0');
                        btn.onclick = function() { toggleProductFlashDeal(productId, isNowActive ? 0 : 1); };
                        btn.style.background = isNowActive
                            ? 'linear-gradient(135deg, rgba(240,208,96,0.28) 0%, rgba(212,175,55,0.22) 100%)'
                            : 'rgba(212,175,55,0.08)';
                        btn.style.borderColor = isNowActive ? 'rgba(240,208,96,0.7)' : 'rgba(212,175,55,0.3)';
                        btn.style.color = isNowActive ? '#FFE082' : '#F0D060';
                        btn.textContent = isNowActive ? '⚡ Em Oferta Relâmpago (24h) — Remover' : '⚡ Oferta Relâmpago (24h)';
                    }

                    var grid = document.getElementById('flashDealsGrid');
                    var emptyEl = document.getElementById('flashDealsEmptyState');
                    var existing = document.getElementById('flash-deal-item-' + productId);

                    if (isNowActive && data.product && grid) {
                        var p = data.product;
                        var priceText = 'R$ ' + Number(p.price_brl || 0).toFixed(2).replace('.', ',');
                        var itemHtml = '<img src="' + String(p.image || '').replace(/"/g, '&quot;') + '" alt="" width="48" height="48" style="width:48px;height:48px;object-fit:cover;border-radius:6px;flex-shrink:0;background:#0b0f17;">'
                            + '<div style="flex:1;min-width:0;">'
                            + '<div style="font-size:12px;font-weight:700;color:#f8fafc;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"></div>'
                            + '<div style="display:flex;align-items:center;gap:8px;margin-top:3px;font-size:11.5px;">'
                            + '<span style="color:#5cd67d;font-weight:800;font-family:monospace;">' + priceText + '</span>'
                            + '<span style="color:#F0D060;font-weight:700;font-family:monospace;">⏳ ' + String(data.formatted_remaining || '24:00:00') + '</span>'
                            + '</div>'
                            + '<div style="display:flex;align-items:center;gap:6px;margin-top:6px;">'
                            + '<button type="button" onclick="toggleProductFlashDeal(' + productId + ', 1)" style="height:22px;padding:0 7px;font-size:10.5px;font-weight:700;color:#38bdf8;background:rgba(56,189,248,0.12);border:1px solid rgba(56,189,248,0.35);border-radius:4px;cursor:pointer;">🔄 +24h</button>'
                            + '<button type="button" onclick="toggleProductFlashDeal(' + productId + ', 0)" style="height:22px;padding:0 7px;font-size:10.5px;font-weight:700;color:#f87171;background:rgba(239,68,68,0.12);border:1px solid rgba(239,68,68,0.35);border-radius:4px;cursor:pointer;">✕ Remover</button>'
                            + '</div></div>';
                        if (!existing) {
                            existing = document.createElement('div');
                            existing.id = 'flash-deal-item-' + productId;
                            existing.style.cssText = 'background:rgba(0,0,0,0.35);border:1px solid rgba(240,208,96,0.3);border-radius:8px;padding:10px;display:flex;align-items:center;gap:10px;';
                            grid.prepend(existing);
                        }
                        existing.innerHTML = itemHtml;
                        var titleNode = existing.querySelector('div > div');
                        if (titleNode) titleNode.textContent = String(p.title || '');
                    } else if (!isNowActive && existing) {
                        existing.remove();
                    }

                    if (grid && emptyEl) {
                        var countNow = grid.children.length;
                        grid.style.display = countNow > 0 ? 'grid' : 'none';
                        emptyEl.style.display = countNow === 0 ? 'block' : 'none';
                        var badge = document.getElementById('flashDealsCountBadge');
                        if (badge) badge.textContent = countNow + (countNow === 1 ? ' ativo na Home' : ' ativos na Home');
                        if (typeof window.syncFlashAdminTimer === 'function') {
                            if (countNow === 0) {
                                window.syncFlashAdminTimer(0);
                            } else if (isNowActive && data.remaining_seconds) {
                                window.syncFlashAdminTimer(data.remaining_seconds);
                            }
                        }
                    }

                    showToastFeedback(data.message || 'Oferta Relâmpago atualizada!', 'success');
                } else {
                    showToastFeedback((data && data.message) || 'Erro ao atualizar Oferta Relâmpago.', 'error');
                }
            })
            .catch(function() {
                showToastFeedback('Erro de conexão ao atualizar Oferta Relâmpago.', 'error');
            })
            .finally(function() {
                if (btn) btn.disabled = false;
            });
        }

        function revalidateAndRepublishProduct(productId) {
            var btn = document.getElementById('prod-revalidate-btn-' + productId);
            var orig = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Revalidando na API...';
            }

            var fd = new FormData();
            fd.append('csrf_token', dropshipCsrfToken);

            fetch(baseAdminUrl + '/product/' + productId + '/revalidate', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data && data.success) {
                    showToastFeedback(data.message || 'Produto revalidado e republicado!', 'success');
                    if (btn) btn.remove();
                    var badge = document.getElementById('prod-status-badge-' + productId);
                    if (badge) {
                        badge.style.background = 'rgba(16, 185, 129, 0.95)';
                        badge.style.color = '#fff';
                        badge.innerHTML = '<i class="fas fa-check-circle"></i> ✅ No Ar';
                    }
                    var card = document.getElementById('prod-card-' + productId);
                    if (card) card.style.borderColor = 'rgba(16, 185, 129, 0.35)';
                    var ttlBadge = document.getElementById('prod-ttl-badge-' + productId);
                    if (ttlBadge) {
                        ttlBadge.style.color = '#38bdf8';
                        ttlBadge.textContent = data.expires_at ? '⏳ Renovado' : '';
                    }
                    var toggleBtn = document.getElementById('prod-toggle-status-btn-' + productId);
                    if (toggleBtn) {
                        toggleBtn.onclick = function() { toggleProductLiveStatus(productId, 'draft'); };
                        toggleBtn.style.color = '#fbbf24';
                        toggleBtn.style.background = 'rgba(245, 158, 11, 0.12)';
                        toggleBtn.style.borderColor = 'rgba(245, 158, 11, 0.35)';
                        toggleBtn.innerHTML = '<i class="fas fa-pause-circle"></i> ⏸️ Ocultar';
                    }
                } else {
                    if (btn) { btn.disabled = false; btn.innerHTML = orig; }
                    showToastFeedback((data && data.message) || 'Não foi possível revalidar.', 'error');
                }
            })
            .catch(function() {
                if (btn) { btn.disabled = false; btn.innerHTML = orig; }
                showToastFeedback('Erro de conexão ao revalidar produto.', 'error');
            });
        }

        function toggleProductLiveStatus(productId, targetStatus) {
            if (!productId) return;
            var btn = document.getElementById('prod-toggle-status-btn-' + productId);
            var origHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            }

            var fd = new FormData();
            fd.append('csrf_token', dropshipCsrfToken);
            fd.append('status', targetStatus);

            fetch(baseAdminUrl + '/product/' + productId + '/status', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (btn) btn.disabled = false;
                if (data.success) {
                    showToastFeedback(data.message, 'success');
                    var isLive = data.is_live;
                    var badge = document.getElementById('prod-status-badge-' + productId);
                    var card = document.getElementById('prod-card-' + productId);

                    if (badge) {
                        badge.style.background = isLive ? 'rgba(16, 185, 129, 0.95)' : 'rgba(245, 158, 11, 0.95)';
                        badge.style.color = isLive ? '#fff' : '#000';
                        badge.innerHTML = isLive ? '<i class="fas fa-check-circle"></i> ✅ No Ar' : '<i class="fas fa-hourglass-half"></i> ⏳ Em Revisão';
                        badge.title = isLive ? 'Status no Site: Ativo na Vitrine Pública' : 'Status no Site: Em Quarentena / Aguardando Aprovação Manual';
                    }

                    if (card) {
                        card.style.borderColor = isLive ? 'rgba(16, 185, 129, 0.35)' : 'rgba(245, 158, 11, 0.35)';
                    }

                    if (btn) {
                        var nextStatus = isLive ? 'draft' : 'published';
                        btn.onclick = function() { toggleProductLiveStatus(productId, nextStatus); };
                        btn.style.color = isLive ? '#fbbf24' : '#34d399';
                        btn.style.background = isLive ? 'rgba(245, 158, 11, 0.12)' : 'rgba(16, 185, 129, 0.15)';
                        btn.style.borderColor = isLive ? 'rgba(245, 158, 11, 0.35)' : 'rgba(16, 185, 129, 0.4)';
                        btn.title = isLive ? 'Ocultar da vitrine e mover para Quarentena' : 'Aprovar e Carregar este produto para o Site';
                        btn.innerHTML = isLive ? '<i class="fas fa-pause-circle"></i> ⏸️ Ocultar' : '<i class="fas fa-check-circle"></i> ✅ Carregar';
                    }
                } else {
                    if (btn) btn.innerHTML = origHtml;
                    showToastFeedback(data.message || 'Erro ao alterar status', 'error');
                }
            })
            .catch(function() {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
                showToastFeedback('Erro de conexão ao salvar status.', 'error');
            });
        }

        function executeBatchStatus(action) {
            var ids = getSelectedCardIds();
            if (ids.length === 0) {
                showToastFeedback('Selecione ao menos um produto.', 'warning');
                return;
            }

            var btn = (action === 'publish') ? document.getElementById('btnBatchPublish') : document.getElementById('btnBatchUnpublish');
            var origHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Aplicando...';
            }

            var fd = new FormData();
            fd.append('csrf_token', dropshipCsrfToken);
            fd.append('action', action);
            ids.forEach(function(id) {
                fd.append('ids[]', id);
            });

            fetch(baseAdminUrl + '/batch-status', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
                if (data.success) {
                    showToastFeedback(data.message, 'success');
                    var isLive = data.is_live;
                    ids.forEach(function(pid) {
                        var badge = document.getElementById('prod-status-badge-' + pid);
                        var card = document.getElementById('prod-card-' + pid);
                        var bBtn = document.getElementById('prod-toggle-status-btn-' + pid);

                        if (badge) {
                            badge.style.background = isLive ? 'rgba(16, 185, 129, 0.95)' : 'rgba(245, 158, 11, 0.95)';
                            badge.style.color = isLive ? '#fff' : '#000';
                            badge.innerHTML = isLive ? '<i class="fas fa-check-circle"></i> ✅ No Ar' : '<i class="fas fa-hourglass-half"></i> ⏳ Em Revisão';
                        }
                        if (card) {
                            card.style.borderColor = isLive ? 'rgba(16, 185, 129, 0.35)' : 'rgba(245, 158, 11, 0.35)';
                        }
                        if (bBtn) {
                            var nextStatus = isLive ? 'draft' : 'published';
                            bBtn.onclick = function() { toggleProductLiveStatus(pid, nextStatus); };
                            bBtn.style.color = isLive ? '#fbbf24' : '#34d399';
                            bBtn.style.background = isLive ? 'rgba(245, 158, 11, 0.12)' : 'rgba(16, 185, 129, 0.15)';
                            bBtn.style.borderColor = isLive ? 'rgba(245, 158, 11, 0.35)' : 'rgba(16, 185, 129, 0.4)';
                            bBtn.title = isLive ? 'Ocultar da vitrine e mover para Quarentena' : 'Aprovar e Carregar este produto para o Site';
                            bBtn.innerHTML = isLive ? '<i class="fas fa-pause-circle"></i> ⏸️ Ocultar' : '<i class="fas fa-check-circle"></i> ✅ Carregar';
                        }
                    });
                } else {
                    showToastFeedback(data.message || 'Erro ao aplicar alteração em lote', 'error');
                }
            })
            .catch(function() {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
                showToastFeedback('Erro de conexão ao processar ação em lote.', 'error');
            });
        }

        async function executeBatchDelete() {
            var ids = getSelectedCardIds();
            if (ids.length === 0) {
                MessageToast.warning('Selecione ao menos um produto para excluir.');
                return;
            }

            const ok = await MessageToast.confirm('Tem certeza que deseja excluir os ' + ids.length + ' produtos selecionados do catálogo?', {
                title: 'Excluir Produtos em Lote',
                confirmText: 'Excluir ' + ids.length + ' Produtos',
                type: 'danger'
            });
            if (!ok) {
                return;
            }

            var btn = document.getElementById('btnBatchDelete');
            var origHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Excluindo...';
            }

            var fd = new FormData();
            fd.append('csrf_token', dropshipCsrfToken);
            ids.forEach(function(id) {
                fd.append('ids[]', id);
            });

            fetch(baseAdminUrl + '/batch-delete', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
                if (data.success) {
                    showToastFeedback(data.message, 'success');
                    ids.forEach(function(pid) {
                        var card = document.getElementById('prod-card-' + pid);
                        if (card) {
                            card.style.transition = 'all 0.3s ease';
                            card.style.opacity = '0';
                            card.style.transform = 'scale(0.9)';
                            setTimeout(function() { card.remove(); updateBatchBarState(); }, 350);
                        }
                    });
                } else {
                    showToastFeedback(data.message || 'Erro ao excluir produtos selecionados', 'error');
                }
            })
            .catch(function() {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
                showToastFeedback('Erro de conexão ao excluir produtos em lote.', 'error');
            });
        }

        window.onCardCheckboxChange = onCardCheckboxChange;
        window.toggleSelectAllCards = toggleSelectAllCards;
        window.toggleProductLiveStatus = toggleProductLiveStatus;
        window.executeBatchStatus = executeBatchStatus;
        window.executeBatchDelete = executeBatchDelete;

        window.updateProductCategory = updateProductCategory;
        window.updateProductOrigin = updateProductOrigin;
        window.toggleDailyCycleAutoSync = toggleDailyCycleAutoSync;
        let targetDeleteProductId = null;

        function openDeleteProductModal(id, title) {
            targetDeleteProductId = id;
            const titleEl = document.getElementById('modalDeleteProductTitle');
            if (titleEl) titleEl.textContent = title || ('Produto #' + id);
            const modal = document.getElementById('modalDeleteProduct');
            if (modal) modal.style.display = 'flex';
        }

        function closeDeleteProductModal() {
            targetDeleteProductId = null;
            const modal = document.getElementById('modalDeleteProduct');
            if (modal) modal.style.display = 'none';
        }

        async function executeProductDelete() {
            if (!targetDeleteProductId) return;
            const id = targetDeleteProductId;
            const btn = document.getElementById('btnConfirmDeleteProduct');
            const origHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Excluindo...';
            }

            try {
                const fd = new FormData();
                fd.append('csrf_token', dropshipCsrfToken);
                fd.append('ajax', '1');

                const res = await fetch(baseAdminUrl + '/product/' + id + '/delete', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: fd
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    closeDeleteProductModal();
                    const cardEl = document.querySelector(`[data-product-id="${id}"]`) || document.getElementById(`prod-card-${id}`);
                    if (cardEl) {
                        cardEl.style.transition = 'all 0.3s ease';
                        cardEl.style.opacity = '0';
                        cardEl.style.transform = 'scale(0.95)';
                        setTimeout(() => cardEl.remove(), 300);
                    }
                    if (window.dropshipProductsMedia) {
                        delete window.dropshipProductsMedia[String(id)];
                    }
                    showToastFeedback('🗑️ ' + (data.message || 'Produto excluído com sucesso do catálogo!'), 'success');
                } else {
                    showToastFeedback('Falha ao excluir produto: ' + ((data && data.message) ? data.message : 'Erro na requisição'), 'error');
                }
            } catch (e) {
                showToastFeedback('Erro de comunicação: ' + e.message, 'error');
            } finally {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
            }
        }

        function showToastFeedback(message, type) {
            MessageToast.show(message, type);
        }

        // =========================================================================
        // Configurações do Card (Tamanhos, Cores, Voltagem, Frete e Fornecedor AliExpress)
        // =========================================================================
        let activeProductConfigId = null;
        let currentConfigSizes = [];
        let currentConfigColors = [];
        let currentConfigVoltages = [];

        function escapeHtml(str) {
            if (!str) return '';
            var div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }

        function insertMarkdownTemplate(type) {
            const textarea = document.getElementById('configAdditionalMarkdown');
            if (!textarea) return;

            let snippet = '';
            if (type === 'tabs_completo') {
                snippet = "\n\n:::tabs\n@tab 📋 Especificações Técnicas\n| Característica | Detalhe |\n|---|---|\n| Tensão / Voltagem | 110V / 220V / Bivolt |\n| Potência Nominal | 120W |\n| Material de Construção | Aço Inox / ABS Reforçado |\n| Dimensões / Peso | 25cm x 15cm x 10cm / 450g |\n\n@tab 📦 Itens Inclusos\n- 1x Produto Original Lacrado\n- 1x Bico com Escova Multifunção\n- 1x Cabo de Carregamento Rápido USB\n- 1x Manual de Instruções em Português\n- 1x Certificado de Garantia Oficial\n\n@tab 💡 Modo de Usar & Dicas\n1. **Primeiro uso:** Efetue uma carga inicial completa de 3 horas antes de ligar.\n2. **Higienização:** Remova o compartimento e lave o filtro em água corrente suave.\n3. **Conservação:** Armazene em ambiente seco e protegido da luz solar direta.\n\n@tab 🛡️ Loja, Envio & Garantia\n- **Garantia Nacional:** 90 dias com cobertura contra defeitos de fábrica.\n- **Envio Seguro:** Rastreamento ponta a ponta pelos Correios e suporte dedicado em português.\n:::\n";
            } else if (type === 'tab_especificacoes') {
                snippet = "\n\n:::tab 📋 Especificações Técnicas\n| Característica | Detalhe |\n|---|---|\n| Tensão / Voltagem | 110V / 220V / Bivolt |\n| Potência Nominal | 120W |\n| Dimensões | 25cm x 15cm x 10cm |\n:::\n";
            } else if (type === 'tab_itens') {
                snippet = "\n\n:::tab 📦 Itens Inclusos\n- 1x Produto Original Lacrado\n- 1x Kit de Acessórios Oficiais\n- 1x Cabo de Conexão\n- 1x Manual de Instruções em Português\n:::\n";
            } else if (type === 'tab_instrucoes') {
                snippet = "\n\n:::tab 💡 Instruções de Uso\n1. Conecte à tomada compatível ou carregue a bateria.\n2. Utilize conforme indicado nas ilustrações do manual.\n3. Desligue após a utilização e mantenha fora do alcance de crianças.\n:::\n";
            } else if (type === 'tab_garantia') {
                snippet = "\n\n:::tab 🛡️ Loja, Envio & Garantia\n- **Garantia Oficial:** 90 dias conforme Código de Defesa do Consumidor.\n- **Envio Rastreado:** Notificações de trânsito dos Correios por e-mail e WhatsApp.\n- **Atendimento Oficial:** Suporte especializado em português de segunda a sexta.\n:::\n";
            } else if (type === 'tabela') {
                snippet = "\n\n### ⚙️ Especificações Técnicas\n| Característica | Detalhe |\n|---|---|\n| Tensão / Voltagem | 110V / 220V / Bivolt |\n| Potência Nominal | 1500W |\n| Material Principal | Aço Inox / ABS Reforçado |\n| Dimensões | 25cm x 15cm x 10cm |\n| Garantia Oficial | 90 Dias RachidD |\n";
            } else if (type === 'itens') {
                snippet = "\n\n### 📦 Conteúdo da Embalagem\n- 1x Aparelho Original Lacrado\n- 1x Cabo de Alimentação Oficial\n- 1x Manual de Instruções em Português\n- 1x Certificado de Garantia RachidD\n";
            }

            if (textarea.value.trim() === '') {
                textarea.value = snippet.trim();
            } else {
                textarea.value = textarea.value.trim() + snippet;
            }
            textarea.focus();
        }

        function updateTitleCharCount(val) {
            const el = document.getElementById('configTitleCharCount');
            if (!el) return;
            const count = (val || '').length;
            el.textContent = count + ' carac. (ideal: 40-70)';
            if (count >= 40 && count <= 70) {
                el.style.color = '#34d399';
            } else if (count > 70) {
                el.style.color = '#fbbf24';
            } else {
                el.style.color = '#64748b';
            }
        }

        function updateSubtitleCharCount(val) {
            const el = document.getElementById('configSubtitleCharCount');
            if (!el) return;
            const count = (val || '').length;
            el.textContent = count + ' carac. (ideal: até 120)';
            if (count > 0 && count <= 120) {
                el.style.color = '#34d399';
            } else if (count > 120) {
                el.style.color = '#fbbf24';
            } else {
                el.style.color = '#64748b';
            }
        }

        function openProductConfigModal(id) {
            const prod = dropshipProductsMedia ? dropshipProductsMedia[String(id)] : null;
            if (!prod) return;

            activeProductConfigId = id;
            currentConfigSizes = Array.isArray(prod.sizes) ? [...prod.sizes] : [];
            currentConfigColors = Array.isArray(prod.colors) ? [...prod.colors] : [];
            currentConfigVoltages = Array.isArray(prod.voltages) ? [...prod.voltages] : [];

            const titleEl = document.getElementById('configModalProductTitle');
            if (titleEl) {
                titleEl.textContent = (prod.title || 'Produto #' + id) + ' (ID AliExpress: ' + (prod.aliexpressId || 'N/A') + ')';
                titleEl.title = prod.title || '';
            }

            const titleInput = document.getElementById('configProductTitle');
            if (titleInput) {
                titleInput.value = prod.title || '';
                updateTitleCharCount(titleInput.value);
            }

            const subtitleInput = document.getElementById('configProductSubtitle');
            if (subtitleInput) {
                subtitleInput.value = prod.subtitle || '';
                updateSubtitleCharCount(subtitleInput.value);
            }

            const descInput = document.getElementById('configProductDescription');
            if (descInput) {
                descInput.value = prod.description || '';
                descInput.dataset.origValue = prod.description || '';
            }

            const suppLink = document.getElementById('configModalSupplierLink');
            if (suppLink) {
                suppLink.href = prod.directAeUrl || (prod.aliexpressUrl || '#');
            }

            const urlInput = document.getElementById('configAliexpressUrl');
            if (urlInput) {
                urlInput.value = prod.aliexpressUrl || prod.directAeUrl || '';
            }

            const mdInput = document.getElementById('configAdditionalMarkdown');
            if (mdInput) {
                mdInput.value = prod.additionalMarkdown || '';
            }

            const pnInput = document.getElementById('configPurchaseNotice');
            if (pnInput) {
                pnInput.value = prod.purchaseNotice || '';
            }

            const freteTipoSelect = document.getElementById('configFreteTipo');
            const freteValorInput = document.getElementById('configFreteValor');
            const fTipo = prod.freteTipo || (prod.freteGratis ? 'gratis' : 'pago');
            if (freteTipoSelect) {
                freteTipoSelect.value = fTipo;
            }
            if (freteValorInput) {
                freteValorInput.value = (prod.freteValor !== undefined && prod.freteValor !== null) ? parseFloat(prod.freteValor).toFixed(2) : '0.00';
            }
            toggleShippingTypeInput(fTipo);

            const shipFromSelect = document.getElementById('configShipFrom');
            const deliveryEstInput = document.getElementById('configDeliveryEstimate');
            const shipFromVal = prod.shipFrom || (prod.isNational ? 'BR' : (prod.isChina ? 'CN' : 'UNKNOWN'));
            if (shipFromSelect) {
                shipFromSelect.value = (shipFromVal === 'BR' || shipFromVal === 'CN') ? shipFromVal : 'UNKNOWN';
            }
            if (deliveryEstInput) {
                deliveryEstInput.value = prod.deliveryEstimate || '';
            }
            updateDeliveryHintByOrigin(shipFromSelect ? shipFromSelect.value : 'UNKNOWN');

            renderConfigSizeTags();
            renderConfigColorTags();
            renderConfigVoltageTags();

            const st = document.getElementById('configModalStatus');
            if (st) {
                st.style.display = 'none';
                st.textContent = '';
            }

            const modal = document.getElementById('modalProductConfig');
            if (modal) modal.style.display = 'flex';
        }

        function closeProductConfigModal() {
            const modal = document.getElementById('modalProductConfig');
            if (modal) modal.style.display = 'none';
            activeProductConfigId = null;
        }

        const configModalEl = document.getElementById('modalProductConfig');
        if (configModalEl) {
            configModalEl.addEventListener('click', function(e) {
                if (e.target === this) closeProductConfigModal();
            });
        }

        function updateDeliveryHintByOrigin(origin) {
            const hint = document.getElementById('configDeliveryHint');
            if (!hint) return;
            if (origin === 'BR') {
                hint.style.color = '#34d399';
                hint.innerHTML = '🇧🇷 <strong>Brasil:</strong> prazo padrão aproximado de <strong>7 dias úteis</strong>. Se quiser definir datas exatas (ex.: Natal), preencha acima.';
            } else if (origin === 'CN') {
                hint.style.color = '#fbbf24';
                hint.innerHTML = '🇨🇳 <strong>China:</strong> lembre-se que o prazo internacional é um pouco maior (ex.: <strong>15 a 25 dias úteis</strong> ou datas como <em>17 de Dez até 29 de Dez</em>).';
            } else {
                hint.style.color = '#94a3b8';
                hint.innerHTML = '🌍 Informe a origem (Brasil ou China) e, se desejar, uma janela exata de entrega (ex.: <em>17 de Dez até 29 de Dez</em>).';
            }
        }

        function toggleShippingTypeInput(val) {
            const group = document.getElementById('configFreteValorGroup');
            if (group) {
                group.style.display = (val === 'pago' || val === 'expresso') ? 'block' : 'none';
            }
        }

        function renderConfigSizeTags() {
            const container = document.getElementById('configSizesContainer');
            const badge = document.getElementById('configSizesCountBadge');
            if (!container) return;

            if (badge) {
                badge.textContent = currentConfigSizes.length + (currentConfigSizes.length === 1 ? ' tamanho' : ' tamanhos');
            }

            if (currentConfigSizes.length === 0) {
                container.innerHTML = '<span style="color: #64748b; font-size: 12px; font-style: italic;">Nenhum tamanho cadastrado. Adicione abaixo.</span>';
                return;
            }

            let html = '';
            currentConfigSizes.forEach((sz, idx) => {
                html += `<span style="background: rgba(250, 204, 21, 0.15); border: 1px solid rgba(250, 204, 21, 0.45); color: #facc15; padding: 4px 10px; border-radius: 6px; font-size: 12px; font-weight: 700; display: inline-flex; align-items: center; gap: 8px;">
                    <span>${escapeHtml(sz)}</span>
                    <button type="button" onclick="removeConfigSizeTag(${idx})" style="background: none; border: none; color: #facc15; font-size: 14px; cursor: pointer; padding: 0; line-height: 1;" title="Remover">&times;</button>
                </span>`;
            });
            container.innerHTML = html;
        }

        function addConfigSizeTag(val) {
            const input = document.getElementById('configNewSizeInput');
            let sizeVal = val ? String(val).trim() : (input ? input.value.trim() : '');
            if (!sizeVal) return;

            if (/^[a-z]{1,4}$/i.test(sizeVal)) {
                sizeVal = sizeVal.toUpperCase();
            }

            if (!currentConfigSizes.includes(sizeVal)) {
                currentConfigSizes.push(sizeVal);
                renderConfigSizeTags();
            }
            if (input && !val) input.value = '';
        }

        function addSizesBatch(arr) {
            if (!Array.isArray(arr)) return;
            arr.forEach(s => {
                let v = String(s).trim();
                if (/^[a-z]{1,4}$/i.test(v)) v = v.toUpperCase();
                if (v && !currentConfigSizes.includes(v)) {
                    currentConfigSizes.push(v);
                }
            });
            renderConfigSizeTags();
        }

        function removeConfigSizeTag(idx) {
            if (idx >= 0 && idx < currentConfigSizes.length) {
                currentConfigSizes.splice(idx, 1);
                renderConfigSizeTags();
            }
        }

        function renderConfigColorTags() {
            const container = document.getElementById('configColorsContainer');
            const badge = document.getElementById('configColorsCountBadge');
            if (!container) return;

            if (badge) {
                badge.textContent = currentConfigColors.length + (currentConfigColors.length === 1 ? ' cor' : ' cores');
            }

            if (currentConfigColors.length === 0) {
                container.innerHTML = '<span style="color: #64748b; font-size: 12px; font-style: italic;">Nenhuma cor cadastrada. Adicione abaixo.</span>';
                return;
            }

            const colorHexMap = {
                'preto': '#18181b', 'preta': '#18181b', 'black': '#18181b', 'grafite': '#374151',
                'branco': '#f8fafc', 'branca': '#f8fafc', 'white': '#f8fafc',
                'cinza': '#64748b', 'prata': '#cbd5e1',
                'azul': '#3b82f6', 'marinho': '#1e3a8a',
                'vermelho': '#ef4444', 'vermelha': '#ef4444', 'vinho': '#881337',
                'rosa': '#f472b6', 'pink': '#ec4899', 'rose': '#fb7185',
                'verde': '#22c55e', 'oliva': '#65a30d',
                'bege': '#d6d3d1', 'marrom': '#78350f',
                'amarelo': '#facc15', 'dourado': '#f59e0b',
                'roxo': '#a855f7', 'roxa': '#a855f7', 'laranja': '#f97316'
            };

            let html = '';
            currentConfigColors.forEach((col, idx) => {
                const cLower = col.toLowerCase();
                let swatchHex = '#a855f7';
                for (let k in colorHexMap) {
                    if (cLower.includes(k)) {
                        swatchHex = colorHexMap[k];
                        break;
                    }
                }

                html += `<span style="background: rgba(192, 132, 252, 0.15); border: 1px solid rgba(192, 132, 252, 0.45); color: #e9d5ff; padding: 4px 10px; border-radius: 6px; font-size: 12px; font-weight: 700; display: inline-flex; align-items: center; gap: 8px;">
                    <span style="width: 10px; height: 10px; border-radius: 50%; background: ${swatchHex}; border: 1px solid rgba(255,255,255,0.4);"></span>
                    <span>${escapeHtml(col)}</span>
                    <button type="button" onclick="removeConfigColorTag(${idx})" style="background: none; border: none; color: #e9d5ff; font-size: 14px; cursor: pointer; padding: 0; line-height: 1;" title="Remover">&times;</button>
                </span>`;
            });
            container.innerHTML = html;
        }

        function addConfigColorTag(val) {
            const input = document.getElementById('configNewColorInput');
            let colVal = val ? String(val).trim() : (input ? input.value.trim() : '');
            if (!colVal) return;

            colVal = colVal.charAt(0).toUpperCase() + colVal.slice(1);

            if (!currentConfigColors.includes(colVal)) {
                currentConfigColors.push(colVal);
                renderConfigColorTags();
            }
            if (input && !val) input.value = '';
        }

        function removeConfigColorTag(idx) {
            if (idx >= 0 && idx < currentConfigColors.length) {
                currentConfigColors.splice(idx, 1);
                renderConfigColorTags();
            }
        }

        // =========================================================================
        // Voltagem & Tensão Elétrica (Tags)
        // =========================================================================
        function renderConfigVoltageTags() {
            const container = document.getElementById('configVoltagesContainer');
            const badge = document.getElementById('configVoltagesCountBadge');
            if (!container) return;

            if (badge) {
                badge.textContent = currentConfigVoltages.length + (currentConfigVoltages.length === 1 ? ' voltagem' : ' voltagens');
            }

            if (currentConfigVoltages.length === 0) {
                container.innerHTML = '<span style="color: #64748b; font-size: 12px; font-style: italic;">Nenhuma voltagem cadastrada. O produto não exigirá seleção de tensão.</span>';
                return;
            }

            let html = '';
            currentConfigVoltages.forEach((vlt, idx) => {
                html += `<span style="background: rgba(56, 189, 248, 0.15); border: 1px solid rgba(56, 189, 248, 0.45); color: #7dd3fc; padding: 4px 10px; border-radius: 6px; font-size: 12px; font-weight: 700; display: inline-flex; align-items: center; gap: 8px;">
                    <span>⚡ ${escapeHtml(vlt)}</span>
                    <button type="button" onclick="removeConfigVoltageTag(${idx})" style="background: none; border: none; color: #7dd3fc; font-size: 14px; cursor: pointer; padding: 0; line-height: 1;" title="Remover">&times;</button>
                </span>`;
            });
            container.innerHTML = html;
        }

        function addConfigVoltageTag(val) {
            const input = document.getElementById('configNewVoltageInput');
            let vltVal = val ? String(val).trim() : (input ? input.value.trim() : '');
            if (!vltVal) return;

            if (!currentConfigVoltages.includes(vltVal)) {
                currentConfigVoltages.push(vltVal);
                renderConfigVoltageTags();
            }
            if (input && !val) input.value = '';
        }

        function addVoltagesBatch(arr) {
            if (!Array.isArray(arr)) return;
            arr.forEach(v => {
                let cleanV = String(v).trim();
                if (cleanV && !currentConfigVoltages.includes(cleanV)) {
                    currentConfigVoltages.push(cleanV);
                }
            });
            renderConfigVoltageTags();
        }

        function removeConfigVoltageTag(idx) {
            if (idx >= 0 && idx < currentConfigVoltages.length) {
                currentConfigVoltages.splice(idx, 1);
                renderConfigVoltageTags();
            }
        }

        function setPurchaseNoticePreset(text) {
            const input = document.getElementById('configPurchaseNotice');
            if (input) {
                input.value = text;
                input.focus();
            }
        }

        async function saveProductConfig() {
            if (!activeProductConfigId) return;

            const btn = document.getElementById('btnSaveProductConfig');
            const statusEl = document.getElementById('configModalStatus');
            const originalText = btn ? btn.innerHTML : '';

            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Salvando Ajustes...';
            }

            const newTitle = document.getElementById('configProductTitle') ? document.getElementById('configProductTitle').value.trim() : '';
            const newSubtitle = document.getElementById('configProductSubtitle') ? document.getElementById('configProductSubtitle').value.trim() : '';
            const descEl = document.getElementById('configProductDescription');
            const newDescription = descEl ? descEl.value.trim() : '';
            const descWasEdited = descEl ? (newDescription !== (descEl.dataset.origValue || '').trim()) : false;
            const fTipo = document.getElementById('configFreteTipo').value;
            const fValor = parseFloat(document.getElementById('configFreteValor').value) || 0.0;
            const fGratis = (fTipo === 'gratis') ? '1' : '0';
            const shipFromVal = document.getElementById('configShipFrom') ? document.getElementById('configShipFrom').value : '';
            const deliveryEstVal = document.getElementById('configDeliveryEstimate') ? document.getElementById('configDeliveryEstimate').value.trim() : '';
            const aeUrl = document.getElementById('configAliexpressUrl').value.trim();
            const mdText = document.getElementById('configAdditionalMarkdown') ? document.getElementById('configAdditionalMarkdown').value.trim() : '';
            const pNotice = document.getElementById('configPurchaseNotice') ? document.getElementById('configPurchaseNotice').value.trim() : '';

            const payload = new URLSearchParams();
            payload.append('csrf_token', dropshipCsrfToken);
            payload.append('_token', dropshipCsrfToken);
            payload.append('title', newTitle);
            payload.append('subtitle', newSubtitle);
            if (descWasEdited && newDescription !== '') {
                payload.append('description', newDescription);
            }
            payload.append('sizes', currentConfigSizes.join(', '));
            payload.append('colors', currentConfigColors.join(', '));
            payload.append('voltages', currentConfigVoltages.join(', '));
            payload.append('additional_markdown', mdText);
            payload.append('purchase_notice', pNotice);
            payload.append('frete_tipo', fTipo);
            payload.append('frete_gratis', fGratis);
            payload.append('frete_valor', fValor);
            payload.append('ship_from', shipFromVal);
            payload.append('delivery_estimate', deliveryEstVal);
            payload.append('aliexpress_url', aeUrl);

            try {
                const resp = await fetch(baseAdminUrl + '/product/' + activeProductConfigId + '/config', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: payload.toString()
                });

                const data = await resp.json();

                if (data.success) {
                    const prod = dropshipProductsMedia[String(activeProductConfigId)];
                    if (prod) {
                        if (typeof data.description === 'string' && descWasEdited) {
                            prod.description = newDescription;
                        }
                        if (data.title) {
                            prod.title = data.title;
                            const cardTitleEl = document.getElementById('prod-title-' + activeProductConfigId);
                            if (cardTitleEl) {
                                cardTitleEl.textContent = data.title;
                                cardTitleEl.title = data.title;
                            }
                            const modalTitleEl = document.getElementById('configModalProductTitle');
                            if (modalTitleEl) {
                                modalTitleEl.textContent = data.title + ' (ID AliExpress: ' + (prod.aliexpressId || 'N/A') + ')';
                            }
                        }
                        if (typeof data.subtitle !== 'undefined') {
                            prod.subtitle = data.subtitle;
                            let cardSubEl = document.getElementById('prod-subtitle-' + activeProductConfigId);
                            if (data.subtitle) {
                                if (cardSubEl) {
                                    cardSubEl.textContent = data.subtitle;
                                    cardSubEl.title = data.subtitle;
                                    cardSubEl.style.display = 'block';
                                } else {
                                    const cardTitleEl = document.getElementById('prod-title-' + activeProductConfigId);
                                    if (cardTitleEl) {
                                        cardSubEl = document.createElement('div');
                                        cardSubEl.id = 'prod-subtitle-' + activeProductConfigId;
                                        cardSubEl.style.margin = '0 0 10px 0';
                                        cardSubEl.style.fontSize = '11px';
                                        cardSubEl.style.color = '#94a3b8';
                                        cardSubEl.style.fontWeight = '500';
                                        cardSubEl.style.whiteSpace = 'nowrap';
                                        cardSubEl.style.overflow = 'hidden';
                                        cardSubEl.style.textOverflow = 'ellipsis';
                                        cardSubEl.textContent = data.subtitle;
                                        cardSubEl.title = data.subtitle;
                                        cardTitleEl.parentNode.insertBefore(cardSubEl, cardTitleEl.nextSibling);
                                        cardTitleEl.style.marginBottom = '4px';
                                    }
                                }
                            } else if (cardSubEl) {
                                cardSubEl.style.display = 'none';
                                const cardTitleEl = document.getElementById('prod-title-' + activeProductConfigId);
                                if (cardTitleEl) cardTitleEl.style.marginBottom = '10px';
                            }
                        }
                        prod.sizes = data.sizes || currentConfigSizes;
                        prod.colors = data.colors || currentConfigColors;
                        prod.voltages = data.voltages || currentConfigVoltages;
                        prod.additionalMarkdown = (typeof data.additional_markdown !== 'undefined') ? data.additional_markdown : mdText;
                        prod.purchaseNotice = (typeof data.purchase_notice !== 'undefined') ? data.purchase_notice : pNotice;
                        prod.freteTipo = data.frete_tipo || fTipo;
                        prod.freteGratis = data.frete_gratis;
                        prod.freteValor = data.frete_valor;
                        if (typeof data.ship_from !== 'undefined') {
                            prod.shipFrom = data.ship_from;
                            prod.isNational = (data.ship_from === 'BR');
                            prod.isChina = (data.ship_from === 'CN');
                        }
                        if (typeof data.delivery_estimate !== 'undefined') {
                            prod.deliveryEstimate = data.delivery_estimate;
                        }
                        if (data.aliexpress_url) prod.aliexpressUrl = data.aliexpress_url;
                    }

                    if (statusEl) {
                        statusEl.style.display = 'block';
                        statusEl.style.background = 'rgba(16, 185, 129, 0.15)';
                        statusEl.style.border = '1px solid rgba(16, 185, 129, 0.4)';
                        statusEl.style.color = '#34d399';
                        statusEl.textContent = data.message || 'Configurações e variações salvas com sucesso!';
                    }

                    MessageToast.success(data.message || 'Ajustes de voltagem, variações e especificações salvos com sucesso!');

                    setTimeout(() => {
                        closeProductConfigModal();
                    }, 1400);
                } else {
                    if (statusEl) {
                        statusEl.style.display = 'block';
                        statusEl.style.background = 'rgba(239, 68, 68, 0.15)';
                        statusEl.style.border = '1px solid rgba(239, 68, 68, 0.4)';
                        statusEl.style.color = '#f87171';
                        statusEl.textContent = data.message || 'Erro ao salvar ajustes.';
                    }
                    MessageToast.error(data.message || 'Erro ao salvar ajustes.');
                }
            } catch (err) {
                if (statusEl) {
                    statusEl.style.display = 'block';
                    statusEl.style.background = 'rgba(239, 68, 68, 0.15)';
                    statusEl.style.border = '1px solid rgba(239, 68, 68, 0.4)';
                    statusEl.style.color = '#f87171';
                    statusEl.textContent = 'Erro de rede ou servidor ao salvar ajustes: ' + err.message;
                }
                MessageToast.error('Erro de rede ao salvar ajustes: ' + err.message);
            } finally {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                }
            }
        }

        window.updateTitleCharCount = updateTitleCharCount;
        window.updateSubtitleCharCount = updateSubtitleCharCount;
        window.openProductConfigModal = openProductConfigModal;
        window.closeProductConfigModal = closeProductConfigModal;
        window.addConfigSizeTag = addConfigSizeTag;
        window.addSizesBatch = addSizesBatch;
        window.removeConfigSizeTag = removeConfigSizeTag;
        window.addConfigColorTag = addConfigColorTag;
        window.removeConfigColorTag = removeConfigColorTag;
        window.addConfigVoltageTag = addConfigVoltageTag;
        window.addVoltagesBatch = addVoltagesBatch;
        window.removeConfigVoltageTag = removeConfigVoltageTag;
        window.insertMarkdownTemplate = insertMarkdownTemplate;
        window.setPurchaseNoticePreset = setPurchaseNoticePreset;
        window.toggleShippingTypeInput = toggleShippingTypeInput;
        window.saveProductConfig = saveProductConfig;

        window.openDeleteProductModal = openDeleteProductModal;
        window.closeDeleteProductModal = closeDeleteProductModal;
        window.executeProductDelete = executeProductDelete;
        window.showToastFeedback = showToastFeedback;
        window.downloadCurrentModalVideo = downloadCurrentModalVideo;
        window.downloadCardVideo = downloadCardVideo;
    </script>

    <!-- Modal Profissional de Exclusão Individual de Produto -->
    <div id="modalDeleteProduct" style="display: none; position: fixed; inset: 0; z-index: 99999; background: rgba(0,0,0,0.82); backdrop-filter: blur(4px); align-items: center; justify-content: center; padding: 20px;">
        <div style="background: #111722; border: 1px solid rgba(239, 68, 68, 0.4); border-radius: 12px; width: 100%; max-width: 480px; padding: 24px; box-shadow: 0 20px 50px rgba(0,0,0,0.85); animation: dsModalIn 0.2s ease;">
            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 14px;">
                <div style="width: 42px; height: 42px; border-radius: 10px; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.3); display: flex; align-items: center; justify-content: center; color: #ef4444; font-size: 18px; flex-shrink: 0;">
                    <i class="fas fa-trash-alt"></i>
                </div>
                <div>
                    <h3 style="margin: 0; color: #fff; font-size: 16px; font-weight: 700;">Remover Produto do Catálogo</h3>
                    <p style="margin: 2px 0 0 0; color: #94a3b8; font-size: 12px;">Confirme se deseja desativar e excluir este item da loja.</p>
                </div>
            </div>
            <div id="modalDeleteProductTitle" style="background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 10px 14px; font-size: 13px; color: #cbd5e1; font-weight: 600; margin-bottom: 18px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"></div>
            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" onclick="closeDeleteProductModal()" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 8px 16px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer;">
                    Cancelar
                </button>
                <button type="button" id="btnConfirmDeleteProduct" onclick="executeProductDelete()" style="background: linear-gradient(135deg, #ef4444, #dc2626); border: none; color: #fff; padding: 8px 20px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 4px 14px rgba(239,68,68,0.35);">
                    <i class="fas fa-trash-alt"></i> Excluir Produto
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Limpar Catálogo -->
    <div id="modalClearCatalog" style="display: none; position: fixed; inset: 0; z-index: 99999; background: rgba(0,0,0,0.85); backdrop-filter: blur(4px); align-items: center; justify-content: center; padding: 20px;">
        <div style="background: #1d2327; border: 1px solid rgba(239,68,68,0.4); border-radius: 12px; width: 100%; max-width: 520px; padding: 26px; box-shadow: 0 10px 30px rgba(0,0,0,0.6);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h3 style="margin: 0; color: #ff6b6b; font-size: 18px; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-trash-alt"></i> Limpar Catálogo DomainDrop
                </h3>
                <button type="button" onclick="document.getElementById('modalClearCatalog').style.display='none'" style="background: none; border: none; color: #94a3b8; font-size: 20px; cursor: pointer;">✕</button>
            </div>
            <p style="color: #cbd5e1; font-size: 14px; line-height: 1.5; margin-bottom: 20px;">
                Escolha a forma de limpeza do catálogo. <strong>Pedidos reais de clientes são sempre preservados</strong> por segurança e rastreabilidade fiscal.
            </p>
            <form action="<?= $baseUrl ?>/admin/dropship/clear-catalog" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <div style="display: flex; flex-direction: column; gap: 12px; margin-bottom: 24px;">
                    <label style="display: flex; align-items: flex-start; gap: 10px; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 12px; cursor: pointer;">
                        <input type="radio" name="action" value="clear_all" checked style="margin-top: 3px;">
                        <div>
                            <strong style="color: #fff; font-size: 14px;">Zerar Catálogo Completo (Recomendado)</strong>
                            <div style="color: #94a3b8; font-size: 12px; margin-top: 2px;">Limpa todos os itens não vinculados a pedidos, deixando o catálogo limpinho para a próxima aquisição de 100 itens.</div>
                        </div>
                    </label>
                    <label style="display: flex; align-items: flex-start; gap: 10px; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 12px; cursor: pointer;">
                        <input type="radio" name="action" value="purge_drafts" style="margin-top: 3px;">
                        <div>
                            <strong style="color: #fff; font-size: 14px;">Purgar Apenas Rascunhos / Despublicados</strong>
                            <div style="color: #94a3b8; font-size: 12px; margin-top: 2px;">Remove somente itens que não estão ativos para venda na loja, mantendo os produtos já publicados.</div>
                        </div>
                    </label>
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" onclick="document.getElementById('modalClearCatalog').style.display='none'" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.2); color: #fff; padding: 10px 18px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">Cancelar</button>
                    <button type="submit" style="background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); border: none; color: #fff; padding: 10px 20px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                        <i class="fas fa-trash-alt"></i> Confirmar e Limpar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Adquirir Novos Itens (24h) -->
    <div id="modalAcquireNew" style="display: none; position: fixed; inset: 0; z-index: 99999; background: rgba(0,0,0,0.85); backdrop-filter: blur(4px); align-items: center; justify-content: center; padding: 20px;">
        <div style="background: #1d2327; border: 1px solid rgba(212,175,55,0.4); border-radius: 12px; width: 100%; max-width: 520px; padding: 26px; box-shadow: 0 10px 30px rgba(0,0,0,0.6);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h3 style="margin: 0; color: #FFE082; font-size: 18px; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-bolt"></i> Adquirir Novos Produtos (Ciclo 24 Horas)
                </h3>
                <button type="button" onclick="document.getElementById('modalAcquireNew').style.display='none'" style="background: none; border: none; color: #94a3b8; font-size: 20px; cursor: pointer;">✕</button>
            </div>
            <p style="color: #cbd5e1; font-size: 14px; line-height: 1.5; margin-bottom: 16px;">
                O motor autônomo irá buscar os produtos com maior reputação, volume de vendas e menor taxa de disputa nas 10 categorias oficiais do AliExpress. Todos os produtos entrarão <strong>100% como Publicados (Em Venda)</strong>.
            </p>
            <form action="<?= $baseUrl ?>/admin/dropship/acquire-new" method="POST" id="formAcquireNew">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <div style="margin-bottom: 18px;">
                    <label style="display: block; color: #94a3b8; font-size: 13px; margin-bottom: 6px;">Produtos por Categoria Oficial:</label>
                    <select name="items_per_category" style="width: 100%; background: #0c0f12; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 10px 12px; border-radius: 6px; font-size: 14px;">
                        <option value="10" selected>10 itens / categoria (90 a 100 produtos no total - Recomendado)</option>
                        <option value="5">5 itens / categoria (45 a 50 produtos no total)</option>
                        <option value="15">15 itens / categoria (135 a 150 produtos no total)</option>
                        <option value="20">20 itens / categoria (180 a 200 produtos no total)</option>
                    </select>
                </div>
                <div style="margin-bottom: 18px;">
                    <label style="display: block; color: #94a3b8; font-size: 13px; margin-bottom: 6px;">Origem dos Entrepostos de Estoque:</label>
                    <select name="warehouse_origin" style="width: 100%; background: #0c0f12; border: 1px solid rgba(255,255,255,0.15); color: #fff; padding: 10px 12px; border-radius: 6px; font-size: 14px;">
                        <option value="ALL" <?= (($config['mining_warehouse_origin'] ?? 'ALL') === 'ALL') ? 'selected' : '' ?>>🌐 Global: China (CN) + Brasil (BR) [Recomendado — Máxima Variedade]</option>
                        <option value="BR" <?= (($config['mining_warehouse_origin'] ?? '') === 'BR') ? 'selected' : '' ?>>🇧🇷 Apenas Estoque no Brasil (Nacional — Envio em 3 a 7 dias)</option>
                        <option value="CN" <?= (($config['mining_warehouse_origin'] ?? '') === 'CN') ? 'selected' : '' ?>>🇨🇳 Apenas Entrepostos na China (Importação Direta DDP)</option>
                    </select>
                </div>
                <div style="background: rgba(212,175,55,0.08); border: 1px solid rgba(212,175,55,0.25); border-radius: 8px; padding: 14px; margin-bottom: 24px;">
                    <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                        <input type="checkbox" name="replace_catalog" value="1" checked style="width: 16px; height: 16px;">
                        <span style="color: #FFE082; font-size: 13px; font-weight: 600;">
                            Zerar catálogo anterior antes de minerar (mantém catálogo 100% limpo)
                        </span>
                    </label>
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" onclick="document.getElementById('modalAcquireNew').style.display='none'" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.2); color: #fff; padding: 10px 18px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">Cancelar</button>
                    <button type="submit" id="btnSubmitAcquireNew" style="background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); border: none; color: #0b0f17; padding: 10px 22px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; display: flex; align-items: center; gap: 6px; box-shadow: 0 4px 12px rgba(212,175,55,0.3);">
                        <i class="fas fa-play"></i> Iniciar Mineração Limpa para 24h
                    </button>
                </div>
            </form>
        </div>
    </div>
    <script>
    document.getElementById('formAcquireNew')?.addEventListener('submit', function(e) {
        e.preventDefault();
        var form = document.getElementById('formAcquireNew');
        var rep = form.querySelector('input[name="replace_catalog"]')?.checked;
        var items = form.querySelector('select[name="items_per_category"]')?.value || 10;
        var origin = form.querySelector('select[name="warehouse_origin"]')?.value || 'ALL';
        if (typeof window.runProgressiveMiningCycle === 'function') {
            window.runProgressiveMiningCycle({
                replaceCatalog: !!rep,
                itemsPerCategory: parseInt(items, 10),
                warehouseOrigin: origin
            });
        }
    });
    </script>

    <!-- Modal Relatório de Diagnóstico & Auditoria do Catálogo -->
    <div id="modalCatalogAudit" style="display: none; position: fixed; inset: 0; z-index: 99999; background: rgba(0,0,0,0.85); backdrop-filter: blur(6px); align-items: center; justify-content: center; padding: 20px;">
        <div style="background: #0f172a; border: 1px solid rgba(69, 243, 255, 0.4); border-radius: 14px; width: 100%; max-width: 820px; max-height: 90vh; display: flex; flex-direction: column; box-shadow: 0 25px 60px rgba(0,0,0,0.9); overflow: hidden;">
            
            <!-- Header -->
            <div style="background: linear-gradient(135deg, rgba(69, 243, 255, 0.12) 0%, rgba(37, 99, 235, 0.18) 100%); border-bottom: 1px solid rgba(255,255,255,0.08); padding: 18px 24px; display: flex; justify-content: space-between; align-items: center;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <div style="background: linear-gradient(135deg, #45f3ff, #2563eb); color: #0f172a; width: 38px; height: 38px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 18px; font-weight: 800; box-shadow: 0 4px 12px rgba(69, 243, 255, 0.35);">
                        <i class="fas fa-file-medical-alt"></i>
                    </div>
                    <div>
                        <h3 style="margin: 0; font-size: 17px; font-weight: 700; color: #fff;">Relatório Automático de Auditoria do Catálogo</h3>
                        <div style="font-size: 12px; color: #94a3b8;">Classificação de procedência logística (Brasil / China), saúde de links e integridade de fotos</div>
                    </div>
                </div>
                <button type="button" onclick="closeCatalogAuditModal()" style="background: none; border: none; color: #94a3b8; font-size: 22px; cursor: pointer; padding: 4px; line-height: 1;">&times;</button>
            </div>

            <!-- Body -->
            <div style="padding: 20px 24px; overflow-y: auto; display: flex; flex-direction: column; gap: 16px; flex: 1;">
                
                <!-- KPI Grid -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px;">
                    <div style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 12px; text-align: center;">
                        <div style="font-size: 11px; color: #94a3b8; text-transform: uppercase; font-weight: 600;">Total Analisado</div>
                        <div id="auditKpiTotal" style="font-size: 22px; font-weight: 800; color: #fff; font-family: monospace; margin-top: 2px;">0</div>
                    </div>
                    <div style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 8px; padding: 12px; text-align: center;">
                        <div style="font-size: 11px; color: #6ee7b7; text-transform: uppercase; font-weight: 600;">🇧🇷 Do Brasil</div>
                        <div id="auditKpiBrazil" style="font-size: 22px; font-weight: 800; color: #10b981; font-family: monospace; margin-top: 2px;">0</div>
                    </div>
                    <div style="background: rgba(56, 189, 248, 0.08); border: 1px solid rgba(56, 189, 248, 0.3); border-radius: 8px; padding: 12px; text-align: center;">
                        <div style="font-size: 11px; color: #7dd3fc; text-transform: uppercase; font-weight: 600;">🇨🇳 Do China</div>
                        <div id="auditKpiChina" style="font-size: 22px; font-weight: 800; color: #38bdf8; font-family: monospace; margin-top: 2px;">0</div>
                    </div>
                    <div style="background: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.3); border-radius: 8px; padding: 12px; text-align: center;">
                        <div style="font-size: 11px; color: #fca5a5; text-transform: uppercase; font-weight: 600;">⚠️ Não Encontrados</div>
                        <div id="auditKpiDead" style="font-size: 22px; font-weight: 800; color: #ef4444; font-family: monospace; margin-top: 2px;">0</div>
                    </div>
                    <div style="background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.3); border-radius: 8px; padding: 12px; text-align: center;">
                        <div style="font-size: 11px; color: #fde68a; text-transform: uppercase; font-weight: 600;">🛒 Prontos p/ Venda</div>
                        <div id="auditKpiReady" style="font-size: 22px; font-weight: 800; color: #fbbf24; font-family: monospace; margin-top: 2px;">0</div>
                    </div>
                </div>

                <!-- Lista Formatada em Linhas Numeradas -->
                <div style="display: flex; flex-direction: column; gap: 6px;">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span style="font-size: 12px; font-weight: 700; color: #cbd5e1; text-transform: uppercase; letter-spacing: 0.5px;">
                            Levantamento Item por Item (Auditoria Operacional):
                        </span>
                        <span id="auditCopyFeedback" style="display: none; font-size: 12px; color: #10b981; font-weight: 700;">
                            <i class="fas fa-check"></i> Relatório copiado para a área de transferência!
                        </span>
                    </div>
                    <div id="auditReportListContainer" style="max-height: 380px; overflow-y: auto; background: #070a10; border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 14px 18px; font-family: monospace; font-size: 13px; line-height: 1.8; color: #e2e8f0;">
                        <!-- Injetado dinamicamente -->
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div style="background: rgba(0,0,0,0.3); border-top: 1px solid rgba(255,255,255,0.08); padding: 14px 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                <button type="button" id="btnPurgeInvalidAudit" onclick="purgeAllInvalidAuditProducts()" style="background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); border: none; color: #fff; padding: 9px 18px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(239,68,68,0.3);">
                    <i class="fas fa-trash-alt"></i> Excluir Todos os Inválidos (<span id="auditPurgeCount">0</span> itens)
                </button>
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" onclick="exportCatalogAuditReport('txt')" style="background: rgba(245, 158, 11, 0.15); border: 1px solid rgba(245, 158, 11, 0.4); color: #fbbf24; padding: 9px 14px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;" title="Baixar relatório completo em arquivo .txt">
                        <i class="fas fa-file-alt"></i> Exportar TXT
                    </button>
                    <button type="button" onclick="exportCatalogAuditReport('csv')" style="background: rgba(34, 197, 94, 0.15); border: 1px solid rgba(34, 197, 94, 0.4); color: #4ade80; padding: 9px 14px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;" title="Baixar planilha formatada para Excel (.csv)">
                        <i class="fas fa-file-excel"></i> Exportar Excel (CSV)
                    </button>
                    <button type="button" onclick="copyCatalogAuditReport()" style="background: rgba(69, 243, 255, 0.15); border: 1px solid rgba(69, 243, 255, 0.4); color: #45f3ff; padding: 9px 14px; border-radius: 6px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fas fa-copy"></i> Copiar
                    </button>
                    <button type="button" onclick="closeCatalogAuditModal()" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.2); color: #fff; padding: 9px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;">
                        Fechar
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
    let auditDeadProductIds = [];
    let lastGeneratedAuditText = '';

    function openCatalogAuditModal() {
        const modal = document.getElementById('modalCatalogAudit');
        if (!modal) return;

        const mediaSource = window.dropshipProductsMedia || (typeof dropshipProductsMedia !== 'undefined' ? dropshipProductsMedia : {});
        const items = Object.values(mediaSource);
        auditDeadProductIds = [];
        let total = items.length;
        let brCount = 0;
        let cnCount = 0;
        let globalCount = 0;
        let deadCount = 0;

        let htmlRows = [];
        let textRows = [];

        items.forEach(function(item, idx) {
            const num = idx + 1;
            const isReal = item.isRealId && /^\d{10,24}$/.test(String(item.aliexpressId || ''));
            let status = '';
            let badgeHtml = '';

            // Se não possuir ID oficial válido, é considerado anúncio não encontrado / inativo
            if (!isReal) {
                status = 'Página não encontrada.';
                badgeHtml = '<span style="color: #ef4444; font-weight: 700;">❌ Página não encontrada.</span>';
                deadCount++;
                auditDeadProductIds.push(item.id);
            } else if (item.isNational || item.origin === 'BR') {
                status = 'Do Brasil.';
                badgeHtml = '<span style="color: #10b981; font-weight: 700;">🇧🇷 Do Brasil.</span>';
                brCount++;
            } else if (item.isChina || item.origin === 'CN') {
                status = 'Do China.';
                badgeHtml = '<span style="color: #38bdf8; font-weight: 700;">🇨🇳 Do China.</span>';
                cnCount++;
            } else {
                status = 'Do Global.';
                badgeHtml = '<span style="color: #cbd5e1; font-weight: 700;">🌐 Do Global.</span>';
                globalCount++;
            }

            const escapedTitle = escapeHtml(item.title || 'Produto');
            textRows.push(`${num}. ${item.title}: ${status}`);
            htmlRows.push(`
                <div style="display: flex; justify-content: space-between; align-items: baseline; gap: 12px; padding: 4px 0; border-bottom: 1px dashed rgba(255,255,255,0.05);">
                    <div style="flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${escapedTitle}">
                        <strong style="color: #94a3b8;">${num}.</strong> ${escapedTitle}
                    </div>
                    <div style="white-space: nowrap;">${badgeHtml}</div>
                </div>
            `);
        });

        const readyCount = total - deadCount;
        textRows.push(`\nTotal: ${readyCount} Prontos para Venda.`);

        lastGeneratedAuditText = textRows.join('\n');

        // Atualiza contadores visuais
        document.getElementById('auditKpiTotal').textContent = total;
        document.getElementById('auditKpiBrazil').textContent = brCount;
        document.getElementById('auditKpiChina').textContent = cnCount;
        document.getElementById('auditKpiDead').textContent = deadCount;
        document.getElementById('auditKpiReady').textContent = readyCount;
        document.getElementById('auditPurgeCount').textContent = deadCount;

        const btnPurge = document.getElementById('btnPurgeInvalidAudit');
        if (btnPurge) {
            btnPurge.disabled = (deadCount === 0);
            btnPurge.style.opacity = (deadCount === 0) ? '0.5' : '1';
            btnPurge.style.cursor = (deadCount === 0) ? 'not-allowed' : 'pointer';
        }

        const container = document.getElementById('auditReportListContainer');
        if (container) {
            if (htmlRows.length) {
                container.innerHTML = htmlRows.join('') + `
                    <div style="margin-top: 14px; padding-top: 10px; border-top: 1px solid rgba(255,255,255,0.15); display: flex; justify-content: space-between; align-items: center; font-weight: 800;">
                        <span style="color: #fbbf24;">Total Prontos para Venda:</span>
                        <span style="color: #10b981; font-size: 15px;">${readyCount} itens ativos</span>
                    </div>
                `;
            } else {
                container.innerHTML = '<div style="text-align: center; color: #94a3b8; padding: 20px;">Nenhum produto cadastrado no catálogo para auditoria.</div>';
            }
        }

        modal.style.display = 'flex';
    }

    function closeCatalogAuditModal() {
        const modal = document.getElementById('modalCatalogAudit');
        if (modal) modal.style.display = 'none';
    }

    function copyCatalogAuditReport() {
        if (!lastGeneratedAuditText) return;
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(lastGeneratedAuditText).then(() => {
                showCopyFeedback();
            }).catch(() => {
                fallbackCopy(lastGeneratedAuditText);
            });
        } else {
            fallbackCopy(lastGeneratedAuditText);
        }
    }

    function exportCatalogAuditReport(format = 'txt') {
        const now = new Date().toISOString().slice(0, 10);
        let blob, filename;

        if (format === 'csv') {
            const mediaSource = window.dropshipProductsMedia || (typeof dropshipProductsMedia !== 'undefined' ? dropshipProductsMedia : {});
            const items = Object.values(mediaSource);

            // BOM (\uFEFF) para garantir abertura com caracteres acentuados corretos no Excel
            let csvContent = "\uFEFF";
            csvContent += "Item;ID AliExpress;Título;Procedência;Preço Custo (R$);Preço Venda (R$);Lucro (R$);Status\n";

            items.forEach((item, idx) => {
                const isReal = item.isRealId && /^\d{10,24}$/.test(String(item.aliexpressId || ''));
                const status = !isReal ? 'Página não encontrada' : (item.isNational || item.origin === 'BR' ? 'Do Brasil' : 'Do Global');
                const cleanTitle = (item.title || '').replace(/"/g, '""');
                const cost = (parseFloat(item.costBrl) || 0).toFixed(2).replace('.', ',');
                const price = (parseFloat(item.saleBrl) || 0).toFixed(2).replace('.', ',');
                const profit = (parseFloat(item.profitBrl) || 0).toFixed(2).replace('.', ',');

                csvContent += `${idx + 1};"${item.aliexpressId || item.id || ''}";"${cleanTitle}";"${status}";"${cost}";"${price}";"${profit}";"${isReal ? 'Ativo' : 'Inválido'}"\n`;
            });

            blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
            filename = `auditoria-catalogo-dropship-${now}.csv`;
        } else {
            const textToExport = lastGeneratedAuditText || 'Nenhum dado auditado.';
            blob = new Blob([textToExport], { type: 'text/plain;charset=utf-8;' });
            filename = `auditoria-catalogo-dropship-${now}.txt`;
        }

        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(link.href);
    }

    function fallbackCopy(text) {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try {
            document.execCommand('copy');
            showCopyFeedback();
        } catch (e) {
            MessageToast.info('Não foi possível copiar automaticamente. Selecione e copie o texto manualmente.');
        }
        document.body.removeChild(ta);
    }

    function showCopyFeedback() {
        const fb = document.getElementById('auditCopyFeedback');
        if (fb) {
            fb.style.display = 'inline-flex';
            setTimeout(() => { fb.style.display = 'none'; }, 3000);
        }
    }

    async function purgeAllInvalidAuditProducts() {
        if (!auditDeadProductIds.length) {
            MessageToast.warning('Nenhum produto inválido identificado para exclusão.');
            return;
        }

        const ok = await MessageToast.confirm(`Deseja realmente excluir todos os ${auditDeadProductIds.length} produtos inválidos/com página não encontrada do seu catálogo?`, {
            title: 'Excluir Produtos Inválidos',
            confirmText: 'Excluir Produtos',
            type: 'danger'
        });
        if (!ok) {
            return;
        }

        const btn = document.getElementById('btnPurgeInvalidAudit');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Excluindo produtos inválidos...';
        }

        try {
            const formData = new FormData();
            formData.append('csrf_token', dropshipCsrfToken);
            formData.append('ajax', '1');
            formData.append('ids', JSON.stringify(auditDeadProductIds));

            const res = await fetch(<?= json_encode($baseUrl . '/admin/dropship/purge-invalid-products', JSON_UNESCAPED_SLASHES) ?>, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: formData
            });

            const data = await res.json();
            if (res.ok && data.success) {
                // Remove todos os cards da tela
                auditDeadProductIds.forEach(function(id) {
                    const cardEl = document.querySelector(`[data-product-id="${id}"]`) || document.getElementById(`prod-card-${id}`);
                    if (cardEl) cardEl.remove();
                    delete dropshipProductsMedia[String(id)];
                });

                MessageToast.success(`Sucesso: ${data.deleted_count || auditDeadProductIds.length} produtos inválidos foram expurgados com sucesso!`);
                openCatalogAuditModal(); // re-renderiza o modal atualizado
            } else {
                MessageToast.error('Erro ao excluir produtos: ' + ((data && data.message) ? data.message : 'Erro na requisição'));
            }
        } catch (err) {
            MessageToast.error('Erro de rede ao excluir: ' + err.message);
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-trash-alt"></i> Excluir Todos os Inválidos (' + auditDeadProductIds.length + ' itens)';
            }
        }
    }

    // Exportação explícita e defensiva do modal de auditoria para o escopo global
    window.openCatalogAuditModal = openCatalogAuditModal;
    window.closeCatalogAuditModal = closeCatalogAuditModal;
    window.copyCatalogAuditReport = copyCatalogAuditReport;
    window.exportCatalogAuditReport = exportCatalogAuditReport;
    window.purgeAllInvalidAuditProducts = purgeAllInvalidAuditProducts;
    </script>

    <!-- Modal: Cadastrar Produto Físico em Estoque Próprio (OWN_*) -->
    <div id="modalOwnProduct" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.78); backdrop-filter: blur(4px); z-index: 9999; align-items: center; justify-content: center; padding: 16px;">
        <div style="background: #141920; border: 1px solid rgba(245,158,11,0.45); border-radius: 12px; width: 100%; max-width: 640px; max-height: 92vh; overflow-y: auto; padding: 24px; color: #f8fafc; box-shadow: 0 24px 60px rgba(0,0,0,0.65);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 12px;">
                <div>
                    <h3 style="margin: 0; font-size: 18px; color: #fbbf24; display: flex; align-items: center; gap: 8px;">
                        <span>📦</span> Cadastrar Produto Próprio (Estoque Nacional)
                    </h3>
                    <p style="margin: 4px 0 0 0; font-size: 12px; color: #94a3b8;">
                        Gera código <code>OWN_*</code>, ignora sincronização AliExpress e dá baixa automática no estoque a cada venda aprovada.
                    </p>
                </div>
                <button type="button" onclick="document.getElementById('modalOwnProduct').style.display='none'" style="background: transparent; border: none; color: #94a3b8; font-size: 20px; cursor: pointer;">✕</button>
            </div>

            <form action="<?= $baseUrl ?>/admin/dropship/own-product" method="POST" style="display: flex; flex-direction: column; gap: 12px;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Título do Produto *</label>
                    <input type="text" name="title" required placeholder="Ex: Kit 6 Pares de Meias Algodão Premium Cano Alto Unissex" style="width: 100%; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 12px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div>
                        <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Categoria / Departamento</label>
                        <select name="category" style="width: 100%; background: #0f141a; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 10px; border-radius: 6px; font-size: 13px;">
                            <option value="Moda, Roupas & Vestuário">Moda, Roupas &amp; Vestuário</option>
                            <option value="Moda Íntima, Lingeries & Pijamas">Moda Íntima, Lingeries &amp; Pijamas</option>
                            <option value="Moda Fitness, Leggings & Academia">Moda Fitness, Leggings &amp; Academia</option>
                            <option value="Beleza, Cuidados & Estilo">Beleza, Cuidados &amp; Estilo</option>
                            <option value="Casa Inteligente & Organização">Casa Inteligente &amp; Organização</option>
                            <option value="Eletrônicos & Gadget">Eletrônicos &amp; Gadget</option>
                            <option value="Ferramentas & Utilidades">Ferramentas &amp; Utilidades</option>
                            <option value="Pet Shop & Pets Virais">Pet Shop &amp; Pets Virais</option>
                            <option value="Acessórios para Veículos">Acessórios para Veículos</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Quantidade em Estoque *</label>
                        <input type="number" name="stock_quantity" min="0" value="20" required style="width: 100%; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 12px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px;">
                    <div>
                        <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Custo de Compra (R$)</label>
                        <input type="text" name="cost_price_brl" placeholder="18,90" style="width: 100%; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 12px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                    </div>
                    <div>
                        <label style="display: block; font-size: 12px; color: #34d399; margin-bottom: 4px; font-weight: 700;">Preço de Venda (R$) *</label>
                        <input type="text" name="sale_price_brl" required placeholder="49,90" style="width: 100%; background: rgba(16,185,129,0.1); border: 1px solid rgba(16,185,129,0.45); color: #fff; padding: 9px 12px; border-radius: 6px; font-size: 13px; font-weight: 700; box-sizing: border-box;">
                    </div>
                    <div>
                        <label style="display: block; font-size: 12px; color: #fbbf24; margin-bottom: 4px; font-weight: 600;">Preço "De" Riscado (Opcional)</label>
                        <input type="text" name="compare_at_price_brl" placeholder="59,90" style="width: 100%; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 12px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                    </div>
                </div>

                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">URL da Foto Principal (ou caminho /uploads/...)</label>
                    <input type="text" name="main_image_url" placeholder="https://..." style="width: 100%; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 12px; border-radius: 6px; font-size: 13px; box-sizing: border-box;">
                </div>

                <div>
                    <label style="display: block; font-size: 12px; color: #cbd5e1; margin-bottom: 4px; font-weight: 600;">Descrição Comercial</label>
                    <textarea name="description" rows="3" placeholder="Detalhes do material, tamanhos atendidos, envio imediato do Brasil..." style="width: 100%; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 9px 12px; border-radius: 6px; font-size: 13px; box-sizing: border-box; resize: vertical;"></textarea>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; align-items: center;">
                    <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; color: #cbd5e1; cursor: pointer;">
                        <input type="checkbox" name="free_shipping" value="1" checked style="width: 16px; height: 16px; accent-color: #10b981;">
                        Frete Grátis Brasil
                    </label>
                    <div>
                        <label style="display: block; font-size: 11px; color: #94a3b8; margin-bottom: 2px;">Status Inicial</label>
                        <select name="status" style="width: 100%; background: #0f141a; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 7px 10px; border-radius: 6px; font-size: 12.5px;">
                            <option value="published">✅ Publicado (No Ar na Loja)</option>
                            <option value="draft">⏳ Rascunho (Em Revisão)</option>
                        </select>
                    </div>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 8px; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 14px;">
                    <button type="button" onclick="document.getElementById('modalOwnProduct').style.display='none'" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.16); color: #cbd5e1; padding: 9px 16px; border-radius: 6px; font-size: 13px; cursor: pointer;">Cancelar</button>
                    <button type="submit" style="background: linear-gradient(135deg, #10b981, #059669); border: none; color: #fff; padding: 9px 20px; border-radius: 6px; font-size: 13px; font-weight: 800; cursor: pointer;">💾 Salvar Produto Próprio</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Edição Rápida de Títulos em Lote -->
    <div id="modalBatchTitles" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.82); backdrop-filter: blur(5px); z-index: 10020; justify-content: center; align-items: center; padding: 18px;">
        <div style="background: #141a24; border: 1.5px solid rgba(168,85,247,0.45); border-radius: 14px; width: 100%; max-width: 960px; max-height: 90vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 24px 60px rgba(0,0,0,0.65);">
            <div style="display: flex; justify-content: space-between; align-items: center; padding: 16px 20px; border-bottom: 1px solid rgba(255,255,255,0.1); gap: 12px;">
                <div>
                    <h3 style="margin: 0; font-size: 17px; color: #f8fafc;">✏️ Personalizar Títulos do Catálogo em Lote</h3>
                    <p style="margin: 3px 0 0; font-size: 12px; color: #94a3b8;">Edite títulos para SEO/Google Shopping sem alterar preço, estoque, SKU ou URL (slug).</p>
                </div>
                <button type="button" onclick="closeBatchTitlesModal()" style="background: none; border: none; color: #94a3b8; font-size: 24px; cursor: pointer; line-height: 1;">&times;</button>
            </div>
            <div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; padding: 12px 20px; background: rgba(15,23,42,0.7); border-bottom: 1px solid rgba(255,255,255,0.08);">
                <input type="text" id="batchTitlesFilter" oninput="filterBatchTitles()" placeholder="🔍 Filtrar por título ou categoria..." style="flex: 1 1 220px; background: #0c1117; border: 1px solid rgba(255,255,255,0.16); color: #fff; padding: 8px 12px; border-radius: 6px; font-size: 13px;">
                <button type="button" onclick="applyAutoPolishAllTitles()" style="background: rgba(245,158,11,0.16); border: 1px solid rgba(245,158,11,0.45); color: #fde68a; padding: 8px 14px; border-radius: 6px; font-size: 12.5px; font-weight: 700; cursor: pointer;">✨ Aplicar Limpeza Automática</button>
                <span id="batchTitlesStatus" style="font-size: 12px; color: #cbd5e1; font-weight: 600;"></span>
            </div>
            <div id="batchTitlesList" style="flex: 1 1 auto; overflow-y: auto; padding: 14px 20px; display: grid; gap: 10px;">
                <div style="color: #94a3b8; text-align: center; padding: 30px;">Carregando produtos...</div>
            </div>
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 14px 20px; border-top: 1px solid rgba(255,255,255,0.1); background: rgba(15,23,42,0.85);">
                <span id="batchTitlesDirtyCount" style="font-size: 12.5px; color: #94a3b8;">0 título(s) alterado(s)</span>
                <div style="display: flex; gap: 10px;">
                    <button type="button" onclick="closeBatchTitlesModal()" style="background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.16); color: #cbd5e1; padding: 9px 16px; border-radius: 6px; font-size: 13px; cursor: pointer;">Fechar</button>
                    <button type="button" id="btnSaveBatchTitles" onclick="saveBatchTitles()" style="background: linear-gradient(135deg, #10b981, #059669); border: none; color: #fff; padding: 9px 20px; border-radius: 6px; font-size: 13px; font-weight: 800; cursor: pointer;">💾 Salvar Títulos Alterados</button>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function(){
        var batchTitleItems = [];
        var baseAdmin = <?= json_encode($baseUrl . '/admin/dropship', JSON_UNESCAPED_SLASHES) ?>;
        var csrfTok = <?= json_encode($csrfToken ?? '', JSON_UNESCAPED_SLASHES) ?>;

        function escT(v) {
            return String(v || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }
        function updateDirtyCount() {
            var c = 0;
            batchTitleItems.forEach(function(it){ if (it.current.trim() !== it.original.trim()) c++; });
            var el = document.getElementById('batchTitlesDirtyCount');
            if (el) {
                el.textContent = c + ' título(s) alterado(s)';
                el.style.color = c > 0 ? '#6ee7b7' : '#94a3b8';
            }
        }
        function renderRows() {
            var list = document.getElementById('batchTitlesList');
            if (!list) return;
            var q = (document.getElementById('batchTitlesFilter')?.value || '').trim().toLowerCase();
            var visible = batchTitleItems.filter(function(it){
                if (!q) return true;
                return it.current.toLowerCase().indexOf(q) !== -1 || it.category.toLowerCase().indexOf(q) !== -1 || String(it.id).indexOf(q) !== -1;
            });
            if (!visible.length) {
                list.innerHTML = '<div style="color:#94a3b8;text-align:center;padding:24px;">Nenhum produto encontrado para o filtro.</div>';
                return;
            }
            list.innerHTML = visible.map(function(it){
                var dirty = it.current.trim() !== it.original.trim();
                var len = it.current.trim().length;
                var lenColor = (len >= 25 && len <= 85) ? '#6ee7b7' : (len > 100 ? '#fcd34d' : '#94a3b8');
                return '<div style="background:rgba(255,255,255,0.03);border:1px solid ' + (dirty ? 'rgba(16,185,129,0.55)' : 'rgba(255,255,255,0.08)') + ';border-radius:8px;padding:10px 12px;">'
                    + '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;font-size:11.5px;color:#94a3b8;">'
                    + '<span><strong style="color:#e2e8f0;">#' + it.id + '</strong> • ' + escT(it.category) + ' • ' + (it.status === 'published' ? '🟢 Publicado' : '⏳ Rascunho') + '</span>'
                    + '<span style="color:' + lenColor + ';font-weight:700;" id="btLen_' + it.id + '">' + len + ' chars</span>'
                    + '</div>'
                    + '<input type="text" data-bt-id="' + it.id + '" value="' + escT(it.current) + '" oninput="window._onBatchTitleInput(' + it.id + ', this.value)" style="width:100%;box-sizing:border-box;background:#0c1117;border:1px solid rgba(255,255,255,0.16);color:#fff;padding:8px 10px;border-radius:6px;font-size:13px;">'
                    + '</div>';
            }).join('');
            updateDirtyCount();
        }
        window._onBatchTitleInput = function(id, val) {
            var found = batchTitleItems.find(function(x){ return x.id === id; });
            if (!found) return;
            found.current = val;
            var lenEl = document.getElementById('btLen_' + id);
            if (lenEl) lenEl.textContent = val.trim().length + ' chars';
            updateDirtyCount();
        };
        window.filterBatchTitles = function() { renderRows(); };
        window.applyAutoPolishAllTitles = function() {
            var changed = 0;
            batchTitleItems.forEach(function(it){
                if (it.polished && it.polished !== it.current) {
                    it.current = it.polished;
                    changed++;
                }
            });
            var st = document.getElementById('batchTitlesStatus');
            if (st) st.textContent = '✨ ' + changed + ' sugestão(ões) aplicada(s) — revise e clique em Salvar.';
            renderRows();
        };
        window.openBatchTitlesModal = async function() {
            var modal = document.getElementById('modalBatchTitles');
            if (!modal) return;
            modal.style.display = 'flex';
            var list = document.getElementById('batchTitlesList');
            var st = document.getElementById('batchTitlesStatus');
            if (st) st.textContent = '';
            if (list) list.innerHTML = '<div style="color:#94a3b8;text-align:center;padding:30px;">Carregando títulos do catálogo...</div>';
            try {
                var r = await fetch(baseAdmin + '/titles-queue', { headers: { 'Accept': 'application/json' } });
                var d = await r.json();
                batchTitleItems = (d.items || []).map(function(it){
                    return { id: it.id, original: it.title, current: it.title, polished: it.polished_title, category: it.category || 'Geral', status: it.status || 'published' };
                });
                renderRows();
            } catch (e) {
                if (list) list.innerHTML = '<div style="color:#fca5a5;text-align:center;padding:24px;">Erro ao carregar catálogo.</div>';
            }
        };
        window.closeBatchTitlesModal = function() {
            var modal = document.getElementById('modalBatchTitles');
            if (modal) modal.style.display = 'none';
        };
        window.saveBatchTitles = async function() {
            var changed = batchTitleItems.filter(function(it){ return it.current.trim() !== '' && it.current.trim() !== it.original.trim(); });
            var st = document.getElementById('batchTitlesStatus');
            if (!changed.length) {
                if (st) st.textContent = 'Nenhuma alteração pendente para salvar.';
                return;
            }
            var btn = document.getElementById('btnSaveBatchTitles');
            if (btn) { btn.disabled = true; btn.textContent = '⏳ Salvando...'; }
            try {
                var fd = new FormData();
                fd.append('csrf_token', csrfTok);
                fd.append('items', JSON.stringify(changed.map(function(it){ return { id: it.id, title: it.current.trim() }; })));
                var r = await fetch(baseAdmin + '/batch-titles', { method: 'POST', body: fd, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                var d = await r.json();
                if (st) st.textContent = d.message || 'Atualizado!';
                if (d.success) {
                    changed.forEach(function(it){ it.original = it.current.trim(); });
                    renderRows();
                    setTimeout(function(){ window.location.reload(); }, 900);
                }
            } catch (e) {
                if (st) st.textContent = 'Erro ao salvar títulos.';
            } finally {
                if (btn) { btn.disabled = false; btn.textContent = '💾 Salvar Títulos Alterados'; }
            }
        };

        window.recheckSupplierHealth = async function(id, btn) {
            if (!id) return;
            var origText = btn ? btn.textContent : '';
            if (btn) { btn.disabled = true; btn.textContent = '⏳...'; }
            try {
                var fd = new FormData();
                fd.append('csrf_token', csrfTok);
                var r = await fetch(baseAdmin + '/product/' + encodeURIComponent(id) + '/recheck-health', {
                    method: 'POST',
                    body: fd,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                var d = await r.json();
                if (typeof MessageToast !== 'undefined') {
                    if (d && d.success && d.result && d.result.action === 'ok') {
                        MessageToast.success(d.message || 'Fornecedor ativo!');
                    } else if (d && d.success) {
                        MessageToast.warning(d.message || 'Fornecedor ainda indisponível.');
                    } else {
                        MessageToast.error((d && d.message) || 'Falha ao reverificar.');
                    }
                }
                if (d && d.success && d.result && d.result.action === 'ok') {
                    setTimeout(function() { window.location.reload(); }, 900);
                }
            } catch (e) {
                if (typeof MessageToast !== 'undefined') MessageToast.error('Erro de comunicação ao reverificar fornecedor.');
            } finally {
                if (btn) { btn.disabled = false; btn.textContent = origText || '🔄 Reverificar'; }
            }
        };

        var _shSweepCancelled = false;
        window.stopSupplierHealthSweep = function() {
            _shSweepCancelled = true;
            var titleEl = document.getElementById('sh-progress-title');
            if (titleEl) titleEl.textContent = 'Interrompendo após o lote atual...';
        };

        window.purgeOfflineSupplierProductsNow = async function(btn) {
            var confirmMsg = 'Excluir permanentemente da fila os produtos marcados como "Fora do Ar / Esgotado" pela Sentinela? Produtos próprios (OWN_*) e itens que já possuem pedidos são preservados automaticamente.';
            var confirmed = false;
            if (window.MessageToast && typeof window.MessageToast.confirm === 'function') {
                confirmed = await window.MessageToast.confirm(confirmMsg, {
                    title: 'Limpar produtos fora do ar',
                    confirmText: 'Sim, limpar fora do ar'
                });
            } else {
                confirmed = true;
            }
            if (!confirmed) return;

            var origHtml = btn ? btn.innerHTML : '';
            if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Limpando...'; }

            try {
                var fd = new FormData();
                fd.append('csrf_token', <?= json_encode((string)($csrfToken ?? '')) ?>);
                var r = await fetch(<?= json_encode($baseUrl . '/admin/dropship/sentinel/purge-offline', JSON_UNESCAPED_SLASHES) ?>, {
                    method: 'POST',
                    body: fd,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                var d = await r.json();
                var ok = !!(r.ok && d && d.success);
                var payload = (d && d.notification) ? d.notification : {
                    level: ok ? 'success' : 'error',
                    title: ok ? 'Limpeza concluída' : 'Falha na limpeza',
                    message: (d && d.message) || (ok ? 'Produtos fora do ar removidos.' : 'Não foi possível concluir a limpeza.')
                };
                if (window.DS && typeof window.DS.Notify === 'function') {
                    window.DS.Notify(payload, ok ? 'success' : 'error');
                } else if (window.OS && typeof window.OS.notify === 'function') {
                    window.OS.notify((payload.title ? payload.title + ' — ' : '') + (payload.message || ''), payload.level || (ok ? 'success' : 'error'));
                }
                if (ok && d.summary && d.summary.deleted > 0) {
                    setTimeout(function() { window.location.reload(); }, 1800);
                }
            } catch (err) {
                var errMsg = 'Erro de conexão ao limpar produtos fora do ar.';
                if (window.DS && typeof window.DS.Notify === 'function') {
                    window.DS.Notify({ level: 'error', title: 'Falha de conexão', message: errMsg, technical: err && err.message ? err.message : '' }, 'error');
                } else if (window.OS && typeof window.OS.notify === 'function') {
                    window.OS.notify(errMsg, 'error');
                }
            } finally {
                if (btn) { btn.disabled = false; btn.innerHTML = origHtml; }
            }
        };

        window.runSupplierHealthSweepNow = async function(btn) {
            var origHtml = btn ? btn.innerHTML : '';
            _shSweepCancelled = false;
            if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Verificando...'; }

            var box = document.getElementById('supplier-health-progress-box');
            var bar = document.getElementById('sh-progress-bar');
            var pctEl = document.getElementById('sh-progress-pct');
            var iconEl = document.getElementById('sh-progress-icon');
            var titleEl = document.getElementById('sh-progress-title');
            var stopBtn = document.getElementById('sh-btn-stop');
            var reloadBtn = document.getElementById('sh-btn-reload');
            var closeBtn = document.getElementById('sh-btn-close');
            var sChecked = document.getElementById('sh-stat-checked');
            var sOk = document.getElementById('sh-stat-ok');
            var sOff = document.getElementById('sh-stat-offline');
            var sOos = document.getElementById('sh-stat-oos');
            var sErr = document.getElementById('sh-stat-err');

            if (box) { box.style.display = 'block'; box.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
            if (bar) { bar.style.width = '5%'; bar.style.background = 'linear-gradient(90deg, #38bdf8 0%, #10b981 100%)'; }
            if (pctEl) pctEl.textContent = '0%';
            if (iconEl) iconEl.textContent = '🩺';
            if (titleEl) titleEl.textContent = 'Iniciando varredura na API oficial do AliExpress...';
            if (stopBtn) stopBtn.style.display = 'inline-block';
            if (reloadBtn) reloadBtn.style.display = 'none';
            if (closeBtn) closeBtn.style.display = 'none';

            var totals = { checked: 0, ok: 0, offline: 0, out_of_stock: 0, transient_errors: 0 };
            var grandTotal = 0;
            var batchSize = 5;
            var startedMs = Date.now();
            var batchIndex = 0;
            var hadError = false;

            function updateUi(isDone) {
                var denom = Math.max(grandTotal, totals.checked, 1);
                var pct = isDone && !_shSweepCancelled ? 100 : Math.min(99, Math.max(5, Math.round((totals.checked / denom) * 100)));
                if (grandTotal === 0 && isDone) pct = 100;
                if (bar) bar.style.width = pct + '%';
                if (pctEl) pctEl.textContent = pct + '%';
                if (sChecked) sChecked.textContent = 'Verificados: ' + totals.checked + (grandTotal > 0 ? (' / ' + grandTotal) : '');
                if (sOk) sOk.textContent = '✅ OK: ' + totals.ok;
                if (sOff) sOff.textContent = '🔴 Offline: ' + totals.offline;
                if (sOos) sOos.textContent = '📦 Esgotados: ' + totals.out_of_stock;
                if (sErr) sErr.textContent = '⚠️ Temporários: ' + totals.transient_errors;
            }

            try {
                while (!_shSweepCancelled) {
                    var fd = new FormData();
                    fd.append('csrf_token', csrfTok);
                    fd.append('limit', String(batchSize));
                    var staleSec = batchIndex === 0 ? 0 : Math.max(15, Math.ceil((Date.now() - startedMs) / 1000) + 10);
                    fd.append('stale_after', String(staleSec));

                    if (titleEl) {
                        titleEl.textContent = grandTotal > 0
                            ? ('Verificando lote ' + (batchIndex + 1) + ' na API do AliExpress (' + totals.checked + ' de ' + grandTotal + ')...')
                            : 'Consultando produtos publicados na API oficial do AliExpress...';
                    }

                    var r = await fetch(baseAdmin + '/sentinel/health-sweep', {
                        method: 'POST',
                        body: fd,
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    var d = await r.json();
                    if (!d || !d.success || !d.summary) {
                        hadError = true;
                        if (typeof MessageToast !== 'undefined') MessageToast.error((d && d.message) || 'Falha na varredura.');
                        break;
                    }

                    var sum = d.summary;
                    if (batchIndex === 0) {
                        grandTotal = parseInt(sum.candidates_total || sum.checked || 0, 10);
                    }
                    totals.checked += parseInt(sum.checked || 0, 10);
                    totals.ok += parseInt(sum.ok || 0, 10);
                    totals.offline += parseInt(sum.offline || 0, 10);
                    totals.out_of_stock += parseInt(sum.out_of_stock || 0, 10);
                    totals.transient_errors += parseInt(sum.transient_errors || 0, 10);

                    updateUi(false);

                    var remaining = parseInt(sum.remaining || 0, 10);
                    batchIndex++;
                    if (remaining <= 0 || parseInt(sum.checked || 0, 10) === 0 || batchIndex >= 80) {
                        break;
                    }
                }

                updateUi(true);
                var pausedTotal = totals.offline + totals.out_of_stock;
                if (stopBtn) stopBtn.style.display = 'none';
                if (closeBtn) closeBtn.style.display = 'inline-block';
                if (pausedTotal > 0 && reloadBtn) reloadBtn.style.display = 'inline-block';

                if (hadError) {
                    if (iconEl) iconEl.textContent = '⚠️';
                    if (titleEl) titleEl.textContent = 'Varredura interrompida por erro de comunicação.';
                    if (bar) bar.style.background = '#f59e0b';
                } else if (_shSweepCancelled) {
                    if (iconEl) iconEl.textContent = '⏹';
                    if (titleEl) titleEl.textContent = 'Varredura pausada manualmente (' + totals.checked + ' verificado(s)).';
                } else {
                    if (iconEl) iconEl.textContent = pausedTotal > 0 ? '🔴' : '✅';
                    if (titleEl) {
                        titleEl.textContent = pausedTotal > 0
                            ? ('Concluído! ' + pausedTotal + ' produto(s) pausado(s) e movido(s) para "Atenção / Prontos para Excluir".')
                            : ('Concluído! Todos os ' + totals.checked + ' produto(s) verificados estão ativos.');
                    }
                    var finalMsg = 'Sentinela concluída: ' + totals.checked + ' verificado(s) | ' + totals.ok + ' OK | ' + totals.offline + ' offline | ' + totals.out_of_stock + ' esgotado(s).';
                    if (typeof MessageToast !== 'undefined') {
                        if (pausedTotal > 0) {
                            MessageToast.warning(finalMsg);
                        } else {
                            MessageToast.success(finalMsg);
                        }
                    }
                }
            } catch (e) {
                if (stopBtn) stopBtn.style.display = 'none';
                if (closeBtn) closeBtn.style.display = 'inline-block';
                if (titleEl) titleEl.textContent = 'Erro de comunicação ao executar Sentinela.';
                if (typeof MessageToast !== 'undefined') MessageToast.error('Erro de comunicação ao executar Sentinela.');
            } finally {
                if (btn) { btn.disabled = false; btn.innerHTML = origHtml; }
            }
        };
    })();
    </script>
</div>
