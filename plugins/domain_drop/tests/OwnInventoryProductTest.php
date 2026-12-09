<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\tests;

use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipOrderRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductFulfillmentPolicyInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use DomainSystem\Plugins\domain_drop\DTO\OwnProductInputDto;
use DomainSystem\Plugins\domain_drop\Repositories\DomainDropSchemaEnsurer;
use DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipCatalogRepository;
use DomainSystem\Plugins\domain_drop\Services\AliExpressOrderDispatchService;
use DomainSystem\Plugins\domain_drop\Services\LiveStockGuardService;
use DomainSystem\Plugins\domain_drop\Services\OwnInventoryProductService;
use DomainSystem\Plugins\domain_drop\Services\ProductFulfillmentPolicy;
use DomainSystem\Plugins\domain_drop\Services\ProductPriceSyncService;
use PDO;
use PHPUnit\Framework\TestCase;

final class OwnInventoryProductTest extends TestCase
{
    private PDO $pdo;
    private PdoDropshipCatalogRepository $catalogRepo;
    private ProductFulfillmentPolicy $policy;
    private OwnInventoryProductService $ownService;

    protected function setUp(): void
    {
        DomainDropSchemaEnsurer::resetCache();
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->catalogRepo = new PdoDropshipCatalogRepository($this->pdo);
        $this->policy = new ProductFulfillmentPolicy();
        $this->ownService = new OwnInventoryProductService($this->catalogRepo, $this->policy);
    }

    public function testFulfillmentPolicyClassifiesDropshipOwnAndSandboxCorrectly(): void
    {
        $own = new DropshipProductDto('OWN_MEIAS01', 'Kit Meias Algodão', 'kit-meias', 3.0, 49.90, '');
        $sandbox = new DropshipProductDto('SANDBOX_01', 'Teste Sandbox', 'teste-sandbox', 1.0, 10.0, '');
        $drop = new DropshipProductDto('1005009998887', 'Fone Bluetooth', 'fone-bt', 12.0, 129.90, '');

        $this->assertSame(ProductFulfillmentPolicyInterface::ORIGIN_OWN_INVENTORY, $this->policy->classify($own));
        $this->assertTrue($this->policy->isOwnInventory($own));
        $this->assertFalse($this->policy->allowsAliExpressPriceSync($own));
        $this->assertFalse($this->policy->allowsAliExpressDispatch($own));

        $this->assertSame(ProductFulfillmentPolicyInterface::ORIGIN_SANDBOX, $this->policy->classify($sandbox));
        $this->assertFalse($this->policy->allowsAliExpressPriceSync($sandbox));
        $this->assertFalse($this->policy->allowsAliExpressDispatch($sandbox));

        $this->assertSame(ProductFulfillmentPolicyInterface::ORIGIN_DROPSHIP, $this->policy->classify($drop));
        $this->assertTrue($this->policy->allowsAliExpressPriceSync($drop));
        $this->assertTrue($this->policy->allowsAliExpressDispatch($drop));
    }

