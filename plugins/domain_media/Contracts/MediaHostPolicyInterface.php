<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Contracts;

/**
 * Contrato de política anti-SSRF (IPv4 + IPv6 + DNS pinning) e whitelist de CDNs autorizados.
 */
interface MediaHostPolicyInterface
{
    /**
     * Verifica se a URL é HTTPS válida e pertence a um host de CDN autorizado.
     */
    public function isAllowedUrl(string $url): bool;

    /**
     * Verifica se o host resolve exclusivamente para IPs públicos (IPv4 e IPv6).
     */
    public function isPublicHost(string $host): bool;

    /**
     * Resolve e valida todos os IPs (IPv4 e IPv6) do host; retorna lista vazia se houver qualquer IP privado/reservado.
     *
     * @return list<string>
     */
    public function resolvePublicIps(string $host): array;

    /**
     * @return list<string>
     */
    public function getAllowedHosts(): array;
}
