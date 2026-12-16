<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Blocks;

use DomainSystem\Core\Theme\Parts\Contracts\BlockInterface;
use DomainSystem\Core\Theme\Parts\Contracts\ElementStyleRendererInterface;
use DomainSystem\Core\Theme\Parts\Contracts\HtmlSanitizerInterface;
use DomainSystem\Core\Theme\Parts\Contracts\PublicUrlResolverInterface;
use DomainSystem\Core\Theme\Parts\Contracts\Styles\StylableElementInterface;
use DomainSystem\Core\Theme\Parts\Contracts\ThemePartInterface;
use DomainSystem\Core\Theme\Parts\Styles\ElementStyleRenderer;
use DomainSystem\Core\Theme\Parts\Styles\Traits\StylableElementTrait;
use DomainSystem\Core\Theme\Parts\Support\SafeHtmlSanitizer;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;

/**
 * Bloco Semântico de Vitrine de Dropshipping para o Flex Builder / Storefront.
 *
 * Renderiza cards ultra responsivos em CSS Grid conectados ao catálogo de produtos
 * minerados do AliExpress, com checkout direto integrado ao DomainCommerce.
 */
class DropshipShowcaseBlock implements BlockInterface, StylableElementInterface
{
    use StylableElementTrait;

    private DropshipCatalogRepositoryInterface $catalogRepo;
    private ElementStyleRendererInterface $styleRenderer;
    private HtmlSanitizerInterface $htmlSanitizer;
    private ?PublicUrlResolverInterface $urlResolver;

    public function __construct(
        DropshipCatalogRepositoryInterface $catalogRepo,
        ?ElementStyleRendererInterface $styleRenderer = null,
        ?HtmlSanitizerInterface $htmlSanitizer = null,
        ?PublicUrlResolverInterface $urlResolver = null
    ) {
        $this->catalogRepo = $catalogRepo;
        $this->styleRenderer = $styleRenderer ?? new ElementStyleRenderer();
        $this->htmlSanitizer = $htmlSanitizer ?? new SafeHtmlSanitizer();
        $this->urlResolver = $urlResolver;
    }

    public function getType(): string
    {
        return 'dropship_showcase';
    }

    public function getName(): string
    {
        return 'Vitrine Dropshipping (AliExpress)';
    }

    public function getIcon(): string
    {
        return '🛍️';
    }

    public function getCategory(): string
    {
        return 'ecommerce';
    }

    public function getAllowedPartTypes(): array
    {
        return [ThemePartInterface::TYPE_SECTION, ThemePartInterface::TYPE_FOOTER];
    }

    public function getSchema(): array
    {
        return [
            'title' => [
                'type' => 'text',
                'label' => 'Título da Vitrine',
                'default' => 'Tendências em Alta & Mais Vendidos',
            ],
            'subtitle' => [
                'type' => 'text',
                'label' => 'Subtítulo',
                'default' => 'Produtos virais selecionados com envio direto e garantia de satisfação.',
            ],
            'columns' => [
                'type' => 'select',
                'label' => 'Colunas no Desktop',
                'options' => [
                    ['value' => '1', 'label' => '1 Coluna'],
                    ['value' => '2', 'label' => '2 Colunas'],
                    ['value' => '3', 'label' => '3 Colunas'],
                    ['value' => '4', 'label' => '4 Colunas (Padrão E-commerce)'],
                ],
                'default' => '4',
            ],
            'limit' => [
                'type' => 'number',
                'label' => 'Limite de Produtos',
                'default' => 8,
                'min' => 1,
                'max' => 24,
            ],
            'category' => [
                'type' => 'text',
                'label' => 'Filtrar por Categoria (opcional)',
                'default' => '',
            ],
            'button_text' => [
                'type' => 'text',
                'label' => 'Texto do Botão de Compra',
                'default' => 'Comprar Agora',
            ],
            'show_rating' => [
                'type' => 'boolean',
                'label' => 'Exibir Avaliação por Estrelas',
                'default' => true,
            ],
            'show_badge' => [
                'type' => 'boolean',
                'label' => 'Exibir Selo de Categoria',
                'default' => true,
            ],
            'show_countdown' => [
                'type' => 'boolean',
                'label' => 'Exibir Contador de Urgência 24h',
                'default' => true,
            ],
        ];
    }

