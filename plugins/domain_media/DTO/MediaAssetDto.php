<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\DTO;

/**
 * Representação imutável de um ativo de mídia permanente gerenciado pelo DomainMedia v2.0.
 */
final readonly class MediaAssetDto
{
    public function __construct(
        public int $id,
        public string $sourceHash,
        public string $sourceUrl,
        public string $productId,
        public ?string $originalPath,
        public ?string $galleryPath,
        public ?string $thumbPath,
        public string $mime,
        public string $status,
        public int $attempts,
        public ?string $lastError,
        public ?string $processedAt,
        public string $createdAt,
        public string $updatedAt
    ) {
    }

    /**
     * Retorna o caminho relativo da variante solicitada com fallback seguro para original.
     */
    public function getPathForVariant(string $variant): ?string
    {
        return match ($variant) {
            'thumb'    => $this->thumbPath ?: ($this->galleryPath ?: $this->originalPath),
            'gallery'  => $this->galleryPath ?: $this->originalPath,
            'original' => $this->originalPath ?: $this->galleryPath,
            default    => $this->galleryPath ?: $this->originalPath,
        };
    }
}
