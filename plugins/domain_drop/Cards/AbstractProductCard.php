<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Cards;

use DomainSystem\Plugins\domain_drop\Contracts\ProductCardInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use DomainSystem\Plugins\domain_drop\Services\CategoryTaxonomyService;

/**
 * Classe Abstrata Pai para Cards de Produtos do Catálogo DomainDrop (SOLID / Template Method / OCP).
 * 
 * Define a estrutura unificada, balanceamento semântico de tags HTML, cálculos de preço,
 * cabeçalho de imagem com badges posicionados, controles de status e ações rápidas.
 * As especializações filhas estendem e melhoram este card com atributos específicos de nicho.
 */
abstract class AbstractProductCard implements ProductCardInterface
{
    protected DropshipProductDto $product;
    protected array $options;

    public function __construct(DropshipProductDto $product, array $options = [])
    {
        $this->product = $product;
        $this->options = $options;
    }

    public function getProduct(): DropshipProductDto
    {
        return $this->product;
    }

    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * Renderização principal via Template Method Pattern.
     */
    public function render(): string
    {
        $id = (int)($this->product->id ?? 0);
        $isLive = ($this->product->status === 'published');
        $supplierHealth = strtolower(trim((string)($this->product->attributes['supplier_health'] ?? 'ok')));
        $hasSupplierAlert = in_array($supplierHealth, ['offline', 'out_of_stock'], true);
        $borderColor = $hasSupplierAlert ? '#ef4444' : $this->getCardBorderColor($isLive);
        $extraBoxShadow = $hasSupplierAlert ? ' box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.35), 0 8px 22px rgba(239, 68, 68, 0.22);' : '';
        $specializedClass = $this->getCardCssClass() . ($hasSupplierAlert ? ' supplier-health-alert' : '');

        $html = '<div data-product-id="' . $id . '" data-supplier-health="' . htmlspecialchars($supplierHealth, ENT_QUOTES, 'UTF-8') . '" id="prod-card-' . $id . '" class="domain-drop-card ' . htmlspecialchars($specializedClass, ENT_QUOTES, 'UTF-8') . '" style="background: var(--bg-panel, #1d2327); border: ' . ($hasSupplierAlert ? '2px' : '1.5px') . ' solid ' . $borderColor . ';' . $extraBoxShadow . ' border-radius: 8px; overflow: hidden; display: flex; flex-direction: column; transition: all 0.25s ease; position: relative; box-sizing: border-box;">';
        if ($hasSupplierAlert) {
            $healthReason = htmlspecialchars((string)($this->product->attributes['supplier_health_reason'] ?? 'Fornecedor indisponível ou esgotado'), ENT_QUOTES, 'UTF-8');
            $alertLabel = $supplierHealth === 'offline'
                ? '🔴 Fornecedor Offline — Pronto para Excluir'
                : '🔴 Estoque Zerado — Pausado';
            $html .= '<div id="prod-health-banner-' . $id . '" style="background: linear-gradient(90deg, rgba(220,38,38,0.96) 0%, rgba(153,27,27,0.96) 100%); color: #fff; font-size: 11px; font-weight: 800; padding: 6px 10px; display: flex; align-items: center; justify-content: space-between; gap: 6px; letter-spacing: 0.2px;" title="' . $healthReason . '"><span>' . $alertLabel . '</span><button type="button" onclick="recheckSupplierHealth(' . $id . ', this)" style="background: rgba(255,255,255,0.18); border: 1px solid rgba(255,255,255,0.45); color: #fff; border-radius: 4px; padding: 2px 7px; font-size: 10px; font-weight: 700; cursor: pointer; white-space: nowrap;">🔄 Reverificar</button></div>';
        }
        $html .= $this->renderImageSection($id, $isLive);
        $html .= $this->renderContentSection($id, $isLive);
        $html .= '</div>';

        return $html;
    }

    /**
     * Hook para classes filhas customizarem a cor de borda do card.
     */
    protected function getCardBorderColor(bool $isLive): string
    {
        return $isLive ? 'rgba(16, 185, 129, 0.45)' : 'rgba(245, 158, 11, 0.45)';
    }

    /**
     * Hook para classes filhas informarem classe CSS adicional.
     */
    protected function getCardCssClass(): string
    {
        return 'card-product-base';
    }

