<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Controllers;

use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Plugins\seo\Contracts\MerchantFeedGeneratorInterface;
use DomainSystem\Plugins\seo\Contracts\RobotsTxtGeneratorInterface;
use DomainSystem\Plugins\seo\Contracts\SitemapGeneratorInterface;
use DomainSystem\Plugins\seo\Services\GoogleMerchantFeedGenerator;

/**
 * Controlador Público de Feeds SEO (SRP):
 * Serve /sitemap.xml, /robots.txt e /feed/google-shopping.xml consumidos por Googlebot e Google Merchant Center.
 */
class SeoPublicFeedController
{
    private MerchantFeedGeneratorInterface $merchantFeedGenerator;

    public function __construct(
        private readonly SitemapGeneratorInterface $sitemapGenerator,
        private readonly RobotsTxtGeneratorInterface $robotsGenerator,
        private readonly ?OsRuntimeInterface $runtime = null,
        ?MerchantFeedGeneratorInterface $merchantFeedGenerator = null
    ) {
        $this->merchantFeedGenerator = $merchantFeedGenerator ?? new GoogleMerchantFeedGenerator();
    }

    public function sitemap(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl($request);

        $entries = [
            [
                'loc'        => $baseUrl . '/',
                'lastmod'    => gmdate('Y-m-d'),
                'changefreq' => 'daily',
                'priority'   => '1.0',
            ],
        ];

        if ($this->runtime !== null) {
            $collected = $this->runtime->applyFilter('seo.sitemap.collect', $entries, $baseUrl);
            if (is_array($collected)) {
                $entries = $collected;
            }
        }

        $xml = $this->sitemapGenerator->generateXml($entries);

        return new Response($xml, 200, [
            'Content-Type'  => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=900',
        ]);
    }

    public function robots(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl($request);
        $extraDisallows = [];

        if ($this->runtime !== null) {
            $filtered = $this->runtime->applyFilter('seo.robots.disallow', $extraDisallows, $baseUrl);
            if (is_array($filtered)) {
                $extraDisallows = $filtered;
            }
        }

        $txt = $this->robotsGenerator->generate($baseUrl, $extraDisallows);

        return new Response($txt, 200, [
            'Content-Type'  => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function googleShoppingFeed(Request $request): ResponseInterface
    {
        $baseUrl = $this->resolveBaseUrl($request);
        $items = [];

        if ($this->runtime !== null) {
            $collected = $this->runtime->applyFilter('seo.merchant_feed.collect', $items, $baseUrl);
            if (is_array($collected)) {
                $items = $collected;
            }
        }

        $xml = $this->merchantFeedGenerator->generateGoogleShoppingXml($items, [
            'title'       => 'Catálogo Oficial — Google Shopping',
            'link'        => $baseUrl,
            'description' => 'Feed automatizado de produtos ativos para Google Merchant Center.',
        ]);

        return new Response($xml, 200, [
            'Content-Type'  => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=900',
        ]);
    }

    public function resolveBaseUrl(?Request $request = null): string
    {
        if (defined('BASE_URL') && is_string(BASE_URL)) {
            $base = rtrim(trim(BASE_URL), '/');
            if ($base !== '' && preg_match('#^https?://#i', $base)) {
                return $base;
            }
        }

        $host = '';
        if ($request !== null) {
            $host = trim((string)$request->header('Host'));
        }
        if ($host === '' && !empty($_SERVER['HTTP_HOST'])) {
            $host = trim((string)$_SERVER['HTTP_HOST']);
        }

        if ($host !== '' && preg_match('/^[a-z0-9.\-:\[\]]+$/i', $host)) {
            $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? null) == 443)
                || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
            $scheme = $https ? 'https' : 'http';
            $basePath = defined('BASE_URL') && is_string(BASE_URL) && str_starts_with(BASE_URL, '/')
                ? rtrim(BASE_URL, '/')
                : '';
            return $scheme . '://' . $host . $basePath;
        }

        return 'http://localhost';
    }
}
