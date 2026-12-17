<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Services;

use DomainSystem\Plugins\seo\Contracts\RobotsTxtGeneratorInterface;

/**
 * Gerador dinâmico de robots.txt com proteção de rotas privadas e diretiva Sitemap.
 */
class RobotsTxtGenerator implements RobotsTxtGeneratorInterface
{
    /** @var array<int, string> */
    private const DEFAULT_DISALLOW = [
        '/admin',
        '/login',
        '/entrar',
        '/cadastro',
        '/sair',
        '/checkout',
        '/carrinho',
        '/minha-conta',
        '/meus-pedidos',
        '/conta',
        '/desejos',
        '/rastrear',
        '/i18n/',
        '/aluno/',
        '/api',
        '/webhook',
        '/dropship/',
        '/dropship/cron-tick',
        '/*?q=',
        '/*?sort=',
        '/*?ajax=',
        '/*?redirect=',
    ];

    public function generate(string $baseUrl, array $disallowPaths = []): string
    {
        $merged = array_merge(self::DEFAULT_DISALLOW, $disallowPaths);
        $normalized = [];

        foreach ($merged as $path) {
            $clean = trim(str_replace(["\r", "\n"], '', (string)$path));
            if ($clean === '') {
                continue;
            }
            if (!str_starts_with($clean, '/')) {
                $clean = '/' . $clean;
            }
            $normalized[$clean] = true;
        }

        $lines = [
            'User-agent: *',
            'Allow: /',
            'Allow: /api/media/',
            'Content-Signal: search=yes, ai-input=yes, ai-train=no',
        ];

        foreach (array_keys($normalized) as $path) {
            $lines[] = 'Disallow: ' . $path;
        }

        $cleanBase = rtrim(trim(str_replace(["\r", "\n"], '', $baseUrl)), '/');
        if ($cleanBase !== '' && preg_match('#^https?://#i', $cleanBase)) {
            $lines[] = '';
            $lines[] = 'Sitemap: ' . $cleanBase . '/sitemap.xml';
        }

        return implode("\n", $lines) . "\n";
    }
}
