<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\tests;

use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductMiningServiceInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use DomainSystem\Plugins\domain_drop\Services\Storefront\ProductCardPresenter;
use DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontHomeProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class StorefrontHomeProviderTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(StorefrontHomeProvider::class) || !interface_exists(DropshipCatalogRepositoryInterface::class)) {
            $this->markTestSkipped('Plugin domain_drop não está disponível no ambiente isolado.');
        }
    }

    public function testBuildPrioritizesActiveFlashDealsAndDecouplesFromMiningCycle(): void
    {
        $now = time();
        $flashDto = new DropshipProductDto(
            aliexpressId: '100500901',
            title: 'Relógio Relâmpago 24h',
            slug: 'relogio-relampago-24h',
            costPriceUsd: 15.0,
            salePriceBrl: 199.90,
            mainImageUrl: 'https://cdn.example.test/watch.jpg',
            rating: 4.9,
            ordersCount: 120,
            attributes: [
                'ship_from'             => 'BR',
                'frete_gratis'          => true,
                'flash_deal_active'     => true,
                'flash_deal_expires_at' => date('Y-m-d H:i:s', $now + 7200),
            ],
            id: 8
        );
        $normalDto = new DropshipProductDto(
            aliexpressId: '100500902',
            title: 'Produto Comum',
            slug: 'produto-comum',
            costPriceUsd: 10.0,
            salePriceBrl: 99.90,
            mainImageUrl: 'https://cdn.example.test/normal.jpg',
            attributes: ['ship_from' => 'CN'],
            id: 9
        );

        $catalog = $this->createMock(DropshipCatalogRepositoryInterface::class);
        $catalog->expects($this->once())
            ->method('list')
            ->willReturn([$normalDto, $flashDto]);

        $mining = $this->createMock(ProductMiningServiceInterface::class);
        $mining->expects($this->never())->method('getDailyCycleInfo');

        $provider = new StorefrontHomeProvider($catalog, $mining, new ProductCardPresenter());
        $result = $provider->build(12, 'https://loja.test');

        $this->assertSame('ok', $result['state']);
        $this->assertTrue($result['flash_deals_active']);
        $this->assertCount(1, $result['flash_cards']);
        $this->assertCount(1, $result['catalog_cards']);
        $this->assertSame('Relógio Relâmpago 24h', $result['flash_cards'][0]['title']);
        $this->assertSame('Produto Comum', $result['catalog_cards'][0]['title']);
        $this->assertTrue($result['flash_cards'][0]['flash_deal_active']);
        $this->assertGreaterThan(7000, $result['cycle']['seconds_remaining']);
        $this->assertSame('flash_deals', $result['cycle']['source']);
    }

    public function testBuildReturnsOkWithFallbackCardsWhenNoFlashDealsActive(): void
    {
        $dto = new DropshipProductDto(
            aliexpressId: '100500900',
            title: 'Carregador GaN 65W',
            slug: 'carregador-gan-65w',
            costPriceUsd: 10.0,
            salePriceBrl: 129.90,
            mainImageUrl: 'https://cdn.example.test/gan.jpg',
            rating: 4.9,
            ordersCount: 80,
            attributes: ['ship_from' => 'BR', 'frete_gratis' => true],
            id: 7
        );

        $catalog = $this->createMock(DropshipCatalogRepositoryInterface::class);
        $catalog->expects($this->once())
            ->method('list')
            ->willReturn([$dto]);

        $mining = $this->createMock(ProductMiningServiceInterface::class);
        $mining->expects($this->never())->method('getDailyCycleInfo');

        $provider = new StorefrontHomeProvider($catalog, $mining, new ProductCardPresenter());
        $result = $provider->build(12, 'https://loja.test');

        $this->assertSame('ok', $result['state']);
        $this->assertFalse($result['flash_deals_active']);
        $this->assertCount(1, $result['cards']);
        $this->assertSame('Carregador GaN 65W', $result['cards'][0]['title']);
        $this->assertSame('BR', $result['cards'][0]['origin']);
        $this->assertSame(0, $result['cycle']['seconds_remaining']);
    }

    public function testBuildReturnsEmptyWhenCatalogHasNoProducts(): void
    {
        $catalog = $this->createMock(DropshipCatalogRepositoryInterface::class);
        $catalog->method('list')->willReturn([]);

        $mining = $this->createMock(ProductMiningServiceInterface::class);
        $mining->method('getDailyCycleInfo')->willReturn([]);

        $provider = new StorefrontHomeProvider($catalog, $mining, new ProductCardPresenter());
        $result = $provider->build(12);

        $this->assertSame('empty', $result['state']);
        $this->assertSame([], $result['cards']);
    }

    public function testBuildReturnsErrorStateAndLogsWhenCatalogThrows(): void
    {
        $catalog = $this->createMock(DropshipCatalogRepositoryInterface::class);
        $catalog->method('list')->willThrowException(new RuntimeException('DB connection lost'));

        $mining = $this->createMock(ProductMiningServiceInterface::class);
        $mining->expects($this->never())->method('getDailyCycleInfo');

        $loggedEvents = [];
        $provider = new StorefrontHomeProvider(
            $catalog,
            $mining,
            new ProductCardPresenter(),
            static function (string $event) use (&$loggedEvents): void {
                $loggedEvents[] = $event;
            }
        );

        $result = $provider->build(12);

        $this->assertSame('error', $result['state']);
        $this->assertSame([], $result['cards']);
        $this->assertSame(['catalog_load_failed'], $loggedEvents);
    }
}
