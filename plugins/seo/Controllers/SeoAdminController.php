<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\JsonResponse;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\seo\Contracts\AssetCacheManagerInterface;
use DomainSystem\Plugins\seo\Contracts\PageSpeedAuditInterface;
use DomainSystem\Plugins\seo\Contracts\PageSpeedAuditRepositoryInterface;
use DomainSystem\Plugins\seo\Contracts\RedirectRepositoryInterface;
use Throwable;

/**
 * Controlador Administrativo do DomainSEO & Performance Hub (SRP / DIP).
 */
class SeoAdminController
{
    public function __construct(
        private readonly PageSpeedAuditInterface $auditService,
        private readonly PageSpeedAuditRepositoryInterface $auditRepo,
        private readonly ?SessionManagerInterface $session = null,
        private readonly ?AssetCacheManagerInterface $cacheManager = null,
        private readonly ?RedirectRepositoryInterface $redirectRepo = null
    ) {}

    public function index(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $latestPair = $this->auditRepo->getLatestPair();
        $history = $this->auditRepo->getHistory(15);
        $defaultUrl = $this->resolveDefaultUrl($request);
        $cacheStats = $this->cacheManager?->getStats() ?? [
            'directory'      => '',
            'exists'         => false,
            'file_count'     => 0,
            'total_bytes'    => 0,
            'formatted_size' => '0 B',
        ];

        $flash = $this->session ? $this->session->getFlash() : [];
        $flashMsg = $flash['msg'] ?? null;
        $flashType = $flash['type'] ?? null;

        $configuredApiKey = \DomainSystem\Plugins\seo\Services\PageSpeedAuditService::loadConfiguredApiKey();
        $content = $this->renderView('admin/performance', [
            'baseUrl'           => $baseUrl,
            'latestMobile'      => $latestPair['mobile'],
            'latestDesktop'     => $latestPair['desktop'],
            'history'           => $history,
            'defaultUrl'        => $defaultUrl,
            'publicTestUrl'     => $this->auditService->getPublicTestUrl($defaultUrl),
            'cacheStats'        => $cacheStats,
            'redirects'         => $this->redirectRepo ? $this->redirectRepo->listAll() : [],
            'flashMsg'          => $flashMsg,
            'flashType'         => $flashType,
            'csrfToken'         => $this->session ? (string)$this->session->getCsrfToken() : '',
            'hasApiKey'         => $configuredApiKey !== null && $configuredApiKey !== '',
            'pagespeedApiKey'   => $configuredApiKey ?? '',
        ]);

        return new ViewResponse($content);
    }

