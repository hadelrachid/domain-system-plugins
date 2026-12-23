<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\Contracts\BlogAiConfigurationInterface;

/**
 * Repositório dedicado de configuração de IA do DomainBlog (SRP).
 * Gerencia leitura, mascaramento e escrita atômica de `config/plugins/domain_blog.json`.
 */
final class BlogAiConfigStore implements BlogAiConfigurationInterface
{
    public const PROVIDER_GEMINI    = 'gemini';
    public const PROVIDER_OPENAI    = 'openai';
    public const PROVIDER_ANTHROPIC = 'anthropic';
    public const PROVIDER_DEEPSEEK  = 'deepseek';
    public const PROVIDER_LOCAL     = 'local';

    public const DEFAULT_MODELS = [
        self::PROVIDER_GEMINI    => 'gemini-3.5-flash-lite',
        self::PROVIDER_OPENAI    => 'gpt-4o-mini',
        self::PROVIDER_ANTHROPIC => 'claude-sonnet-4-20250514',
        self::PROVIDER_DEEPSEEK  => 'deepseek-chat',
    ];

    public const PROVIDER_LABELS = [
        self::PROVIDER_GEMINI    => 'Google Gemini',
        self::PROVIDER_OPENAI    => 'OpenAI (ChatGPT)',
        self::PROVIDER_ANTHROPIC => 'Anthropic (Claude)',
        self::PROVIDER_DEEPSEEK  => 'DeepSeek',
        self::PROVIDER_LOCAL     => 'Modo Estruturado Local (sem API Key)',
    ];

    private const REMOTE_PROVIDERS = [
        self::PROVIDER_GEMINI,
        self::PROVIDER_OPENAI,
        self::PROVIDER_ANTHROPIC,
        self::PROVIDER_DEEPSEEK,
    ];

    public function __construct(
        private readonly ?string $configFile = null
    ) {
    }

    public function resolveActiveProvider(): string
    {
        $cfg = $this->loadConfig();
        $raw = strtolower(trim((string)($cfg['provider'] ?? '')));
        if (in_array($raw, [...self::REMOTE_PROVIDERS, self::PROVIDER_LOCAL], true)) {
            return $raw;
        }
        foreach (self::REMOTE_PROVIDERS as $p) {
            if ($this->resolveProviderApiKey($p) !== '') {
                return $p;
            }
        }
        return self::PROVIDER_LOCAL;
    }

    public function getAiConfigSummary(): array
    {
        $active = $this->resolveActiveProvider();
        $providersSummary = [];
        foreach (self::REMOTE_PROVIDERS as $p) {
            $key = $this->resolveProviderApiKey($p);
            $providersSummary[$p] = [
                'label'      => self::PROVIDER_LABELS[$p],
                'model'      => $this->resolveProviderModel($p),
                'has_key'    => $key !== '',
                'masked_key' => $this->maskKey($key),
            ];
        }

        $cfg = $this->loadConfig();
        $activeReady = $active !== self::PROVIDER_LOCAL && ($providersSummary[$active]['has_key'] ?? false);
        $activeModel = $active !== self::PROVIDER_LOCAL ? ($providersSummary[$active]['model'] ?? '') : 'local';

        return [
            'active_provider'                   => $active,
            'active_label'                      => self::PROVIDER_LABELS[$active] ?? 'Modo Estruturado Local',
            'active_model'                      => $activeModel,
            'active_ready'                      => $activeReady,
            'providers'                         => $providersSummary,
            'auto_pause_on_product_unavailable' => array_key_exists('auto_pause_on_product_unavailable', $cfg)
                ? (bool)$cfg['auto_pause_on_product_unavailable']
                : true,
            'auto_resume_on_product_available'  => array_key_exists('auto_resume_on_product_available', $cfg)
                ? (bool)$cfg['auto_resume_on_product_available']
                : true,
        ];
    }

