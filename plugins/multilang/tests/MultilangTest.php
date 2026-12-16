<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\tests;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Plugins\multilang\Contracts\MultilangManagerInterface;
use DomainSystem\Plugins\multilang\Controllers\LocaleSwitchController;
use DomainSystem\Plugins\multilang\DTO\MultilangConfigDto;
use DomainSystem\Plugins\multilang\Repositories\PdoContentTranslationRepository;
use DomainSystem\Plugins\multilang\Services\CurrencyFormatterService;
use DomainSystem\Plugins\multilang\Services\FileDictionaryTranslator;
use DomainSystem\Plugins\multilang\Services\MultilangConfigStore;
use DomainSystem\Plugins\multilang\Services\MultilangManager;
use DomainSystem\Plugins\multilang\Services\VisitorLocaleDetector;
use PDO;
use PHPUnit\Framework\TestCase;

final class MultilangTest extends TestCase
{
    private string $tmpDir;
    private MultilangConfigStore $store;
    private CurrencyFormatterService $formatter;
    private FileDictionaryTranslator $translator;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/ds_multilang_test_' . uniqid();
        @mkdir($this->tmpDir, 0777, true);
        $this->store = new MultilangConfigStore($this->tmpDir . '/config.json');
        $this->formatter = new CurrencyFormatterService($this->store);
        $this->translator = new FileDictionaryTranslator(dirname(__DIR__) . '/lang');
    }

    protected function tearDown(): void
    {
        if (is_file($this->tmpDir . '/config.json')) {
            @unlink($this->tmpDir . '/config.json');
        }
        @rmdir($this->tmpDir);
    }

    public function testCurrencyFormatterHandlesBrlEurUsdAndGbpFormatsAndConversion(): void
    {
        $this->store->save(new MultilangConfigDto(
            exchangeRates: ['USD' => 1.0, 'BRL' => 5.0, 'EUR' => 0.90, 'GBP' => 0.80]
        ));

        $this->assertSame('R$ 12,00', $this->formatter->format(12.0, 'BRL'));
        $this->assertSame('R$ 1.250,90', $this->formatter->format(1250.9, 'BRL'));
        $this->assertSame('12,00 €', $this->formatter->format(12.0, 'EUR'));
        $this->assertSame('1.250,90 €', $this->formatter->format(1250.9, 'EUR'));
        $this->assertSame('$12.00', $this->formatter->format(12.0, 'USD'));
        $this->assertSame('$1,250.90', $this->formatter->format(1250.9, 'USD'));
        $this->assertSame('£12.00', $this->formatter->format(12.0, 'GBP'));

        // Conversão: $100 USD -> R$ 500,00 BRL / 90,00 € EUR
        $this->assertSame(500.0, $this->formatter->convert(100.0, 'USD', 'BRL'));
        $this->assertSame(90.0, $this->formatter->convert(100.0, 'USD', 'EUR'));
        $this->assertSame('90,00 €', $this->formatter->formatConverted(100.0, 'USD', 'EUR'));
        $this->assertSame('$20.00', $this->formatter->formatConverted(100.0, 'BRL', 'USD'));
    }

    public function testPresetsForSpainUsBrazilAndGlobalAutoDetect(): void
    {
        $detector = new VisitorLocaleDetector($this->store);

        // Preset Espanha (loja fixa em EUR / es-ES)
        $this->store->applyPreset('ES');
        $resolvedEs = $detector->detect(new Request(server: ['HTTP_ACCEPT_LANGUAGE' => 'pt-BR,pt;q=0.9']));
        $this->assertSame('es-ES', $resolvedEs->locale);
        $this->assertSame('EUR', $resolvedEs->currency);
        $this->assertSame('ES', $resolvedEs->countryCode);
        $this->assertSame('store_fixed', $resolvedEs->source);

        // Preset EUA (loja fixa em USD / en-US)
        $this->store->applyPreset('US');
        $resolvedUs = $detector->detect(new Request());
        $this->assertSame('en-US', $resolvedUs->locale);
        $this->assertSame('USD', $resolvedUs->currency);
        $this->assertSame('US', $resolvedUs->countryCode);

        // Preset Global (auto-detecção por CF-IPCountry e Accept-Language)
        $this->store->applyPreset('GLOBAL');
        $fromCf = $detector->detect(new Request(server: ['HTTP_CF_IPCOUNTRY' => 'ES']));
        $this->assertSame('es-ES', $fromCf->locale);
        $this->assertSame('EUR', $fromCf->currency);
        $this->assertSame('header_country', $fromCf->source);

        $fromLang = $detector->detect(new Request(server: ['HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9']));
        $this->assertSame('en-US', $fromLang->locale);
        $this->assertSame('USD', $fromLang->currency);
        $this->assertSame('accept_language', $fromLang->source);

        // Cookie manual tem prioridade máxima sobre tudo
        $fromCookie = $detector->detect(new Request(
            cookies: ['ds_locale' => 'es-ES', 'ds_currency' => 'EUR'],
            server: ['HTTP_CF_IPCOUNTRY' => 'US']
        ));
        $this->assertSame('es-ES', $fromCookie->locale);
        $this->assertSame('EUR', $fromCookie->currency);
        $this->assertSame('cookie', $fromCookie->source);
    }

    public function testTranslatorLoadsPtEsEnDictionariesSupportsPlaceholdersAndOcpRegistration(): void
    {
        $this->assertSame('Comprar Agora', $this->translator->translate('product.buy_now', 'pt-BR'));
        $this->assertSame('Comprar Ahora', $this->translator->translate('product.buy_now', 'es-ES'));
        $this->assertSame('Buy Now', $this->translator->translate('product.buy_now', 'en-US'));
        $this->assertSame('5 min de lectura', $this->translator->translate('blog.reading_time', 'es-ES', ['min' => 5]));

        $this->translator->registerEntries('es-ES', ['custom.badge' => 'Envío Rápido']);
        $this->assertSame('Envío Rápido', $this->translator->translate('custom.badge', 'es-ES'));
    }

    public function testContentTranslationRepositoryCrudOnSqlite(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $repo = new PdoContentTranslationRepository($pdo);

        $repo->save('product', '4341', 'es-ES', 'Pantalón de Montar Cintura Alta', 'Efecto moldeador', 'Descripción');
        $found = $repo->find('product', '4341', 'es-ES');
        $this->assertNotNull($found);
        $this->assertSame('Pantalón de Montar Cintura Alta', $found['title']);

        // Atualização idempotente (upsert)
        $repo->save('product', '4341', 'es-ES', 'Pantalón Montaria Premium', 'Ajuste perfecto', 'Nueva desc');
        $updated = $repo->find('product', '4341', 'es-ES');
        $this->assertNotNull($updated);
        $this->assertSame('Pantalón Montaria Premium', $updated['title']);
        $this->assertCount(1, $repo->listAll());

        $this->assertTrue($repo->delete($updated['id']));
        $this->assertNull($repo->find('product', '4341', 'es-ES'));
    }

    public function testLocaleSwitchControllerBlocksOpenRedirect(): void
    {
        $ctrl = new LocaleSwitchController($this->store);

        $r1 = $ctrl->switchLocale(new Request(query: ['locale' => 'es-ES', 'currency' => 'EUR', 'redirect' => 'https://evil.com/phish']));
        $this->assertSame(302, $r1->getStatusCode());
        $this->assertSame('/', $r1->getHeader('Location'));

        $r2 = $ctrl->switchLocale(new Request(query: ['locale' => 'es-ES', 'redirect' => '//evil.com']));
        $this->assertSame('/', $r2->getHeader('Location'));

        $r3 = $ctrl->switchLocale(new Request(query: ['locale' => 'es-ES', 'redirect' => '/loja']));
        $this->assertSame('/loja', $r3->getHeader('Location'));
    }

    public function testPluginOsRegisterAndOsBootExposeCoreI18nLinkThroughRealOsRuntime(): void
    {
        $container = new \DomainSystem\Core\Container\Container();
        $events = new \DomainSystem\Core\Events\EventDispatcher();
        $links = new \DomainSystem\Core\Plugin\LinkRegistry($container);

        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $connMock = $this->createMock(DatabaseConnectionInterface::class);
        $connMock->method('getPdo')->willReturn($pdo);
        $sessionMock = $this->createMock(SessionManagerInterface::class);
        $sessionMock->method('getCsrfToken')->willReturn('tok_ml');

        $container->singleton('core.db.service', static fn () => $connMock);
        $container->singleton('core.session.service', static fn () => $sessionMock);
        $coreConnector = new \DomainSystem\Core\Plugin\OsConnector('core');
        $coreConnector->provideLink('core.db', 'core.db.service');
        $coreConnector->provideLink('core.session', 'core.session.service');
        $links->registerConnector('core', $coreConnector);

        $connector = new \DomainSystem\Core\Plugin\OsConnector('multilang');
        $plugin = new \DomainSystem\Plugins\multilang\Plugin(dirname(__DIR__));
        $plugin->osRegister($connector);
        $links->registerConnector('multilang', $connector);

        $runtime = new \DomainSystem\Core\Plugin\OsRuntime(
            $container,
            $connector,
            $links,
            $events,
            'DomainSystem\\Plugins\\multilang\\'
        );
        $plugin->osBoot($runtime);

        $this->assertTrue($links->hasLink('core.i18n'));
        $manager = $links->resolve('core.i18n');
        $this->assertInstanceOf(MultilangManagerInterface::class, $manager);
        $this->assertInstanceOf(MultilangManager::class, $manager);

        $layout = $events->applyFilters('theme.layout.data', []);
        $this->assertArrayHasKey('i18n', $layout);
        $this->assertSame('/i18n/switch', $layout['i18n']['switch_url']);

        $adminCtrl = $runtime->make(\DomainSystem\Plugins\multilang\Controllers\MultilangAdminController::class);
        $adminResp = $adminCtrl->index(new Request());
        $this->assertInstanceOf(\DomainSystem\Core\Http\Responses\ViewResponse::class, $adminResp);
        $this->assertSame(200, $adminResp->getStatusCode());
        $this->assertStringContainsString('DomainMultiLang', $adminResp->getContent());
    }

    public function testCommerceCurrencyResolverHonorsOrderCurrencyAndPixPolicy(): void
    {
        if (!class_exists(\DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::class)) {
            $this->markTestSkipped('Plugin commerce não está instalado neste ambiente isolado.');
        }

        $this->assertSame('EUR', \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCurrency(null, ['currency' => 'EUR']));
        $this->assertSame('USD', \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCurrency(null, ['currency' => 'usd']));
        $this->assertSame('BRL', \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCurrency(null, []));
        $this->assertTrue(\DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::isPixAllowed('BRL'));
        $this->assertFalse(\DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::isPixAllowed('EUR'));
        $this->assertFalse(\DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::isPixAllowed('USD'));
    }

    public function testAliExpressRegionParamsAndOptionalLinkDependencyInjection(): void
    {
        $manager = new MultilangManager($this->store, $this->formatter, $this->translator);

        $this->store->applyPreset('ES');
        $esParams = $manager->getAliExpressRegionParams();
        $this->assertSame('ES', $esParams['ship_to_country']);
        $this->assertSame('EUR', $esParams['target_currency']);
        $this->assertSame('ES', $esParams['target_language']);
        $this->assertContains('ES', $esParams['preferred_ship_from']);

        $this->store->applyPreset('GB');
        $gbParams = $manager->getAliExpressRegionParams();
        $this->assertSame('GB', $gbParams['ship_to_country']);
        $this->assertSame('GBP', $gbParams['target_currency']);
        $this->assertSame('EN', $gbParams['target_language']);

        if (class_exists(\DomainSystem\Plugins\domain_drop\Services\AliExpressApiClient::class)) {
            $ae = new \DomainSystem\Plugins\domain_drop\Services\AliExpressApiClient(
                appKey: 'k',
                appSecret: 's',
                defaultShipToCountry: $esParams['ship_to_country'],
                defaultTargetCurrency: $esParams['target_currency'],
                defaultTargetLanguage: strtolower($esParams['target_language']),
                defaultLocale: 'es_ES'
            );
            $ctx = $ae->getRegionContext();
            $this->assertSame('ES', $ctx['ship_to_country']);
            $this->assertSame('EUR', $ctx['target_currency']);
            $this->assertSame('es_ES', $ctx['local']);
        }

        // Testa optionalLink('core.i18n') degradando graciosamente para null sem multilang registrado
        $container = new \DomainSystem\Core\Container\Container();
        $events = new \DomainSystem\Core\Events\EventDispatcher();
        $links = new \DomainSystem\Core\Plugin\LinkRegistry($container);
        $conn = new \DomainSystem\Core\Plugin\OsConnector('consumer');
        if (method_exists($conn, 'optionalLink')) {
            $conn->optionalLink('core.i18n');
            $rt = new \DomainSystem\Core\Plugin\OsRuntime($container, $conn, $links, $events, 'DomainSystem\\Plugins\\consumer\\');
            $this->assertNull($rt->getLink('core.i18n'));
        }

        // Testa prioridade de Accept-Language: brasileiro com en-US secundário deve receber pt-BR/BRL
        $this->store->applyPreset('GLOBAL');
        $det = new VisitorLocaleDetector($this->store);
        $brVisitor = $det->detect(new Request(server: ['HTTP_ACCEPT_LANGUAGE' => 'pt-BR,pt;q=0.9,en-US;q=0.8,en;q=0.7']));
        $this->assertSame('pt-BR', $brVisitor->locale);
        $this->assertSame('BRL', $brVisitor->currency);
    }

    public function testLiveExchangeRateProviderCachesAndFallsBackSafely(): void
    {
        $cacheFile = sys_get_temp_dir() . '/ml_live_rates_' . bin2hex(random_bytes(4)) . '.json';
        $calls = 0;
        $provider = new \DomainSystem\Plugins\multilang\Services\LiveExchangeRateProvider(
            $cacheFile,
            static function () use (&$calls): string {
                $calls++;
                return (string)json_encode(['rates' => ['USD' => 1.0, 'BRL' => 5.50, 'EUR' => 0.90, 'GBP' => 0.78]]);
            }
        );

        $fallback = ['USD' => 1.0, 'BRL' => 6.0, 'EUR' => 0.92, 'GBP' => 0.79];
        $first = $provider->getRates($fallback);
        $this->assertSame(5.5, $first['BRL']);
        $this->assertSame(0.9, $first['EUR']);
        $this->assertSame(1, $calls);

        // Segunda chamada usa cache em disco (0 novas chamadas externas)
        $second = $provider->getRates($fallback);
        $this->assertSame(5.5, $second['BRL']);
        $this->assertSame(1, $calls);

        @unlink($cacheFile);

        // Quando a API falha, cai silenciosamente para o fallback sem quebrar
        $failing = new \DomainSystem\Plugins\multilang\Services\LiveExchangeRateProvider(
            $cacheFile,
            static fn (): ?string => null
        );
        $this->assertSame($fallback, $failing->getRates($fallback));
    }
}
