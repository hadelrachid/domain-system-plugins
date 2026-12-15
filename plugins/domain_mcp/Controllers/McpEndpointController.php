<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\JsonResponse;
use DomainSystem\Plugins\domain_mcp\Contracts\McpAuditLoggerInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpRateLimiterInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpTokenStoreInterface;
use DomainSystem\Plugins\domain_mcp\Services\McpJsonRpcDispatcher;

/**
 * Endpoint HTTP Streamable MCP (`POST /api/mcp` — JSON-RPC 2.0).
 * Autenticado estritamente via `Authorization: Bearer dsmcp_...` (sem cookie/sessão web).
 */
final class McpEndpointController
{
    public const MAX_PAYLOAD_BYTES = 524288; // 512 KB

    public function __construct(
        private readonly McpTokenStoreInterface $tokenStore,
        private readonly McpRateLimiterInterface $rateLimiter,
        private readonly McpJsonRpcDispatcher $dispatcher,
        private readonly McpAuditLoggerInterface $auditLogger
    ) {
    }

    public function methodNotAllowed(Request $request): ResponseInterface
    {
        return new JsonResponse([
            'jsonrpc' => '2.0',
            'id'      => null,
            'error'   => [
                'code'    => -32600,
                'message' => 'Use POST /api/mcp com Content-Type: application/json e Authorization: Bearer dsmcp_...',
            ],
        ], 405, ['Allow' => 'POST']);
    }

    public function handle(Request $request): ResponseInterface
    {
        $started = microtime(true);
        $clientIp = $this->resolveClientIp($request);

        $rawBody = $request->rawBody();
        if (strlen($rawBody) > self::MAX_PAYLOAD_BYTES) {
            $this->auditLogger->record('anonymous', $clientIp, 'http', '/api/mcp', 'denied', $this->elapsedMs($started), 'Payload exceeds 512KB');
            return new JsonResponse([
                'jsonrpc' => '2.0',
                'id'      => null,
                'error'   => [
                    'code'    => -32013,
                    'message' => 'Payload excede o limite máximo de 512 KB.',
                ],
            ], 413);
        }

        $bearer = $this->extractBearerToken($request);
        if ($bearer === '') {
            $this->auditLogger->record('anonymous', $clientIp, 'auth', '/api/mcp', 'denied', $this->elapsedMs($started), 'Missing Bearer token');
            return new JsonResponse([
                'jsonrpc' => '2.0',
                'id'      => null,
                'error'   => [
                    'code'    => -32001,
                    'message' => 'Autenticação obrigatória: envie Authorization: Bearer dsmcp_...',
                ],
            ], 401, ['WWW-Authenticate' => 'Bearer realm="DomainSystem MCP"']);
        }

        $authContext = $this->tokenStore->verifyToken($bearer, $clientIp);
        if ($authContext === null) {
            $this->auditLogger->record('invalid', $clientIp, 'auth', '/api/mcp', 'denied', $this->elapsedMs($started), 'Invalid, revoked or expired token');
            return new JsonResponse([
                'jsonrpc' => '2.0',
                'id'      => null,
                'error'   => [
                    'code'    => -32001,
                    'message' => 'Token MCP inválido, revogado ou expirado.',
                ],
            ], 401, ['WWW-Authenticate' => 'Bearer realm="DomainSystem MCP"']);
        }

        $rate = $this->rateLimiter->consume($authContext->tokenId);
        $rateHeaders = [
            'X-RateLimit-Limit'     => (string)$rate['limit'],
            'X-RateLimit-Remaining' => (string)$rate['remaining'],
        ];
        if (!$rate['allowed']) {
            $rateHeaders['Retry-After'] = (string)$rate['retry_after'];
            $this->auditLogger->record($authContext->tokenId, $clientIp, 'rate_limit', '/api/mcp', 'denied', $this->elapsedMs($started), 'Rate limit exceeded');
            return new JsonResponse([
                'jsonrpc' => '2.0',
                'id'      => null,
                'error'   => [
                    'code'    => -32029,
                    'message' => 'Limite de requisições excedido. Tente novamente em ' . $rate['retry_after'] . 's.',
                ],
            ], 429, $rateHeaders);
        }

        $decoded = $request->json();
        if ($decoded === [] && trim($rawBody) !== '') {
            $parsed = json_decode($rawBody, true);
            if (!is_array($parsed)) {
                $this->auditLogger->record($authContext->tokenId, $clientIp, 'parse', '/api/mcp', 'error', $this->elapsedMs($started), 'Invalid JSON');
                return new JsonResponse([
                    'jsonrpc' => '2.0',
                    'id'      => null,
                    'error'   => [
                        'code'    => -32700,
                        'message' => 'Parse error: JSON inválido no corpo da requisição.',
                    ],
                ], 400, $rateHeaders);
            }
            $decoded = $parsed;
        }

        if ($decoded === []) {
            $this->auditLogger->record($authContext->tokenId, $clientIp, 'parse', '/api/mcp', 'error', $this->elapsedMs($started), 'Empty body');
            return new JsonResponse([
                'jsonrpc' => '2.0',
                'id'      => null,
                'error'   => [
                    'code'    => -32700,
                    'message' => 'Parse error: corpo JSON-RPC vazio.',
                ],
            ], 400, $rateHeaders);
        }

        $result = $this->dispatcher->dispatch($decoded, $authContext);
        if ($result['body'] === null) {
            return new Response('', $result['http_status'], $rateHeaders);
        }

        return new JsonResponse($result['body'], $result['http_status'], $rateHeaders);
    }

    private function extractBearerToken(Request $request): string
    {
        $candidates = [
            $request->header('Authorization'),
            $request->server['HTTP_AUTHORIZATION'] ?? null,
            $request->server['REDIRECT_HTTP_AUTHORIZATION'] ?? null,
            $_SERVER['HTTP_AUTHORIZATION'] ?? null,
            $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null,
        ];

        foreach ($candidates as $header) {
            if (!is_string($header) || trim($header) === '') {
                continue;
            }
            if (preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $header, $m)) {
                return trim($m[1]);
            }
        }
        return '';
    }

    private function resolveClientIp(Request $request): string
    {
        $ip = $request->server['REMOTE_ADDR'] ?? ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        return is_string($ip) && trim($ip) !== '' ? trim($ip) : 'unknown';
    }

    private function elapsedMs(float $started): int
    {
        return (int)round((microtime(true) - $started) * 1000);
    }
}
