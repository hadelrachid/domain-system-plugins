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
 * Autenticado estritamente via `Authorization: Bearer` (sem cookie/sessão web),
 * com respostas OWASP silenciosas (sem vazar formato de token) e rate limit pré-auth por IP.
 */
final class McpEndpointController
{
    public const MAX_PAYLOAD_BYTES = 524288; // 512 KB
    public const MAX_BATCH_SIZE = 20;
    public const PRE_AUTH_IP_LIMIT = 30;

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
                'message' => 'Method Not Allowed',
            ],
        ], 405, ['Allow' => 'POST']);
    }

    /**
     * Cartão público de descoberta MCP (`GET /.well-known/mcp/server-card.json`).
     * Não expõe segredos, tokens ou dados privados; anuncia endpoint, protocolo e capacidades.
     */
    public function serverCard(Request $request): ResponseInterface
    {
        $baseUrl = '';
        if (defined('BASE_URL') && trim((string)BASE_URL) !== '' && preg_match('#^https?://#i', trim((string)BASE_URL))) {
            $baseUrl = rtrim(trim((string)BASE_URL), '/');
        } else {
            $host = trim((string)($request->server['HTTP_HOST'] ?? $request->server['SERVER_NAME'] ?? 'localhost'));
            if (!preg_match('/^[a-z0-9.\-:\[\]]+$/i', $host)) {
                $host = 'localhost';
            }
            $https = (!empty($request->server['HTTPS']) && strtolower((string)$request->server['HTTPS']) !== 'off')
                || ((string)($request->server['SERVER_PORT'] ?? '') === '443')
                || (strtolower((string)($request->server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
            $baseUrl = ($https ? 'https' : 'http') . '://' . $host;
        }

        return new JsonResponse([
            'serverInfo' => [
                'name'    => 'DomainSystem MCP Server',
                'version' => '1.1.2',
            ],
            'protocolVersion' => '2025-03-26',
            'transport' => [
                'type'     => 'streamable-http',
                'endpoint' => $baseUrl . '/api/mcp',
            ],
            'authentication' => [
                'type'        => 'bearer',
                'description' => 'Scoped SHA-256 Bearer tokens issued via DomainSystem CockPit (/admin/mcp).',
            ],
            'capabilities' => [
                'tools'     => true,
                'resources' => true,
                'prompts'   => false,
            ],
            'documentation' => $baseUrl . '/llms.txt',
        ], 200, [
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function handle(Request $request): ResponseInterface
    {
        $started = microtime(true);
        $clientIp = $this->resolveClientIp($request);

        $rawBody = $request->rawBody();
        if (strlen($rawBody) > self::MAX_PAYLOAD_BYTES) {
            $this->recordPreAuthDenied($clientIp, 'http', 'Payload exceeds 512KB', $started);
            return new JsonResponse([
                'jsonrpc' => '2.0',
                'id'      => null,
                'error'   => [
                    'code'    => -32013,
                    'message' => 'Payload Too Large',
                ],
            ], 413);
        }

        $bearer = $this->extractBearerToken($request);
        if ($bearer === '') {
            if (!$this->consumePreAuthIpBucket($clientIp, $started)) {
                return $this->rateLimitedResponse(60, self::PRE_AUTH_IP_LIMIT);
            }
            $this->auditLogger->record('anonymous', $clientIp, 'auth', '/api/mcp', 'denied', $this->elapsedMs($started), 'Missing Bearer token');
            return new JsonResponse([
                'jsonrpc' => '2.0',
                'id'      => null,
                'error'   => [
                    'code'    => -32001,
                    'message' => 'Unauthorized',
                ],
            ], 401, ['WWW-Authenticate' => 'Bearer realm="MCP"']);
        }

        $authContext = $this->tokenStore->verifyToken($bearer, $clientIp);
        if ($authContext === null) {
            if (!$this->consumePreAuthIpBucket($clientIp, $started)) {
                return $this->rateLimitedResponse(60, self::PRE_AUTH_IP_LIMIT);
            }
            $this->auditLogger->record('invalid', $clientIp, 'auth', '/api/mcp', 'denied', $this->elapsedMs($started), 'Invalid, revoked or expired token');
            return new JsonResponse([
                'jsonrpc' => '2.0',
                'id'      => null,
                'error'   => [
                    'code'    => -32001,
                    'message' => 'Unauthorized',
                ],
            ], 401, ['WWW-Authenticate' => 'Bearer realm="MCP"']);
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
                    'message' => 'Too Many Requests',
                ],
            ], 429, $rateHeaders);
        }

        $decoded = $request->json();
        if ($decoded === [] && trim($rawBody) !== '') {
            $parsed = json_decode($rawBody, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $this->auditLogger->record($authContext->tokenId, $clientIp, 'parse', '/api/mcp', 'error', $this->elapsedMs($started), 'Invalid JSON');
                return new JsonResponse([
                    'jsonrpc' => '2.0',
                    'id'      => null,
                    'error'   => [
                        'code'    => -32700,
                        'message' => 'Parse error',
                    ],
                ], 400, $rateHeaders);
            }
            if (!is_array($parsed)) {
                return new JsonResponse([
                    'jsonrpc' => '2.0',
                    'id'      => null,
                    'error'   => [
                        'code'    => -32600,
                        'message' => 'Invalid Request',
                    ],
                ], 400, $rateHeaders);
            }
            $decoded = $parsed;
        }

        if ($decoded === []) {
            $isEmptyArray = trim($rawBody) === '[]';
            $this->auditLogger->record($authContext->tokenId, $clientIp, 'parse', '/api/mcp', 'error', $this->elapsedMs($started), $isEmptyArray ? 'Empty batch' : 'Empty body');
            return new JsonResponse([
                'jsonrpc' => '2.0',
                'id'      => null,
                'error'   => [
                    'code'    => $isEmptyArray ? -32600 : -32700,
                    'message' => $isEmptyArray ? 'Invalid Request' : 'Parse error',
                ],
            ], 400, $rateHeaders);
        }

        // Suporte a JSON-RPC 2.0 Batch (MCP 2025-03-26) com teto de 20 itens
        if (array_is_list($decoded)) {
            if (count($decoded) > self::MAX_BATCH_SIZE) {
                return new JsonResponse([
                    'jsonrpc' => '2.0',
                    'id'      => null,
                    'error'   => [
                        'code'    => -32600,
                        'message' => 'Batch limit exceeded (max ' . self::MAX_BATCH_SIZE . ').',
                    ],
                ], 400, $rateHeaders);
            }
            $batchResponses = [];
            foreach ($decoded as $idx => $item) {
                if ($idx > 0) {
                    $subRate = $this->rateLimiter->consume($authContext->tokenId);
                    $rateHeaders['X-RateLimit-Remaining'] = (string)$subRate['remaining'];
                    if (!$subRate['allowed']) {
                        $rateHeaders['Retry-After'] = (string)$subRate['retry_after'];
                        return $this->rateLimitedResponse($subRate['retry_after'], $subRate['limit']);
                    }
                }
                if (!is_array($item)) {
                    $batchResponses[] = [
                        'jsonrpc' => '2.0',
                        'id'      => null,
                        'error'   => ['code' => -32600, 'message' => 'Invalid Request'],
                    ];
                    continue;
                }
                $res = $this->dispatcher->dispatch($item, $authContext);
                if ($res['body'] !== null) {
                    $batchResponses[] = $res['body'];
                }
            }
            if ($batchResponses === []) {
                return new Response('', 202, array_merge($rateHeaders, ['Content-Type' => 'application/json']));
            }
            return new JsonResponse($batchResponses, 200, $rateHeaders);
        }

        $result = $this->dispatcher->dispatch($decoded, $authContext);
        if ($result['body'] === null) {
            return new Response('', $result['http_status'], array_merge($rateHeaders, ['Content-Type' => 'application/json']));
        }

        return new JsonResponse($result['body'], $result['http_status'], $rateHeaders);
    }

    private function consumePreAuthIpBucket(string $clientIp, float $started): bool
    {
        $bucketKey = 'preauth_ip:' . $clientIp;
        $rate = $this->rateLimiter instanceof \DomainSystem\Plugins\domain_mcp\Services\McpRateLimiter
            ? $this->rateLimiter->consume($bucketKey, self::PRE_AUTH_IP_LIMIT)
            : $this->rateLimiter->consume($bucketKey);
        return (bool)$rate['allowed'];
    }

    private function recordPreAuthDenied(string $clientIp, string $method, string $detail, float $started): void
    {
        if ($this->consumePreAuthIpBucket($clientIp, $started)) {
            $this->auditLogger->record('anonymous', $clientIp, $method, '/api/mcp', 'denied', $this->elapsedMs($started), $detail);
        }
    }

    private function rateLimitedResponse(int $retryAfter, int $limit): JsonResponse
    {
        return new JsonResponse([
            'jsonrpc' => '2.0',
            'id'      => null,
            'error'   => [
                'code'    => -32029,
                'message' => 'Too Many Requests',
            ],
        ], 429, [
            'Retry-After'           => (string)max(1, $retryAfter),
            'X-RateLimit-Limit'     => (string)$limit,
            'X-RateLimit-Remaining' => '0',
        ]);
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

        if (function_exists('getallheaders')) {
            $all = @getallheaders();
            if (is_array($all)) {
                foreach ($all as $k => $v) {
                    if (is_string($k) && strtolower($k) === 'authorization' && is_string($v)) {
                        $candidates[] = $v;
                    }
                }
            }
        }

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
