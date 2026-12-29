<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\analytics\Middlewares;

use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\JsonResponse;

/**
 * Injeta o script leve de telemetria (pageview + cliques [data-track]) apenas em páginas HTML públicas,
 * ignorando rotas administrativas, APIs, webhooks e sessões logadas de administradores.
 */
final class AnalyticsTrackerMiddleware
{
    public function __construct(private readonly ?SessionManagerInterface $session = null)
    {
    }

    public function handle(Request $request, callable $next, array $routeConfig = []): mixed
    {
        $response = $next($request);

        if (!$response instanceof Response || $response instanceof JsonResponse) {
            return $response;
        }

        $uri = (string)(strtok($request->uri(), '?') ?: '/');
        $normalizedUri = '/' . trim($uri, '/');
        $contentType = strtolower((string)$response->getHeader('Content-Type'));

        if (str_contains($contentType, 'application/json') || str_contains($contentType, 'application/xml') || str_contains($contentType, 'text/xml')) {
            return $response;
        }

        if (
            $normalizedUri === '/login' ||
            $normalizedUri === '/logout' ||
            str_starts_with($normalizedUri, '/admin') ||
            str_starts_with($normalizedUri, '/cockpit') ||
            str_starts_with($normalizedUri, '/installer') ||
            str_starts_with($normalizedUri, '/api') ||
            str_starts_with($normalizedUri, '/webhook')
        ) {
            return $response;
        }

        if ($this->session !== null) {
            $role = strtolower((string)$this->session->get('user_role', ''));
            if ($this->session->has('user_id') && in_array($role, ['admin', 'manager', 'editor', 'support'], true)) {
                return $response;
            }
        }

        $html = $response->getContent();
        if (!is_string($html) || stripos($html, '</body>') === false || str_contains($html, 'data-ds-analytics-tracker')) {
            return $response;
        }

        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $endpoint = htmlspecialchars($baseUrl . '/api/analytics/track', ENT_QUOTES, 'UTF-8');

        $trackerScript = <<<HTML
<script data-ds-analytics-tracker="1">
(function(){
  var ep = "{$endpoint}";
  function send(payload){
    try {
      var body = JSON.stringify(payload);
      if (navigator.sendBeacon) {
        navigator.sendBeacon(ep, new Blob([body], {type: 'application/json'}));
      } else {
        fetch(ep, {method:'POST', headers:{'Content-Type':'application/json'}, body:body, keepalive:true}).catch(function(){});
      }
    } catch(e){}
  }
  document.addEventListener('DOMContentLoaded', function(){
    send({type:'pageview', source: window.location.pathname || '/'});
    document.querySelectorAll('[data-track]').forEach(function(btn){
      btn.addEventListener('click', function(){
        var src = this.getAttribute('data-track') || 'click';
        send({type:'click', source: src});
      });
    });
  });
})();
</script>
HTML;

        $pos = strripos($html, '</body>');
        if ($pos !== false) {
            $html = substr($html, 0, $pos) . $trackerScript . "\n" . substr($html, $pos);
            $response->setContent($html);
        }

        return $response;
    }
}