    public function render(array $data = [], array $context = []): string
    {
        $attributes = $data;
        $title = (string)($attributes['title'] ?? 'Tendências em Alta & Mais Vendidos');
        $subtitle = (string)($attributes['subtitle'] ?? 'Produtos virais selecionados com envio direto.');
        $columns = max(1, min(4, (int)($attributes['columns'] ?? 4)));
        $limit = max(1, min(24, (int)($attributes['limit'] ?? 8)));
        $category = trim((string)($attributes['category'] ?? ''));
        $btnText = (string)($attributes['button_text'] ?? 'Comprar Agora');
        $showRating = (bool)($attributes['show_rating'] ?? true);
        $showBadge = (bool)($attributes['show_badge'] ?? true);
        $showCountdown = !isset($attributes['show_countdown']) || (bool)$attributes['show_countdown'];

        $criteria = ['status' => 'published'];
        if ($category !== '') {
            $criteria['category'] = $category;
        }

        $products = $this->catalogRepo->list($criteria, $limit, 0);

        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        if ($this->urlResolver !== null) {
            $resolvedBase = $this->urlResolver->resolve('/');
            if (!empty($resolvedBase)) {
                $baseUrl = rtrim($resolvedBase, '/');
            }
        }

        $cssClasses = 'domain-drop-showcase ds-block-dropship-showcase ' . $this->styleRenderer->getResponsiveVisibilityClasses($data);
        $customStyles = $this->styleRenderer->renderStyleString($data);
        $uniqueId = 'drop_showcase_' . uniqid();

        ob_start();
        ?>
        <section class="<?= htmlspecialchars($cssClasses) ?>" id="<?= $uniqueId ?>" style="padding: 40px 15px; width: 100%; box-sizing: border-box; <?= htmlspecialchars($customStyles) ?>">
            <?php if (!empty($title) || !empty($subtitle)): ?>
                <div style="text-align: center; max-width: 800px; margin: 0 auto 36px auto;">
                    <?php if ($showCountdown): ?>
                        <div style="display: inline-flex; align-items: center; gap: 8px; background: rgba(212,175,55,0.12); border: 1px solid rgba(212,175,55,0.35); padding: 5px 16px; border-radius: 20px; font-size: 12px; font-weight: 700; color: #FFE082; margin-bottom: 14px; text-transform: uppercase; letter-spacing: 0.5px;">
                            <span>🔥 Rotação 24h: Ofertas Virais Selecionadas</span>
                            <span id="<?= $uniqueId ?>_timer" style="background: rgba(0,0,0,0.6); padding: 2px 8px; border-radius: 10px; font-family: monospace; color: #fff;">24:00:00</span>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($title)): ?>
                        <h2 style="font-size: clamp(22px, 3vw, 32px); font-weight: 700; color: #fff; margin: 0 0 10px 0; letter-spacing: -0.5px;">
                            <?= htmlspecialchars($title) ?>
                        </h2>
                    <?php endif; ?>
                    <?php if (!empty($subtitle)): ?>
                        <p style="font-size: 15px; color: var(--text-muted, #94a3b8); margin: 0; line-height: 1.5;">
                            <?= htmlspecialchars($subtitle) ?>
                        </p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (empty($products)): ?>
                <div style="background: rgba(255,255,255,0.02); border: 1px dashed rgba(255,255,255,0.12); border-radius: 12px; padding: 48px 20px; text-align: center; max-width: 600px; margin: 0 auto;">
                    <div style="font-size: 38px; margin-bottom: 12px;">🛍️</div>
                    <h3 style="color: #fff; margin: 0 0 6px 0; font-size: 18px;">Vitrine em Atualização</h3>
                    <p style="color: var(--text-muted, #94a3b8); font-size: 14px; margin: 0;">
                        Novos produtos virais estão sendo minerados pelo DomainDrop. Volte em instantes!
                    </p>
                </div>
            <?php else: ?>
                <style>
                    #<?= $uniqueId ?> .drop-grid {
                        display: grid;
                        grid-template-columns: repeat(<?= $columns ?>, 1fr);
                        gap: 22px;
                        max-width: 1300px;
                        margin: 0 auto;
                    }
                    @media (max-width: 1024px) {
                        #<?= $uniqueId ?> .drop-grid {
                            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)) !important;
                        }
                    }
                    @media (max-width: 640px) {
                        #<?= $uniqueId ?> .drop-grid {
                            grid-template-columns: 1fr !important;
                        }
                    }
                    #<?= $uniqueId ?> .drop-card {
                        background: var(--bg-panel, #1d2327);
                        border: 1px solid var(--border, rgba(255,255,255,0.1));
                        border-radius: 12px;
                        overflow: hidden;
                        display: flex;
                        flex-direction: column;
                        transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
                    }
                    #<?= $uniqueId ?> .drop-card:hover {
                        transform: translateY(-4px);
                        box-shadow: 0 14px 28px rgba(0, 0, 0, 0.4);
                        border-color: rgba(255, 71, 71, 0.4);
                    }
                    #<?= $uniqueId ?> .drop-card img {
                        transition: transform 0.35s ease;
                    }
                    #<?= $uniqueId ?> .drop-card:hover img {
                        transform: scale(1.05);
                    }
                </style>

                <div class="drop-grid">
                    <?php foreach ($products as $p): ?>
                        <?php
                        $productUrl = !empty($p->slug) ? $baseUrl . '/produto/' . urlencode($p->slug) : $baseUrl . '/produto/' . (int)$p->id;
                        $checkoutUrl = $baseUrl . '/checkout/produto/' . (int)$p->id;
                        $originalPrice = (float)($p->attributes['original_price'] ?? ($p->attributes['regular_price'] ?? ($p->attributes['targetOriginalPrice'] ?? 0.0)));
                        $hasPromo = ($originalPrice > $p->salePriceBrl);
                        $hasVariants = method_exists($p, 'hasVariants') ? $p->hasVariants() : (!empty($p->attributes['variants']));
                        $axes = method_exists($p, 'getVariationAxes') ? $p->getVariationAxes() : ($p->attributes['variation_axes'] ?? []);
                        $publicoAlvo = (string)($p->attributes['publico_alvo'] ?? ($p->attributes['Público'] ?? ''));
                        $buyUrl = $hasVariants ? ($productUrl . '#product-variants-box') : $checkoutUrl;
                        $buyLabel = $hasVariants ? 'Escolher Opções' : $btnText;
                        ?>
                        <article class="drop-card">
                            <!-- Image Frame -->
                            <div style="position: relative; width: 100%; height: 230px; background: #0c0f12; overflow: hidden;">
                                <?php if (!empty($p->mainImageUrl)): ?>
                                    <img src="<?= htmlspecialchars($p->mainImageUrl) ?>" alt="<?= htmlspecialchars($p->title) ?>" loading="lazy" style="width: 100%; height: 100%; object-fit: cover;">
                                <?php else: ?>
                                    <div style="width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; color: var(--text-muted, #94a3b8); font-size: 32px;">
                                        📦
                                    </div>
                                <?php endif; ?>

                                <?php if ($showBadge && !empty($p->category)): ?>
                                    <span style="position: absolute; top: 12px; left: 12px; background: rgba(0,0,0,0.75); backdrop-filter: blur(4px); color: #fff; padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">
                                        <?= htmlspecialchars($p->category) ?>
                                    </span>
                                <?php endif; ?>

                                <?php if (!empty($publicoAlvo)): ?>
                                    <span style="position: absolute; bottom: 12px; right: 12px; background: rgba(15,23,42,0.85); border: 1px solid rgba(56,189,248,0.4); color: #38bdf8; padding: 3px 8px; border-radius: 6px; font-size: 10.5px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px; backdrop-filter: blur(4px);">
                                        <span><?= str_contains($publicoAlvo, 'Infantil') ? '👶' : '🧑' ?></span>
                                        <span><?= htmlspecialchars($publicoAlvo) ?></span>
                                    </span>
                                <?php endif; ?>

                                <?php if ($showRating && $p->rating > 0): ?>
                                    <?php
                                    $bStarsCount = (int)max(1, min(5, round((float)$p->rating)));
                                    $bStarsEmoji = str_repeat('⭐', $bStarsCount);
                                    ?>
                                    <span style="position: absolute; bottom: 12px; left: 12px; background: rgba(0,0,0,0.85); border: 1px solid rgba(251,191,36,0.3); backdrop-filter: blur(4px); color: #fbbf24; padding: 4px 8px; border-radius: 6px; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;">
                                        <span><?= $bStarsEmoji ?></span>
                                        <span style="color: #fff; font-family: monospace;"><?= number_format($p->rating, 1) ?></span>
                                    </span>
                                <?php endif; ?>

                                <?php if ($hasPromo): ?>
                                    <span style="position: absolute; top: 12px; right: 12px; background: linear-gradient(135deg, #ff4747 0%, #e02424 100%); color: #fff; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 700;">
                                        PROMO
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- Content -->
                            <div style="padding: 18px; flex: 1; display: flex; flex-direction: column; justify-content: space-between;">
                                <div>
                                    <h3 style="margin: 0 0 8px 0; font-size: 15px; font-weight: 600; color: #fff; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;" title="<?= htmlspecialchars($p->title) ?>">
                                        <?= htmlspecialchars($p->title) ?>
                                    </h3>

                                    <?php
                                    $cardRating = (float)($p->rating ?? 0.0);
                                    $ordersCount = (int)($p->ordersCount ?? 0);
                                    $salesInformed = (string)($p->attributes['Vendas_Informadas'] ?? '');
                                    $reviewsCount = (int)($p->attributes['reviews_count'] ?? 0);
                                    ?>
                                    <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 10px; font-size: 11.5px;">
                                        <?php if ($cardRating > 0): ?>
                                            <?php
                                            $starCount = (int)max(1, min(5, round($cardRating)));
                                            $starsEmoji = str_repeat('⭐', $starCount);
                                            ?>
                                            <span style="letter-spacing: 1px; font-size: 12px;"><?= $starsEmoji ?></span>
                                            <strong style="color: #fbbf24; font-family: monospace; font-size: 12px;"><?= number_format($cardRating, 1) ?></strong>
                                        <?php endif; ?>
                                        <?php if ($ordersCount > 0 && $salesInformed !== 'nao'): ?>
                                            <span style="color: #94a3b8; font-size: 11px;">• <strong style="color: #e2e8f0;"><?= number_format($ordersCount, 0, ',', '.') ?></strong> vendidos</span>
                                        <?php elseif ($reviewsCount > 0): ?>
                                            <span style="color: #94a3b8; font-size: 11px;">• <strong style="color: #e2e8f0;"><?= $reviewsCount ?></strong> avaliações</span>
                                        <?php elseif ($cardRating <= 0): ?>
                                            <span style="color: #94a3b8; font-size: 11px;">Item Verificado no Fornecedor</span>
                                        <?php else: ?>
                                            <span style="color: #94a3b8; font-size: 11px;">• <strong style="color: #e2e8f0;">Destaque</strong> em vendas</span>
                                        <?php endif; ?>
                                    </div>

                                    <?php if ($hasVariants && !empty($axes)): ?>
                                        <?php
                                        $axesLabels = [];
                                        if (!empty($axes['Cor'])) $axesLabels[] = '🎨 ' . count($axes['Cor']) . ' Cores';
                                        if (!empty($axes['Tamanho'])) $axesLabels[] = '📏 ' . implode(', ', array_slice($axes['Tamanho'], 0, 4)) . (count($axes['Tamanho']) > 4 ? '...' : '');
                                        ?>
                                        <div style="font-size: 11px; color: #F0D060; background: rgba(212,175,55,0.08); border: 1px solid rgba(212,175,55,0.25); border-radius: 6px; padding: 4px 8px; margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between; font-weight: 600;">
                                            <span><?= htmlspecialchars(implode(' • ', $axesLabels) ?: 'Variações Disponíveis') ?></span>
                                            <span style="color: #cbd5e1; font-size: 10px;">Opções</span>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Pricing Box -->
                                    <div style="margin-bottom: 16px;">
                                        <?php if ($hasPromo): ?>
                                            <div style="font-size: 12px; color: var(--text-muted, #94a3b8); text-decoration: line-through; margin-bottom: 2px;" data-price-brl="<?= htmlspecialchars((string)$originalPrice, ENT_QUOTES, 'UTF-8') ?>">
                                                R$ <?= number_format($originalPrice, 2, ',', '.') ?>
                                            </div>
                                        <?php endif; ?>
                                        <div style="font-size: 20px; font-weight: 700; color: #5cd67d; font-family: monospace;" data-price-brl="<?= htmlspecialchars((string)$p->salePriceBrl, ENT_QUOTES, 'UTF-8') ?>">
                                            R$ <?= number_format($p->salePriceBrl, 2, ',', '.') ?>
                                        </div>
                                        <?php
                                        $isNational = (!empty($p->attributes['origem_brasil']) || (isset($p->attributes['ship_from']) && $p->attributes['ship_from'] === 'BR'));
                                        $scFreeShip = !isset($p->attributes['frete_gratis']) || (bool)$p->attributes['frete_gratis'];
                                        $scShipType = strtolower(trim((string)($p->attributes['frete_tipo'] ?? '')));
                                        $scShipFee = max(0.0, (float)($p->attributes['frete_valor'] ?? 0.0));
                                        if (in_array($scShipType, ['pago', 'expresso'], true) || $scShipFee > 0.0) {
                                            $scFreeShip = false;
                                        }
                                        ?>
                                        <div style="font-size: 11px; color: <?= $isNational ? '#4ade80' : 'var(--text-muted, #94a3b8)' ?>; margin-top: 2px; font-weight: <?= $isNational ? '600' : 'normal' ?>; display: flex; align-items: center; flex-wrap: wrap; gap: 4px;">
                                            <span><?= $isNational ? (\DomainSystem\Plugins\domain_drop\Helpers\FlagHelper::br(15, 10) . ' Estoque no Brasil • Envio 3 a 7 dias') : '🌐 Importação Oficial com Rastreio' ?></span>
                                        </div>
                                        <div style="font-size: 11px; color: #38bdf8; margin-top: 3px; font-weight: 600; display: flex; align-items: center; gap: 4px;">
                                            <?php if ($scFreeShip): ?>
                                                <span style="color: #34d399;">🚚 Frete Grátis</span>
                                            <?php elseif ($scShipFee > 0.0): ?>
                                                <span data-price-brl="<?= htmlspecialchars((string)$scShipFee, ENT_QUOTES, 'UTF-8') ?>" data-price-prefix="🚚 Frete ">🚚 Frete R$ <?= number_format($scShipFee, 2, ',', '.') ?></span>
                                            <?php else: ?>
                                                <span>🚚 Frete calculado no checkout</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>

                                <!-- Action Buttons: Ver Detalhes e Comprar / Escolher Opções -->
                                <div style="display: flex; gap: 8px; margin-top: 4px;">
                                    <a href="<?= htmlspecialchars($productUrl) ?>" style="flex: 1; background: rgba(255,255,255,0.06); border: 1.5px solid rgba(255,255,255,0.18); color: #fff; text-decoration: none; padding: 0 6px; height: 38px; border-radius: 8px; font-size: 12px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; gap: 4px; box-sizing: border-box; transition: all 0.2s ease;">
                                        <span>🔍</span>
                                        <span>Ver Detalhes</span>
                                    </a>
                                    <a href="<?= htmlspecialchars($buyUrl) ?>" style="flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 6px; background: linear-gradient(135deg, #ff4747 0%, #e02424 100%); color: #fff; text-decoration: none; padding: 0 8px; height: 38px; border-radius: 8px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; box-shadow: 0 4px 14px rgba(255, 71, 71, 0.3); transition: filter 0.2s ease; box-sizing: border-box;">
                                        <span><?= htmlspecialchars($buyLabel) ?></span>
                                        <span>➔</span>
                                    </a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php
        return ob_get_clean() ?: '';
    }
}
