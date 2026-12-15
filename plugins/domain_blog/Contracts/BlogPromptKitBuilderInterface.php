<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Contracts;

/**
 * Contrato (SRP/DIP) para montar o Prompt Kit oficial contendo a linguagem
 * da régua de blocos do DomainBlog (`domain_blog.blueprint.v1`).
 *
 * Reutilizado tanto no Modo Zero-API (Copiar & Colar em qualquer IA gratuita)
 * quanto no Modo API Direta (`BlogArticleGeneratorService`).
 */
interface BlogPromptKitBuilderInterface
{
    /**
     * @param ?array<string, mixed> $productContext Dados reais do produto (ou null para artigo livre)
     * @param string $focusPrompt Palavras-chave, tema ou foco editorial opcional
     * @param array<int, string> $availableCategories Categorias cadastradas no blog
     */
    public function buildPrompt(
        ?array $productContext = null,
        string $focusPrompt = '',
        array $availableCategories = []
    ): string;
}
