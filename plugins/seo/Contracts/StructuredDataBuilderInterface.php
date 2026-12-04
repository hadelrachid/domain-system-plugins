<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Contracts;

/**
 * Contrato para construção e serialização segura de Rich Snippets JSON-LD / Schema.org (SRP).
 */
interface StructuredDataBuilderInterface
{
    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function buildProduct(array $data): array;

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function buildCourse(array $data): array;

    /**
     * @param array<int, array{name: string, url?: string}> $items
     * @return array<string, mixed>
     */
    public function buildBreadcrumb(array $items): array;

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function buildOrganization(array $data): array;

    /**
     * Constrói o schema WebSite com SearchAction opcional para sitelinks de busca no Google.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function buildWebSite(array $data): array;

    /**
     * Serializa um ou mais schemas em blocos <script type="application/ld+json">
     * imunes a quebra de tag e XSS (JSON_HEX_TAG).
     *
     * @param array<int, array<string, mixed>> $schemas
     */
    public function renderScripts(array $schemas): string;
}
