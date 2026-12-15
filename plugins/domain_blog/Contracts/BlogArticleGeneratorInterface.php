<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Contracts;

/**
 * Contrato (DIP) para geração assistida de rascunhos de artigos do DomainBlog
 * a partir de uma URL de produto da loja, falando a linguagem oficial da régua de blocos.
 */
interface BlogArticleGeneratorInterface
{
    /**
     * Gera um rascunho estruturado (título, slug, resumo, capa, categoria, tags e blocos validados)
     * pronto para ser carregado no editor visual e editado livremente pelo humano.
     *
     * @param string $productUrl   URL completa ou caminho local (/produto/...) do produto
     * @param string $focusPrompt  Instruções ou palavras-chave SEO opcionais do editor humano
     * @param array<int, string> $availableCategories Categorias cadastradas no blog
     * @return array{
     *   success: bool,
     *   engine: string,
     *   message: string,
     *   draft?: array{
     *     title: string,
     *     slug: string,
     *     excerpt: string,
     *     category: string,
     *     cover_image_url: string,
     *     tags: list<string>,
     *     blocks: list<array{type: string, data: array<string, mixed>}>
     *   }
     * }
     */
    public function generateFromProductUrl(
        string $productUrl,
        string $focusPrompt = '',
        array $availableCategories = []
    ): array;
}
