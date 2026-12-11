<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Controllers;

use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Plugins\multilang\Services\MultilangConfigStore;
use DomainSystem\Plugins\multilang\Services\VisitorLocaleDetector;

/**
 * Controlador público de troca de idioma/moeda com proteção anti-Open-Redirect.
 */
final class LocaleSwitchController
{
    public function __construct(
        private readonly MultilangConfigStore $configStore
    ) {
    }

    public function switchLocale(Request $request): Response
    {
        $cfg = $this->configStore->load();
        $locale = trim((string)($request->request['locale'] ?? $request->query['locale'] ?? ''));
        $currency = strtoupper(trim((string)($request->request['currency'] ?? $request->query['currency'] ?? '')));
        $returnTo = trim((string)($request->request['redirect'] ?? $request->query['redirect'] ?? '/'));

        // Anti-Open-Redirect & Header Injection: somente caminho interno seguro começando com /
        if (
            $returnTo === ''
            || preg_match('/[\x00-\x1F\x7F]/', $returnTo) === 1
            || !str_starts_with($returnTo, '/')
            || str_starts_with($returnTo, '//')
            || str_starts_with($returnTo, '/\\')
            || parse_url($returnTo, PHP_URL_HOST) !== null
            || parse_url($returnTo, PHP_URL_SCHEME) !== null
        ) {
            $returnTo = '/';
        }

        $forwardedProto = strtolower(trim((string)($request->server['HTTP_X_FORWARDED_PROTO'] ?? '')));
        $isHttps = (!empty($request->server['HTTPS']) && strtolower((string)$request->server['HTTPS']) !== 'off')
            || $forwardedProto === 'https';
        $cookieOpts = [
            'expires'  => time() + (86400 * 30),
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ];

        $headers = ['Location' => $returnTo];
        if (!headers_sent()) {
            if ($locale !== '' && in_array($locale, $cfg->enabledLocales, true)) {
                setcookie(VisitorLocaleDetector::COOKIE_LOCALE, $locale, $cookieOpts);
            }
            if ($currency !== '' && in_array($currency, $cfg->enabledCurrencies, true)) {
                setcookie(VisitorLocaleDetector::COOKIE_CURRENCY, $currency, $cookieOpts);
            }
        }

        return new Response('', 302, $headers);
    }
}
