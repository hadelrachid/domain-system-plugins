<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

/**
 * Resolve localização aproximada (país, cidade, estado e operadora/ISP) por endereço IP
 * exclusivamente para exibição no painel administrativo, usando consulta em lote e cache
 * persistente em disco (30 dias) — sem exigir permissão de geolocalização do navegador e
 * com zero impacto na vitrine pública (SRP).
 */
final class IpGeoLookupService
{
    private const CACHE_TTL_SECONDS = 2592000; // 30 dias
    private const MAX_CACHE_ENTRIES = 1500;
    private const MAX_BATCH_PER_REQUEST = 40;

    private string $cacheFile;

    /** @var callable|null */
    private $batchFetcher;

    public function __construct(?string $cacheFile = null, ?callable $batchFetcher = null)
    {
        $root = defined('DOMAIN_SYSTEM_ROOT')
            ? rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\')
            : dirname(__DIR__, 4);
        $this->cacheFile = $cacheFile ?? ($root . '/storage/cache/ip_geo_cache.json');
        $this->batchFetcher = $batchFetcher;
    }

    /**
     * @param list<string> $ips
     * @return array<string, array{country_code: string, country: string, region: string, city: string, isp: string, hosting: bool, proxy: bool, mobile: bool, flag: string, label: string}>
     */
    public function resolveBatch(array $ips): array
    {
        $unique = [];
        foreach ($ips as $raw) {
            $ip = trim((string)$raw);
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
                $unique[$ip] = true;
            }
        }
        if ($unique === []) {
            return [];
        }

        $cache = $this->loadCache();
        $now = time();
        $results = [];
        $toLookup = [];

        foreach (array_keys($unique) as $ip) {
            if (!self::isPublicIp($ip)) {
                $results[$ip] = [
                    'country_code' => '',
                    'country'      => 'Local',
                    'region'       => '',
                    'city'         => 'Rede Local',
                    'isp'          => '',
                    'hosting'      => false,
                    'proxy'        => false,
                    'mobile'       => false,
                    'flag'         => '🏠',
                    'label'        => '🏠 Rede Local',
                ];
                continue;
            }

            if (isset($cache[$ip]) && is_array($cache[$ip]) && ($now - (int)($cache[$ip]['ts'] ?? 0)) < self::CACHE_TTL_SECONDS) {
                $results[$ip] = $this->formatRecord($cache[$ip]);
                continue;
            }

            if (count($toLookup) < self::MAX_BATCH_PER_REQUEST) {
                $toLookup[] = $ip;
            }
        }

        if ($toLookup !== []) {
            $fetched = $this->fetchFromRemote($toLookup);
            $dirty = false;
            foreach ($fetched as $ip => $entry) {
                $entry['ts'] = $now;
                $cache[$ip] = $entry;
                $results[$ip] = $this->formatRecord($entry);
                $dirty = true;
            }
            if ($dirty) {
                $this->saveCache($cache);
            }
        }

