<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Contracts;

/**
 * Contrato de persistência e consulta do histórico de auditorias PageSpeed (DIP).
 */
interface PageSpeedAuditRepositoryInterface
{
    /**
     * @param array<string, mixed> $data
     */
    public function save(array $data): int;

    /**
     * @return array<string, mixed>|null
     */
    public function getLatestByStrategy(string $strategy = 'mobile'): ?array;

    /**
     * @return array{mobile: ?array<string, mixed>, desktop: ?array<string, mixed>}
     */
    public function getLatestPair(): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getHistory(int $limit = 20): array;

    /**
     * @return array<string, mixed>
     */
    public function getSummaryForAi(): array;
}
