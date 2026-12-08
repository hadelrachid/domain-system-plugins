<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Services;

use DomainSystem\Plugins\seo\Contracts\PageSpeedAuditInterface;
use Throwable;

/**
 * Serviço de Auditoria de Performance integrado ao Google PageSpeed Insights API (v5)
 * com Profiler Local de Contingência e Geração de Diagnósticos para I.A.
 */
class PageSpeedAuditService implements PageSpeedAuditInterface
{
    private string $googleApiEndpoint = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';
    private ?string $apiKey;
    private int $timeoutSeconds;

    public function __construct(?string $apiKey = null, int $timeoutSeconds = 60)
    {
        $this->apiKey = $apiKey ?: self::loadConfiguredApiKey();
        $this->timeoutSeconds = $timeoutSeconds;
    }

    /**
     * Carrega a Google PageSpeed API Key salva no painel (`config/plugins/seo_settings.json`)
     * ou na variável de ambiente `PAGESPEED_API_KEY`.
     */
    public static function loadConfiguredApiKey(): ?string
    {
        $settingsFile = dirname(__DIR__, 4) . '/config/plugins/seo_settings.json';
        if (is_file($settingsFile)) {
            $raw = @file_get_contents($settingsFile);
            if ($raw !== false) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && !empty($decoded['pagespeed_api_key'])) {
                    $key = trim((string)$decoded['pagespeed_api_key']);
                    if ($key !== '') {
                        return $key;
                    }
                }
            }
        }

        $envKey = getenv('PAGESPEED_API_KEY');
        return is_string($envKey) && trim($envKey) !== '' ? trim($envKey) : null;
    }

    public function getPublicTestUrl(string $url, string $strategy = 'mobile'): string
    {
        $cleanUrl = trim($url);
        return 'https://pagespeed.web.dev/analysis?url=' . rawurlencode($cleanUrl);
    }

    public function audit(string $url, string $strategy = 'mobile'): array
    {
        $strategy = strtolower($strategy) === 'desktop' ? 'desktop' : 'mobile';
        $targetUrl = $this->normalizeTargetUrl($url);
        $now = date('Y-m-d H:i:s');

        // Se a URL for manifestamente local (localhost/127.0.0.1), os servidores do Google não a alcançarão
        if ($this->isLocalAddress($targetUrl)) {
            return $this->runLocalProfiler($targetUrl, $strategy, $now);
        }

        $apiErrorDetail = '';
        try {
            $googleReport = $this->fetchFromGoogleApi($targetUrl, $strategy);
            if (!empty($googleReport) && isset($googleReport['lighthouseResult'])) {
                return $this->parseGoogleLighthouseReport($targetUrl, $strategy, $googleReport, $now);
            }
        } catch (Throwable $e) {
            $apiErrorDetail = $e->getMessage();
            error_log('[DomainSEO] Google PageSpeed API fallback para Profiler Local: ' . $apiErrorDetail);
        }

        $notice = $apiErrorDetail !== ''
            ? "API Google indisponível ({$apiErrorDetail}); executada auditoria com o Profiler Nativo de contingência."
            : 'API Google indisponível no momento; executada auditoria com o Profiler Nativo de contingência.';

        return $this->runLocalProfiler($targetUrl, $strategy, $now, $notice, $apiErrorDetail);
    }

    /**
     * Monta a URL oficial da API v5 do Google PageSpeed Insights consultando
     * os 4 pilares Lighthouse em uma única chamada.
     */
    public function buildGoogleApiUrl(string $url, string $strategy): string
    {
        $strategy = strtolower($strategy) === 'desktop' ? 'desktop' : 'mobile';
        $parts = [
            'url=' . rawurlencode($url),
            'strategy=' . rawurlencode($strategy),
            'category=performance',
            'category=seo',
            'category=accessibility',
            'category=best-practices',
            'locale=pt-BR',
        ];

        if (!empty($this->apiKey)) {
            $parts[] = 'key=' . rawurlencode($this->apiKey);
        }

        return $this->googleApiEndpoint . '?' . implode('&', $parts);
    }

    /**
     * Consulta a API pública oficial do Google PageSpeed Insights (v5).
     * Não exige Google Cloud Console nem faturamento; opera via endpoint público.
     *
     * @return array<string, mixed>
     */
    protected function fetchFromGoogleApi(string $url, string $strategy): array
    {
        $apiUrl = $this->buildGoogleApiUrl($url, $strategy);

        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT      => 'DomainSEO-Engine/2.9 (Performance & 4-Pillars Audit Runner)',
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
            ],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false || $httpCode !== 200) {
            throw new \RuntimeException(self::extractGoogleApiErrorMessage(is_string($response) ? $response : '', (int)$httpCode, (string)$curlError));
        }

        $data = json_decode((string)$response, true);
        return is_array($data) ? $data : [];
    }

    /**
     * Extrai a mensagem real de erro retornada pela Google PageSpeed API v5
     * e adiciona orientação acionável para HTTP 403 (PERMISSION_DENIED) e HTTP 429.
     */
    public static function extractGoogleApiErrorMessage(string $responseBody, int $httpCode, string $curlError = ''): string
    {
        if ($curlError !== '') {
            return "Google PageSpeed API HTTP {$httpCode}: {$curlError}";
        }

        $decoded = json_decode($responseBody, true);
        $apiMessage = is_array($decoded) ? trim((string)($decoded['error']['message'] ?? '')) : '';
        $apiStatus = is_array($decoded) ? trim((string)($decoded['error']['status'] ?? '')) : '';
        $serviceName = '';
        if (is_array($decoded['error']['details'] ?? null)) {
            foreach ($decoded['error']['details'] as $detailItem) {
                if (is_array($detailItem) && !empty($detailItem['metadata']['service'])) {
                    $serviceName = trim((string)$detailItem['metadata']['service']);
                    break;
                }
            }
        }
        $serviceSuffix = $serviceName !== '' ? " no serviço {$serviceName}" : '';
        $statusSuffix = $apiStatus !== '' ? " — {$apiStatus}" : '';

        if ($httpCode === 403 || strtoupper($apiStatus) === 'PERMISSION_DENIED') {
            $detail = $apiMessage !== '' ? " (\"{$apiMessage}\")" : '';
            return "O Google retornou HTTP {$httpCode}{$statusSuffix}{$serviceSuffix}{$detail}. Ative a 'PageSpeed Insights API' no Google Cloud Console e remova restrições de HTTP Referrer da chave.";
        }

        if ($httpCode === 429) {
            return "O Google retornou HTTP 429{$statusSuffix}{$serviceSuffix} (cota excedida). Configure ou verifique sua Google PageSpeed API Key gratuita.";
        }

        if ($apiMessage !== '') {
            return "O Google retornou HTTP {$httpCode}{$statusSuffix}{$serviceSuffix} (\"{$apiMessage}\").";
        }

        return "O Google retornou HTTP {$httpCode}: Resposta inválida.";
    }

    /**
     * Interpreta a payload bruta do Lighthouse (4 pilares) e extrai métricas e oportunidades.
     *
     * @param array<string, mixed> $report
     * @return array<string, mixed>
     */
    public function parseGoogleLighthouseReport(string $url, string $strategy, array $report, string $now): array
    {
        $lh = $report['lighthouseResult'] ?? [];
        $categories = $lh['categories'] ?? [];
        $audits = $lh['audits'] ?? [];

        // 1. Pontuações dos 4 Pilares Lighthouse (0 a 100)
        $score = (int)round(((float)($categories['performance']['score'] ?? 0.0)) * 100);
        $seoScore = isset($categories['seo']['score']) && is_numeric($categories['seo']['score'])
            ? (int)round(((float)$categories['seo']['score']) * 100)
            : null;
        $accessibilityScore = isset($categories['accessibility']['score']) && is_numeric($categories['accessibility']['score'])
            ? (int)round(((float)$categories['accessibility']['score']) * 100)
            : null;
        $bestPracticesScore = isset($categories['best-practices']['score']) && is_numeric($categories['best-practices']['score'])
            ? (int)round(((float)$categories['best-practices']['score']) * 100)
            : null;

        // 2. Core Web Vitals
        $lcp = (string)($audits['largest-contentful-paint']['displayValue'] ?? 'N/A');
        $cls = (string)($audits['cumulative-layout-shift']['displayValue'] ?? 'N/A');
        $inp = $this->extractInpDisplayValue($audits, is_array($report['loadingExperience'] ?? null) ? $report['loadingExperience'] : []);
        $fcp = (string)($audits['first-contentful-paint']['displayValue'] ?? 'N/A');
        $ttfb = (string)($audits['server-response-time']['displayValue'] ?? 'N/A');

        // 3. Oportunidades de Otimização (Performance + CLS + Auditorias reprovadas em SEO, Acessibilidade e Práticas)
        $opportunities = [];
        $seenAuditKeys = [];
        $targetAudits = [
            'render-blocking-resources' => 'Recursos bloqueadores de renderização (CSS/JS)',
            'unused-css-rules'          => 'CSS não utilizado',
            'unminified-css'            => 'Minificação de CSS',
            'unminified-javascript'     => 'Minificação de JavaScript',
            'unused-javascript'         => 'JavaScript não utilizado',
            'uses-optimized-images'     => 'Compressão de imagens',
            'uses-webp-images'          => 'Formato de imagem moderno (WebP/AVIF)',
            'uses-responsive-images'    => 'Imagens redimensionadas adequadamente',
            'efficient-animated-content'=> 'Substituição de GIFs animados por vídeo',
            'uses-text-compression'     => 'Compressão GZIP / Brotli',
            'total-byte-weight'         => 'Peso total da página excessivo',
            'dom-size'                  => 'Tamanho excessivo da árvore do DOM',
            'unsized-images'            => 'Imagens sem largura e altura definidas (CLS)',
            'layout-shifts'             => 'Elementos causando troca de layout (CLS)',
            'cumulative-layout-shift'   => 'Cumulative Layout Shift (CLS)',
        ];

        foreach ($targetAudits as $auditKey => $label) {
            if (!isset($audits[$auditKey])) {
                continue;
            }
            $item = $audits[$auditKey];
            $itemScore = isset($item['score']) && is_numeric($item['score']) ? (float)$item['score'] : 1.0;

            // Se a pontuação for menor que 90%, é oportunidade de melhoria
            if ($itemScore < 0.90) {
                $savings = (string)($item['displayValue'] ?? '');
                $detailsItems = $item['details']['items'] ?? [];
                $sampleUrls = [];

                if (is_array($detailsItems)) {
                    foreach (array_slice($detailsItems, 0, 5) as $detail) {
                        if (is_array($detail) && !empty($detail['url'])) {
                            $sampleUrls[] = (string)$detail['url'];
                        } elseif (is_array($detail) && !empty($detail['node']['snippet'])) {
                            $sampleUrls[] = (string)$detail['node']['snippet'];
                        }
                    }
                }

                $opportunities[] = [
                    'key'         => $auditKey,
                    'category'    => in_array($auditKey, ['unsized-images', 'layout-shifts', 'cumulative-layout-shift'], true) ? 'cls' : 'performance',
                    'title'       => $label,
                    'description' => (string)($item['description'] ?? ''),
                    'savings'     => $savings,
                    'score'       => (int)round($itemScore * 100),
                    'files'       => $sampleUrls,
                ];
                $seenAuditKeys[$auditKey] = true;
            }
        }

        // 3.1. Auditorias reprovadas nos pilares SEO, Acessibilidade e Práticas Recomendadas
        foreach (['seo', 'accessibility', 'best-practices'] as $pillarKey) {
            $auditRefs = $categories[$pillarKey]['auditRefs'] ?? [];
            if (!is_array($auditRefs)) {
                continue;
            }
            foreach ($auditRefs as $ref) {
                if (!is_array($ref) || empty($ref['id'])) {
                    continue;
                }
                $auditId = (string)$ref['id'];
                if (isset($seenAuditKeys[$auditId]) || !isset($audits[$auditId]) || !is_array($audits[$auditId])) {
                    continue;
                }
                $item = $audits[$auditId];
                if (!isset($item['score']) || !is_numeric($item['score'])) {
                    continue;
                }
                $itemScore = (float)$item['score'];
                if ($itemScore >= 0.90) {
                    continue;
                }
                $sampleUrls = [];
                if (is_array($item['details']['items'] ?? null)) {
                    foreach (array_slice($item['details']['items'], 0, 5) as $detail) {
                        if (!is_array($detail)) {
                            continue;
                        }
                        if (!empty($detail['url'])) {
                            $sampleUrls[] = (string)$detail['url'];
                        } elseif (!empty($detail['node']['snippet'])) {
                            $sampleUrls[] = (string)$detail['node']['snippet'];
                        } elseif (!empty($detail['source']['url'])) {
                            $sampleUrls[] = (string)$detail['source']['url'];
                        }
                    }
                }
                $opportunities[] = [
                    'key'         => $auditId,
                    'category'    => $pillarKey,
                    'title'       => (string)($item['title'] ?? $auditId),
                    'description' => (string)($item['description'] ?? ''),
                    'savings'     => (string)($item['displayValue'] ?? ''),
                    'score'       => (int)round($itemScore * 100),
                    'files'       => $sampleUrls,
                ];
                $seenAuditKeys[$auditId] = true;
            }
        }

        // 4. Feed de Diagnóstico Cirúrgico para I.A.
        $aiDiagnostics = $this->buildAiDiagnostics($url, $strategy, $score, $lcp, $cls, $inp, $fcp, $ttfb, $opportunities);

        $lighthouseVersion = trim((string)($lh['lighthouseVersion'] ?? ''));
        $finalDisplayedUrl = trim((string)($lh['finalDisplayedUrl'] ?? ($lh['finalUrl'] ?? $url)));

        return [
            'url'                  => $url,
            'strategy'             => $strategy,
            'score'                => $score,
            'seo_score'            => $seoScore,
            'accessibility_score'  => $accessibilityScore,
            'best_practices_score' => $bestPracticesScore,
            'source'               => 'google_pagespeed_api',
            'is_estimated'         => false,
            'is_persistable'       => true,
            'lcp'            => $lcp,
            'cls'            => $cls,
            'inp'            => $inp,
            'fcp'            => $fcp,
            'ttfb'           => $ttfb,
            'metrics'        => [
                'speed_index'        => (string)($audits['speed-index']['displayValue'] ?? 'N/A'),
                'total_blocking_ms'  => (string)($audits['total-blocking-time']['displayValue'] ?? 'N/A'),
                'lighthouse_version' => $lighthouseVersion,
                'final_url'          => $finalDisplayedUrl,
                'fetch_time'         => (string)($lh['fetchTime'] ?? ''),
            ],
            'opportunities'  => $opportunities,
            'ai_diagnostics' => $aiDiagnostics,
            'raw_report_url' => $this->getPublicTestUrl($url, $strategy),
            'audited_at'     => $now,
        ];
    }

    /**
     * Profiler Nativo Local para medição estática e funcional em ambiente local ou contingência.
     *
     * @return array<string, mixed>
     */
    private function runLocalProfiler(string $url, string $strategy, string $now, string $notice = '', string $apiErrorDetail = ''): array
    {
        $startTime = microtime(true);
        $html = '';
        $httpCode = 0;

        if (self::isSafeRemoteUrl($url)) {
            try {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                    CURLOPT_TIMEOUT        => 8,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                ]);
                $html = (string)curl_exec($ch);
                $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
            } catch (Throwable $e) {
                $html = '';
            }
        }

        $loadDurationMs = (int)round((microtime(true) - $startTime) * 1000);
        $htmlSizeKb = round(strlen($html) / 1024, 2);

        // Análise de boas práticas no DOM
        $cssCount = preg_match_all('/<link[^>]+rel=["\']stylesheet["\']/i', $html);
        $scriptCount = preg_match_all('/<script\b[^>]*>/i', $html);
        $imgCount = preg_match_all('/<img\b[^>]*>/i', $html);
        $lazyCount = preg_match_all('/<img[^>]+loading=["\']lazy["\']/i', $html);
        $webpCount = preg_match_all('/\.(webp|avif)\b/i', $html);

        $opportunities = [];

        if ($imgCount > 0 && $lazyCount < ($imgCount * 0.8)) {
            $missingLazy = $imgCount - $lazyCount;
            $opportunities[] = [
                'key'         => 'uses-lazy-loading',
                'title'       => 'Imagens sem atributo loading="lazy"',
                'description' => "Foram encontradas {$missingLazy} de {$imgCount} imagens sem carregamento sob demanda (lazy-loading).",
                'savings'     => "Economia de até {$missingLazy} requisições no carregamento inicial.",
                'score'       => max(40, 100 - ($missingLazy * 10)),
                'files'       => ['templates do tema ativo (home.php, product.php)'],
            ];
        }

        if ($cssCount > 3) {
            $opportunities[] = [
                'key'         => 'unused-css-rules',
                'title'       => 'Consolidação de CSS via AssetPipeline',
                'description' => "A página referencia {$cssCount} arquivos CSS separados. Agrupar em lote único reduz o número de requisições HTTP.",
                'savings'     => 'Redução de conexões bloqueadoras de renderização.',
                'score'       => 75,
                'files'       => ['src/Plugins/seo/Services/AssetPipeline.php'],
            ];
        }

        // Cálculo da pontuação local estimada
        $score = 92;
        if ($htmlSizeKb > 150) {
            $score -= 10;
        }
        if (!empty($opportunities)) {
            $score -= (count($opportunities) * 6);
        }
        $score = max(50, min(99, $score));

        // Métricas de laboratório NÃO são fabricadas localmente — apenas o TTFB e o DOM são medidos
        $lcpEst = 'Não medido';
        $clsEst = 'Não medido';
        $inpEst = 'Não medido';
        $fcpEst = 'Não medido';
        $ttfbEst = "{$loadDurationMs} ms";

        $aiDiagnostics = $this->buildAiDiagnostics($url, $strategy, $score, $lcpEst, $clsEst, $inpEst, $fcpEst, $ttfbEst, $opportunities, true);

        // Estimativas locais dos 3 pilares complementares (SEO, Acessibilidade e Boas Práticas)
        $hasTitle = (bool)preg_match('/<title[^>]*>.+?<\/title>/is', $html);
        $hasMetaDesc = (bool)preg_match('/<meta[^>]+name=["\']description["\']/i', $html);
        $hasLang = (bool)preg_match('/<html[^>]+lang=/i', $html);
        $imgWithAlt = preg_match_all('/<img[^>]+alt=/i', $html);
        $seoScoreEst = 70 + ($hasTitle ? 15 : 0) + ($hasMetaDesc ? 15 : 0);
        $a11yScoreEst = 75 + ($hasLang ? 10 : 0) + ($imgCount === 0 || $imgWithAlt >= $imgCount ? 15 : 5);
        $bpScoreEst = str_starts_with(strtolower($url), 'https://') ? 95 : 85;

        return [
            'url'                  => $url,
            'strategy'             => $strategy,
            'score'                => $score,
            'seo_score'            => min(100, $seoScoreEst),
            'accessibility_score'  => min(100, $a11yScoreEst),
            'best_practices_score' => $bpScoreEst,
            'source'               => 'native_seo_profiler',
            'is_estimated'         => true,
            'is_persistable'       => false,
            'api_error'            => $apiErrorDetail,
            'lcp'                  => $lcpEst,
            'cls'                  => $clsEst,
            'inp'                  => $inpEst,
            'fcp'                  => $fcpEst,
            'ttfb'                 => $ttfbEst,
            'metrics'              => [
                'html_size_kb'   => $htmlSizeKb,
                'css_links'      => $cssCount,
                'scripts_count'  => $scriptCount,
                'images_count'   => $imgCount,
                'lazy_images'    => $lazyCount,
                'webp_images'    => $webpCount,
                'http_status'    => $httpCode,
                'notice'         => $notice ?: 'Auditoria executada via Profiler Nativo do DomainSEO (para medição oficial na nuvem pelo Google, utilize o domínio público do seu site).',
            ],
            'opportunities'  => $opportunities,
            'ai_diagnostics' => $aiDiagnostics,
            'raw_report_url' => $this->getPublicTestUrl($url, $strategy),
            'audited_at'     => $now,
        ];
    }

    /**
     * Monta o resumo executivo pronto para ingestão da I.A. (Gemini / Antigravity).
     *
     * @param array<int, array<string, mixed>> $opportunities
     * @return array<string, mixed>
     */
    private function buildAiDiagnostics(
        string $url,
        string $strategy,
        int $score,
        string $lcp,
        string $cls,
        string $inp,
        string $fcp,
        string $ttfb,
        array $opportunities,
        bool $isSimulated = false
    ): array {
        $tasks = [];
        foreach ($opportunities as $op) {
            $tasks[] = [
                'opportunity'  => $op['title'],
                'impact'       => $op['savings'],
                'target_files' => $op['files'] ?? [],
                'action'       => "Otimizar código em {$op['title']}: " . ($op['description'] ?? ''),
            ];
        }

        $ratingLabel = $score >= 90 ? 'Excelente (Zona Verde)' : ($score >= 50 ? 'Razoável (Precisa de Melhorias)' : 'Crítico (Prioridade Alta)');

        return [
            'overview' => [
                'url'          => $url,
                'device'       => $strategy,
                'score'        => $score,
                'classification' => $ratingLabel,
                'core_web_vitals' => [
                    'LCP'  => $lcp,
                    'CLS'  => $cls,
                    'INP'  => $inp,
                    'FCP'  => $fcp,
                    'TTFB' => $ttfb,
                ],
            ],
            'suggested_actions' => $tasks,
            'ai_prompt_instruction' => "Como assistente de engenharia de performance, analise os gargalos acima listados para a URL {$url} ({$strategy}, score atual: {$score}) e aplique as reduções de CSS/JS, lazy loading de imagens e otimizações de renderização no código fonte.",
            'is_native_profiler' => $isSimulated,
        ];
    }

    private function normalizeTargetUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            if (defined('BASE_URL') && is_string(BASE_URL) && preg_match('#^https?://#i', BASE_URL)) {
                return rtrim(BASE_URL, '/');
            }
            return 'http://localhost';
        }
        if (!str_starts_with($url, 'http://') && !str_starts_with($url, 'https://')) {
            return 'https://' . ltrim($url, '/');
        }
        return $url;
    }

    /**
     * Extrai INP priorizando dado de campo (CrUX) e depois auditorias oficiais de INP (nunca max-potential-fid).
     *
     * @param array<string, mixed> $audits
     * @param array<string, mixed> $loadingExperience
     */
    private function extractInpDisplayValue(array $audits, array $loadingExperience): string
    {
        $fieldMs = $loadingExperience['metrics']['INTERACTION_TO_NEXT_PAINT']['percentile'] ?? null;
        if (is_numeric($fieldMs)) {
            return (int)round((float)$fieldMs) . ' ms';
        }

        foreach (['interaction-to-next-paint', 'experimental-interaction-to-next-paint'] as $auditId) {
            if (!empty($audits[$auditId]['displayValue'])) {
                return (string)$audits[$auditId]['displayValue'];
            }
            if (isset($audits[$auditId]['numericValue']) && is_numeric($audits[$auditId]['numericValue'])) {
                return (int)round((float)$audits[$auditId]['numericValue']) . ' ms';
            }
        }

        return 'N/A';
    }

    /**
     * Valida se uma URL remota é segura contra SSRF (esquema http/https, sem credenciais,
     * porta padrão e nenhum IP privado, loopback, link-local ou reservado).
     */
    public static function isSafeRemoteUrl(string $url): bool
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower(trim((string)($parts['host'] ?? ''), '[]'));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (isset($parts['port']) && !in_array((int)$parts['port'], [80, 443], true)) {
            return false;
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || str_ends_with($host, '.test')
        ) {
            return false;
        }

        // Se o host já for um endereço IP literal, valida diretamente contra faixas privadas/reservadas
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        // Resolve DNS (IPv4) e rejeita se qualquer IP resolvido apontar para faixa privada/reservada
        $ips = @gethostbynamel($host);
        if (is_array($ips) && !empty($ips)) {
            foreach ($ips as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Mantém verificação estrita de certificado SSL para domínios públicos,
     * relaxando apenas para endereços locais de desenvolvimento.
     */
    public static function shouldVerifySslForUrl(string $url): bool
    {
        $host = strtolower(trim((string)parse_url($url, PHP_URL_HOST), '[]'));
        if ($host === '') {
            return true;
        }
        $isLocal = in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.test');

        return !$isLocal;
    }

    private function isLocalAddress(string $url): bool
    {
        return !self::isSafeRemoteUrl($url);
    }
}
