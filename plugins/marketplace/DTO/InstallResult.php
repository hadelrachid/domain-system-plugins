<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\marketplace\DTO;

/**
 * Value Object padronizado para o resultado de instalação/atualização remota de um pacote.
 */
final class InstallResult
{
    /**
     * @param array<int, string> $missingDependencies
     */
    public function __construct(
        public readonly bool $success,
        public readonly string $slug,
        public readonly string $type,
        public readonly string $installedVersion,
        public readonly string $message,
        public readonly array $missingDependencies = [],
        public readonly bool $wasUpdate = false
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'success'              => $this->success,
            'slug'                 => $this->slug,
            'type'                 => $this->type,
            'installed_version'    => $this->installedVersion,
            'message'              => $this->message,
            'missing_dependencies' => $this->missingDependencies,
            'was_update'           => $this->wasUpdate,
        ];
    }
}
