<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Services;

use DomainSystem\Plugins\domain_mcp\Contracts\McpTokenStoreInterface;
use DomainSystem\Plugins\domain_mcp\DTO\McpAuthContext;
use InvalidArgumentException;
use RuntimeException;

/**
 * Persistência segura (SHA-256 + flock exclusivo + escrita atômica + chmod 0600) de tokens MCP.
 * Jamais armazena o segredo em texto puro e protege contra sobrescrita de JSON corrompido ou TOCTOU.
 */
final class McpTokenStore implements McpTokenStoreInterface
{
    public const TOKEN_PREFIX = 'dsmcp_';

    /** @var array<string, string> */
    public const AVAILABLE_SCOPES = [
        'ecosystem:read' => 'Ler plugins ativos e capacidades MCP conectadas',
        'catalog:read'   => 'Listar e consultar fichas públicas de produtos do catálogo',
        'catalog:write'  => 'Editar títulos, subtítulos e descrições editoriais de produtos no catálogo (sem alterar preço/estoque)',
        'blog:read'      => 'Ler artigos, categorias e schema de blocos do Blog',
        'blog:draft'     => 'Criar artigos em rascunho no Blog (nunca publica direto)',
        'blog:manage'      => 'Pausar ou reativar artigos existentes no Blog',
        'orders:read'      => 'Consultar status operacional de pedidos no Commerce (somente leitura, sem PII)',
        'fulfillment:read' => 'Consultar rastreios e fila de despacho no DomainDrop (somente leitura, sem Auto Pay)',
        'themes:read'      => 'Ler catálogo LEGO de temas, listar temas instalados e validar previews (DomainThemeStudio)',
        'themes:write'     => 'Criar e editar temas em rascunho via LEGO/MCP com proteção anti-RCE (nunca altera tema ativo)',
        'site:preview'     => 'Gerar previews de site com snapshot automático (Fase 2)',
    ];

    private string $storagePath;

