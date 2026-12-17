<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Plugins\domain_media\Contracts\MediaCacheServiceInterface;

/**
 * Controlador Público de Entrega de Mídia em Cache (`/media/cache/{file}`).
 */
final class MediaProxyController
{
    public function __construct(
        private readonly MediaCacheServiceInterface $cacheService
    ) {
    }

    public function serve(Request $request, string $file = ''): ResponseInterface
    {
        $cleanFile = trim($file);
        if (!preg_match('/^([a-f0-9]{24})(?:\.(jpg|jpeg|png|webp|gif))?$/i', $cleanFile, $m)) {
            return new Response('Mídia inválida.', 400, [
                'Content-Type'  => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]);
        }

        $result = $this->cacheService->fetchOrCache(strtolower($m[1]), strtolower((string)($m[2] ?? '')));
        if (($result['status'] ?? 500) !== 200) {
            return new Response((string)($result['error'] ?? 'Mídia indisponível.'), (int)$result['status'], [
                'Content-Type'       => 'text/plain; charset=UTF-8',
                'Cache-Control'      => 'no-store',
                'X-DomainMedia-Cache' => (string)($result['cache'] ?? 'BYPASS'),
            ]);
        }

        $etag = (string)$result['etag'];
        $mtime = (int)$result['mtime'];
        $headers = [
            'Content-Type'           => (string)$result['mime'],
            'Cache-Control'          => 'public, max-age=2592000, immutable',
            'ETag'                   => $etag,
            'Last-Modified'          => gmdate('D, d M Y H:i:s', $mtime) . ' GMT',
            'X-Content-Type-Options' => 'nosniff',
            'X-DomainMedia-Cache'    => (string)$result['cache'],
        ];

        $ifNoneMatch = trim((string)$request->header('If-None-Match'));
        if ($ifNoneMatch === '' && !empty($_SERVER['HTTP_IF_NONE_MATCH'])) {
            $ifNoneMatch = trim((string)$_SERVER['HTTP_IF_NONE_MATCH']);
        }
        if ($ifNoneMatch !== '' && ($ifNoneMatch === $etag || $ifNoneMatch === 'W/' . $etag)) {
            return new Response('', 304, $headers);
        }

        return new Response((string)$result['body'], 200, $headers);
    }
}
