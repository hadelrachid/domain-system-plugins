<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Contracts;

/**
 * Contrato de limitação de taxa (Rate Limiting) por token MCP.
 */
interface McpRateLimiterInterface
{
    /**
     * @return array{allowed: bool, limit: int, remaining: int, retry_after: int}
     */
    public function consume(string $key): array;
}
