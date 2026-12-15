<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Contracts;

/**
 * Contrato de trilha de auditoria append-only (JSONL) das chamadas MCP.
 */
interface McpAuditLoggerInterface
{
    public function record(
        string $tokenId,
        string $ip,
        string $method,
        string $target,
        string $status,
        int $latencyMs,
        string $detail = ''
    ): void;

    /**
     * @return list<array<string, mixed>>
     */
    public function readRecent(int $limit = 50): array;
}
