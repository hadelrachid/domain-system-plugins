<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_blog\Services;

use DomainSystem\Plugins\domain_blog\Contracts\ProductContextProviderInterface;
use PDO;
use Throwable;

/**
 * Extrai metadados reais de um produto a partir de uma URL da loja (/produto/{slug}).
 *
 * Prioridade 1 (instantânea, sem HTTP): consulta local na tabela `dropship_products` quando presente.
 * Prioridade 2 (fallback seguro): extrai OpenGraph / JSON-LD Product da URL (bloqueando IPs privados/SSRF).
 */
final class ProductPageContextExtractor implements ProductContextProviderInterface
{
    /** @var ?callable(string): ?string */
    private $httpFetcher;

    /**
     * @param ?callable(string): ?string $httpFetcher Opcional para injeção em testes
     */
    public function __construct(
        private readonly ?PDO $pdo = null,
        ?callable $httpFetcher = null
    ) {
        $this->httpFetcher = $httpFetcher;
    }

    /**
     * @return ?array{
     *   title: string,
     *   slug: string,
     *   product_url: string,
     *   price_brl: float,
     *   was_price_brl: float,
     *   category: string,
     *   description: string,
     *   main_image: string,
     *   images: list<string>,
     *   variants: list<array<string, mixed>>,
     *   delivery_estimate: string,
     *   rating: float,
     *   orders_count: int,
     *   badge: string,
     *   source: 'local_db'|'http_meta'
     * }
     */
    public function extract(string $rawUrl): ?array
    {
        $cleanUrl = BlogUrlSanitizer::sanitizeHttpOrLocalPath(trim($rawUrl));
        if ($cleanUrl === '') {
            return null;
        }

        $slug = $this->extractProductSlug($cleanUrl);
        if ($slug !== '' && $this->pdo !== null) {
            $local = $this->fetchFromLocalCatalog($slug, $cleanUrl);
            if ($local !== null) {
                return $local;
            }
        }

        if (preg_match('#^https?://#i', $cleanUrl)) {
            return $this->fetchFromPublicHtml($cleanUrl, $slug);
        }

        return null;
    }

    public function extractProductSlug(string $url): string
    {
        $path = (string)(parse_url($url, PHP_URL_PATH) ?? '');
        if (preg_match('#/produto/([^/?\#]+)#i', $path, $m)) {
            return trim(urldecode($m[1]));
        }
        return '';
    }

    /**
     * @return ?array<string, mixed>
     */
    private function fetchFromLocalCatalog(string $slug, string $productUrl): ?array
    {
        try {
            $stmt = $this->pdo?->prepare('SELECT * FROM dropship_products WHERE slug = :slug LIMIT 1');
            if ($stmt === null) {
                return null;
            }
            $stmt->execute([':slug' => $slug]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || empty($row['title'])) {
                return null;
            }

            $attrs = [];
            if (!empty($row['attributes_json']) && is_string($row['attributes_json'])) {
                $decoded = json_decode($row['attributes_json'], true);
                if (is_array($decoded)) {
                    $attrs = $decoded;
                }
            } elseif (!empty($row['attributes']) && is_string($row['attributes'])) {
                $decoded = json_decode($row['attributes'], true);
                if (is_array($decoded)) {
                    $attrs = $decoded;
                }
            }

            $images = [];
            $mainImg = BlogUrlSanitizer::sanitizeHttpOrLocalPath((string)($row['main_image_url'] ?? ''));
            if ($mainImg !== '') {
                $images[] = $mainImg;
            }
            $rawImages = $row['images_json'] ?? ($row['images'] ?? '');
            if (is_string($rawImages) && $rawImages !== '') {
                $imgList = json_decode($rawImages, true);
                if (is_array($imgList)) {
                    foreach ($imgList as $imgUrl) {
                        if (!is_string($imgUrl)) {
                            continue;
                        }
                        $safeImg = BlogUrlSanitizer::sanitizeHttpOrLocalPath($imgUrl);
                        if ($safeImg !== '' && !in_array($safeImg, $images, true)) {
                            $images[] = $safeImg;
                        }
                    }
                }
            }

            $salePrice = round((float)($row['sale_price_brl'] ?? 0.0), 2);
            $wasPrice = round((float)($attrs['preco_original_brl'] ?? ($attrs['original_price_brl'] ?? 0.0)), 2);
            $variants = is_array($attrs['variants'] ?? null) ? array_values($attrs['variants']) : [];
            $delivery = trim((string)($attrs['delivery_estimate'] ?? ''));
            $isNational = !empty($attrs['origem_brasil']) || strtoupper((string)($attrs['ship_from'] ?? '')) === 'BR';
            $badge = $isNational ? 'Envio Brasil • Compra Protegida' : 'Envio Rastreado • Compra Protegida';

            $rawDesc = (string)($row['description'] ?? '');
            // Preserva separação entre tags HTML antes de strip_tags para não colar palavras
            $spacedDesc = (string)preg_replace('#<\s*(?:br\s*/?|/(?:p|div|li|h[1-6]|tr))\s*>#i', '. ', $rawDesc);
            $cleanDesc = trim((string)preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($spacedDesc), ENT_QUOTES, 'UTF-8')));
            $cleanDesc = trim((string)preg_replace('/(?:\.\s*){2,}/', '. ', $cleanDesc));

