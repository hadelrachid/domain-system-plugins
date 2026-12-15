<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\Contracts\BlogAiHttpGatewayInterface;

/**
 * Gateway HTTP dedicado para comunicação com APIs de IA (Gemini, DeepSeek, OpenAI, Anthropic) (SRP).
 * Centraliza headers seguros, limite de tamanho de resposta, mascaramento de segredos
 * e retry controlado exclusivamente em erros transitórios (HTTP 429 / 5xx).
 */
final class BlogAiHttpGateway implements BlogAiHttpGatewayInterface
{
    /** @var ?callable(string, string, string, string): ?string */
    private $customCaller;

    /**
     * @param ?callable(string, string, string, string): ?string $customCaller Opcional para injeção em testes
     */
    public function __construct(?callable $customCaller = null)
    {
        $this->customCaller = $customCaller;
    }

    public function call(string $provider, string $apiKey, string $model, string $prompt, int $timeout = 25): ?string
    {
        if ($this->customCaller !== null) {
            return ($this->customCaller)($provider, $apiKey, $model, $prompt);
        }

        return match ($provider) {
            BlogAiConfigStore::PROVIDER_OPENAI    => $this->callOpenAi($apiKey, $model, $prompt, $timeout),
            BlogAiConfigStore::PROVIDER_ANTHROPIC => $this->callAnthropic($apiKey, $model, $prompt, $timeout),
            BlogAiConfigStore::PROVIDER_DEEPSEEK  => $this->callDeepSeek($apiKey, $model, $prompt, $timeout),
            default                               => $this->callGemini($apiKey, $model, $prompt, $timeout),
        };
    }

    private function callGemini(string $apiKey, string $model, string $prompt, int $timeout): ?string
    {
        $endpoint = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
            rawurlencode($model)
        );
        $decoded = $this->postJson($endpoint, [
            'contents'         => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'temperature'      => 0.65,
                'maxOutputTokens'  => 4096,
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

    private function callOpenAi(string $apiKey, string $model, string $prompt, int $timeout): ?string
    {
        $payload = [
            'model'           => $model,
            'max_tokens'      => 4096,
            'response_format' => ['type' => 'json_object'],
            'messages'        => [
                ['role' => 'system', 'content' => 'Você é o redator-chefe de SEO do DomainBlog. Responda apenas com JSON válido.'],
                ['role' => 'user', 'content' => $prompt],
            ],
        ];
        // Modelos reasoning (o1/o3/gpt-5) rejeitam temperature customizada com HTTP 400
        if (!preg_match('/^(?:o[134]|gpt-5)/i', trim($model))) {
            $payload['temperature'] = 0.65;
        }
        $decoded = $this->postJson('https://api.openai.com/v1/chat/completions', $payload, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ], $timeout, $apiKey);

        $text = $decoded['choices'][0]['message']['content'] ?? null;
        return is_string($text) ? $text : null;
    }

    private function callDeepSeek(string $apiKey, string $model, string $prompt, int $timeout): ?string
    {
        $payload = [
            'model'      => $model,
            'max_tokens' => 4096,
            'messages'   => [
                ['role' => 'system', 'content' => 'Você é o redator-chefe de SEO do DomainBlog. Responda apenas com JSON válido.'],
                ['role' => 'user', 'content' => $prompt],
            ],
        ];
        if (!str_contains(strtolower($model), 'reasoner')) {
            $payload['temperature'] = 0.65;
            $payload['response_format'] = ['type' => 'json_object'];
        }
        $decoded = $this->postJson('https://api.deepseek.com/chat/completions', $payload, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ], $timeout, $apiKey);

        $text = $decoded['choices'][0]['message']['content'] ?? null;
        return is_string($text) ? $text : null;
    }

    private function callAnthropic(string $apiKey, string $model, string $prompt, int $timeout): ?string
    {
        $decoded = $this->postJson('https://api.anthropic.com/v1/messages', [
            'model'       => $model,
            'max_tokens'  => 4096,
            'temperature' => 0.65,
            'system'      => 'Você é o redator-chefe de SEO do DomainBlog. Responda EXCLUSIVAMENTE com um único objeto JSON válido, sem texto antes ou depois.',
            'messages'    => [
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
        $chunks = [];
        foreach ($blocks as $blk) {
            if (is_array($blk) && ($blk['type'] ?? '') === 'text' && isset($blk['text']) && is_string($blk['text']) && $blk['text'] !== '') {
                $chunks[] = $blk['text'];
            }
        }
        return $chunks !== [] ? implode("\n", $chunks) : null;
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string> $headers
     * @return array<string, mixed>
     */
    private function postJson(string $endpoint, array $payload, array $headers, int $timeout, string $secretToRedact): array
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('Extensão cURL indisponível no PHP.');
        }

        $payloadJson = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($payloadJson === false) {
            throw new \RuntimeException('Falha ao serializar payload JSON para a API de IA.');
        }
        $maxAttempts = 2;
        $lastError = 'Erro desconhecido na API de IA.';

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $ch = curl_init($endpoint);
            if ($ch === false) {
                throw new \RuntimeException('Falha ao inicializar cURL.');
            }

            $opts = [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payloadJson,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => max(5, min(60, $timeout)),
                CURLOPT_CONNECTTIMEOUT => min(8, max(3, $timeout)),
                CURLOPT_MAXFILESIZE    => 2097152,
                CURLOPT_HTTPHEADER     => $headers,
            ];
            if (defined('CURLPROTO_HTTPS')) {
                $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
            }
            curl_setopt_array($ch, $opts);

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

            $isTransient = ($httpCode === 429 || $httpCode >= 500);
            if ($isTransient && $attempt < $maxAttempts) {
                usleep(300000);
                continue;
            }
            throw new \RuntimeException($lastError);
        }

        throw new \RuntimeException($lastError);
    }
}
