<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\marketplace\DTO;

/**
 * Value Object imutável que representa um item (Plugin ou Tema) na Loja do Domain-System.
 */
final class MarketplaceItem
{
    public const STATUS_AVAILABLE = 'available';
    public const STATUS_INSTALLED = 'installed';
    public const STATUS_UPDATE_AVAILABLE = 'update_available';
    public const STATUS_CORE_PROTECTED = 'core_protected';

    /**
     * @param array<int, string> $dependencies
     * @param array<int, string> $tags
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $type,
        public readonly string $title,
        public readonly string $description,
        public readonly string $version,
        public readonly ?string $installedVersion,
        public readonly string $status,
        public readonly string $author,
        public readonly string $category,
        public readonly int $ring,
        public readonly bool $verified,
        public readonly bool $featured,
        public readonly string $repository,
        public readonly string $downloadUrl,
        public readonly string $sha256,
        public readonly int $sizeBytes,
        public readonly array $dependencies = [],
        public readonly array $tags = [],
        public readonly string $previewImage = ''
    ) {}

    public function isInstalled(): bool
    {
        return $this->status === self::STATUS_INSTALLED
            || $this->status === self::STATUS_UPDATE_AVAILABLE
            || $this->status === self::STATUS_CORE_PROTECTED;
    }

    public function hasUpdate(): bool
    {
        return $this->status === self::STATUS_UPDATE_AVAILABLE;
    }

    public function isCoreProtected(): bool
    {
        return $this->status === self::STATUS_CORE_PROTECTED;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'slug'              => $this->slug,
            'type'              => $this->type,
            'title'             => $this->title,
            'description'       => $this->description,
            'version'           => $this->version,
            'installed_version' => $this->installedVersion,
            'status'            => $this->status,
            'author'            => $this->author,
            'category'          => $this->category,
            'ring'              => $this->ring,
            'verified'          => $this->verified,
            'featured'          => $this->featured,
            'repository'        => $this->repository,
            'download_url'      => $this->downloadUrl,
            'sha256'            => $this->sha256,
            'size_bytes'        => $this->sizeBytes,
            'dependencies'      => $this->dependencies,
            'tags'              => $this->tags,
            'preview_image'     => $this->previewImage,
        ];
    }
}