    /**
     * Renderiza o container da imagem com os badges organizados nos 4 cantos.
     */
    protected function renderImageSection(int $id, bool $isLive): string
    {
        $imgUrl = $this->product->mainImageUrl;
        $titleEsc = htmlspecialchars((string)$this->product->title, ENT_QUOTES, 'UTF-8');

        $html = '<div style="position: relative; width: 100%; height: 200px; background: #0b0e11; overflow: hidden;">';

        // 1. Canto Superior Esquerdo: Checkbox de Seleção + Badge de Status (No Ar / Em Revisão)
        $html .= '<div style="position: absolute; top: 10px; left: 10px; z-index: 5; display: flex; align-items: center; gap: 8px;">';
        $html .= '<input type="checkbox" class="prod-card-checkbox" id="card-check-' . $id . '" data-product-id="' . $id . '" onchange="onCardCheckboxChange(' . $id . ')" style="width: 18px; height: 18px; accent-color: #45f3ff; cursor: pointer; box-shadow: 0 2px 6px rgba(0,0,0,0.8); border-radius: 4px; margin: 0;">';
        
        $badgeBg = $isLive ? 'rgba(16, 185, 129, 0.95)' : 'rgba(245, 158, 11, 0.95)';
        $badgeColor = $isLive ? '#fff' : '#000';
        $badgeText = $isLive ? '<i class="fas fa-check-circle"></i> ✅ No Ar' : '<i class="fas fa-hourglass-half"></i> ⏳ Em Revisão';
        $badgeTitle = $isLive ? 'Status no Site: Ativo na Vitrine Pública' : 'Status no Site: Em Quarentena / Aguardando Aprovação Manual';
        $html .= '<div id="prod-status-badge-' . $id . '" style="background: ' . $badgeBg . '; backdrop-filter: blur(4px); color: ' . $badgeColor . '; padding: 2.5px 8px; border-radius: 4px; font-size: 10.5px; font-weight: 800; display: inline-flex; align-items: center; gap: 4px; box-shadow: 0 2px 6px rgba(0,0,0,0.4);" title="' . $badgeTitle . '">' . $badgeText . '</div>';
        $html .= '</div>';

        // 2. Imagem Principal com Fallback seguro
        if (!empty($imgUrl)) {
            $html .= '<img id="prod-main-img-' . $id . '" referrerpolicy="no-referrer" src="' . htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8') . '" alt="' . $titleEsc . '" onerror="this.onerror=null; this.src=\'https://images.unsplash.com/photo-1526738549149-8e07eca6c147?w=600&auto=format&fit=crop&q=80\';" style="width: 100%; height: 100%; object-fit: cover;">';
        } else {
            $html .= '<div id="prod-main-img-placeholder-' . $id . '" style="width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; color: var(--text-muted, #94a3b8);"><i class="fas fa-image" style="font-size: 32px;"></i></div>';
        }

        // 3. Canto Superior Direito: Badges Especializados e Contador de Fotos
        $html .= '<div style="position: absolute; top: 10px; right: 10px; display: flex; align-items: center; gap: 5px; z-index: 4;">';
        if (str_starts_with(strtoupper(trim($this->product->aliexpressId)), 'OWN_') || (($this->product->attributes['fulfillment_mode'] ?? '') === 'own_inventory')) {
            $ownStock = max(0, (int)($this->product->attributes['stock_quantity'] ?? 0));
            $ownBg = $ownStock > 0 ? 'rgba(16, 185, 129, 0.92)' : 'rgba(239, 68, 68, 0.92)';
            $html .= '<div style="background: ' . $ownBg . '; color: #fff; padding: 2px 7px; border-radius: 4px; font-size: 10px; font-weight: 800; box-shadow: 0 2px 6px rgba(0,0,0,0.45);" title="Produto físico em Estoque Próprio Nacional (não sincroniza com AliExpress)">📦 Próprio (' . $ownStock . ' un.)</div>';
        }
        $html .= $this->renderSpecializedTopBadges();

        $galleryCount = !empty($this->product->images) ? count($this->product->images) : (!empty($this->product->mainImageUrl) ? 1 : 0);
        $displayCount = $galleryCount > 1 ? 'flex' : 'none';
        $html .= '<div id="prod-imgs-badge-' . $id . '" style="background: rgba(0,0,0,0.7); backdrop-filter: blur(4px); color: #45f3ff; padding: 2px 7px; border-radius: 4px; font-size: 10.5px; font-weight: 600; display: ' . $displayCount . '; align-items: center; gap: 4px;"><i class="fas fa-images"></i> <span id="prod-imgs-count-' . $id . '">' . $galleryCount . '</span></div>';
        $html .= '</div>';

        // 4. Canto Inferior Esquerdo: Categoria
        $cat = htmlspecialchars($this->product->category ?: 'Dropship', ENT_QUOTES, 'UTF-8');
        $html .= '<div id="prod-category-badge-' . $id . '" style="position: absolute; bottom: 10px; left: 10px; background: rgba(0,0,0,0.8); backdrop-filter: blur(4px); color: #F0D060; padding: 3px 8px; border-radius: 4px; font-size: 10.5px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px; z-index: 4; box-shadow: 0 2px 6px rgba(0,0,0,0.4);" title="Categoria: ' . $cat . '">';
        $html .= $this->getCategoryIconHtml();
        $html .= '<span id="prod-category-text-' . $id . '">' . $cat . '</span></div>';

        // 5. Canto Inferior Direito: Rating e Procedência (Origem)
        $html .= '<div style="position: absolute; bottom: 10px; right: 10px; display: flex; align-items: center; gap: 5px; z-index: 4;">';
        if ($this->product->rating > 0) {
            $html .= '<div style="background: rgba(0,0,0,0.8); color: #fbbf24; padding: 2px 6px; border-radius: 4px; font-size: 10px; font-weight: 700; display: flex; align-items: center; gap: 3px;"><i class="fas fa-star" style="font-size: 9px;"></i> ' . number_format($this->product->rating, 1) . '</div>';
        }
        $html .= $this->renderOriginBadge($id);
        $html .= '</div>';

        $html .= '</div>'; // Fecha image section

        return $html;
    }