            return [
                'title'             => trim((string)$row['title']),
                'slug'              => (string)($row['slug'] ?? $slug),
                'product_url'       => $productUrl,
                'price_brl'         => $salePrice,
                'was_price_brl'     => $wasPrice > $salePrice ? $wasPrice : 0.0,
                'category'          => trim((string)($row['category'] ?? 'Geral')),
                'description'       => mb_substr($cleanDesc, 0, 2200),
                'main_image'        => $mainImg !== '' ? $mainImg : ($images[0] ?? ''),
                'images'            => array_slice($images, 0, 12),
                'variants'          => array_slice($variants, 0, 16),
                'delivery_estimate' => $delivery,
                'rating'            => round((float)($row['rating'] ?? 4.8), 1),
                'orders_count'      => (int)($row['orders_count'] ?? 0),
                'badge'             => $badge,
                'source'            => 'local_db',
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return ?array<string, mixed>
     */
    private function fetchFromPublicHtml(string $url, string $slug): ?array
    {
        $resolvedTarget = $this->resolveSafePublicHttpTarget($url);
        if ($resolvedTarget === null) {
            return null;
        }

        $html = null;
        if ($this->httpFetcher !== null) {
            $html = ($this->httpFetcher)($url);
        } elseif (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch !== false) {
                $curlOpts = [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_TIMEOUT        => 8,
                    CURLOPT_CONNECTTIMEOUT => 4,
                    CURLOPT_USERAGENT      => 'DomainBlog-ArticleAssistant/2.1',
                    CURLOPT_MAXREDIRS      => 0,
                    CURLOPT_MAXFILESIZE    => 2097152,
                ];
                if (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
                    $curlOpts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
                }
                if ($resolvedTarget['ip'] !== '' && $resolvedTarget['host'] !== '') {
                    $ipEntry = str_contains($resolvedTarget['ip'], ':')
                        ? '[' . $resolvedTarget['ip'] . ']'
                        : $resolvedTarget['ip'];
                    $curlOpts[CURLOPT_RESOLVE] = [
                        $resolvedTarget['host'] . ':' . $resolvedTarget['port'] . ':' . $ipEntry,
                    ];
                }
                curl_setopt_array($ch, $curlOpts);
                $res = curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if (is_string($res) && $code >= 200 && $code < 300) {
                    $html = $res;
                }
            }
        }

        if (!is_string($html) || trim($html) === '') {
            return null;
        }

        $title = $this->matchMeta($html, 'og:title');
        if ($title === '' && preg_match('#<h1[^>]*>(.*?)</h1>#is', $html, $m)) {
            $title = trim(strip_tags($m[1]));
        }
        if ($title === '' && preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) {
            $title = trim(strip_tags($m[1]));
        }
        $title = html_entity_decode($title, ENT_QUOTES, 'UTF-8');
        if ($title === '') {
            return null;
        }

        $desc = html_entity_decode($this->matchMeta($html, 'og:description') ?: $this->matchMeta($html, 'description'), ENT_QUOTES, 'UTF-8');
        $images = [];
        $ogImg = BlogUrlSanitizer::sanitizeHttpOrLocalPath($this->matchMeta($html, 'og:image'));
        if ($ogImg !== '') {
            $images[] = $ogImg;
        }

        $price = 0.0;
        if (preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $ldMatches)) {
            foreach ($ldMatches[1] as $rawJson) {
                $ld = json_decode(trim($rawJson), true);
                if (!is_array($ld)) {
                    continue;
                }
                if (($ld['@type'] ?? '') === 'Product') {
                    if (!empty($ld['offers']['price'])) {
                        $price = round((float)$ld['offers']['price'], 2);
                    }
                    if (!empty($ld['image'])) {
                        $ldImgs = is_array($ld['image']) ? $ld['image'] : [$ld['image']];
                        foreach ($ldImgs as $li) {
                            if (is_string($li)) {
                                $safe = BlogUrlSanitizer::sanitizeHttpOrLocalPath($li);
                                if ($safe !== '' && !in_array($safe, $images, true)) {
                                    $images[] = $safe;
                                }
                            }
                        }
                    }
                }
            }
        }

