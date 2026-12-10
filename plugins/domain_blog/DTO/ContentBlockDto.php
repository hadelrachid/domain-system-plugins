<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\DTO;

/**
 * DTO imutável representando um bloco estruturado de conteúdo (Gutenberg-like, zero HTML cru inseguro).
 */
final readonly class ContentBlockDto
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public string $type,
        public array $data = [],
        public int $position = 0
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function fromArray(array $raw, int $defaultPosition = 0): self
    {
        $type = strtolower(trim((string)($raw['type'] ?? 'paragraph')));
        $data = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        $position = isset($raw['position']) ? (int)$raw['position'] : $defaultPosition;

        return new self($type, $data, $position);
    }

    /**
     * @return array{type: string, data: array<string, mixed>, position: int}
     */
    public function toArray(): array
    {
        return [
            'type'     => $this->type,
            'data'     => $this->data,
            'position' => $this->position,
        ];
    }
}
