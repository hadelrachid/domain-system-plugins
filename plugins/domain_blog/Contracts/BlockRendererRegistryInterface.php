<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Contracts;

use DomainSystem\Plugins\domain_blog\DTO\ContentBlockDto;

/**
 * Contrato do registro central de renderizadores de blocos (DIP / OCP).
 */
interface BlockRendererRegistryInterface
{
    public function register(ContentBlockRendererInterface $renderer): void;

    /**
     * @param list<ContentBlockDto> $blocks
     * @param array<string, mixed> $context
     */
    public function renderAll(array $blocks, array $context = []): string;

    /**
     * @param list<ContentBlockDto> $blocks
     * @return list<array<string, mixed>>
     */
    public function collectJsonLd(array $blocks): array;
}