    public function saveMultiProviderConfig(array $input): bool
    {
        $path = $this->resolveConfigFilePath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        // Proteção contra perda de tokens: se o arquivo já existe mas está corrompido/ilegível,
        // aborta a gravação (salvando backup .corrupt) em vez de sobrescrever todas as chaves com [].
        $existing = [];
        if (is_file($path)) {
            $rawExisting = @file_get_contents($path);
            if (!is_string($rawExisting)) {
                error_log('[DomainBlog][AI] Abortando save: arquivo de configuração ilegível (' . basename($path) . ').');
                return false;
            }
            if (trim($rawExisting) !== '') {
                $decodedExisting = json_decode($rawExisting, true);
                if (!is_array($decodedExisting)) {
                    @copy($path, $path . '.corrupt.' . date('YmdHis'));
                    error_log('[DomainBlog][AI] Abortando save: JSON corrompido detectado; backup criado para evitar perda de tokens.');
                    return false;
                }
                $existing = $decodedExisting;
            }
        }
        $providersCfg = is_array($existing['providers'] ?? null) ? $existing['providers'] : [];

        if (empty($providersCfg[self::PROVIDER_GEMINI]['api_key']) && !empty($existing['gemini_api_key'])) {
            $providersCfg[self::PROVIDER_GEMINI]['api_key'] = (string)$existing['gemini_api_key'];
        }

        $selectedProvider = strtolower(trim((string)($input['provider'] ?? $this->resolveActiveProvider())));
        if (!in_array($selectedProvider, [...self::REMOTE_PROVIDERS, self::PROVIDER_LOCAL], true)) {
            $selectedProvider = self::PROVIDER_GEMINI;
        }

        foreach (self::REMOTE_PROVIDERS as $p) {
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
        $existing['gemini_api_key'] = (string)($providersCfg[self::PROVIDER_GEMINI]['api_key'] ?? '');
        $existing['gemini_model'] = (string)($providersCfg[self::PROVIDER_GEMINI]['model'] ?? self::DEFAULT_MODELS[self::PROVIDER_GEMINI]);
        if (array_key_exists('auto_pause_on_product_unavailable', $input)) {
            $existing['auto_pause_on_product_unavailable'] = (bool)$input['auto_pause_on_product_unavailable'];
        }
        if (array_key_exists('auto_resume_on_product_available', $input)) {
            $existing['auto_resume_on_product_available'] = (bool)$input['auto_resume_on_product_available'];
        }
        $existing['updated_at'] = date('Y-m-d H:i:s');

        $encoded = json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            return false;
        }

        $tmpPath = $path . '.tmp.' . bin2hex(random_bytes(4));
        $written = false;
        if (@file_put_contents($tmpPath, $encoded . "\n", LOCK_EX) !== false) {
            @chmod($tmpPath, 0600);
            if (@rename($tmpPath, $path)) {
                $written = true;
            } else {
                @unlink($tmpPath);
            }
        }
        // Fallback para hospedagens compartilhadas onde rename() pode falhar (mantendo sempre 0600)
        if (!$written) {
            @chmod($dir, 0750);
            if (is_file($path)) {
                @chmod($path, 0600);
            }
            $written = @file_put_contents($path, $encoded . "\n", LOCK_EX) !== false;
        }
        if ($written) {
            @chmod($path, 0600);
            return true;
        }
        $lastErr = error_get_last();
        error_log('[DomainBlog][AI] Falha ao gravar configuração em ' . $path . ': ' . (string)($lastErr['message'] ?? 'permissão negada'));
        return false;
    }

    public function resolveProviderModel(string $provider): string
    {
        $cfg = $this->loadConfig();
        $m = trim((string)($cfg['providers'][$provider]['model'] ?? ''));
        if ($m === '' && $provider === self::PROVIDER_GEMINI) {
            $m = trim((string)($cfg['gemini_model'] ?? ''));
        }
        // Auto-migra modelos aposentados pelos provedores para o sucessor ativo
        if ($provider === self::PROVIDER_GEMINI && ($m === '' || $m === 'gemini-2.5-flash')) {
            return self::DEFAULT_MODELS[self::PROVIDER_GEMINI];
        }
        if ($provider === self::PROVIDER_ANTHROPIC && ($m === '' || $m === 'claude-3-5-sonnet-latest')) {
            return self::DEFAULT_MODELS[self::PROVIDER_ANTHROPIC];
        }
        if ($m !== '') {
            return $m;
        }
        return self::DEFAULT_MODELS[$provider] ?? 'gemini-3.5-flash-lite';
    }

    public function resolveProviderApiKey(string $provider): string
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
            self::PROVIDER_DEEPSEEK  => 'DEEPSEEK_API_KEY',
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
}
