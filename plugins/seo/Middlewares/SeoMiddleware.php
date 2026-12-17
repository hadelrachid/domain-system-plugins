<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Middlewares;

use Closure;
use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Core\Contracts\MiddlewareInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Plugins\seo\Contracts\HtmlOptimizerInterface;
use DomainSystem\Plugins\seo\Contracts\SeoManagerInterface;

class SeoMiddleware implements MiddlewareInterface
{
    private HtmlOptimizerInterface $htmlOptimizer;
    private SeoManagerInterface $seo;
    /** @var EventDispatcherInterface|callable|null */
    private $events;
    private ?SessionManagerInterface $session;

    /**
     * @param EventDispatcherInterface|callable|null $events
     */
    public function __construct(
        HtmlOptimizerInterface $htmlOptimizer,
        SeoManagerInterface $seo,
        EventDispatcherInterface|callable|null $events = null,
        ?SessionManagerInterface $session = null
    ) {
        $this->htmlOptimizer = $htmlOptimizer;
        $this->seo = $seo;
        $this->events = $events;
        $this->session = $session;
    }

    public function handle(Request $request, Closure $next, array $routeConfig = []): mixed
    {
        $uri = strtok($request->uri(), '?') ?: '/';

        // 0. Negociação de conteúdo Markdown para agentes de IA na Home (`Accept: text/markdown`)
        $acceptHeader = strtolower((string)($request->server['HTTP_ACCEPT'] ?? ''));
        if (
            $uri === '/'
            && strtoupper((string)($request->server['REQUEST_METHOD'] ?? 'GET')) === 'GET'
            && str_contains($acceptHeader, 'text/markdown')
            && (!str_contains($acceptHeader, 'text/html') || strpos($acceptHeader, 'text/markdown') < strpos($acceptHeader, 'text/html'))
        ) {
            return $this->buildAgentMarkdownResponse($request);
        }

        // 1. Executa a rota (Controller)
        $response = $next($request);

        // Se for JsonResponse, 3xx Redirect, rota admin/API/webhook/feeds ou resposta não-HTML (JSON/XML/texto puro), ignora minificação/envelopamento
        $contentType = strtolower((string)($response instanceof Response ? $response->getHeader('Content-Type') : ''));
        $statusCode = $response instanceof Response ? $response->getStatusCode() : 200;
        if (
            $response instanceof \DomainSystem\Core\Http\Responses\JsonResponse ||
            ($statusCode >= 300 && $statusCode < 400) ||
            strpos($uri, '/admin') === 0 ||
            strpos($uri, '/api') === 0 ||
            strpos($uri, '/webhook') === 0 ||
            strpos($uri, '/checkout/process') === 0 ||
            strpos($uri, '/feed/') === 0 ||
            strpos($uri, '/media/') === 0 ||
            strpos($uri, '/.well-known/') === 0 ||
            $uri === '/sitemap.xml' ||
            $uri === '/robots.txt' ||
            $uri === '/llms.txt' ||
            str_contains($contentType, 'application/json') ||
            str_contains($contentType, 'application/xml') ||
            str_contains($contentType, 'text/xml') ||
            str_contains($contentType, 'text/plain') ||
            str_contains($contentType, 'text/markdown') ||
            ($contentType !== '' && !str_contains($contentType, 'text/html'))
        ) {
            return $response;
        }

        // Se retornou uma Response, aplica a mágica
        if ($response instanceof Response) {
            if ($uri === '/') {
                $response->setHeader('Link', '</llms.txt>; rel="describedby"; type="text/markdown", </sitemap.xml>; rel="sitemap"; type="application/xml", </.well-known/mcp/server-card.json>; rel="service-desc"; type="application/json"');
                $response->setHeader('Vary', 'Accept');
            }
            if ($this->isNoIndexRoute($uri, $request)) {
                $response->setHeader('X-Robots-Tag', 'noindex, nofollow');
            }
            $content = $response->getContent();
            
            // 2. Verifica se o HTML retornado é apenas um fragmento (não tem tag <html>)
            if (stripos($content, '<html') === false && !empty(trim($content))) {
                
                $siteState = new \DomainSystem\Core\Theme\EnvSiteState();
                $themeName = $siteState->getActiveTheme();
                $baseRoot = dirname(__DIR__, 4);
                $resolver = new \DomainSystem\Core\Theme\SafeThemeResolver([
                    $baseRoot . '/themes',
                    $baseRoot . '/src/Plugins/flextheme/themes'
                ]);
                $themeDir = $resolver->resolveThemePath($themeName);
                
                $mainLayout = file_exists($themeDir . '/layouts/main.php')
                    ? $themeDir . '/layouts/main.php'
                    : ($baseRoot . '/src/Plugins/flextheme/themes/default/layouts/main.php');

                if (file_exists($mainLayout)) {
                    $seo = $this->seo;
                    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
                    $baseEnv = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
                    $originUrl = preg_match('#^https?://#i', $baseEnv)
                        ? $baseEnv
                        : ($host !== '' ? $scheme . '://' . $host . $baseEnv : $baseEnv);

                    $isAdmin = false;
                    if ($this->session !== null) {
                        $role = strtolower((string)$this->session->get('user_role', ''));
                        $isAdmin = in_array($role, ['admin', 'superadmin', 'super_admin'], true)
                            || (bool)$this->session->get('is_admin', false)
                            || (int)$this->session->get('admin_id', 0) > 0;
                    }

                    $layoutData = [
                        'origin_url'        => $originUrl,
                        'customer_id'       => $this->session !== null ? (int)$this->session->get('customer_id', 0) : 0,
                        'customer_name'     => $this->session !== null ? (string)$this->session->get('customer_name', '') : '',
                        'is_admin'          => $isAdmin,
                        'csrf_token'        => $this->session !== null ? (string)$this->session->getCsrfToken() : '',
                        'request_path'      => $uri,
                        'current_cat'       => trim((string)$request->input('cat', '')),
                        'current_q'         => trim((string)$request->input('q', '')),
                        'current_sort'      => trim((string)$request->input('sort', '')),
                        'current_dept_code' => '',
                    ];
                    if ($this->events !== null) {
                        $filteredLayout = is_callable($this->events)
                            ? ($this->events)($layoutData, $themeName, $request)
                            : $this->events->applyFilters('theme.layout.data', $layoutData, $themeName, $request);
                        if (is_array($filteredLayout)) {
                            $layoutData = $filteredLayout;
                        }
                    }
                    // Envelopa o fragmento dentro do layout
                    ob_start();
                    require $mainLayout;
                    $content = ob_get_clean();

                    // 2.1. SEO Internacional (DomainMultiLang): ajusta <html lang> e injeta hreflang
                    if (isset($layoutData['i18n']) && is_array($layoutData['i18n'])) {
                        $content = $this->applyInternationalSeo((string)$content, $layoutData['i18n'], $originUrl, $uri);
                    }
                }
            }

            // 3. Minifica tudo (Motor SEO)
            $optimizedHtml = $this->htmlOptimizer->compressHtml($content);
            $response->setContent($optimizedHtml);
        }

        return $response;
    }

