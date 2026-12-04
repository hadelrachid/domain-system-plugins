<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Contracts;

/**
 * Contrato de provimento dos dados prontos da vitrine inicial para temas.
 */
interface StorefrontHomeProviderInterface
{
    /**
     * @return array{
     *     cards: list<array<string, mixed>>,
     *     cycle: array<string, mixed>,
     *     state: 'ok'|'empty'|'error'
     * }
     */
    public function build(int $limit = 12, string $baseUrl = ''): array;
}
