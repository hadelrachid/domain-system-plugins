<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Contracts;

use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Registro central desacoplado de Tools, Resources e Prompts MCP (OCP).
 */
interface McpRegistryInterface
{
    public function registerTool(McpToolInterface $tool, string $sourcePlugin = 'domain_mcp'): void;

    public function registerResource(McpResourceInterface $resource, string $sourcePlugin = 'domain_mcp'): void;

    public function registerPrompt(McpPromptInterface $prompt, string $sourcePlugin = 'domain_mcp'): void;

    /**
     * @return list<McpToolInterface>
     */
    public function listTools(?McpAuthContext $context = null): array;

    public function findTool(string $name): ?McpToolInterface;

    /**
     * @return list<McpResourceInterface>
     */
    public function listResources(?McpAuthContext $context = null): array;

    public function findResourceByUri(string $uri): ?McpResourceInterface;

    /**
     * @return list<McpPromptInterface>
     */
    public function listPrompts(?McpAuthContext $context = null): array;

    public function findPrompt(string $name): ?McpPromptInterface;

    /**
     * Sumário dos plugues conectados agrupados por plugin de origem.
     *
     * @return array<string, array{tools: list<string>, resources: list<string>, prompts: list<string>}>
     */
    public function getPlugSummary(): array;
}