    private function isNoIndexRoute(string $uri, Request $request): bool
    {
        $path = '/' . ltrim(strtolower($uri), '/');
        foreach ([
            '/entrar',
            '/login',
            '/cadastro',
            '/sair',
            '/checkout',
            '/carrinho',
            '/minha-conta',
            '/meus-pedidos',
            '/conta',
            '/rastrear',
            '/desejos',
            '/aluno',
            '/i18n',
        ] as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        if (trim((string)$request->input('redirect', '')) !== '') {
            return true;
        }

        return false;
    }

    /**
     * Ajusta `<html lang="...">` conforme o idioma ativo do DomainMultiLang (`$layoutData['i18n']`).
     * Nota SEO: tags `hreflang` só devem ser emitidas quando houver URLs distintas por idioma,
     * nunca apontando idiomas diferentes para a mesma URL canônica.
     *
     * @param array<string, mixed> $i18n
     */
    private function applyInternationalSeo(string $html, array $i18n, string $originUrl, string $uri): string
    {
        $locale = preg_replace('/[^a-zA-Z-]/', '', (string)($i18n['locale'] ?? '')) ?: '';
        if ($locale !== '') {
            if (preg_match('/<html\b[^>]*\blang=["\'][^"\']*["\']/i', $html) === 1) {
                $html = (string)preg_replace(
                    '/(<html\b[^>]*\blang=["\'])[^"\']*(["\'])/i',
                    '${1}' . htmlspecialchars($locale, ENT_QUOTES, 'UTF-8') . '${2}',
                    $html,
                    1
                );
            } else {
                $html = (string)preg_replace(
                    '/<html\b/i',
                    '<html lang="' . htmlspecialchars($locale, ENT_QUOTES, 'UTF-8') . '"',
                    $html,
                    1
                );
            }
        }

        return $html;
    }

    private function buildAgentMarkdownResponse(Request $request): Response
    {
        $baseUrl = '';
        if (defined('BASE_URL') && trim((string)BASE_URL) !== '' && preg_match('#^https?://#i', trim((string)BASE_URL))) {
            $baseUrl = rtrim(trim((string)BASE_URL), '/');
        } else {
            $host = trim((string)($request->server['HTTP_HOST'] ?? $request->server['SERVER_NAME'] ?? 'localhost'));
            if (!preg_match('/^[a-z0-9.\-:\[\]]+$/i', $host)) {
                $host = 'localhost';
            }
            $https = (!empty($request->server['HTTPS']) && strtolower((string)$request->server['HTTPS']) !== 'off')
                || ((string)($request->server['SERVER_PORT'] ?? '') === '443')
                || (strtolower((string)($request->server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
            $baseUrl = ($https ? 'https' : 'http') . '://' . $host;
        }

        $markdown = '';
        if (defined('DOMAIN_SYSTEM_ROOT')) {
            $cachedLlms = rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') . '/temp/seo_cache/llms.txt';
            if (is_file($cachedLlms)) {
                $raw = @file_get_contents($cachedLlms);
                if (is_string($raw) && trim($raw) !== '') {
                    $markdown = $raw;
                }
            }
        }

        if ($markdown === '') {
            $host = parse_url($baseUrl, PHP_URL_HOST) ?: 'DomainSystem';
            $markdown = implode("\n", [
                "# {$host}",
                '',
                '> Official storefront, product catalog, and editorial hub powered by DomainSystem OS.',
                '',
                '## Core Resources',
                "- [Full Agent Directory (llms.txt)]({$baseUrl}/llms.txt)",
                "- [Catalog]({$baseUrl}/loja)",
                "- [Blog]({$baseUrl}/blog)",
                "- [About & Contact]({$baseUrl}/sobre)",
                "- [XML Sitemap]({$baseUrl}/sitemap.xml)",
                "- [Google Shopping Feed]({$baseUrl}/feed/google-shopping.xml)",
                "- [MCP Server Card]({$baseUrl}/.well-known/mcp/server-card.json)",
            ]) . "\n";
        }

        return new Response($markdown, 200, [
            'Content-Type'  => 'text/markdown; charset=UTF-8',
            'Vary'          => 'Accept',
            'Cache-Control' => 'public, max-age=900',
            'Link'          => '</llms.txt>; rel="describedby"; type="text/markdown", </sitemap.xml>; rel="sitemap"; type="application/xml", </.well-known/mcp/server-card.json>; rel="service-desc"; type="application/json"',
        ]);
    }
}
