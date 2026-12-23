<?php
$baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$customerName = (string)($customer['name'] ?? 'Cliente');
$customerEmail = (string)($customer['email'] ?? '');
$trackQuery = (string)($trackQuery ?? '');
$trackedOrder = $trackedOrder ?? null;
$trackedCodeOnly = (string)($trackedCodeOnly ?? '');
$sdkEvents = is_array($sdkEvents ?? null) ? $sdkEvents : [];
$sdkOfficialUrl = (string)($sdkOfficialUrl ?? '');

// Dados de Endereço e Contato Salvos do Cliente
$shippingData = is_array($customer['parsed_shipping_address'] ?? null) ? $customer['parsed_shipping_address'] : [];
$custZip = (string)($customer['shipping_zip'] ?? ($shippingData['zip'] ?? ''));
$custStreet = (string)($customer['shipping_address'] ?? ($shippingData['street'] ?? ''));
$custNumber = (string)($customer['shipping_number'] ?? ($shippingData['number'] ?? ''));
$custComplement = (string)($customer['shipping_complement'] ?? ($shippingData['complement'] ?? ''));
$custNeighborhood = (string)($customer['shipping_neighborhood'] ?? ($shippingData['neighborhood'] ?? ''));
$custCity = (string)($customer['shipping_city'] ?? ($shippingData['city'] ?? ''));
$custState = (string)($customer['shipping_state'] ?? ($shippingData['state'] ?? ''));
$custPhone = (string)($customer['phone'] ?? ($shippingData['phone'] ?? ''));
$custCpf = (string)($customer['cpf'] ?? ($shippingData['cpf'] ?? ''));
$hasSavedAddress = ($custZip !== '' && $custStreet !== '');

$statusStepsMap = [
    'pending'    => ['label' => 'Aguardando Pagamento / Processamento', 'step' => 1, 'color' => '#fbbf24'],
    'paid'       => ['label' => 'Pagamento Confirmado • Em Curadoria', 'step' => 2, 'color' => '#38bdf8'],
    'processing' => ['label' => 'Em Separação no Fornecedor', 'step' => 3, 'color' => '#60a5fa'],
    'shipped'    => ['label' => 'Enviado • Código de Rastreio Gerado', 'step' => 4, 'color' => '#45f3ff'],
    'delivered'  => ['label' => 'Entregue ao Destinatário', 'step' => 5, 'color' => '#00d284'],
    'refunded'   => ['label' => 'Pedido Reembolsado', 'step' => 0, 'color' => '#f87171'],
    'cancelled'  => ['label' => 'Pedido Cancelado / Estornado', 'step' => 0, 'color' => '#f87171'],
];

