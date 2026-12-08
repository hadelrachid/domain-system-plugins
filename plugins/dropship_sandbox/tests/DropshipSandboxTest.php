<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\dropship_sandbox\tests;

use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Plugins\domain_drop\Repositories\PdoShipmentRepository;
use DomainSystem\Plugins\domain_drop\Services\AbstractTrackingContainer;
use DomainSystem\Plugins\domain_drop\Services\DropshipTrackingService;
use DomainSystem\Plugins\domain_drop\Services\Tracking\AliExpressTrackingProvider;
use DomainSystem\Plugins\dropship_sandbox\Controllers\SandboxAdminController;
use DomainSystem\Plugins\dropship_sandbox\Services\SandboxAliExpressApiClient;
use DomainSystem\Plugins\dropship_sandbox\Services\SandboxGateStorage;
use PDO;
use PHPUnit\Framework\TestCase;

final class DropshipSandboxTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/ds_sandbox_test_' . uniqid('', true);
        mkdir($this->tempDir . '/storage', 0775, true);
    }

    protected function tearDown(): void
    {
        @unlink($this->tempDir . '/storage/dropship_sandbox.json');
        @rmdir($this->tempDir . '/storage');
        @rmdir($this->tempDir);
    }

    public function testBreakerToggleRedGreenToastsAndFullSimulatedTrackingProgression(): void
    {
        $storage = new SandboxGateStorage($this->tempDir);
        $sandboxClient = new SandboxAliExpressApiClient($storage);

        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $shipmentRepo = new PdoShipmentRepository($pdo, true);

        $dispatched = [];
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(
            static function (string $event, mixed $payload) use (&$dispatched): void {
                $dispatched[] = ['event' => $event, 'payload' => $payload];
            }
        );

        $tracking = new DropshipTrackingService(
            $shipmentRepo,
            [new AliExpressTrackingProvider($sandboxClient)],
            $dispatcher
        );

        $session = $this->createMock(SessionManagerInterface::class);
        $session->method('getCsrfToken')->willReturn('csrf_sb_ok');

        $controller = new SandboxAdminController($session, $storage, $tracking, $shipmentRepo);

        // 1. Disjuntor inicialmente OFF -> tentar simular retorna 409
        $blocked = $controller->advanceShipment(new Request([], [
            'csrf_token' => 'csrf_sb_ok',
            'order_ref'  => 'ORD_SB_1',
            'action'     => 'attach_code',
        ]));
        $this->assertSame(409, $blocked->getStatusCode());

        // 2. Ligar Disjuntor (ON) -> Toast Vermelho (AliExpress OFFLINE)
        $onRes = $controller->toggleBreaker(new Request([], [
            'csrf_token' => 'csrf_sb_ok',
            'breaker_on' => '1',
        ]));
        $this->assertSame(200, $onRes->getStatusCode());
        $onData = json_decode((string)$onRes->getContent(), true);
        $this->assertTrue($onData['breaker_on']);
        $this->assertSame('danger', $onData['toast_type']);
        $this->assertStringContainsString('OFFLINE', $onData['toast_message']);

        // 3. Cliente genérico aceita pedido de teste
        $created = $sandboxClient->createDropshipOrder(['city' => 'São Paulo'], [['product_id' => 123]]);
        $this->assertTrue($created['is_success']);
        $this->assertNotEmpty($created['order_list'][0]);

        // 4. Enfileira pedido na esteira, gera código de rastreio e avança 4 etapas até delivered (100%)
        $tracking->enqueueShipment([
            'order_ref'      => 'ORD_SB_1',
            'customer_email' => 'cliente@teste.com',
            'product_title'  => 'Produto Teste R$ 1,00',
        ]);

        $attachRes = $controller->advanceShipment(new Request([], [
            'csrf_token' => 'csrf_sb_ok',
            'order_ref'  => 'ORD_SB_1',
            'action'     => 'attach_code',
        ]));
        $this->assertSame(200, $attachRes->getStatusCode());

        for ($i = 1; $i <= 4; $i++) {
            $stepRes = $controller->advanceShipment(new Request([], [
                'csrf_token' => 'csrf_sb_ok',
                'order_ref'  => 'ORD_SB_1',
                'action'     => 'advance',
            ]));
            $this->assertSame(200, $stepRes->getStatusCode());
        }

        $finalShipment = $shipmentRepo->findByOrderRef('ORD_SB_1');
        $this->assertSame(AbstractTrackingContainer::STATUS_DELIVERED, $finalShipment['status']);
        $this->assertCount(5, $finalShipment['events']);

        // 5. Desligar Disjuntor (OFF) -> Toast Verde (AliExpress ONLINE)
        $offRes = $controller->toggleBreaker(new Request([], [
            'csrf_token' => 'csrf_sb_ok',
            'breaker_on' => '0',
        ]));
        $offData = json_decode((string)$offRes->getContent(), true);
        $this->assertFalse($offData['breaker_on']);
        $this->assertSame('success', $offData['toast_type']);
        $this->assertStringContainsString('ONLINE', $offData['toast_message']);
    }

    public function testCreateAndDeleteSandboxProductProtectsRealCatalogItems(): void
    {
        $storage = new SandboxGateStorage($this->tempDir);
        $session = $this->createMock(SessionManagerInterface::class);
        $session->method('getCsrfToken')->willReturn('csrf_prod_1');

        $savedDto = null;
        $catalogRepo = $this->createMock(\DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface::class);
        $catalogRepo->method('save')->willReturnCallback(static function ($dto) use (&$savedDto): int {
            $savedDto = $dto;
            return 777;
        });
        $catalogRepo->method('findById')->willReturnCallback(static function (int $id) use (&$savedDto) {
            if ($id === 777) {
                return $savedDto;
            }
            return new \DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto(
                aliexpressId: '1005009999999',
                title: 'Produto Real',
                slug: 'produto-real',
                costPriceUsd: 10.0,
                salePriceBrl: 99.90,
                mainImageUrl: 'https://img.test/real.jpg',
                id: 888
            );
        });
        $catalogRepo->expects($this->once())->method('delete')->with(777)->willReturn(true);

        $controller = new SandboxAdminController($session, $storage, null, null, $catalogRepo);

        $createRes = $controller->createTestProduct(new Request([], [
            'csrf_token'  => 'csrf_prod_1',
            'title'       => 'Teste R$ 1,00',
            'price_brl'   => '1,00',
            'seller_name' => 'Loja Teste',
        ]));
        $this->assertSame(200, $createRes->getStatusCode());
        $createData = json_decode((string)$createRes->getContent(), true);
        $this->assertTrue($createData['success']);
        $this->assertSame(777, $createData['product_id']);
        $this->assertStringStartsWith('SANDBOX_', $savedDto->aliexpressId);
        $this->assertSame(1.0, $savedDto->salePriceBrl);

        // Proteção: não permite excluir produto real (id 888)
        $forbidRes = $controller->deleteTestProduct(new Request([], [
            'csrf_token' => 'csrf_prod_1',
            'product_id' => 888,
        ]));
        $this->assertSame(403, $forbidRes->getStatusCode());

        // Permite excluir produto SANDBOX_* (id 777)
        $delRes = $controller->deleteTestProduct(new Request([], [
            'csrf_token' => 'csrf_prod_1',
            'product_id' => 777,
        ]));
        $this->assertSame(200, $delRes->getStatusCode());
    }

    public function testSandboxFullVsLivePaymentModesAndPublicCatalogExclusion(): void
    {
        $storage = new SandboxGateStorage($this->tempDir);
        // Padrão seguro: SANDBOX_FULL (zero cobrança real)
        $this->assertSame(SandboxGateStorage::MODE_SANDBOX_FULL, $storage->getSandboxMode());

        // Alterna explicitamente para LIVE_PAYMENT_TEST e volta para SANDBOX_FULL via gravação atômica
        $s1 = $storage->setBreakerOn(true, SandboxGateStorage::MODE_LIVE_PAYMENT_TEST);
        $this->assertTrue($s1['breaker_on']);
        $this->assertSame(SandboxGateStorage::MODE_LIVE_PAYMENT_TEST, $s1['sandbox_mode']);

        $s2 = $storage->setSandboxMode(SandboxGateStorage::MODE_SANDBOX_FULL);
        $this->assertSame(SandboxGateStorage::MODE_SANDBOX_FULL, $s2['sandbox_mode']);

        // SandboxPaymentGateway aprova sem cobrança real
        $simGw = new \DomainSystem\Plugins\dropship_sandbox\Services\SandboxPaymentGateway();
        $payRes = $simGw->processPayment(['order_ref' => 'ORD_SIM_999', 'total' => 250.00], ['method' => 'pix']);
        $this->assertTrue($payRes->success);
        $this->assertSame('approved', $payRes->status);
        $this->assertStringStartsWith('SANDBOX_SIM_', (string)$payRes->transactionId);

        // Produtos SANDBOX_* NÃO aparecem em listagens públicas (`status => published`), mas aparecem com `include_sandbox => true`
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        \DomainSystem\Plugins\domain_drop\Repositories\DomainDropSchemaEnsurer::resetCache();
        $catalogRepo = new \DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipCatalogRepository($pdo);
        $catalogRepo->save(new \DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto(
            aliexpressId: '1005001111111',
            title: 'Produto Real Vitrine',
            slug: 'produto-real-vitrine',
            costPriceUsd: 10.0,
            salePriceBrl: 99.90,
            mainImageUrl: 'https://img.test/real.jpg',
            status: 'published'
        ));
        $catalogRepo->save(new \DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto(
            aliexpressId: 'SANDBOX_20261207_TEST',
            title: 'Item Homologação Sandbox',
            slug: 'item-homologacao-sandbox',
            costPriceUsd: 0.18,
            salePriceBrl: 1.00,
            mainImageUrl: 'https://img.test/sb.jpg',
            rating: 0.0,
            ordersCount: 0,
            status: 'published'
        ));

        $publicItems = $catalogRepo->list(['status' => 'published'], 50, 0);
        $this->assertCount(1, $publicItems);
        $this->assertSame('1005001111111', $publicItems[0]->aliexpressId);
        $this->assertSame(1, $catalogRepo->count(['status' => 'published']));

        $allWithSandbox = $catalogRepo->list(['status' => 'published', 'include_sandbox' => true], 50, 0);
        $this->assertCount(2, $allWithSandbox);
    }
}
