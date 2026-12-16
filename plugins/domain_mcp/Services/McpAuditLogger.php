<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Services;

use DomainSystem\Plugins\domain_mcp\Contracts\McpAuditLoggerInterface;

/**
 * Logger append-only em formato JSONL para auditoria de chamadas MCP.
 * Auto-rotaciona em 5 MB com permissão 0600, higieniza segredos e usa leitura tail (fseek) em O(1) de RAM.
 */
final class McpAuditLogger implements McpAuditLoggerInterface
{
    private const MAX_FILE_BYTES = 5242880; // 5 MB
    private const TAIL_READ_BYTES = 65536;  // 64 KB
    private string $logPath;

    public function __construct(?string $logPath = null)
    {
        if ($logPath !== null && trim($logPath) !== '') {
            $this->logPath = $logPath;
        } else {
            $root = defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4);
            $this->logPath = $root . '/storage/logs/mcp_audit.jsonl';
        }
    }

    public function record(
        string $tokenId,
        string $ip,
        string $method,
        string $target,
        string $status,
        int $latencyMs,
        string $detail = ''
    ): void {
        $dir = dirname($this->logPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $clean = static function (string $v, int $max = 200): string {
            $v = preg_replace('/[\r\n\t\0]+/', ' ', $v) ?: '';
            $v = preg_replace('/dsmcp_[a-f0-9]{16,}/i', 'dsmcp_[REDACTED]', $v) ?: $v;
            return mb_substr(trim($v), 0, $max, 'UTF-8');
        };

        $entry = [
            'timestamp'  => gmdate('c'),
            'token_id'   => $clean($tokenId, 40),
            'ip'         => $clean($ip, 64),
            'method'     => $clean($method, 64),
            'target'     => $clean($target, 160),
            'status'     => $clean($status, 24),
            'latency_ms' => max(0, $latencyMs),
        ];
        $cleanDetail = $clean($detail, 240);
        if ($cleanDetail !== '') {
            $entry['detail'] = $cleanDetail;
        }

        $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($line)) {
            return;
        }

        if (is_file($this->logPath) && (@filesize($this->logPath) ?: 0) > self::MAX_FILE_BYTES) {
            @rename($this->logPath, $this->logPath . '.old');
        }

        $isNew = !is_file($this->logPath);
        @file_put_contents($this->logPath, $line . "\n", FILE_APPEND | LOCK_EX);
        if ($isNew) {
            @chmod($this->logPath, 0600);
        }
    }

    public function readRecent(int $limit = 50): array
    {
        if (!is_file($this->logPath)) {
            return [];
        }

        $fp = @fopen($this->logPath, 'rb');
        if ($fp === false) {
            return [];
        }

        try {
            $size = (int)(@filesize($this->logPath) ?: 0);
            if ($size <= 0) {
                return [];
            }
            $readLen = min($size, self::TAIL_READ_BYTES);
            if ($size > $readLen) {
                fseek($fp, -$readLen, SEEK_END);
            }
            $chunk = (string)fread($fp, $readLen);
        } finally {
            fclose($fp);
        }

        $lines = preg_split('/\r?\n/', trim($chunk)) ?: [];
        // Se lemos do meio do arquivo, descarta a primeira linha potencialmente truncada
        if (isset($size) && $size > self::TAIL_READ_BYTES && count($lines) > 1) {
            array_shift($lines);
        }

        $slice = array_slice($lines, -max(1, min(200, $limit)));
        $entries = [];
        foreach (array_reverse($slice) as $line) {
            $decoded = json_decode((string)$line, true);
            if (is_array($decoded)) {
                $entries[] = $decoded;
            }
        }
        return $entries;
    }
}
