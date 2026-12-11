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
        // 1. Executa a rota (Controller)
        $response = $next($request);

        // Se for JsonResponse, 3xx Redirect, rota admin/API/webhook/feeds ou resposta não-HTML (JSON/XML/texto puro), ignora minificação/envelopamento
        $uri = strtok($request->uri(), '?') ?: '/';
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
            $uri === '/sitemap.xml' ||
            $uri === '/robots.txt' ||
            str_contains($contentType, 'application/json') ||
            str_contains($contentType, 'application/xml') ||
            str_contains($contentType, 'text/xml') ||
            str_contains($contentType, 'text/plain')
        ) {
            return $response;
        }

        // Se retornou uma Response, aplica a mágica
        if ($response instanceof Response) {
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

    /**
     * Ajusta `<html lang="...">` e injeta tags `<link rel="alternate" hreflang="...">`
     * quando o plugin DomainMultiLang (`$layoutData['i18n']`) estiver ativo.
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

        $enabledLocales = is_array($i18n['enabled_locales'] ?? null) ? $i18n['enabled_locales'] : [];
        if (count($enabledLocales) > 1 && stripos($html, 'hreflang=') === false && stripos($html, '</head>') !== false) {
            $cleanPath = '/' . ltrim(explode('?', $uri)[0], '/');
            $absUrl = rtrim($originUrl, '/') . $cleanPath;
            $escUrl = htmlspecialchars($absUrl, ENT_QUOTES, 'UTF-8');
            $tags = '';
            foreach ($enabledLocales as $loc) {
                $safeLoc = preg_replace('/[^a-zA-Z-]/', '', (string)$loc);
                if ($safeLoc !== '') {
                    $tags .= '<link rel="alternate" hreflang="' . htmlspecialchars($safeLoc, ENT_QUOTES, 'UTF-8') . '" href="' . $escUrl . '">';
                }
            }
            if ($tags !== '') {
                $tags .= '<link rel="alternate" hreflang="x-default" href="' . $escUrl . '">';
                $html = (string)preg_replace('/<\/head>/i', $tags . '</head>', $html, 1);
            }
        }

        return $html;
    }
}
