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

            $apiErrorMsg = null;

            if ($runBoth) {
                $mob = $this->auditService->audit($targetUrl, 'mobile');
                if (!empty($mob['api_error'])) {
                    $apiErrorMsg = trim((string)$mob['api_error']);
                } else {
                    if (($mob['is_persistable'] ?? true) === true) {
                        $this->auditRepo->save($mob);
                    }
                    $results['mobile'] = $mob;

                    $desk = $this->auditService->audit($targetUrl, 'desktop');
                    if (!empty($desk['api_error'])) {
                        $apiErrorMsg = trim((string)$desk['api_error']);
                    } else {
                        if (($desk['is_persistable'] ?? true) === true) {
                            $this->auditRepo->save($desk);
                        }
                        $results['desktop'] = $desk;
                    }
                }
            } else {
                $strat = in_array($strategy, ['mobile', 'desktop'], true) ? $strategy : 'mobile';
                $audit = $this->auditService->audit($targetUrl, $strat);
                if (!empty($audit['api_error'])) {
                    $apiErrorMsg = trim((string)$audit['api_error']);
                } else {
                    if (($audit['is_persistable'] ?? true) === true) {
                        $this->auditRepo->save($audit);
                    }
                    $results[$strat] = $audit;
                }
            }

            if ($apiErrorMsg !== null && $apiErrorMsg !== '') {
                if ($this->isAjax($request)) {
                    return new JsonResponse([
                        'success' => false,
                        'message' => $apiErrorMsg,
                        'results' => [],
                    ], 502);
                }

                if ($this->session) {
                    $this->session->setFlash('error', $apiErrorMsg);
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
     * Gera e baixa o relatório consolidado de otimização em formato Markdown (.md)
     * pronto para arquivamento, auditoria ou envio direto para a I.A.
     */
    public function downloadMarkdownReport(Request $request): ResponseInterface
    {
        $latestPair = $this->auditRepo->getLatestPair();
        $defaultUrl = $this->resolveDefaultUrl($request);
        $markdown = self::buildMarkdownReport(
            $latestPair['mobile'] ?? null,
            $latestPair['desktop'] ?? null,
            $defaultUrl
        );

        $filename = 'relatorio-pagespeed-' . date('Y-m-d-His') . '.md';
        return new Response($markdown, 200, [
            'Content-Type'        => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Monta o documento Markdown (.md) a partir das últimas medições Mobile e Desktop.
     *
     * @param array<string, mixed>|null $mobile
     * @param array<string, mixed>|null $desktop
     */
    public static function buildMarkdownReport(?array $mobile, ?array $desktop, string $defaultUrl = ''): string
    {
        $targetUrl = (string)($mobile['url'] ?? $desktop['url'] ?? $defaultUrl);
        $generatedAt = date('Y-m-d H:i:s');

        $fmtVal = static function (?array $row, string $key, string $fallback = '--'): string {
            if ($row === null || !isset($row[$key]) || $row[$key] === '' || $row[$key] === null) {
                return $fallback;
            }
            return (string)$row[$key];
        };

        $lines = [
            '# Relatório de Otimização Google PageSpeed & SEO',
            '',
            '- **URL analisada:** ' . ($targetUrl !== '' ? $targetUrl : 'Não informada'),
            '- **Gerado em:** ' . $generatedAt,
            '- **Fonte Mobile:** ' . ($mobile ? (($mobile['source'] ?? '') === 'google_pagespeed_api' ? 'Google PageSpeed API v5' : (string)($mobile['source'] ?? 'N/A')) : 'Sem medição'),
            '- **Fonte Desktop:** ' . ($desktop ? (($desktop['source'] ?? '') === 'google_pagespeed_api' ? 'Google PageSpeed API v5' : (string)($desktop['source'] ?? 'N/A')) : 'Sem medição'),
            '',
            '## 1. Resumo dos 4 Pilares Lighthouse & Core Web Vitals',
            '',
            '| Métrica | Mobile | Desktop |',
            '| :--- | :---: | :---: |',
            '| **Performance** | ' . $fmtVal($mobile, 'score') . ' | ' . $fmtVal($desktop, 'score') . ' |',
            '| **SEO** | ' . $fmtVal($mobile, 'seo_score') . ' | ' . $fmtVal($desktop, 'seo_score') . ' |',
            '| **Acessibilidade** | ' . $fmtVal($mobile, 'accessibility_score') . ' | ' . $fmtVal($desktop, 'accessibility_score') . ' |',
            '| **Práticas Recomendadas** | ' . $fmtVal($mobile, 'best_practices_score') . ' | ' . $fmtVal($desktop, 'best_practices_score') . ' |',
            '| **LCP** | ' . $fmtVal($mobile, 'lcp') . ' | ' . $fmtVal($desktop, 'lcp') . ' |',
            '| **CLS** | ' . $fmtVal($mobile, 'cls') . ' | ' . $fmtVal($desktop, 'cls') . ' |',
            '| **INP** | ' . $fmtVal($mobile, 'inp') . ' | ' . $fmtVal($desktop, 'inp') . ' |',
            '| **FCP** | ' . $fmtVal($mobile, 'fcp') . ' | ' . $fmtVal($desktop, 'fcp') . ' |',
            '| **TTFB** | ' . $fmtVal($mobile, 'ttfb') . ' | ' . $fmtVal($desktop, 'ttfb') . ' |',
            '',
        ];

        $renderOpportunities = static function (string $title, ?array $row) use (&$lines): void {
            $lines[] = '## ' . $title;
            $lines[] = '';
            $ops = is_array($row['opportunities'] ?? null) ? $row['opportunities'] : [];
            if ($ops === []) {
                $lines[] = '_Nenhuma oportunidade crítica pendente nesta estratégia._';
                $lines[] = '';
                return;
            }
            foreach ($ops as $idx => $op) {
                if (!is_array($op)) {
                    continue;
                }
                $opTitle = (string)($op['title'] ?? 'Oportunidade');
                $savings = trim((string)($op['savings'] ?? ''));
                $desc = trim((string)($op['description'] ?? ''));
                $badge = $savings !== '' ? " (`{$savings}`)" : '';
                $lines[] = '### ' . ($idx + 1) . '. ' . $opTitle . $badge;
                if ($desc !== '') {
                    $lines[] = $desc;
                }
                $files = is_array($op['files'] ?? null) ? $op['files'] : [];
                if ($files !== []) {
                    $lines[] = '';
                    $lines[] = '**Arquivos / Recursos:**';
                    foreach ($files as $f) {
                        $lines[] = '- `' . (string)$f . '`';
                    }
                }
                $lines[] = '';
            }
        };

        $renderOpportunities('2. Oportunidades de Otimização — Mobile', $mobile);
        $renderOpportunities('3. Oportunidades de Otimização — Desktop', $desktop);

        $lines[] = '---';
        $lines[] = '_Relatório gerado automaticamente pelo DomainSEO & Performance Hub._';

        return implode("\n", $lines) . "\n";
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
