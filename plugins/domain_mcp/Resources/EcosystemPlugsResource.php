<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Resources;

use DomainSystem\Plugins\domain_mcp\Contracts\McpRegistryInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpResourceInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Resource nativo do DomainMCP que expõe os plugues conectados no ecossistema.
 */
final class EcosystemPlugsResource implements McpResourceInterface
{
    public const URI = 'domainsystem://ecosystem/plugs';

    public function __construct(
        private readonly McpRegistryInterface $registry
    ) {
    }

    public function getUri(): string
    {
        return self::URI;
    }

    public function getName(): string
    {
        return 'DomainSystem Ecosystem Plugs';
    }

    public function getDescription(): string
    {
        return 'Lista os plugins conectados ao servidor MCP e suas Tools, Resources e Prompts ativos.';
    }

    public function getMimeType(): string
    {
        return 'application/json';
    }

    public function getRequiredScope(): string
    {
        return 'ecosystem:read';
    }

    public function matchesUri(string $uri): bool
    {
        return trim($uri) === self::URI;
    }

    public function read(string $uri, McpAuthContext $context): string
    {
        $payload = [
            'server'          => 'DomainSystem MCP',
            'protocol'        => '2025-03-26',
            'granted_scopes'  => $context->scopes,
            'connected_plugs' => $this->registry->getPlugSummary(),
            'hard_deny_rules' => [
                'no_auto_pay_or_supplier_orders',
                'no_payment_refunds',
                'no_admin_user_or_secret_mutations',
                'no_plugin_install_or_toggle',
                'draft_or_preview_only_content_creation',
            ],
        ];

        return (string)json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
