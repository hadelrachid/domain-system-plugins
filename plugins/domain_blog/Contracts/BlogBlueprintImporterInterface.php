<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Contracts;

/**
 * Contrato (SRP/DIP) para importar, decodificar, higienizar e validar bloco a bloco
 * um Blueprint JSON retornado por qualquer IA (Modo Zero-API ou Modo API Direta).
 */
interface BlogBlueprintImporterInterface
{
    /**
     * @param string $rawPayload Texto bruto devolvido pela IA (JSON puro ou cercado por ```json / prosa)
     * @param ?array<string, mixed> $referenceProduct Produto real opcional para blindagem de preço e URL
     * @param array<int, string> $availableCategories Categorias cadastradas no blog
     * @return array{
     *   success: bool,
     *   message: string,
     *   blocks_accepted: int,
     *   blocks_discarded: int,
     *   draft?: array{
     *     title: string,
     *     slug: string,
     *     excerpt: string,
     *     category: string,
     *     cover_image_url: string,
     *     tags: list<string>,
     *     blocks: list<array{type: string, data: array<string, mixed>, position?: int}>
     *   }
     * }
     */
    public function importRawPayload(
        string $rawPayload,
        ?array $referenceProduct = null,
        array $availableCategories = []
    ): array;
}
