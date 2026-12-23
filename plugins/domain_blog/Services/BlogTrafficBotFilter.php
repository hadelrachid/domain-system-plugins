<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

/**
 * Filtro leve de robôs/crawlers para garantir que o medidor do DomainBlog conte apenas leitores humanos.
 */
final class BlogTrafficBotFilter
{
    private const BOT_PATTERNS = [
        'bot',
        'crawler',
        'spider',
        'slurp',
        'googlebot',
        'bingbot',
        'yandex',
        'duckduckbot',
        'baiduspider',
        'facebookexternalhit',
        'facebot',
        'whatsapp',
        'telegrambot',
        'twitterbot',
        'linkedinbot',
        'pinterest',
        'ahrefs',
        'semrush',
        'mj12bot',
        'dotbot',
        'petalbot',
        'applebot',
        'gptbot',
        'claudebot',
        'bytespider',
        'headlesschrome',
        'lighthouse',
        'pagespeed',
        'gtmetrix',
        'curl/',
        'wget/',
        'python-requests',
        'go-http-client',
        'httpclient',
        'postmanruntime',
    ];

    public static function isBot(string $userAgent): bool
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
        return false;
    }
}
