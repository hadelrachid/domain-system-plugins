<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\tests;

use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Repositories\PdoShipmentRepository;
use DomainSystem\Plugins\domain_drop\Services\AbstractTrackingContainer;
use DomainSystem\Plugins\domain_drop\Services\DropshipTrackingService;
use DomainSystem\Plugins\domain_drop\Services\Tracking\AliExpressTrackingProvider;
use PDO;
use PHPUnit\Framework\TestCase;

final class TrackingContainerTest extends TestCase
{
    public function testTrackingConveyorListEnqueuesSplitsAttachesCodesAndSyncsViaInjectedProvider(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $repo = new PdoShipmentRepository($pdo, true);

        $apiClient = $this->createMock(AliExpressApiClientInterface::class);
        $apiClient->method('queryTrackingInfo')->willReturnCallback(
            static function (string $logisticsNo, string $origin, string $outRef): array {
                if ($logisticsNo === 'NM111222333BR') {
                    return [
                        'official_website' => 'https://global.cainiao.com/detail.htm?mailNoList=NM111222333BR',
                        'details'          => [
                            ['event_desc' => 'Objeto entregue ao destinatário', 'event_date' => '2026-12-07 12:00:00'],
                            ['event_desc' => 'Objeto em trânsito para unidade de distribuição', 'event_date' => '2026-12-06 08:30:00'],
                        ],
                    ];
                }
                return [
                    'official_website' => 'https://global.cainiao.com/detail.htm?mailNoList=NM444555666BR',
                    'details'          => [
                        ['event_desc' => 'Desembaraço concluído na alfândega', 'event_date' => '2026-12-07 09:15:00'],
                    ],
                ];
            }
        );

        $dispatched = [];
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(
            static function (string $event, mixed $payload) use (&$dispatched): void {
                $dispatched[] = ['event' => $event, 'payload' => $payload];
            }
        );

        $provider = new AliExpressTrackingProvider($apiClient);
        $container = new DropshipTrackingService($repo, [$provider], $dispatcher);
        $this->assertInstanceOf(AbstractTrackingContainer::class, $container);

        // 1. Dois itens comprados (vendedores diferentes) entram na esteira de rastreios
        $s1 = $container->enqueueShipment([
            'order_ref'      => 'ORD_TRK_2026-L1',
            'customer_email' => 'comprador@teste.com',
            'seller_name'    => 'Vendedor Alpha',
            'product_title'  => 'Secador Brushless',
        ]);
        $s2 = $container->enqueueShipment([
            'order_ref'      => 'ORD_TRK_2026-L2',
            'customer_email' => 'comprador@teste.com',
            'seller_name'    => 'Vendedor Beta',
            'product_title'  => 'Escova 5 em 1',
        ]);

        $this->assertSame(AbstractTrackingContainer::STATUS_AWAITING_CODE, $s1['status']);
        $this->assertSame(AbstractTrackingContainer::STATUS_AWAITING_CODE, $s2['status']);

        // 2. Retorno da API do AliExpress vincula códigos de rastreio por vendedor
        $container->attachTrackingCode('ORD_TRK_2026-L1', 'NM111222333BR', 'CAINIAO_STANDARD', 'AE_8001');
        $container->attachTrackingCode('ORD_TRK_2026-L2', 'NM444555666BR', 'CAINIAO_STANDARD', 'AE_8002');

        // 3. Sincronização em lote da esteira de rastreios ativos via provedor injetado (DIP)
        $summary = $container->syncPendingShipments(20);
        $this->assertSame(2, $summary['checked']);
        $this->assertSame(2, $summary['updated']);
        $this->assertSame(0, $summary['errors']);

        // 4. Consulta a lista consolidada de rastreios do pedido pai (2 vendedores)
        $list = $container->getTrackingListForOrder('ORD_TRK_2026');
        $this->assertCount(2, $list);
        $this->assertSame(AbstractTrackingContainer::STATUS_DELIVERED, $list[0]['status']);
        $this->assertCount(2, $list[0]['events']);
        $this->assertSame(AbstractTrackingContainer::STATUS_CUSTOMS, $list[1]['status']);
        $this->assertCount(1, $list[1]['events']);

        // 5. Lista do cliente para Minha Conta / Meus Pedidos
        $customerList = $container->getTrackingListForCustomer('comprador@teste.com');
        $this->assertCount(2, $customerList);

        // 6. Hook domain_drop.tracking.updated disparado nas mudanças de estado
        $trackingEvents = array_values(array_filter(
            $dispatched,
            static fn (array $d): bool => $d['event'] === 'domain_drop.tracking.updated'
        ));
        $this->assertNotEmpty($trackingEvents);
    }
}
