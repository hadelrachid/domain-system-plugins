<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\tests;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Plugins\domain_blog\Blocks\BlockRendererRegistry;
use DomainSystem\Plugins\domain_blog\Contracts\BlogProductCatalogProviderInterface;
use DomainSystem\Plugins\domain_blog\Contracts\ContentBlockRendererInterface;
use DomainSystem\Plugins\domain_blog\Controllers\BlogAdminController;
use DomainSystem\Plugins\domain_blog\Controllers\BlogFrontController;
use DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Repositories\PdoBlogCategoryRepository;
use DomainSystem\Plugins\domain_blog\Repositories\PdoBlogPostRepository;
use DomainSystem\Plugins\domain_blog\Services\BlogDateFormatter;
use DomainSystem\Plugins\domain_blog\Services\BlogReadingTimeCalculator;
use DomainSystem\Plugins\domain_blog\Services\BlogUrlSanitizer;
use DomainSystem\Plugins\domain_blog\Services\ContentBlockValidator;
use PDO;
use PHPUnit\Framework\TestCase;

final class DomainBlogTest extends TestCase
{
    private PDO $pdo;
    private PdoBlogPostRepository $repo;
    private BlockRendererRegistry $registry;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->repo = new PdoBlogPostRepository($this->pdo);
        $this->registry = BlockRendererRegistry::createDefault();
    }

    public function testRepositoryCrudAndStructuredBlocksPersistence(): void
    {
        $post = new BlogPostDto(
            title: 'Guia de Meias de Algodão 2026',
            slug: 'guia-meias-algodao-2026',
            type: BlogPostDto::TYPE_ARTICLE,
            excerpt: 'Como escolher as melhores meias para o dia a dia.',
            category: 'Moda',
            tags: ['meias', 'algodao'],
            blocks: [
                new ContentBlockDto('heading', ['text' => 'Por que escolher algodão?', 'level' => 2], 0),
                new ContentBlockDto('paragraph', ['text' => 'Conforto térmico e durabilidade.'], 1),
            ],
            status: 'published'
        );

        $id = $this->repo->save($post);
        $this->assertGreaterThan(0, $id);

        $loaded = $this->repo->findBySlug('guia-meias-algodao-2026', BlogPostDto::TYPE_ARTICLE);
        $this->assertNotNull($loaded);
        $this->assertSame('Guia de Meias de Algodão 2026', $loaded->title);
        $this->assertCount(2, $loaded->blocks);
        $this->assertSame('heading', $loaded->blocks[0]->type);

        $this->assertCount(1, $this->repo->listPublished(['type' => BlogPostDto::TYPE_ARTICLE]));
        $this->assertTrue($this->repo->delete($id));
        $this->assertNull($this->repo->findById($id));
    }

    public function testBlockRendererEscapesXssAppendsUtmAndExtractsFaqJsonLd(): void
    {
        $blocks = [
            new ContentBlockDto('paragraph', ['text' => '<script>alert(1)</script> Texto seguro'], 0),
            new ContentBlockDto('product_offer', [
                'title'         => 'Kit 6 Pares Meias Premium',
                'product_url'   => 'https://loja.exemplo.com/produto/kit-meias#detalhes',
                'price_brl'     => 49.90,
                'was_price_brl' => 69.90,
                'cta_label'     => 'Comprar na Loja',
            ], 1),
            new ContentBlockDto('faq', [
                'items' => [
                    ['q' => 'Qual o prazo de entrega?', 'a' => 'De 3 a 7 dias úteis no Brasil.'],
                ],
            ], 2),
        ];

        $html = $this->registry->renderAll($blocks, [
            'post_slug' => 'review-meias',
            'post_type' => 'article',
        ]);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('utm_source=blog', $html);
        $this->assertStringContainsString('utm_medium=article', $html);
        $this->assertStringContainsString('utm_campaign=review-meias', $html);
        // Preserva #detalhes no final após query string UTM
        $this->assertStringContainsString('utm_campaign=review-meias#detalhes', $html);
        $this->assertStringContainsString('-29%', $html);

        $schemas = $this->registry->collectJsonLd($blocks);
        $this->assertCount(1, $schemas);
        $this->assertSame('FAQPage', $schemas[0]['@type']);
        $this->assertSame('Qual o prazo de entrega?', $schemas[0]['mainEntity'][0]['name']);
    }

    public function testAdminSaveAndFrontLandingPageRender(): void
    {
        $session = $this->createMock(SessionManagerInterface::class);
        $session->method('getCsrfToken')->willReturn('tok_blog_1');

        $admin = new BlogAdminController($this->repo, $session);
        $blocksJson = json_encode([
            ['type' => 'cta_banner', 'data' => ['title' => 'Oferta Relâmpago', 'cta_url' => 'https://loja.exemplo.com/ofertas'], 'position' => 0],
        ]);

        $req = new Request(request: [
            'csrf_token'      => 'tok_blog_1',
            'title'           => 'Campanha Meias Inverno',
            'slug'            => 'campanha-meias-inverno',
            'type'            => 'landing_page',
            'status'          => 'published',
            'cover_image_url' => 'javascript:alert(1)',
            'blocks_json'     => $blocksJson,
        ]);
        $admin->save($req);

        $front = new BlogFrontController($this->repo, $this->registry);
        $resp = $front->showLandingPage(
            new Request(server: ['HTTP_HOST' => 'blog.exemplo.com', 'HTTPS' => 'on']),
            'campanha-meias-inverno'
        );
        $this->assertSame(200, $resp->getStatusCode());
        $body = $resp->getContent();
        $this->assertStringContainsString('Campanha Meias Inverno', $body);
        $this->assertStringContainsString('utm_source=blog', $body);
        $this->assertStringContainsString('"@type":"WebPage"', $body);
        $this->assertStringContainsString('<link rel="canonical" href="https://blog.exemplo.com/lp/campanha-meias-inverno">', $body);
        $this->assertStringContainsString('property="og:title"', $body);
        $this->assertStringNotContainsString('javascript:alert', $body);

        // Regressão P0: Router passa {id} como string ("1") com strict_types=1
        $saved = $this->repo->findBySlug('campanha-meias-inverno');
        $this->assertNotNull($saved);
        $editResp = $admin->edit(new Request(), (string)$saved->id);
        $this->assertSame(200, $editResp->getStatusCode());
        $this->assertStringContainsString('Campanha Meias Inverno', $editResp->getContent());

        // Regressão P1: Slug duplicado gera sufixo automático (-2) em vez de erro SQL
        $dupId = $this->repo->save(new BlogPostDto(title: 'Campanha Meias Inverno 2', slug: 'campanha-meias-inverno', status: 'draft'));
        $dup = $this->repo->findById($dupId);
        $this->assertNotNull($dup);
        $this->assertSame('campanha-meias-inverno-2', $dup->slug);

        // Regressão P0: delete com string ID
        $admin->delete(new Request(request: ['csrf_token' => 'tok_blog_1']), (string)$dupId);
        $this->assertNull($this->repo->findById($dupId));

        // Regressão P0 Produção: PdoBlogPostRepository aceita DatabaseConnectionInterface (core.db)
        $connMock = $this->createMock(DatabaseConnectionInterface::class);
        $connMock->method('getPdo')->willReturn($this->pdo);
        $repoViaConn = new PdoBlogPostRepository($connMock);
        $this->assertNotNull($repoViaConn->findBySlug('campanha-meias-inverno'));
    }

    public function testCategoriesEditorialHomeReadingTimeAndRelatedPosts(): void
    {
        $catRepo = new PdoBlogCategoryRepository($this->pdo, false);
        $catId = $catRepo->save(new BlogCategoryDto(
            name: 'Pet Shop',
            slug: 'pet-shop',
            description: 'Guias de coleiras e peitorais para cães.',
            color: '#059669'
        ));
        $this->assertGreaterThan(0, $catId);

        $id1 = $this->repo->save(new BlogPostDto(
            title: 'Como escolher a melhor coleira peitoral',
            slug: 'melhor-coleira-peitoral',
            type: BlogPostDto::TYPE_ARTICLE,
            excerpt: 'Guia completo de segurança para passeios.',
            category: 'Pet Shop',
            blocks: [new ContentBlockDto('paragraph', ['text' => str_repeat('coleira segura para passeio ', 90)], 0)],
            status: 'published',
            publishedAt: '2026-12-10 18:30:00'
        ));
        $this->repo->save(new BlogPostDto(
            title: 'Coleira refletiva noturna vale a pena?',
            slug: 'coleira-refletiva-noturna',
            type: BlogPostDto::TYPE_ARTICLE,
            excerpt: 'Comparativo de visibilidade noturna.',
            category: 'Pet Shop',
            status: 'published',
            publishedAt: '2026-12-10 19:00:00'
        ));

        $calc = new BlogReadingTimeCalculator();
        $dateFormatter = new BlogDateFormatter();
        $post1 = $this->repo->findById($id1);
        $this->assertNotNull($post1);
        $this->assertGreaterThanOrEqual(2, $calc->estimateMinutes($post1));
        $this->assertSame('10/12/2026 às 18:30', $dateFormatter->formatPublishedBr($post1->publishedAt));

        $front = new BlogFrontController($this->repo, $this->registry, $catRepo, $calc, $dateFormatter);

        // Home editorial (/blog) exibe destaque, data/hora e seção Pet Shop
        $homeResp = $front->index(new Request());
        $this->assertSame(200, $homeResp->getStatusCode());
        $homeHtml = $homeResp->getContent();
        $this->assertStringContainsString('Pet Shop', $homeHtml);
        $this->assertStringContainsString('10/12/2026 às 19:00', $homeHtml);
        $this->assertStringContainsString('min de leitura', $homeHtml);

        // Página de categoria (/blog/categoria/pet-shop)
        $catResp = $front->byCategory(new Request(), 'pet-shop');
        $this->assertSame(200, $catResp->getStatusCode());
        $this->assertStringContainsString('Guias de coleiras e peitorais para cães.', $catResp->getContent());

        // Página do artigo exibe Artigos Relacionados da mesma categoria
        $postResp = $front->showPost(new Request(), 'melhor-coleira-peitoral');
        $this->assertSame(200, $postResp->getStatusCode());
        $this->assertStringContainsString('Artigos Relacionados em Pet Shop', $postResp->getContent());
        $this->assertStringContainsString('Coleira refletiva noturna vale a pena?', $postResp->getContent());
    }

    public function testJsonLdEscapesClosingScriptTagAgainstStoredXss(): void
    {
        $this->repo->save(new BlogPostDto(
            title: 'Guia </script><script>alert(1)</script> Seguro',
            slug: 'guia-xss-jsonld',
            type: BlogPostDto::TYPE_ARTICLE,
            status: 'published'
        ));

        $front = new BlogFrontController($this->repo, $this->registry);
        $resp = $front->showPost(new Request(), 'guia-xss-jsonld');
        $body = $resp->getContent();

        $this->assertSame(200, $resp->getStatusCode());
        $this->assertStringNotContainsString('</script><script>alert(1)', $body);
        $this->assertStringContainsString('\u003C/script\u003E', $body);
    }

    public function testUrlSanitizerBlocksProtocolRelativeAndPreservesUtmFragment(): void
    {
        $this->assertSame('', BlogUrlSanitizer::sanitizeHttpOrLocalPath('//evil.com/phish'));
        $this->assertSame('', BlogUrlSanitizer::sanitizeHttpOrLocalPath('javascript:alert(1)'));
        $this->assertSame('', BlogUrlSanitizer::sanitizeHttpOrLocalPath('data:text/html,<script>alert(1)</script>'));
        $this->assertSame('/assets/foto.webp', BlogUrlSanitizer::sanitizeHttpOrLocalPath('/assets/foto.webp'));
        $this->assertSame('https://loja.com/p/1', BlogUrlSanitizer::sanitizeHttpOrLocalPath('https://loja.com/p/1'));
        // Limpa caracteres invisíveis de copiar/colar (ZWSP, BOM, NBSP)
        $this->assertSame(
            'https://rachidd.com/produto/calca-4341',
            BlogUrlSanitizer::sanitizeHttpOrLocalPath("\u{FEFF}\u{200B}https://rachidd.com/produto/calca-4341\u{00A0}")
        );

        $utm = BlogUrlSanitizer::appendUtm('https://loja.com/p/1?cor=preto#specs', ['utm_source' => 'blog', 'utm_medium' => 'article']);
        $this->assertSame('https://loja.com/p/1?cor=preto&utm_source=blog&utm_medium=article#specs', $utm);

        // Renderers devem descartar protocol-relative //evil.com
        $html = $this->registry->renderAll([
            new ContentBlockDto('image', ['url' => '//evil.com/img.png', 'alt' => 'x'], 0),
            new ContentBlockDto('cta_banner', ['title' => 'Clique', 'cta_url' => '//evil.com/go'], 1),
            new ContentBlockDto('product_offer', ['title' => 'Item', 'product_url' => '//evil.com/p'], 2),
        ]);
        $this->assertSame('', trim($html));
    }

    public function testSearchQuerySupportsUtf8AccentsAndCountPublished(): void
    {
        $this->repo->save(new BlogPostDto(
            title: 'Promoção de Eletrônicos Portáteis',
            slug: 'promocao-eletronicos',
            type: BlogPostDto::TYPE_ARTICLE,
            excerpt: 'Guia completo de áudio Bluetooth.',
            category: 'Eletrônicos & Tech',
            status: 'published'
        ));

        $found = $this->repo->listPublished(['q' => 'eletrônicos']);
        $this->assertCount(1, $found);
        $this->assertSame(1, $this->repo->countPublished(['q' => 'ELETRÔNICOS']));
        $this->assertSame(1, $this->repo->countPublished(['q' => 'áudio']));
    }

    public function testCategorySeedRunsOnlyOnceAndDoesNotReSeedAfterDeleteAll(): void
    {
        $catRepo = new PdoBlogCategoryRepository($this->pdo, true);
        $seeded = $catRepo->listAll();
        $this->assertCount(5, $seeded);

        foreach ($seeded as $cat) {
            $this->assertTrue($catRepo->delete((int)$cat->id));
        }

        // Nova instância contra o mesmo banco NÃO deve re-inserir categorias apagadas
        $catRepo2 = new PdoBlogCategoryRepository($this->pdo, true);
        $this->assertSame([], $catRepo2->listAll());
    }

    public function testMalformedBlocksJsonRejectsSaveAndPreservesExistingPost(): void
    {
        $session = $this->createMock(SessionManagerInterface::class);
        $session->method('getCsrfToken')->willReturn('tok_safe');
        $session->expects($this->atLeastOnce())->method('set')->with('flash_error', $this->stringContains('JSON'));

        $id = $this->repo->save(new BlogPostDto(
            title: 'Artigo Original',
            slug: 'artigo-original',
            blocks: [new ContentBlockDto('paragraph', ['text' => 'Conteúdo importante'], 0)],
            status: 'published'
        ));

        $admin = new BlogAdminController($this->repo, $session);
        $admin->save(new Request(request: [
            'csrf_token'  => 'tok_safe',
            'id'          => (string)$id,
            'title'       => 'Artigo Original',
            'blocks_json' => '[{"type":"paragraph", QUEBRADO',
        ]));

        $stillIntact = $this->repo->findById($id);
        $this->assertNotNull($stillIntact);
        $this->assertCount(1, $stillIntact->blocks);
        $this->assertSame('Conteúdo importante', $stillIntact->blocks[0]->data['text']);
    }

    public function testCsrfRejectionAndCategoryIntegrityGuard(): void
    {
        $catRepo = new PdoBlogCategoryRepository($this->pdo, false);
        $catId = $catRepo->save(new BlogCategoryDto(name: 'Moda Íntima', slug: 'moda-intima'));

        $this->repo->save(new BlogPostDto(
            title: 'Guia de Lingerie',
            slug: 'guia-lingerie',
            category: 'Moda Íntima',
            status: 'published'
        ));

        $flashBag = [];
        $session = $this->createMock(SessionManagerInterface::class);
        $session->method('getCsrfToken')->willReturn('valid_tok');
        $session->method('set')->willReturnCallback(static function (string $k, mixed $v) use (&$flashBag): void {
            $flashBag[$k] = $v;
        });
        $session->method('get')->willReturnCallback(static fn (string $k): mixed => $flashBag[$k] ?? null);

        $admin = new BlogAdminController($this->repo, $session, $catRepo);

        // CSRF inválido rejeita save/delete de post e categoria
        $admin->save(new Request(request: ['csrf_token' => 'wrong', 'title' => 'Hack']));
        $this->assertStringContainsString('inválido', (string)($flashBag['flash_error'] ?? ''));

        $admin->deleteCategory(new Request(request: ['csrf_token' => 'wrong']), (string)$catId);
        $this->assertNotNull($catRepo->findById($catId));

        // Com CSRF válido, mas com post vinculado, bloqueia exclusão da categoria
        $admin->deleteCategory(new Request(request: ['csrf_token' => 'valid_tok']), (string)$catId);
        $this->assertNotNull($catRepo->findById($catId));
        $this->assertStringContainsString('vinculado', (string)($flashBag['flash_error'] ?? ''));

        // Atualização de categoria existente via saveCategory com id
        $admin->saveCategory(new Request(request: [
            'csrf_token'  => 'valid_tok',
            'id'          => (string)$catId,
            'name'        => 'Moda Íntima & Pijamas',
            'slug'        => 'moda-intima-pijamas',
            'description' => 'Conforto diário',
            'color'       => '#db2777',
        ]));
        $updatedCat = $catRepo->findById($catId);
        $this->assertNotNull($updatedCat);
        $this->assertSame('Moda Íntima & Pijamas', $updatedCat->name);

        // Renomear categoria deve propagar para artigos já vinculados (zero artigos órfãos)
        $postInCatId = $this->repo->save(new BlogPostDto(
            title: 'Guia de Pijamas',
            slug: 'guia-de-pijamas',
            category: 'Moda Íntima & Pijamas',
            status: 'published'
        ));
        $admin->saveCategory(new Request(request: [
            'csrf_token'  => 'valid_tok',
            'id'          => (string)$catId,
            'name'        => 'Moda Íntima Feminina',
            'description' => 'Conforto diário',
            'color'       => '#db2777',
        ]));
        $this->assertSame('Moda Íntima Feminina', $this->repo->findById($postInCatId)?->category);
    }

    public function testAiArticleGeneratorExtractsLocalProductAndSpeaksBlockLanguage(): void
    {
        // Cria tabela dropship_products no SQLite de teste simulando catálogo da loja
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS dropship_products (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                title VARCHAR(255) NOT NULL,
                slug VARCHAR(180) NOT NULL,
                sale_price_brl REAL NOT NULL,
                category VARCHAR(120) NOT NULL,
                description TEXT NULL,
                main_image_url TEXT NULL,
                images_json TEXT NULL,
                rating REAL DEFAULT 4.9,
                orders_count INTEGER DEFAULT 85,
                attributes_json TEXT NULL
            )'
        );
        $this->pdo->prepare(
            'INSERT INTO dropship_products (title, slug, sale_price_brl, category, description, main_image_url, images_json, attributes_json)
             VALUES (:t, :s, :p, :c, :d, :m, :imgs, :attrs)'
        )->execute([
            ':t'     => 'Calça Jacquard Montaria Cintura Alta',
            ':s'     => 'calca-jacquard-montaria-8409',
            ':p'     => 92.99,
            ':c'     => 'Moda & Roupas',
            ':d'     => 'Tecido encorpado que disfarça celulites com extremo conforto.',
            ':m'     => 'https://cdn.example.com/calca-1.jpg',
            ':imgs'  => json_encode(['https://cdn.example.com/calca-1.jpg', 'https://cdn.example.com/calca-2.jpg']),
            ':attrs' => json_encode(['preco_original_brl' => 129.90, 'delivery_estimate' => 'Entrega estimada em até 12 dias']),
        ]);

        $extractor = new \DomainSystem\Plugins\domain_blog\Services\ProductPageContextExtractor($this->pdo);
        $tmpCfg = sys_get_temp_dir() . '/dblog_ai_test_' . uniqid() . '.json';

        // 1. Modo Estruturado Local (sem API Key) -> monta rascunho completo com carrossel, oferta, tabela, prós/contras, FAQ e CTA
        $fallbackGen = new \DomainSystem\Plugins\domain_blog\Services\BlogArticleGeneratorService(
            extractor: $extractor,
            configFile: $tmpCfg
        );
        $resFallback = $fallbackGen->generateFromProductUrl(
            'https://rachidd.com/produto/calca-jacquard-montaria-8409',
            'disfarça celulite',
            ['Moda & Roupas', 'Eletrônicos & Tech']
        );
        $this->assertTrue($resFallback['success']);
        $this->assertSame('structured_fallback', $resFallback['engine']);
        $blockTypes = array_column($resFallback['draft']['blocks'], 'type');
        $this->assertContains('image_carousel', $blockTypes);
        $this->assertContains('product_offer', $blockTypes);
        $this->assertContains('divider', $blockTypes);
        $this->assertContains('table', $blockTypes);
        $this->assertContains('pros_cons', $blockTypes);
        $this->assertContains('faq', $blockTypes);
        $this->assertContains('cta_banner', $blockTypes);

        // 2. Modo Gemini IA (chave salva via BlogAiConfigStore + caller injetado) -> garante validação e preserva URL/preço reais
        $cfgStore = new \DomainSystem\Plugins\domain_blog\Services\BlogAiConfigStore($tmpCfg);
        $this->assertTrue($cfgStore->saveMultiProviderConfig([
            'provider'       => 'gemini',
            'gemini_api_key' => 'AIza_TEST_KEY',
            'gemini_model'   => 'gemini-2.5-flash',
        ]));
        $geminiGen = new \DomainSystem\Plugins\domain_blog\Services\BlogArticleGeneratorService(
            extractor: $extractor,
            configStore: $cfgStore,
            httpGateway: new \DomainSystem\Plugins\domain_blog\Services\BlogAiHttpGateway(
                static function (string $provider, string $key, string $model, string $prompt): string {
                return json_encode([
                    'title'    => 'Calça Jacquard Montaria Vale a Pena?',
                    'slug'     => 'calca-jacquard-montaria-vale-a-pena',
                    'excerpt'  => 'Review completo da Calça Jacquard Montaria cintura alta.',
                    'category' => 'Moda & Roupas',
                    'tags'     => ['calça montaria', 'jacquard'],
                    'blocks'   => [
                        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Por que escolher tecido Jacquard?']],
                        ['type' => 'paragraph', 'data' => ['text' => 'Tecido encorpado de **alta compressão**.']],
                        ['type' => 'product_offer', 'data' => ['title' => 'Calça Jacquard', 'product_url' => 'https://url-inventada.com', 'price_brl' => 1.00]],
                        ['type' => 'faq', 'data' => ['items' => [['q' => 'Fica transparente?', 'a' => 'Não, gramatura encorpada.']]]],
                    ],
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            })
        );
        $resAi = $geminiGen->generateFromProductUrl(
            'https://rachidd.com/produto/calca-jacquard-montaria-8409',
            '',
            ['Moda & Roupas']
        );
        @unlink($tmpCfg);

        $this->assertTrue($resAi['success']);
        $this->assertSame('gemini:gemini-3.5-flash-lite', $resAi['engine']);
        // Confirma que a URL inventada e o preço inventado pela IA foram sobrescritos pelos dados REAIS do produto
        $offerBlock = array_values(array_filter($resAi['draft']['blocks'], static fn (array $b): bool => $b['type'] === 'product_offer'))[0] ?? null;
        $this->assertNotNull($offerBlock);
        $this->assertSame('https://rachidd.com/produto/calca-jacquard-montaria-8409', $offerBlock['data']['product_url']);
        $this->assertSame(92.99, (float)$offerBlock['data']['price_brl']);
        $this->assertSame(129.90, (float)$offerBlock['data']['was_price_brl']);
    }

    public function testMultiProviderAiSettingsPreservesSavedTokensAndSwitchesProviders(): void
    {
        $tmpCfg = sys_get_temp_dir() . '/dblog_ai_multi_' . uniqid() . '.json';
        $cfgStore = new \DomainSystem\Plugins\domain_blog\Services\BlogAiConfigStore($tmpCfg);

        // Salva Gemini e OpenAI de uma só vez
        $this->assertTrue($cfgStore->saveMultiProviderConfig([
            'provider'       => 'openai',
            'gemini_api_key' => 'AIzaSy1234567890ABCD',
            'gemini_model'   => 'gemini-2.5-flash',
            'openai_api_key' => 'sk-proj-99998888WXYZ',
            'openai_model'   => 'gpt-4o-mini',
        ]));

        // Troca apenas para Claude (deixando gemini_api_key e openai_api_key em branco) -> deve PRESERVAR os tokens antigos!
        $this->assertTrue($cfgStore->saveMultiProviderConfig([
            'provider'          => 'anthropic',
            'gemini_api_key'    => '',
            'openai_api_key'    => '',
            'anthropic_api_key' => 'sk-ant-api03-SECRET99',
            'anthropic_model'   => 'claude-3-5-sonnet-latest',
        ]));

        $summary = $cfgStore->getAiConfigSummary();
        @unlink($tmpCfg);

        $this->assertSame('anthropic', $summary['active_provider']);
        $this->assertTrue($summary['active_ready']);
        $this->assertTrue($summary['providers']['gemini']['has_key']);
        $this->assertSame('AIza••••••ABCD', $summary['providers']['gemini']['masked_key']);
        $this->assertTrue($summary['providers']['openai']['has_key']);
        $this->assertSame('sk-p••••••WXYZ', $summary['providers']['openai']['masked_key']);
        $this->assertTrue($summary['providers']['anthropic']['has_key']);
        $this->assertSame('sk-a••••••ET99', $summary['providers']['anthropic']['masked_key']);

        // Testa BlogAiProviderTesterService dedicado (SRP): sem chave -> erro claro; com chave override -> sucesso
        $emptyStore = new \DomainSystem\Plugins\domain_blog\Services\BlogAiConfigStore($tmpCfg);
        $tester = new \DomainSystem\Plugins\domain_blog\Services\BlogAiProviderTesterService(
            configStore: $emptyStore,
            httpGateway: new \DomainSystem\Plugins\domain_blog\Services\BlogAiHttpGateway(
                static function (string $prov, string $key, string $model, string $prompt): string {
                    if ($key === 'BAD_KEY') {
                        throw new \RuntimeException('API key not valid');
                    }
                    return '{"ok":true}';
                }
            )
        );
        $missing = $tester->testProviderConnection('gemini');
        $this->assertFalse($missing['success']);
        $this->assertStringContainsString('Nenhuma API Key', $missing['message']);

        $ok = $tester->testProviderConnection('openai', 'sk-valid-123', 'gpt-4o-mini');
        $this->assertTrue($ok['success']);
        $this->assertStringContainsString('Conexão OK', $ok['message']);

        $bad = $tester->testProviderConnection('anthropic', 'BAD_KEY', 'claude-3-5-sonnet-latest');
        $this->assertFalse($bad['success']);
        $this->assertStringContainsString('API key not valid', $bad['message']);

        $dsOk = $tester->testProviderConnection('deepseek', 'sk-deepseek-valid', 'deepseek-chat');
        $this->assertTrue($dsOk['success']);
        $this->assertStringContainsString('DeepSeek', $dsOk['message']);
    }

    public function testSsrfBlocksIpv6PrivateGeneratedCarouselRendersAndPartialBlockRecoveryWorks(): void
    {
        // 1. SSRF: bloqueia IPv6 literal ([::1], [fc00::1], [::ffff:169.254.169.254]) e IPv4 privado sem chamar fetcher
        $fetcherCalled = false;
        $ssrfExtractor = new \DomainSystem\Plugins\domain_blog\Services\ProductPageContextExtractor(
            pdo: null,
            httpFetcher: static function (string $url) use (&$fetcherCalled): string {
                $fetcherCalled = true;
                return '<html><title>Leak</title></html>';
            }
        );
        foreach ([
            'http://[::1]/produto/x',
            'http://[fc00::1]/produto/x',
            'http://[::ffff:169.254.169.254]/latest/meta-data/',
            'http://127.0.0.1/produto/x',
            'http://169.254.169.254/latest/meta-data/',
        ] as $blockedUrl) {
            $this->assertNull($ssrfExtractor->extract($blockedUrl), "SSRF não bloqueou: {$blockedUrl}");
        }
        $this->assertFalse($fetcherCalled, 'Fetcher HTTP nunca deve ser chamado para IPs privados/reservados');

        // 2. Renderização real do image_carousel gerado pelo fallback + recuperação parcial de blocos da IA
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS dropship_products (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                title VARCHAR(255) NOT NULL,
                slug VARCHAR(180) NOT NULL,
                sale_price_brl REAL NOT NULL,
                category VARCHAR(120) NOT NULL,
                description TEXT NULL,
                main_image_url TEXT NULL,
                images_json TEXT NULL,
                rating REAL DEFAULT 4.9,
                orders_count INTEGER DEFAULT 50,
                attributes_json TEXT NULL
            )'
        );
        $this->pdo->prepare(
            'INSERT INTO dropship_products (title, slug, sale_price_brl, category, main_image_url, images_json)
             VALUES (:t, :s, :p, :c, :m, :imgs)'
        )->execute([
            ':t'    => 'Fone TWS Pro',
            ':s'    => 'fone-tws-pro-99',
            ':p'    => 79.90,
            ':c'    => 'Eletrônicos & Tech',
            ':m'    => 'https://cdn.example.com/fone-1.jpg',
            ':imgs' => json_encode(['https://cdn.example.com/fone-1.jpg', 'https://cdn.example.com/fone-2.jpg']),
        ]);

        $localExtractor = new \DomainSystem\Plugins\domain_blog\Services\ProductPageContextExtractor($this->pdo);
        $tmpCfg = sys_get_temp_dir() . '/dblog_rec_' . uniqid() . '.json';

        // 2A. Fallback gera image_carousel com items/title e renderiza HTML real com as 2 imagens
        $fallbackGen = new \DomainSystem\Plugins\domain_blog\Services\BlogArticleGeneratorService($localExtractor, configFile: $tmpCfg);
        $resFb = $fallbackGen->generateFromProductUrl('https://rachidd.com/produto/fone-tws-pro-99', '', ['Eletrônicos & Tech']);
        $this->assertTrue($resFb['success']);
        $dtos = array_map(static fn (array $b, int $i) => ContentBlockDto::fromArray($b, $i), $resFb['draft']['blocks'], array_keys($resFb['draft']['blocks']));
        $renderedHtml = $this->registry->renderAll($dtos, ['post_slug' => 'fone-tws-pro', 'post_type' => 'article']);
        $this->assertStringContainsString('dblog-carousel', $renderedHtml);
        $this->assertStringContainsString('https://cdn.example.com/fone-2.jpg', $renderedHtml);

        // 2B. Recuperação parcial: IA retorna 1 bloco inválido (video malicioso) + 2 válidos -> mantém os 2 válidos sem cair para fallback!
        $partialCfg = new \DomainSystem\Plugins\domain_blog\Services\BlogAiConfigStore($tmpCfg);
        $partialCfg->saveMultiProviderConfig([
            'provider'       => 'gemini',
            'gemini_api_key' => 'AIza_PARTIAL_KEY',
            'gemini_model'   => 'gemini-2.5-flash',
        ]);
        $partialGen = new \DomainSystem\Plugins\domain_blog\Services\BlogArticleGeneratorService(
            extractor: $localExtractor,
            configStore: $partialCfg,
            aiCaller: static fn (): string => 'Aqui está o JSON solicitado: ' . json_encode([
                'title'  => 'Fone TWS Pro Review',
                'blocks' => [
                    ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Qualidade de Som']],
                    ['type' => 'video', 'data' => ['url' => 'javascript:alert(1)']], // inválido -> descartado isoladamente
                    ['type' => 'paragraph', 'data' => ['text' => 'Graves potentes e bateria longa.']],
                ],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
        $resPartial = $partialGen->generateFromProductUrl('https://rachidd.com/produto/fone-tws-pro-99', '', ['Eletrônicos & Tech']);
        @unlink($tmpCfg);

        $this->assertTrue($resPartial['success']);
        $this->assertSame('gemini:gemini-3.5-flash-lite', $resPartial['engine']);
        $this->assertCount(2, $resPartial['draft']['blocks']);
        $this->assertSame(['heading', 'paragraph'], array_column($resPartial['draft']['blocks'], 'type'));
    }

    public function testSolidDipContractsAllowSwappingContextProviderAndAiConfigTester(): void
    {
        // 1. Substituir ProductContextProviderInterface sem tocar em BlogArticleGeneratorService
        $stubExtractor = new class implements \DomainSystem\Plugins\domain_blog\Contracts\ProductContextProviderInterface {
            public function extract(string $rawUrl): ?array
            {
                return [
                    'title'             => 'Produto Stub DIP',
                    'slug'              => 'produto-stub-dip',
                    'product_url'       => $rawUrl,
                    'price_brl'         => 59.90,
                    'was_price_brl'     => 89.90,
                    'category'          => 'Casa & Ferramentas',
                    'description'       => 'Descrição fornecida via interface desacoplada.',
                    'main_image'        => 'https://cdn.example.com/stub.jpg',
                    'images'            => ['https://cdn.example.com/stub.jpg'],
                    'variants'          => [],
                    'delivery_estimate' => 'Entrega em 5 dias',
                    'rating'            => 5.0,
                    'orders_count'      => 10,
                    'badge'             => 'Envio Brasil',
                    'source'            => 'stub_provider',
                ];
            }
        };
        $tmpCfg = sys_get_temp_dir() . '/dblog_dip_' . uniqid() . '.json';
        $gen = new \DomainSystem\Plugins\domain_blog\Services\BlogArticleGeneratorService($stubExtractor, configFile: $tmpCfg);
        $res = $gen->generateFromProductUrl('https://rachidd.com/produto/produto-stub-dip', '', ['Casa & Ferramentas']);
        @unlink($tmpCfg);
        $this->assertTrue($res['success']);
        $this->assertStringContainsString('Produto Stub DIP', $res['draft']['title']);

        // 2. Substituir BlogAiConfigurationInterface e BlogAiProviderTesterInterface no BlogAdminController (zero method_exists)
        $session = $this->createMock(SessionManagerInterface::class);
        $session->method('getCsrfToken')->willReturn('tok_dip');
        $fakeConfig = new class implements \DomainSystem\Plugins\domain_blog\Contracts\BlogAiConfigurationInterface {
            public bool $saved = false;
            public function resolveActiveProvider(): string { return 'openai'; }
            public function resolveProviderModel(string $provider): string { return 'gpt-4o-mini'; }
            public function resolveProviderApiKey(string $provider): string { return 'sk-stub'; }
            public function getAiConfigSummary(): array
            {
                return [
                    'active_provider' => 'openai',
                    'active_label'    => 'OpenAI (ChatGPT)',
                    'active_model'    => 'gpt-4o-mini',
                    'active_ready'    => true,
                    'providers'       => [],
                ];
            }
            public function saveMultiProviderConfig(array $input): bool { $this->saved = true; return true; }
        };
        $fakeTester = new class implements \DomainSystem\Plugins\domain_blog\Contracts\BlogAiProviderTesterInterface {
            public function testProviderConnection(string $provider, string $overrideApiKey = '', string $overrideModel = ''): array
            {
                return ['success' => true, 'provider' => $provider, 'model' => 'gpt-4o-mini', 'latency_ms' => 42, 'message' => 'OK stub'];
            }
        };

        $ctrl = new BlogAdminController(
            repo: $this->repo,
            session: $session,
            aiConfig: $fakeConfig,
            aiTester: $fakeTester
        );
        $ctrl->saveAiSettings(new Request(request: ['csrf_token' => 'tok_dip', 'provider' => 'openai']));
        $this->assertTrue($fakeConfig->saved);

        $testResp = $ctrl->testAiConnection(new Request(request: ['csrf_token' => 'tok_dip', 'provider' => 'openai']));
        $this->assertSame(200, $testResp->getStatusCode());
        $this->assertStringContainsString('OK stub', $testResp->getContent());
    }

    public function testOfferCardResilienceOnCatalogOutageAndTablePreservesEmptyCells(): void
    {
        // 1. Catálogo fora do ar (exceção) -> Card de oferta preserva dados do bloco sem derrubar o artigo
        $failingCatalog = new class implements BlogProductCatalogProviderInterface {
            public function resolveOffer(string $productRef): ?array
            {
                throw new \RuntimeException('MySQL connection lost');
            }
        };
        $offerRenderer = new \DomainSystem\Plugins\domain_blog\Blocks\ProductOfferCardBlockRenderer($failingCatalog);
        $html = $offerRenderer->render(new ContentBlockDto('product_offer', [
            'title'       => 'Produto Resiliente',
            'product_url' => 'https://rachidd.com/produto/teste',
            'price_brl'   => 99.90,
        ]), ['post_slug' => 'artigo-teste', 'post_type' => 'article']);
        $this->assertStringContainsString('Produto Resiliente', $html);
        $this->assertStringNotContainsString('Indisponível no momento', $html);

        // 2. Tabela com célula vazia intermediária -> preserva alinhamento das 3 colunas
        $cells = \DomainSystem\Plugins\domain_blog\Blocks\TableBlockRenderer::parseRowCells(['P', '', '64 cm']);
        $this->assertSame(['P', '', '64 cm'], $cells);
        $this->assertSame([], \DomainSystem\Plugins\domain_blog\Blocks\TableBlockRenderer::parseRowCells(['', '  ', '']));
    }

    public function testZeroApiPromptKitAndBlueprintImporterEndpointsAndSecurity(): void
    {
        $session = $this->createMock(SessionManagerInterface::class);
        $session->method('getCsrfToken')->willReturn('tok_zero_api');

        $stubContext = new class implements \DomainSystem\Plugins\domain_blog\Contracts\ProductContextProviderInterface {
            public function extract(string $rawUrl): ?array
            {
                return [
                    'title'             => 'Calça Cirrê Chapa Barriga',
                    'slug'              => 'calca-cirre-chapa-barriga',
                    'product_url'       => $rawUrl,
                    'price_brl'         => 89.90,
                    'was_price_brl'     => 129.90,
                    'category'          => 'Moda & Roupas',
                    'description'       => 'Tecido cirrê grosso com elastano.',
                    'main_image'        => 'https://cdn.example.com/cirre-1.jpg',
                    'images'            => ['https://cdn.example.com/cirre-1.jpg', 'https://cdn.example.com/cirre-2.jpg'],
                    'variants'          => [],
                    'delivery_estimate' => 'Entrega em 7 dias',
                    'rating'            => 4.9,
                    'orders_count'      => 200,
                    'badge'             => 'Estoque Brasil',
                    'source'            => 'local_db',
                ];
            }
        };

        $ctrl = new BlogAdminController(
            repo: $this->repo,
            session: $session,
            promptKitBuilder: new \DomainSystem\Plugins\domain_blog\Services\BlogPromptKitBuilder(),
            blueprintImporter: new \DomainSystem\Plugins\domain_blog\Services\BlogBlueprintImporterService(),
            productContextProvider: $stubContext
        );

        // 1. CSRF inválido rejeita ambos os endpoints Zero-API
        $this->assertSame(403, $ctrl->buildPromptKit(new Request(request: ['csrf_token' => 'wrong']))->getStatusCode());
        $this->assertSame(403, $ctrl->importBlueprint(new Request(request: ['csrf_token' => 'wrong', 'raw_blueprint' => '{}']))->getStatusCode());

        // 2. Prompt Kit inclui dados reais do produto e a linguagem oficial dos 11 blocos
        $pkResp = $ctrl->buildPromptKit(new Request(request: [
            'csrf_token'   => 'tok_zero_api',
            'product_url'  => 'https://rachidd.com/produto/calca-cirre-chapa-barriga',
            'focus_prompt' => 'cintura alta, zero transparência',
        ]));
        $this->assertSame(200, $pkResp->getStatusCode());
        $pkData = json_decode($pkResp->getContent(), true);
        $this->assertTrue($pkData['success']);
        $this->assertTrue($pkData['product_found']);
        $this->assertStringContainsString('domain_blog.blueprint.v1', $pkData['prompt']);
        $this->assertStringContainsString('Calça Cirrê Chapa Barriga', $pkData['prompt']);
        $this->assertStringContainsString('image_carousel', $pkData['prompt']);

        // 3. Importação Zero-API: aceita JSON cercado de texto + ```json, descarta bloco XSS, blinda preço/URL reais
        $rawFromChat = "Aqui está o artigo pronto:\n```json\n" . json_encode([
            'schema'   => 'domain_blog.blueprint.v1',
            'title'    => 'Calça Cirrê Chapa Barriga: Guia Definitivo',
            'excerpt'  => 'Descubra por que a Calça Cirrê é sucesso.',
            'category' => 'Moda & Roupas',
            'tags'     => ['cirrê', 'chapa barriga'],
            'blocks'   => [
                ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Diferenciais do Cirrê']],
                ['type' => 'video', 'data' => ['url' => 'javascript:alert(1)']], // inválido -> descartado
                ['type' => 'product_offer', 'data' => ['title' => 'Calça Cirrê', 'product_url' => 'https://fake.evil', 'price_brl' => 1.00]],
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n```\nEspero que goste!";

        $impResp = $ctrl->importBlueprint(new Request(request: [
            'csrf_token'    => 'tok_zero_api',
            'raw_blueprint' => $rawFromChat,
            'product_url'   => 'https://rachidd.com/produto/calca-cirre-chapa-barriga',
        ]));
        $this->assertSame(200, $impResp->getStatusCode());
        $impData = json_decode($impResp->getContent(), true);
        $this->assertTrue($impData['success']);
        $this->assertSame(2, $impData['blocks_accepted']);
        $this->assertSame(1, $impData['blocks_discarded']);
        $offerBlk = $impData['draft']['blocks'][1];
        $this->assertSame('https://rachidd.com/produto/calca-cirre-chapa-barriga', $offerBlk['data']['product_url']);
        $this->assertSame(89.90, (float)$offerBlk['data']['price_brl']);

        // 4. JSON malformado retorna 422 com mensagem clara
        $badResp = $ctrl->importBlueprint(new Request(request: [
            'csrf_token'    => 'tok_zero_api',
            'raw_blueprint' => 'texto sem json nenhum',
        ]));
        $this->assertSame(422, $badResp->getStatusCode());

        // 5. Bloco video com "title" legado normalizado para "caption" + proteção de JSON corrompido + Anthropic auto-migração + porta SSRF 8080
        $importer = new \DomainSystem\Plugins\domain_blog\Services\BlogBlueprintImporterService();
        $vidRes = $importer->importRawPayload(json_encode([
            'title'  => 'Artigo com Vídeo',
            'blocks' => [
                ['type' => 'video', 'data' => ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'title' => 'Review em Vídeo']],
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $this->assertTrue($vidRes['success']);
        $this->assertSame('Review em Vídeo', $vidRes['draft']['blocks'][0]['data']['caption'] ?? '');

        $corruptPath = sys_get_temp_dir() . '/dblog_corrupt_' . uniqid() . '.json';
        file_put_contents($corruptPath, '{json_quebrado_nao_sobrescrever');
        $corruptStore = new \DomainSystem\Plugins\domain_blog\Services\BlogAiConfigStore($corruptPath);
        $this->assertFalse($corruptStore->saveMultiProviderConfig(['provider' => 'gemini']));
        $this->assertSame('{json_quebrado_nao_sobrescrever', file_get_contents($corruptPath));
        foreach (glob($corruptPath . '*') ?: [] as $f) {
            @unlink($f);
        }

        $cleanStore = new \DomainSystem\Plugins\domain_blog\Services\BlogAiConfigStore(sys_get_temp_dir() . '/dblog_empty_' . uniqid() . '.json');
        $this->assertSame('claude-sonnet-4-20250514', $cleanStore->resolveProviderModel('anthropic'));

        $portExtractor = new \DomainSystem\Plugins\domain_blog\Services\ProductPageContextExtractor(
            pdo: null,
            httpFetcher: static fn (): string => '<html><title>X</title></html>'
        );
        $this->assertNull($portExtractor->extract('https://example.com:8080/produto/x'));
    }

    public function testPaginationPreservesCategoryUrlDraftReturns404AndEmptySlugSafe(): void
    {
        $catRepo = new PdoBlogCategoryRepository($this->pdo, false);
        $catRepo->save(new BlogCategoryDto(name: 'Tech', slug: 'tech'));

        for ($i = 1; $i <= 14; $i++) {
            $this->repo->save(new BlogPostDto(
                title: "Post Tech #{$i}",
                slug: "post-tech-{$i}",
                category: 'Tech',
                status: 'published'
            ));
        }

        // Rascunho deve retornar 404
        $this->repo->save(new BlogPostDto(title: 'Rascunho Secreto', slug: 'rascunho-secreto', status: 'draft'));

        // Slug vazio duplicado nunca pode gerar "-2"
        $empty1 = $this->repo->save(new BlogPostDto(title: 'Sem Slug 1', slug: '', status: 'draft'));
        $empty2 = $this->repo->save(new BlogPostDto(title: 'Sem Slug 2', slug: '', status: 'draft'));
        $this->assertSame('post', $this->repo->findById($empty1)?->slug);
        $this->assertSame('post-2', $this->repo->findById($empty2)?->slug);

        $front = new BlogFrontController($this->repo, $this->registry, $catRepo);
        $catPage1 = $front->byCategory(new Request(), 'tech');
        $this->assertSame(200, $catPage1->getStatusCode());
        $this->assertStringContainsString('/blog/categoria/tech?page=2', $catPage1->getContent());

        $draftResp = $front->showPost(new Request(), 'rascunho-secreto');
        $this->assertSame(404, $draftResp->getStatusCode());

        $missingCat = $front->byCategory(new Request(), 'categoria-inexistente');
        $this->assertSame(404, $missingCat->getStatusCode());
    }

    public function testHeadingClampingImageAltProsConsAndCustomOcpBlock(): void
    {
        $customRenderer = new class implements ContentBlockRendererInterface {
            public function supports(string $blockType): bool
            {
                return $blockType === 'callout_custom';
            }

            public function render(ContentBlockDto $block, array $context = []): string
            {
                return '<div class="custom-callout">' . htmlspecialchars((string)($block->data['msg'] ?? ''), ENT_QUOTES, 'UTF-8') . '</div>';
            }

            public function extractStructuredData(ContentBlockDto $block): ?array
            {
                return null;
            }
        };

        $registry = BlockRendererRegistry::createDefault();
        $registry->register($customRenderer);

        $html = $registry->renderAll([
            new ContentBlockDto('heading', ['text' => 'Nível Clamped', 'level' => 9], 0),
            new ContentBlockDto('image', ['url' => 'https://cdn.exemplo.com/foto.webp', 'alt' => 'Foto SEO', 'caption' => 'Legenda'], 1),
            new ContentBlockDto('pros_cons', ['pros' => ['Leve', 'Barato'], 'cons' => ['Sem estojo']], 2),
            new ContentBlockDto('callout_custom', ['msg' => 'Bloco OCP externo'], 3),
        ]);

        $this->assertStringContainsString('<h2 class="dblog-heading dblog-h2">Nível Clamped</h2>', $html);
        $this->assertStringContainsString('alt="Foto SEO"', $html);
        $this->assertStringContainsString('<figcaption class="dblog-caption">Legenda</figcaption>', $html);
        $this->assertStringContainsString('Leve', $html);
        $this->assertStringContainsString('Sem estojo', $html);
        $this->assertStringContainsString('<div class="custom-callout">Bloco OCP externo</div>', $html);

        // BlogPostDto::generateSlug translitera PT-BR sem depender de locale do SO
        $this->assertSame('promocao-de-acessorios-e-calcas', BlogPostDto::generateSlug('Promoção de Acessórios e Calças!'));
    }

    public function testCanonicalPrioritizesTrustedBaseUrlOverMaliciousHttpHost(): void
    {
        $maliciousReq = new Request(server: [
            'HTTP_HOST'              => 'evil-phishing.com',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        // Quando há baseUrl confiável absoluta, HTTP_HOST malicioso é ignorado
        $canonical = BlogUrlSanitizer::toAbsoluteUrl('/blog/meu-artigo', 'https://rachidd.com', $maliciousReq);
        $this->assertSame('https://rachidd.com/blog/meu-artigo', $canonical);

        // Sem baseUrl confiável e sem HTTPS real do servidor, ignora X-Forwarded-Proto arbitrário
        $fallback = BlogUrlSanitizer::toAbsoluteUrl('/blog/meu-artigo', '', new Request(server: [
            'HTTP_HOST'              => 'localhost',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]));
        $this->assertSame('http://localhost/blog/meu-artigo', $fallback);
    }

    public function testContentBlockValidatorRejectsInvalidElementsWithoutSilentDrop(): void
    {
        $validator = new ContentBlockValidator();

        // Bloco #2 não é array -> rejeita com posição explícita
        try {
            $validator->validateAndHydrate([
                ['type' => 'paragraph', 'data' => ['text' => 'OK']],
                'bloco-invalido-string',
            ]);
            $this->fail('Deveria rejeitar elemento não-array sem descarte silencioso.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('#2', $e->getMessage());
        }

        // Preço negativo em product_offer -> rejeita com posição explícita
        try {
            $validator->validateAndHydrate([
                ['type' => 'product_offer', 'data' => ['title' => 'Item', 'price_brl' => -10]],
            ]);
            $this->fail('Deveria rejeitar preço negativo em product_offer.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('#1', $e->getMessage());
        }
    }

    public function testProductOfferCardUsesLiveCatalogProviderAndHandlesOutOfStock(): void
    {
        $catalog = new class implements BlogProductCatalogProviderInterface {
            public function resolveOffer(string $productRef): ?array
            {
                if ($productRef === 'SKU_LIVE') {
                    return [
                        'available'     => true,
                        'title'         => 'Calça Montaria Atualizada',
                        'product_url'   => 'https://rachidd.com/produto/calca-montaria',
                        'image_url'     => 'https://cdn.rachidd.com/calca.webp',
                        'price_brl'     => 92.99,
                        'was_price_brl' => 129.90,
                    ];
                }
                if ($productRef === 'SKU_SOLD_OUT') {
                    return [
                        'available' => false,
                        'title'     => 'Produto Esgotado',
                    ];
                }
                return null;
            }
        };

        $registry = BlockRendererRegistry::createDefault($catalog);

        $liveHtml = $registry->renderAll([
            new ContentBlockDto('product_offer', [
                'product_ref' => 'SKU_LIVE',
                'title'       => 'Título Antigo',
                'product_url' => 'https://rachidd.com/produto/antigo',
                'price_brl'   => 69.99,
            ], 0),
        ], ['post_slug' => 'guia-calca', 'post_type' => 'article']);

        $this->assertStringContainsString('Calça Montaria Atualizada', $liveHtml);
        $this->assertStringContainsString('92,99', $liveHtml);
        $this->assertStringNotContainsString('69,99', $liveHtml);
        $this->assertStringContainsString('utm_campaign=guia-calca', $liveHtml);

        $outHtml = $registry->renderAll([
            new ContentBlockDto('product_offer', [
                'product_ref' => 'SKU_SOLD_OUT',
                'title'       => 'Produto Esgotado',
                'product_url' => 'https://rachidd.com/produto/esgotado',
                'price_brl'   => 50.00,
            ], 0),
        ]);

        $this->assertStringContainsString('Indisponível no momento', $outHtml);
        $this->assertStringNotContainsString('50,00', $outHtml);
        $this->assertStringNotContainsString('dblog-offer-cta', $outHtml);
    }

    public function testPluginOsRegisterAndOsBootResolveFrontControllerThroughRealOsRuntime(): void
    {
        $container = new \DomainSystem\Core\Container\Container();
        $events = new \DomainSystem\Core\Events\EventDispatcher();
        $links = new \DomainSystem\Core\Plugin\LinkRegistry($container);

        $connMock = $this->createMock(DatabaseConnectionInterface::class);
        $connMock->method('getPdo')->willReturn($this->pdo);
        $sessionMock = $this->createMock(SessionManagerInterface::class);
        $sessionMock->method('getCsrfToken')->willReturn('tok_boot');

        $container->singleton('core.db.service', static fn () => $connMock);
        $container->singleton('core.session.service', static fn () => $sessionMock);
        $coreConnector = new \DomainSystem\Core\Plugin\OsConnector('core');
        $coreConnector->provideLink('core.db', 'core.db.service');
        $coreConnector->provideLink('core.session', 'core.session.service');
        $links->registerConnector('core', $coreConnector);

        $connector = new \DomainSystem\Core\Plugin\OsConnector('domain_blog');
        $plugin = new \DomainSystem\Plugins\domain_blog\Plugin(dirname(__DIR__));
        $plugin->osRegister($connector);

        $runtime = new \DomainSystem\Core\Plugin\OsRuntime(
            $container,
            $connector,
            $links,
            $events,
            'DomainSystem\\Plugins\\domain_blog\\'
        );
        $plugin->osBoot($runtime);

        $front = $runtime->make(BlogFrontController::class);
        $this->assertInstanceOf(BlogFrontController::class, $front);

        $resp = $front->index(new Request());
        $this->assertSame(200, $resp->getStatusCode());
    }

    public function testBlockStyleRendererAppliesSafeStylesFormatsRichTextAndBlocksCssInjection(): void
    {
        $html = $this->registry->renderAll([
            new ContentBlockDto('heading', [
                'text'  => 'Título Estilizado',
                'level' => 2,
                'style' => [
                    'text_color'  => '#0f172a',
                    'bg_color'    => '#fef3c7',
                    'font_weight' => '800',
                    'font_style'  => 'italic',
                    'text_align'  => 'center',
                ],
            ], 0),
            new ContentBlockDto('paragraph', [
                'text'  => 'Texto com **negrito**, *itálico*, ==destaque==, [Link Seguro](https://rachidd.com/loja) e [Hack](javascript:alert(1)).',
                'style' => [
                    'text_color'  => 'red; background:url(javascript:alert(1))',
                    'bg_color'    => '#ecfdf5',
                    'font_size'   => 'lg',
                    'text_align'  => 'justify',
                ],
            ], 1),
        ]);

        // Heading com cor, fundo, peso 800, itálico e centralizado
        $this->assertStringContainsString('color:#0f172a;background-image:none;background-color:#fef3c7;padding:12px 16px;border-radius:10px;font-weight:800;font-style:italic;text-align:center', $html);

        // Paragraph com formatação segura e CSS Injection descartado
        $this->assertStringContainsString('<strong>negrito</strong>', $html);
        $this->assertStringContainsString('<em>itálico</em>', $html);
        $this->assertStringContainsString('<mark ', $html);
        $this->assertStringContainsString('href="https://rachidd.com/loja"', $html);
        $this->assertStringNotContainsString('javascript:alert', $html);
        $this->assertStringContainsString('background-color:#ecfdf5', $html);
        $this->assertStringContainsString('font-size:19px', $html);

        // URL com == (Base64) e bloqueio de /\evil.com
        $linkWithEquals = $this->registry->renderAll([
            new ContentBlockDto('paragraph', ['text' => 'Veja [Oferta](https://rachidd.com/p?t=a==&u=b==) e ==destaque==.'], 0),
        ]);
        $this->assertStringContainsString('href="https://rachidd.com/p?t=a==&amp;u=b=="', $linkWithEquals);
        $this->assertSame('', BlogUrlSanitizer::sanitizeHttpOrLocalPath('/\\evil.com/phish'));

        // ContentBlockValidator rejeita cor maliciosa E font_weight com XSS payload
        $validator = new ContentBlockValidator();
        try {
            $validator->validateAndHydrate([
                ['type' => 'paragraph', 'data' => ['text' => 'Teste', 'style' => ['font_weight' => '700" onfocus="alert(1)']]],
            ]);
            $this->fail('Deveria rejeitar font_weight fora da whitelist.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('font_weight', $e->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        $validator->validateAndHydrate([
            ['type' => 'paragraph', 'data' => ['text' => 'Teste', 'style' => ['text_color' => 'red; evil:1']]],
        ]);
    }

    public function testVideoBlockRendererSupportsYoutubeVimeoMp4AndRejectsArbitraryIframeHosts(): void
    {
        $html = $this->registry->renderAll([
            new ContentBlockDto('video', ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'caption' => 'Review em vídeo'], 0),
            new ContentBlockDto('video', ['url' => 'https://youtu.be/dQw4w9WgXcQ'], 1),
            new ContentBlockDto('video', ['url' => 'https://vimeo.com/123456789'], 2),
            new ContentBlockDto('video', ['url' => 'https://cdn.rachidd.com/demo.mp4'], 3),
            new ContentBlockDto('video', ['url' => 'https://evil.com/phishing-frame'], 4),
        ]);

        $this->assertStringContainsString('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $html);
        $this->assertStringContainsString('https://player.vimeo.com/video/123456789?dnt=1', $html);
        $this->assertStringContainsString('<video controls preload="metadata" playsinline src="https://cdn.rachidd.com/demo.mp4"></video>', $html);
        $this->assertStringContainsString('Review em vídeo', $html);
        $this->assertStringNotContainsString('evil.com', $html);

        $validator = new ContentBlockValidator();
        $this->expectException(\InvalidArgumentException::class);
        $validator->validateAndHydrate([
            ['type' => 'video', 'data' => ['url' => 'https://evil.com/not-a-video']],
        ]);
    }

    public function testThemeHomeDataHookDoesNotPrefixThemeNameIntoArticleUrl(): void
    {
        $container = new \DomainSystem\Core\Container\Container();
        $events = new \DomainSystem\Core\Events\EventDispatcher();
        $links = new \DomainSystem\Core\Plugin\LinkRegistry($container);

        $connMock = $this->createMock(DatabaseConnectionInterface::class);
        $connMock->method('getPdo')->willReturn($this->pdo);
        $sessionMock = $this->createMock(SessionManagerInterface::class);
        $sessionMock->method('getCsrfToken')->willReturn('tok_home');

        $container->singleton('core.db.service', static fn () => $connMock);
        $container->singleton('core.session.service', static fn () => $sessionMock);
        $coreConnector = new \DomainSystem\Core\Plugin\OsConnector('core');
        $coreConnector->provideLink('core.db', 'core.db.service');
        $coreConnector->provideLink('core.session', 'core.session.service');
        $links->registerConnector('core', $coreConnector);

        $connector = new \DomainSystem\Core\Plugin\OsConnector('domain_blog');
        $plugin = new \DomainSystem\Plugins\domain_blog\Plugin(dirname(__DIR__));
        $plugin->osRegister($connector);

        $runtime = new \DomainSystem\Core\Plugin\OsRuntime(
            $container,
            $connector,
            $links,
            $events,
            'DomainSystem\\Plugins\\domain_blog\\'
        );
        $plugin->osBoot($runtime);

        $this->repo->save(new BlogPostDto(
            title: 'Calça Montaria Review',
            slug: 'calca-montaria-review',
            type: BlogPostDto::TYPE_ARTICLE,
            status: 'published'
        ));

        // Simula o tema passando ($homeData, 'rachidd_store') no filtro theme.home.data
        $result = $events->applyFilters('theme.home.data', [], 'rachidd_store');
        $this->assertNotEmpty($result['blog_recent_posts']);
        $url = (string)$result['blog_recent_posts'][0]['url'];
        $this->assertStringNotContainsString('rachidd_store', $url);
        $this->assertStringEndsWith('/blog/calca-montaria-review', $url);
        $this->assertStringStartsWith('/', $url);
    }

    public function testTableBlockRendererFormatsSizeGuideEscapesXssAndSkipsMarkdownSeparators(): void
    {
        $html = $this->registry->renderAll([
            new ContentBlockDto('table', [
                'caption' => 'Guia de Medidas',
                'headers' => 'Tamanho | Cintura | Quadril | Comprimento',
                'rows'    => "|---|---|---|---|\n* P | 64–72 cm | 88–96 cm | 98–100 cm\nM | **72–80 cm** | <script>alert(1)</script> | 100–102 cm",
            ], 0),
        ]);

        $this->assertStringContainsString('<table class="dblog-table">', $html);
        $this->assertStringContainsString('<th>Tamanho</th>', $html);
        $this->assertStringContainsString('<td class="dblog-table-key">P</td>', $html);
        $this->assertStringContainsString('<strong>72–80 cm</strong>', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('---', $html);
    }

    public function testParagraphBlockRendersFullMarkdownHeadingTableAndBlockquoteSafely(): void
    {
        $md = <<<'MD'
### Guia de Tamanhos — Calça Montaria

Confira as medidas reais em centímetros:

| Tamanho | Cintura | Quadril | Comprimento |
| :---: | :---: | :---: | :---: |
| P | 64–72 cm | 88–96 cm | 98–100 cm |
| M | 72–80 cm | 96–104 cm | 100–102 cm |

> Dica prática: escolha o **tamanho maior** se preferir menos compressão. <script>alert(1)</script>
MD;

        $html = $this->registry->renderAll([
            new ContentBlockDto('paragraph', ['text' => $md], 0),
        ]);

        $this->assertStringContainsString('<h3 class="dblog-heading dblog-h3">Guia de Tamanhos — Calça Montaria</h3>', $html);
        $this->assertStringContainsString('<p class="dblog-paragraph">Confira as medidas reais em centímetros:</p>', $html);
        $this->assertStringContainsString('<table class="dblog-table">', $html);
        $this->assertStringContainsString('<th>Tamanho</th>', $html);
        $this->assertStringContainsString('<td class="dblog-table-key">P</td>', $html);
        $this->assertStringContainsString('<blockquote class="dblog-quote">', $html);
        $this->assertStringContainsString('<strong>tamanho maior</strong>', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString(':---:', $html);
    }

    public function testFrontPostIncludesReaderAccessibilityControlsAndEditorUsesIsolatedPreviewIframe(): void
    {
        $this->repo->save(new BlogPostDto(
            title: 'Artigo Acessível',
            slug: 'artigo-acessivel',
            type: BlogPostDto::TYPE_ARTICLE,
            blocks: [new ContentBlockDto('paragraph', ['text' => 'Leitura confortável.'], 0)],
            status: 'published'
        ));

        $front = new BlogFrontController($this->repo, $this->registry);
        $resp = $front->showPost(new Request(), 'artigo-acessivel');
        $this->assertSame(200, $resp->getStatusCode());
        $body = $resp->getContent();
        $this->assertStringContainsString('data-dblog-theme="light"', $body);
        $this->assertStringContainsString('dblogSetReaderTheme(\'dark\')', $body);
        $this->assertStringContainsString('dblogSetReaderTheme(\'contrast\')', $body);
        $this->assertStringContainsString('dblogSetReaderFont(\'lg\')', $body);

        $session = $this->createMock(SessionManagerInterface::class);
        $session->method('getCsrfToken')->willReturn('tok_a11y');
        $admin = new BlogAdminController($this->repo, $session);
        $editResp = $admin->create(new Request());
        $this->assertSame(200, $editResp->getStatusCode());
        $editBody = $editResp->getContent();
        $this->assertStringContainsString('id="dblogWebPreviewFrame"', $editBody);
        $this->assertStringContainsString('sandbox="allow-same-origin"', $editBody);
        $this->assertStringContainsString('setPreviewViewport(\'mobile\')', $editBody);
    }

    public function testProductOfferCardUsesInjectedMultiCurrencyFormatter(): void
    {
        $eurRegistry = BlockRendererRegistry::createDefault(
            null,
            null,
            static fn (float $v): string => number_format($v, 2, ',', '.') . ' €'
        );

        $html = $eurRegistry->renderAll([
            new ContentBlockDto('product_offer', [
                'title'         => 'Pantalón Montaria',
                'product_url'   => '/produto/pantalon-montaria',
                'price_brl'     => 19.90,
                'was_price_brl' => 29.90,
            ], 0),
        ]);

        $this->assertStringContainsString('19,90 €', $html);
        $this->assertStringContainsString('29,90 €', $html);
        $this->assertStringNotContainsString('R$', $html);
    }

    public function testTogglePauseHidesOnlyTargetedPostAndPreservesSlugAndPublishedAt(): void
    {
        $id1 = $this->repo->save(new BlogPostDto(
            title: 'Calça Montaria Produto A',
            slug: 'calca-montaria-a',
            type: BlogPostDto::TYPE_ARTICLE,
            blocks: [new ContentBlockDto('paragraph', ['text' => 'Review A'], 0)],
            status: BlogPostDto::STATUS_PUBLISHED,
            publishedAt: '2026-12-10 10:00:00'
        ));
        $id2 = $this->repo->save(new BlogPostDto(
            title: 'Fone Bluetooth Produto B',
            slug: 'fone-bluetooth-b',
            type: BlogPostDto::TYPE_ARTICLE,
            blocks: [new ContentBlockDto('paragraph', ['text' => 'Review B'], 0)],
            status: BlogPostDto::STATUS_PUBLISHED,
            publishedAt: '2026-12-11 10:00:00'
        ));

        $session = $this->createMock(SessionManagerInterface::class);
        $session->method('getCsrfToken')->willReturn('tok_pause_123');
        $admin = new BlogAdminController($this->repo, $session);

        // 1. Pausa apenas o Post #1
        $pauseReq = new Request(request: ['csrf_token' => 'tok_pause_123', 'return_to' => 'list']);
        $pauseResp = $admin->togglePause($pauseReq, $id1);
        $this->assertSame(302, $pauseResp->getStatusCode());

        $post1Paused = $this->repo->findById($id1);
        $post2StillLive = $this->repo->findById($id2);
        $this->assertSame(BlogPostDto::STATUS_PAUSED, $post1Paused?->status);
        $this->assertSame('calca-montaria-a', $post1Paused?->slug);
        $this->assertSame('2026-12-10 10:00:00', $post1Paused?->publishedAt);
        $this->assertSame(BlogPostDto::STATUS_PUBLISHED, $post2StillLive?->status);

        // Apenas Post #2 aparece nos publicados (vitrine / Home / sitemap)
        $published = $this->repo->listPublished();
        $this->assertCount(1, $published);
        $this->assertSame($id2, $published[0]->id);

        // Front retorna 404 para o post pausado, 200 para o outro
        $front = new BlogFrontController($this->repo, $this->registry);
        $this->assertSame(404, $front->showPost(new Request(), 'calca-montaria-a')->getStatusCode());
        $this->assertSame(200, $front->showPost(new Request(), 'fone-bluetooth-b')->getStatusCode());

        // Listagem admin mostra botão Reativar para o pausado e Pausar para o ativo
        $listHtml = $admin->index(new Request())->getContent();
        $this->assertStringContainsString('▶️ Reativar', $listHtml);
        $this->assertStringContainsString('⏸️ Pausar', $listHtml);
        $this->assertStringContainsString('⏸️ Pausado', $listHtml);

        // 2. Reativa o Post #1 após trocar o fornecedor/link
        $reactivateReq = new Request(request: ['csrf_token' => 'tok_pause_123', 'return_to' => 'edit']);
        $reactivateResp = $admin->togglePause($reactivateReq, $id1);
        $this->assertSame(302, $reactivateResp->getStatusCode());
        $this->assertSame(BlogPostDto::STATUS_PUBLISHED, $this->repo->findById($id1)?->status);
        $this->assertSame(200, $front->showPost(new Request(), 'calca-montaria-a')->getStatusCode());
    }

    public function testImageCarouselBlockRendersSwipeableSlidesAndRejectsUnsafeUrls(): void
    {
        $validator = new \DomainSystem\Plugins\domain_blog\Services\ContentBlockValidator();
        $blocks = $validator->validateAndHydrate([[
            'type' => 'image_carousel',
            'data' => [
                'title' => 'Veja as 4 Cores Disponíveis',
                'items' => "https://ae01.alicdn.com/kf/preto.jpg | Cor Preto\n- https://ae01.alicdn.com/kf/marinho.jpg | Cor Azul Marinho\nhttps://ae01.alicdn.com/kf/bordo.jpg",
            ],
        ]]);

        $html = $this->registry->renderAll($blocks);
        $this->assertStringContainsString('dblog-carousel', $html);
        $this->assertStringContainsString('Veja as 4 Cores Disponíveis', $html);
        $this->assertStringContainsString('1 / 3', $html);
        $this->assertStringContainsString('https://ae01.alicdn.com/kf/preto.jpg', $html);
        $this->assertStringContainsString('Cor Preto', $html);
        $this->assertStringContainsString('Cor Azul Marinho', $html);
        $this->assertStringContainsString('loading="lazy"', $html);
        $this->assertStringContainsString('dblog-car-dot', $html);

        $this->expectException(\InvalidArgumentException::class);
        $validator->validateAndHydrate([[
            'type' => 'image_carousel',
            'data' => [
                'items' => "javascript:alert(1) | XSS",
            ],
        ]]);
    }

    public function testDividerBlockRendersVariantsAndRejectsInvalidVariant(): void
    {
        $validator = new \DomainSystem\Plugins\domain_blog\Services\ContentBlockValidator();
        $blocks = $validator->validateAndHydrate([
            ['type' => 'divider', 'data' => ['variant' => 'gold']],
            ['type' => 'divider', 'data' => ['variant' => 'dots']],
        ]);

        $html = $this->registry->renderAll($blocks);
        $this->assertStringContainsString('dblog-divider-gold', $html);
        $this->assertStringContainsString('dblog-divider-dots', $html);

        $this->expectException(\InvalidArgumentException::class);
        $validator->validateAndHydrate([
            ['type' => 'divider', 'data' => ['variant' => 'invalid_style']],
        ]);
    }

    public function testPromptKitIncludesSelectedCategoryCoverImageAndExtraCarouselImages(): void
    {
        $builder = new \DomainSystem\Plugins\domain_blog\Services\BlogPromptKitBuilder();
        $prompt = $builder->buildPrompt(
            [
                'title'       => 'Calça Couro Fake Disco Feminina',
                'product_url' => 'https://rachidd.com/produto/calca-couro-fake',
                'price_brl'   => 119.90,
                'main_image'  => 'https://rachidd.com/uploads/original.jpg',
                'images'      => ['https://rachidd.com/uploads/original.jpg'],
            ],
            'calça couro fake cintura alta',
            ['Geral', 'Moda & Roupas'],
            [
                'selected_category' => 'Moda & Roupas',
                'cover_image_url'   => 'https://rachidd.com/uploads/capa-custom.jpg',
                'extra_images'      => [
                    'https://rachidd.com/uploads/foto-2.jpg',
                    'https://rachidd.com/uploads/foto-3.jpg',
                    'javascript:alert(1)',
                ],
            ]
        );

        $this->assertStringContainsString('Moda & Roupas', $prompt);
        $this->assertStringContainsString('https://rachidd.com/uploads/capa-custom.jpg', $prompt);
        $this->assertStringContainsString('https://rachidd.com/uploads/foto-2.jpg', $prompt);
        $this->assertStringContainsString('https://rachidd.com/uploads/foto-3.jpg', $prompt);
        $this->assertStringNotContainsString('javascript:alert(1)', $prompt);
    }
}
