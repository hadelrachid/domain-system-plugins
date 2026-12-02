<?php
/**
 * View Administrativa: Loja de Temas Oficial (DomainMarketplace).
 *
 * @var string $baseUrl
 * @var array<int, \DomainSystem\Plugins\marketplace\DTO\MarketplaceItem> $items
 * @var string|null $flashMsg
 * @var string|null $flashType
 * @var string $csrfToken
 */

$formatBytes = static function (int $bytes): string {
    if ($bytes <= 0) return '--';
    if ($bytes < 1024) return $bytes . ' B';
    if ($bytes < 1048576) return number_format($bytes / 1024, 1, ',', '.') . ' KB';
    return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
};
?>

<div style="max-width: 1360px; margin: 0 auto; padding: 24px 20px; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #f1f5f9;">

    <?php if (!empty($flashMsg)): ?>
        <div style="background: <?= $flashType === 'success' ? 'rgba(16, 185, 129, 0.15)' : 'rgba(239, 68, 68, 0.15)' ?>; border: 1px solid <?= $flashType === 'success' ? 'rgba(16, 185, 129, 0.4)' : 'rgba(239, 68, 68, 0.4)' ?>; color: <?= $flashType === 'success' ? '#10b981' : '#f87171' ?>; padding: 14px 18px; border-radius: 8px; margin-bottom: 22px; font-size: 14px; display: flex; align-items: center; justify-content: space-between;">
            <div><?= htmlspecialchars($flashMsg, ENT_QUOTES, 'UTF-8') ?></div>
            <button type="button" onclick="this.parentElement.remove()" style="background: none; border: none; color: inherit; cursor: pointer; font-size: 18px;">&times;</button>
        </div>
    <?php endif; ?>

    <!-- CABEÇALHO -->
    <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 24px; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 18px;">
        <div>
            <div style="display: flex; align-items: center; gap: 10px;">
                <span style="font-size: 28px;">🎨</span>
                <h1 style="font-size: 24px; font-weight: 700; margin: 0; color: #fff;">Loja de Temas — DomainMarketplace</h1>
                <span style="background: rgba(139, 92, 246, 0.16); color: #c4b5fd; border: 1px solid rgba(139, 92, 246, 0.35); font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 4px; text-transform: uppercase;">
                    Temas Oficiais &amp; Hub
                </span>
            </div>
            <p style="margin: 6px 0 0 0; color: #94a3b8; font-size: 14px;">
                Descubra e instale vitrines visuais oficiais direto do GitHub com integridade SHA-256 verificada.
            </p>
        </div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <a href="<?= htmlspecialchars($baseUrl . '/admin/themes', ENT_QUOTES, 'UTF-8') ?>" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 9px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; text-decoration: none;">
                🖼️ Temas Instalados
            </a>
            <a href="<?= htmlspecialchars($baseUrl . '/admin/plugins/store', ENT_QUOTES, 'UTF-8') ?>" style="background: rgba(14, 165, 233, 0.14); border: 1px solid rgba(14, 165, 233, 0.35); color: #38bdf8; padding: 9px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; text-decoration: none;">
                🛒 Ir para Loja de Plugins
            </a>
            <form action="<?= htmlspecialchars($baseUrl . '/admin/themes/store/refresh', ENT_QUOTES, 'UTF-8') ?>" method="POST" style="margin: 0;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" style="background: rgba(139, 92, 246, 0.14); border: 1px solid rgba(139, 92, 246, 0.35); color: #c4b5fd; padding: 9px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer;">
                    🔄 Sincronizar Temas
                </button>
            </form>
        </div>
    </div>

    <?php if (!empty($items)): ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 20px;">
            <?php foreach ($items as $item): ?>
                <div style="background: #0f172a; border: 1px solid rgba(255,255,255,0.08); border-radius: 14px; overflow: hidden; display: flex; flex-direction: column; justify-content: space-between; box-shadow: 0 6px 24px rgba(0,0,0,0.28);">
                    <div>
                        <div style="height: 150px; background: linear-gradient(135deg, #1e1b4b 0%, #0f172a 55%, #172554 100%); display: flex; align-items: center; justify-content: center; position: relative; border-bottom: 1px solid rgba(255,255,255,0.06); overflow: hidden;">
                            <div style="text-align: center;">
                                <div style="font-size: 38px; margin-bottom: 4px;">✨</div>
                                <div style="font-size: 13px; font-weight: 700; color: #f0d060; letter-spacing: 0.5px;"><?= htmlspecialchars($item->slug, ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                            <?php if ($item->previewImage !== ''): ?>
                                <img src="<?= htmlspecialchars($item->previewImage, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($item->title, ENT_QUOTES, 'UTF-8') ?>" loading="lazy" onload="this.style.opacity='1';" onerror="this.remove();" style="position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; opacity: 0; transition: opacity 0.25s ease;">
                            <?php endif; ?>
                            <span style="position: absolute; top: 12px; left: 12px; background: rgba(16, 185, 129, 0.9); color: #fff; font-size: 10px; font-weight: 700; padding: 3px 9px; border-radius: 12px;">
                                <?= $item->verified ? '✓ Oficial' : '🌐 Comunidade' ?>
                            </span>
                            <span style="position: absolute; top: 12px; right: 12px; background: rgba(15, 23, 42, 0.85); color: #38bdf8; font-family: monospace; font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 8px; border: 1px solid rgba(56,189,248,0.3);">
                                v<?= htmlspecialchars($item->version, ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>

                        <div style="padding: 18px 20px 10px;">
                            <h3 style="margin: 0 0 6px 0; font-size: 17px; font-weight: 700; color: #fff;">
                                <?= htmlspecialchars($item->title, ENT_QUOTES, 'UTF-8') ?>
                            </h3>
                            <p style="margin: 0 0 12px 0; font-size: 13px; color: #94a3b8; line-height: 1.55;">
                                <?= htmlspecialchars($item->description ?: 'Tema oficial para o motor FlexTheme do Domain-System.', ENT_QUOTES, 'UTF-8') ?>
                            </p>
                            <div style="display: flex; justify-content: space-between; font-size: 11px; color: #64748b;">
                                <span>Autor: <?= htmlspecialchars($item->author, ENT_QUOTES, 'UTF-8') ?></span>
                                <span>Pacote: <?= htmlspecialchars($formatBytes($item->sizeBytes), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        </div>
                    </div>

                    <div style="padding: 14px 20px; border-top: 1px solid rgba(255,255,255,0.06); display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                        <a href="<?= htmlspecialchars($item->repository, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" style="color: #94a3b8; font-size: 12px; text-decoration: none; font-weight: 600;">
                            GitHub &rarr;
                        </a>

                        <?php if ($item->status === \DomainSystem\Plugins\marketplace\DTO\MarketplaceItem::STATUS_INSTALLED): ?>
                            <div style="display: flex; gap: 8px; align-items: center;">
                                <span style="background: rgba(16, 185, 129, 0.14); color: #34d399; padding: 7px 12px; border-radius: 6px; font-size: 12px; font-weight: 700;">
                                    ✓ Instalado (v<?= htmlspecialchars((string)$item->installedVersion, ENT_QUOTES, 'UTF-8') ?>)
                                </span>
                                <a href="<?= htmlspecialchars($baseUrl . '/admin/themes/preview?theme=' . rawurlencode($item->slug), ENT_QUOTES, 'UTF-8') ?>" target="_blank" style="background: rgba(255,255,255,0.08); color: #e2e8f0; padding: 7px 10px; border-radius: 6px; font-size: 12px; font-weight: 600; text-decoration: none;">
                                    Ver
                                </a>
                            </div>
                        <?php else: ?>
                            <form action="<?= htmlspecialchars($baseUrl . '/admin/themes/store/install', ENT_QUOTES, 'UTF-8') ?>" method="POST" style="margin: 0;" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='⏳ Instalando...';">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="slug" value="<?= htmlspecialchars($item->slug, ENT_QUOTES, 'UTF-8') ?>">
                                <button type="submit" style="background: <?= $item->hasUpdate() ? 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)' : 'linear-gradient(135deg, #8b5cf6 0%, #6366f1 100%)' ?>; color: #fff; border: none; padding: 8px 16px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">
                                    <?= $item->hasUpdate() ? '⬆ Atualizar v' . htmlspecialchars($item->version, ENT_QUOTES, 'UTF-8') : '⬇ Instalar Tema' ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="background: #0f172a; border: 1px dashed rgba(255,255,255,0.15); border-radius: 12px; padding: 40px; text-align: center; color: #94a3b8;">
            <p style="margin: 0 0 10px 0; font-size: 15px;">Nenhum tema encontrado no catálogo remoto no momento.</p>
            <p style="margin: 0; font-size: 13px;">Clique em <strong>Sincronizar Temas</strong> para tentar novamente.</p>
        </div>
    <?php endif; ?>
</div>
