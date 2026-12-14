<?php

declare(strict_types=1);

$baseUrl = isset($baseUrl) && is_string($baseUrl)
    ? rtrim($baseUrl, '/')
    : (defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '');
?>
<footer class="site-footer" style="background: #06090e; border-top: 1px solid rgba(212, 175, 55, 0.2); padding: 60px 0 30px; margin-top: 80px; color: #94a3b8; font-size: 13px;">
    <div class="container" style="max-width: 1200px; margin: 0 auto; padding: 0 15px; box-sizing: border-box;">
        <!-- Footer Grid -->
        <div class="footer-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 40px; margin-bottom: 50px;">
            
            <!-- Col 1: Brand & Slogan -->
            <div class="footer-col footer-col-brand">
                <div class="footer-brand-logo" style="display: flex; align-items: center; gap: 10px; margin-bottom: 16px;">
                    <img src="<?= $baseUrl ?>/assets/img/site-home/logo-lampada.svg" alt="RachidD" width="42" height="42" loading="lazy" decoding="async" style="width: 42px; height: 42px; aspect-ratio: 1 / 1; display: block; flex-shrink: 0; filter: drop-shadow(0 0 10px rgba(212,175,55,0.4));">
                    <span style="font-size: 1.4rem; font-weight: 800; color: #fff;">Rachid<span style="color: #F0D060;">D.com</span></span>
                </div>
                <p style="line-height: 1.6; margin-bottom: 20px;">
                    Loja online com curadoria especializada e logística integrada a fornecedores parceiros no Brasil e no exterior — produtos selecionados por reputação real, pagamento protegido em Reais e garantia total de entrega.
                </p>
                <div class="footer-contact" style="color: #D4AF37; font-weight: 700;">
                    ✦ Atendimento: contato@rachidd.com
                </div>
            </div>

            <!-- Col 2: Navegação Rápida -->
            <div class="footer-col">
                <h4 style="color: #fff; font-size: 15px; font-weight: 700; margin: 0 0 16px 0; text-transform: uppercase; letter-spacing: 0.5px;">Atendimento ao Cliente</h4>
                <ul class="footer-links" style="list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 10px;">
                    <li><a href="<?= $baseUrl ?>/minha-conta" class="footer-link-highlight">Minha Conta &amp; Reclamações</a></li>
                    <li><a href="<?= $baseUrl ?>/cadastro">Criar Conta de Cliente</a></li>
                    <li><a href="<?= $baseUrl ?>/rastrear">Rastrear Meu Pedido</a></li>
                    <li><a href="<?= $baseUrl ?>/termos">Termos de Uso &amp; Compra</a></li>
                    <li><a href="<?= $baseUrl ?>/privacidade">Política de Privacidade</a></li>
                    <li><button type="button" class="footer-link-btn" data-cookie-settings>Preferências de Cookies</button></li>
                    <li><a href="<?= $baseUrl ?>/politica-de-envio">Política de Envio &amp; Prazos</a></li>
                    <li><a href="<?= $baseUrl ?>/sobre">Sobre a RachidD.com</a></li>
                </ul>
            </div>

            <!-- Col 3: Categorias em Alta (acompanha departamentos habilitados no DomainDrop) -->
            <?php
            $footerDepartments = [];
            if (class_exists(\DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontDepartmentVisibilityService::class)) {
                try {
                    $footerDepartments = array_slice(
                        (new \DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontDepartmentVisibilityService())->getVisibleDepartments(),
                        0,
                        4
                    );
                } catch (\Throwable $e) {
                    $footerDepartments = [];
                }
            }
            if ($footerDepartments === []) {
                $footerDepartments = [
                    ['name' => 'Relógios & Smartwatches'],
                    ['name' => 'Eletrônicos & Telefonia'],
                    ['name' => 'Casa, Iluminação & Eletro'],
                    ['name' => 'Ferramentas & Utilidades'],
                ];
            }
            ?>
            <div class="footer-col">
                <h4 style="color: #fff; font-size: 15px; font-weight: 700; margin: 0 0 16px 0; text-transform: uppercase; letter-spacing: 0.5px;">Tendências Globais</h4>
                <ul class="footer-links" style="list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 10px;">
                    <?php foreach ($footerDepartments as $fDept):
                        $fName = (string)($fDept['name'] ?? '');
                        if ($fName === '') continue;
                    ?>
                        <li><a href="<?= $baseUrl ?>/loja?cat=<?= urlencode($fName) ?>"><?= htmlspecialchars($fName, ENT_QUOTES, 'UTF-8') ?></a></li>
                    <?php endforeach; ?>
                    <li><a href="<?= $baseUrl ?>/loja" class="footer-link-highlight">Ver Catálogo Completo ➔</a></li>
                </ul>
            </div>

            <!-- Col 4: Selos de Segurança e Formas de Pagamento -->
            <div class="footer-col">
                <h4 style="color: #fff; font-size: 15px; font-weight: 700; margin: 0 0 16px 0; text-transform: uppercase; letter-spacing: 0.5px;">Pagamento Seguro &amp; Blindado</h4>
                <p style="font-size: 12px; margin-bottom: 14px; line-height: 1.5;">
                    Ambiente criptografado com certificados de segurança de nível bancário:
                </p>
                <div class="footer-payment-badges" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 18px;">
                    <span class="footer-payment-logo-card" title="PIX Brasil (Aprovação Instantânea)">
                        <svg class="footer-pix-svg" viewBox="0 0 1160 512" width="46" height="20" role="img" aria-label="PIX Brasil" xmlns="http://www.w3.org/2000/svg">
                            <path fill="#32BCAD" d="M242.4 292.5c5.4-5.4 14.7-5.4 20.1 0l77 77c14.2 14.2 33.1 22 53.1 22h15.1l-97.1 97.1c-30.3 29.5-79.5 29.5-109.8 0l-97.5-97.4h9.3c20 0 38.9-7.8 53.1-22l76.7-76.7zm20.1-73.6c-6.4 5.5-14.6 5.6-20.1 0l-76.7-76.7c-14.2-15.1-33.1-22-53.1-22h-9.3l97.4-97.44c30.4-30.346 79.6-30.346 109.9 0l97.2 97.14h-15.2c-20 0-38.9 7.8-53.1 22l-77 77zm-149.9-76.2c13.8 0 26.5 5.6 37.1 15.4l76.7 76.7c7.2 6.3 16.6 10.8 26.1 10.8 9.4 0 18.8-4.5 26-10.8l77-77c9.8-9.7 23.3-15.3 37.1-15.3h37.7l58.3 58.3c30.3 30.3 30.3 79.5 0 109.8l-58.3 58.3h-37.7c-13.8 0-27.3-5.6-37.1-15.4l-77-77c-13.9-13.9-38.2-13.9-52.1.1l-76.7 76.6c-10.6 9.8-23.3 15.4-37.1 15.4H80.78l-58.02-58c-30.346-30.3-30.346-79.5 0-109.8l58.02-58.1h31.82z"/>
                            <text x="565" y="365" font-family="Inter, Arial, Helvetica, sans-serif" font-size="385" font-weight="600" fill="#374151" letter-spacing="-10">pix</text>
                        </svg>
                    </span>
                    <span class="footer-payment-logo-card" title="Mercado Pago">
                        <img src="<?= $baseUrl ?>/assets/img/payments/mercado-pago.png" alt="Mercado Pago" width="72" height="24" loading="lazy" decoding="async">
                    </span>
                    <span class="footer-payment-logo-card" title="PayPal">
                        <img src="<?= $baseUrl ?>/assets/img/payments/paypal.png" alt="PayPal" width="72" height="24" loading="lazy" decoding="async">
                    </span>
                    <span class="footer-payment-logo-card" title="Stripe">
                        <img src="<?= $baseUrl ?>/assets/img/payments/stripe.png" alt="Stripe" width="72" height="24" loading="lazy" decoding="async">
                    </span>
                    <span style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); padding: 0 10px; height: 32px; border-radius: 6px; font-size: 12px; font-weight: 700; color: #fff; display: inline-flex; align-items: center; box-sizing: border-box;">Crédito (12x) • Débito • Boleto</span>
                </div>
                <div style="font-size: 12px; color: #D4AF37;">
                    🛡️ Compra Protegida com Garantia de 7 Dias (CDC)
                </div>
            </div>
        </div>

        <!-- Bottom Line -->
        <div class="footer-bottom-line" style="padding-top: 24px; border-top: 1px solid rgba(255,255,255,0.08); text-align: center; font-size: 12px; color: #94a3b8; line-height: 1.6;">
            <div style="margin-bottom: 5px; color: #cbd5e1; font-size: 12px;">
                <strong>67.761.709 MAURA PEREIRA DE AZEVEDO</strong> &bull; CNPJ: <strong>67.761.709/0001-80</strong>
            </div>
            <div style="margin-bottom: 8px; color: #94a3b8; font-size: 12px;">
                Rua Antonio Vaz Santoro, 84, Casa &bull; Residencial Altos do Bosque &bull; São José dos Campos - SP &bull; CEP 12239-853 &bull; Atendimento: <a href="mailto:contato@rachidd.com" style="color: #F0D060; text-decoration: underline;">contato@rachidd.com</a>
            </div>
            <div style="font-size: 12px; color: #94a3b8;">
                &copy; <?= date('Y') ?> RachidD.com. Todos os direitos reservados. Operado com ultraperformance pelo Domain System OS.
            </div>
        </div>
    </div>
</footer>
