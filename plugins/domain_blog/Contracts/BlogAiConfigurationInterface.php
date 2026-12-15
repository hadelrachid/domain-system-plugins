<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Contracts;

/**
 * Contrato segregado (ISP) para leitura e persistência segura das configurações
 * de provedores de IA (Google Gemini, DeepSeek, OpenAI/ChatGPT, Anthropic/Claude) do DomainBlog.
 */
interface BlogAiConfigurationInterface
{
    public function resolveActiveProvider(): string;

    public function resolveProviderModel(string $provider): string;

    public function resolveProviderApiKey(string $provider): string;

    /**
     * Retorna resumo seguro das configurações (chaves sempre mascaradas).
     *
     * @return array{
     *   active_provider: string,
     *   active_label: string,
     *   active_model: string,
     *   active_ready: bool,
     *   providers: array<string, array{label: string, model: string, has_key: bool, masked_key: string}>
     * }
     */
    public function getAiConfigSummary(): array;

    /**
     * Salva provedor ativo, modelos e tokens de forma atômica.
     *
     * @param array<string, mixed> $input
     */
    public function saveMultiProviderConfig(array $input): bool;
}