    public function testCreateOwnProductAndDecrementStockAutoPausesAtZero(): void
    {
        $input = OwnProductInputDto::fromArray([
            'title'                => 'Kit 6 Pares de Meias Algodão Cano Alto',
            'category'             => 'Moda, Roupas & Vestuário',
            'cost_price_brl'       => '18,90',
            'sale_price_brl'       => '49,90',
            'compare_at_price_brl' => '59,90',
            'stock_quantity'       => 5,
            'main_image_url'       => 'https://rachidd.com/uploads/meias.jpg',
            'free_shipping'        => '1',
            'status'               => 'published',
        ]);

        $created = $this->ownService->createOwnProduct($input);

        $this->assertNotNull($created->id);
        $this->assertStringStartsWith('OWN_', $created->aliexpressId);
        $this->assertSame('BR', $created->attributes['ship_from']);
        $this->assertSame(5, $created->attributes['stock_quantity']);
        $this->assertSame(49.90, $created->salePriceBrl);
        $this->assertSame(59.90, $created->attributes['compare_at_price_brl']);
        $this->assertSame('published', $created->status);

        // 1ª venda: 2 unidades (5 -> 3, continua published)
        $res1 = $this->ownService->decrementStockOnPayment((int)$created->id, 2);
        $this->assertTrue($res1->adjusted);
        $this->assertSame(5, $res1->previousStock);
        $this->assertSame(3, $res1->newStock);
        $this->assertFalse($res1->autoPaused);

        // 2ª venda: 3 unidades (3 -> 0, auto-pausa para draft)
        $res2 = $this->ownService->decrementStockOnPayment((int)$created->id, 3);
        $this->assertTrue($res2->adjusted);
        $this->assertSame(3, $res2->previousStock);
        $this->assertSame(0, $res2->newStock);
        $this->assertTrue($res2->autoPaused);

        $reloaded = $this->catalogRepo->findById((int)$created->id);
        $this->assertNotNull($reloaded);
        $this->assertSame('draft', $reloaded->status);
        $this->assertSame(0, $reloaded->attributes['stock_quantity']);
        $this->assertSame('own_stock_depleted', $reloaded->attributes['auto_paused_reason']);
    }

    public function testPriceSyncSkipsOwnInventoryWithoutCallingAliExpressApi(): void
    {
        $own = $this->ownService->createOwnProduct(OwnProductInputDto::fromArray([
            'title'          => 'Meia Esportiva Cano Curto',
            'sale_price_brl' => 29.90,
            'stock_quantity' => 15,
            'status'         => 'published',
        ]));

        $apiClient = $this->createMock(AliExpressApiClientInterface::class);
        $apiClient->expects($this->never())->method('getProductDetails');

        $syncService = new ProductPriceSyncService($this->catalogRepo, $apiClient, null, $this->policy);
        $queue = $syncService->getPublishedQueue(50);
        $this->assertSame([], $queue);

        $syncRes = $syncService->syncSingleProduct((int)$own->id);
        $this->assertTrue($syncRes['success']);
        $this->assertSame('skipped', $syncRes['action']);
        $this->assertStringContainsString('OWN_*', $syncRes['message']);
    }

    public function testAliExpressDispatchBlocksOwnInventoryOrders(): void
    {
        $apiClient = $this->createMock(AliExpressApiClientInterface::class);
        $apiClient->expects($this->never())->method('execute');

        $orderRepo = $this->createMock(DropshipOrderRepositoryInterface::class);
        $orderRepo->method('findByOrderRef')->with('ORD_OWN_123')->willReturn([
            'order_ref'             => 'ORD_OWN_123',
            'status'                => 'paid',
            'aliexpress_order_id'   => '',
            'aliexpress_product_id' => 'OWN_MEIAS999',
        ]);

        $dispatch = new AliExpressOrderDispatchService($apiClient, $orderRepo, $this->catalogRepo, null, $this->policy);
        $result = $dispatch->dispatchOrder('ORD_OWN_123');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Estoque Próprio', $result['message']);
    }

    public function testLiveStockGuardChecksLocalStockForOwnInventoryWithoutAliExpressCall(): void
    {
        $own = $this->ownService->createOwnProduct(OwnProductInputDto::fromArray([
            'title'          => 'Meia Social Preta',
            'sale_price_brl' => 24.90,
            'stock_quantity' => 2,
            'status'         => 'published',
        ]));

        $apiClient = $this->createMock(AliExpressApiClientInterface::class);
        $apiClient->expects($this->never())->method('getProductDetails');

        $guard = new LiveStockGuardService($this->catalogRepo, $apiClient, 180, null, $this->policy);

        $ok = $guard->checkAvailability((int)$own->id, null, 2);
        $this->assertTrue($ok['available']);
        $this->assertSame(2, $ok['available_stock']);

        $over = $guard->checkAvailability((int)$own->id, null, 5);
        $this->assertFalse($over['available']);
        $this->assertSame(2, $over['available_stock']);
    }
}
