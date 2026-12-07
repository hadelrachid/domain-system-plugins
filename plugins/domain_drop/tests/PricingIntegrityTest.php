<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\tests;

use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use DomainSystem\Plugins\domain_drop\Helpers\LocalePriceParser;
use DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipCatalogRepository;
use DomainSystem\Plugins\domain_drop\Services\AliExpressLinkScraperService;
use DomainSystem\Plugins\domain_drop\Services\Assembly\ProductAssemblyContext;
use DomainSystem\Plugins\domain_drop\Services\Assembly\Stations\CandidateNormalizationStation;
use DomainSystem\Plugins\domain_drop\Services\Assembly\Stations\CatalogPackagingStation;
use DomainSystem\Plugins\domain_drop\Services\Assembly\Stations\FinancialPricingStation;
use DomainSystem\Plugins\domain_drop\Services\Storefront\ProductCardPresenter;
use PDO;
use PHPUnit\Framework\TestCase;

final class PricingIntegrityTest extends TestCase
{
    public function testLocalePriceParserHandlesBrazilianAndUsThousandsWithoutTruncation(): void
    {
        $this->assertSame(2425.03, LocalePriceParser::parse('2.425,03'));
        $this->assertSame(2425.03, LocalePriceParser::parse('R$ 2.425,03'));
        $this->assertSame(2425.0, LocalePriceParser::parse('2.425'));
        $this->assertSame(2425.0, LocalePriceParser::parse('R$ 2.425'));
        $this->assertSame(2425.03, LocalePriceParser::parse('2,425.03'));
        $this->assertSame(2425.03, LocalePriceParser::parse('2425.03'));
        $this->assertSame(44.77, LocalePriceParser::parse('44.77'));
        $this->assertSame(30.5, LocalePriceParser::parse('30,5'));
        $this->assertSame(1200000.0, LocalePriceParser::parse('1.200.000'));

        // Regressão direta do bug: R$ 2.425,03 + 75% markup deve dar R$ 4.243,80 (jamais R$ 4,23)
        $with75 = round(LocalePriceParser::parse('2.425,03') * 1.75, 2);
        $this->assertSame(4243.80, $with75);
    }

    public function testScraperParsesBrazilianThousandsPriceWithoutCuttingAtComma(): void
    {
        $scraper = new AliExpressLinkScraperService();

        $htmlBr = '<meta property="og:image" content="https://ae01.alicdn.com/kf/test1.jpg"><title>Notebook Gamer Pro</title><script>{"actSkuCalPrice":"2.425,03"}</script>';
        $dtoBr = $scraper->parseRawHtml($htmlBr, 'https://pt.aliexpress.com/item/100500999888.html');
        $this->assertNotNull($dtoBr);
        $this->assertSame(2425.03, (float)($dtoBr->attributes['cost_price_brl'] ?? 0.0));
        $this->assertGreaterThan(400.0, $dtoBr->costPriceUsd);

        $htmlUs = '<meta property="og:image" content="https://ae01.alicdn.com/kf/test2.jpg"><title>Mouse Sem Fio</title><script>{"formatedAmount":"44.77"}</script>';
        $dtoUs = $scraper->parseRawHtml($htmlUs, 'https://www.aliexpress.com/item/100500999889.html');
        $this->assertNotNull($dtoUs);
        $this->assertSame(44.77, (float)($dtoUs->attributes['cost_price_brl'] ?? 0.0));
    }

    public function testAssemblyPipelineNeverStoresBrlPriceInsideCostPriceUsd(): void
    {
        $ctx = new ProductAssemblyContext([
            'product_id'        => '100500777666',
            'product_title'     => 'Projetor 4K Laser',
            'target_sale_price' => '2397.78',
            'currency'          => 'BRL',
            'product_main_image_url' => 'https://cdn.test/proj.jpg',
        ], ['exchange_rate' => 5.80, 'markup_percent' => 100.0]);

        (new CandidateNormalizationStation())->process($ctx);
        (new FinancialPricingStation(5.80, 100.0))->process($ctx);
        (new CatalogPackagingStation())->process($ctx);

        $packaged = $ctx->get('packaged_product');
        $this->assertIsArray($packaged);
        $this->assertSame(2397.78, (float)$packaged['cost_price_brl']);
        $this->assertSame(4795.56, (float)$packaged['sale_price_brl']);
        // cost_price_usd deve ser ~413.41 (2397.78 / 5.80), JAMAIS 2397.78!
        $this->assertEqualsWithDelta(413.41, (float)$packaged['cost_price_usd'], 0.05);
    }

    public function testRepositoryAlignsVariantPricesWithSalePriceBrlSoHomeMatchesProductPage(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $repo = new PdoDropshipCatalogRepository($pdo);

        $dto = new DropshipProductDto(
            aliexpressId: '100500555444',
            title: 'Monitor Ultrawide 34"',
            slug: 'monitor-ultrawide-34',
            costPriceUsd: 413.41,
            salePriceBrl: 5371.02,
            mainImageUrl: 'https://cdn.test/mon.jpg',
            attributes: [
                'variants' => [
                    ['sku_id' => 'SKU-PRETO', 'price_brl' => 31254.58, 'stock' => 10, 'options' => ['Cor' => 'Preto']],
                    ['sku_id' => 'SKU-BRANCO', 'price_brl' => 32000.00, 'stock' => 5, 'options' => ['Cor' => 'Branco']],
                ],
            ],
            status: 'published'
        );

        $id = $repo->save($dto);
        $loaded = $repo->findById($id);
        $this->assertNotNull($loaded);

        $homeCard = (new ProductCardPresenter())->present($loaded);
        $firstVariantPrice = (float)$loaded->attributes['variants'][0]['price_brl'];

        $this->assertSame(5371.02, $homeCard['price_brl']);
        $this->assertSame(5371.02, $firstVariantPrice, 'Preço na Home e na 1ª variação em Ver Detalhes devem coincidir.');
    }
}