    protected function getCategoryIconHtml(): string
    {
        return '<i class="fas fa-tag" style="color: #fbbf24; font-size: 9px;"></i> ';
    }

    /**
     * Hook para classes filhas adicionarem badges específicos no topo direito.
     */
    protected function renderSpecializedTopBadges(): string
    {
        return '';
    }

    /**
     * Renderiza o badge de origem física / entreposto.
     */
    protected function renderOriginBadge(int $id): string
    {
        $isNational = (!empty($this->product->attributes['origem_brasil']) || (isset($this->product->attributes['ship_from']) && $this->product->attributes['ship_from'] === 'BR'));
        $isChina = (!empty($this->product->attributes['origem_china']) || (isset($this->product->attributes['ship_from']) && $this->product->attributes['ship_from'] === 'CN'));

        $originLabel = $isNational ? '<span>🇧🇷</span> BR' : ($isChina ? '<span>🇨🇳</span> CN' : '<span>🌐</span> GLOBAL');
        $originBg = $isNational ? 'rgba(16, 185, 129, 0.9)' : ($isChina ? 'rgba(59, 130, 246, 0.9)' : 'rgba(100, 116, 139, 0.9)');

        return '<div id="prod-origin-badge-' . $id . '" style="background: ' . $originBg . '; backdrop-filter: blur(4px); color: #fff; padding: 2px 6px; border-radius: 4px; font-size: 10px; font-weight: 700; display: flex; align-items: center; gap: 3px;" title="Procedência e Entreposto Físico">' . $originLabel . '</div>';
    }

    /**
     * Renderiza a seção de conteúdo (dados do vendedor, controles, títulos, precificação e ações).
     */
    protected function renderContentSection(int $id, bool $isLive): string
    {
        $html = '<div style="padding: 14px 16px; flex: 1; display: flex; flex-direction: column; justify-content: space-between; gap: 12px;">';
        $html .= '<div>';
        $html .= $this->renderStoreInfo();
        $html .= $this->renderCategoryAndOriginSelects($id);
        $html .= $this->renderTitle();
        $html .= $this->renderSpecializedAttributes();
        $html .= $this->renderPriceBox($id);
        $html .= '</div>';

        $html .= $this->renderActionFooter($id, $isLive);
        $html .= '</div>'; // Fecha content section

        return $html;
    }

    protected function renderStoreInfo(): string
    {
        $id = (int)($this->product->id ?? 0);
        $hasStore = !empty($this->product->attributes['store_name']);
        $name = $hasStore ? htmlspecialchars((string)$this->product->attributes['store_name'], ENT_QUOTES, 'UTF-8') : '';
        $url = !empty($this->product->attributes['store_url']) ? htmlspecialchars((string)$this->product->attributes['store_url'], ENT_QUOTES, 'UTF-8') : '';

        $html = '<div style="font-size: 11px; color: #a78bfa; margin-bottom: 6px; display: flex; align-items: center; justify-content: space-between; gap: 6px;">';
        $html .= '<div style="display: flex; align-items: center; gap: 4px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0;">';
        if ($hasStore) {
            $html .= '<i class="fas fa-store" style="font-size: 10px; flex-shrink: 0;"></i> ';
            if ($url !== '') {
                $html .= '<a href="' . $url . '" target="_blank" rel="noopener noreferrer" style="color: #a78bfa; text-decoration: none; font-weight: 500; overflow: hidden; text-overflow: ellipsis;" title="Abrir loja do vendedor no AliExpress">' . $name . '</a>';
            } else {
                $html .= '<span style="font-weight: 500; overflow: hidden; text-overflow: ellipsis;">' . $name . '</span>';
            }
        }
        $html .= '</div>';

        if ($id > 0) {
            $copyJs = "navigator.clipboard.writeText('" . $id . "').then(function(){ if(typeof MessageToast!=='undefined'){ MessageToast.success('ID #" . $id . " copiado! Cole no campo Produto Vinculado do DomainBlog.'); } });";
            $html .= '<button type="button" onclick="' . $copyJs . '" title="Copiar ID interno #' . $id . ' para vincular no DomainBlog" style="flex-shrink: 0; background: rgba(245,158,11,0.14); border: 1px solid rgba(245,158,11,0.4); color: #fde68a; font-family: monospace; font-size: 10.5px; font-weight: 700; padding: 2px 7px; border-radius: 5px; cursor: pointer; display: inline-flex; align-items: center; gap: 4px;">ID #' . $id . ' 📋</button>';
        }

        $html .= '</div>';

        return $html;
    }

