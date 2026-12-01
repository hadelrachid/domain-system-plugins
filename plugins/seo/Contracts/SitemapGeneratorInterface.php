<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Contracts;

/**
 * Contrato para geração de Sitemap XML 0.9 válido e seguro (SRP).
 */
interface SitemapGeneratorInterface
{
    public const MAX_URLS = 50000;

    /**
     * Gera um documento XML Sitemap 0.9 a partir de entradas normalizadas.
     *
     * Cada entrada suporta:
     * - loc (string, obrigatório, URL absoluta http/https)
     * - lastmod (string, opcional, YYYY-MM-DD ou ISO 8601)
     * - changefreq (string, opcional: always|hourly|daily|weekly|monthly|yearly|never)
     * - priority (string|float, opcional: 0.0 a 1.0)
     *
     * @param array<int, array<string, mixed>> $entries
     */
    public function generateXml(array $entries): string;
}
