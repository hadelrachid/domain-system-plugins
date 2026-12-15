<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Contracts;

use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Contrato (OCP/DIP) para Prompts reutilizáveis expostos via MCP (`prompts/list`, `prompts/get`).
 */
interface McpPromptInterface
{
    public function getName(): string;

    public function getDescription(): string;

    public function getRequiredScope(): string;

    /**
     * @return list<array{name: string, description: string, required: bool}>
     */
    public function getArguments(): array;

    /**
     * Retorna a lista de mensagens no formato MCP (`role` + `content`).
     *
     * @param array<string, mixed> $arguments
     * @return list<array{role: string, content: array{type: string, text: string}}>
     */
    public function render(array $arguments, McpAuthContext $context): array;
}
