<?php

declare(strict_types=1);

/**
 * Página Institucional /sobre — DropStore White-Label (`dropstore_theme`)
 */
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$brand = (isset($layoutData['brand']) && is_array($layoutData['brand'])) ? $layoutData['brand'] : [];
$storeName = trim((string)($brand['store_name'] ?? 'Minha Loja Oficial')) ?: 'Minha Loja Oficial';
$tagline = trim((string)($brand['tagline'] ?? 'Curadoria Exclusiva & Envio Rastreado'));
$about = trim((string)($brand['footer_about'] ?? 'Loja online com curadoria dedicada, checkout seguro e suporte humano.'));
$email = trim((string)($brand['support_email'] ?? ''));
$whatsappUrl = trim((string)($brand['whatsapp_url'] ?? ''));
?>
<section class="ds-catalog-section">
    <div class="ds-container" style="max-width: 820px;">
        <h1 class="ds-section-title" style="margin-bottom: 10px;">Sobre a <?= $esc($storeName) ?></h1>
        <?php if ($tagline !== ''): ?>
            <p style="font-size: 16px; color: var(--ds-accent); font-weight: 700; margin-top: 0;"><?= $esc($tagline) ?></p>
        <?php endif; ?>
        <p style="font-size: 15.5px; color: var(--ds-muted);"><?= nl2br($esc($about)) ?></p>

        <?php if ($email !== '' || $whatsappUrl !== ''): ?>
            <div style="margin-top: 24px; padding: 18px; background: var(--ds-surface); border: 1px solid var(--ds-border); border-radius: 10px;">
                <strong style="display: block; margin-bottom: 8px;">Canais de Atendimento</strong>
                <?php if ($email !== ''): ?>
                    <p style="margin: 4px 0;">✉️ E-mail: <a href="mailto:<?= $esc($email) ?>"><?= $esc($email) ?></a></p>
                <?php endif; ?>
                <?php if ($whatsappUrl !== ''): ?>
                    <p style="margin: 4px 0;">💬 WhatsApp: <a href="<?= $esc($whatsappUrl) ?>" target="_blank" rel="noopener">Atendimento direto</a></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
