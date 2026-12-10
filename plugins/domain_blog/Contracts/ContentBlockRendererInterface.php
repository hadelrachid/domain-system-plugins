<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Contracts;

use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;

/**
 * Contrato de renderização de um tipo de bloco do editor DomainBlog (OCP / SRP).
 * Novos tipos de bloco são adicionados sem modificar o motor central.
 */
interface ContentBlockRendererInterface
{
    public function supports(string $blockType): bool;

    /**
     * Renderiza o bloco em HTML seguro (com escape de dados do usuário).
     *
     * @param array<string, mixed> $context Ex.: ['post_slug' => '...', 'base_url' => '...']
     */
    public function render(ContentBlockDto $block, array $context = []): string;

    /**
     * Extrai opcionalmente dados estruturados Schema.org (ex.: FAQPage) deste bloco.
     *
     * @return ?array<string, mixed>
     */
    public function extractStructuredData(ContentBlockDto $block): ?array;
}
