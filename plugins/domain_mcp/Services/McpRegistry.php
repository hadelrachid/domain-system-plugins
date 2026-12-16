<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Services;

use DomainSystem\Plugins\domain_mcp\Contracts\McpPromptInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpRegistryInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpResourceInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpToolInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;
use LogicException;

/**
 * Registro central desacoplado de primitivas MCP (Tools, Resources, Prompts).
 * Rejeita duplicidades explícitas para garantir determinismo entre plugins.
 */
final class McpRegistry implements McpRegistryInterface
{
    /** @var array<string, McpToolInterface> */
    private array $tools = [];

    /** @var array<string, McpResourceInterface> */
    private array $resources = [];

    /** @var array<string, McpPromptInterface> */
    private array $prompts = [];

    /** @var array<string, array{tools: list<string>, resources: list<string>, prompts: list<string>}> */
    private array $plugSummary = [];

    public function registerTool(McpToolInterface $tool, string $sourcePlugin = 'domain_mcp'): void
    {
        $name = trim($tool->getName());
        if ($name === '') {
            throw new LogicException('MCP Tool name cannot be empty.');
        }
        if (isset($this->tools[$name])) {
            throw new LogicException("MCP Tool already registered: {$name}");
        }
        $this->tools[$name] = $tool;
        $this->recordPlug($sourcePlugin, 'tools', $name);
    }

    public function registerResource(McpResourceInterface $resource, string $sourcePlugin = 'domain_mcp'): void
    {
        $uri = trim($resource->getUri());
        if ($uri === '') {
            throw new LogicException('MCP Resource URI cannot be empty.');
        }
        if (isset($this->resources[$uri])) {
            throw new LogicException("MCP Resource already registered: {$uri}");
        }
        $this->resources[$uri] = $resource;
        $this->recordPlug($sourcePlugin, 'resources', $uri);
    }

    public function registerPrompt(McpPromptInterface $prompt, string $sourcePlugin = 'domain_mcp'): void
    {
        $name = trim($prompt->getName());
        if ($name === '') {
            throw new LogicException('MCP Prompt name cannot be empty.');
        }
        if (isset($this->prompts[$name])) {
            throw new LogicException("MCP Prompt already registered: {$name}");
        }
        $this->prompts[$name] = $prompt;
        $this->recordPlug($sourcePlugin, 'prompts', $name);
    }

    public function listTools(?McpAuthContext $context = null): array
    {
        $result = [];
        foreach ($this->tools as $tool) {
            if ($context !== null && !$context->hasScope($tool->getRequiredScope())) {
                continue;
            }
            $result[] = $tool;
        }
        return $result;
    }

    public function findTool(string $name): ?McpToolInterface
    {
        return $this->tools[trim($name)] ?? null;
    }

    public function listResources(?McpAuthContext $context = null): array
    {
        $result = [];
        foreach ($this->resources as $resource) {
            if ($context !== null && !$context->hasScope($resource->getRequiredScope())) {
                continue;
            }
            $result[] = $resource;
        }
        return $result;
    }

    public function findResourceByUri(string $uri): ?McpResourceInterface
    {
        $clean = trim($uri);
        if (isset($this->resources[$clean]) && !str_contains($clean, '{')) {
            return $this->resources[$clean];
        }
        foreach ($this->resources as $resource) {
            if ($resource->matchesUri($clean)) {
                return $resource;
            }
        }
        return null;
    }

    public function listPrompts(?McpAuthContext $context = null): array
    {
        $result = [];
        foreach ($this->prompts as $prompt) {
            if ($context !== null && !$context->hasScope($prompt->getRequiredScope())) {
                continue;
            }
            $result[] = $prompt;
        }
        return $result;
    }

    public function findPrompt(string $name): ?McpPromptInterface
    {
        return $this->prompts[trim($name)] ?? null;
    }

    public function getPlugSummary(): array
    {
        return $this->plugSummary;
    }

    private function recordPlug(string $plugin, string $bucket, string $identifier): void
    {
        $key = trim($plugin) !== '' ? trim($plugin) : 'domain_mcp';
        if (!isset($this->plugSummary[$key])) {
            $this->plugSummary[$key] = [
                'tools'     => [],
                'resources' => [],
                'prompts'   => [],
            ];
        }
        $this->plugSummary[$key][$bucket][] = $identifier;
    }
}
