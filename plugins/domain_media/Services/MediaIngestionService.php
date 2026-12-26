<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Services;

use DomainSystem\Plugins\domain_media\Contracts\MediaAssetRepositoryInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaGarbageCollectorInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaHostPolicyInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaIngestionServiceInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaVariantGeneratorInterface;

/**
 * Serviço de Ingestão Antecipada de Mídia (DomainMedia v2.0).
 *
 * - Grava arquivos permanentes em `public/assets/media/products/` (separados do cache temporário!).
 * - Usa lock exclusivo POR HASH (nunca lock global), evitando downloads duplicados sem travar imagens diferentes.
 * - Aplica SSRF IPv4+IPv6 + `CURLOPT_RESOLVE` DNS pinning, validação de magic bytes (`finfo`) e limite 5 MB.
 * - Entrega estática direta pelo LiteSpeed (~2 ms, zero PHP após ingestão!).
 */
final class MediaIngestionService implements MediaIngestionServiceInterface, MediaGarbageCollectorInterface
{
    public const MAX_IMAGE_BYTES = 5242880; // 5 MB
    public const PUBLIC_REL_PREFIX = '/assets/media/products';

    /** @var list<string> */
    private const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    private string $publicDir;
    private string $locksDir;
    /** @var callable(string, ?string): array{status: int, body: string, error?: string}|null */
    private $httpFetcher;
    /** @var array<string, ?string> */
    private array $staticProbeCache = [];

    /**
     * @param ?callable(string, ?string): array{status: int, body: string, error?: string} $httpFetcher
     */
    public function __construct(
        private readonly MediaAssetRepositoryInterface $assetRepo,
        private readonly MediaHostPolicyInterface $hostPolicy,
        private readonly MediaVariantGeneratorInterface $variantGenerator,
        ?string $publicRoot = null,
        ?string $locksDir = null,
        ?callable $httpFetcher = null
    ) {
        $root = defined('DOMAIN_SYSTEM_ROOT') ? rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') : dirname(__DIR__, 4);
        $pubBase = ($publicRoot !== null && trim($publicRoot) !== '')
            ? rtrim($publicRoot, '/\\')
            : $root . '/public';
        $this->publicDir = $pubBase . self::PUBLIC_REL_PREFIX;
        $this->locksDir = ($locksDir !== null && trim($locksDir) !== '')
            ? rtrim($locksDir, '/\\')
            : $root . '/storage/cache/domain_media_locks';
        $this->httpFetcher = $httpFetcher;
    }

    public function enqueue(string $sourceUrl, string $productId = ''): string
    {
        $cleanUrl = trim($sourceUrl);
        if (!$this->hostPolicy->isAllowedUrl($cleanUrl)) {
            return '';
        }

        $hash = substr(hash('sha256', $cleanUrl), 0, 24);
        $this->assetRepo->upsertPending($hash, $cleanUrl, $productId);
        return $hash;
    }

    public function processBatch(int $limit = 10): array
    {
        $recovered = $this->assetRepo->recoverStaleProcessing(300);
        $jobs = $this->assetRepo->claimNextBatch($limit, 3);

        $processed = 0;
        $ready = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($jobs as $job) {
            $processed++;
            $outcome = $this->processSingleHash($job->sourceHash, $job->sourceUrl);
            if ($outcome === 'ready') {
                $ready++;
            } elseif ($outcome === 'skipped') {
                $skipped++;
            } else {
                $failed++;
            }
        }

        $this->pruneStaleLocks(86400);

        return [
            'processed' => $processed,
            'ready'     => $ready,
            'skipped'   => $skipped,
            'failed'    => $failed,
            'recovered' => $recovered,
        ];
    }

    public function pruneStaleLocks(int $maxAgeSeconds = 86400): int
    {
        if (!is_dir($this->locksDir)) {
            return 0;
        }
        $cutoff = time() - max(60, $maxAgeSeconds);
        $removed = 0;
        foreach (glob($this->locksDir . '/*.lock') ?: [] as $lockFile) {
            if (!is_file($lockFile)) {
                continue;
            }
            $mtime = @filemtime($lockFile);
            if ($mtime === false || $mtime > $cutoff) {
                continue;
            }
            $fp = @fopen($lockFile, 'r+');
            if ($fp === false) {
                continue;
            }
            $gotLock = @flock($fp, LOCK_EX | LOCK_NB);
            if ($gotLock) {
                @flock($fp, LOCK_UN);
                fclose($fp);
                if (@unlink($lockFile)) {
                    $removed++;
                }
            } else {
                fclose($fp);
            }
        }
        return $removed;
    }

