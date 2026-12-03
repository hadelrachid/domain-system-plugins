<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Services;

use DomainSystem\Plugins\seo\Contracts\RedirectRepositoryInterface;
use DomainSystem\Plugins\seo\Contracts\RedirectResolverInterface;

/**
 * Resolvedor de redirecionamentos 301/302 com detecção de loops circulares e bloqueio de open-redirect inseguro.
 */
class RedirectResolver implements RedirectResolverInterface
{
    private const MAX_CHAIN_HOPS = 10;

    public function __construct(
        private readonly RedirectRepositoryInterface $repository
    ) {}

    public function resolve(string $requestPath): ?array
    {
        $normalized = $this->normalizePath($requestPath);
        if ($normalized === '' || $normalized === '/' || str_starts_with($normalized, '/admin')) {
            return null;
        }

        $rule = $this->repository->findBySourcePath($normalized);
        if ($rule === null || !$this->isSafeTarget($rule['target_url'])) {
            return null;
        }

        return [
            'id'          => $rule['id'],
            'source_path' => $rule['source_path'],
            'target_url'  => $rule['target_url'],
            'status_code' => in_array($rule['status_code'], [301, 302], true) ? $rule['status_code'] : 301,
        ];
    }

    public function validateNoLoop(string $sourcePath, string $targetUrl): bool
    {
        $source = $this->normalizePath($sourcePath);
        if ($source === '') {
            return false;
        }

        $nextPath = $this->extractLocalPath($targetUrl);
        if ($nextPath === null) {
            // Destino externo (http/https) não forma loop local
            return true;
        }

        if ($nextPath === $source) {
            return false;
        }

        $visited = [$source => true];
        $current = $nextPath;

        for ($hop = 0; $hop < self::MAX_CHAIN_HOPS; $hop++) {
            if (isset($visited[$current])) {
                return false;
            }
            $visited[$current] = true;

            $existing = $this->repository->findBySourcePath($current);
            if ($existing === null) {
                return true;
            }

            $next = $this->extractLocalPath($existing['target_url']);
            if ($next === null) {
                return true;
            }
            $current = $next;
        }

        // Cadeia excessivamente longa ou cíclica
        return false;
    }

    public function isSafeTarget(string $targetUrl): bool
    {
        $trimmed = trim($targetUrl);
        if ($trimmed === '' || preg_match('/[\r\n\0]/', $trimmed)) {
            return false;
        }

        // Bloqueia protocol-relative URLs (//evil.com) que viram open redirect
        if (str_starts_with($trimmed, '//')) {
            return false;
        }

        // Caminho relativo interno seguro (/nova-url)
        if (str_starts_with($trimmed, '/')) {
            return true;
        }

        // URL absoluta apenas http:// ou https:// com host válido
        $scheme = strtolower((string)parse_url($trimmed, PHP_URL_SCHEME));
        $host = (string)parse_url($trimmed, PHP_URL_HOST);

        return in_array($scheme, ['http', 'https'], true) && $host !== '';
    }

    public function normalizePath(string $path): string
    {
        $raw = trim($path);
        if ($raw === '') {
            return '';
        }

        // Se o usuário colou URL completa como origem, extrai apenas o path
        if (preg_match('#^https?://#i', $raw)) {
            $raw = (string)parse_url($raw, PHP_URL_PATH);
        } else {
            $qPos = strpos($raw, '?');
            if ($qPos !== false) {
                $raw = substr($raw, 0, $qPos);
            }
        }

        $raw = rawurldecode($raw);
        if (class_exists(\Normalizer::class)) {
            $normalizedUnicode = \Normalizer::normalize($raw, \Normalizer::FORM_C);
            if (is_string($normalizedUnicode)) {
                $raw = $normalizedUnicode;
            }
        }

        $raw = '/' . ltrim($raw, '/');
        if ($raw !== '/') {
            $raw = rtrim($raw, '/');
        }

        return $raw;
    }

    private function extractLocalPath(string $targetUrl): ?string
    {
        $trimmed = trim($targetUrl);
        if (str_starts_with($trimmed, '/') && !str_starts_with($trimmed, '//')) {
            return $this->normalizePath($trimmed);
        }
        return null;
    }
}