        return $results;
    }

    public static function countryCodeToFlag(string $code): string
    {
        $upper = strtoupper(trim($code));
        if (strlen($upper) !== 2 || !ctype_alpha($upper)) {
            return '🌐';
        }
        $first = mb_chr(0x1F1E6 + ord($upper[0]) - 65, 'UTF-8');
        $second = mb_chr(0x1F1E6 + ord($upper[1]) - 65, 'UTF-8');
        return ($first && $second) ? ($first . $second) : '🌐';
    }

    private static function isPublicIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * @param list<string> $ips
     * @return array<string, array<string, mixed>>
     */
    private function fetchFromRemote(array $ips): array
    {
        if ($this->batchFetcher !== null) {
            $raw = ($this->batchFetcher)($ips);
            return is_array($raw) ? $this->normalizeBatchRows($raw) : [];
        }

        if (!function_exists('curl_init')) {
            return [];
        }

        $payload = [];
        foreach ($ips as $ip) {
            $payload[] = [
                'query'  => $ip,
                'fields' => 'status,query,country,countryCode,region,city,isp,mobile,proxy,hosting',
            ];
        }

        $ch = curl_init('http://ip-api.com/batch');
        if ($ch === false) {
            return [];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => (string)json_encode($payload),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_USERAGENT      => 'DomainSystem-DemandAudit/1.0',
        ]);
        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($response) || $httpCode !== 200) {
            return [];
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            return [];
        }

        return $this->normalizeBatchRows($decoded);
    }

    /**
     * @param array<int, mixed> $rows
     * @return array<string, array<string, mixed>>
     */
    private function normalizeBatchRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row) || ($row['status'] ?? 'success') !== 'success') {
                continue;
            }
            $ip = trim((string)($row['query'] ?? ''));
            if ($ip === '') {
                continue;
            }
            $out[$ip] = [
                'country_code' => strtoupper(trim((string)($row['countryCode'] ?? ''))),
                'country'      => trim((string)($row['country'] ?? '')),
                'region'       => trim((string)($row['region'] ?? '')),
                'city'         => trim((string)($row['city'] ?? '')),
                'isp'          => trim((string)($row['isp'] ?? '')),
                'hosting'      => !empty($row['hosting']),
                'proxy'        => !empty($row['proxy']),
                'mobile'       => !empty($row['mobile']),
            ];
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $entry
     * @return array{country_code: string, country: string, region: string, city: string, isp: string, hosting: bool, proxy: bool, mobile: bool, flag: string, label: string}
     */
    private function formatRecord(array $entry): array
    {
        $cc = strtoupper(trim((string)($entry['country_code'] ?? '')));
        $city = trim((string)($entry['city'] ?? ''));
        $region = trim((string)($entry['region'] ?? ''));
        $country = trim((string)($entry['country'] ?? ''));
        $isp = trim((string)($entry['isp'] ?? ''));
        $flag = self::countryCodeToFlag($cc);

        $placeParts = [];
        if ($city !== '') {
            $placeParts[] = $city;
        }
        if ($cc === 'BR' && $region !== '') {
            $placeParts[] = $region;
        } elseif ($country !== '') {
            $placeParts[] = $country;
        } elseif ($cc !== '') {
            $placeParts[] = $cc;
        }
        $place = implode(', ', $placeParts);
        if ($place === '') {
            $place = $cc !== '' ? $cc : 'Desconhecido';
        }

        $shortIsp = $isp !== '' ? mb_strimwidth($isp, 0, 28, '…') : '';
        $label = $flag . ' ' . $place . ($shortIsp !== '' ? ' • ' . $shortIsp : '');

        return [
            'country_code' => $cc,
            'country'      => $country,
            'region'       => $region,
            'city'         => $city,
            'isp'          => $isp,
            'hosting'      => !empty($entry['hosting']),
            'proxy'        => !empty($entry['proxy']),
            'mobile'       => !empty($entry['mobile']),
            'flag'         => $flag,
            'label'        => $label,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function loadCache(): array
    {
        if (!is_file($this->cacheFile)) {
            return [];
        }
        $raw = @file_get_contents($this->cacheFile);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, array<string, mixed>> $cache
     */
    private function saveCache(array $cache): void
    {
        if (count($cache) > self::MAX_CACHE_ENTRIES) {
            uasort($cache, static fn (array $a, array $b): int => (int)($b['ts'] ?? 0) <=> (int)($a['ts'] ?? 0));
            $cache = array_slice($cache, 0, self::MAX_CACHE_ENTRIES, true);
        }

        $dir = dirname($this->cacheFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $tmp = $this->cacheFile . '.tmp.' . getmypid();
        if (@file_put_contents($tmp, (string)json_encode($cache, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false) {
            @rename($tmp, $this->cacheFile);
        }
    }
}