    public function pruneOrphans(array $activeUrls): array
    {
        $removedLocks = $this->pruneStaleLocks(86400);

        $activeHashes = [];
        foreach ($activeUrls as $url) {
            $clean = trim((string)$url);
            if ($clean !== '') {
                $activeHashes[substr(hash('sha256', $clean), 0, 24)] = true;
            }
        }

        // Guarda de segurança: nunca limpa mídias se o coletor do catálogo veio vazio (evita wipe acidental)
        if ($activeHashes === [] || !method_exists($this->assetRepo, 'listAllAssets') || !method_exists($this->assetRepo, 'deleteBySourceHashes')) {
            return [
                'removed_assets' => 0,
                'removed_files'  => 0,
                'freed_mb'       => 0.0,
                'removed_locks'  => $removedLocks,
            ];
        }

        $allAssets = $this->assetRepo->listAllAssets();
        $orphanHashes = [];
        $removedFiles = 0;
        $freedBytes = 0;
        $publicRoot = dirname($this->publicDir, 3);

        foreach ($allAssets as $asset) {
            if (isset($activeHashes[$asset->sourceHash]) || $asset->status === 'processing') {
                continue;
            }
            $orphanHashes[] = $asset->sourceHash;
            foreach ([$asset->originalPath, $asset->galleryPath, $asset->thumbPath] as $relPath) {
                if (!is_string($relPath) || trim($relPath) === '' || !str_starts_with($relPath, self::PUBLIC_REL_PREFIX . '/')) {
                    continue;
                }
                $fullPath = $publicRoot . $relPath;
                if (is_file($fullPath)) {
                    $size = (int)@filesize($fullPath);
                    if (@unlink($fullPath)) {
                        $removedFiles++;
                        $freedBytes += $size;
                    }
                }
            }
            unset(
                $this->staticProbeCache[$asset->sourceHash . '|thumb'],
                $this->staticProbeCache[$asset->sourceHash . '|gallery'],
                $this->staticProbeCache[$asset->sourceHash . '|original']
            );
        }

        $removedAssets = $orphanHashes !== []
            ? (int)$this->assetRepo->deleteBySourceHashes($orphanHashes)
            : 0;

        return [
            'removed_assets' => $removedAssets,
            'removed_files'  => $removedFiles,
            'freed_mb'       => round($freedBytes / (1024 * 1024), 2),
            'removed_locks'  => $removedLocks,
        ];
    }

    public function resolveReadyStaticUrl(string $sourceUrl, string $baseUrl, string $variant = 'gallery'): ?string
    {
        $cleanUrl = trim($sourceUrl);
        $cleanBase = rtrim(trim($baseUrl), '/');
        if ($cleanUrl === '' || $cleanBase === '') {
            return null;
        }

        $hash = substr(hash('sha256', $cleanUrl), 0, 24);
        $safeVariant = in_array($variant, ['thumb', 'gallery', 'original'], true) ? $variant : 'gallery';
        $probeKey = $hash . '|' . $safeVariant;

        if (array_key_exists($probeKey, $this->staticProbeCache)) {
            $rel = $this->staticProbeCache[$probeKey];
            return $rel !== null ? $cleanBase . $rel : null;
        }

        // Fast-path puro em disco (zero query SQL por imagem!) — verifica se a variante WebP ou original já existe
        $candidates = $safeVariant === 'original'
            ? ["{$hash}_original.webp", "{$hash}_original.jpg", "{$hash}_original.png", "{$hash}_original.gif"]
            : ["{$hash}_{$safeVariant}.webp", "{$hash}_{$safeVariant}.jpg", "{$hash}_{$safeVariant}.png", "{$hash}_{$safeVariant}.gif", "{$hash}_original.webp", "{$hash}_original.jpg"];

        foreach ($candidates as $filename) {
            if (is_file($this->publicDir . '/' . $filename)) {
                $rel = self::PUBLIC_REL_PREFIX . '/' . $filename;
                $this->staticProbeCache[$probeKey] = $rel;
                return $cleanBase . $rel;
            }
        }

        $this->staticProbeCache[$probeKey] = null;
        return null;
    }

    public function getIngestionStats(): array
    {
        $counts = $this->assetRepo->getStatusCounts();
        $files = 0;
        $bytes = 0;

        if (is_dir($this->publicDir)) {
            foreach (glob($this->publicDir . '/*') ?: [] as $f) {
                if (is_file($f) && !str_starts_with(basename($f), '.') && !str_contains(basename($f), '.tmp.')) {
                    $files++;
                    $bytes += (int)@filesize($f);
                }
            }
        }

        return array_merge($counts, [
            'permanent_files' => $files,
            'permanent_mb'    => round($bytes / (1024 * 1024), 2),
        ]);
    }

