<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Contracts;

use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Contrato (OCP/DIP) para qualquer Resource (somente leitura) exposto via MCP.
 * Suporta URIs exatas (ex.: domainsystem://blog/block-schema) ou templates (ex.: domainsystem://catalog/product/{slug}).
 */
interface McpResourceInterface
{
    public function getUri(): string;

    public function getName(): string;

    public function getDescription(): string;

    public function getMimeType(): string;

    public function getRequiredScope(): string;

    /**
     * Indica se esta instância atende a URI solicitada.
     */
    public function matchesUri(string $uri): bool;

    /**
     * Lê o conteúdo textual (ex.: JSON) para a URI solicitada.
     */
    public function read(string $uri, McpAuthContext $context): string;
}
