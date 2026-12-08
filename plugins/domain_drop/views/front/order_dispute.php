<?php
$baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$oRef = (string)($order['order_ref'] ?? '');
$productTitle = (string)($order['product_title'] ?? 'Pedido na Loja');
$totalBrl = number_format((float)($order['total_paid_brl'] ?? 0.0), 2, ',', '.');
$statusRaw = strtolower((string)($order['status'] ?? 'paid'));
$trackingCode = trim((string)($order['tracking_code'] ?? ''));
$createdAt = !empty($order['created_at']) ? date('d/m/Y H:i', strtotime((string)$order['created_at'])) : '—';
$orderItems = is_array($order['items'] ?? null) ? $order['items'] : [];
$disputesList = is_array($disputes ?? null) ? $disputes : [];

$reasonLabels = [
    'produto_danificado' => 'Produto chegou com defeito / avaria',
    'item_errado'        => 'Item errado ou peça faltando',
    'entrega_atrasada'   => 'Não recebido / Entrega atrasada / Extravio',
    'arrependimento'     => 'Arrependimento / Devolução (7 dias CDC)',
    'duvida_entrega'     => 'Dúvida sobre prazo / rastreio',
    'duvida_produto'     => 'Dúvida sobre funcionamento / garantia',
    'observacao_pedido'  => 'Observação sobre o pedido',
    'outro'              => 'Outro motivo',
];

$resolutionLabels = [
    'full_refund'    => '💰 Reembolso Total',
    'partial_refund' => '💵 Reembolso Parcial (ficar com o produto)',
    'replacement'    => '🔄 Reenvio / Troca do Produto',
    'support'        => '💬 Apenas Suporte / Informação',
];

