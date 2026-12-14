<?php

declare(strict_types=1);

$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
$brand = (isset($layoutData['brand']) && is_array($layoutData['brand'])) ? $layoutData['brand'] : [];

$storeName = trim((string)($brand['store_name'] ?? 'Minha Loja Oficial')) ?: 'Minha Loja Oficial';
$footerAbout = trim((string)($brand['footer_about'] ?? 'Loja online com curadoria dedicada, checkout seguro e suporte humano.'));
$footerLegal = trim((string)($brand['footer_legal_notice'] ?? ''));
$supportEmail = trim((string)($brand['support_email'] ?? ''));
$whatsappUrl = trim((string)($brand['whatsapp_url'] ?? ''));
$socialLinks = is_array($brand['social_links'] ?? null) ? $brand['social_links'] : [];
$socialLabels = [
    'instagram' => 'Instagram',
    'tiktok'    => 'TikTok',
    'facebook'  => 'Facebook',
    'youtube'   => 'YouTube',
    'pinterest' => 'Pinterest',
];
?>
<footer class="ds-footer">
    <div class="ds-container ds-footer-grid">
        <div>
            <strong class="ds-footer-title"><?= $esc($storeName) ?></strong>
            <p class="ds-footer-text"><?= $esc($footerAbout) ?></p>
        </div>

        <div>
            <strong class="ds-footer-heading">Navegação</strong>
            <ul class="ds-footer-list">
                <li><a href="<?= $esc($baseUrl) ?>/loja">Catálogo Completo</a></li>
                <li><a href="<?= $esc($baseUrl) ?>/rastrear">Rastrear Pedido</a></li>
                <li><a href="<?= $esc($baseUrl) ?>/politica-de-envio">Política de Envio</a></li>
                <li><a href="<?= $esc($baseUrl) ?>/minha-conta">Minha Conta</a></li>
            </ul>
        </div>

        <div>
            <strong class="ds-footer-heading">Atendimento &amp; Redes</strong>
            <ul class="ds-footer-list">
                <?php if ($supportEmail !== ''): ?>
                    <li><a href="mailto:<?= $esc($supportEmail) ?>">✉️ <?= $esc($supportEmail) ?></a></li>
                <?php endif; ?>
                <?php if ($whatsappUrl !== ''): ?>
                    <li><a href="<?= $esc($whatsappUrl) ?>" target="_blank" rel="noopener">💬 Falar no WhatsApp</a></li>
                <?php endif; ?>
                <?php foreach ($socialLinks as $key => $url): ?>
                    <?php if (is_string($url) && $url !== ''): ?>
                        <li><a href="<?= $esc($url) ?>" target="_blank" rel="noopener"><?= $esc($socialLabels[$key] ?? ucfirst((string)$key)) ?></a></li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ul>
        </div>

        <div>
            <strong class="ds-footer-heading">Pagamento Protegido</strong>
            <div class="ds-payment-badges">
                <span class="ds-pay-pill" title="Pix Instantâneo">
                    <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="#32BCAD" d="M12 2L6.5 7.5a3.5 3.5 0 0 0 0 5l5.5 5.5 5.5-5.5a3.5 3.5 0 0 0 0-5L12 2zm0 3.2L15.3 8.5a1.2 1.2 0 0 1 0 1.7L12 13.5l-3.3-3.3a1.2 1.2 0 0 1 0-1.7L12 5.2z"/></svg>
                    Pix
                </span>
                <span class="ds-pay-pill">💳 Cartão</span>
                <span class="ds-pay-pill">🔒 SSL</span>
            </div>
        </div>
    </div>

    <div class="ds-footer-bottom">
        <div class="ds-container ds-footer-bottom-inner">
            <span>© <?= date('Y') ?> <?= $esc($storeName) ?>. Todos os direitos reservados.</span>
            <?php if ($footerLegal !== ''): ?>
                <span><?= $esc($footerLegal) ?></span>
            <?php endif; ?>
        </div>
    </div>
</footer>
