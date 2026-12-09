<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

/**
 * Detector leve de bots, crawlers e robôs de indexação (SRP).
 * Impede que Googlebot/Bingbot/crawlers poluam a Trilha de Demanda de visitantes humanos.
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
        'gptbot',
        'oai-searchbot',
        'claudebot',
        'anthropic-ai',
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
    ];

    public static function isBot(?string $userAgent = null, ?string $ipAddress = null): bool
    {
        $ua = strtolower(trim((string)($userAgent ?? ($_SERVER['HTTP_USER_AGENT'] ?? ''))));
        if ($ua !== '') {
            foreach (self::BOT_SIGNATURES as $sig) {
                if (str_contains($ua, $sig)) {
                    return true;
                }
            }
        }

        $ip = trim((string)($ipAddress ?? ''));
        if ($ip !== '' && self::isGooglebotIpv4($ip)) {
            return true;
        }

        return false;
    }

    /**
     * Faixa oficial principal do Googlebot: 66.249.64.0/19 (66.249.64.0 – 66.249.95.255).
     */
    private static function isGooglebotIpv4(string $ip): bool
    {
        $parts = explode('.', $ip);
        if (count($parts) !== 4) {
            return false;
        }
        if ((int)$parts[0] === 66 && (int)$parts[1] === 249) {
            $octet3 = (int)$parts[2];
            return $octet3 >= 64 && $octet3 <= 95;
        }
        return false;
    }
}
