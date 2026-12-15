<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Contracts;

use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;

/**
 * Contrato de persistência e verificação segura (SHA-256) de tokens MCP.
 */
interface McpTokenStoreInterface
{
    /**
     * @param list<string> $scopes
     * @return array{id: string, label: string, token: string, scopes: list<string>, created_at: string, expires_at: ?string}
     */
    public function createToken(string $label, array $scopes, ?int $expiresInDays = null): array;

    /**
     * Verifica um Bearer token bruto via hash SHA-256 em tempo constante.
     */
    public function verifyToken(string $rawToken, string $clientIp = ''): ?McpAuthContext;

    public function revokeToken(string $tokenId): bool;

    /**
     * Lista metadados de todos os tokens (sem jamais expor o token bruto ou o hash).
     *
     * @return list<array{id: string, label: string, scopes: list<string>, created_at: string, expires_at: ?string, revoked: bool}>
     */
    public function listTokens(): array;

    /**
     * @return array<string, string> Mapa escopo => descrição humana
     */
    public function getAvailableScopes(): array;
}
