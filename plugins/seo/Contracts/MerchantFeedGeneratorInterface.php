<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Contracts;

/**
 * Contrato para geração de XML RSS 2.0 compatível com Google Merchant Center (SRP).
 */
interface MerchantFeedGeneratorInterface
{
    /**
     * Gera XML RSS 2.0 com namespace `g:` (http://base.google.com/ns/1.0).
     *
     * @param array<int, array<string, mixed>> $items
     * @param array{title?: string, link?: string, description?: string} $channel
     */
    public function generateGoogleShoppingXml(array $items, array $channel = []): string;
}
