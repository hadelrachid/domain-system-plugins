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

    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalog,
        private readonly ProductMiningServiceInterface $mining,
        private readonly ProductCardPresenter $presenter,
        ?callable $errorLogger = null,
        private readonly ?StorefrontDepartmentVisibilityService $deptVisibility = null
    ) {
        $this->errorLogger = $errorLogger;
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
            $flashCards[] = $this->presenter->present($product, $baseUrl);
        }

        $catalogCards = [];
        foreach (array_slice($regularProducts, 0, $safeLimit) as $product) {
            $catalogCards[] = $this->presenter->present($product, $baseUrl);
        }

        $cards = $hasFlashDeals ? $flashCards : $catalogCards;

        return [
            'cards'              => $cards,
            'flash_cards'        => $flashCards,
            'catalog_cards'      => $catalogCards,
            'cycle'              => $cycle,
            'flash_deals_active' => $hasFlashDeals,
            'state'              => ($flashCards === [] && $catalogCards === []) ? 'empty' : 'ok',
        ];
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
