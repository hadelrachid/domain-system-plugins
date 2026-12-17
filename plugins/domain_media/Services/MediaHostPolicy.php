<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Services;

use DomainSystem\Plugins\domain_media\Contracts\MediaHostPolicyInterface;

/**
 * Política estrita anti-SSRF e whitelist de CDNs autorizados para o DomainMedia.
 */
final class MediaHostPolicy implements MediaHostPolicyInterface
{
    /** @var list<string> */
    public const DEFAULT_ALLOWED_HOSTS = [
        'ae01.alicdn.com',
        'ae04.alicdn.com',
        'ae-pic-a1.aliexpress-media.com',
        'ae-pic-a2.aliexpress-media.com',
        'cbu01.alicdn.com',
        'img.alicdn.com',
        'cf.cjdropshipping.com',
        'oss-cf.cjdropshipping.com',
        'cc-west-usa.oss-us-west-1.aliyuncs.com',
    ];

    /** @var list<string> */
    private array $allowedHosts;

    /** @var callable(string): list<string>|null */
    private $dnsResolver;

    /**
     * @param list<string> $extraHosts
     * @param ?callable(string): list<string> $dnsResolver
     */
    public function __construct(array $extraHosts = [], ?callable $dnsResolver = null)
    {
        $hosts = self::DEFAULT_ALLOWED_HOSTS;
        foreach ($extraHosts as $h) {
            $clean = strtolower(trim($h));
            if ($clean !== '' && preg_match('/^[a-z0-9.-]+$/', $clean) && !in_array($clean, $hosts, true)) {
                $hosts[] = $clean;
            }
        }
        $this->allowedHosts = $hosts;
        $this->dnsResolver = $dnsResolver;
    }

    public function getAllowedHosts(): array
    {
        return $this->allowedHosts;
    }

    public function isAllowedUrl(string $url): bool
    {
        $trimmed = trim($url);
        if ($trimmed === '' || strlen($trimmed) > 2048) {
            return false;
        }

        $parts = @parse_url($trimmed);
        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower(trim((string)($parts['host'] ?? '')));
        if ($scheme !== 'https' || $host === '') {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (isset($parts['port']) && (int)$parts['port'] !== 443) {
            return false;
        }

        // Nunca aceita IPs literais diretamente
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return false;
        }

        return in_array($host, $this->allowedHosts, true);
    }

    public function isPublicHost(string $host): bool
    {
        return $this->resolvePublicIps($host) !== [];
    }

    public function resolvePublicIps(string $host): array
    {
        $clean = strtolower(trim($host));
        if ($clean === '' || $clean === 'localhost' || str_ends_with($clean, '.local') || str_ends_with($clean, '.internal')) {
            return [];
        }

        if ($this->dnsResolver !== null) {
            $ips = ($this->dnsResolver)($clean);
        } else {
            $ips = $this->resolveSystemDns($clean);
        }

        if ($ips === []) {
            return [];
        }

        $publicIps = [];
        foreach ($ips as $ip) {
            $ipStr = trim((string)$ip);
            $valid = filter_var(
                $ipStr,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );
            // Fail-closed: se QUALQUER registro A ou AAAA resolver para IP privado/loopback/link-local, bloqueia o host inteiro
            if ($valid === false) {
                return [];
            }
            if (!in_array($ipStr, $publicIps, true)) {
                $publicIps[] = $ipStr;
            }
        }

        return $publicIps;
    }

    /**
     * Consulta registros DNS A (IPv4) e AAAA (IPv6) para proteção SSRF completa.
     *
     * @return list<string>
     */
    private function resolveSystemDns(string $host): array
    {
        $ips = [];
        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $rec) {
                    if (!empty($rec['ip']) && is_string($rec['ip'])) {
                        $ips[] = $rec['ip'];
                    } elseif (!empty($rec['ipv6']) && is_string($rec['ipv6'])) {
                        $ips[] = $rec['ipv6'];
                    }
                }
            }
        }
        if ($ips === []) {
            $fallback = @gethostbynamel($host);
            if (is_array($fallback)) {
                $ips = array_values(array_map('strval', $fallback));
            }
        }
        return $ips;
    }
}
