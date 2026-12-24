<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Contracts;

/**
 * Contrato segregado (ISP) para métricas atômicas de leituras humanas e cliques em ofertas no DomainBlog.
 */
interface BlogPostMetricsRepositoryInterface
{
    public function incrementViews(int $postId): void;

    public function incrementOfferClicks(int $postId): void;

    public function resetMetrics(?int $postId = null): int;
}