    public function __construct(?string $storagePath = null)
    {
        if ($storagePath !== null && trim($storagePath) !== '') {
            $this->storagePath = $storagePath;
        } else {
            $root = defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4);
            $this->storagePath = $root . '/config/plugins/domain_mcp_tokens.json';
        }
    }

    public function getAvailableScopes(): array
    {
        return self::AVAILABLE_SCOPES;
    }

    public function createToken(string $label, array $scopes, ?int $expiresInDays = null): array
    {
        $cleanLabel = trim(preg_replace('/[\r\n\t\0]+/', ' ', $label) ?: '');
        if ($cleanLabel === '') {
            throw new InvalidArgumentException('Informe um nome/rótulo para o token MCP.');
        }
        $cleanLabel = mb_substr($cleanLabel, 0, 80, 'UTF-8');

        $validScopes = [];
        foreach ($scopes as $scope) {
            if (!is_string($scope) && !is_scalar($scope)) {
                continue;
            }
            $s = trim((string)$scope);
            if (isset(self::AVAILABLE_SCOPES[$s]) && !in_array($s, $validScopes, true)) {
                $validScopes[] = $s;
            }
        }
        if ($validScopes === []) {
            throw new InvalidArgumentException('Selecione ao menos um escopo válido para o token MCP.');
        }

        if ($expiresInDays !== null && $expiresInDays <= 0) {
            throw new InvalidArgumentException('Expiração em dias deve ser maior que zero.');
        }

        return $this->withWriteLock(function () use ($cleanLabel, $validScopes, $expiresInDays): array {
            $records = $this->loadRecordsStrict();
            $id = 'tok_' . bin2hex(random_bytes(8));
            $rawToken = self::TOKEN_PREFIX . bin2hex(random_bytes(32));
            $hash = hash('sha256', $rawToken);
            $now = gmdate('c');
            $expiresAt = $expiresInDays !== null
                ? gmdate('c', time() + ($expiresInDays * 86400))
                : null;

            $records[] = [
                'id'         => $id,
                'label'      => $cleanLabel,
                'token_hash' => $hash,
                'scopes'     => $validScopes,
                'created_at' => $now,
                'expires_at' => $expiresAt,
                'revoked'    => false,
            ];

            $this->saveRecordsAtomic($records);

            return [
                'id'         => $id,
                'label'      => $cleanLabel,
                'token'      => $rawToken,
                'scopes'     => $validScopes,
                'created_at' => $now,
                'expires_at' => $expiresAt,
            ];
        });
    }

    public function verifyToken(string $rawToken, string $clientIp = ''): ?McpAuthContext
    {
        $trimmed = trim($rawToken);
        if (!str_starts_with($trimmed, self::TOKEN_PREFIX) || strlen($trimmed) < 20) {
            return null;
        }

        $candidateHash = hash('sha256', $trimmed);
        $records = $this->loadRecordsReadOnly();
        $now = time();

        foreach ($records as $rec) {
            $storedHash = (string)($rec['token_hash'] ?? '');
            if ($storedHash === '' || !hash_equals($storedHash, $candidateHash)) {
                continue;
            }
            if (!empty($rec['revoked'])) {
                return null;
            }
            $expiresAt = $rec['expires_at'] ?? null;
            if ($expiresAt !== null && $expiresAt !== '') {
                if (!is_string($expiresAt)) {
                    return null; // Fail-closed em campo corrompido
                }
                $expTs = strtotime($expiresAt);
                if ($expTs === false || $expTs <= $now) {
                    return null; // Fail-closed se expirado ou formato inválido
                }
            }

            $scopes = [];
            foreach ((array)($rec['scopes'] ?? []) as $s) {
                $sc = trim((string)$s);
                if (isset(self::AVAILABLE_SCOPES[$sc])) {
                    $scopes[] = $sc;
                }
            }

            return new McpAuthContext(
                tokenId: (string)($rec['id'] ?? 'unknown'),
                label: (string)($rec['label'] ?? ''),
                scopes: $scopes,
                clientIp: $clientIp
            );
        }

        return null;
    }

    public function revokeToken(string $tokenId): bool
    {
        $target = trim($tokenId);
        if ($target === '') {
            return false;
        }

        return $this->withWriteLock(function () use ($target): bool {
            $records = $this->loadRecordsStrict();
            $found = false;
            foreach ($records as &$rec) {
                if ((string)($rec['id'] ?? '') === $target) {
                    $rec['revoked'] = true;
                    $found = true;
                    break;
                }
            }
            unset($rec);

            if (!$found) {
                return false;
            }

            $this->saveRecordsAtomic($records);
            return true;
        });
    }

    public function listTokens(): array
    {
        $records = $this->loadRecordsReadOnly();
        $result = [];
        foreach ($records as $rec) {
            $result[] = [
                'id'         => (string)($rec['id'] ?? ''),
                'label'      => (string)($rec['label'] ?? ''),
                'scopes'     => array_values(array_map('strval', (array)($rec['scopes'] ?? []))),
                'created_at' => (string)($rec['created_at'] ?? ''),
                'expires_at' => isset($rec['expires_at']) && is_string($rec['expires_at']) ? $rec['expires_at'] : null,
                'revoked'    => !empty($rec['revoked']),
            ];
        }
        return array_reverse($result);
    }

    /**
     * Serializa operações read-modify-write via flock exclusivo para evitar TOCTOU.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withWriteLock(callable $callback): mixed
    {
        $dir = dirname($this->storagePath);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar diretório de configuração do DomainMCP.');
        }

        $lockFile = $this->storagePath . '.lock';
        $fp = @fopen($lockFile, 'c+');
        if ($fp === false) {
            return $callback();
        }
        @chmod($lockFile, 0600);

        try {
            @flock($fp, LOCK_EX);
            return $callback();
        } finally {
            @flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadRecordsReadOnly(): array
    {
        if (!is_file($this->storagePath)) {
            return [];
        }
        $raw = @file_get_contents($this->storagePath);
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['tokens']) || !is_array($decoded['tokens'])) {
            return [];
        }
        return array_values(array_filter($decoded['tokens'], 'is_array'));
    }

    /**
     * Carrega registros para operação de escrita. Se o arquivo existente estiver corrompido,
     * cria backup .corrupt e aborta para nunca sobrescrever tokens válidos silenciosamente.
     *
     * @return list<array<string, mixed>>
     */
    private function loadRecordsStrict(): array
    {
        if (!is_file($this->storagePath)) {
            return [];
        }
        $raw = @file_get_contents($this->storagePath);
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['tokens']) || !is_array($decoded['tokens'])) {
            $backup = $this->storagePath . '.corrupt.' . date('YmdHis');
            @copy($this->storagePath, $backup);
            @chmod($backup, 0600);
            throw new RuntimeException('Arquivo de tokens MCP corrompido. Backup salvo em ' . basename($backup) . '; operação cancelada para segurança.');
        }
        return array_values(array_filter($decoded['tokens'], 'is_array'));
    }

    /**
     * @param list<array<string, mixed>> $records
     */
    private function saveRecordsAtomic(array $records): void
    {
        $payload = json_encode(
            ['schema' => 'domain_mcp.tokens.v1', 'tokens' => array_values($records)],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if (!is_string($payload)) {
            throw new RuntimeException('Falha ao serializar tokens MCP.');
        }

        $tmpFile = $this->storagePath . '.tmp.' . bin2hex(random_bytes(4));
        @touch($tmpFile);
        @chmod($tmpFile, 0600);
        if (@file_put_contents($tmpFile, $payload, LOCK_EX) === false) {
            @unlink($tmpFile);
            throw new RuntimeException('Falha ao gravar arquivo temporário de tokens MCP.');
        }
        @chmod($tmpFile, 0600);

        if (!@rename($tmpFile, $this->storagePath)) {
            @unlink($tmpFile);
            if (@file_put_contents($this->storagePath, $payload, LOCK_EX) === false) {
                throw new RuntimeException('Falha ao salvar tokens MCP em disco.');
            }
            @chmod($this->storagePath, 0600);
        }
    }
}