    public function runAudit(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->validateCsrf($request)) {
            if ($this->isAjax($request)) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'Token CSRF inválido ou expirado.',
                ], 403);
            }

            if ($this->session) {
                $this->session->setFlash('error', 'Token CSRF inválido ou expirado. Recarregue a página e tente novamente.');
            }
            return Response::redirect($baseUrl . '/admin/seo');
        }

        $defaultUrl = $this->resolveDefaultUrl($request);
        $targetUrl = trim((string)$request->input('url', $defaultUrl));
        if ($targetUrl === '') {
            $targetUrl = $defaultUrl;
        }

        // Proteção anti-SSRF: permite apenas URLs públicas seguras ou o próprio host configurado
        $ownHost = strtolower(trim((string)parse_url($defaultUrl, PHP_URL_HOST), '[]'));
        $targetHost = strtolower(trim((string)parse_url($targetUrl, PHP_URL_HOST), '[]'));
        $targetScheme = strtolower((string)parse_url($targetUrl, PHP_URL_SCHEME));
        $isOwnHost = ($ownHost !== '' && $targetHost === $ownHost && in_array($targetScheme, ['http', 'https'], true));
        if (!$isOwnHost && !\DomainSystem\Plugins\seo\Services\PageSpeedAuditService::isSafeRemoteUrl($targetUrl)) {
            if ($this->isAjax($request)) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'URL inválida ou bloqueada por política de segurança (SSRF).',
                ], 422);
            }
            if ($this->session) {
                $this->session->setFlash('error', 'URL inválida ou bloqueada por política de segurança.');
            }
            return Response::redirect($baseUrl . '/admin/seo');
        }

        $strategy = strtolower(trim((string)$request->input('strategy', 'mobile')));
        $runBoth = (bool)$request->input('both', false) || $strategy === 'both';

        $results = [];

        try {
            if (function_exists('set_time_limit')) {
                @set_time_limit(120);
            }

            if ($runBoth) {
                $mob = $this->auditService->audit($targetUrl, 'mobile');
                if (($mob['is_persistable'] ?? true) === true) {
                    $this->auditRepo->save($mob);
                }
                $results['mobile'] = $mob;

                $desk = $this->auditService->audit($targetUrl, 'desktop');
                if (($desk['is_persistable'] ?? true) === true) {
                    $this->auditRepo->save($desk);
                }
                $results['desktop'] = $desk;
            } else {
                $strat = in_array($strategy, ['mobile', 'desktop'], true) ? $strategy : 'mobile';
                $audit = $this->auditService->audit($targetUrl, $strat);
                if (($audit['is_persistable'] ?? true) === true) {
                    $this->auditRepo->save($audit);
                }
                $results[$strat] = $audit;
            }

            $fallbackNotice = null;
            foreach ($results as $res) {
                if (!empty($res['api_error'])) {
                    $fallbackNotice = trim((string)($res['metrics']['notice'] ?? $res['api_error']));
                    break;
                }
            }

            if ($fallbackNotice !== null) {
                if ($this->isAjax($request)) {
                    return new JsonResponse([
                        'success' => false,
                        'message' => $fallbackNotice,
                        'results' => $results,
                    ], 502);
                }

                if ($this->session) {
                    $this->session->setFlash('error', $fallbackNotice);
                }
                return Response::redirect($baseUrl . '/admin/seo');
            }

            if ($this->isAjax($request)) {
                return new JsonResponse([
                    'success' => true,
                    'message' => 'Auditoria de performance executada com sucesso!',
                    'results' => $results,
                ]);
            }

            if ($this->session) {
                $this->session->setFlash('success', 'Auditoria Google PageSpeed executada com sucesso!');
            }
        } catch (Throwable $e) {
            error_log('[DomainSEO] Falha ao executar auditoria: ' . $e->getMessage());
            if ($this->isAjax($request)) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'Falha ao executar auditoria de performance.',
                ], 500);
            }

            if ($this->session) {
                $this->session->setFlash('error', 'Falha ao executar auditoria de performance.');
            }
        }

        return Response::redirect($baseUrl . '/admin/seo');
    }

    public function clearCache(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->validateCsrf($request)) {
            if ($this->isAjax($request)) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'Token CSRF inválido ou expirado.',
                ], 403);
            }

            if ($this->session) {
                $this->session->setFlash('error', 'Token CSRF inválido ou expirado.');
            }
            return Response::redirect($baseUrl . '/admin/seo');
        }

        $deleted = $this->cacheManager ? $this->cacheManager->clearAll() : 0;
        $stats = $this->cacheManager ? $this->cacheManager->getStats() : [
            'file_count'     => 0,
            'total_bytes'    => 0,
            'formatted_size' => '0 B',
        ];

        $message = $deleted > 0
            ? "Cache limpo com sucesso! {$deleted} arquivo(s) minificado(s) removido(s)."
            : 'O cache de assets já estava limpo.';

        if ($this->isAjax($request)) {
            return new JsonResponse([
                'success'       => true,
                'deleted_files' => $deleted,
                'stats'         => $stats,
                'message'       => $message,
            ]);
        }

        if ($this->session) {
            $this->session->setFlash('success', $message);
        }

        return Response::redirect($baseUrl . '/admin/seo');
    }

    public function saveSettings(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->validateCsrf($request)) {
            if ($this->isAjax($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido ou expirado.'], 403);
            }
            if ($this->session) {
                $this->session->setFlash('error', 'Token CSRF inválido ou expirado.');
            }
            return Response::redirect($baseUrl . '/admin/seo');
        }

        $apiKey = trim((string)$request->input('pagespeed_api_key', ''));
        $settingsDir = dirname(__DIR__, 4) . '/config/plugins';
        if (!is_dir($settingsDir)) {
            @mkdir($settingsDir, 0755, true);
        }
        $settingsFile = $settingsDir . '/seo_settings.json';
        $payload = json_encode([
            'pagespeed_api_key' => $apiKey,
            'updated_at'        => date('Y-m-d H:i:s'),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($payload !== false) {
            @file_put_contents($settingsFile, $payload, LOCK_EX);
        }

        $msg = $apiKey !== ''
            ? 'Chave da API Google PageSpeed salva com sucesso!'
            : 'Chave da API Google PageSpeed removida.';

        if ($this->isAjax($request)) {
            return new JsonResponse(['success' => true, 'message' => $msg]);
        }
        if ($this->session) {
            $this->session->setFlash('success', $msg);
        }
        return Response::redirect($baseUrl . '/admin/seo');
    }

    public function getAiFeed(Request $request): ResponseInterface
    {
        $summary = $this->auditRepo->getSummaryForAi();
        return new JsonResponse($summary);
    }

    /**
     * Resolve dinamicamente a URL pública padrão do site atual (sem domínio hardcoded).
     */
    public function resolveDefaultUrl(?Request $request = null): string
    {
        if (defined('BASE_URL') && is_string(BASE_URL)) {
            $base = rtrim(trim(BASE_URL), '/');
            if ($base !== '' && preg_match('#^https?://#i', $base)) {
                return $base;
            }
        }

        $host = '';
        if ($request !== null) {
            $host = trim((string)$request->header('Host'));
        }
        if ($host === '' && !empty($_SERVER['HTTP_HOST'])) {
            $host = trim((string)$_SERVER['HTTP_HOST']);
        }

        if ($host !== '' && preg_match('/^[a-z0-9.\-:\[\]]+$/i', $host)) {
            $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? null) == 443)
                || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
            $scheme = $https ? 'https' : 'http';
            $basePath = defined('BASE_URL') && is_string(BASE_URL) && str_starts_with(BASE_URL, '/')
                ? rtrim(BASE_URL, '/')
                : '';
            return $scheme . '://' . $host . $basePath;
        }

        return 'http://localhost';
    }

    private function validateCsrf(Request $request): bool
    {
        // Fail-closed: sem sessão válida, nenhuma mutação administrativa é autorizada
        if ($this->session === null) {
            return false;
        }

        $expected = (string)$this->session->getCsrfToken();
        if ($expected === '') {
            return false;
        }

        $provided = (string)$request->input('csrf_token', '');
        if ($provided === '') {
            $provided = (string)$request->header('X-CSRF-Token');
        }

        return $provided !== '' && hash_equals($expected, $provided);
    }

    private function renderView(string $viewName, array $data = []): string
    {
        $viewFile = dirname(__DIR__) . '/views/' . ltrim($viewName, '/\\') . '.php';
        if (!is_file($viewFile)) {
            return "<div style='padding:24px; color:#fff;'><h1>DomainSEO</h1><p>Visualização {$viewName} não encontrada.</p></div>";
        }

        ob_start();
        extract($data, EXTR_SKIP);
        include $viewFile;
        return (string)ob_get_clean();
    }

    private function isAjax(Request $request): bool
    {
        return str_contains(strtolower((string)$request->header('Accept')), 'application/json')
            || str_contains(strtolower((string)$request->header('X-Requested-With')), 'xmlhttprequest');
    }
}
