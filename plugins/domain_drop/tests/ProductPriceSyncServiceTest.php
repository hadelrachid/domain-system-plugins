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
}