$reasonLabels = [
    'duvida_entrega'     => 'Dúvida sobre Prazo / Rastreio / Entrega',
    'observacao_pedido'  => 'Observação / Instrução sobre o Pedido',
    'duvida_produto'     => 'Dúvida sobre Funcionamento / Garantia',
    'produto_danificado' => 'Reclamação: Produto com Dano / Avaria',
    'entrega_atrasada'   => 'Reclamação: Entrega Atrasada / Extravio',
    'item_errado'        => 'Reclamação: Item Errado / Peça Faltando',
    'arrependimento'     => 'Devolução Grátis / Garantia 7 a 15 dias',
    'outro'              => 'Outro Assunto / Solicitação',
];
?>
<div style="max-width: 1120px; margin: 40px auto; padding: 0 18px; color: #e2e8f0;">
    <!-- Topo da Conta -->
    <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px; background: linear-gradient(145deg, #101724 0%, #0b0f17 100%); border: 1px solid rgba(212, 175, 55, 0.3); border-radius: 16px; padding: 24px 28px; margin-bottom: 24px;">
        <div>
            <span style="font-size: 11px; font-weight: 800; letter-spacing: 0.8px; color: #F0D060; text-transform: uppercase;">Espaço do Cliente • Rastreio, Pedidos &amp; Atendimento</span>
            <h1 style="margin: 6px 0 4px 0; font-size: 24px; font-weight: 800; color: #fff;">Olá, <?= $e($customerName) ?></h1>
            <p style="margin: 0; font-size: 13px; color: #94a3b8;">E-mail: <?= $e($customerEmail) ?></p>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <a href="#meus-pedidos" style="padding: 10px 16px; border-radius: 9px; background: rgba(240,208,96,0.16); border: 1px solid rgba(240,208,96,0.45); color: #F0D060; font-weight: 700; text-decoration: none; font-size: 13px;">📦 Meus Pedidos</a>
            <a href="<?= $e($baseUrl) ?>/carrinho" style="padding: 10px 16px; border-radius: 9px; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.16); color: #e2e8f0; font-weight: 700; text-decoration: none; font-size: 13px;">🛒 Meu Carrinho</a>
            <a href="#meu-endereco" style="padding: 10px 16px; border-radius: 9px; background: rgba(0,210,132,0.12); border: 1px solid rgba(0,210,132,0.35); color: #6ee7b7; font-weight: 700; text-decoration: none; font-size: 13px;">📍 Meu Endereço</a>
            <a href="#rastreio-cliente" style="padding: 10px 16px; border-radius: 9px; background: rgba(69,243,255,0.12); border: 1px solid rgba(69,243,255,0.35); color: #45f3ff; font-weight: 700; text-decoration: none; font-size: 13px;">🛰️ Rastrear Encomenda</a>
            <a href="<?= $e($baseUrl) ?>/loja" style="padding: 10px 16px; border-radius: 9px; background: rgba(212,175,55,0.14); border: 1px solid rgba(212,175,55,0.4); color: #F0D060; font-weight: 700; text-decoration: none; font-size: 13px;">🛍️ Continuar Comprando</a>
            <a href="<?= $e($baseUrl) ?>/sair" style="padding: 10px 16px; border-radius: 9px; background: rgba(239,68,68,0.12); border: 1px solid rgba(239,68,68,0.35); color: #fca5a5; font-weight: 700; text-decoration: none; font-size: 13px;">Sair</a>
        </div>
    </div>

    <?php if (!empty($flash['msg'])): ?>
        <?php $isErr = ($flash['type'] ?? '') === 'error'; ?>
        <div style="margin-bottom: 20px; padding: 14px 18px; border-radius: 10px; font-size: 13.5px; background: <?= $isErr ? 'rgba(239,68,68,0.14)' : 'rgba(16,185,129,0.14)' ?>; border: 1px solid <?= $isErr ? 'rgba(239,68,68,0.45)' : 'rgba(16,185,129,0.45)' ?>; color: <?= $isErr ? '#fca5a5' : '#6ee7b7' ?>;">
            <?= $e($flash['msg']) ?>
        </div>
    <?php endif; ?>

    <!-- BLOCO: MEU ENDEREÇO DE ENTREGA & DADOS DE CONTATO (ESTILO E-COMMERCE PROFISSIONAL) -->
    <div id="meu-endereco" style="background: linear-gradient(145deg, rgba(16, 23, 38, 0.96) 0%, rgba(10, 14, 24, 0.98) 100%); border: 1px solid rgba(0, 210, 132, 0.35); border-radius: 14px; padding: 24px; margin-bottom: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 18px;">
            <div>
                <span style="display: inline-block; padding: 3px 10px; border-radius: 99px; background: rgba(0,210,132,0.12); border: 1px solid rgba(0,210,132,0.35); color: #6ee7b7; font-size: 11px; font-weight: 700; margin-bottom: 6px;">
                    📍 Cadastro de Endereço &amp; Contato Padrão
                </span>
                <h2 style="margin: 0; font-size: 19px; font-weight: 800; color: #fff;">Meu Endereço de Entrega &amp; Contato</h2>
                <p style="margin: 4px 0 0 0; font-size: 13px; color: #94a3b8;">
                    Deixe seu endereço completo e telefone cadastrados. Em futuras compras na RachidD Store, esses dados serão autocompletados no checkout com 1 clique!
                </p>
            </div>
            <?php if ($hasSavedAddress): ?>
                <button type="button" onclick="toggleAddressEditForm()" id="btn_toggle_address_form" style="padding: 9px 15px; border-radius: 8px; background: rgba(0,210,132,0.15); border: 1px solid #00d284; color: #6ee7b7; font-weight: 700; font-size: 12.5px; cursor: pointer;">
                    ✏️ Alterar Endereço
                </button>
            <?php endif; ?>
        </div>

        <?php if ($hasSavedAddress): ?>
            <!-- Card Resumo do Endereço Cadastrado -->
            <div id="address_saved_card" style="background: rgba(0,0,0,0.38); border: 1px solid rgba(0,210,132,0.25); border-radius: 12px; padding: 18px; margin-bottom: 18px;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px solid rgba(255,255,255,0.08);">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span style="font-size: 18px;">🏠</span>
                        <div>
                            <strong style="color: #fff; font-size: 14.5px;">Endereço de Entrega Principal</strong>
                            <span style="display: inline-block; margin-left: 8px; padding: 2px 8px; border-radius: 99px; background: rgba(0,210,132,0.15); border: 1px solid rgba(0,210,132,0.35); color: #00d284; font-size: 11px; font-weight: 700;">
                                ● Salvo para Compras
                            </span>
                        </div>
                    </div>
                    <span style="font-size: 12px; color: #94a3b8;">CEP: <strong style="color: #45f3ff; font-family: monospace; font-size: 13px;"><?= $e($custZip) ?></strong></span>
                </div>

                <div style="font-size: 13.5px; color: #e2e8f0; line-height: 1.6;">
                    <div>
                        <strong style="color: #fff;"><?= $e($custStreet) ?>, Nº <?= $e($custNumber) ?></strong>
                        <?php if ($custComplement !== ''): ?>
                            <span style="color: #94a3b8;">(<?= $e($custComplement) ?>)</span>
                        <?php endif; ?>
                    </div>
                    <div style="color: #cbd5e1;">
                        Bairro <?= $e($custNeighborhood) ?> — <?= $e($custCity) ?> / <?= $e($custState) ?>
                    </div>
                    <div style="margin-top: 8px; padding-top: 8px; border-top: 1px dashed rgba(255,255,255,0.08); font-size: 12.5px; color: #94a3b8; display: flex; flex-wrap: wrap; gap: 16px;">
                        <?php if ($custPhone !== ''): ?>
                            <span>📞 WhatsApp / Telefone: <strong style="color: #cbd5e1;"><?= $e($custPhone) ?></strong></span>
                        <?php endif; ?>
                        <?php if ($custCpf !== ''): ?>
                            <span>📄 CPF: <strong style="color: #cbd5e1;"><?= $e($custCpf) ?></strong></span>
                        <?php endif; ?>
                        <span>👤 Destinatário: <strong style="color: #cbd5e1;"><?= $e($customerName) ?></strong></span>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Formulário de Cadastro / Edição do Endereço -->
        <div id="address_edit_container" style="<?= $hasSavedAddress ? 'display: none;' : '' ?>">
            <form method="POST" action="<?= $e($baseUrl) ?>/minha-conta/endereco" style="display: flex; flex-direction: column; gap: 14px;">
                <input type="hidden" name="csrf_token" value="<?= $e($csrfToken ?? '') ?>">

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px;">
                    <div>
                        <label for="acc_name" style="display: block; font-size: 12px; font-weight: 700; color: #cbd5e1; margin-bottom: 5px;">Nome Completo do Destinatário (igual ao CPF) *</label>
                        <input id="acc_name" type="text" name="name" value="<?= $e($customerName) ?>" required placeholder="Nome completo sem abreviações (igual ao CPF)" style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: #06090e; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13.5px;">
                        <div style="font-size: 11px; color: #94a3b8; margin-top: 4px;">Usado na conferência alfandegária e emissão fiscal junto à Receita Federal.</div>
                    </div>
                    <div>
                        <label for="acc_phone" style="display: block; font-size: 12px; font-weight: 700; color: #cbd5e1; margin-bottom: 5px;">Telefone / WhatsApp de Contato</label>
                        <input id="acc_phone" type="tel" name="phone" value="<?= $e($custPhone) ?>" maxlength="15" oninput="formatAccountPhone(this)" placeholder="(11) 99999-9999" style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: #06090e; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13.5px;">
                    </div>
                    <div>
                        <label for="acc_cpf" style="display: block; font-size: 12px; font-weight: 700; color: #cbd5e1; margin-bottom: 5px;">CPF (para emissão e desembaraço)</label>
                        <input id="acc_cpf" type="text" name="cpf" value="<?= $e($custCpf) ?>" maxlength="14" oninput="formatAccountCpf(this)" placeholder="000.000.000-00" style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: #06090e; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13.5px;">
                    </div>
                </div>

                <!-- Linha do CEP com busca automática ViaCEP -->
                <div style="background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 16px;">
                    <div style="display: grid; grid-template-columns: minmax(180px, 240px) 1fr; gap: 14px; align-items: end; margin-bottom: 12px;">
                        <div>
                            <label for="acc_shipping_zip" style="display: block; font-size: 12px; font-weight: 700; color: #45f3ff; margin-bottom: 5px;">CEP (Busca automática) *</label>
                            <input id="acc_shipping_zip" type="text" name="shipping_zip" value="<?= $e($custZip) ?>" maxlength="9" oninput="formatAccountCepAndSearch(this)" placeholder="00000-000" required style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: #06090e; border: 1.5px solid rgba(69,243,255,0.45); border-radius: 8px; color: #45f3ff; font-weight: 700; font-family: monospace; font-size: 14px;">
                        </div>
                        <div id="acc_cep_feedback" style="font-size: 12px; color: #94a3b8; padding-bottom: 8px;">
                            Digite o CEP de 8 dígitos para preenchimento automático de Rua, Bairro e Cidade via ViaCEP.
                        </div>
                    </div>

                    <div style="margin-bottom: 12px;">
                        <label for="acc_shipping_address" style="display: block; font-size: 12px; font-weight: 700; color: #cbd5e1; margin-bottom: 5px;">Rua / Logradouro *</label>
                        <input id="acc_shipping_address" type="text" name="shipping_address" value="<?= $e($custStreet) ?>" required placeholder="Av. / Rua / Travessa..." style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: #06090e; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13.5px;">
                    </div>

                    <div style="display: grid; grid-template-columns: 140px 1fr; gap: 12px; margin-bottom: 12px;">
                        <div>
                            <label for="acc_shipping_number" style="display: block; font-size: 12px; font-weight: 700; color: #cbd5e1; margin-bottom: 5px;">Número *</label>
                            <input id="acc_shipping_number" type="text" name="shipping_number" value="<?= $e($custNumber) ?>" required placeholder="123" style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: #06090e; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13.5px;">
                        </div>
                        <div>
                            <label for="acc_shipping_complement" style="display: block; font-size: 12px; font-weight: 700; color: #cbd5e1; margin-bottom: 5px;">Complemento (Opcional)</label>
                            <input id="acc_shipping_complement" type="text" name="shipping_complement" value="<?= $e($custComplement) ?>" placeholder="Apto 102, Bloco B, Casa..." style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: #06090e; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13.5px;">
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr 100px; gap: 12px;">
                        <div>
                            <label for="acc_shipping_neighborhood" style="display: block; font-size: 12px; font-weight: 700; color: #cbd5e1; margin-bottom: 5px;">Bairro *</label>
                            <input id="acc_shipping_neighborhood" type="text" name="shipping_neighborhood" value="<?= $e($custNeighborhood) ?>" required placeholder="Bairro" style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: #06090e; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13.5px;">
                        </div>
                        <div>
                            <label for="acc_shipping_city" style="display: block; font-size: 12px; font-weight: 700; color: #cbd5e1; margin-bottom: 5px;">Cidade *</label>
                            <input id="acc_shipping_city" type="text" name="shipping_city" value="<?= $e($custCity) ?>" required placeholder="Cidade" style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: #06090e; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13.5px;">
                        </div>
                        <div>
                            <label for="acc_shipping_state" style="display: block; font-size: 12px; font-weight: 700; color: #cbd5e1; margin-bottom: 5px;">UF *</label>
                            <input id="acc_shipping_state" type="text" name="shipping_state" value="<?= $e($custState) ?>" maxlength="2" required placeholder="SP" style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: #06090e; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13.5px; text-transform: uppercase; text-align: center;">
                        </div>
                    </div>
                </div>

                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <button type="submit" style="padding: 12px 22px; border: none; border-radius: 9px; background: linear-gradient(135deg, #00d284 0%, #059669 100%); color: #fff; font-weight: 800; font-size: 14px; cursor: pointer;">
                        💾 Salvar Endereço de Entrega
                    </button>
                    <?php if ($hasSavedAddress): ?>
                        <button type="button" onclick="toggleAddressEditForm()" style="padding: 12px 18px; border-radius: 9px; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.15); color: #cbd5e1; font-weight: 700; font-size: 13px; cursor: pointer;">
                            Cancelar
                        </button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <!-- BLOCO INTEGRADO: ACOMPANHAMENTO & RASTREIO DO PRODUTO DENTRO DA ÁREA DO CLIENTE -->
    <div id="rastreio-cliente" style="background: linear-gradient(145deg, rgba(15, 23, 36, 0.96) 0%, rgba(9, 13, 22, 0.98) 100%); border: 1px solid rgba(69, 243, 255, 0.3); border-radius: 14px; padding: 24px; margin-bottom: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 16px;">
            <div>
                <span style="display: inline-block; padding: 3px 10px; border-radius: 99px; background: rgba(69,243,255,0.12); border: 1px solid rgba(69,243,255,0.35); color: #45f3ff; font-size: 11px; font-weight: 700; margin-bottom: 6px;">
                    🛰️ Rastreamento Integrado (Correios + Cainiao / AliExpress SDK)
                </span>
                <h2 style="margin: 0; font-size: 19px; font-weight: 800; color: #fff;">Acompanhamento de Entrega</h2>
                <p style="margin: 4px 0 0 0; font-size: 13px; color: #94a3b8;">
                    Consulte o andamento do seu pedido ou informe um código de rastreio diretamente aqui na sua conta.
                </p>
            </div>

            <form method="GET" action="<?= $e($baseUrl) ?>/minha-conta#rastreio-cliente" style="display: flex; gap: 8px; flex-wrap: wrap; flex: 1; max-width: 440px;">
                <input type="text" name="rastrear" value="<?= $e($trackQuery) ?>" placeholder="Código do pedido (ORD-...) ou rastreio (NM...BR)"
                       style="flex: 1; min-width: 200px; padding: 10px 12px; border-radius: 8px; border: 1px solid rgba(69,243,255,0.35); background: #06090e; color: #fff; font-size: 13px;">
                <button type="submit" style="padding: 10px 16px; border: none; border-radius: 8px; background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); color: #0b0f17; font-weight: 800; font-size: 13px; cursor: pointer;">
                    🔍 Rastrear
                </button>
            </form>
        </div>

        <?php if ($trackedOrder !== null): ?>
            <?php
            $tStatus = strtolower((string)($trackedOrder['status'] ?? 'pending'));
            $tMeta = $statusStepsMap[$tStatus] ?? ['label' => strtoupper($tStatus), 'step' => 1, 'color' => '#94a3b8'];
            $tStep = (int)$tMeta['step'];
            $tCode = trim((string)($trackedOrder['tracking_code'] ?? ''));
            $tRef = (string)($trackedOrder['order_ref'] ?? '');
            ?>
            <div style="background: rgba(0,0,0,0.38); border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 18px;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; padding-bottom: 12px; border-bottom: 1px solid rgba(255,255,255,0.08); margin-bottom: 14px;">
                    <div>
                        <span style="font-size: 11.5px; color: #94a3b8;">Pedido em Acompanhamento:</span>
                        <strong style="font-size: 15px; color: #F0D060; font-family: monospace; margin-left: 6px;"><?= $e($tRef) ?></strong>
                        <?php if (!empty($trackedOrder['product_title'])): ?>
                            <span style="font-size: 13px; color: #cbd5e1; margin-left: 8px;">— <?= $e($trackedOrder['product_title']) ?></span>
                        <?php endif; ?>
                    </div>
                    <span style="padding: 4px 12px; border-radius: 99px; font-size: 12px; font-weight: 700; color: <?= $tMeta['color'] ?>; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.12);">
                        ● <?= $e($tMeta['label']) ?>
                    </span>
                </div>

                <!-- 5 Etapas Visuais do Rastreio -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 8px; margin-bottom: 14px;">
                    <?php
                    $stepTitles = [
                        1 => '1. Pedido Registrado',
                        2 => '2. Pago & Validado',
                        3 => '3. Separação Fornecedor',
                        4 => '4. Em Transporte',
                        5 => '5. Entregue',
                    ];
                    foreach ($stepTitles as $idx => $sTitle):
                        $done = $tStep >= $idx;
                    ?>
                        <div style="padding: 10px 8px; border-radius: 8px; text-align: center; font-size: 12px; font-weight: 700; border: 1px solid <?= $done ? 'rgba(0,210,132,0.4)' : 'rgba(255,255,255,0.08)' ?>; background: <?= $done ? 'rgba(0,210,132,0.1)' : 'rgba(255,255,255,0.02)' ?>; color: <?= $done ? '#6ee7b7' : '#64748b' ?>;">
                            <?= $e($sTitle) ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                    <div style="font-size: 13px;">
                        <span style="color: #94a3b8;">Código de Rastreio:</span>
                        <?php if ($tCode !== ''): ?>
                            <strong style="color: #45f3ff; font-family: monospace; margin-left: 6px;"><?= $e($tCode) ?></strong>
                        <?php else: ?>
                            <span style="color: #fbbf24; margin-left: 6px;">Aguardando emissão da etiqueta (24h a 48h úteis)</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($tCode !== ''): ?>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <a href="https://rastreamento.correios.com.br/app/index.php?objetos=<?= rawurlencode($tCode) ?>" target="_blank" rel="noopener noreferrer"
                               style="padding: 8px 14px; border-radius: 8px; background: rgba(212,175,55,0.14); border: 1px solid rgba(212,175,55,0.45); color: #F0D060; font-size: 12px; font-weight: 700; text-decoration: none;">
                                📮 Rastrear nos Correios ↗
                            </a>
                            <a href="https://global.cainiao.com/detail.htm?mailNoList=<?= rawurlencode($tCode) ?>" target="_blank" rel="noopener noreferrer"
                               style="padding: 8px 14px; border-radius: 8px; background: rgba(69,243,255,0.1); border: 1px solid rgba(69,243,255,0.35); color: #45f3ff; font-size: 12px; font-weight: 700; text-decoration: none;">
                                🌐 Rastrear via Cainiao / AliExpress ↗
                            </a>
                            <?php if ($sdkOfficialUrl !== ''): ?>
                                <a href="<?= $e($sdkOfficialUrl) ?>" target="_blank" rel="noopener noreferrer"
                                   style="padding: 8px 14px; border-radius: 8px; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.18); color: #e2e8f0; font-size: 12px; font-weight: 700; text-decoration: none;">
                                    🔗 Portal Transportadora ↗
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($sdkEvents)): ?>
                    <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid rgba(255,255,255,0.08);">
                        <div style="font-size: 12px; font-weight: 700; color: #45f3ff; margin-bottom: 8px;">🛰️ Eventos de Movimentação (SDK Logístico):</div>
                        <div style="display: flex; flex-direction: column; gap: 6px;">
                            <?php foreach ($sdkEvents as $ev): ?>
                                <div style="padding: 8px 10px; border-radius: 6px; background: rgba(255,255,255,0.03); border-left: 3px solid #45f3ff; font-size: 12px;">
                                    <span style="color: #94a3b8;"><?= $e($ev['event_date'] ?? '') ?></span> —
                                    <strong style="color: #fff;"><?= $e($ev['event_desc'] ?? '') ?></strong>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php elseif ($trackedCodeOnly !== ''): ?>
            <div style="background: rgba(0,0,0,0.38); border: 1px solid rgba(69,243,255,0.35); border-radius: 12px; padding: 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <div style="font-size: 13px; color: #fff; font-weight: 700;">Código consultado: <span style="color: #45f3ff; font-family: monospace;"><?= $e($trackedCodeOnly) ?></span></div>
                    <div style="font-size: 12px; color: #94a3b8; margin-top: 2px;">Consulte diretamente o objeto nos Correios ou na rede logística internacional Cainiao:</div>
                </div>
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <a href="https://rastreamento.correios.com.br/app/index.php?objetos=<?= rawurlencode($trackedCodeOnly) ?>" target="_blank" rel="noopener noreferrer"
                       style="padding: 8px 14px; border-radius: 8px; background: rgba(212,175,55,0.14); border: 1px solid rgba(212,175,55,0.45); color: #F0D060; font-size: 12px; font-weight: 700; text-decoration: none;">
                        📮 Consultar nos Correios ↗
                    </a>
                    <a href="https://global.cainiao.com/detail.htm?mailNoList=<?= rawurlencode($trackedCodeOnly) ?>" target="_blank" rel="noopener noreferrer"
                       style="padding: 8px 14px; border-radius: 8px; background: rgba(69,243,255,0.1); border: 1px solid rgba(69,243,255,0.35); color: #45f3ff; font-size: 12px; font-weight: 700; text-decoration: none;">
                        🌐 Consultar na Cainiao ↗
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div style="padding: 16px; border-radius: 10px; background: rgba(0,0,0,0.28); border: 1px dashed rgba(255,255,255,0.12); color: #94a3b8; font-size: 13px;">
                Assim que você realizar um pedido, o passo a passo de entrega e o código de rastreio aparecerão automaticamente aqui. Você também pode digitar qualquer código no campo acima para consultar.
            </div>
        <?php endif; ?>
    </div>

    <!-- BLOCO PRINCIPAL EM LARGURA TOTAL: TABELA PROFISSIONAL DE MEUS PEDIDOS -->
    <?php
    $counts = is_array($orderCounts ?? null) ? $orderCounts : ['all' => count($orders ?? []), 'pending' => 0, 'paid' => count($orders ?? []), 'cancelled' => 0];
    $curTab = (string)($activeOrderTab ?? 'all');
    ?>
    <style>
        .ds-orders-table-wrap { width: 100%; overflow-x: auto; border-radius: 12px; border: 1px solid rgba(255,255,255,0.08); background: rgba(0,0,0,0.28); }
        .ds-orders-table { width: 100%; border-collapse: collapse; min-width: 760px; font-size: 13px; }
        .ds-orders-table thead th { text-align: left; padding: 13px 14px; font-size: 11.5px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: #94a3b8; background: rgba(255,255,255,0.04); border-bottom: 1px solid rgba(255,255,255,0.08); }
        .ds-orders-table tbody td { padding: 14px; border-bottom: 1px solid rgba(255,255,255,0.06); vertical-align: middle; color: #e2e8f0; }
        .ds-orders-table tbody tr:last-child td { border-bottom: none; }
        .ds-orders-table tbody tr.ds-order-row:hover { background: rgba(255,255,255,0.03); }
        .ds-row-hidden { display: none !important; }
        @keyframes dsPulseStep {
            0% { box-shadow: 0 0 0 0 rgba(69, 243, 255, 0.55); }
            70% { box-shadow: 0 0 0 10px rgba(69, 243, 255, 0); }
            100% { box-shadow: 0 0 0 0 rgba(69, 243, 255, 0); }
        }
        .ds-track-stepper { position: relative; display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; margin: 14px 0 16px 0; }
        .ds-track-step { position: relative; text-align: center; z-index: 2; }
        .ds-track-dot { width: 34px; height: 34px; margin: 0 auto 7px auto; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 800; border: 2px solid rgba(255,255,255,0.14); background: #0f172a; color: #64748b; transition: all 0.25s ease; }
        .ds-track-step.is-done .ds-track-dot { background: rgba(16,185,129,0.2); border-color: #10b981; color: #6ee7b7; }
        .ds-track-step.is-active .ds-track-dot { background: rgba(69,243,255,0.2); border-color: #45f3ff; color: #45f3ff; animation: dsPulseStep 2s infinite; }
        .ds-track-label { font-size: 11px; font-weight: 700; color: #64748b; line-height: 1.3; }
        .ds-track-step.is-done .ds-track-label { color: #a7f3d0; }
        .ds-track-step.is-active .ds-track-label { color: #45f3ff; }
        .ds-track-rail { position: absolute; top: 16px; left: 10%; right: 10%; height: 4px; background: rgba(255,255,255,0.1); border-radius: 99px; z-index: 1; overflow: hidden; }
        .ds-track-rail-fill { height: 100%; background: linear-gradient(90deg, #10b981 0%, #45f3ff 100%); border-radius: 99px; transition: width 0.45s ease; }
        @media (max-width: 768px) {
            #meus-pedidos { padding: 16px 14px !important; }
            .ds-orders-table-wrap { overflow-x: visible; border: none; background: transparent; border-radius: 0; }
            .ds-orders-table { display: block; min-width: 0; width: 100%; }
            .ds-orders-table thead { display: none; }
            .ds-orders-table tbody { display: flex; flex-direction: column; gap: 12px; width: 100%; }
            .ds-orders-table tbody tr.ds-order-row {
                display: block;
                width: 100%;
                box-sizing: border-box;
                background: rgba(11, 17, 30, 0.96);
                border: 1px solid rgba(255,255,255,0.11);
                border-radius: 12px;
                padding: 12px 14px;
            }
            .ds-orders-table tbody tr.ds-order-row td {
                display: flex;
                justify-content: space-between;
                align-items: flex-start;
                gap: 10px;
                padding: 8px 0;
                min-width: 0 !important;
                white-space: normal !important;
                text-align: right !important;
                border-bottom: 1px solid rgba(255,255,255,0.06);
                word-break: break-word;
            }
            .ds-orders-table tbody tr.ds-order-row td:last-child { border-bottom: none; padding-bottom: 2px; }
            .ds-orders-table tbody tr.ds-order-row td::before {
                content: attr(data-label);
                font-size: 11px;
                font-weight: 800;
                text-transform: uppercase;
                letter-spacing: 0.4px;
                color: #94a3b8;
                text-align: left;
                flex-shrink: 0;
                padding-top: 2px;
            }
            .ds-orders-table tbody tr.ds-order-row td.ds-cell-stack {
                flex-direction: column;
                align-items: stretch;
                text-align: left !important;
                gap: 6px;
            }
            .ds-orders-table tbody tr.ds-order-row td.ds-cell-actions::before { display: none; }
            .ds-orders-table tbody tr.ds-order-row td.ds-cell-actions > div {
                display: flex !important;
                width: 100%;
                justify-content: stretch !important;
                gap: 8px !important;
            }
            .ds-orders-table tbody tr.ds-order-row td.ds-cell-actions > div > a,
            .ds-orders-table tbody tr.ds-order-row td.ds-cell-actions > div > button {
                flex: 1 1 auto;
                text-align: center;
                padding: 9px 10px !important;
                font-size: 12.5px !important;
            }
            .ds-orders-table tbody tr.ds-order-track-drawer {
                display: block;
                width: 100%;
                box-sizing: border-box;
                margin-top: -6px;
                border-radius: 12px;
                background: transparent !important;
            }
            .ds-orders-table tbody tr.ds-order-track-drawer td {
                display: block;
                width: 100%;
                box-sizing: border-box;
                padding: 0 !important;
                border: none !important;
            }
            .ds-track-stepper { grid-template-columns: 1fr; gap: 10px; }
            .ds-track-rail { display: none; }
            .ds-track-step { display: flex; align-items: center; gap: 10px; text-align: left; }
            .ds-track-dot { margin: 0; flex-shrink: 0; }
        }
    </style>
    <div id="meus-pedidos" style="background: rgba(15, 23, 36, 0.94); border: 1px solid rgba(255,255,255,0.09); border-radius: 14px; padding: 24px; margin-bottom: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 16px;">
            <div>
                <h2 style="margin: 0; font-size: 20px; font-weight: 800; color: #fff;">📦 Meus Pedidos (<?= (int)$counts['all'] ?>)</h2>
                <p style="margin: 4px 0 0 0; font-size: 12.5px; color: #94a3b8;">
                    Acompanhe seus pagamentos, rastreios e abra disputas ou solicitações individuais por pedido/produto.
                </p>
            </div>
            <!-- Abas de Status dos Pedidos -->
            <div class="ds-order-tabs" style="display: flex; flex-wrap: wrap; gap: 8px;">
                <button type="button" class="ds-order-tab" data-tab="all" onclick="filterCustomerOrders('all')" style="padding: 7px 13px; border-radius: 8px; font-size: 12px; font-weight: 700; cursor: pointer; border: 1px solid rgba(240,208,96,0.45); background: <?= $curTab === 'all' ? 'rgba(240,208,96,0.2)' : 'rgba(255,255,255,0.04)' ?>; color: <?= $curTab === 'all' ? '#F0D060' : '#cbd5e1' ?>;">
                    Todos (<?= (int)$counts['all'] ?>)
                </button>
                <button type="button" class="ds-order-tab" data-tab="pending" onclick="filterCustomerOrders('pending')" style="padding: 7px 13px; border-radius: 8px; font-size: 12px; font-weight: 700; cursor: pointer; border: 1px solid rgba(245,158,11,0.45); background: <?= $curTab === 'pending' ? 'rgba(245,158,11,0.2)' : 'rgba(255,255,255,0.04)' ?>; color: <?= $curTab === 'pending' ? '#fbbf24' : '#cbd5e1' ?>;">
                    ⏳ Pendentes (<?= (int)$counts['pending'] ?>)
                </button>
                <button type="button" class="ds-order-tab" data-tab="paid" onclick="filterCustomerOrders('paid')" style="padding: 7px 13px; border-radius: 8px; font-size: 12px; font-weight: 700; cursor: pointer; border: 1px solid rgba(16,185,129,0.45); background: <?= $curTab === 'paid' ? 'rgba(16,185,129,0.2)' : 'rgba(255,255,255,0.04)' ?>; color: <?= $curTab === 'paid' ? '#34d399' : '#cbd5e1' ?>;">
                    ✅ Comprados (<?= (int)$counts['paid'] ?>)
                </button>
                <button type="button" class="ds-order-tab" data-tab="cancelled" onclick="filterCustomerOrders('cancelled')" style="padding: 7px 13px; border-radius: 8px; font-size: 12px; font-weight: 700; cursor: pointer; border: 1px solid rgba(239,68,68,0.45); background: <?= $curTab === 'cancelled' ? 'rgba(239,68,68,0.2)' : 'rgba(255,255,255,0.04)' ?>; color: <?= $curTab === 'cancelled' ? '#fca5a5' : '#cbd5e1' ?>;">
                    ❌ Cancelados (<?= (int)$counts['cancelled'] ?>)
                </button>
            </div>
        </div>

        <?php if (empty($orders)): ?>
            <div style="padding: 32px 18px; text-align: center; background: rgba(0,0,0,0.28); border-radius: 10px; border: 1px dashed rgba(255,255,255,0.12);">
                <p style="margin: 0 0 12px 0; color: #94a3b8; font-size: 13.5px;">Nenhum pedido vinculado a <?= $e($customerEmail) ?> até o momento.</p>
                <a href="<?= $e($baseUrl) ?>/loja" style="display: inline-block; padding: 10px 18px; border-radius: 8px; background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); color: #0b0f17; font-weight: 800; text-decoration: none; font-size: 13px;">Explorar Ofertas</a>
            </div>
        <?php else: ?>
            <div class="ds-orders-table-wrap">
                <table class="ds-orders-table" id="customer-orders-table">
                    <thead>
                        <tr>
                            <th>Pedido &amp; Data</th>
                            <th>Produto(s)</th>
                            <th>Valor &amp; Pagamento</th>
                            <th>Status / Entrega</th>
                            <th>Disputa</th>
                            <th style="text-align: right;">Ações</th>
                        </tr>
                    </thead>
                    <tbody id="customer-orders-list">
                        <?php foreach ($orders as $ord): ?>
                            <?php
                            $sla = is_array($ord['sla'] ?? null) ? $ord['sla'] : [];
                            $bucket = (string)($ord['status_bucket'] ?? 'paid');
                            $barColor = match ($sla['tone'] ?? 'info') {
                                'success' => '#10b981',
                                'danger'  => '#ef4444',
                                'warning', 'amber' => '#f59e0b',
                                default   => '#3b82f6',
                            };
                            $badgeBg = $bucket === 'pending'
                                ? 'rgba(245,158,11,0.16)'
                                : ($bucket === 'cancelled' ? 'rgba(239,68,68,0.16)' : 'rgba(16,185,129,0.16)');
                            $badgeColor = $bucket === 'pending'
                                ? '#fbbf24'
                                : ($bucket === 'cancelled' ? '#fca5a5' : '#34d399');
                            $badgeText = $bucket === 'pending'
                                ? '⏳ Pendente'
                                : ($bucket === 'cancelled' ? '❌ Cancelado' : '✅ Pago');
                            $oRef = (string)($ord['order_ref'] ?? '');
                            $isVisible = ($curTab === 'all' || $curTab === $bucket);
                            $ordDisputes = is_array($ord['disputes'] ?? null) ? $ord['disputes'] : [];
                            $dispCount = count($ordDisputes);
                            $createdRaw = (string)($ord['created_at'] ?? '');
                            $createdFmt = $createdRaw !== '' ? date('d/m/Y H:i', strtotime($createdRaw)) : '—';
                            $pmRaw = trim((string)($ord['payment_method'] ?? ''));
                            $gwRaw = trim((string)($ord['gateway'] ?? ''));
                            $methodLabel = strtoupper($pmRaw !== '' ? $pmRaw : ($gwRaw !== '' ? $gwRaw : 'PIX'));
                            $disputeUrl = $baseUrl . '/meus-pedidos/disputa/' . rawurlencode($oRef);
                            ?>
                            <tr class="ds-order-row<?= $isVisible ? '' : ' ds-row-hidden' ?>" data-bucket="<?= $e($bucket) ?>">
                                <td data-label="Pedido" style="white-space: nowrap;">
                                    <div style="font-family: monospace; font-weight: 800; color: #F0D060; font-size: 12.5px;"><?= $e($oRef) ?></div>
                                    <div style="font-size: 11.5px; color: #94a3b8; margin-top: 3px;"><?= $e($createdFmt) ?></div>
                                </td>
                                <td data-label="Produto" class="ds-cell-stack" style="min-width: 220px;">
                                    <div style="font-weight: 700; color: #fff; line-height: 1.35;">
                                        <?= $e($ord['product_title'] ?? 'Pedido na Loja') ?>
                                    </div>
                                    <?php if (!empty($ord['items']) && is_array($ord['items']) && count($ord['items']) > 1): ?>
                                        <ul style="margin: 5px 0 0 15px; padding: 0; font-size: 11.5px; color: #94a3b8;">
                                            <?php foreach ($ord['items'] as $subIt): ?>
                                                <li><?= (int)($subIt['quantity'] ?? 1) ?>x <?= $e($subIt['title'] ?? 'Item') ?> — R$ <?= number_format((float)($subIt['subtotal'] ?? 0), 2, ',', '.') ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php elseif (!empty($ord['quantity']) && (int)$ord['quantity'] > 1): ?>
                                        <div style="font-size: 11.5px; color: #94a3b8; margin-top: 2px;">Qtd: <?= (int)$ord['quantity'] ?> un.</div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Valor" style="white-space: nowrap;">
                                    <div style="font-size: 14px; font-weight: 800; color: #5cd67d;">R$ <?= number_format((float)($ord['total_paid_brl'] ?? 0), 2, ',', '.') ?></div>
                                    <div style="font-size: 11px; color: #94a3b8; margin-top: 3px;"><?= $e($methodLabel) ?></div>
                                </td>
                                <td data-label="Status" class="ds-cell-stack" style="min-width: 185px;">
                                    <span style="display: inline-block; font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 99px; background: <?= $badgeBg ?>; color: <?= $badgeColor ?>; margin-bottom: 6px;">
                                        <?= $badgeText ?>
                                    </span>
                                    <?php if ($bucket === 'paid'): ?>
                                        <div style="font-size: 11px; color: #cbd5e1; margin-bottom: 4px;"><?= $e($sla['label'] ?? 'Em processamento') ?></div>
                                        <div style="width: 100%; max-width: 170px; height: 6px; background: rgba(255,255,255,0.08); border-radius: 99px; overflow: hidden;">
                                            <div style="width: <?= (int)($sla['bar_percent'] ?? 0) ?>%; height: 100%; background: <?= $barColor ?>;"></div>
                                        </div>
                                        <?php if (!empty($ord['tracking_code'])): ?>
                                            <div style="font-size: 11px; color: #45f3ff; font-family: monospace; margin-top: 4px;"><?= $e($ord['tracking_code']) ?></div>
                                        <?php endif; ?>
                                    <?php elseif ($bucket === 'pending'): ?>
                                        <div style="font-size: 11px; color: #fbbf24;">Aguardando pagamento</div>
                                    <?php else: ?>
                                        <div style="font-size: 11px; color: #94a3b8;"><?= $e($ord['status'] ?? 'cancelado') ?></div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Disputa" style="white-space: nowrap;">
                                    <?php if ($dispCount > 0): ?>
                                        <?php
                                        $lastDisp = $ordDisputes[0];
                                        $leg1 = (string)($lastDisp['customer_leg_status'] ?? 'pending');
                                        $dispBadge = match ($leg1) {
                                            'refunded', 'partial_refunded' => ['label' => '💰 Reembolsado', 'bg' => 'rgba(16,185,129,0.16)', 'color' => '#6ee7b7'],
                                            'replaced' => ['label' => '🔄 Reenviado', 'bg' => 'rgba(56,189,248,0.16)', 'color' => '#38bdf8'],
                                            default => (($lastDisp['mediation_status'] ?? 'open') === 'sent'
                                                ? ['label' => '🤝 Em Mediação', 'bg' => 'rgba(59,130,246,0.16)', 'color' => '#93c5fd']
                                                : ['label' => '⚠️ Aberta (' . $dispCount . ')', 'bg' => 'rgba(245,158,11,0.18)', 'color' => '#fcd34d']),
                                        };
                                        ?>
                                        <a href="<?= $e($disputeUrl) ?>" style="display: inline-block; font-size: 11px; font-weight: 700; padding: 4px 9px; border-radius: 99px; background: <?= $dispBadge['bg'] ?>; color: <?= $dispBadge['color'] ?>; text-decoration: none;">
                                            <?= $e($dispBadge['label']) ?>
                                        </a>
                                    <?php else: ?>
                                        <span style="font-size: 11.5px; color: #64748b;">Sem disputa</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Ações" class="ds-cell-stack ds-cell-actions" style="text-align: right; white-space: nowrap;">
                                    <div style="display: inline-flex; gap: 6px; flex-wrap: wrap; justify-content: flex-end;">
                                        <?php if ($bucket === 'pending'): ?>
                                            <a href="<?= $e($baseUrl) ?>/checkout/sucesso/<?= $e(rawurlencode($oRef)) ?>" style="font-size: 12px; font-weight: 800; color: #0b0f17; text-decoration: none; padding: 6px 11px; border-radius: 7px; background: linear-gradient(135deg, #F0D060, #D4AF37);">
                                                💳 Pagar / PIX
                                            </a>
                                        <?php elseif ($bucket === 'paid'): ?>
                                            <button type="button"
                                                    onclick="toggleOrderTrackDrawer('track-drawer-<?= $e(preg_replace('/[^a-zA-Z0-9_-]/', '_', $oRef)) ?>', this)"
                                                    style="font-size: 11.5px; font-weight: 700; color: #45f3ff; padding: 6px 11px; border-radius: 7px; border: 1px solid rgba(69,243,255,0.4); background: rgba(69,243,255,0.12); cursor: pointer;">
                                                🚚 Acompanhar ▾
                                            </button>
                                        <?php endif; ?>
                                        <a href="<?= $e($disputeUrl) ?>" style="font-size: 11.5px; font-weight: 700; color: #fca5a5; text-decoration: none; padding: 6px 10px; border-radius: 7px; border: 1px solid rgba(239,68,68,0.4); background: rgba(239,68,68,0.12);">
                                            ⚖️ <?= $dispCount > 0 ? 'Ver Disputa' : 'Abrir Disputa' ?>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php if ($bucket === 'paid'): ?>
                                <?php
                                $drawerId = 'track-drawer-' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $oRef);
                                $ordStatusLower = strtolower((string)($ord['status'] ?? 'paid'));
                                $ordAeId = trim((string)($ord['aliexpress_order_id'] ?? ''));
                                $ordTrackCode = trim((string)($ord['tracking_code'] ?? ''));
                                $ordDeliveredAt = trim((string)($ord['sdk_delivered_at'] ?? ''));
                                $ordSdkEvents = [];
                                if (!empty($ord['sdk_tracking_summary']) && is_string($ord['sdk_tracking_summary'])) {
                                    $parsedSummary = @json_decode($ord['sdk_tracking_summary'], true);
                                    if (is_array($parsedSummary)) {
                                        $evSource = is_array($parsedSummary['events'] ?? null) ? $parsedSummary['events'] : $parsedSummary;
                                        foreach ($evSource as $evItem) {
                                            if (is_array($evItem) && (!empty($evItem['event_desc']) || !empty($evItem['desc']))) {
                                                $ordSdkEvents[] = [
                                                    'date' => (string)($evItem['event_date'] ?? ($evItem['date'] ?? '')),
                                                    'desc' => (string)($evItem['event_desc'] ?? ($evItem['desc'] ?? '')),
                                                ];
                                            }
                                        }
                                    }
                                }

                                // Calcula o estágio real (1 a 5) compatível com Dropshipping (AliExpress) e Estoque Próprio (manual)
                                $motionStep = 1;
                                if ($ordStatusLower === 'delivered' || $ordDeliveredAt !== '') {
                                    $motionStep = 5;
                                } elseif ($ordStatusLower === 'in_transit' || ($ordTrackCode !== '' && count($ordSdkEvents) > 0)) {
                                    $motionStep = 4;
                                } elseif ($ordTrackCode !== '' || $ordStatusLower === 'shipped') {
                                    $motionStep = 3;
                                } elseif ($ordStatusLower === 'processing' || $ordAeId !== '') {
                                    $motionStep = 2;
                                }
                                $railPct = (int)(($motionStep - 1) * 25);
                                $motionStages = [
                                    1 => ['icon' => '✅', 'title' => 'Compra Aprovada'],
                                    2 => ['icon' => '⚙️', 'title' => 'Processando Pedido'],
                                    3 => ['icon' => '📦', 'title' => 'Enviado / Postado'],
                                    4 => ['icon' => '🚚', 'title' => 'Em Trânsito'],
                                    5 => ['icon' => '🎉', 'title' => 'Entregue'],
                                ];
                                $calmMsg = match ($motionStep) {
                                    5 => 'Pedido entregue! Se precisar de qualquer suporte, estamos à disposição.',
                                    4 => 'Seu pacote está em movimento! Acompanhe abaixo as últimas atualizações da transportadora.',
                                    3 => 'Seu produto já foi postado e o código de rastreio foi gerado. As movimentações aparecem em breve.',
                                    2 => 'Seu pedido já foi recebido pelo fornecedor e está em separação. Monitoramos o código de rastreio automaticamente a cada 2 horas.',
                                    default => 'Pagamento confirmado com sucesso! Nossa curadoria está preparando o envio junto ao fornecedor.',
                                };
                                ?>
                                <tr id="<?= $e($drawerId) ?>" class="ds-order-track-drawer ds-row-hidden" data-bucket="<?= $e($bucket) ?>" style="background: rgba(7, 12, 22, 0.9);">
                                    <td colspan="6" style="padding: 18px 20px;">
                                        <div style="border: 1px solid rgba(69,243,255,0.28); border-radius: 12px; padding: 18px; background: rgba(15,23,42,0.85);">
                                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 10px;">
                                                <div>
                                                    <div style="font-size: 12px; color: #94a3b8;">Acompanhamento em Tempo Real • <strong style="color: #F0D060; font-family: monospace;"><?= $e($oRef) ?></strong></div>
                                                    <div style="font-size: 13px; color: #e2e8f0; margin-top: 3px;"><?= $e($calmMsg) ?></div>
                                                </div>
                                                <button type="button" onclick="toggleOrderTrackDrawer('<?= $e($drawerId) ?>')" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.16); color: #cbd5e1; padding: 5px 11px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer;">✕ Fechar</button>
                                            </div>

                                            <!-- Barra de Status de Movimento Animada (5 Estágios) -->
                                            <div class="ds-track-stepper">
                                                <div class="ds-track-rail"><div class="ds-track-rail-fill" style="width: <?= $railPct ?>%;"></div></div>
                                                <?php foreach ($motionStages as $stNum => $stInfo): ?>
                                                    <?php
                                                    $stClass = $motionStep > $stNum ? 'is-done' : ($motionStep === $stNum ? 'is-active' : '');
                                                    ?>
                                                    <div class="ds-track-step <?= $stClass ?>">
                                                        <div class="ds-track-dot"><?= $stInfo['icon'] ?></div>
                                                        <div class="ds-track-label"><?= $e($stInfo['title']) ?></div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>

                                            <!-- Código de Rastreio & Links -->
                                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; padding-top: 12px; border-top: 1px solid rgba(255,255,255,0.08);">
                                                <div style="font-size: 12.5px;">
                                                    <span style="color: #94a3b8;">Código de Rastreio:</span>
                                                    <?php if ($ordTrackCode !== ''): ?>
                                                        <strong style="color: #45f3ff; font-family: monospace; margin-left: 6px;"><?= $e($ordTrackCode) ?></strong>
                                                        <button type="button" onclick="if(navigator.clipboard){navigator.clipboard.writeText('<?= $e($ordTrackCode) ?>');this.textContent='✅ Copiado';}" style="margin-left: 6px; background: rgba(69,243,255,0.12); border: 1px solid rgba(69,243,255,0.35); color: #45f3ff; padding: 2px 8px; border-radius: 5px; font-size: 11px; font-weight: 700; cursor: pointer;">Copiar</button>
                                                    <?php else: ?>
                                                        <span style="color: #fbbf24; margin-left: 6px;">Aguardando etiqueta do fornecedor (aviso automático por e-mail assim que postar)</span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($ordTrackCode !== ''): ?>
                                                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                                        <a href="https://rastreamento.correios.com.br/app/index.php?objetos=<?= rawurlencode($ordTrackCode) ?>" target="_blank" rel="noopener noreferrer" style="padding: 6px 12px; border-radius: 7px; background: rgba(212,175,55,0.14); border: 1px solid rgba(212,175,55,0.45); color: #F0D060; font-size: 11.5px; font-weight: 700; text-decoration: none;">📮 Correios ↗</a>
                                                        <a href="https://global.cainiao.com/detail.htm?mailNoList=<?= rawurlencode($ordTrackCode) ?>" target="_blank" rel="noopener noreferrer" style="padding: 6px 12px; border-radius: 7px; background: rgba(69,243,255,0.1); border: 1px solid rgba(69,243,255,0.35); color: #45f3ff; font-size: 11.5px; font-weight: 700; text-decoration: none;">🌐 Cainiao ↗</a>
                                                    </div>
                                                <?php endif; ?>
                                            </div>

                                            <?php if (!empty($ordSdkEvents)): ?>
                                                <div style="margin-top: 12px; padding-top: 10px; border-top: 1px solid rgba(255,255,255,0.06);">
                                                    <div style="font-size: 11.5px; font-weight: 700; color: #45f3ff; margin-bottom: 6px;">🛰️ Últimas Movimentações Logísticas:</div>
                                                    <div style="display: flex; flex-direction: column; gap: 5px; max-height: 160px; overflow-y: auto;">
                                                        <?php foreach (array_slice($ordSdkEvents, 0, 6) as $evRow): ?>
                                                            <div style="padding: 6px 10px; border-radius: 6px; background: rgba(255,255,255,0.03); border-left: 3px solid #45f3ff; font-size: 11.5px;">
                                                                <span style="color: #94a3b8;"><?= $e($evRow['date']) ?></span> — <strong style="color: #fff;"><?= $e($evRow['desc']) ?></strong>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div id="customer-orders-empty-tab" style="display: none; margin-top: 12px; padding: 20px; text-align: center; background: rgba(0,0,0,0.28); border-radius: 10px; border: 1px dashed rgba(255,255,255,0.12); color: #94a3b8; font-size: 13px;">
                Nenhum pedido encontrado nesta categoria.
            </div>
            <div id="customer-orders-pagination" style="display: none; margin-top: 14px; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; font-size: 12.5px; color: #94a3b8;">
                <span id="customer-orders-page-info"></span>
                <div id="customer-orders-page-buttons" style="display: flex; gap: 6px; flex-wrap: wrap;"></div>
            </div>
            <script>
            var _dsCustTab = <?= json_encode($curTab) ?>;
            var _dsCustPage = 1;
            var _dsCustPerPage = 10;

            function toggleOrderTrackDrawer(drawerId, triggerBtn) {
                var drawer = document.getElementById(drawerId);
                if (!drawer) return;
                var isOpen = !drawer.classList.contains('ds-row-hidden');
                document.querySelectorAll('.ds-order-track-drawer').forEach(function (d) {
                    d.classList.add('ds-row-hidden');
                });
                if (!isOpen) {
                    drawer.classList.remove('ds-row-hidden');
                }
            }
            function renderCustomerOrdersPage() {
                document.querySelectorAll('.ds-order-track-drawer').forEach(function (d) {
                    d.classList.add('ds-row-hidden');
                });
                var allRows = Array.prototype.slice.call(document.querySelectorAll('#customer-orders-list .ds-order-row'));
                var matched = allRows.filter(function (r) {
                    var b = r.getAttribute('data-bucket') || 'paid';
                    return (_dsCustTab === 'all' || _dsCustTab === b);
                });
                var total = matched.length;
                var totalPages = Math.max(1, Math.ceil(total / _dsCustPerPage));
                if (_dsCustPage > totalPages) _dsCustPage = totalPages;
                if (_dsCustPage < 1) _dsCustPage = 1;
                var startIdx = (_dsCustPage - 1) * _dsCustPerPage;
                var endIdx = startIdx + _dsCustPerPage;

                allRows.forEach(function (r) { r.classList.add('ds-row-hidden'); });
                matched.forEach(function (r, idx) {
                    if (idx >= startIdx && idx < endIdx) {
                        r.classList.remove('ds-row-hidden');
                    }
                });

                var emptyBox = document.getElementById('customer-orders-empty-tab');
                if (emptyBox) emptyBox.style.display = total === 0 ? 'block' : 'none';

                var pagWrap = document.getElementById('customer-orders-pagination');
                var infoEl = document.getElementById('customer-orders-page-info');
                var btnsEl = document.getElementById('customer-orders-page-buttons');
                if (pagWrap && infoEl && btnsEl) {
                    if (totalPages <= 1) {
                        pagWrap.style.display = 'none';
                    } else {
                        pagWrap.style.display = 'flex';
                        var fromN = startIdx + 1;
                        var toN = Math.min(endIdx, total);
                        infoEl.textContent = 'Exibindo ' + fromN + '–' + toN + ' de ' + total + ' pedidos (Página ' + _dsCustPage + ' de ' + totalPages + ')';
                        btnsEl.innerHTML = '';
                        function mkBtn(label, targetPage, isActive, isDisabled) {
                            var b = document.createElement('button');
                            b.type = 'button';
                            b.textContent = label;
                            b.disabled = !!isDisabled;
                            b.style.cssText = 'padding: 6px 11px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: ' + (isDisabled ? 'not-allowed' : 'pointer') + '; border: 1px solid ' + (isActive ? 'rgba(240,208,96,0.6)' : 'rgba(255,255,255,0.14)') + '; background: ' + (isActive ? 'rgba(240,208,96,0.22)' : 'rgba(255,255,255,0.05)') + '; color: ' + (isActive ? '#F0D060' : (isDisabled ? '#475569' : '#e2e8f0')) + ';';
                            if (!isDisabled) {
                                b.onclick = function () { _dsCustPage = targetPage; renderCustomerOrdersPage(); };
                            }
                            btnsEl.appendChild(b);
                        }
                        mkBtn('« Anterior', _dsCustPage - 1, false, _dsCustPage <= 1);
                        for (var p = 1; p <= totalPages; p++) {
                            if (p === 1 || p === totalPages || Math.abs(p - _dsCustPage) <= 2) {
                                mkBtn(String(p), p, p === _dsCustPage, false);
                            }
                        }
                        mkBtn('Próxima »', _dsCustPage + 1, false, _dsCustPage >= totalPages);
                    }
                }
            }
            function filterCustomerOrders(tab) {
                _dsCustTab = tab;
                _dsCustPage = 1;
                renderCustomerOrdersPage();
                document.querySelectorAll('.ds-order-tab').forEach(function (btn) {
                    var active = btn.getAttribute('data-tab') === tab;
                    btn.style.background = active ? 'rgba(240,208,96,0.2)' : 'rgba(255,255,255,0.04)';
                    btn.style.color = active ? '#F0D060' : '#cbd5e1';
                });
            }
            document.addEventListener('DOMContentLoaded', renderCustomerOrdersPage);
            </script>
        <?php endif; ?>
    </div>

    <!-- Central Compacta de Dúvidas Gerais (fora de pedidos específicos) -->
    <details id="form-reclamacao" style="background: rgba(15, 23, 36, 0.86); border: 1px solid rgba(212, 175, 55, 0.25); border-radius: 14px; padding: 18px 22px; margin-bottom: 24px;" <?= !empty($selectedOrderRef) || !empty($selectedProductId) ? 'open' : '' ?>>
        <summary style="cursor: pointer; list-style: none; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
            <div>
                <h2 style="margin: 0; font-size: 16.5px; font-weight: 800; color: #fff;">💬 Dúvida Geral ou Atendimento sobre Produto da Loja</h2>
                <p style="margin: 3px 0 0 0; font-size: 12.5px; color: #94a3b8;">
                    Para problemas com uma compra específica, use o botão <strong>⚖️ Abrir Disputa</strong> na tabela acima. Clique aqui apenas para dúvidas gerais.
                </p>
            </div>
            <span style="font-size: 12px; font-weight: 700; color: #F0D060; padding: 6px 12px; border-radius: 8px; border: 1px solid rgba(240,208,96,0.4); background: rgba(240,208,96,0.1);">
                Abrir Formulário Geral ▾
            </span>
        </summary>

        <form method="POST" action="<?= $e($baseUrl) ?>/minha-conta/reclamar" enctype="multipart/form-data" style="display: flex; flex-direction: column; gap: 14px; margin-top: 18px; padding-top: 16px; border-top: 1px solid rgba(255,255,255,0.08);">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken ?? '') ?>">
            <input type="hidden" name="order_ref" value="<?= $e($selectedOrderRef ?: 'GERAL') ?>">

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px;">
                <div>
                    <label for="rec-manual-order" style="display: block; font-size: 12px; font-weight: 600; color: #cbd5e1; margin-bottom: 5px;">
                        Código do Pedido ou Rastreio (Opcional)
                    </label>
                    <input id="rec-manual-order" type="text" name="manual_order_ref" maxlength="60"
                           placeholder="Ex: ORD_2026... ou NM123456789BR"
                           style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: #090d14; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13px;">
                </div>
                <div>
                    <label for="rec-product" style="display: block; font-size: 12px; font-weight: 600; color: #cbd5e1; margin-bottom: 5px;">
                        Produto da Loja Relacionado (Opcional)
                    </label>
                    <select id="rec-product" name="catalog_product_id" style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: #090d14; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13px;">
                        <option value="0">-- Nenhum produto específico --</option>
                        <?php foreach ($catalogProducts ?? [] as $prodDto): ?>
                            <?php $pId = (int)($prodDto->id ?? 0); ?>
                            <?php if ($pId > 0): ?>
                                <option value="<?= $pId ?>" <?= ((int)($selectedProductId ?? 0)) === $pId ? 'selected' : '' ?>>
                                    #<?= $pId ?> — <?= $e(mb_strimwidth($prodDto->title, 0, 58, '...')) ?> (R$ <?= number_format($prodDto->salePriceBrl, 2, ',', '.') ?>)
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="rec-reason" style="display: block; font-size: 12px; font-weight: 700; color: #cbd5e1; margin-bottom: 5px;">Assunto *</label>
                    <select id="rec-reason" name="reason" required style="width: 100%; box-sizing: border-box; padding: 10px 12px; background: #090d14; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13px;">
                        <option value="duvida_entrega">Dúvida sobre Prazo, Rastreio ou Entrega</option>
                        <option value="duvida_produto">Dúvida sobre Funcionamento / Garantia</option>
                        <option value="observacao_pedido">Observação / Instrução Geral</option>
                        <option value="outro">Outro Assunto</option>
                    </select>
                </div>
            </div>

            <div>
                <label for="rec-desc" style="display: block; font-size: 12px; font-weight: 700; color: #cbd5e1; margin-bottom: 6px;">Mensagem *</label>
                <textarea id="rec-desc" name="description" rows="3" required minlength="10" placeholder="Escreva sua dúvida ou observação..." style="width: 100%; box-sizing: border-box; padding: 11px 12px; background: #090d14; border: 1px solid rgba(255,255,255,0.16); border-radius: 8px; color: #fff; font-size: 13.5px; resize: vertical;"></textarea>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                <input id="rec-files" type="file" name="evidences[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" style="flex: 1; min-width: 240px; padding: 9px; background: rgba(0,0,0,0.4); border: 1px dashed rgba(212,175,55,0.45); border-radius: 8px; color: #cbd5e1; font-size: 12px;">
                <button type="submit" style="padding: 11px 20px; border: none; border-radius: 9px; background: linear-gradient(135deg, #F0D060 0%, #D4AF37 100%); color: #0b0f17; font-weight: 800; font-size: 13.5px; cursor: pointer;">
                    Enviar Mensagem ➔
                </button>
            </div>
        </form>
    </details>

    <!-- Histórico de Reclamações, Observações e Dúvidas -->
    <?php if (!empty($disputes)): ?>
        <div style="margin-top: 28px; background: rgba(15, 23, 36, 0.9); border: 1px solid rgba(255,255,255,0.08); border-radius: 14px; padding: 24px;">
            <h2 style="margin: 0 0 16px 0; font-size: 18px; font-weight: 800; color: #fff;">📋 Meus Chamados, Observações &amp; Reclamações</h2>
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <?php foreach ($disputes as $disp): ?>
                    <?php
                    $rKey = (string)($disp['reason'] ?? 'outro');
                    $rLabel = $reasonLabels[$rKey] ?? $rKey;
                    ?>
                    <div style="padding: 14px 16px; background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <div>
                                <strong style="color: #F0D060; font-family: monospace;">Pedido: <?= $e($disp['order_ref'] ?? '') ?></strong>
                                <span style="font-size: 12px; color: #94a3b8; margin-left: 8px;">• <?= $e($rLabel) ?></span>
                            </div>
                            <span style="font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 99px; background: <?= ($disp['mediation_status'] ?? 'open') === 'sent' ? 'rgba(16,185,129,0.16)' : 'rgba(245,158,11,0.16)' ?>; color: <?= ($disp['mediation_status'] ?? 'open') === 'sent' ? '#6ee7b7' : '#fcd34d' ?>;">
                                <?= ($disp['mediation_status'] ?? 'open') === 'sent' ? 'Respondido / Acionado Fornecedor' : 'Em Atendimento' ?>
                            </span>
                        </div>
                        <p style="margin: 8px 0; font-size: 13px; color: #cbd5e1;"><?= nl2br($e($disp['description'] ?? '')) ?></p>
                        <?php if (!empty($disp['attachments'])): ?>
                            <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px;">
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
        </div>
    <?php endif; ?>
</div>

<script>
function toggleAddressEditForm() {
    var c = document.getElementById('address_edit_container');
    var btn = document.getElementById('btn_toggle_address_form');
    if (!c) return;
    if (c.style.display === 'none' || c.style.display === '') {
        c.style.display = 'block';
        if (btn) btn.innerText = '✕ Fechar Formulário';
    } else {
        c.style.display = 'none';
        if (btn) btn.innerText = '✏️ Alterar Endereço';
    }
}

function formatAccountCepAndSearch(input) {
    var v = input.value.replace(/\D/g, '');
    if (v.length > 8) v = v.slice(0, 8);
    if (v.length > 5) {
        input.value = v.slice(0, 5) + '-' + v.slice(5);
    } else {
        input.value = v;
    }

    var fb = document.getElementById('acc_cep_feedback');
    if (v.length === 8) {
        if (fb) fb.innerHTML = '<span style="color: #45f3ff;">🔍 Buscando endereço nos Correios (ViaCEP)...</span>';
        fetch('https://viacep.com.br/ws/' + v + '/json/')
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.erro) {
                    if (fb) fb.innerHTML = '<span style="color: #f87171;">⚠️ CEP não encontrado na base dos Correios. Digite o endereço manualmente.</span>';
                    return;
                }
                var addrEl = document.getElementById('acc_shipping_address');
                var neighEl = document.getElementById('acc_shipping_neighborhood');
                var cityEl = document.getElementById('acc_shipping_city');
                var ufEl = document.getElementById('acc_shipping_state');
                var numEl = document.getElementById('acc_shipping_number');

                if (addrEl && data.logradouro) addrEl.value = data.logradouro;
                if (neighEl && data.bairro) neighEl.value = data.bairro;
                if (cityEl && data.localidade) cityEl.value = data.localidade;
                if (ufEl && data.uf) ufEl.value = data.uf;

                if (fb) {
                    fb.textContent = '';
                    var okSpan = document.createElement('span');
                    okSpan.style.color = '#00d284';
                    okSpan.textContent = '✅ Endereço localizado: ' + (data.logradouro || '') + ' - ' + (data.localidade || '') + '/' + (data.uf || '');
                    fb.appendChild(okSpan);
                }
                if (numEl) numEl.focus();
            })
            .catch(function() {
                if (fb) fb.innerHTML = '<span style="color: #fbbf24;">⚠️ Não foi possível consultar o CEP automaticamente. Digite seu endereço abaixo.</span>';
            });
    } else if (fb) {
        fb.innerHTML = 'Digite o CEP de 8 dígitos para preenchimento automático de Rua, Bairro e Cidade via ViaCEP.';
    }
}

function formatAccountPhone(input) {
    var v = input.value.replace(/\D/g, '');
    if (v.length > 11) v = v.slice(0, 11);
    if (v.length > 10) {
        input.value = '(' + v.slice(0, 2) + ') ' + v.slice(2, 7) + '-' + v.slice(7);
    } else if (v.length > 6) {
        input.value = '(' + v.slice(0, 2) + ') ' + v.slice(2, 6) + '-' + v.slice(6);
    } else if (v.length > 2) {
        input.value = '(' + v.slice(0, 2) + ') ' + v.slice(2);
    } else if (v.length > 0) {
        input.value = '(' + v;
    } else {
        input.value = '';
    }
}

function formatAccountCpf(input) {
    var v = input.value.replace(/\D/g, '');
    if (v.length > 11) v = v.slice(0, 11);
    if (v.length > 9) {
        input.value = v.slice(0, 3) + '.' + v.slice(3, 6) + '.' + v.slice(6, 9) + '-' + v.slice(9);
    } else if (v.length > 6) {
        input.value = v.slice(0, 3) + '.' + v.slice(3, 6) + '.' + v.slice(6);
    } else if (v.length > 3) {
        input.value = v.slice(0, 3) + '.' + v.slice(3);
    } else {
        input.value = v;
    }
}
</script>
