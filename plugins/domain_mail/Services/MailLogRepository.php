<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mail\Services;

use DomainSystem\Plugins\domain_mail\Contracts\MailLogRepositoryInterface;

/**
 * Repositório em disco (com lock atômico) do log global de envios SMTP (`storage/cache/domain_mail_log.json`).
 */
final class MailLogRepository implements MailLogRepositoryInterface
{
    private string $logPath;

    public function __construct(?string $logPath = null)
    {
        if ($logPath !== null && trim($logPath) !== '') {
            $this->logPath = $logPath;
        } else {
            $root = defined('DOMAIN_SYSTEM_ROOT') ? rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') : dirname(__DIR__, 4);
            $this->logPath = $root . '/storage/cache/domain_mail_log.json';
        }
    }

    public function recent(int $limit = 50): array
    {
        if (!is_file($this->logPath)) {
            return [];
        }
        $decoded = @json_decode((string)@file_get_contents($this->logPath), true);
        if (!is_array($decoded)) {
            return [];
        }

        $safeLimit = max(1, min(100, $limit));
        $out = [];
        foreach (array_slice($decoded, 0, $safeLimit) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'sent_at' => (string)($row['sent_at'] ?? ''),
                'to'      => (string)($row['to'] ?? ''),
                'subject' => (string)($row['subject'] ?? ''),
                'status'  => (string)($row['status'] ?? 'failed'),
                'error'   => is_string($row['error'] ?? null) ? $row['error'] : null,
            ];
        }
        return $out;
    }

    public function clear(): void
    {
        $dir = dirname($this->logPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $fp = @fopen($this->logPath . '.lock', 'c+');
        if ($fp !== false) {
            @flock($fp, LOCK_EX);
        }
        try {
            @file_put_contents($this->logPath, '[]', LOCK_EX);
        } finally {
            if ($fp !== false) {
                @flock($fp, LOCK_UN);
                fclose($fp);
            }
        }
    }
}
