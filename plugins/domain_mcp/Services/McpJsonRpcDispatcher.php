<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Services;

use DomainSystem\Plugins\domain_mcp\Contracts\McpAuditLoggerInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpRegistryInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;
use Throwable;

/**
 * Dispatcher JSON-RPC 2.0 compatível com a especificação MCP 2025-03-26 (Streamable HTTP).
 * Suporta: initialize, notifications/*, ping, tools/list, tools/call,
 * resources/list, resources/templates/list, resources/read, prompts/list, prompts/get.
 */
final class McpJsonRpcDispatcher
{
    public const PROTOCOL_VERSION = '2025-03-26';
    public const SERVER_NAME = 'DomainSystem MCP';
    public const SERVER_VERSION = '1.0.2';

    public function __construct(
        private readonly McpRegistryInterface $registry,
        private readonly ?McpAuditLoggerInterface $auditLogger = null
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{http_status: int, body: ?array<string, mixed>}
     */
    public function dispatch(array $payload, McpAuthContext $context): array
    {
        $started = microtime(true);
        $hasId = array_key_exists('id', $payload);
        $id = $payload['id'] ?? null;

        if ($hasId && !$this->isValidJsonRpcId($id)) {
            $this->log($context, 'invalid', '', 'error', $started, 'Invalid JSON-RPC id type');
            return [
                'http_status' => 400,
                'body'        => $this->errorBody(null, -32600, 'Invalid Request: campo id inválido.'),
            ];
        }

        $jsonrpc = is_string($payload['jsonrpc'] ?? null) ? $payload['jsonrpc'] : '';
        $method = is_string($payload['method'] ?? null) ? trim($payload['method']) : '';
        $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];

        if ($jsonrpc !== '2.0' || $method === '') {
            $this->log($context, $method !== '' ? $method : 'invalid', '', 'error', $started, 'Invalid JSON-RPC 2.0 request');
            return [
                'http_status' => 400,
                'body'        => $this->errorBody($id, -32600, 'Invalid Request: esperado jsonrpc 2.0 e method.'),
            ];
        }

        // JSON-RPC 2.0: qualquer requisição sem `id` é uma notificação e não deve retornar corpo
        if (!$hasId) {
            $this->log($context, $method, '', 'ok', $started);
            return ['http_status' => 202, 'body' => null];
        }

        try {
            return match ($method) {
                'initialize'               => $this->handleInitialize($id, $context, $started),
                'ping'                     => $this->handlePing($id, $context, $started),
                'tools/list'               => $this->handleToolsList($id, $context, $started),
                'tools/call'               => $this->handleToolsCall($id, $params, $context, $started),
                'resources/list'           => $this->handleResourcesList($id, $context, $started),
                'resources/templates/list' => $this->handleResourceTemplatesList($id, $context, $started),
                'resources/read'           => $this->handleResourcesRead($id, $params, $context, $started),
                'prompts/list'             => $this->handlePromptsList($id, $context, $started),
                'prompts/get'              => $this->handlePromptsGet($id, $params, $context, $started),
                default                    => $this->methodNotFound($id, $method, $context, $started),
            };
        } catch (Throwable $e) {
            $this->log($context, $method, '', 'error', $started, $e->getMessage());
            return [
                'http_status' => 500,
                'body'        => $this->errorBody($id, -32603, 'Erro interno ao processar chamada MCP.'),
            ];
        }
    }

    private function isValidJsonRpcId(mixed $id): bool
    {
        return $id === null || is_string($id) || is_int($id) || is_float($id);
    }

    /**
     * @return array{http_status: int, body: array<string, mixed>}
     */
    private function handleInitialize(mixed $id, McpAuthContext $context, float $started): array
    {
        $this->log($context, 'initialize', '', 'ok', $started);
        return [
            'http_status' => 200,
            'body'        => $this->resultBody($id, [
                'protocolVersion' => self::PROTOCOL_VERSION,
                'capabilities'    => [
                    'tools'     => ['listChanged' => false],
                    'resources' => ['subscribe' => false, 'listChanged' => false],
                    'prompts'   => ['listChanged' => false],
                ],
                'serverInfo'      => [
                    'name'    => self::SERVER_NAME,
                    'version' => self::SERVER_VERSION,
                ],
            ]),
        ];
    }

    /**
     * @return array{http_status: int, body: array<string, mixed>}
     */
    private function handlePing(mixed $id, McpAuthContext $context, float $started): array
    {
        $this->log($context, 'ping', '', 'ok', $started);
        return [
            'http_status' => 200,
            'body'        => $this->resultBody($id, new \stdClass()),
        ];
    }

