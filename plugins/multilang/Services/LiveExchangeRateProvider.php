<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Services;

use Throwable;

/**
 * Provedor de cotações cambiais ao vivo com cache em memória (por requisição) + disco (6 horas).
 * Usa escrita atômica (.tmp + rename) e cooldown em falha para nunca bloquear requisições em série.
 */
final class LiveExchangeRateProvider
{
    public const CACHE_TTL_SECONDS = 21600; // 6 horas
    private const API_URL = 'https://open.er-api.com/v6/latest/USD';

    /** @var ?callable(string): ?string */
    private $httpFetcher;
    private string $cachePath;

    /** @var ?array<string, float> Cache em memória por ciclo de requisição */
    private ?array $memoryRates = null;
    private bool $fetchFailedThisRequest = false;

    /**
     * @param ?callable(string): ?string $httpFetcher Injetável para testes unitários determinísticos
     */
    public function __construct(?string $cachePath = null, ?callable $httpFetcher = null)
    {
        if ($cachePath !== null && trim($cachePath) !== '') {
            $this->cachePath = $cachePath;
        } else {
            $root = defined('BASE_PATH')
                ? rtrim((string)BASE_PATH, '/\\')
                : (defined('DOMAIN_SYSTEM_ROOT') ? rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') : dirname(__DIR__, 4));
            $this->cachePath = $root . '/storage/cache/multilang_rates.json';
        }
        $this->httpFetcher = $httpFetcher;
    }

    /**
     * Retorna mapa de taxas relativas a USD = 1.0 (`['USD' => 1.0, 'BRL' => ..., 'EUR' => ..., 'GBP' => ...]`).
     *
     * @param array<string, float> $fallbackRates
     * @return array<string, float>
     */
    public function getRates(array $fallbackRates): array
    {
        if ($this->memoryRates !== null) {
            return array_merge($fallbackRates, $this->memoryRates);
        }

        $cached = $this->readValidCache();
        if ($cached !== null) {
            $this->memoryRates = $cached;
            return array_merge($fallbackRates, $cached);
        }

        // Em CLI/PHPUnit sem fetcher injetado ou se já falhou nesta requisição, evita rede
        if ($this->fetchFailedThisRequest || ($this->httpFetcher === null && PHP_SAPI === 'cli')) {
            return $fallbackRates;
        }

        $fetched = $this->fetchFromApi();
        if ($fetched !== null) {
            $this->memoryRates = $fetched;
            $this->writeCacheAtomic($fetched);
            return array_merge($fallbackRates, $fetched);
        }

        $this->fetchFailedThisRequest = true;
        $stale = $this->readValidCache(true);
        if ($stale !== null) {
            $this->memoryRates = $stale;
            return array_merge($fallbackRates, $stale);
        }

        return $fallbackRates;
    }

    /**
     * @return ?array<string, float>
     */
    private function readValidCache(bool $allowStale = false): ?array
    {
        if (!is_file($this->cachePath)) {
            return null;
        }
        $raw = @file_get_contents($this->cachePath);
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !is_array($decoded['rates'] ?? null)) {
            return null;
        }
        $fetchedAt = (int)($decoded['fetched_at'] ?? 0);
        if (!$allowStale && ($fetchedAt <= 0 || (time() - $fetchedAt) > self::CACHE_TTL_SECONDS)) {
            return null;
        }
        return $this->sanitizeRates($decoded['rates']);
    }

    /**
     * @return ?array<string, float>
     */
    private function fetchFromApi(): ?array
    {
        try {
            $body = null;
            if ($this->httpFetcher !== null) {
                $body = ($this->httpFetcher)(self::API_URL);
            } elseif (function_exists('curl_init')) {
                $ch = curl_init(self::API_URL);
                if ($ch !== false) {
                    curl_setopt_array($ch, [
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_TIMEOUT        => 3,
                        CURLOPT_CONNECTTIMEOUT => 2,
                        CURLOPT_SSL_VERIFYPEER => true,
                        CURLOPT_SSL_VERIFYHOST => 2,
                        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
                    ]);
                    $resp = curl_exec($ch);
                    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    if (is_string($resp) && $code === 200) {
                        $body = $resp;
                    }
                }
            }

            if (!is_string($body) || trim($body) === '') {
                return null;
            }
            $json = json_decode($body, true);
            if (!is_array($json) || !is_array($json['rates'] ?? null)) {
                return null;
            }
            return $this->sanitizeRates($json['rates']);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $rawRates
     * @return ?array<string, float>
     */
    private function sanitizeRates(array $rawRates): ?array
    {
        $wanted = ['BRL', 'EUR', 'GBP', 'USD'];
        $clean = ['USD' => 1.0];
        foreach ($wanted as $code) {
            if ($code === 'USD') {
                continue;
            }
            $val = $rawRates[$code] ?? null;
            if (is_numeric($val) && (float)$val > 0.01 && (float)$val < 1000.0) {
                $clean[$code] = round((float)$val, 6);
            }
        }
        return count($clean) >= 3 ? $clean : null;
    }

    /**
     * @param array<string, float> $rates
     */
    private function writeCacheAtomic(array $rates): void
    {
        $dir = dirname($this->cachePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $payload = json_encode([
            'fetched_at' => time(),
            'rates'      => $rates,
        ], JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            return;
        }
        $tmp = $this->cachePath . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $payload, LOCK_EX) !== false) {
            if (!@rename($tmp, $this->cachePath)) {
                @unlink($tmp);
                @file_put_contents($this->cachePath, $payload, LOCK_EX);
            }
        }
    }
}