    private function processSingleHash(string $hash, string $sourceUrl): string
    {
        return $this->withHashLock($hash, function () use ($hash, $sourceUrl): string {
            // Revalida após adquirir o lock por hash (evita download duplicado concorrente)
            $current = $this->assetRepo->findBySourceHash($hash);
            if ($current !== null && $current->status === 'ready' && $current->thumbPath !== null) {
                $thumbFile = dirname($this->publicDir, 3) . $current->thumbPath;
                if (is_file($thumbFile)) {
                    return 'skipped';
                }
            }

            if (!$this->hostPolicy->isAllowedUrl($sourceUrl)) {
                $this->assetRepo->markFailed($hash, 'URL bloqueada pela whitelist de hosts.', true);
                return 'failed';
            }

            $host = strtolower((string)(parse_url($sourceUrl, PHP_URL_HOST) ?? ''));
            $publicIps = $host !== '' ? $this->hostPolicy->resolvePublicIps($host) : [];
            if ($publicIps === []) {
                $this->assetRepo->markFailed($hash, 'Host bloqueado pela proteção anti-SSRF (IPv4/IPv6).', true);
                return 'failed';
            }

            $fetched = $this->downloadRemote($sourceUrl, $host, $publicIps[0]);
            $httpCode = (int)($fetched['status'] ?? 0);
            if ($httpCode === 404 || $httpCode === 410) {
                $this->assetRepo->markFailed($hash, "Origem expirada (HTTP {$httpCode}).", true);
                return 'failed';
            }
            if ($httpCode !== 200 || ($fetched['body'] ?? '') === '') {
                $this->assetRepo->markFailed($hash, (string)($fetched['error'] ?? "Falha HTTP {$httpCode}."));
                return 'failed';
            }

            $binary = (string)$fetched['body'];
            if (strlen($binary) > self::MAX_IMAGE_BYTES) {
                $this->assetRepo->markFailed($hash, 'Imagem excede o limite de 5 MB.', true);
                return 'failed';
            }

            $mime = $this->detectMime($binary);
            if ($mime === null || !in_array($mime, self::ALLOWED_MIMES, true)) {
                $this->assetRepo->markFailed($hash, 'Conteúdo remoto inválido (não é imagem suportada).', true);
                return 'failed';
            }

            $variants = $this->variantGenerator->generateVariants($binary, $mime);

            $origName = "{$hash}_original." . $variants['original']['ext'];
            $galName = "{$hash}_gallery." . $variants['gallery']['ext'];
            $thumbName = "{$hash}_thumb." . $variants['thumb']['ext'];

            if (
                !$this->writeFileAtomic($this->publicDir . '/' . $origName, $variants['original']['body'])
                || !$this->writeFileAtomic($this->publicDir . '/' . $galName, $variants['gallery']['body'])
                || !$this->writeFileAtomic($this->publicDir . '/' . $thumbName, $variants['thumb']['body'])
            ) {
                $this->assetRepo->markFailed($hash, 'Falha de permissão ao gravar variantes em disco.');
                return 'failed';
            }

            $this->assetRepo->markReady(
                sourceHash: $hash,
                originalPath: self::PUBLIC_REL_PREFIX . '/' . $origName,
                galleryPath: self::PUBLIC_REL_PREFIX . '/' . $galName,
                thumbPath: self::PUBLIC_REL_PREFIX . '/' . $thumbName,
                mime: $mime
            );

            // Invalida probe em memória para este hash
            unset(
                $this->staticProbeCache[$hash . '|thumb'],
                $this->staticProbeCache[$hash . '|gallery'],
                $this->staticProbeCache[$hash . '|original']
            );

            return 'ready';
        });
    }

    /**
     * @return array{status: int, body: string, error?: string}
     */
    private function downloadRemote(string $url, string $host, string $pinnedIp): array
    {
        if ($this->httpFetcher !== null) {
            return ($this->httpFetcher)($url, $pinnedIp);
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
        $formattedIp = str_contains($pinnedIp, ':') ? "[{$pinnedIp}]" : $pinnedIp;

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_RESOLVE        => ["{$host}:443:{$formattedIp}"],
            CURLOPT_USERAGENT      => 'DomainMediaIngest/2.0 (+https://rachidd.com)',
            CURLOPT_WRITEFUNCTION  => static function ($chHandle, string $chunk) use (&$buffer, &$overflow, $maxBytes): int {
                if (strlen($buffer) + strlen($chunk) > $maxBytes) {
                    $overflow = true;
                    return 0;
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

    private function writeFileAtomic(string $path, string $binary): bool
    {
        if (!is_dir($this->publicDir) && !@mkdir($this->publicDir, 0775, true) && !is_dir($this->publicDir)) {
            return false;
        }
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $binary, LOCK_EX) === false) {
            @unlink($tmp);
            return false;
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return @file_put_contents($path, $binary, LOCK_EX) !== false;
        }
        return true;
    }

    /**
     * Lock exclusivo POR HASH (nunca trava imagens diferentes em paralelo).
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withHashLock(string $hash, callable $callback): mixed
    {
        if (!is_dir($this->locksDir)) {
            @mkdir($this->locksDir, 0750, true);
        }
        $fp = @fopen($this->locksDir . '/' . $hash . '.lock', 'c+');
        if ($fp === false) {
            return $callback();
        }
        try {
            @flock($fp, LOCK_EX);
            return $callback();
        } finally {
            @flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
}
