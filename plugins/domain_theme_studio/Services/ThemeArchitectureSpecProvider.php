<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_theme_studio\Services;

/**
 * Expõe à IA o mapa vivo de arquitetura de temas, peças LEGO disponíveis,
 * plugins ativos conectados ao MySQL e regras obrigatórias de responsividade (Mobile + Desktop).
 */
final class ThemeArchitectureSpecProvider
{
    public const BLUEPRINT_SCHEMA = 'domain_theme.blueprint.v1';

    private string $rootDir;

    public function __construct(?string $rootDir = null)
    {
        $this->rootDir = rtrim(str_replace('\\', '/', $rootDir ?? (defined('DOMAIN_SYSTEM_ROOT') ? (string)DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4))), '/');
    }

    /**
     * @return array<string, mixed>
     */
    public function getSpec(): array
    {
        return [
            'schema'            => self::BLUEPRINT_SCHEMA,
            'active_plugins'    => $this->detectInstalledPlugins(),
            'workflow'          => [
                '1. Leia esta especificação para conhecer as peças LEGO e plugins disponíveis no servidor.',
                '2. Use `theme_build_from_blueprint` para compilar um tema completo (Header + Footer + Home + CSS Mobile-First + JS) em 1 chamada.',
                '3. Opcionalmente refine CSS/templates específicos com `theme_write_file` (respeitando o PHP Token Guard).',
                '4. Execute `theme_validate_and_preview` para validar sintaxe, responsividade e obter o link de preview no Cockpit.',
                '5. A ativação final em produção é SEMPRE humana no painel /admin/themes.',
            ],
            'lego_catalog'      => [
                'header_variants' => [
                    'store'     => 'Header de e-commerce com logo, menu responsivo (hambúrguer no mobile), busca e atalho de carrinho/conta.',
                    'editorial' => 'Header de blog/revista com logo, categorias de artigos e botão de busca.',
                    'delivery'  => 'Header para pizzaria/restaurante/negócio local com badge de horário, menu e botão de pedido/WhatsApp.',
                    'minimal'   => 'Header limpo para portfólio, clínica, consultoria ou landing page.',
                ],
                'footer_variants' => [
                    'columns'        => 'Rodapé institucional em 3 colunas (Marca, Navegação, Contato/Redes Sociais).',
                    'local_business' => 'Rodapé focado em endereço físico, horário de funcionamento, WhatsApp e redes sociais.',
                    'minimal'        => 'Rodapé compacto em 1 linha com copyright e links essenciais.',
                ],
                'sections'        => [
                    'hero_banner'   => ['title' => 'string', 'subtitle' => 'string', 'badge' => 'string', 'cta_label' => 'string', 'cta_url' => 'string', 'secondary_cta_label' => 'string', 'secondary_cta_url' => 'string', 'image_url' => 'string'],
                    'product_grid'  => ['title' => 'string', 'subtitle' => 'string', 'limit' => '1..24', 'cta_label' => 'string (conecta automaticamente ao MySQL do DomainDrop via $homeData[products])'],
                    'blog_magazine' => ['title' => 'string', 'subtitle' => 'string', 'limit' => '1..12 (conecta automaticamente ao MySQL do DomainBlog via $homeData[blog_posts])'],
                    'menu_cardapio' => ['title' => 'string', 'subtitle' => 'string', 'whatsapp_number' => 'string', 'categories' => [['name' => 'string', 'items' => [['name' => 'string', 'description' => 'string', 'price' => 'string', 'badge' => 'string', 'image_url' => 'string']]]]],
                    'features_grid' => ['title' => 'string', 'subtitle' => 'string', 'items' => [['icon' => 'emoji', 'title' => 'string', 'description' => 'string']]],
                    'pricing_table' => ['title' => 'string', 'subtitle' => 'string', 'plans' => [['name' => 'string', 'price' => 'string', 'period' => 'string', 'featured' => 'bool', 'features' => ['string'], 'cta_label' => 'string', 'cta_url' => 'string']]],
                    'testimonials'  => ['title' => 'string', 'items' => [['author' => 'string', 'role' => 'string', 'rating' => '1..5', 'text' => 'string']]],
                    'faq_accordion' => ['title' => 'string', 'items' => [['q' => 'string', 'a' => 'string']]],
                    'cta_banner'    => ['title' => 'string', 'subtitle' => 'string', 'cta_label' => 'string', 'cta_url' => 'string'],
                    'contact_info'  => ['title' => 'string', 'address' => 'string', 'hours' => 'string', 'phone' => 'string', 'whatsapp' => 'string', 'email' => 'string'],
                    'custom_html'   => ['title' => 'string', 'html' => 'HTML+CSS seguro (sem PHP, sem <script>, sem on*)'],
                ],
            ],
            'design_tokens'     => [
                'mode'       => 'light|dark',
                'primary'    => '#hex (ex: #2563eb)',
                'accent'     => '#hex (ex: #f59e0b)',
                'bg'         => '#hex (fundo principal)',
                'surface'    => '#hex (fundo de cards)',
                'text'       => '#hex (cor do texto principal)',
                'muted'      => '#hex (cor de texto secundário)',
                'radius'     => 'ex: 12px',
                'font_family'=> 'ex: system-ui, -apple-system, Segoe UI, Roboto, sans-serif',
            ],
            'mysql_data_contracts' => [
                '$layoutData["brand"]'               => 'Nome da marca, logo, cores e redes sociais (Store Customizer)',
                '$layoutData["visible_departments"]' => 'Departamentos ativos da loja (DomainDrop)',
                '$homeData["products"]'              => 'Lista de produtos publicados do MySQL (DomainDrop)',
                '$homeData["blog_posts"]'            => 'Últimos artigos publicados do MySQL (DomainBlog)',
                '$seo'                               => 'Objeto SeoManager para renderMetaTags() / renderCssTags() / renderJsTags()',
            ],
            'responsive_rules'  => [
                'Mobile-First obrigatório (breakpoints 480px, 768px, 1024px, 1280px).',
                'Menu hambúrguer acessível no mobile (aria-expanded, foco visível).',
                'Imagens fluidas (max-width: 100%; height: auto) e overflow-x: clip no body.',
                'Respeitar prefers-reduced-motion em animações de cards.',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private function detectInstalledPlugins(): array
    {
        $pluginsDir = $this->rootDir . '/src/Plugins';
        if (!is_dir($pluginsDir)) {
            return [];
        }
        $list = [];
        foreach (glob($pluginsDir . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (is_file($dir . '/plugin.json')) {
                $list[] = basename($dir);
            }
        }
        sort($list);
        return $list;
    }
}
