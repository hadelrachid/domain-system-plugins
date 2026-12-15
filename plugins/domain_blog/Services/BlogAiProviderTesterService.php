<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\Contracts\BlogAiConfigurationInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogAiHttpGatewayInterface;
use DomainSystem\Plugins\domain_blog\Contracts\BlogAiProviderTesterInterface;
use Throwable;

/**
 * Serviço dedicado para testar a conexão real com os provedores de IA (SRP / DIP).
 */
final class BlogAiProviderTesterService implements BlogAiProviderTesterInterface
{
    public function __construct(
        private readonly BlogAiConfigurationInterface $configStore,
        private readonly BlogAiHttpGatewayInterface $httpGateway
    ) {
    }

    public function testProviderConnection(
        string $provider,
        string $overrideApiKey = '',
        string $overrideModel = ''
    ): array {
        $p = strtolower(trim($provider));
        if (!in_array($p, [
            BlogAiConfigStore::PROVIDER_GEMINI,
            BlogAiConfigStore::PROVIDER_OPENAI,
            BlogAiConfigStore::PROVIDER_ANTHROPIC,
            BlogAiConfigStore::PROVIDER_DEEPSEEK,
        ], true)) {
            return [
                'success'    => false,
                'provider'   => $p,
                'model'      => '',
                'latency_ms' => 0,
                'message'    => 'Provedor de IA inválido para teste de conexão.',
            ];
        }

        $label = BlogAiConfigStore::PROVIDER_LABELS[$p] ?? ucfirst($p);
        $apiKey = trim($overrideApiKey) !== '' ? trim($overrideApiKey) : $this->configStore->resolveProviderApiKey($p);
        $model = trim($overrideModel) !== '' ? trim($overrideModel) : $this->configStore->resolveProviderModel($p);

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
            $resp = $this->httpGateway->call($p, $apiKey, $model, 'Responda exatamente este JSON: {"ok":true}', 12);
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
}
