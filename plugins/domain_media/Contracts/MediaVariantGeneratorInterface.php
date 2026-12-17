<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Contracts;

/**
 * Contrato para geração de variantes redimensionadas (`thumb` 160x160 e `gallery` 800x800) em WebP.
 */
interface MediaVariantGeneratorInterface
{
    /**
     * Gera as variantes otimizadas a partir do binário validado.
     * Se GD/WebP não estiver disponível ou se for GIF animado, retorna fallback seguro com o binário original.
     *
     * @return array{
     *   original: array{body: string, ext: string, mime: string},
     *   gallery:  array{body: string, ext: string, mime: string},
     *   thumb:    array{body: string, ext: string, mime: string},
     *   resized:  bool
     * }
     */
    public function generateVariants(string $binary, string $mime): array;
}
