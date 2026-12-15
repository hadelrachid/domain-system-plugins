<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Contracts;

use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Contrato (OCP/DIP) para qualquer Tool registrada no servidor MCP do DomainSystem.
 */
interface McpToolInterface
{
    public function getName(): string;

    public function getDescription(): string;

    public function getRequiredScope(): string;

    /**
     * JSON Schema (Draft 2020-12 / MCP inputSchema) descrevendo os argumentos da Tool.
     *
     * @return array<string, mixed>
     */
    public function getInputSchema(): array;

    /**
     * Executa a Tool com argumentos validados e contexto autenticado.
     *
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function execute(array $arguments, McpAuthContext $context): array;
}
