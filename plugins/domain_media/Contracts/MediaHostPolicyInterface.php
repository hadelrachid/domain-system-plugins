<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Contracts;

/**
 * Contrato de política anti-SSRF e whitelist de CDNs autorizados para cache local.
 */
interface MediaHostPolicyInterface
{
    /**
     * Verifica se a URL é HTTPS válida e pertence a um host de CDN autorizado.
     */
    public function isAllowedUrl(string $url): bool;

    /**
     * Verifica se o host resolve exclusivamente para IPs públicos (bloqueia loopback/privado/link-local).
     */
    public function isPublicHost(string $host): bool;

    /**
     * @return list<string>
     */
    public function getAllowedHosts(): array;
}