    protected function renderCategoryAndOriginSelects(int $id): string
    {
        $categories = $this->options['categories'] ?? [];
        $officialCommercialCats = CategoryTaxonomyService::getCommercialCategories();
        $availableCats = !empty($categories) ? array_unique(array_merge($categories, $officialCommercialCats)) : $officialCommercialCats;

        $isNational = (!empty($this->product->attributes['origem_brasil']) || (isset($this->product->attributes['ship_from']) && $this->product->attributes['ship_from'] === 'BR'));
        $isChina = (!empty($this->product->attributes['origem_china']) || (isset($this->product->attributes['ship_from']) && $this->product->attributes['ship_from'] === 'CN'));
        $prodOrigin = $isNational ? 'BR' : ($isChina ? 'CN' : 'GLOBAL');
        $originColor = ($prodOrigin === 'BR') ? '#34d399' : (($prodOrigin === 'CN') ? '#60a5fa' : '#cbd5e1');

        $html = '<div style="margin-bottom: 8px; display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">';
        
        // Select Categoria
        $html .= '<div style="display: flex; align-items: center; gap: 4px; flex: 1; min-width: 120px;">';
        $html .= '<span style="font-size: 10px; color: #94a3b8; font-weight: 700; text-transform: uppercase;"><i class="fas fa-tag" style="color: #fbbf24;"></i> Cat:</span>';
        $html .= '<select class="admin-prod-category-select" id="prod-category-select-' . $id . '" data-product-id="' . $id . '" onchange="updateProductCategory(' . $id . ', this.value)" style="width: 100%; background: rgba(0,0,0,0.5); border: 1px solid rgba(255,255,255,0.18); color: #F0D060; font-size: 11px; font-weight: 600; padding: 2px 4px; border-radius: 4px; outline: none; cursor: pointer; text-overflow: ellipsis; white-space: nowrap;">';
        foreach ($availableCats as $catOpt) {
            $sel = ($this->product->category === $catOpt) ? 'selected' : '';
            $catEsc = htmlspecialchars($catOpt, ENT_QUOTES, 'UTF-8');
            $html .= '<option value="' . $catEsc . '" ' . $sel . ' style="background: #1d2327; color: #fff;">' . $catEsc . '</option>';
        }
        $html .= '</select></div>';

        // Select Origem
        $html .= '<div style="display: flex; align-items: center; gap: 4px;">';
        $html .= '<span style="font-size: 10px; color: #94a3b8; font-weight: 700; text-transform: uppercase;"><i class="fas fa-map-marker-alt" style="color: #60a5fa;"></i> Origem:</span>';
        $html .= '<select class="admin-prod-origin-select" id="prod-origin-select-' . $id . '" data-product-id="' . $id . '" onchange="updateProductOrigin(' . $id . ', this.value)" style="background: rgba(0,0,0,0.5); border: 1px solid rgba(255,255,255,0.18); color: ' . $originColor . '; font-size: 11px; font-weight: 700; padding: 2px 4px; border-radius: 4px; outline: none; cursor: pointer;">';
        $html .= '<option value="BR" ' . ($prodOrigin === 'BR' ? 'selected' : '') . ' style="background: #1d2327; color: #34d399;">🇧🇷 Brasil</option>';
        $html .= '<option value="CN" ' . ($prodOrigin === 'CN' ? 'selected' : '') . ' style="background: #1d2327; color: #60a5fa;">🇨🇳 China</option>';
        $html .= '<option value="GLOBAL" ' . ($prodOrigin === 'GLOBAL' ? 'selected' : '') . ' style="background: #1d2327; color: #cbd5e1;">🌐 Global</option>';
        $html .= '</select></div>';

        $html .= '</div>';

        return $html;
    }

