<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\tests;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Plugins\domain_blog\Blocks\BlockRendererRegistry;
use DomainSystem\Plugins\domain_blog\Controllers\BlogAdminController;
use DomainSystem\Plugins\domain_blog\Controllers\BlogFrontController;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;
use DomainSystem\Plugins\domain_blog\Repositories\PdoBlogPostRepository;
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
                'product_url'   => 'https://rachidd.com/produto/kit-meias',
                'price_brl'     => 49.90,
                'was_price_brl' => 69.90,
                'cta_label'     => 'Comprar na RachidD.com',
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
            ['type' => 'cta_banner', 'data' => ['title' => 'Oferta Relâmpago', 'cta_url' => 'https://rachidd.com/loja'], 'position' => 0],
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
        $resp = $front->showLandingPage(new Request(), 'campanha-meias-inverno');
        $this->assertSame(200, $resp->getStatusCode());
        $body = $resp->getContent();
        $this->assertStringContainsString('Campanha Meias Inverno', $body);
        $this->assertStringContainsString('utm_source=blog', $body);
        $this->assertStringContainsString('"@type":"WebPage"', $body);
        $this->assertStringContainsString('<link rel="canonical"', $body);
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
        $catRepo = new \DomainSystem\Plugins\domain_blog\Repositories\PdoBlogCategoryRepository($this->pdo, false);
        $catId = $catRepo->save(new \DomainSystem\Plugins\domain_blog\DTO\BlogCategoryDto(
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

        $calc = new \DomainSystem\Plugins\domain_blog\Services\BlogReadingTimeCalculator();
        $post1 = $this->repo->findById($id1);
        $this->assertNotNull($post1);
        $this->assertGreaterThanOrEqual(2, $calc->estimateMinutes($post1));
        $this->assertSame('10/12/2026 às 18:30', $calc->formatPublishedBr($post1->publishedAt));

        $front = new BlogFrontController($this->repo, $this->registry, $catRepo, $calc);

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
}
