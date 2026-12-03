<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Middlewares;

use Closure;
use DomainSystem\Core\Contracts\MiddlewareInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Plugins\seo\Contracts\RedirectRepositoryInterface;
use DomainSystem\Plugins\seo\Contracts\RedirectResolverInterface;
use Throwable;

/**
 * Middleware leve de Redirecionamentos 301/302 (Anti-404).
 * Executa antes do dispatch (via router.before_dispatch) apenas em GET/HEAD de rotas públicas.
 */
class RedirectMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly RedirectResolverInterface $resolver,
        private readonly RedirectRepositoryInterface $repository
    ) {}

    public function handle(Request $request, Closure $next, array $routeConfig = []): mixed
    {
        $redirectResponse = $this->resolveRedirectResponse($request->uri(), $request->method());
        if ($redirectResponse !== null) {
            return $redirectResponse;
        }

        return $next($request);
    }

    /**
     * Resolve e constrói a Response 301/302 caso o URI possua regra cadastrada.
     * Reutilizado tanto no hook `router.before_dispatch` (anti-404 multi-segmento)
     * quanto no pipeline global de middlewares.
     */
    public function resolveRedirectResponse(string $rawUri, string $method = 'GET'): ?Response
    {
        $upperMethod = strtoupper($method);
        if ($upperMethod !== 'GET' && $upperMethod !== 'HEAD') {
            return null;
        }

        $uri = strtok($rawUri, '?') ?: '/';
        if (
            $uri === '/' ||
            str_starts_with($uri, '/admin') ||
            str_starts_with($uri, '/api') ||
            str_starts_with($uri, '/webhook') ||
            str_starts_with($uri, '/assets/')
        ) {
            return null;
        }

        try {
            $match = $this->resolver->resolve($uri);
            if ($match === null) {
                return null;
            }

            try {
                $this->repository->recordHit((int)$match['id']);
            } catch (Throwable $e) {
                // Falha de telemetria nunca bloqueia o redirecionamento
            }

            $target = (string)$match['target_url'];
            $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
            if (
                $baseUrl !== '' &&
                str_starts_with($target, '/') &&
                $target !== $baseUrl &&
                !str_starts_with($target, $baseUrl . '/')
            ) {
                $target = $baseUrl . $target;
            }

            $code = (int)$match['status_code'];
            return new Response('', $code, [
                'Location'      => $target,
                'Cache-Control' => $code === 301 ? 'public, max-age=86400' : 'no-cache, no-store, must-revalidate',
            ]);
        } catch (Throwable $e) {
            // Isolamento gracioso: nunca derruba o frontend se a tabela não estiver acessível
            return null;
        }
    }
}
