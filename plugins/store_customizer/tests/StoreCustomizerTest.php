<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\store_customizer\tests;

use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Plugins\store_customizer\Controllers\StoreCustomizerAdminController;
use DomainSystem\Plugins\store_customizer\DTO\StoreBrandConfigDto;
use DomainSystem\Plugins\store_customizer\Repositories\AtomicJsonStoreBrandRepository;
use DomainSystem\Plugins\store_customizer\Services\StoreBrandContextProvider;
use PHPUnit\Framework\TestCase;

final class StoreCustomizerTest extends TestCase
{
    private string $tempConfigFile;

    protected function setUp(): void
    {
        $this->tempConfigFile = sys_get_temp_dir() . '/store_customizer_test_' . bin2hex(random_bytes(5)) . '.json';
    }

    protected function tearDown(): void
    {
        if (is_file($this->tempConfigFile)) {
            @unlink($this->tempConfigFile);
        }
    }

    public function testDtoSanitizesHexColorsUrlsGtmAndHeaderLinks(): void
    {
        $dto = StoreBrandConfigDto::fromArray([
            'store_name'          => 'Boutique da Ana',
            'theme_mode'          => 'dark',
            'primary_color'       => 'javascript:alert(1)',
            'accent_color'        => '#E11D48',
            'logo_url'            => '/assets/img/ana-logo.svg',
            'gtm_id'              => 'GTM-ABC1234',
            'whatsapp_number'     => '+55 (11) 98765-4321',
            'social_instagram'    => 'https://instagram.com/boutiqueana',
            'social_facebook'     => 'javascript:alert(2)',
            'custom_header_links' => "Lançamentos | /loja?sort=newest\nContato | https://wa.me/5511987654321\nXSS | javascript:evil()",
        ]);

        $this->assertSame('Boutique da Ana', $dto->storeName);
        $this->assertSame('dark', $dto->themeMode);
        $this->assertSame('#111827', $dto->primaryColor); // fallback seguro
        $this->assertSame('#e11d48', $dto->accentColor);
        $this->assertSame('GTM-ABC1234', $dto->gtmId);
        $this->assertSame('5511987654321', $dto->whatsappNumber);
        $this->assertSame(['instagram' => 'https://instagram.com/boutiqueana'], $dto->socialLinks);
        $this->assertCount(2, $dto->customHeaderLinks);
        $this->assertSame('Lançamentos', $dto->customHeaderLinks[0]['label']);
        $this->assertSame('/loja?sort=newest', $dto->customHeaderLinks[0]['url']);
    }

    public function testAtomicJsonRepositoryPersistsAndReloadsBrandConfig(): void
    {
        $repo = new AtomicJsonStoreBrandRepository($this->tempConfigFile);

        // Arquivo ausente retorna defaults limpos
        $default = $repo->load();
        $this->assertSame('Minha Loja Oficial', $default->storeName);

        $custom = StoreBrandConfigDto::fromArray([
            'store_name'    => 'Moda Feminina Express',
            'primary_color' => '#2b1b3d',
            'accent_color'  => '#f43f5e',
            'hero_title'    => 'Coleção Outono/Inverno',
        ]);
        $repo->save($custom);

        $reloaded = $repo->load();
        $this->assertSame('Moda Feminina Express', $reloaded->storeName);
        $this->assertSame('#2b1b3d', $reloaded->primaryColor);
        $this->assertSame('#f43f5e', $reloaded->accentColor);
        $this->assertSame('Coleção Outono/Inverno', $reloaded->heroTitle);
    }

    public function testContextProviderResolvesAssetsAndWhatsappUrl(): void
    {
        $repo = new AtomicJsonStoreBrandRepository($this->tempConfigFile);
        $repo->save(StoreBrandConfigDto::fromArray([
            'store_name'      => 'Atelier Luiza',
            'logo_url'        => '/assets/img/luiza.svg',
            'whatsapp_number' => '5521999998888',
        ]));

        $provider = new StoreBrandContextProvider($repo);
        $payload = $provider->buildThemePayload('https://atelierluiza.com.br');

        $this->assertSame('https://atelierluiza.com.br/assets/img/luiza.svg', $payload['logo_url_resolved']);
        $this->assertSame('https://wa.me/5521999998888', $payload['whatsapp_url']);
    }

