<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Services;

use DomainSystem\Plugins\domain_media\Contracts\MediaCacheServiceInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaHostPolicyInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaUrlIndexInterface;

/**
 * Container de Cache de Imagens sob Demanda (DomainMedia).
 *
 * - Valida hash registrado (zero open proxy), whitelist de CDN e IP público (anti-SSRF).
 * - Valida magic bytes reais via finfo (aceita somente JPEG, PNG, WebP e GIF).
 * - Aplica GC automático por teto de disco (MB) para nunca lotar hospedagem compartilhada.
 */
final class MediaCacheService implements MediaCacheServiceInterface
{
    public const MAX_IMAGE_BYTES = 5242880; // 5 MB

    /** @var array<string, string> */
    private const MIME_BY_EXT = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'gif'  => 'image/gif',
    ];

    /** @var list<string> */
    private const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    private string $cacheDir;
    private int $maxBytes;
    private int $ttlSeconds;

    /** @var callable(string): array{status: int, body: string, error?: string}|null */
    private $httpFetcher;

    /**
     * @param ?callable(string): array{status: int, body: string, error?: string} $httpFetcher
     */
    public function __construct(
        private readonly MediaUrlIndexInterface $urlIndex,
        private readonly MediaHostPolicyInterface $hostPolicy,
        ?string $cacheDir = null,
        int $maxCacheMb = MediaConfigStore::DEFAULT_MAX_CACHE_MB,
        int $ttlDays = MediaConfigStore::DEFAULT_TTL_DAYS,
        ?callable $httpFetcher = null
    ) {
        if ($cacheDir !== null && trim($cacheDir) !== '') {
            $this->cacheDir = rtrim($cacheDir, '/\\');
        } else {
            $root = defined('DOMAIN_SYSTEM_ROOT') ? rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') : dirname(__DIR__, 4);
            $this->cacheDir = $root . '/public/assets/cache/media';
        }
        $this->maxBytes = max(1, $maxCacheMb) * 1024 * 1024;
        $this->ttlSeconds = max(1, $ttlDays) * 86400;
        $this->httpFetcher = $httpFetcher;
    }

    public function fetchOrCache(string $hash, string $ext = ''): array
    {
        $cleanHash = strtolower(trim($hash));
        $cleanExt = strtolower(trim($ext));
        if (!preg_match('/^[a-f0-9]{24}$/', $cleanHash) || ($cleanExt !== '' && !isset(self::MIME_BY_EXT[$cleanExt]))) {
            return $this->errorResult(400, 'Parâmetros de mídia inválidos.');
        }

        $filePath = $this->cacheDir . '/' . $cleanHash . '.img';

        // 1. Cache HIT em disco
        if (is_file($filePath)) {
            $mtime = (int)@filemtime($filePath);
            if ($mtime > 0 && (time() - $mtime) <= $this->ttlSeconds) {
                $body = @file_get_contents($filePath);
                if (is_string($body) && $body !== '') {
                    $mime = $this->detectMime($body) ?? (self::MIME_BY_EXT[$cleanExt] ?? 'image/jpeg');
                    return [
                        'status' => 200,
                        'body'   => $body,
                        'mime'   => $mime,
                        'etag'   => '"' . md5($body) . '"',
                        'mtime'  => $mtime,
                        'cache'  => 'HIT',
                    ];
                }
            }
        }

        // 2. Cache MISS: resolve URL somente se registrada previamente no índice
        $sourceUrl = $this->urlIndex->resolveHash($cleanHash);
        if ($sourceUrl === null) {
            return $this->errorResult(404, 'Mídia não registrada no índice do DomainMedia.');
        }

        if (!$this->hostPolicy->isAllowedUrl($sourceUrl)) {
            return $this->errorResult(403, 'Host de mídia não autorizado.');
        }

        $host = strtolower((string)(parse_url($sourceUrl, PHP_URL_HOST) ?? ''));
        if ($host === '' || !$this->hostPolicy->isPublicHost($host)) {
            return $this->errorResult(403, 'Destino de mídia bloqueado pela proteção anti-SSRF.');
        }

        $fetched = $this->downloadRemote($sourceUrl);
        if (($fetched['status'] ?? 0) !== 200 || ($fetched['body'] ?? '') === '') {
            return $this->errorResult(502, (string)($fetched['error'] ?? 'Falha ao obter mídia do CDN remoto.'));
        }

        $binary = (string)$fetched['body'];
        if (strlen($binary) > self::MAX_IMAGE_BYTES) {
            return $this->errorResult(413, 'Imagem excede o limite máximo de 5 MB.');
        }

        $detectedMime = $this->detectMime($binary);
        if ($detectedMime === null || !in_array($detectedMime, self::ALLOWED_MIMES, true)) {
            return $this->errorResult(415, 'Conteúdo remoto não é uma imagem válida.');
        }

        // 3. Salva atomicamente em disco e aplica GC se ultrapassar teto de MB
        $this->saveAtomic($filePath, $binary);
        $this->enforceDiskCap();

        return [
            'status' => 200,
            'body'   => $binary,
            'mime'   => $detectedMime,
            'etag'   => '"' . md5($binary) . '"',
            'mtime'  => time(),
            'cache'  => 'MISS',
        ];
    }

    public function getStats(): array
    {
        $files = 0;
        $totalBytes = 0;
        if (is_dir($this->cacheDir)) {
            foreach (glob($this->cacheDir . '/*') ?: [] as $f) {
                if (is_file($f) && !str_ends_with($f, '.lock') && !str_contains(basename($f), '.tmp.')) {
                    $files++;
                    $totalBytes += (int)@filesize($f);
                }
            }
        }
        return [
            'files'       => $files,
            'total_bytes' => $totalBytes,
            'total_mb'    => round($totalBytes / (1024 * 1024), 2),
            'max_mb'      => (int)round($this->maxBytes / (1024 * 1024)),
            'ttl_days'    => (int)round($this->ttlSeconds / 86400),
        ];
    }

    public function purgeAll(): int
    {
        if (!is_dir($this->cacheDir)) {
            return 0;
        }
        $removed = 0;
        foreach (glob($this->cacheDir . '/*') ?: [] as $f) {
            if (is_file($f) && basename($f) !== '.gitkeep' && !str_ends_with($f, '.lock')) {
                if (@unlink($f)) {
                    $removed++;
                }
            }
        }
        return $removed;
    }

    /**
     * @return array{status: int, body: string, error?: string}
     */
    private function downloadRemote(string $url): array
    {
        if ($this->httpFetcher !== null) {
            return ($this->httpFetcher)($url);
        }

        if (!function_exists('curl_init')) {
            return ['status' => 502, 'body' => '', 'error' => 'Extensão cURL indisponível.'];
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return ['status' => 502, 'body' => '', 'error' => 'Falha ao inicializar cURL.'];
        }

        $buffer = '';
        $overflow = false;
        $maxBytes = self::MAX_IMAGE_BYTES;

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false, // Bloqueia redirect SSRF
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => 'DomainMediaCache/1.0 (+https://rachidd.com)',
            CURLOPT_WRITEFUNCTION  => static function ($chHandle, string $chunk) use (&$buffer, &$overflow, $maxBytes): int {
                if (strlen($buffer) + strlen($chunk) > $maxBytes) {
                    $overflow = true;
                    return 0; // Aborta download imediatamente acima de 5 MB
                }
                $buffer .= $chunk;
                return strlen($chunk);
            },
        ]);

        curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($overflow) {
            return ['status' => 413, 'body' => '', 'error' => 'Imagem excede o limite de 5 MB.'];
        }
        if ($httpCode !== 200 || $buffer === '') {
            return ['status' => $httpCode > 0 ? $httpCode : 502, 'body' => '', 'error' => $err !== '' ? $err : "HTTP {$httpCode}"];
        }

        return ['status' => 200, 'body' => $buffer];
    }

    private function detectMime(string $binary): ?string
    {
        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->buffer($binary);
            if (is_string($mime) && $mime !== '') {
                return strtolower(trim($mime));
            }
        }
        // Fallback por assinatura binária (magic bytes)
        if (str_starts_with($binary, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }
        if (str_starts_with($binary, "\x89PNG\r\n\x1A\n")) {
            return 'image/png';
        }
        if (strlen($binary) >= 12 && substr($binary, 0, 4) === 'RIFF' && substr($binary, 8, 4) === 'WEBP') {
            return 'image/webp';
        }
        if (str_starts_with($binary, 'GIF87a') || str_starts_with($binary, 'GIF89a')) {
            return 'image/gif';
        }
        return null;
    }

    private function saveAtomic(string $filePath, string $binary): void
    {
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0775, true);
        }
        $tmp = $filePath . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $binary, LOCK_EX) !== false) {
            if (!@rename($tmp, $filePath)) {
                @unlink($tmp);
                @file_put_contents($filePath, $binary, LOCK_EX);
            }
        }
    }

    private function enforceDiskCap(): void
    {
        if (!is_dir($this->cacheDir)) {
            return;
        }
        $entries = [];
        $total = 0;
        foreach (glob($this->cacheDir . '/*') ?: [] as $f) {
            if (!is_file($f) || basename($f) === '.gitkeep' || str_ends_with($f, '.lock') || str_contains(basename($f), '.tmp.')) {
                continue;
            }
            $size = (int)@filesize($f);
            $mtime = (int)@filemtime($f);
            $total += $size;
            $entries[] = ['path' => $f, 'size' => $size, 'mtime' => $mtime];
        }

        if ($total <= $this->maxBytes) {
            return;
        }

        // Remove arquivos mais antigos até voltar para 80% do limite configurado
        $targetBytes = (int)floor($this->maxBytes * 0.8);
        usort($entries, static fn (array $a, array $b): int => $a['mtime'] <=> $b['mtime']);
        foreach ($entries as $e) {
            if ($total <= $targetBytes) {
                break;
            }
            if (@unlink($e['path'])) {
                $total -= $e['size'];
            }
        }
    }

    /**
     * @return array{status: int, body: string, mime: string, etag: string, mtime: int, cache: string, error: string}
     */
    private function errorResult(int $status, string $error): array
    {
        return [
            'status' => $status,
            'body'   => '',
            'mime'   => 'text/plain; charset=UTF-8',
            'etag'   => '',
            'mtime'  => 0,
            'cache'  => 'BYPASS',
            'error'  => $error,
        ];
    }
}
