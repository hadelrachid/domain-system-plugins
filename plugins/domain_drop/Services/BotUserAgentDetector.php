<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

/**
 * Detector de bots, crawlers, scrapers e proxies automatizados (SRP).
 * Impede que Googlebot (IPv4/IPv6), Bingbot, crawlers de IA e scrapers poluam
 * a Trilha de Demanda de visitantes humanos reais.
 */
final class BotUserAgentDetector
{
    /** @var list<string> */
    private const BOT_SIGNATURES = [
        'googlebot',
        'google-inspectiontool',
        'adsbot-google',
        'apis-google',
        'mediapartners-google',
        'storebot-google',
        'bingbot',
        'msnbot',
        'adidxbot',
        'slurp',
        'duckduckbot',
        'baiduspider',
        'yandexbot',
        'yandex',
        'sogou',
        'exabot',
        'facebot',
        'facebookexternalhit',
        'meta-externalagent',
        'ia_archiver',
        'ahrefsbot',
        'semrushbot',
        'mj12bot',
        'dotbot',
        'petalbot',
        'bytespider',
        'bytedance',
        'gptbot',
        'oai-searchbot',
        'claudebot',
        'anthropic-ai',
        'perplexitybot',
        'amazonbot',
        'ccbot',
        'dataforseo',
        'barkrowler',
        'applebot',
        'whatsapp',
        'telegrambot',
        'twitterbot',
        'linkedinbot',
        'discordbot',
        'pinterestbot',
        'headlesschrome',
        'lighthouse',
        'chrome-lighthouse',
        'pagespeed',
        'ptst/',
        'crawler',
        'spider',
        'uptimebot',
        'uptimerobot',
        'pingdom',
        'curl/',
        'wget/',
        'python-requests',
        'python-urllib',
        'httpx/',
        'aiohttp/',
        'go-http-client',
        'guzzlehttp',
        'okhttp/',
        'axios/',
        'node-fetch',
        'scrapy',
        'playwright',
        'puppeteer',
        'selenium',
        'phantomjs',
    ];

    /** @var list<string> */
    private const BOT_IPV6_PREFIXES = [
        '2001:4860:', // Googlebot / Google LLC / Google Inspection
        '2600:1900:', // Google Cloud crawlers
        '2a03:2880:', // Meta / Facebook crawlers
    ];

    public static function isBot(?string $userAgent = null, ?string $ipAddress = null): bool
    {
        $rawUa = $userAgent ?? ($_SERVER['HTTP_USER_AGENT'] ?? null);
        $ua = strtolower(trim((string)($rawUa ?? '')));

        if ($ua !== '') {
            foreach (self::BOT_SIGNATURES as $sig) {
                if (str_contains($ua, $sig)) {
                    return true;
                }
            }
        } elseif ($userAgent === null && isset($_SERVER['REQUEST_METHOD'])) {
            // Requisição HTTP real sem User-Agent é quase sempre script/bot
            // (Nota: chamadas com $userAgent === '' fazem checagem retroativa somente por IP, ex.: demand.php)
            return true;
        }

        // Em requisições web reais, navegadores humanos sempre enviam Accept-Language
        if ($userAgent === null && isset($_SERVER['REQUEST_METHOD'])) {
            $acceptLang = trim((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
            if ($acceptLang === '') {
                return true;
            }
        }

        $ip = strtolower(trim((string)($ipAddress ?? '')));
        if ($ip !== '' && self::isKnownCrawlerIp($ip)) {
            return true;
        }

        return false;
    }

    public static function isKnownCrawlerIp(string $ip): bool
    {
        $ip = strtolower(trim($ip));
        if ($ip === '') {
            return false;
        }

        foreach (self::BOT_IPV6_PREFIXES as $prefix) {
            if (str_starts_with($ip, $prefix)) {
                return true;
            }
        }

        return self::isKnownCrawlerIpv4($ip);
    }

    /**
     * Faixas oficiais IPv4 de crawlers e datacenters de nuvem usados por scrapers
     * (Googlebot, Bingbot, Applebot, Tencent Cloud, Alibaba Cloud, Huawei Cloud, IBM, Hetzner, DigitalOcean).
     * Nunca inclui faixas residenciais brasileiras (177.*, 179.*, 187.*, 189.*, 191.*, 200.*, 201.*).
     */
    private static function isKnownCrawlerIpv4(string $ip): bool
    {
        $parts = explode('.', $ip);
        if (count($parts) !== 4) {
            return false;
        }
        $o1 = (int)$parts[0];
        $o2 = (int)$parts[1];
        $o3 = (int)$parts[2];

        // Googlebot 66.249.64.0/19
        if ($o1 === 66 && $o2 === 249 && $o3 >= 64 && $o3 <= 95) {
            return true;
        }
        // Google Proxy / Search 64.233.160.0/19, 66.102.0.0/20, 72.14.192.0/18
        if ($o1 === 64 && $o2 === 233 && $o3 >= 160 && $o3 <= 191) {
            return true;
        }
        if ($o1 === 66 && $o2 === 102 && $o3 >= 0 && $o3 <= 15) {
            return true;
        }
        if ($o1 === 72 && $o2 === 14 && $o3 >= 192 && $o3 <= 255) {
            return true;
        }
        // Bingbot 40.77.167.0/24, 157.55.39.0/24, 207.46.13.0/24
        if (
            ($o1 === 40 && $o2 === 77 && $o3 === 167)
            || ($o1 === 157 && $o2 === 55 && $o3 === 39)
            || ($o1 === 207 && $o2 === 46 && $o3 === 13)
        ) {
            return true;
        }
        // Applebot 17.0.0.0/8 & IBM Datacenter 9.0.0.0/8
        if ($o1 === 17 || $o1 === 9) {
            return true;
        }
        // Tencent Cloud (43.128.0.0/11, 129.226.0.0/16, 119.28.0.0/15, 150.109.0.0/16, 49.51.0.0/16)
        if (
            ($o1 === 43 && $o2 >= 128 && $o2 <= 159)
            || ($o1 === 129 && $o2 === 226)
            || ($o1 === 119 && ($o2 === 28 || $o2 === 29))
            || ($o1 === 150 && $o2 === 109)
            || ($o1 === 49 && $o2 === 51)
        ) {
            return true;
        }
        // Alibaba Cloud (47.74.0.0/15, 47.88.0.0/13, 47.235.0.0/16, 8.208.0.0/12)
        if (
            ($o1 === 47 && (($o2 >= 74 && $o2 <= 75) || ($o2 >= 88 && $o2 <= 95) || $o2 === 235))
            || ($o1 === 8 && $o2 >= 208 && $o2 <= 223)
        ) {
            return true;
        }
        // Huawei Cloud / PetalBot (114.119.0.0/16, 159.138.0.0/16, 119.8.0.0/16)
        if (
            ($o1 === 114 && $o2 === 119)
            || ($o1 === 159 && $o2 === 138)
            || ($o1 === 119 && $o2 === 8)
        ) {
            return true;
        }
        // Hetzner / DigitalOcean scraper-heavy blocks (136.243.0.0/16, 167.99.0.0/16)
        if (($o1 === 136 && $o2 === 243) || ($o1 === 167 && $o2 === 99)) {
            return true;
        }

        return false;
    }
}