        return [
            'title'             => trim($title),
            'slug'              => $slug,
            'product_url'       => $url,
            'price_brl'         => $price,
            'was_price_brl'     => 0.0,
            'category'          => 'Geral',
            'description'       => mb_substr(trim($desc), 0, 2200),
            'main_image'        => $images[0] ?? '',
            'images'            => array_slice($images, 0, 10),
            'variants'          => [],
            'delivery_estimate' => '',
            'rating'            => 4.8,
            'orders_count'      => 0,
            'badge'             => 'Oferta Oficial • Compra Protegida',
            'source'            => 'http_meta',
        ];
    }

    private function matchMeta(string $html, string $key): string
    {
        $quoted = preg_quote($key, '#');
        if (preg_match('#<meta[^>]+(?:property|name)=["\']' . $quoted . '["\'][^>]+content=["\']([^"\']+)["\']#i', $html, $m)) {
            return trim($m[1]);
        }
        if (preg_match('#<meta[^>]+content=["\']([^"\']+)["\'][^>]+(?:property|name)=["\']' . $quoted . '["\']#i', $html, $m)) {
            return trim($m[1]);
        }
        return '';
    }

    /**
     * Valida URL pública contra SSRF (IPv4, IPv6 literal com colchetes, IPv4-mapped IPv6,
     * DNS A + AAAA em modo fail-closed) e retorna host/porta/IP para fixar via CURLOPT_RESOLVE.
     *
     * @return ?array{host: string, port: int, ip: string}
     */
    private function resolveSafePublicHttpTarget(string $url): ?array
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return null;
        }
        $scheme = strtolower(trim((string)($parts['scheme'] ?? '')));
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }
        $rawHost = strtolower(trim((string)($parts['host'] ?? '')));
        $host = trim($rawHost, '[]');
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return null;
        }
        $port = isset($parts['port']) ? (int)$parts['port'] : ($scheme === 'https' ? 443 : 80);
        if (!in_array($port, [80, 443], true)) {
            return null;
        }

        // IP literal (IPv4 ou IPv6)
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (!$this->isPublicIp($host)) {
                return null;
            }
            return ['host' => $host, 'port' => $port, 'ip' => $host];
        }

        // Domínio: quando há fetcher injetado em testes unitários, evita depender de DNS externo
        if ($this->httpFetcher !== null) {
            return ['host' => $host, 'port' => $port, 'ip' => ''];
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (!is_array($records) || $records === []) {
            return null; // fail-closed
        }

        $firstPublicIp = '';
        foreach ($records as $rec) {
            if (!is_array($rec)) {
                continue;
            }
            $ip = trim((string)($rec['ip'] ?? ($rec['ipv6'] ?? '')));
            if ($ip === '') {
                continue;
            }
            if (!$this->isPublicIp($ip)) {
                return null;
            }
            if ($firstPublicIp === '') {
                $firstPublicIp = $ip;
            }
        }

        return $firstPublicIp !== '' ? ['host' => $host, 'port' => $port, 'ip' => $firstPublicIp] : null;
    }

    private function isPublicIp(string $ip): bool
    {
        $clean = strtolower(trim($ip, '[] '));
        if ($clean === '' || filter_var($clean, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        // Bloqueia IPv4-mapped IPv6 (ex.: ::ffff:127.0.0.1 ou ::ffff:169.254.169.254)
        if (str_starts_with($clean, '::ffff:')) {
            $mappedV4 = substr($clean, 7);
            return filter_var($mappedV4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }
        return filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