    public function testAdminControllerValidatesCsrfAndSavesConfig(): void
    {
        $repo = new AtomicJsonStoreBrandRepository($this->tempConfigFile);
        $flash = [];

        $session = $this->createMock(SessionManagerInterface::class);
        $session->method('getCsrfToken')->willReturn('valid_token_123');
        $session->method('set')->willReturnCallback(static function (string $k, mixed $v) use (&$flash): void {
            $flash[$k] = $v;
        });

        $controller = new StoreCustomizerAdminController($repo, $session);

        // 1. CSRF inválido não salva
        $badReq = new Request(request: ['csrf_token' => 'wrong', 'store_name' => 'Hack']);
        $controller->save($badReq);
        $this->assertArrayHasKey('flash_error', $flash);
        $this->assertSame('Minha Loja Oficial', $repo->load()->storeName);

        // 2. CSRF válido persiste
        $flash = [];
        $okReq = new Request(request: [
            'csrf_token' => 'valid_token_123',
            'store_name' => 'Loja da Irmã',
            'theme_mode' => 'light',
        ]);
        $controller->save($okReq);
        $this->assertArrayHasKey('flash_success', $flash);
        $this->assertSame('Loja da Irmã', $repo->load()->storeName);
    }

    public function testDropstoreThemeRendersZeroHardcodedBrandAndShowsConfiguredStore(): void
    {
        $candidates = [
            dirname(__DIR__, 2) . '/flextheme/themes/dropstore_theme',
            dirname(__DIR__, 4) . '/themes/dropstore_theme',
        ];
        $themeDir = null;
        foreach ($candidates as $dir) {
            if (is_file($dir . '/theme.json')) {
                $themeDir = $dir;
                break;
            }
        }
        if ($themeDir === null) {
            $this->markTestSkipped('Tema dropstore_theme (Pilar 3) não instalado neste ambiente isolado.');
        }

        $themeJsonPath = $themeDir . '/theme.json';
        $this->assertFileExists($themeJsonPath);

        $meta = json_decode((string)file_get_contents($themeJsonPath), true);
        $this->assertIsArray($meta);
        $this->assertSame('dropstore_theme', $meta['name']);

        $homeData = [
            'brand' => [
                'store_name'     => 'Boutique Primavera',
                'hero_title'     => 'Moda Leve para Todos os Dias',
                'hero_subtitle'  => 'Envio rápido para todo o Brasil',
                'hero_cta_label' => 'Explorar Coleção',
                'hero_cta_url'   => '/loja',
            ],
            'storefront' => [
                'cards' => [
                    [
                        'id'            => 10,
                        'title'         => 'Kit Meias Algodão',
                        'price_brl'     => 49.90,
                        'was_price_brl' => 59.90,
                        'discount_pct'  => 17,
                        'origin'        => 'BR',
                        'url'           => '/produto/kit-meias',
                        'image'         => 'https://img.test/meias.jpg',
                    ],
                ],
            ],
        ];
        $baseUrl = '';

        ob_start();
        include $themeDir . '/templates/home.php';
        $html = (string)ob_get_clean();

        $this->assertStringContainsString('Moda Leve para Todos os Dias', $html);
        $this->assertStringContainsString('Kit Meias Algodão', $html);
        $this->assertStringContainsString('-17%', $html);
        $this->assertStringNotContainsString('RachidD', $html);

        // Regressão P1: index.php e templates/sobre.php existem no tema
        $this->assertFileExists($themeDir . '/index.php');
        $this->assertFileExists($themeDir . '/templates/sobre.php');
    }
}
