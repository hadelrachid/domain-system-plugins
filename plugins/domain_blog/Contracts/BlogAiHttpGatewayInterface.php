<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Contracts;

/**
 * Contrato (DIP) para gateway HTTP de comunicação com provedores de IA
 * (Google Gemini, DeepSeek, OpenAI/ChatGPT e Anthropic/Claude).
 */
interface BlogAiHttpGatewayInterface
{
    public function call(string $provider, string $apiKey, string $model, string $prompt, int $timeout = 25): ?string;
}
