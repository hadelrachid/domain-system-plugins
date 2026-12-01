<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Contracts;

/**
 * Contrato para geração dinâmica de robots.txt inteligente (SRP).
 */
interface RobotsTxtGeneratorInterface
{
    /**
     * Gera o conteúdo do arquivo robots.txt com diretivas de bloqueio
     * de rotas privadas e referência automática ao Sitemap XML.
     *
     * @param string $baseUrl URL pública base (ex: https://rachidd.xyz)
     * @param array<int, string> $disallowPaths Caminhos adicionais a bloquear
     */
    public function generate(string $baseUrl, array $disallowPaths = []): string;
}