$leg1Labels = [
    'pending'          => ['label' => '⏳ Em Análise pela Loja', 'color' => '#fcd34d', 'bg' => 'rgba(245,158,11,0.16)'],
    'refunded'         => ['label' => '✅ Reembolso Total Aprovado', 'color' => '#6ee7b7', 'bg' => 'rgba(16,185,129,0.18)'],
    'partial_refunded' => ['label' => '✅ Reembolso Parcial Aprovado', 'color' => '#6ee7b7', 'bg' => 'rgba(16,185,129,0.18)'],
    'replaced'         => ['label' => '🔄 Reenvio Autorizado', 'color' => '#38bdf8', 'bg' => 'rgba(56,189,248,0.18)'],
    'rejected'         => ['label' => '❌ Encerrado sem Reembolso', 'color' => '#fca5a5', 'bg' => 'rgba(239,68,68,0.18)'],
];
?>
<div style="max-width: 960px; margin: 36px auto; padding: 0 18px; color: #e2e8f0;">
    <div style="margin-bottom: 18px;">
        <a href="<?= $e($baseUrl) ?>/meus-pedidos" style="color: #F0D060; text-decoration: none; font-size: 13px; font-weight: 700;">
            &larr; Voltar para Meus Pedidos
        </a>
    </div>

    <?php if (!empty($flash['msg'])): ?>
        <?php $isErr = ($flash['type'] ?? '') === 'error'; ?>
        <div style="margin-bottom: 18px; padding: 14px 18px; border-radius: 10px; font-size: 13.5px; background: <?= $isErr ? 'rgba(239,68,68,0.14)' : 'rgba(16,185,129,0.14)' ?>; border: 1px solid <?= $isErr ? 'rgba(239,68,68,0.45)' : 'rgba(16,185,129,0.45)' ?>; color: <?= $isErr ? '#fca5a5' : '#6ee7b7' ?>;">
            <?= $e($flash['msg']) ?>
        </div>
    <?php endif; ?>

    <!-- Cabeçalho & Resumo do Pedido Selecionado -->
    <div style="background: linear-gradient(145deg, #101724 0%, #0b0f17 100%); border: 1px solid rgba(212, 175, 55, 0.35); border-radius: 16px; padding: 24px; margin-bottom: 22px;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;">
            <div>
                <span style="font-size: 11px; font-weight: 800; letter-spacing: 0.8px; color: #F0D060; text-transform: uppercase;">
                    ⚖️ Central de Resolução, Devolução &amp; Garantia
                </span>
                <h1 style="margin: 6px 0 6px 0; font-size: 22px; font-weight: 800; color: #fff;">
                    Pedido <span style="font-family: monospace; color: #45f3ff;"><?= $e($oRef) ?></span>
                </h1>
                <div style="font-size: 14px; color: #e2e8f0; font-weight: 600;">
                    📦 <?= $e($productTitle) ?>
                </div>
            </div>
            <div style="text-align: right;">
                <div style="font-size: 11.5px; color: #94a3b8;">Valor Pago</div>
                <div style="font-size: 22px; font-weight: 900; color: #5cd67d;">R$ <?= $e($totalBrl) ?></div>
                <div style="font-size: 11.5px; color: #94a3b8; margin-top: 2px;">Data: <?= $e($createdAt) ?></div>
            </div>
        </div>

        <div style="display: flex; flex-wrap: wrap; gap: 12px; margin-top: 16px; padding-top: 14px; border-top: 1px solid rgba(255,255,255,0.08); font-size: 12.5px; color: #cbd5e1;">
            <span>Status: <strong style="color: #fff;"><?= $e(strtoupper($statusRaw)) ?></strong></span>
            <?php if ($trackingCode !== ''): ?>
                <span>• Rastreio: <strong style="color: #45f3ff; font-family: monospace;"><?= $e($trackingCode) ?></strong></span>
            <?php endif; ?>
            <span>• Garantia: <strong style="color: #6ee7b7;">Intermediação direta pela RachidD.com (CDC)</strong></span>
        </div>

        <div style="margin-top: 14px; padding: 12px 14px; border-radius: 10px; background: rgba(69,243,255,0.06); border: 1px solid rgba(69,243,255,0.22); font-size: 12.5px; color: #cbd5e1; line-height: 1.5;">
            🛡️ <strong>Como funciona a resolução:</strong> você trata diretamente com a <strong>RachidD.com</strong> (reembolso, reembolso parcial ou reenvio).
            Envie fotos ou vídeo nítidos do produto/embalagem — usamos as mesmas provas para agilizar sua solução e acionar o fornecedor automaticamente.
        </div>
    </div>

    <!-- Formulário de Abertura de Disputa Específica deste Pedido -->
    <div style="background: rgba(15, 23, 36, 0.94); border: 1px solid rgba(255,255,255,0.09); border-radius: 14px; padding: 24px; margin-bottom: 24px;">
        <h2 style="margin: 0 0 6px 0; font-size: 18px; font-weight: 800; color: #fff;">📝 Abrir Nova Solicitação / Disputa para este Pedido</h2>
        <p style="margin: 0 0 18px 0; font-size: 13px; color: #94a3b8;">
            Todos os dados do pedido já estão vinculados automaticamente. Selecione o motivo, a solução desejada e anexe as provas.
        </p>

        <form method="POST" action="<?= $e($baseUrl) ?>/minha-conta/reclamar" enctype="multipart/form-data" style="display: flex; flex-direction: column; gap: 15px;">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken ?? '') ?>">
            <input type="hidden" name="order_ref" value="<?= $e($oRef) ?>">
            <input type="hidden" name="return_to" value="dispute">

            <?php if (count($orderItems) > 1): ?>
                <div>
                    <label for="disp-item" style="display: block; font-size: 12.5px; font-weight: 700; color: #cbd5e1; margin-bottom: 6px;">
                        Qual item deste pedido apresentou problema? *
                    </label>
                    <select id="disp-item" name="affected_item" required style="width: 100%; box-sizing: border-box; padding: 11px 12px; background: #090d14; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13.5px;">
                        <option value="Todos os itens do pedido">Todos os itens do pedido</option>
                        <?php foreach ($orderItems as $it): ?>
                            <?php $itLabel = (int)($it['quantity'] ?? 1) . 'x ' . (string)($it['title'] ?? 'Produto') . (!empty($it['sku']) ? ' [' . (string)$it['sku'] . ']' : ''); ?>
                            <option value="<?= $e($itLabel) ?>"><?= $e($itLabel) ?> — R$ <?= number_format((float)($it['subtotal'] ?? 0), 2, ',', '.') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php else: ?>
                <input type="hidden" name="affected_item" value="<?= $e($productTitle) ?>">
            <?php endif; ?>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px;">
                <div>
                    <label for="disp-reason" style="display: block; font-size: 12.5px; font-weight: 700; color: #cbd5e1; margin-bottom: 6px;">Motivo da Disputa *</label>
                    <select id="disp-reason" name="reason" required style="width: 100%; box-sizing: border-box; padding: 11px 12px; background: #090d14; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13.5px;">
                        <option value="produto_danificado">Produto chegou com defeito / avaria</option>
                        <option value="item_errado">Item errado ou com peças faltando</option>
                        <option value="entrega_atrasada">Não recebido / Entrega atrasada / Extravio</option>
                        <option value="arrependimento">Devolução por arrependimento (7 dias CDC)</option>
                        <option value="duvida_entrega">Dúvida sobre entrega / rastreamento</option>
                        <option value="duvida_produto">Dúvida sobre uso / garantia</option>
                        <option value="outro">Outro motivo</option>
                    </select>
                </div>

                <div>
                    <label for="disp-resolution" style="display: block; font-size: 12.5px; font-weight: 700; color: #cbd5e1; margin-bottom: 6px;">Solução Desejada *</label>
                    <select id="disp-resolution" name="desired_resolution" required style="width: 100%; box-sizing: border-box; padding: 11px 12px; background: #090d14; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13.5px;">
                        <option value="full_refund">💰 Reembolso Total (R$ <?= $e($totalBrl) ?>)</option>
                        <option value="partial_refund">💵 Reembolso Parcial (ficar com o produto)</option>
                        <option value="replacement">🔄 Reenvio / Troca do Produto</option>
                        <option value="support">💬 Apenas Suporte / Esclarecimento</option>
                    </select>
                </div>
            </div>

            <div>
                <label for="disp-desc" style="display: block; font-size: 12.5px; font-weight: 700; color: #cbd5e1; margin-bottom: 6px;">Descreva o ocorrido em detalhes *</label>
                <textarea id="disp-desc" name="description" rows="4" required minlength="10" placeholder="Conte exatamente o que aconteceu com o produto ou entrega..." style="width: 100%; box-sizing: border-box; padding: 12px; background: #090d14; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13.5px; resize: vertical;"></textarea>
            </div>

            <div>
                <label for="disp-files" style="display: block; font-size: 12.5px; font-weight: 700; color: #cbd5e1; margin-bottom: 6px;">
                    Provas (Fotos do produto, etiqueta da embalagem ou comprovante PDF — até 4 arquivos de 5 MB)
                </label>
                <input id="disp-files" type="file" name="evidences[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" style="width: 100%; box-sizing: border-box; padding: 11px; background: rgba(0,0,0,0.4); border: 1px dashed rgba(212,175,55,0.45); border-radius: 8px; color: #cbd5e1; font-size: 12.5px;">
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap;">
                <a href="<?= $e($baseUrl) ?>/meus-pedidos" style="padding: 12px 18px; border-radius: 9px; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #cbd5e1; text-decoration: none; font-weight: 700; font-size: 13.5px;">
                    Cancelar
                </a>
                <button type="submit" style="padding: 12px 24px; border: none; border-radius: 9px; background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); color: #0b0f17; font-weight: 800; font-size: 14px; cursor: pointer;">
                    ⚖️ Enviar Disputa / Solicitação ➔
                </button>
            </div>
        </form>
    </div>

    <!-- Histórico de Disputas deste Pedido -->
    <div style="background: rgba(15, 23, 36, 0.9); border: 1px solid rgba(255,255,255,0.08); border-radius: 14px; padding: 24px;">
        <h2 style="margin: 0 0 14px 0; font-size: 17px; font-weight: 800; color: #fff;">
            📋 Histórico de Tratativas deste Pedido (<?= count($disputesList) ?>)
        </h2>

        <?php if (empty($disputesList)): ?>
            <div style="padding: 18px; border-radius: 10px; background: rgba(0,0,0,0.28); border: 1px dashed rgba(255,255,255,0.12); color: #94a3b8; font-size: 13px;">
                Nenhuma disputa aberta para o pedido <strong><?= $e($oRef) ?></strong> até o momento.
            </div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <?php foreach ($disputesList as $disp): ?>
                    <?php
                    $rKey = (string)($disp['reason'] ?? 'outro');
                    $resKey = (string)($disp['desired_resolution'] ?? 'full_refund');
                    $leg1Key = (string)($disp['customer_leg_status'] ?? 'pending');
                    $leg1 = $leg1Labels[$leg1Key] ?? $leg1Labels['pending'];
                    $refundVal = isset($disp['customer_refund_brl']) && $disp['customer_refund_brl'] !== null
                        ? number_format((float)$disp['customer_refund_brl'], 2, ',', '.')
                        : null;
                    ?>
                    <div style="padding: 16px; border-radius: 10px; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.08);">
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px;">
                            <div>
                                <strong style="color: #fff; font-size: 13.5px;"><?= $e($reasonLabels[$rKey] ?? $rKey) ?></strong>
                                <span style="margin-left: 8px; font-size: 12px; color: #94a3b8;">
                                    • <?= $e($resolutionLabels[$resKey] ?? $resKey) ?>
                                </span>
                            </div>
                            <span style="font-size: 11.5px; font-weight: 700; padding: 4px 10px; border-radius: 99px; background: <?= $leg1['bg'] ?>; color: <?= $leg1['color'] ?>;">
                                <?= $e($leg1['label']) ?><?= $refundVal !== null ? ' (R$ ' . $e($refundVal) . ')' : '' ?>
                            </span>
                        </div>

                        <p style="margin: 6px 0 8px 0; font-size: 13px; color: #cbd5e1; line-height: 1.55;">
                            <?= nl2br($e($disp['description'] ?? '')) ?>
                        </p>

                        <?php if (!empty($disp['resolution_notes'])): ?>
                            <div style="margin-top: 8px; padding: 10px 12px; border-radius: 8px; background: rgba(16,185,129,0.08); border: 1px solid rgba(16,185,129,0.3); font-size: 12.5px; color: #d1fae5;">
                                <strong>Resposta da Equipe RachidD.com:</strong> <?= nl2br($e($disp['resolution_notes'])) ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($disp['rma']) && is_array($disp['rma'])): ?>
                            <?php
                            $rma = $disp['rma'];
                            $rmaSt = (string)($rma['status'] ?? 'authorized');
                            $rmaLabels = [
                                'requested'          => 'Solicitado',
                                'authorized'         => 'Autorizado — Aguardando Postagem',
                                'in_transit'         => 'Em Trânsito de Devolução',
                                'received'           => 'Recebido pela Loja',
                                'inspected_approved' => 'Conferido & Aprovado',
                                'inspected_rejected' => 'Conferido & Rejeitado',
                                'cancelled'          => 'Cancelado',
                            ];
                            ?>
                            <div style="margin-top: 10px; padding: 12px 14px; border-radius: 8px; background: rgba(168,85,247,0.09); border: 1px solid rgba(168,85,247,0.35); font-size: 12.5px; color: #f3e8ff;">
                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px;">
                                    <strong>📦 Devolução Física (<?= $e($rma['rma_code'] ?? 'RMA') ?>)</strong>
                                    <span style="font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 99px; background: rgba(168,85,247,0.22); color: #e9d5ff;">
                                        <?= $e($rmaLabels[$rmaSt] ?? $rmaSt) ?>
                                    </span>
                                </div>
                                <?php if (!empty($rma['return_address'])): ?>
                                    <div style="margin-bottom: 6px; color: #cbd5e1;"><strong>Endereço para Devolução:</strong> <?= nl2br($e($rma['return_address'])) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($rma['label_url'])): ?>
                                    <div style="margin-bottom: 6px;">
                                        <a href="<?= $e($rma['label_url']) ?>" target="_blank" rel="noopener noreferrer" style="color: #F0D060; font-weight: 700; text-decoration: underline;">🏷️ Baixar Etiqueta / Código de Postagem ↗</a>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($rma['return_tracking'])): ?>
                                    <div style="color: #45f3ff; font-family: monospace;">Rastreio da Devolução: <strong><?= $e($rma['return_tracking']) ?></strong><?= !empty($rma['return_carrier']) ? ' (' . $e($rma['return_carrier']) . ')' : '' ?></div>
                                <?php elseif ($rmaSt === 'authorized'): ?>
                                    <form method="POST" action="<?= $e($baseUrl) ?>/meus-pedidos/disputa/<?= $e(rawurlencode($oRef)) ?>/rma-rastreio" style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px;">
                                        <input type="hidden" name="csrf_token" value="<?= $e($csrfToken ?? '') ?>">
                                        <input type="hidden" name="dispute_id" value="<?= (int)($disp['id'] ?? 0) ?>">
                                        <input type="text" name="return_carrier" value="<?= $e($rma['return_carrier'] ?? 'Correios') ?>" placeholder="Transportadora" style="width: 130px; padding: 7px 10px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.2); background: #090d14; color: #fff; font-size: 12px;">
                                        <input type="text" name="return_tracking" required placeholder="Informe o código de rastreio postado" style="flex: 1; min-width: 180px; padding: 7px 10px; border-radius: 6px; border: 1px solid rgba(69,243,255,0.4); background: #090d14; color: #45f3ff; font-size: 12px; font-family: monospace;">
                                        <button type="submit" style="padding: 7px 14px; border: none; border-radius: 6px; background: #a855f7; color: #fff; font-weight: 700; font-size: 12px; cursor: pointer;">Enviar Rastreio</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($disp['attachments'])): ?>
                            <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 10px;">
                                <?php foreach ($disp['attachments'] as $att): ?>
                                    <a href="<?= $e($baseUrl) ?>/dropship/disputes/attachment/<?= (int)($disp['id'] ?? 0) ?>/<?= $e(rawurlencode((string)($att['filename'] ?? ''))) ?>" target="_blank" style="font-size: 11.5px; color: #93c5fd; background: rgba(59,130,246,0.14); border: 1px solid rgba(59,130,246,0.35); padding: 4px 10px; border-radius: 6px; text-decoration: none;">
                                        📎 <?= $e($att['original_name'] ?? $att['filename'] ?? 'Anexo') ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
