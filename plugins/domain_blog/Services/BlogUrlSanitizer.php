<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Core\Http\Request;

/**
 * Sanitização de URLs, montagem segura de UTM (preservando #fragment)
 * e resolução de URLs absolutas para Canonical/OpenGraph/JSON-LD (SRP).
 */
final class BlogUrlSanitizer
{
    /**
     * Permite apenas URLs http(s) válidas ou caminhos locais iniciados com "/"
     * (bloqueando protocol-relative "//evil.com", "javascript:", "data:", etc.).
     */
    public static function sanitizeHttpOrLocalPath(string $url): string
    {
        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return '';
        }

        if (str_starts_with($url, '/')) {
            if (str_starts_with($url, '//')) {
                return '';
            }
            return $url;
        }

        if (preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false) {
            return $url;
        }

        return '';
    }

    /**
     * Anexa parâmetros UTM de forma segura, preservando eventual #fragment no final.
     *
     * @param array<string, string> $utmParams
     */
    public static function appendUtm(string $url, array $utmParams): string
    {
        $safe = self::sanitizeHttpOrLocalPath($url);
        if ($safe === '' || str_contains($safe, 'utm_source=')) {
            return $safe;
        }

        $fragment = '';
        $hashPos = strpos($safe, '#');
        if ($hashPos !== false) {
            $fragment = substr($safe, $hashPos);
            $safe = substr($safe, 0, $hashPos);
        }

        $sep = str_contains($safe, '?') ? '&' : '?';
        return $safe . $sep . http_build_query($utmParams) . $fragment;
    }

    /**
     * Garante URL absoluta (https://host/...) para tags Canonical, OpenGraph e JSON-LD.
     */
    public static function toAbsoluteUrl(string $pathOrUrl, string $baseUrl = '', ?Request $request = null): string
    {
        $clean = self::sanitizeHttpOrLocalPath($pathOrUrl);
        if ($clean === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $clean) === 1) {
            return $clean;
        }

        $baseUrl = rtrim(trim($baseUrl), '/');
        if (preg_match('#^https?://#i', $baseUrl) === 1) {
            if ($clean === '/') {
                return $baseUrl;
            }
            // Evita duplicar prefixo quando $clean já contém o path de $baseUrl
            $parsedBase = parse_url($baseUrl);
            $origin = ($parsedBase['scheme'] ?? 'https') . '://' . ($parsedBase['host'] ?? '')
                . (isset($parsedBase['port']) ? ':' . $parsedBase['port'] : '');
            $basePath = rtrim((string)($parsedBase['path'] ?? ''), '/');
            if ($basePath !== '' && str_starts_with($clean, $basePath . '/')) {
                return $origin . $clean;
            }
            return $baseUrl . $clean;
        }

        if ($request !== null) {
            $host = trim((string)($request->server['HTTP_HOST'] ?? ''));
            if ($host !== '' && preg_match('/^[a-z0-9.\-:]+$/i', $host) === 1) {
                $https = strtolower((string)($request->server['HTTPS'] ?? ''));
                $fwdProto = strtolower((string)($request->server['HTTP_X_FORWARDED_PROTO'] ?? ''));
                $scheme = ($https !== '' && $https !== 'off') || $fwdProto === 'https' ? 'https' : 'http';
                if ($baseUrl !== '' && str_starts_with($baseUrl, '/') && !str_starts_with($clean, $baseUrl . '/')) {
                    return $scheme . '://' . $host . $baseUrl . $clean;
                }
                return $scheme . '://' . $host . $clean;
            }
        }

        if ($baseUrl !== '' && str_starts_with($baseUrl, '/') && !str_starts_with($clean, $baseUrl . '/')) {
            return $baseUrl . $clean;
        }

        return $clean;
    }
}
