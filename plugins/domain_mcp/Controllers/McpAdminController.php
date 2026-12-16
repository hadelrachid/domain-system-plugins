<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Responses\RedirectResponse;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_mcp\Contracts\McpAuditLoggerInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpRegistryInterface;
use DomainSystem\Plugins\domain_mcp\Contracts\McpTokenStoreInterface;
use DomainSystem\Plugins\domain_mcp\Services\McpViewRenderer;
use Throwable;

/**
 * Painel Administrativo do DomainMCP (`/admin/mcp`):
 * gestão de tokens escopados SHA-256, visualização de plugues conectados e auditoria JSONL.
 */
final class McpAdminController
{
    public function __construct(
        private readonly McpTokenStoreInterface $tokenStore,
        private readonly McpRegistryInterface $registry,
        private readonly McpAuditLoggerInterface $auditLogger,
        private readonly SessionManagerInterface $session,
        private readonly McpViewRenderer $viewRenderer
    ) {
    }

    public function index(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl();
        $endpointUrl = $this->resolveAbsoluteEndpointUrl($baseUrl);

        $flashSuccess = (string)$this->session->get('mcp_flash_success', '');
        $flashError = (string)$this->session->get('mcp_flash_error', '');
        $newToken = $this->session->get('mcp_new_token', null);

        $this->session->remove('mcp_flash_success');
        $this->session->remove('mcp_flash_error');
        $this->session->remove('mcp_new_token');

        return new ViewResponse($this->viewRenderer->render(dirname(__DIR__) . '/views/admin/index.php', [
            'baseUrl'         => $baseUrl,
            'endpointUrl'     => $endpointUrl,
            'tokens'          => $this->tokenStore->listTokens(),
            'availableScopes' => $this->tokenStore->getAvailableScopes(),
            'plugSummary'     => $this->registry->getPlugSummary(),
            'auditEntries'    => $this->auditLogger->readRecent(40),
            'newToken'        => is_array($newToken) ? $newToken : null,
            'flashSuccess'    => $flashSuccess,
            'flashError'      => $flashError,
            'csrfToken'       => $this->session->getCsrfToken(),
        ]), true);
    }

    public function createToken(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl();
        try {
            $label = trim((string)$request->input('label', ''));
            $scopes = $request->input('scopes', []);
            if (!is_array($scopes)) {
                $scopes = [];
            }
            $expiresRaw = trim((string)$request->input('expires_days', ''));
            $expiresDays = null;
            if ($expiresRaw !== '') {
                if (!is_numeric($expiresRaw) || (int)$expiresRaw <= 0) {
                    throw new \InvalidArgumentException('Expiração em dias deve ser um número inteiro positivo.');
                }
                $expiresDays = min(3650, (int)$expiresRaw);
            }

            $created = $this->tokenStore->createToken($label, $scopes, $expiresDays);
            $this->session->set('mcp_new_token', $created);
            $this->session->set('mcp_flash_success', 'Token MCP "' . $created['label'] . '" criado! Copie o segredo agora — ele não será exibido novamente.');
        } catch (Throwable $e) {
            $this->session->set('mcp_flash_error', $e->getMessage());
        }

        return new RedirectResponse($baseUrl . '/admin/mcp');
    }

    public function revokeToken(Request $request, string $id): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl();
        try {
            if ($this->tokenStore->revokeToken($id)) {
                $this->session->set('mcp_flash_success', 'Token MCP revogado com sucesso.');
            } else {
                $this->session->set('mcp_flash_error', 'Token MCP não encontrado.');
            }
        } catch (Throwable $e) {
            $this->session->set('mcp_flash_error', $e->getMessage());
        }

        return new RedirectResponse($baseUrl . '/admin/mcp');
    }

    private function resolveBaseUrl(): string
    {
        return defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
    }

    private function resolveAbsoluteEndpointUrl(string $baseUrl): string
    {
        if (str_starts_with($baseUrl, 'http://') || str_starts_with($baseUrl, 'https://')) {
            return $baseUrl . '/api/mcp';
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $rawHost = trim((string)($_SERVER['SERVER_NAME'] ?? ($_SERVER['HTTP_HOST'] ?? 'localhost')));
        $host = preg_match('/^[a-zA-Z0-9.-]+(:\d{1,5})?$/', $rawHost) === 1 ? $rawHost : 'localhost';
        return $scheme . '://' . $host . $baseUrl . '/api/mcp';
    }
}
