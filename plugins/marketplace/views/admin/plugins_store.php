<?php
/**
 * View Administrativa: Loja de Plugins Oficial (DomainMarketplace).
 *
 * @var string $baseUrl
 * @var array<int, \DomainSystem\Plugins\marketplace\DTO\MarketplaceItem> $items
 * @var array<string, array<int, string>> $missingDepsBySlug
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

$categoryLabels = [
    'all'       => 'Todos',
    'ecommerce' => 'E-commerce & Drop',
    'education' => 'Educação (LMS)',
    'seo'       => 'SEO & Performance',
    'themes'    => 'Temas & Frontend',
    'security'  => 'Segurança & LGPD',
    'media'     => 'Mídia',
    'utilities' => 'Utilidades',
];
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
                <span style="font-size: 28px;">🛒</span>
                <h1 style="font-size: 24px; font-weight: 700; margin: 0; color: #fff;">Loja de Plugins — DomainMarketplace</h1>
                <span style="background: rgba(16, 185, 129, 0.14); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.35); font-size: 11px; font-weight: 700; padding: 3px 8px; border-radius: 4px; text-transform: uppercase;">
                    SHA-256 Zero-Trust
                </span>
            </div>
            <p style="margin: 6px 0 0 0; color: #94a3b8; font-size: 14px;">
                Instale e atualize plugins oficiais em 1 clique diretamente dos repositórios GitHub com verificação criptográfica.
            </p>
        </div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <a href="<?= htmlspecialchars($baseUrl . '/admin/plugins', ENT_QUOTES, 'UTF-8') ?>" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: #cbd5e1; padding: 9px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; text-decoration: none;">
                🧩 Módulos Instalados
            </a>
            <a href="<?= htmlspecialchars($baseUrl . '/admin/themes/store', ENT_QUOTES, 'UTF-8') ?>" style="background: rgba(139, 92, 246, 0.14); border: 1px solid rgba(139, 92, 246, 0.35); color: #c4b5fd; padding: 9px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; text-decoration: none;">
                🎨 Ir para Loja de Temas
            </a>
            <form action="<?= htmlspecialchars($baseUrl . '/admin/plugins/store/refresh', ENT_QUOTES, 'UTF-8') ?>" method="POST" style="margin: 0;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" style="background: rgba(14, 165, 233, 0.14); border: 1px solid rgba(14, 165, 233, 0.35); color: #38bdf8; padding: 9px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer;">
                    🔄 Sincronizar Catálogo
                </button>
            </form>
        </div>
    </div>

    <!-- BUSCA & FILTROS -->
    <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 22px;">
        <input type="search" id="mp_search" oninput="filterMarketplaceCards()" placeholder="Buscar plugin por nome, categoria ou tag (ex: dropshipping, seo, cursos)..." style="flex: 1; min-width: 260px; max-width: 460px; background: #0f172a; border: 1px solid rgba(255,255,255,0.14); border-radius: 8px; padding: 10px 14px; color: #fff; font-size: 13px;">
        <div style="display: flex; gap: 6px; flex-wrap: wrap;" id="mp_cat_filters">
            <?php foreach ($categoryLabels as $catKey => $catName): ?>
                <button type="button" data-cat="<?= htmlspecialchars($catKey, ENT_QUOTES, 'UTF-8') ?>" onclick="selectMpCategory(this)" style="background: <?= $catKey === 'all' ? '#0ea5e9' : 'rgba(255,255,255,0.06)' ?>; color: <?= $catKey === 'all' ? '#fff' : '#cbd5e1' ?>; border: 1px solid rgba(255,255,255,0.12); padding: 6px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; cursor: pointer;">
                    <?= htmlspecialchars($catName, ENT_QUOTES, 'UTF-8') ?>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- GRID DE PLUGINS -->
    <?php if (!empty($items)): ?>
        <div id="mp_grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(330px, 1fr)); gap: 18px;">
            <?php foreach ($items as $item): ?>
                <?php
                $missingDeps = $missingDepsBySlug[$item->slug] ?? [];
                $searchHaystack = strtolower($item->slug . ' ' . $item->title . ' ' . $item->description . ' ' . $item->category . ' ' . implode(' ', $item->tags));
                $catEmoji = match ($item->category) {
                    'ecommerce' => '🛍️',
                    'education' => '🎓',
                    'seo'       => '⚡',
                    'themes'    => '🎨',
                    'security'  => '🛡️',
                    'media'     => '📻',
                    default     => '🧩',
                };
                ?>
                <div class="mp-card" data-category="<?= htmlspecialchars($item->category, ENT_QUOTES, 'UTF-8') ?>" data-search="<?= htmlspecialchars($searchHaystack, ENT_QUOTES, 'UTF-8') ?>" style="background: #0f172a; border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; justify-content: space-between; box-shadow: 0 4px 18px rgba(0,0,0,0.22);">
                    <div>
                        <!-- BANNER PROMOCIONAL (assets/banner.png no GitHub com fallback elegante) -->
                        <div style="height: 120px; background: linear-gradient(135deg, #0c1938 0%, #172554 50%, #0f172a 100%); position: relative; display: flex; align-items: center; justify-content: center; border-bottom: 1px solid rgba(255,255,255,0.06); overflow: hidden;">
                            <div class="mp-banner-fallback" style="text-align: center; opacity: 0.9;">
                                <div style="font-size: 32px; line-height: 1; margin-bottom: 4px;"><?= $catEmoji ?></div>
                                <div style="font-size: 11px; font-weight: 700; color: #38bdf8; letter-spacing: 0.6px; text-transform: uppercase;"><?= htmlspecialchars($item->slug, ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                            <?php if ($item->previewImage !== ''): ?>
                                <img src="<?= htmlspecialchars($item->previewImage, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($item->title, ENT_QUOTES, 'UTF-8') ?>" loading="lazy" onload="this.style.opacity='1';" onerror="this.remove();" style="position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; opacity: 0; transition: opacity 0.25s ease;">
                            <?php endif; ?>
                            <div style="position: absolute; top: 10px; left: 10px; display: flex; align-items: center; gap: 6px;">
                                <?php if ($item->verified): ?>
                                    <span style="background: rgba(16, 185, 129, 0.92); color: #fff; font-size: 10px; font-weight: 700; padding: 3px 8px; border-radius: 12px;">✓ Oficial</span>
                                <?php else: ?>
                                    <span style="background: rgba(245, 158, 11, 0.92); color: #0f172a; font-size: 10px; font-weight: 700; padding: 3px 8px; border-radius: 12px;">🌐 Comunidade</span>
                                <?php endif; ?>
                                <span style="background: rgba(15, 23, 42, 0.85); color: #cbd5e1; font-size: 10px; font-weight: 600; padding: 3px 8px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.12);">Ring <?= (int)$item->ring ?></span>
                            </div>
                            <span style="position: absolute; top: 10px; right: 10px; background: rgba(15, 23, 42, 0.88); font-family: monospace; font-size: 11px; color: #38bdf8; font-weight: 700; padding: 3px 8px; border-radius: 8px; border: 1px solid rgba(56,189,248,0.3);">v<?= htmlspecialchars($item->version, ENT_QUOTES, 'UTF-8') ?></span>
                        </div>

                        <div style="padding: 16px 18px 8px;">
                        <h3 style="margin: 0 0 6px 0; font-size: 16px; font-weight: 700; color: #fff;">
                            <?= htmlspecialchars($item->title, ENT_QUOTES, 'UTF-8') ?>
                        </h3>
                        <p title="<?= htmlspecialchars($item->description ?: 'Plugin oficial do ecossistema Domain-System.', ENT_QUOTES, 'UTF-8') ?>" style="margin: 0 0 12px 0; font-size: 13px; color: #94a3b8; line-height: 1.5; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; min-height: 58.5px;">
                            <?= htmlspecialchars($item->description ?: 'Plugin oficial do ecossistema Domain-System.', ENT_QUOTES, 'UTF-8') ?>
                        </p>

                        <?php if (!empty($missingDeps)): ?>
                            <div style="background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.3); color: #fbbf24; font-size: 11px; padding: 6px 10px; border-radius: 6px; margin-bottom: 10px;">
                                🔗 Dependência automática: <strong><?= htmlspecialchars(implode(', ', $missingDeps), ENT_QUOTES, 'UTF-8') ?></strong> será instalado junto.
                            </div>
                        <?php endif; ?>

                        <div style="display: flex; justify-content: space-between; font-size: 11px; color: #64748b;">
                            <span>Autor: <?= htmlspecialchars($item->author, ENT_QUOTES, 'UTF-8') ?></span>
                            <span>Tamanho: <?= htmlspecialchars($formatBytes($item->sizeBytes), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        </div>
                    </div>

                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 18px 16px; border-top: 1px solid rgba(255,255,255,0.06);">
                        <a href="<?= htmlspecialchars($item->repository, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" style="color: #94a3b8; font-size: 12px; text-decoration: none; font-weight: 600;">
                            GitHub &rarr;
                        </a>

                        <?php if ($item->isCoreProtected()): ?>
                            <span style="background: rgba(100,116,139,0.2); color: #94a3b8; padding: 7px 12px; border-radius: 6px; font-size: 12px; font-weight: 600;">
                                🔒 Protegido (Core)
                            </span>
                        <?php elseif ($item->status === \DomainSystem\Plugins\marketplace\DTO\MarketplaceItem::STATUS_INSTALLED): ?>
                            <span style="background: rgba(16, 185, 129, 0.14); color: #34d399; padding: 7px 12px; border-radius: 6px; font-size: 12px; font-weight: 700;">
                                ✓ Instalado (v<?= htmlspecialchars((string)$item->installedVersion, ENT_QUOTES, 'UTF-8') ?>)
                            </span>
                        <?php else: ?>
                            <form action="<?= htmlspecialchars($baseUrl . '/admin/plugins/store/install', ENT_QUOTES, 'UTF-8') ?>" method="POST" style="margin: 0;" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='⏳ Instalando...';">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="slug" value="<?= htmlspecialchars($item->slug, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="with_dependencies" value="1">
                                <button type="submit" style="background: <?= $item->hasUpdate() ? 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)' : 'linear-gradient(135deg, #0ea5e9 0%, #2563eb 100%)' ?>; color: #fff; border: none; padding: 8px 14px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer;">
                                    <?= $item->hasUpdate() ? '⬆ Atualizar v' . htmlspecialchars($item->version, ENT_QUOTES, 'UTF-8') : '⬇ Instalar em 1 Clique' ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="background: #0f172a; border: 1px dashed rgba(255,255,255,0.15); border-radius: 12px; padding: 40px; text-align: center; color: #94a3b8;">
            <p style="margin: 0 0 10px 0; font-size: 15px;">Não foi possível carregar o catálogo remoto no momento.</p>
            <p style="margin: 0; font-size: 13px;">Verifique a conexão com o GitHub e clique em <strong>Sincronizar Catálogo</strong>.</p>
        </div>
    <?php endif; ?>
</div>

<script>
var activeMpCategory = 'all';
function selectMpCategory(btn) {
    activeMpCategory = btn.getAttribute('data-cat') || 'all';
    document.querySelectorAll('#mp_cat_filters button').forEach(function(b) {
        var isSel = b === btn;
        b.style.background = isSel ? '#0ea5e9' : 'rgba(255,255,255,0.06)';
        b.style.color = isSel ? '#fff' : '#cbd5e1';
    });
    filterMarketplaceCards();
}
function filterMarketplaceCards() {
    var q = (document.getElementById('mp_search').value || '').toLowerCase().trim();
    document.querySelectorAll('.mp-card').forEach(function(card) {
        var cat = card.getAttribute('data-category') || '';
        var hay = card.getAttribute('data-search') || '';
        var matchCat = (activeMpCategory === 'all' || cat === activeMpCategory);
        var matchQ = (q === '' || hay.indexOf(q) !== -1);
        card.style.display = (matchCat && matchQ) ? 'flex' : 'none';
    });
}
</script>
