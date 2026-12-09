<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\tests;

use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Contracts\CurrencyConverterInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use DomainSystem\Plugins\domain_drop\Repositories\DomainDropSchemaEnsurer;
use DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipCatalogRepository;
use DomainSystem\Plugins\domain_drop\Services\ProductPriceSyncService;
use PDO;
use PHPUnit\Framework\TestCase;

final class ProductPriceSyncServiceTest extends TestCase
{
    private PDO $pdo;
    private PdoDropshipCatalogRepository $catalogRepo;

    protected function setUp(): void
    {
        DomainDropSchemaEnsurer::resetCache();
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->catalogRepo = new PdoDropshipCatalogRepository($this->pdo);
    }

    public function testQueueExcludesSandboxAndSyncUpdatesPriceAndPausesOutOfStockViaOfficialApi(): void
    {
        $realId1 = $this->catalogRepo->save(new DropshipProductDto(
            aliexpressId: '1005001111111',
            title: 'Relógio Smart Pro',
            slug: 'relogio-smart-pro',
            costPriceUsd: 10.0,
            salePriceBrl: 80.00,
            mainImageUrl: 'https://img.test/1.jpg',
            status: 'published'
        ));
        $realId2 = $this->catalogRepo->save(new DropshipProductDto(
            aliexpressId: '1005002222222',
            title: 'Fone Esgotado',
            slug: 'fone-esgotado',
            costPriceUsd: 8.0,
            salePriceBrl: 60.00,
            mainImageUrl: 'https://img.test/2.jpg',
            status: 'published'
        ));
        $this->catalogRepo->save(new DropshipProductDto(
            aliexpressId: 'SANDBOX_999',
            title: 'Produto Teste Sandbox',
            slug: 'produto-teste-sandbox',
            costPriceUsd: 0.2,
            salePriceBrl: 1.00,
            mainImageUrl: 'https://img.test/sb.jpg',
            status: 'published'
        ));

        $apiClient = $this->createMock(AliExpressApiClientInterface::class);
        $apiClient->method('getProductDetails')->willReturnCallback(static function (string $aeId): array {
            if ($aeId === '1005001111111') {
                return [
                    'aliexpress_ds_product_get_response' => [
                        'result' => [
                            'ae_item_base_info_dto' => ['product_status_type' => 'onSelling'],
                            'ae_item_sku_info_dtos' => [
                                'ae_item_sku_info_d_t_o' => [
                                    ['sku_available_stock' => 25, 'offer_sale_price' => '50.00'],
                                    ['sku_available_stock' => 10, 'offer_sale_price' => '62.00'],
                                ],
                            ],
                        ],
                    ],
                ];
            }
            return [
                'aliexpress_ds_product_get_response' => [
                    'result' => [
                        'ae_item_base_info_dto' => ['product_status_type' => 'onSelling'],
                        'ae_item_sku_info_dtos' => [
                            'ae_item_sku_info_d_t_o' => [
                                ['sku_available_stock' => 0, 'offer_sale_price' => '30.00'],
                            ],
                        ],
                    ],
                ],
            ];
        });

        $currency = $this->createMock(CurrencyConverterInterface::class);
        $currency->method('getExchangeRate')->willReturn(5.50);

        $svc = new ProductPriceSyncService($this->catalogRepo, $apiClient, $currency);

        // 1. Fila inclui apenas os 2 produtos publicados reais (nunca SANDBOX_*)
        $queue = $svc->getPublishedQueue(50);
        $this->assertCount(2, $queue);

        // 2. Produto 1: custo R$ 50,00 com markup 100% (2x) -> R$ 100,00
        $r1 = $svc->syncSingleProduct($realId1, ['default_markup_percent' => 100.0, 'min_profit_margin_brl' => 30.0]);
        $this->assertTrue($r1['success']);
        $this->assertSame('updated', $r1['action']);
        $this->assertEqualsWithDelta(100.00, $r1['new_price_brl'], 0.01);
        $this->assertSame(35, $r1['stock']);

        $reloaded1 = $this->catalogRepo->findById($realId1);
        $this->assertEqualsWithDelta(100.00, $reloaded1->salePriceBrl, 0.01);

        // 3. Produto 2: estoque 0 no fornecedor -> pausado automaticamente para draft
        $r2 = $svc->syncSingleProduct($realId2, ['default_markup_percent' => 100.0]);
        $this->assertTrue($r2['success']);
        $this->assertSame('paused', $r2['action']);
        $reloaded2 = $this->catalogRepo->findById($realId2);
        $this->assertSame('draft', $reloaded2->status);
    }

