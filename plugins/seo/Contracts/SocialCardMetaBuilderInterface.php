<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Contracts;

/**
 * Contrato para construção de meta tags OpenGraph (WhatsApp/Facebook) e Twitter Cards (SRP).
 */
interface SocialCardMetaBuilderInterface
{
    /**
     * Constrói uma lista padronizada de meta tags OG e Twitter Card.
     *
     * @param array<string, mixed> $data
     * @return array<int, array{type: string, name: string, content: string}>
     */
    public function buildOpenGraphAndTwitter(array $data): array;
}
