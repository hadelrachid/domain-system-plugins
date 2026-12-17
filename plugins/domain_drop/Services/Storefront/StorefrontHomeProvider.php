<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services\Storefront;

use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductMiningServiceInterface;
use DomainSystem\Plugins\domain_drop\Contracts\StorefrontHomeProviderInterface;
use Throwable;

/**
 * Fornecedor desacoplado dos dados da página inicial da loja (T1 + T5).
 *
 * Centraliza a consulta ao catálogo, a formatação factual dos cards via
 * ProductCardPresenter e a distinção explícita entre 'ok', 'empty' e 'error'.
 */
final class StorefrontHomeProvider implements StorefrontHomeProviderInterface
{
    /** @var callable|null */
    private $errorLogger;
    private ?string $cacheDir;
    private int $cacheTtlSeconds;

    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalog,
        private readonly ProductMiningServiceInterface $mining,
        private readonly ProductCardPresenter $presenter,
        ?callable $errorLogger = null,
        private readonly ?StorefrontDepartmentVisibilityService $deptVisibility = null,
        ?string $cacheDir = null,
        int $cacheTtlSeconds = 60,
        private readonly ?\DomainSystem\Plugins\domain_drop\Services\LocalizedProductPresenter $localizedPresenter = null
    ) {
        $this->errorLogger = $errorLogger;
        if ($cacheDir !== null) {
            $this->cacheDir = rtrim($cacheDir, '/\\');
        } elseif (PHP_SAPI !== 'cli' && defined('DOMAIN_SYSTEM_ROOT')) {
            $this->cacheDir = rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') . '/temp/domain_drop_cache';
        } else {
            $this->cacheDir = null;
        }
        $this->cacheTtlSeconds = max(15, $cacheTtlSeconds);
    }

    public static function invalidateCache(?string $cacheDir = null): int
    {
        $dir = $cacheDir !== null
            ? rtrim($cacheDir, '/\\')
            : (defined('DOMAIN_SYSTEM_ROOT') ? rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') . '/temp/domain_drop_cache' : null);

        if ($dir === null || !is_dir($dir)) {
            return 0;
        }

        $removed = 0;
        foreach (glob($dir . '/home_*.json') ?: [] as $file) {
            if (is_file($file) && @unlink($file)) {
                $removed++;
            }
        }
        return $removed;
    }

    public function build(int $limit = 12, string $baseUrl = ''): array
    {
        $defaultCycle = [
            'seconds_remaining'   => 0,
            'formatted_remaining' => '00:00:00',
            'is_due'              => false,
            'last_cycle_date'     => '',
            'source'              => 'catalog_fallback',
        ];

        $safeLimit = max(1, $limit);
        $cacheFile = $this->resolveCacheFile($safeLimit, $baseUrl);
        if ($cacheFile !== null && is_file($cacheFile)) {
            $mtime = (int)@filemtime($cacheFile);
            if ($mtime > 0 && (time() - $mtime) <= $this->cacheTtlSeconds) {
                $decoded = json_decode((string)@file_get_contents($cacheFile), true);
                if (is_array($decoded) && isset($decoded['state'])) {
                    return $decoded;
                }
            }
        }

        try {
            $allPublished = $this->catalog->list(['status' => 'published', 'sort' => 'updated_desc'], max(60, $safeLimit));
        } catch (Throwable $e) {
            $this->logError('catalog_load_failed', $e);
            return [
                'cards'              => [],
                'cycle'              => $defaultCycle,
                'flash_deals_active' => false,
                'state'              => 'error',
            ];
        }

        $visibility = $this->deptVisibility ?? new StorefrontDepartmentVisibilityService();
        if ($visibility->shouldFilterCatalogProducts()) {
            $allPublished = array_values(array_filter(
                $allPublished,
                static fn($product): bool => $visibility->isProductCategoryAllowed((string)($product->category ?? ''))
            ));
        }

        // Separa Ofertas Relâmpago (24h) dos demais produtos publicados (sem cronômetro)
        // Totalmente desacoplado do motor de mineração.
        $now = time();
        $flashProducts = [];
        $regularProducts = [];
        $maxFlashRemaining = 0;

        foreach ($allPublished as $product) {
            if (method_exists($product, 'isFlashDealActive') && $product->isFlashDealActive($now)) {
                $flashProducts[] = $product;
                $rem = $product->getFlashDealRemainingSeconds($now);
                if ($rem > $maxFlashRemaining) {
                    $maxFlashRemaining = $rem;
                }
            } else {
                $regularProducts[] = $product;
            }
        }

        $hasFlashDeals = $flashProducts !== [];
        if ($hasFlashDeals) {
            usort($flashProducts, static function ($a, $b) use ($now): int {
                return $a->getFlashDealRemainingSeconds($now) <=> $b->getFlashDealRemainingSeconds($now);
            });
            $cycle = [
                'seconds_remaining'   => $maxFlashRemaining,
                'formatted_remaining' => \DomainSystem\Plugins\domain_drop\Services\FlashDealService::formatSeconds($maxFlashRemaining),
                'is_due'              => false,
                'last_cycle_date'     => '',
                'source'              => 'flash_deals',
            ];
        } else {
            $cycle = $defaultCycle;
        }

        $flashCards = [];
        foreach (array_slice($flashProducts, 0, $safeLimit) as $product) {
            $p = $this->localizedPresenter !== null ? $this->localizedPresenter->presentDto($product) : $product;
            $flashCards[] = $this->presenter->present($p, $baseUrl);
        }

        $catalogCards = [];
        foreach (array_slice($regularProducts, 0, $safeLimit) as $product) {
            $p = $this->localizedPresenter !== null ? $this->localizedPresenter->presentDto($product) : $product;
            $catalogCards[] = $this->presenter->present($p, $baseUrl);
        }

        $cards = $hasFlashDeals ? $flashCards : $catalogCards;

        $result = [
            'cards'              => $cards,
            'flash_cards'        => $flashCards,
            'catalog_cards'      => $catalogCards,
            'cycle'              => $cycle,
            'flash_deals_active' => $hasFlashDeals,
            'state'              => ($flashCards === [] && $catalogCards === []) ? 'empty' : 'ok',
        ];

        if ($cacheFile !== null) {
            $dir = dirname($cacheFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            @file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
        }

        return $result;
    }

    private function resolveCacheFile(int $safeLimit, string $baseUrl): ?string
    {
        if ($this->cacheDir === null) {
            return null;
        }
        $activeLocale = $this->localizedPresenter !== null ? $this->localizedPresenter->getActiveLocale() : 'pt-BR';
        $mediaMode = $this->localizedPresenter !== null
            ? ($this->localizedPresenter->resolveMediaUrl('https://ae01.alicdn.com/_probe.jpg') !== 'https://ae01.alicdn.com/_probe.jpg' ? 'media_on' : 'media_off')
            : 'media_off';
        return $this->cacheDir . '/home_' . md5($baseUrl . '|' . $safeLimit . '|' . $activeLocale . '|' . $mediaMode) . '.json';
    }

    private function logError(string $event, Throwable $e): void
    {
        if ($this->errorLogger !== null) {
            ($this->errorLogger)($event, $e);
            return;
        }
        error_log(sprintf(
            '[DomainDrop][StorefrontHomeProvider] %s: %s (%s:%d)',
            $event,
            $e->getMessage(),
            basename($e->getFile()),
            $e->getLine()
        ));
    }
}
