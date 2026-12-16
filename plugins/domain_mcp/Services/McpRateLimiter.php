<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mcp\Services;

use DomainSystem\Plugins\domain_mcp\Contracts\McpRateLimiterInterface;

/**
 * Rate Limiter em janela deslizante persistido em disco (zero consultas MySQL).
 * Padrão: 60 requisições por minuto por chave (token_id ou ip pré-autenticação).
 */
final class McpRateLimiter implements McpRateLimiterInterface
{
    private string $cacheDir;

    public function __construct(
        private readonly int $maxRequestsPerWindow = 60,
        private readonly int $windowSeconds = 60,
        ?string $cacheDir = null
    ) {
        if ($cacheDir !== null && trim($cacheDir) !== '') {
            $this->cacheDir = rtrim($cacheDir, '/\\');
        } else {
            $root = defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4);
            $this->cacheDir = $root . '/storage/cache/mcp_rate';
        }
    }

    public function consume(string $key, ?int $overrideLimit = null): array
    {
        $limit = ($overrideLimit !== null && $overrideLimit > 0) ? $overrideLimit : $this->maxRequestsPerWindow;

        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0750, true);
        }

        $file = $this->cacheDir . '/' . hash('sha256', $key) . '.json';
        $now = time();
        $cutoff = $now - $this->windowSeconds;

        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            return [
                'allowed'     => true,
                'limit'       => $limit,
                'remaining'   => $limit,
                'retry_after' => 0,
            ];
        }

        try {
            @flock($fp, LOCK_EX);
            $raw = stream_get_contents($fp);
            $decoded = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : [];
            $timestamps = is_array($decoded) ? array_values(array_filter($decoded, static fn ($ts): bool => is_int($ts) && $ts > $cutoff)) : [];

            if (count($timestamps) >= $limit) {
                $oldest = (int)min($timestamps);
                $retryAfter = max(1, ($oldest + $this->windowSeconds) - $now);
                return [
                    'allowed'     => false,
                    'limit'       => $limit,
                    'remaining'   => 0,
                    'retry_after' => $retryAfter,
                ];
            }

            $timestamps[] = $now;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string)json_encode($timestamps));
            fflush($fp);

            return [
                'allowed'     => true,
                'limit'       => $limit,
                'remaining'   => max(0, $limit - count($timestamps)),
                'retry_after' => 0,
            ];
        } finally {
            @flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
}
