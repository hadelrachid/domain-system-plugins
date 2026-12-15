<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Contracts;

/**
 * Contrato segregado (ISP) para testar conectividade real com provedores de IA.
 */
interface BlogAiProviderTesterInterface
{
    /**
     * @return array{success: bool, provider: string, model: string, latency_ms: int, message: string}
     */
    public function testProviderConnection(
        string $provider,
        string $overrideApiKey = '',
        string $overrideModel = ''
    ): array;
}
