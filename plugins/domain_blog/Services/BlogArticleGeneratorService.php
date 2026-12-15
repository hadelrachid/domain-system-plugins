<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\Contracts\BlogAiConfigurationInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogAiProviderTesterInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogArticleGeneratorInterface;
use DomainSystem\Plugins\domain_blog\Contracts\ProductContextProviderInterface;
use DomainSystem\Plugins\domain_blog\DTO\BlogPostDto;
use Throwable;

/**
 * Gerador de Artigos de Blog com IA Multi-Provedor (Google Gemini, OpenAI/ChatGPT, Anthropic/Claude)
 * + Fallback Estruturado Inteligente.
 *
 * Ensina à IA a linguagem oficial da régua de blocos do DomainBlog:
 * heading, paragraph, divider, image, image_carousel, video, table,
 * product_offer, pros_cons, faq e cta_banner.
 *
 * As chaves/tokens ficam salvos de forma atômica e persistente em `config/plugins/domain_blog.json`
 * por provedor, para que o editor nunca precise redigitar o token a cada artigo.
 */
final class BlogArticleGeneratorService implements
    BlogArticleGeneratorInterface,
    BlogAiConfigurationInterface,
    BlogAiProviderTesterInterface
{
    public const PROVIDER_GEMINI    = 'gemini';
    public const PROVIDER_OPENAI    = 'openai';
    public const PROVIDER_ANTHROPIC = 'anthropic';
    public const PROVIDER_LOCAL     = 'local';

    public const DEFAULT_MODELS = [
        self::PROVIDER_GEMINI    => 'gemini-2.5-flash',
        self::PROVIDER_OPENAI    => 'gpt-4o-mini',
        self::PROVIDER_ANTHROPIC => 'claude-3-5-sonnet-latest',
    ];

    public const PROVIDER_LABELS = [
        self::PROVIDER_GEMINI    => 'Google Gemini',
        self::PROVIDER_OPENAI    => 'OpenAI (ChatGPT)',
        self::PROVIDER_ANTHROPIC => 'Anthropic (Claude)',
        self::PROVIDER_LOCAL     => 'Modo Estruturado Local (sem API Key)',
    ];

    /** @var ?callable(string, string, string, string): ?string (provider, apiKey, model, prompt) => rawJsonText */
    private $aiCaller;

    /**
     * @param ?callable(string, string, string, string): ?string $aiCaller Opcional para injeção em testes.
     */
    public function __construct(
        private readonly ProductContextProviderInterface $extractor,
        private readonly ContentBlockValidator $validator = new ContentBlockValidator(),
        private readonly ?string $configFile = null,
        ?callable $aiCaller = null
    ) {
        $this->aiCaller = $aiCaller;
    }

    public function generateFromProductUrl(
        string $productUrl,
        string $focusPrompt = '',
        array $availableCategories = []
    ): array {
        $product = $this->extractor->extract($productUrl);
        if ($product === null) {
            return [
                'success' => false,
                'engine'  => 'none',
                'message' => 'Não foi possível ler os dados deste link. Cole a URL completa de um produto publicado na sua loja (ex.: https://rachidd.com/produto/...).',
            ];
        }

        $provider = $this->resolveActiveProvider();
        $apiKey = $provider !== self::PROVIDER_LOCAL ? $this->resolveProviderApiKey($provider) : '';
        $model = $provider !== self::PROVIDER_LOCAL ? $this->resolveProviderModel($provider) : 'local';
        $providerError = '';

        if ($provider !== self::PROVIDER_LOCAL && $apiKey !== '') {
            try {
                $prompt = $this->buildBlockLanguagePrompt($product, $focusPrompt, $availableCategories);
                $rawJson = $this->callProvider($provider, $apiKey, $model, $prompt);
                if (is_string($rawJson) && trim($rawJson) !== '') {
                    $parsed = $this->decodeAiJson($rawJson);
                    if (is_array($parsed)) {
                        $draft = $this->normalizeAndValidateDraft($parsed, $product, $availableCategories);
                        if ($draft['blocks'] !== []) {
                            $label = self::PROVIDER_LABELS[$provider] ?? ucfirst($provider);
                            return [
                                'success' => true,
                                'engine'  => $provider . ':' . $model,
                                'message' => "✨ Rascunho gerado com {$label} ({$model}) na régua oficial de blocos! Revise, edite como quiser e salve quando aprovar.",
                                'draft'   => $draft,
                            ];
                        }
                    }
                }
                $providerError = 'Resposta da API vazia ou fora do esquema JSON esperado.';
            } catch (Throwable $e) {
                $providerError = $e->getMessage();
            }
        }

        $fallbackDraft = $this->buildStructuredFallbackDraft($product, $focusPrompt, $availableCategories);
        if ($provider === self::PROVIDER_LOCAL || $apiKey === '') {
            $msg = '✨ Rascunho estruturado montado com os dados reais do produto (configure Gemini, ChatGPT ou Claude em Blog → 🤖 Configurar IA para redação generativa avançada). Edite livremente antes de salvar!';
        } else {
            $label = self::PROVIDER_LABELS[$provider] ?? $provider;
            $msg = "✨ Rascunho estruturado montado com fallback local ({$label} indisponível: " . mb_substr($providerError, 0, 90) . '). Edite livremente antes de salvar!';
        }

        return [
            'success' => true,
            'engine'  => 'structured_fallback',
            'message' => $msg,
            'draft'   => $fallbackDraft,
        ];
    }

    public function hasGeminiApiKey(): bool
    {
        return $this->resolveProviderApiKey(self::PROVIDER_GEMINI) !== '';
    }

    public function resolveGeminiModel(): string
    {
        return $this->resolveProviderModel(self::PROVIDER_GEMINI);
    }

    public function resolveActiveProvider(): string
    {
        $cfg = $this->loadConfig();
        $raw = strtolower(trim((string)($cfg['provider'] ?? '')));
        if (in_array($raw, [self::PROVIDER_GEMINI, self::PROVIDER_OPENAI, self::PROVIDER_ANTHROPIC, self::PROVIDER_LOCAL], true)) {
            return $raw;
        }
        // Retrocompatibilidade: se houver chave Gemini salva ou no ambiente, ativa Gemini por padrão
        if ($this->resolveProviderApiKey(self::PROVIDER_GEMINI) !== '') {
            return self::PROVIDER_GEMINI;
        }
        if ($this->resolveProviderApiKey(self::PROVIDER_OPENAI) !== '') {
            return self::PROVIDER_OPENAI;
        }
        if ($this->resolveProviderApiKey(self::PROVIDER_ANTHROPIC) !== '') {
            return self::PROVIDER_ANTHROPIC;
        }
        return self::PROVIDER_LOCAL;
    }

    /**
     * Retorna resumo seguro das configurações de IA (com chaves mascaradas para exibição na UI).
     *
     * @return array{
     *   active_provider: string,
     *   active_label: string,
     *   active_model: string,
     *   active_ready: bool,
     *   providers: array<string, array{label: string, model: string, has_key: bool, masked_key: string}>
     * }
     */
    public function getAiConfigSummary(): array
    {
        $active = $this->resolveActiveProvider();
        $providersSummary = [];
        foreach ([self::PROVIDER_GEMINI, self::PROVIDER_OPENAI, self::PROVIDER_ANTHROPIC] as $p) {
            $key = $this->resolveProviderApiKey($p);
            $providersSummary[$p] = [
                'label'      => self::PROVIDER_LABELS[$p],
                'model'      => $this->resolveProviderModel($p),
                'has_key'    => $key !== '',
                'masked_key' => $this->maskKey($key),
            ];
        }

        $activeReady = $active !== self::PROVIDER_LOCAL && ($providersSummary[$active]['has_key'] ?? false);
        $activeModel = $active !== self::PROVIDER_LOCAL ? ($providersSummary[$active]['model'] ?? '') : 'local';

        return [
            'active_provider' => $active,
            'active_label'    => self::PROVIDER_LABELS[$active] ?? 'Modo Estruturado Local',
            'active_model'    => $activeModel,
            'active_ready'    => $activeReady,
            'providers'       => $providersSummary,
        ];
    }

    /**
     * Testa a conexão real com a API do provedor escolhido (Gemini, OpenAI ou Anthropic).
     * Aceita chave/modelo digitados no formulário antes de salvar ou usa o token já guardado.
     *
     * @return array{success: bool, provider: string, model: string, latency_ms: int, message: string}
     */
    public function testProviderConnection(
        string $provider,
        string $overrideApiKey = '',
        string $overrideModel = ''
    ): array {
        $p = strtolower(trim($provider));
        if (!in_array($p, [self::PROVIDER_GEMINI, self::PROVIDER_OPENAI, self::PROVIDER_ANTHROPIC], true)) {
            return [
                'success'    => false,
                'provider'   => $p,
                'model'      => '',
                'latency_ms' => 0,
                'message'    => 'Provedor de IA inválido para teste de conexão.',
            ];
        }

        $label = self::PROVIDER_LABELS[$p] ?? ucfirst($p);
        $apiKey = trim($overrideApiKey) !== '' ? trim($overrideApiKey) : $this->resolveProviderApiKey($p);
        $model = trim($overrideModel) !== '' ? trim($overrideModel) : $this->resolveProviderModel($p);

        if ($apiKey === '') {
            return [
                'success'    => false,
                'provider'   => $p,
                'model'      => $model,
                'latency_ms' => 0,
                'message'    => "Nenhuma API Key configurada para {$label}. Cole sua chave no campo ou salve antes de testar.",
            ];
        }

        $start = microtime(true);
        try {
            $resp = $this->callProvider($p, $apiKey, $model, 'Responda exatamente este JSON: {"ok":true}', 12);
            $latencyMs = (int)round((microtime(true) - $start) * 1000);

            if (!is_string($resp) || trim($resp) === '') {
                return [
                    'success'    => false,
                    'provider'   => $p,
                    'model'      => $model,
                    'latency_ms' => $latencyMs,
                    'message'    => "{$label} ({$model}) respondeu vazio ({$latencyMs} ms). Verifique o modelo informado.",
                ];
            }

            return [
                'success'    => true,
                'provider'   => $p,
                'model'      => $model,
                'latency_ms' => $latencyMs,
                'message'    => "✅ Conexão OK com {$label} ({$model}) em {$latencyMs} ms!",
            ];
        } catch (Throwable $e) {
            $latencyMs = (int)round((microtime(true) - $start) * 1000);
            return [
                'success'    => false,
                'provider'   => $p,
                'model'      => $model,
                'latency_ms' => $latencyMs,
                'message'    => "❌ Falha ao conectar em {$label} ({$model}): " . $e->getMessage(),
            ];
        }
    }

    /**
     * Salva configuração multi-provedor de forma persistente.
     * Chaves deixadas em branco preservam o token já salvo (só remove se clear_{provider} = true).
     *
     * @param array<string, mixed> $input
     */
    public function saveMultiProviderConfig(array $input): bool
    {
        $path = $this->resolveConfigFilePath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $existing = $this->loadConfig();
        $providersCfg = is_array($existing['providers'] ?? null) ? $existing['providers'] : [];

        // Migra chave legada gemini_api_key caso exista
        if (empty($providersCfg[self::PROVIDER_GEMINI]['api_key']) && !empty($existing['gemini_api_key'])) {
            $providersCfg[self::PROVIDER_GEMINI]['api_key'] = (string)$existing['gemini_api_key'];
        }

        $selectedProvider = strtolower(trim((string)($input['provider'] ?? $this->resolveActiveProvider())));
        if (!in_array($selectedProvider, [self::PROVIDER_GEMINI, self::PROVIDER_OPENAI, self::PROVIDER_ANTHROPIC, self::PROVIDER_LOCAL], true)) {
            $selectedProvider = self::PROVIDER_GEMINI;
        }

        foreach ([self::PROVIDER_GEMINI, self::PROVIDER_OPENAI, self::PROVIDER_ANTHROPIC] as $p) {
            $cur = is_array($providersCfg[$p] ?? null) ? $providersCfg[$p] : [];
            $newKey = trim((string)($input[$p . '_api_key'] ?? ''));
            $clearKey = !empty($input['clear_' . $p . '_key']);
            $newModel = trim((string)($input[$p . '_model'] ?? ''));

            if ($clearKey) {
                $cur['api_key'] = '';
            } elseif ($newKey !== '') {
                $cur['api_key'] = $newKey;
            }
            $cur['model'] = $newModel !== '' ? $newModel : (string)($cur['model'] ?? self::DEFAULT_MODELS[$p]);
            $providersCfg[$p] = $cur;
        }

        $existing['provider'] = $selectedProvider;
        $existing['providers'] = $providersCfg;
        // Mantém espelho legado para compatibilidade
        $existing['gemini_api_key'] = (string)($providersCfg[self::PROVIDER_GEMINI]['api_key'] ?? '');
        $existing['gemini_model'] = (string)($providersCfg[self::PROVIDER_GEMINI]['model'] ?? self::DEFAULT_MODELS[self::PROVIDER_GEMINI]);
        $existing['updated_at'] = date('Y-m-d H:i:s');

        $encoded = json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            return false;
        }
        // Gravação atômica (arquivo temporário + rename) com permissão 0600
        $tmpPath = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmpPath, $encoded . "\n", LOCK_EX) === false) {
            @unlink($tmpPath);
            return false;
        }
        @chmod($tmpPath, 0600);
        if (!@rename($tmpPath, $path)) {
            @unlink($tmpPath);
            return false;
        }
        @chmod($path, 0600);
        return true;
    }

    /**
     * Atalho retrocompatível para salvar chave Gemini diretamente.
     */
    public function saveAiConfig(string $apiKey, string $model = 'gemini-2.5-flash'): bool
    {
        return $this->saveMultiProviderConfig([
            'provider'        => trim($apiKey) !== '' ? self::PROVIDER_GEMINI : self::PROVIDER_LOCAL,
            'gemini_api_key'  => trim($apiKey),
            'clear_gemini_key'=> trim($apiKey) === '',
            'gemini_model'    => trim($model) !== '' ? trim($model) : self::DEFAULT_MODELS[self::PROVIDER_GEMINI],
        ]);
    }

    public function resolveProviderModel(string $provider): string
    {
        $cfg = $this->loadConfig();
        $m = trim((string)($cfg['providers'][$provider]['model'] ?? ''));
        if ($m !== '') {
            return $m;
        }
        if ($provider === self::PROVIDER_GEMINI) {
            $legacy = trim((string)($cfg['gemini_model'] ?? ''));
            if ($legacy !== '') {
                return $legacy;
            }
        }
        return self::DEFAULT_MODELS[$provider] ?? 'gemini-2.5-flash';
    }

    private function resolveProviderApiKey(string $provider): string
    {
        $cfg = $this->loadConfig();
        $fromProviders = trim((string)($cfg['providers'][$provider]['api_key'] ?? ''));
        if ($fromProviders !== '') {
            return $fromProviders;
        }
        if ($provider === self::PROVIDER_GEMINI) {
            $legacy = trim((string)($cfg['gemini_api_key'] ?? ''));
            if ($legacy !== '') {
                return $legacy;
            }
        }
        $envMap = [
            self::PROVIDER_GEMINI    => 'GEMINI_API_KEY',
            self::PROVIDER_OPENAI    => 'OPENAI_API_KEY',
            self::PROVIDER_ANTHROPIC => 'ANTHROPIC_API_KEY',
        ];
        $envKey = $envMap[$provider] ?? '';
        if ($envKey !== '') {
            $val = getenv($envKey);
            if (is_string($val) && trim($val) !== '') {
                return trim($val);
            }
        }
        return '';
    }

    private function maskKey(string $key): string
    {
        $len = strlen($key);
        if ($len === 0) {
            return '';
        }
        if ($len <= 8) {
            return str_repeat('•', $len);
        }
        return substr($key, 0, 4) . '••••••' . substr($key, -4);
    }

    /**
     * @return array<string, mixed>
     */
    private function loadConfig(): array
    {
        $path = $this->resolveConfigFilePath();
        if (!is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $dec = json_decode($raw, true);
        if (!is_array($dec)) {
            error_log('[DomainBlog][AI] Arquivo de configuração JSON corrompido ou ilegível: ' . basename($path));
            return [];
        }
        return $dec;
    }

    private function resolveConfigFilePath(): string
    {
        if ($this->configFile !== null && $this->configFile !== '') {
            return $this->configFile;
        }
        $root = defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4);
        return $root . '/config/plugins/domain_blog.json';
    }

    private function callProvider(string $provider, string $apiKey, string $model, string $prompt, int $timeout = 35): ?string
    {
        if ($this->aiCaller !== null) {
            return ($this->aiCaller)($provider, $apiKey, $model, $prompt);
        }

        return match ($provider) {
            self::PROVIDER_OPENAI    => $this->callOpenAi($apiKey, $model, $prompt, $timeout),
            self::PROVIDER_ANTHROPIC => $this->callAnthropic($apiKey, $model, $prompt, $timeout),
            default                  => $this->callGemini($apiKey, $model, $prompt, $timeout),
        };
    }

    private function callGemini(string $apiKey, string $model, string $prompt, int $timeout = 35): ?string
    {
        // Envia a chave via header oficial x-goog-api-key (nunca na query string da URL)
        $endpoint = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
            rawurlencode($model)
        );
        $decoded = $this->postJson($endpoint, [
            'contents'         => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'temperature'      => 0.65,
                'responseMimeType' => 'application/json',
            ],
        ], [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $apiKey,
        ], $timeout, $apiKey);

        $parts = $decoded['candidates'][0]['content']['parts'] ?? [];
        if (!is_array($parts)) {
            return null;
        }
        // Ignora partes de raciocínio (thought: true) de modelos Gemini 2.5
        $chunks = [];
        foreach ($parts as $part) {
            if (!is_array($part) || !empty($part['thought'])) {
                continue;
            }
            if (isset($part['text']) && is_string($part['text']) && $part['text'] !== '') {
                $chunks[] = $part['text'];
            }
        }
        return $chunks !== [] ? implode("\n", $chunks) : null;
    }

    private function callOpenAi(string $apiKey, string $model, string $prompt, int $timeout = 35): ?string
    {
        $decoded = $this->postJson('https://api.openai.com/v1/chat/completions', [
            'model'           => $model,
            'temperature'     => 0.65,
            'response_format' => ['type' => 'json_object'],
            'messages'        => [
                ['role' => 'system', 'content' => 'Você é o redator-chefe de SEO do DomainBlog. Responda apenas com JSON válido.'],
                ['role' => 'user', 'content' => $prompt],
            ],
        ], [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ], $timeout, $apiKey);

        $text = $decoded['choices'][0]['message']['content'] ?? null;
        return is_string($text) ? $text : null;
    }

    private function callAnthropic(string $apiKey, string $model, string $prompt, int $timeout = 35): ?string
    {
        $decoded = $this->postJson('https://api.anthropic.com/v1/messages', [
            'model'      => $model,
            'max_tokens' => 4096,
            'system'     => 'Você é o redator-chefe de SEO do DomainBlog. Responda EXCLUSIVAMENTE com um único objeto JSON válido, sem texto antes ou depois.',
            'messages'   => [
                ['role' => 'user', 'content' => $prompt],
            ],
        ], [
            'Content-Type: application/json',
            'x-api-key: ' . $apiKey,
            'anthropic-version: 2023-06-01',
        ], $timeout, $apiKey);

        $blocks = $decoded['content'] ?? [];
        if (!is_array($blocks)) {
            return null;
        }
        foreach ($blocks as $blk) {
            if (is_array($blk) && ($blk['type'] ?? '') === 'text' && isset($blk['text']) && is_string($blk['text'])) {
                return $blk['text'];
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string> $headers
     * @return array<string, mixed>
     */
    private function postJson(string $endpoint, array $payload, array $headers, int $timeout = 35, string $secretToRedact = ''): array
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('Extensão cURL indisponível no PHP.');
        }

        $payloadJson = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $maxAttempts = 2; // No máximo 1 retentativa exclusivamente para HTTP 429 ou 5xx transitórios
        $lastError = 'Erro desconhecido na API de IA.';

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $ch = curl_init($endpoint);
            if ($ch === false) {
                throw new \RuntimeException('Falha ao inicializar cURL.');
            }

            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payloadJson,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => max(5, min(60, $timeout)),
                CURLOPT_CONNECTTIMEOUT => min(8, max(3, $timeout)),
                CURLOPT_HTTPHEADER     => $headers,
            ]);

            $raw = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);

            if (!is_string($raw) || $curlErr !== '') {
                $safeErr = $secretToRedact !== '' ? str_replace($secretToRedact, '[REDACTED]', $curlErr) : $curlErr;
                $lastError = 'Erro de rede na API de IA: ' . $safeErr;
                if ($attempt < $maxAttempts) {
                    usleep(300000);
                    continue;
                }
                throw new \RuntimeException($lastError);
            }

            $decoded = json_decode($raw, true);
            if ($httpCode >= 200 && $httpCode < 300) {
                return is_array($decoded) ? $decoded : [];
            }

            $errMsg = is_array($decoded)
                ? (string)($decoded['error']['message'] ?? ($decoded['message'] ?? "HTTP {$httpCode}"))
                : "HTTP {$httpCode}";
            if ($secretToRedact !== '') {
                $errMsg = str_replace($secretToRedact, '[REDACTED]', $errMsg);
            }
            $lastError = $errMsg;

            // Retentativa controlada somente em 429 (rate limit) ou 5xx (indisponibilidade temporária)
            $isTransient = ($httpCode === 429 || $httpCode >= 500);
            if ($isTransient && $attempt < $maxAttempts) {
                usleep(300000);
                continue;
            }
            throw new \RuntimeException($lastError);
        }

        throw new \RuntimeException($lastError);
    }

    /**
     * Prompt oficial que ensina a "Linguagem do DomainBlog" (todos os blocos da régua).
     *
     * @param array<string, mixed> $product
     * @param array<int, string> $availableCategories
     */
    private function buildBlockLanguagePrompt(array $product, string $focusPrompt, array $availableCategories): string
    {
        $catsList = $availableCategories !== [] ? implode(', ', $availableCategories) : 'Geral';
        $productJson = json_encode([
            'title'             => $product['title'],
            'product_url'       => $product['product_url'],
            'price_brl'         => $product['price_brl'],
            'was_price_brl'     => $product['was_price_brl'],
            'category'          => $product['category'],
            'description'       => $product['description'],
            'main_image'        => $product['main_image'],
            'images'            => $product['images'],
            'variants_sample'   => array_slice((array)($product['variants'] ?? []), 0, 8),
            'delivery_estimate' => $product['delivery_estimate'],
            'rating'            => $product['rating'],
            'badge'             => $product['badge'],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $focusLine = trim($focusPrompt) !== ''
            ? "Foco/palavras-chave adicionais solicitadas pelo editor humano: {$focusPrompt}"
            : 'Foco: artigo de review completo e fundo de funil (SEO Google + Google Ads), persuasivo, honesto e sem promessas exageradas.';

        return <<<PROMPT
Você é o redator-chefe de SEO e conversão do DomainBlog (pt-BR).
Sua tarefa é ler os dados REAIS do produto abaixo e montar um artigo completo usando EXCLUSIVAMENTE a linguagem de blocos da régua do DomainBlog, retornando APENAS um objeto JSON válido (sem markdown ```json).

=== DADOS REAIS DO PRODUTO ===
{$productJson}

Categorias disponíveis no blog: {$catsList}
{$focusLine}

=== LINGUAGEM OFICIAL DA RÉGUA DE BLOCOS DO DOMAINBLOG ===
Cada item em "blocks" DEVE ser {"type": "...", "data": {...}} seguindo um destes tipos:
1. "heading": {"level": 2 ou 3, "text": "Subtítulo otimizado para SEO"}
2. "paragraph": {"text": "Parágrafo envolvente. Aceita **negrito** e listas com '- item'"}
3. "divider": {"variant": "gold" | "subtle" | "dots"}
4. "image": {"url": "URL real do produto", "alt": "Texto alt SEO", "caption": "Legenda"}
5. "image_carousel": {"title": "Título/legenda da galeria", "items": [{"url": "URL real do produto", "caption": "Legenda da foto"}]} (use quando houver 2+ imagens reais do produto)
6. "table": {"caption": "Título da tabela", "headers": ["Coluna 1", "Coluna 2"], "rows": [["Valor 1", "Valor 2"]]}
7. "product_offer": {"title": "Nome do produto", "product_url": "URL EXATA do produto", "image_url": "URL EXATA da foto principal", "badge": "Selo", "was_price_brl": 0.0, "price_brl": 0.0, "cta_label": "Ver Tamanhos e Comprar Agora →"}
8. "pros_cons": {"pros": ["Ponto positivo 1", "..."], "cons": ["Ponto de atenção 1", "..."]}
9. "faq": {"items": [{"q": "Pergunta frequente de comprador?", "a": "Resposta clara e direta."}]}
10. "cta_banner": {"title": "Chamada final", "subtitle": "Subtítulo persuasivo", "cta_label": "Garantir Oferta na Loja →", "cta_url": "URL EXATA do produto"}

=== REGRAS OBRIGATÓRIAS ===
- NUNCA invente URLs de imagem ou de produto: use SOMENTE as URLs presentes nos dados reais do produto.
- NUNCA invente preços diferentes de price_brl e was_price_brl fornecidos.
- Estruture o artigo com 10 a 14 blocos bem distribuídos: introdução (paragraph), heading H2, benefícios, image_carousel (se houver 2+ fotos) ou image, product_offer no meio do texto, divider ("gold"), table técnica/comparativa, pros_cons, divider ("dots"), faq (4 a 5 perguntas de fundo de funil) e cta_banner final.
- Escolha "category" exatamente entre as categorias disponíveis quando alguma combinar.

=== FORMATO EXATO DA RESPOSTA JSON ===
{
  "title": "Título SEO atraente (55-70 caracteres)",
  "slug": "slug-seo-amigavel",
  "excerpt": "Meta descrição persuasiva (130-155 caracteres)",
  "category": "Categoria escolhida",
  "tags": ["tag1", "tag2", "tag3", "tag4"],
  "blocks": [ ... ]
}
PROMPT;
    }

    /**
     * @return ?array<string, mixed>
     */
    private function decodeAiJson(string $raw): ?array
    {
        $clean = trim($raw);
        $clean = (string)preg_replace('/^```(?:json)?\s*/i', '', $clean);
        $clean = (string)preg_replace('/\s*```$/', '', $clean);
        $decoded = json_decode($clean, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        // Fallback para modelos (ex.: Claude) que possam incluir texto antes/depois do JSON
        $firstBrace = strpos($clean, '{');
        $lastBrace = strrpos($clean, '}');
        if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
            $slice = substr($clean, $firstBrace, $lastBrace - $firstBrace + 1);
            $decoded = json_decode($slice, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $rawDraft
     * @param array<string, mixed> $product
     * @param array<int, string> $availableCategories
     * @return array{title: string, slug: string, excerpt: string, category: string, cover_image_url: string, tags: list<string>, blocks: list<array{type: string, data: array<string, mixed>}>}
     */
    private function normalizeAndValidateDraft(array $rawDraft, array $product, array $availableCategories): array
    {
        $title = trim((string)($rawDraft['title'] ?? ''));
        if ($title === '') {
            $title = $product['title'] . ': Vale a Pena? Análise Completa';
        }
        $slug = BlogPostDto::generateSlug((string)($rawDraft['slug'] ?? $title));
        $excerpt = mb_substr(trim((string)($rawDraft['excerpt'] ?? '')), 0, 220);
        if ($excerpt === '') {
            $excerpt = 'Confira nossa análise completa de ' . $product['title'] . ', detalhes, prós, contras e onde comprar com segurança.';
        }

        $category = $this->resolveBestCategory(
            (string)($rawDraft['category'] ?? $product['category'] ?? 'Geral'),
            $availableCategories
        );

        $tags = [];
        if (is_array($rawDraft['tags'] ?? null)) {
            foreach ($rawDraft['tags'] as $t) {
                $ts = trim((string)$t);
                if ($ts !== '' && !in_array($ts, $tags, true)) {
                    $tags[] = $ts;
                }
            }
        }
        $tags = array_slice($tags, 0, 8);

        $rawBlocks = is_array($rawDraft['blocks'] ?? null) ? $rawDraft['blocks'] : [];
        foreach ($rawBlocks as $idx => $blk) {
            if (!is_array($blk)) {
                continue;
            }
            $type = strtolower(trim((string)($blk['type'] ?? '')));
            $data = is_array($blk['data'] ?? null) ? $blk['data'] : [];
            if ($type === 'product_offer') {
                $data['product_url'] = $product['product_url'];
                if (empty($data['image_url']) && !empty($product['main_image'])) {
                    $data['image_url'] = $product['main_image'];
                }
                if ((float)($product['price_brl'] ?? 0) > 0) {
                    $data['price_brl'] = (float)$product['price_brl'];
                }
                if ((float)($product['was_price_brl'] ?? 0) > (float)($product['price_brl'] ?? 0)) {
                    $data['was_price_brl'] = (float)$product['was_price_brl'];
                }
                $rawBlocks[$idx]['data'] = $data;
            } elseif ($type === 'cta_banner') {
                $data['cta_url'] = $product['product_url'];
                $rawBlocks[$idx]['data'] = $data;
            } elseif ($type === 'image_carousel') {
                // Normaliza alias "slides" -> "items" e "caption" -> "title" para compatibilidade total
                if (empty($data['items']) && !empty($data['slides']) && is_array($data['slides'])) {
                    $data['items'] = $data['slides'];
                    unset($data['slides']);
                }
                if (empty($data['title']) && !empty($data['caption']) && is_string($data['caption'])) {
                    $data['title'] = $data['caption'];
                    unset($data['caption']);
                }
                $rawBlocks[$idx]['data'] = $data;
            }
        }

        // Valida bloco a bloco: 1 bloco malformado da IA é descartado sem jogar fora o artigo inteiro
        $blocksOut = [];
        foreach ($rawBlocks as $blk) {
            if (!is_array($blk)) {
                continue;
            }
            try {
                $one = $this->validator->validateAndHydrate([$blk]);
                if (isset($one[0])) {
                    $arr = $one[0]->toArray();
                    $arr['position'] = count($blocksOut);
                    $blocksOut[] = $arr;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return [
            'title'           => $title,
            'slug'            => $slug,
            'excerpt'         => $excerpt,
            'category'        => $category,
            'cover_image_url' => (string)($product['main_image'] ?? ''),
            'tags'            => $tags,
            'blocks'          => $blocksOut,
        ];
    }

    /**
     * @param array<string, mixed> $product
     * @param array<int, string> $availableCategories
     * @return array{title: string, slug: string, excerpt: string, category: string, cover_image_url: string, tags: list<string>, blocks: list<array{type: string, data: array<string, mixed>}>}
     */
    private function buildStructuredFallbackDraft(array $product, string $focusPrompt, array $availableCategories): array
    {
        $prodTitle = (string)$product['title'];
        $prodUrl = (string)$product['product_url'];
        $mainImage = (string)($product['main_image'] ?? '');
        $images = is_array($product['images'] ?? null) ? $product['images'] : [];
        $price = round((float)($product['price_brl'] ?? 0.0), 2);
        $wasPrice = round((float)($product['was_price_brl'] ?? 0.0), 2);
        $desc = trim((string)($product['description'] ?? ''));
        $delivery = trim((string)($product['delivery_estimate'] ?? ''));
        $rating = (float)($product['rating'] ?? 4.8);
        $badge = (string)($product['badge'] ?? 'Compra Protegida • Envio Rastreado');

        $articleTitle = mb_strlen($prodTitle) > 52
            ? mb_substr($prodTitle, 0, 49) . '... Vale a Pena? Guia Completo'
            : "{$prodTitle}: Vale a Pena? Review e Guia de Compra";

        $excerpt = "Análise completa de {$prodTitle}: detalhes reais, especificações, prós e contras e link oficial com compra protegida.";
        $category = $this->resolveBestCategory((string)($product['category'] ?? 'Geral'), $availableCategories);

        $blocks = [];
        $blocks[] = [
            'type' => 'paragraph',
            'data' => [
                'text' => "Se você está pesquisando sobre **{$prodTitle}** antes de fechar a compra, reunimos neste guia prático tudo o que realmente importa: acabamento, especificações, pontos fortes, dúvidas frequentes e acesso direto à oferta oficial."
                    . ($focusPrompt !== '' ? "\n\n**Destaque deste guia:** {$focusPrompt}" : ''),
            ],
        ];

        $blocks[] = ['type' => 'heading', 'data' => ['level' => 2, 'text' => "Por que {$prodTitle} chama atenção?"]];
        $blocks[] = [
            'type' => 'paragraph',
            'data' => [
                'text' => $desc !== ''
                    ? mb_substr($desc, 0, 520)
                    : "O modelo **{$prodTitle}** combina praticidade no uso diário com excelente custo-benefício, sendo uma das opções mais procuradas da categoria **{$category}**.",
            ],
        ];

        if (count($images) >= 2) {
            $items = [];
            foreach (array_slice($images, 0, 8) as $idx => $imgUrl) {
                $items[] = [
                    'url'     => $imgUrl,
                    'caption' => "Detalhe " . ($idx + 1) . " — {$prodTitle}",
                ];
            }
            $blocks[] = [
                'type' => 'image_carousel',
                'data' => [
                    'title' => "Galeria real de fotos — {$prodTitle}",
                    'items' => $items,
                ],
            ];
        } elseif ($mainImage !== '') {
            $blocks[] = [
                'type' => 'image',
                'data' => [
                    'url'     => $mainImage,
                    'alt'     => $prodTitle,
                    'caption' => "Visual oficial de {$prodTitle}",
                ],
            ];
        }

        $blocks[] = [
            'type' => 'product_offer',
            'data' => [
                'title'         => $prodTitle,
                'product_url'   => $prodUrl,
                'image_url'     => $mainImage,
                'badge'         => $badge,
                'was_price_brl' => $wasPrice > $price ? $wasPrice : 0.0,
                'price_brl'     => $price,
                'cta_label'     => 'Ver Detalhes e Comprar Agora →',
            ],
        ];

        $blocks[] = ['type' => 'divider', 'data' => ['variant' => 'gold']];

        $tableRows = [
            ['Produto', $prodTitle],
            ['Categoria', $category],
            ['Avaliação Média', number_format($rating, 1, ',', '.') . ' / 5,0 ★'],
            ['Entrega', $delivery !== '' ? $delivery : 'Envio com código de rastreamento online'],
            ['Garantia', 'Compra Protegida + 7 dias para devolução (CDC Art. 49)'],
        ];
        if ($price > 0) {
            $tableRows[] = ['Preço Atual na Loja', 'R$ ' . number_format($price, 2, ',', '.')];
        }
        $blocks[] = [
            'type' => 'table',
            'data' => [
                'caption' => 'Resumo Técnico e Informações de Compra',
                'headers' => ['Característica', 'Detalhe'],
                'rows'    => $tableRows,
            ],
        ];

        $blocks[] = ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Prós e Pontos de Atenção']];
        $blocks[] = [
            'type' => 'pros_cons',
            'data' => [
                'pros' => [
                    'Ótimo custo-benefício na categoria ' . $category,
                    'Compra 100% protegida com acompanhamento de rastreio',
                    'Avaliação positiva entre compradores (' . number_format($rating, 1, ',', '.') . '★)',
                ],
                'cons' => [
                    'Estoque sujeito à disponibilidade das variações mais procuradas',
                    'Verifique atentamente as especificações/tamanhos antes de finalizar',
                ],
            ],
        ];

        $blocks[] = ['type' => 'divider', 'data' => ['variant' => 'dots']];
        $blocks[] = ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Perguntas Frequentes (FAQ)']];
        $blocks[] = [
            'type' => 'faq',
            'data' => [
                'items' => [
                    [
                        'q' => "Onde comprar {$prodTitle} com segurança?",
                        'a' => 'Você pode adquirir diretamente na loja oficial RachidD.com através dos botões deste guia, com pagamento seguro e código de rastreamento enviado por e-mail.',
                    ],
                    [
                        'q' => 'O pedido acompanha código de rastreio?',
                        'a' => 'Sim! Assim que o pedido é despachado, você recebe o código de rastreio por e-mail e pode acompanhar cada movimentação na página de rastreamento da loja.',
                    ],
                    [
                        'q' => 'Qual é o prazo de entrega estimado?',
                        'a' => $delivery !== '' ? $delivery . '.' : 'O prazo varia conforme a região e a modalidade de envio escolhida no checkout, sempre com acompanhamento passo a passo.',
                    ],
                    [
                        'q' => 'Posso trocar ou devolver se não servir ou não gostar?',
                        'a' => 'Sim, todas as compras contam com garantia de arrependimento de 7 dias após o recebimento (CDC Art. 49) e suporte direto pela loja.',
                    ],
                ],
            ],
        ];

        $blocks[] = [
            'type' => 'cta_banner',
            'data' => [
                'title'     => "Pronto para garantir {$prodTitle}?",
                'subtitle'  => 'Confira disponibilidade atualizada, variações e condições especiais direto na loja oficial.',
                'cta_label' => 'Acessar Oferta Oficial →',
                'cta_url'   => $prodUrl,
            ],
        ];

        $validated = $this->validator->validateAndHydrate($blocks);
        $blocksOut = array_map(static fn ($dto): array => $dto->toArray(), $validated);

        $tags = array_values(array_unique(array_filter([
            $category,
            'Review',
            'Guia de Compra',
            'Oferta',
        ])));

        return [
            'title'           => $articleTitle,
            'slug'            => BlogPostDto::generateSlug($articleTitle),
            'excerpt'         => mb_substr($excerpt, 0, 220),
            'category'        => $category,
            'cover_image_url' => $mainImage,
            'tags'            => $tags,
            'blocks'          => $blocksOut,
        ];
    }

    /**
     * @param array<int, string> $availableCategories
     */
    private function resolveBestCategory(string $candidate, array $availableCategories): string
    {
        $clean = trim($candidate);
        if ($availableCategories === []) {
            return $clean !== '' ? $clean : 'Geral';
        }
        foreach ($availableCategories as $cat) {
            if (mb_strtolower($cat, 'UTF-8') === mb_strtolower($clean, 'UTF-8')) {
                return $cat;
            }
        }
        foreach ($availableCategories as $cat) {
            if ($clean !== '' && (str_contains(mb_strtolower($cat, 'UTF-8'), mb_strtolower($clean, 'UTF-8')) || str_contains(mb_strtolower($clean, 'UTF-8'), mb_strtolower($cat, 'UTF-8')))) {
                return $cat;
            }
        }
        return $availableCategories[0];
    }
}