    /**
     * @return array{http_status: int, body: array<string, mixed>}
     */
    private function handleToolsList(mixed $id, McpAuthContext $context, float $started): array
    {
        $items = [];
        foreach ($this->registry->listTools($context) as $tool) {
            $items[] = [
                'name'        => $tool->getName(),
                'description' => $tool->getDescription(),
                'inputSchema' => $tool->getInputSchema(),
            ];
        }
        $this->log($context, 'tools/list', '', 'ok', $started);
        return [
            'http_status' => 200,
            'body'        => $this->resultBody($id, ['tools' => $items]),
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array{http_status: int, body: array<string, mixed>}
     */
    private function handleToolsCall(mixed $id, array $params, McpAuthContext $context, float $started): array
    {
        $name = is_string($params['name'] ?? null) ? trim($params['name']) : '';
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        if ($name === '') {
            $this->log($context, 'tools/call', '', 'error', $started, 'Missing tool name');
            return [
                'http_status' => 400,
                'body'        => $this->errorBody($id, -32602, 'Parâmetro obrigatório ausente: name.'),
            ];
        }

        $tool = $this->registry->findTool($name);
        if ($tool === null) {
            $this->log($context, 'tools/call', $name, 'error', $started, 'Tool not found');
            return [
                'http_status' => 404,
                'body'        => $this->errorBody($id, -32602, "Tool MCP não encontrada: {$name}"),
            ];
        }

        if (!$context->hasScope($tool->getRequiredScope())) {
            $this->log($context, 'tools/call', $name, 'denied', $started, 'Missing scope: ' . $tool->getRequiredScope());
            return [
                'http_status' => 403,
                'body'        => $this->errorBody($id, -32003, 'Escopo insuficiente para executar esta operação.'),
            ];
        }

        $output = $tool->execute($arguments, $context);
        $isError = isset($output['isError']) && $output['isError'] === true;
        $jsonText = json_encode(
            $output,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE
        ) ?: '{}';

        $this->log($context, 'tools/call', $name, $isError ? 'error' : 'ok', $started);

        return [
            'http_status' => 200,
            'body'        => $this->resultBody($id, [
                'content'           => [
                    [
                        'type' => 'text',
                        'text' => $jsonText,
                    ],
                ],
                'structuredContent' => $output,
                'isError'           => $isError,
            ]),
        ];
    }

    /**
     * Lista apenas Resources concretos (URIs sem template `{...}`).
     *
     * @return array{http_status: int, body: array<string, mixed>}
     */
    private function handleResourcesList(mixed $id, McpAuthContext $context, float $started): array
    {
        $items = [];
        foreach ($this->registry->listResources($context) as $res) {
            if (str_contains($res->getUri(), '{')) {
                continue;
            }
            $items[] = [
                'uri'         => $res->getUri(),
                'name'        => $res->getName(),
                'description' => $res->getDescription(),
                'mimeType'    => $res->getMimeType(),
            ];
        }
        $this->log($context, 'resources/list', '', 'ok', $started);
        return [
            'http_status' => 200,
            'body'        => $this->resultBody($id, ['resources' => $items]),
        ];
    }

    /**
     * Lista Resource Templates (URIs contendo `{param}` conforme MCP 2025-03-26).
     *
     * @return array{http_status: int, body: array<string, mixed>}
     */
    private function handleResourceTemplatesList(mixed $id, McpAuthContext $context, float $started): array
    {
        $templates = [];
        foreach ($this->registry->listResources($context) as $res) {
            if (!str_contains($res->getUri(), '{')) {
                continue;
            }
            $templates[] = [
                'uriTemplate' => $res->getUri(),
                'name'        => $res->getName(),
                'description' => $res->getDescription(),
                'mimeType'    => $res->getMimeType(),
            ];
        }
        $this->log($context, 'resources/templates/list', '', 'ok', $started);
        return [
            'http_status' => 200,
            'body'        => $this->resultBody($id, ['resourceTemplates' => $templates]),
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array{http_status: int, body: array<string, mixed>}
     */
    private function handleResourcesRead(mixed $id, array $params, McpAuthContext $context, float $started): array
    {
        $uri = is_string($params['uri'] ?? null) ? trim($params['uri']) : '';
        if ($uri === '') {
            $this->log($context, 'resources/read', '', 'error', $started, 'Missing uri');
            return [
                'http_status' => 400,
                'body'        => $this->errorBody($id, -32602, 'Parâmetro obrigatório ausente: uri.'),
            ];
        }

        $resource = $this->registry->findResourceByUri($uri);
        if ($resource === null) {
            $this->log($context, 'resources/read', $uri, 'error', $started, 'Resource not found');
            return [
                'http_status' => 404,
                'body'        => $this->errorBody($id, -32002, "Resource MCP não encontrado: {$uri}"),
            ];
        }

        if (!$context->hasScope($resource->getRequiredScope())) {
            $this->log($context, 'resources/read', $uri, 'denied', $started, 'Missing scope: ' . $resource->getRequiredScope());
            return [
                'http_status' => 403,
                'body'        => $this->errorBody($id, -32003, 'Escopo insuficiente para acessar este resource.'),
            ];
        }

        $content = $resource->read($uri, $context);
        $this->log($context, 'resources/read', $uri, 'ok', $started);

        return [
            'http_status' => 200,
            'body'        => $this->resultBody($id, [
                'contents' => [
                    [
                        'uri'      => $uri,
                        'mimeType' => $resource->getMimeType(),
                        'text'     => $content,
                    ],
                ],
            ]),
        ];
    }

    /**
     * @return array{http_status: int, body: array<string, mixed>}
     */
    private function handlePromptsList(mixed $id, McpAuthContext $context, float $started): array
    {
        $items = [];
        foreach ($this->registry->listPrompts($context) as $prompt) {
            $items[] = [
                'name'        => $prompt->getName(),
                'description' => $prompt->getDescription(),
                'arguments'   => $prompt->getArguments(),
            ];
        }
        $this->log($context, 'prompts/list', '', 'ok', $started);
        return [
            'http_status' => 200,
            'body'        => $this->resultBody($id, ['prompts' => $items]),
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array{http_status: int, body: array<string, mixed>}
     */
    private function handlePromptsGet(mixed $id, array $params, McpAuthContext $context, float $started): array
    {
        $name = is_string($params['name'] ?? null) ? trim($params['name']) : '';
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        if ($name === '') {
            $this->log($context, 'prompts/get', '', 'error', $started, 'Missing prompt name');
            return [
                'http_status' => 400,
                'body'        => $this->errorBody($id, -32602, 'Parâmetro obrigatório ausente: name.'),
            ];
        }

        $prompt = $this->registry->findPrompt($name);
        if ($prompt === null) {
            $this->log($context, 'prompts/get', $name, 'error', $started, 'Prompt not found');
            return [
                'http_status' => 404,
                'body'        => $this->errorBody($id, -32602, "Prompt MCP não encontrado: {$name}"),
            ];
        }

        if (!$context->hasScope($prompt->getRequiredScope())) {
            $this->log($context, 'prompts/get', $name, 'denied', $started, 'Missing scope: ' . $prompt->getRequiredScope());
            return [
                'http_status' => 403,
                'body'        => $this->errorBody($id, -32003, 'Escopo insuficiente para acessar este prompt.'),
            ];
        }

        $messages = $prompt->render($arguments, $context);
        $this->log($context, 'prompts/get', $name, 'ok', $started);

        return [
            'http_status' => 200,
            'body'        => $this->resultBody($id, [
                'description' => $prompt->getDescription(),
                'messages'    => $messages,
            ]),
        ];
    }

    /**
     * @return array{http_status: int, body: array<string, mixed>}
     */
    private function methodNotFound(mixed $id, string $method, McpAuthContext $context, float $started): array
    {
        $this->log($context, $method, '', 'error', $started, 'Method not found');
        return [
            'http_status' => 404,
            'body'        => $this->errorBody($id, -32601, "Método MCP não suportado: {$method}"),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resultBody(mixed $id, mixed $result): array
    {
        return [
            'jsonrpc' => '2.0',
            'id'      => $id,
            'result'  => $result,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function errorBody(mixed $id, int $code, string $message): array
    {
        return [
            'jsonrpc' => '2.0',
            'id'      => $id,
            'error'   => [
                'code'    => $code,
                'message' => $message,
            ],
        ];
    }

    private function log(
        McpAuthContext $context,
        string $method,
        string $target,
        string $status,
        float $started,
        string $detail = ''
    ): void {
        if ($this->auditLogger === null) {
            return;
        }
        $latencyMs = (int)round((microtime(true) - $started) * 1000);
        $this->auditLogger->record($context->tokenId, $context->clientIp, $method, $target, $status, $latencyMs, $detail);
    }
}
