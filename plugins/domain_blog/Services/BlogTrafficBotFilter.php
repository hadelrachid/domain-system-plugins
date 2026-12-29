<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

/**
 * Filtro avançado de robôs, crawlers e datacenters de nuvem para o medidor do DomainBlog.
 * Garante que apenas leitores humanos reais contem em views e CTR.
 */
final class BlogTrafficBotFilter
{
    private const BOT_PATTERNS = [
        'bot',
        'crawler',
        'spider',
        'slurp',
        'googlebot',
        'google-inspectiontool',
        'bingbot',
        'yandex',
        'duckduckbot',
        'baiduspider',
        'facebookexternalhit',
        'facebot',
        'meta-externalagent',
        'whatsapp',
        'telegrambot',
        'twitterbot',
        'linkedinbot',
        'discordbot',
        'pinterest',
        'ahrefs',
        'semrush',
        'mj12bot',
        'dotbot',
        'petalbot',
        'applebot',
        'gptbot',
        'oai-searchbot',
        'claudebot',
        'anthropic-ai',
        'perplexitybot',
        'amazonbot',
        'bytespider',
        'bytedance',
        'dataforseo',
        'headlesschrome',
        'lighthouse',
        'pagespeed',
        'gtmetrix',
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
        'httpclient',
        'postmanruntime',
        'scrapy',
        'playwright',
        'puppeteer',
        'selenium',
        'phantomjs',
    ];

    private const BOT_IPV6_PREFIXES = [
        '2001:4860:', // Googlebot / Google Inspection
        '2600:1900:', // Google Cloud
        '2a03:2880:', // Meta / Facebook
    ];

    public static function isBot(string $userAgent, ?string $ipAddress = null, ?string $acceptLanguage = null): bool
    {
        $ua = strtolower(trim($userAgent));
        if ($ua === '') {
            return true;
        }
        foreach (self::BOT_PATTERNS as $pattern) {
            if (str_contains($ua, $pattern)) {
                return true;
            }
        }
        if ($acceptLanguage !== null && trim($acceptLanguage) === '') {
            return true;
        }
        if ($ipAddress !== null && trim($ipAddress) !== '' && self::isKnownBotOrCloudIp($ipAddress)) {
            return true;
        }
        return false;
    }

    public static function isKnownBotOrCloudIp(string $ip): bool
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

        $parts = explode('.', $ip);
        if (count($parts) !== 4) {
            return false;
        }
        $o1 = (int)$parts[0];
        $o2 = (int)$parts[1];
        $o3 = (int)$parts[2];

        // Googlebot / Google Search
        if (
            ($o1 === 66 && $o2 === 249 && $o3 >= 64 && $o3 <= 95)
            || ($o1 === 64 && $o2 === 233 && $o3 >= 160 && $o3 <= 191)
            || ($o1 === 66 && $o2 === 102 && $o3 <= 15)
            || ($o1 === 72 && $o2 === 14 && $o3 >= 192)
        ) {
            return true;
        }
        // Bingbot
        if (
            ($o1 === 40 && $o2 === 77 && $o3 === 167)
            || ($o1 === 157 && $o2 === 55 && $o3 === 39)
            || ($o1 === 207 && $o2 === 46 && $o3 === 13)
        ) {
            return true;
        }
        // Applebot & IBM
        if ($o1 === 17 || $o1 === 9) {
            return true;
        }
        // Tencent Cloud
        if (
            ($o1 === 43 && $o2 >= 128 && $o2 <= 159)
            || ($o1 === 129 && $o2 === 226)
            || ($o1 === 119 && ($o2 === 28 || $o2 === 29))
            || ($o1 === 150 && $o2 === 109)
            || ($o1 === 49 && $o2 === 51)
        ) {
            return true;
        }
        // Alibaba Cloud
        if (
            ($o1 === 47 && (($o2 >= 74 && $o2 <= 75) || ($o2 >= 88 && $o2 <= 95) || $o2 === 235))
            || ($o1 === 8 && $o2 >= 208 && $o2 <= 223)
        ) {
            return true;
        }
        // Huawei Cloud / PetalBot
        if (
            ($o1 === 114 && $o2 === 119)
            || ($o1 === 159 && $o2 === 138)
            || ($o1 === 119 && $o2 === 8)
        ) {
            return true;
        }
        // Hetzner / DigitalOcean scraper-heavy blocks
        if (($o1 === 136 && $o2 === 243) || ($o1 === 167 && $o2 === 99)) {
            return true;
        }

        return false;
    }
}
