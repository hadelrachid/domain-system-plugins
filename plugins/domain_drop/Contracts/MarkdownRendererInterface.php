<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Contracts;

/**
 * Interface MarkdownRendererInterface
 *
 * Contrato rigoroso para conversão e renderização de Markdown para HTML seguro,
 * com suporte a tabelas técnicas, especificações, listas e prevenção de XSS.
 */
interface MarkdownRendererInterface
{
    /**
     * Converte texto Markdown em HTML seguro e estruturado para o storefront.
     *
     * @param string $markdown Texto bruto em formato Markdown
     * @return string HTML higienizado e formatado para apresentação
     */
    public function render(string $markdown): string;
}
