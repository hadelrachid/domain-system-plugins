<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Mcp;

use DomainSystem\Plugins\domain_mcp\Contracts\McpPromptInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Prompt MCP reutilizável para geração de review fundo de funil (BOFU) com SEO.
 */
final class WriteProductReviewBofuPrompt implements McpPromptInterface
{
    public function getName(): string
    {
        return 'write_product_review_bofu';
    }

    public function getDescription(): string
    {
        return 'Guia passo a passo para ler um produto real do catálogo, respeitar o schema de blocos do DomainBlog e criar um rascunho BOFU de alta conversão.';
    }

    public function getRequiredScope(): string
    {
        return 'blog:read';
    }

    public function getArguments(): array
    {
        return [
            [
                'name'        => 'product_slug',
                'description' => 'Slug do produto no catálogo (ex.: calca-feminina-montaria-8409)',
                'required'    => true,
            ],
            [
                'name'        => 'focus_keywords',
                'description' => 'Palavras-chave SEO de fundo de funil opcionais',
                'required'    => false,
            ],
        ];
    }

    public function render(array $arguments, McpAuthContext $context): array
    {
        $rawSlug = is_string($arguments['product_slug'] ?? null) ? trim($arguments['product_slug']) : '';
        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', $rawSlug) ?: '';
        $rawKeywords = is_string($arguments['focus_keywords'] ?? null) ? trim($arguments['focus_keywords']) : '';
        $keywords = mb_substr(trim(preg_replace('/[\r\n\t\0]+/', ' ', $rawKeywords) ?: ''), 0, 180, 'UTF-8');

        $productRef = $slug !== ''
            ? "Leia o resource `domainsystem://catalog/product/{$slug}` (ou chame `catalog_get_product`) para obter preço real, fotos reais e especificações."
            : "Chame `catalog_list_products` para escolher um produto publicado e depois `catalog_get_product` para obter preço real, fotos reais e especificações.";

        $text = "Você é um especialista em SEO e Copywriting Fundo de Funil (BOFU) do DomainSystem.\n"
            . "1. {$productRef}\n"
            . "2. Leia `domainsystem://blog/block-schema` e `domainsystem://blog/categories`.\n"
            . "3. Monte um artigo completo no schema `domain_blog.blueprint.v1` usando blocos variados (`heading`, `paragraph`, `image_carousel`, `table`, `pros_cons`, `product_offer`, `faq`, `cta_banner`).\n"
            . ($keywords !== '' ? "4. Palavras-chave foco: {$keywords}\n" : '')
            . "5. Salve o artigo chamando a tool `blog_create_draft` passando também `product_url` para blindagem automática de preço e link.";

        return [
            [
                'role'    => 'user',
                'content' => [
                    'type' => 'text',
                    'text' => $text,
                ],
            ],
        ];
    }
}