    protected function renderTitle(): string
    {
        $id = (int)($this->product->id ?? 0);
        $titleEsc = htmlspecialchars((string)$this->product->title, ENT_QUOTES, 'UTF-8');
        $subtitle = trim((string)($this->product->attributes['subtitle'] ?? ($this->product->attributes['subtitulo'] ?? '')));
        $html = '<h4 id="prod-title-' . $id . '" style="margin: 0 0 ' . ($subtitle !== '' ? '4px' : '10px') . ' 0; font-size: 13.5px; font-weight: 600; color: #fff; line-height: 1.4; max-height: 2.8em; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;" title="' . $titleEsc . '">' . $titleEsc . '</h4>';
        if ($subtitle !== '') {
            $subEsc = htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8');
            $html .= '<div id="prod-subtitle-' . $id . '" style="margin: 0 0 10px 0; font-size: 11px; color: #94a3b8; font-weight: 500; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="' . $subEsc . '">' . $subEsc . '</div>';
        }
        return $html;
    }

    /**
     * Hook para classes filhas injetarem atributos visuais específicos de nicho (tamanhos, cores, specs).
     */
    protected function renderSpecializedAttributes(): string
    {
        return '';
    }

    protected function renderPriceBox(int $id): string
    {
        $rate = (float)($this->options['rate'] ?? 5.75);
        $costUsd = (float)$this->product->costPriceUsd;
        $storedCostBrl = (float)($this->product->attributes['cost_price_brl'] ?? 0.0);
        $costBrl = $storedCostBrl > 0.0 ? round($storedCostBrl, 2) : round($costUsd * $rate, 2);
        $saleBrl = (float)$this->product->salePriceBrl;
        $compareAtBrl = (float)($this->product->attributes['preco_original_brl'] ?? 0.0);
        $hasPromo = $compareAtBrl > ($saleBrl + 0.01) && $saleBrl > 0.0;
        $promoPct = $hasPromo ? (int)round((1.0 - ($saleBrl / $compareAtBrl)) * 100) : 0;

        $html = '<div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.06); border-radius: 6px; padding: 8px 12px; margin-bottom: 4px;">';
        $html .= '<div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 3px;">';
        $html .= '<span style="font-size: 11px; color: var(--text-muted, #94a3b8);">Custo Fornecedor:</span>';
        $html .= '<span id="prod-cost-usd-' . $id . '" style="font-size: 11.5px; color: #94a3b8; font-family: monospace;">$' . number_format($costUsd, 2) . ' (~R$ ' . number_format($costBrl, 2, ',', '.') . ')</span>';
        $html .= '</div>';
        $html .= '<div style="display: flex; justify-content: space-between; align-items: baseline; border-top: 1px dashed rgba(255,255,255,0.08); padding-top: 5px; margin-top: 3px;">';
        $html .= '<span style="font-size: 11.5px; font-weight: 600; color: #5cd67d;">Venda Sugerida:</span>';
        $html .= '<span id="prod-sale-brl-' . $id . '" style="font-size: 15px; font-weight: 800; color: #5cd67d; font-family: monospace;">R$ ' . number_format($saleBrl, 2, ',', '.') . '</span>';
        $html .= '</div>';
        $promoDisplay = $hasPromo ? 'flex' : 'none';
        $promoHtml = $hasPromo
            ? '<span style="color: #94a3b8; text-decoration: line-through;">De R$ ' . number_format($compareAtBrl, 2, ',', '.') . '</span><span style="background: rgba(240,208,96,0.16); color: #F0D060; border: 1px solid rgba(240,208,96,0.35); padding: 1px 6px; border-radius: 999px; font-weight: 700;">-' . $promoPct . '% OFF</span>'
            : '';
        $html .= '<div id="prod-promo-badge-' . $id . '" style="display: ' . $promoDisplay . '; justify-content: space-between; align-items: center; margin-top: 4px; font-size: 10.5px; font-family: monospace;">' . $promoHtml . '</div>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Renderiza o rodapé de ações organizadas em 2 linhas estruturadas.
     */
    protected function renderActionFooter(int $id, bool $isLive): string
    {
        $baseUrl = (string)($this->options['baseUrl'] ?? '');
        $rate = (float)($this->options['rate'] ?? 5.75);
        $titleJson = htmlspecialchars(json_encode((string)$this->product->title, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');

        $html = '<div style="border-top: 1px solid rgba(255,255,255,0.08); padding-top: 10px; display: flex; flex-direction: column; gap: 8px;">';

        // Linha 0: Controle de Validade na Vitrine (Combobox único de 1 a 30 dias -> contabilizado em horas)
        $ttlVal = $this->product->getVisibilityTtlValue();
        $ttlUnit = $this->product->getVisibilityTtlUnit();
        $selectedDays = 0;
        if ($ttlUnit === 'days' && $ttlVal > 0) {
            $selectedDays = min(30, $ttlVal);
        } elseif ($ttlUnit === 'hours' && $ttlVal > 0) {
            $selectedDays = min(30, max(1, (int)ceil($ttlVal / 24)));
        }

        $expiresAt = $this->product->getVisibilityExpiresAt();
        $expiredReason = $this->product->getVisibilityExpiredReason();
        $isExpired = $this->product->isVisibilityExpired() || $expiredReason !== null;

        $ttlBadgeText = '';
        if ($isExpired) {
            $ttlBadgeText = '⌛ Expirado';
        } elseif ($expiresAt !== null) {
            $diffSec = strtotime($expiresAt) - time();
            if ($diffSec > 0) {
                $totalHours = intdiv($diffSec, 3600);
                $remMins = intdiv($diffSec % 3600, 60);
                if ($totalHours >= 24) {
                    $remDays = intdiv($totalHours, 24);
                    $ttlBadgeText = "⏳ {$remDays}d ({$totalHours}h)";
                } elseif ($totalHours > 0) {
                    $ttlBadgeText = "⏳ {$totalHours}h";
                } else {
                    $ttlBadgeText = '⏳ ' . max(1, $remMins) . 'm';
                }
            }
        }

        $html .= '<div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; background: rgba(0,0,0,0.28); border: 1px solid ' . ($isExpired ? 'rgba(245,158,11,0.5)' : 'rgba(255,255,255,0.1)') . '; border-radius: 7px; padding: 7px 10px; flex-wrap: wrap; box-sizing: border-box;">';
        $html .= '<div style="display: inline-flex; align-items: center; gap: 8px; flex: 1; min-width: 170px;">';
        $html .= '<label for="prod-ttl-days-' . $id . '" style="font-size: 11.5px; font-weight: 700; color: #cbd5e1; white-space: nowrap; margin: 0;" title="Validade na vitrine em dias (contabilizada em horas na página Ver Detalhes). Ao vencer, o produto fica oculto para reavaliação.">⏱️ Validade:</label>';
        $html .= '<select id="prod-ttl-days-' . $id . '" onchange="saveProductVisibilityTtl(' . $id . ')" style="min-height: 32px; height: auto; line-height: 1.3; box-sizing: border-box; background: #111827; border: 1px solid rgba(255,255,255,0.22); color: #f8fafc; border-radius: 6px; font-size: 12px; font-weight: 600; padding: 5px 8px; cursor: pointer; flex: 1; min-width: 128px; max-width: 175px;" title="Selecione a quantidade de dias (até 30 dias) para o temporizador do produto">';
        $html .= '<option value="0"' . ($selectedDays === 0 ? ' selected' : '') . '>Sem limite</option>';
        for ($dayOpt = 1; $dayOpt <= 30; $dayOpt++) {
            $hoursOpt = $dayOpt * 24;
            $dayLabel = $dayOpt === 1 ? '1 dia (24h)' : "{$dayOpt} dias ({$hoursOpt}h)";
            $html .= '<option value="' . $dayOpt . '"' . ($selectedDays === $dayOpt ? ' selected' : '') . '>' . $dayLabel . '</option>';
        }
        $html .= '</select>';
        $html .= '</div>';
        $html .= '<span id="prod-ttl-badge-' . $id . '" style="font-size: 11px; font-weight: 700; color: ' . ($isExpired ? '#fbbf24' : '#38bdf8') . '; white-space: nowrap;">' . htmlspecialchars($ttlBadgeText) . '</span>';
        $html .= '</div>';

        // Linha 0.5: Botão Oferta Relâmpago (24h) — envia o produto para o container Ofertas Relâmpago e para a Home
        $isFlashActive = $this->product->isFlashDealActive();
        $flashRemSec = $this->product->getFlashDealRemainingSeconds();
        $flashRemHours = $flashRemSec > 0 ? max(1, (int)ceil($flashRemSec / 3600)) : 0;
        $flashBtnBg = $isFlashActive
            ? 'linear-gradient(135deg, rgba(240,208,96,0.28) 0%, rgba(212,175,55,0.22) 100%)'
            : 'rgba(212,175,55,0.08)';
        $flashBtnBorder = $isFlashActive ? 'rgba(240,208,96,0.7)' : 'rgba(212,175,55,0.3)';
        $flashBtnColor = $isFlashActive ? '#FFE082' : '#F0D060';
        $flashBtnText = $isFlashActive
            ? "⚡ Em Oferta Relâmpago ({$flashRemHours}h) — Remover"
            : '⚡ Oferta Relâmpago (24h)';
        $flashNextState = $isFlashActive ? '0' : '1';
        $html .= '<button type="button" id="prod-flash-btn-' . $id . '" data-flash-active="' . ($isFlashActive ? '1' : '0') . '" onclick="toggleProductFlashDeal(' . $id . ', ' . $flashNextState . ')" style="width: 100%; height: 27px; padding: 0 10px; font-size: 11px; font-weight: 700; color: ' . $flashBtnColor . '; background: ' . $flashBtnBg . '; border: 1px solid ' . $flashBtnBorder . '; border-radius: 5px; display: inline-flex; align-items: center; justify-content: center; gap: 5px; cursor: pointer; box-sizing: border-box; line-height: 1; transition: all 0.2s ease;" title="Destacar este produto por 24 horas na seção Ofertas Relâmpago (refletida na Home do site)">' . $flashBtnText . '</button>';

        if (!$isLive && $isExpired) {
            $html .= '<button type="button" id="prod-revalidate-btn-' . $id . '" onclick="revalidateAndRepublishProduct(' . $id . ')" style="width: 100%; height: 27px; font-size: 11px; font-weight: 700; color: #05131a; background: linear-gradient(135deg, #38bdf8, #0ea5e9); border: none; border-radius: 5px; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 5px;" title="Verifica disponibilidade na API oficial do AliExpress, renova a validade e republica na loja">🔄 Revalidar na API &amp; Republicar</button>';
        }

        // Linha 1: Botão Principal de Curadoria (Carregar no Site / Ocultar) + Ajustes + Excluir
        $html .= '<div style="display: flex; align-items: center; justify-content: space-between; gap: 6px;">';
        
        $btnStatusBg = $isLive ? 'rgba(245, 158, 11, 0.15)' : 'linear-gradient(135deg, #059669 0%, #10b981 100%)';
        $btnStatusBorder = $isLive ? 'rgba(245, 158, 11, 0.4)' : '#10b981';
        $btnStatusColor = $isLive ? '#fbbf24' : '#fff';
        $btnStatusText = $isLive ? '<i class="fas fa-pause-circle"></i> Ocultar' : '<i class="fas fa-check-circle"></i> Carregar no Site';
        $btnStatusTitle = $isLive ? 'Ocultar da vitrine e mover para Quarentena' : 'Aprovar e Carregar este produto para o Site';
        $nextStatus = $isLive ? 'draft' : 'published';

        $html .= '<button type="button" id="prod-toggle-status-btn-' . $id . '" onclick="toggleProductLiveStatus(' . $id . ', \'' . $nextStatus . '\')" style="flex: 1; height: 28px; padding: 0 10px; font-size: 11.5px; font-weight: 700; color: ' . $btnStatusColor . '; background: ' . $btnStatusBg . '; border: 1px solid ' . $btnStatusBorder . '; border-radius: 5px; display: inline-flex; align-items: center; justify-content: center; gap: 5px; cursor: pointer; box-sizing: border-box; line-height: 1; transition: all 0.2s ease;" title="' . $btnStatusTitle . '">' . $btnStatusText . '</button>';

        $html .= '<button type="button" onclick="openProductConfigModal(' . $id . ')" style="height: 28px; padding: 0 9px; font-size: 11px; font-weight: 700; color: #c084fc; background: rgba(192, 132, 252, 0.12); border: 1px solid rgba(192, 132, 252, 0.35); border-radius: 5px; display: inline-flex; align-items: center; gap: 4px; cursor: pointer; box-sizing: border-box; line-height: 1;" title="Configurações do Card: Tamanhos, Cores, Frete e Fornecedor"><i class="fas fa-cog"></i> Ajustes</button>';

        $html .= '<button type="button" onclick="openDeleteProductModal(' . $id . ', ' . $titleJson . ')" style="height: 28px; padding: 0 9px; font-size: 11px; font-weight: 700; color: #f87171; background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.35); border-radius: 5px; display: inline-flex; align-items: center; gap: 4px; cursor: pointer; box-sizing: border-box; line-height: 1; white-space: nowrap;" title="Excluir produto do catálogo" aria-label="Excluir produto">✕ Excluir</button>';

        $html .= '</div>';

        // Linha 2: Links Rápidos (Loja, Fornecedor, Preço, Fotos, Vídeo)
        $directAeUrl = !empty($this->product->attributes['aliexpress_url']) ? (string)$this->product->attributes['aliexpress_url'] : '';
        $isRealAeId = !empty($this->product->aliexpressId) && preg_match('/^\d{8,24}$/', (string)$this->product->aliexpressId);
        if ($directAeUrl === '' && $isRealAeId) {
            $directAeUrl = 'https://pt.aliexpress.com/item/' . htmlspecialchars((string)$this->product->aliexpressId) . '.html?country=BR&locale=pt_BR&currency=BRL';
        }
        $aeLink = $directAeUrl !== '' ? $directAeUrl : 'https://www.aliexpress.com/wholesale?SearchText=' . urlencode((string)$this->product->title);
        $prodSlug = urlencode((string)$this->product->slug);

        $html .= '<div style="display: flex; align-items: center; justify-content: space-between; gap: 4px; flex-wrap: wrap;">';
        $html .= '<div style="display: flex; align-items: center; gap: 4px;">';
        $html .= '<a href="' . $baseUrl . '/produto/' . $prodSlug . '" target="_blank" style="height: 24px; padding: 0 7px; font-size: 10.5px; font-weight: 600; color: #45f3ff; background: rgba(69, 243, 255, 0.08); border: 1px solid rgba(69, 243, 255, 0.2); border-radius: 4px; display: inline-flex; align-items: center; gap: 3px; text-decoration: none; box-sizing: border-box; line-height: 1;" title="Visualizar na loja virtual"><i class="fas fa-eye"></i> Loja</a>';
        $html .= '<a href="' . htmlspecialchars($aeLink, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer" style="height: 24px; padding: 0 7px; font-size: 10.5px; font-weight: 600; color: #ff6b6b; background: rgba(255, 107, 107, 0.08); border: 1px solid rgba(255, 107, 107, 0.2); border-radius: 4px; display: inline-flex; align-items: center; gap: 3px; text-decoration: none; box-sizing: border-box; line-height: 1;" title="Abrir fornecedor no AliExpress"><i class="fas fa-external-link-alt"></i> Fornecedor</a>';
        $html .= '</div>';

        $storedCostBrlBtn = (float)($this->product->attributes['cost_price_brl'] ?? 0.0);
        $btnCostBrl = $storedCostBrlBtn > 0.0 ? round($storedCostBrlBtn, 2) : (float)round((float)$this->product->costPriceUsd * $rate, 2);
        $btnCompareAtBrl = (float)($this->product->attributes['preco_original_brl'] ?? 0.0);
        $btnPromoPct = (int)($this->product->attributes['promo_discount_percent'] ?? 0);
        if ($btnPromoPct <= 0 && $btnCompareAtBrl > ((float)$this->product->salePriceBrl + 0.01) && (float)$this->product->salePriceBrl > 0.0) {
            $btnPromoPct = (int)round((1.0 - ((float)$this->product->salePriceBrl / $btnCompareAtBrl)) * 100);
        }
        $html .= '<div style="display: flex; align-items: center; gap: 4px;">';
        $html .= '<button type="button" onclick="openPriceModal(' . $id . ', ' . $titleJson . ', ' . (float)$this->product->costPriceUsd . ', ' . $btnCostBrl . ', ' . (float)$this->product->salePriceBrl . ', ' . $btnCompareAtBrl . ', ' . $btnPromoPct . ')" style="height: 24px; padding: 0 7px; font-size: 10.5px; font-weight: 600; color: #fbbf24; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.25); border-radius: 4px; display: inline-flex; align-items: center; gap: 3px; cursor: pointer; box-sizing: border-box; line-height: 1;" title="Editar Custo, Preço e Desconto Promocional"><i class="fas fa-dollar-sign"></i> Preço</button>';
        $html .= '<button type="button" onclick="openImagesModal(' . $id . ')" style="height: 24px; padding: 0 7px; font-size: 10.5px; font-weight: 600; color: #45f3ff; background: rgba(69, 243, 255, 0.08); border: 1px solid rgba(69, 243, 255, 0.2); border-radius: 4px; display: inline-flex; align-items: center; gap: 3px; cursor: pointer; box-sizing: border-box; line-height: 1;" title="Gerenciar Fotos"><i class="fas fa-images"></i> Fotos</button>';

        $prodVideoUrl = !empty($this->product->attributes['video_url']) ? (string)$this->product->attributes['video_url'] : '';
        if ($prodVideoUrl !== '') {
            $html .= '<button type="button" id="prod-video-btn-' . $id . '" onclick="downloadCardVideo(' . $id . ', event)" style="height: 24px; padding: 0 7px; font-size: 10.5px; font-weight: 700; color: #c084fc; background: rgba(168, 85, 247, 0.15); border: 1px solid rgba(168, 85, 247, 0.35); border-radius: 4px; display: inline-flex; align-items: center; gap: 3px; cursor: pointer; box-sizing: border-box; line-height: 1;" title="Baixar Vídeo MP4 do fornecedor"><i class="fas fa-video"></i> Vídeo</button>';
        }

        $html .= '</div>';
        $html .= '</div>';

        $html .= '</div>'; // Fecha action footer

        return $html;
    }
}
