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
        // Remove espaços comuns, NBSP (\xC2\xA0), caracteres invisíveis (ZWSP, BOM) e aspas/crases acidentais nas pontas
        $url = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $url) ?? $url;
        $url = preg_replace('/^[\s\x{00A0}"\'`]+|[\s\x{00A0}"\'`]+$/u', '', $url) ?? trim($url);
        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return '';
        }

        if (str_starts_with($url, '/')) {
            if (str_starts_with($url, '//') || str_starts_with($url, '/\\')) {
                return '';
            }
            return $url;
        }

        if (preg_match('#^https?://#i', $url) === 1) {
            if (filter_var($url, FILTER_VALIDATE_URL) !== false) {
                return $url;
            }
            // Permite URLs http(s) válidas com acentos UTF-8 no path/query (ex.: /produto/calça-...)
            $encoded = preg_replace_callback(
                '/[^\x21-\x7E]/u',
                static fn (array $m): string => rawurlencode($m[0]),
                $url
            ) ?? $url;
            if (filter_var($encoded, FILTER_VALIDATE_URL) !== false) {
                return $encoded;
            }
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
     * Prioriza domínio canônico confiável (`APP_URL` / `BASE_URL` absoluto) para prevenir
     * Host Header Injection via cabeçalhos arbitrários da requisição.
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

        $trustedBase = self::resolveTrustedBaseUrl($baseUrl);
        if ($trustedBase !== '') {
            return self::joinBaseAndPath($trustedBase, $clean);
        }

        // Fallback controlado quando APP_URL/BASE_URL absolutos não estão configurados (ex.: dev/testes):
        // só aceita HTTP_HOST se não houver APP_URL divergente e usa apenas HTTPS real do servidor (não X-Forwarded-Proto arbitrário).
        if ($request !== null) {
            $host = trim((string)($request->server['HTTP_HOST'] ?? ''));
            if ($host !== '' && preg_match('/^[a-z0-9.-]+(?::\d{1,5})?$/i', $host) === 1) {
                $https = strtolower((string)($request->server['HTTPS'] ?? ''));
                $scheme = ($https !== '' && $https !== 'off') ? 'https' : 'http';
                $subBase = rtrim(trim($baseUrl), '/');
                if ($subBase !== '' && str_starts_with($subBase, '/') && !str_starts_with($clean, $subBase . '/')) {
                    return $scheme . '://' . $host . $subBase . $clean;
                }
                return $scheme . '://' . $host . $clean;
            }
        }

        $subBase = rtrim(trim($baseUrl), '/');
        if ($subBase !== '' && str_starts_with($subBase, '/') && !str_starts_with($clean, $subBase . '/')) {
            return $subBase . $clean;
        }

        return $clean;
    }

    private static function resolveTrustedBaseUrl(string $baseUrl): string
    {
        $baseUrl = rtrim(trim($baseUrl), '/');
        if (preg_match('#^https?://#i', $baseUrl) === 1 && filter_var($baseUrl, FILTER_VALIDATE_URL) !== false) {
            return $baseUrl;
        }

        if (defined('APP_URL')) {
            $appUrl = rtrim(trim((string)APP_URL), '/');
            if (preg_match('#^https?://#i', $appUrl) === 1 && filter_var($appUrl, FILTER_VALIDATE_URL) !== false) {
                if ($baseUrl !== '' && str_starts_with($baseUrl, '/') && !str_ends_with($appUrl, $baseUrl)) {
                    return $appUrl . $baseUrl;
                }
                return $appUrl;
            }
        }

        return '';
    }

    private static function joinBaseAndPath(string $absoluteBase, string $cleanPath): string
    {
        if ($cleanPath === '/') {
            return $absoluteBase;
        }
        $parsedBase = parse_url($absoluteBase);
        $origin = ($parsedBase['scheme'] ?? 'https') . '://' . ($parsedBase['host'] ?? '')
            . (isset($parsedBase['port']) ? ':' . $parsedBase['port'] : '');
        $basePath = rtrim((string)($parsedBase['path'] ?? ''), '/');
        if ($basePath !== '' && str_starts_with($cleanPath, $basePath . '/')) {
            return $origin . $cleanPath;
        }
        return $absoluteBase . $cleanPath;
    }
}
