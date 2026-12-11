<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Contracts;

/**
 * Contrato de sanitização e renderização de estilos tipados e formatação inline segura
 * para os blocos do DomainBlog (SRP / DIP / Anti-CSS-Injection).
 */
interface BlockStyleRendererInterface
{
    /**
     * Converte propriedades de estilo validadas em atributo CSS inline seguro (sem `style=""` se vazio).
     *
     * @param array<string, mixed> $style
     */
    public function buildInlineStyle(array $style): string;

    /**
     * Escapa 100% HTML e aplica formatação inline segura (**negrito**, *itálico*, ==marca-texto==, [link](url)).
     */
    public function formatRichInlineText(string $plainText): string;
}
