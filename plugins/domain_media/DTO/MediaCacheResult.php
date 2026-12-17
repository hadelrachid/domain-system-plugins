<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\DTO;

/**
 * Resultado tipado e imutável de uma operação do MediaCacheService (HIT / MISS / erro).
 */
final readonly class MediaCacheResult
{
    public function __construct(
        public int $status,
        public string $body,
        public string $mime,
        public string $etag,
        public int $mtime,
        public string $cache,
        public ?string $error = null
    ) {
    }

    public function isOk(): bool
    {
        return $this->status === 200 && $this->body !== '';
    }
}