    public function testBrlCandidateNeverDoubleConvertsByExchangeRateInDetailStation(): void
    {
        $apiClient = $this->createMock(AliExpressApiClientInterface::class);
        $apiClient->method('getProductDetails')->willReturn([
            'aliexpress_ds_product_get_response' => [
                'result' => [
                    'ae_item_base_info_dto' => [
                        'subject'       => 'Kit Ferramentas Jogo Alicate Tramontina Universal Corte Bico',
                        'currency_code' => 'USD', // API devolve currency_code USD no baseInfo mesmo com busca em BRL
                    ],
                    'item_main_image_url' => 'https://img.test/alicate.jpg',
                    'ae_item_sku_info_dtos' => [
                        'ae_item_sku_info_d_t_o' => [
                            ['sku_id' => '1', 'sku_available_stock' => 20, 'offer_sale_price' => '178.54', 'currency_code' => 'BRL'],
                        ],
                    ],
                ],
            ],
        ]);

        $ctx = new \DomainSystem\Plugins\domain_drop\Services\Assembly\ProductAssemblyContext([
            'id'           => '1005003333333',
            'price'        => 178.54,
            'raw_price'    => 178.54,
            'currency'     => 'BRL',
            'main_image'   => 'https://img.test/alicate.jpg',
        ], ['markup_percent' => 100.0, 'exchange_rate' => 5.80]);

        $detailStation = new \DomainSystem\Plugins\domain_drop\Services\Assembly\Stations\ProductDetailExtractionStation($apiClient);
        $ctx = $detailStation->process($ctx);

        // Moeda DEVE continuar BRL (nunca sobrescrita para USD)
        $this->assertSame('BRL', $ctx->get('currency'));

        $pricingStation = new \DomainSystem\Plugins\domain_drop\Services\Assembly\Stations\FinancialPricingStation(null, 5.80, 100.0);
        $ctx = $pricingStation->process($ctx);

        // Custo BRL deve ser 178.54 (JAMAIS 178.54 * 5.80 = 1035.53!)
        $this->assertEqualsWithDelta(178.54, (float)$ctx->get('cost_price_brl'), 0.01);
        $this->assertEqualsWithDelta(30.78, (float)$ctx->get('cost_price_usd'), 0.05);
        $this->assertGreaterThan(178.54, (float)$ctx->get('sale_price_brl'));
    }

    public function testPromoDiscountReflectsInProductCardPresenterWithoutFakePrices(): void
    {
        $presenter = new \DomainSystem\Plugins\domain_drop\Services\Storefront\ProductCardPresenter();

        // 1. Produto com desconto promocional configurado (De R$ 100,00 -> Por R$ 88,00 = -12% OFF)
        $promoId = $this->catalogRepo->save(new DropshipProductDto(
            aliexpressId: '1005004444444',
            title: 'Leggings de Ioga Sem Costura',
            slug: 'leggings-ioga-sem-costura',
            costPriceUsd: 9.31,
            salePriceBrl: 88.00,
            mainImageUrl: 'https://img.test/legging.jpg',
            attributes: [
                'cost_price_brl'         => 54.00,
                'preco_original_brl'     => 100.00,
                'promo_discount_percent' => 12,
            ],
            status: 'published'
        ));

        $reloadedPromo = $this->catalogRepo->findById($promoId);
        $this->assertNotNull($reloadedPromo);
        $cardPromo = $presenter->present($reloadedPromo, 'https://rachidd.com');

        $this->assertEqualsWithDelta(88.00, (float)$cardPromo['price_brl'], 0.01);
        $this->assertEqualsWithDelta(100.00, (float)$cardPromo['was_price_brl'], 0.01);
        $this->assertSame(12, $cardPromo['discount_pct']);

        // 2. Produto sem desconto promocional: nunca inventa preço riscado
        $plainId = $this->catalogRepo->save(new DropshipProductDto(
            aliexpressId: '1005005555555',
            title: 'Produto Sem Promoção',
            slug: 'produto-sem-promocao',
            costPriceUsd: 10.00,
            salePriceBrl: 100.00,
            mainImageUrl: 'https://img.test/plain.jpg',
            attributes: ['cost_price_brl' => 58.00],
            status: 'published'
        ));

        $reloadedPlain = $this->catalogRepo->findById($plainId);
        $this->assertNotNull($reloadedPlain);
        $cardPlain = $presenter->present($reloadedPlain, 'https://rachidd.com');

        $this->assertEqualsWithDelta(100.00, (float)$cardPlain['price_brl'], 0.01);
        $this->assertArrayNotHasKey('was_price_brl', $cardPlain);
        $this->assertArrayNotHasKey('discount_pct', $cardPlain);
    }

    public function testDepartmentVisibilityFiltersMenusAndCatalogCategoriesByNiche(): void
    {
        $svc = new \DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontDepartmentVisibilityService();

        // 1. Sem restrição salva: todos os departamentos vêm ativos por padrão
        $allDefault = $svc->getVisibleDepartments([]);
        $this->assertGreaterThanOrEqual(9, count($allDefault));
        $this->assertFalse($svc->shouldFilterCatalogProducts([]));

        // 2. Modo nicho (somente Roupas + Roupa Íntima)
        $nicheConfig = [
            'enabled_departments'                   => ['fashion', 'lingerie'],
            'filter_catalog_by_enabled_departments' => true,
        ];
        $visible = $svc->getVisibleDepartments($nicheConfig);
        $codes = array_column($visible, 'code');
        $this->assertSame(['fashion', 'lingerie'], $codes);
        $this->assertTrue($svc->shouldFilterCatalogProducts($nicheConfig));

        $this->assertTrue($svc->isProductCategoryAllowed('Roupas, Bolsas & Calçados', $nicheConfig));
        $this->assertTrue($svc->isProductCategoryAllowed('Roupa Íntima & Pijamas', $nicheConfig));
        $this->assertFalse($svc->isProductCategoryAllowed('Ferramentas & Utilidades', $nicheConfig));
        $this->assertFalse($svc->isProductCategoryAllowed('Peças & Acessórios Automotivos', $nicheConfig));
    }
}
