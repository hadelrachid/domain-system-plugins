<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\DTO;

/**
 * Contexto imutável de autenticação e escopos de um token MCP validado.
 */
final class McpAuthContext
{
    /**
     * @param list<string> $scopes
     */
    public function __construct(
        public readonly string $tokenId,
        public readonly string $label,
        public readonly array $scopes,
        public readonly string $clientIp = ''
    ) {
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }
}
