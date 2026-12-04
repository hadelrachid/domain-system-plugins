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
        ?callable $errorLogger = null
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

        // Prioriza Ofertas Relâmpago (24h) selecionadas manualmente pelo lojista
        // Totalmente desacoplado do Ciclo Autônomo de Mineração.
        $now = time();
        $flashProducts = [];
        $maxFlashRemaining = 0;

        foreach ($allPublished as $product) {
            if (method_exists($product, 'isFlashDealActive') && $product->isFlashDealActive($now)) {
                $flashProducts[] = $product;
                $rem = $product->getFlashDealRemainingSeconds($now);
                if ($rem > $maxFlashRemaining) {
                    $maxFlashRemaining = $rem;
                }
            }
        }

        $hasFlashDeals = $flashProducts !== [];
        if ($hasFlashDeals) {
            usort($flashProducts, static function ($a, $b) use ($now): int {
                return $a->getFlashDealRemainingSeconds($now) <=> $b->getFlashDealRemainingSeconds($now);
            });
            $selectedProducts = array_slice($flashProducts, 0, $safeLimit);
            $cycle = [
                'seconds_remaining'   => $maxFlashRemaining,
                'formatted_remaining' => \DomainSystem\Plugins\domain_drop\Services\FlashDealService::formatSeconds($maxFlashRemaining),
                'is_due'              => false,
                'last_cycle_date'     => '',
                'source'              => 'flash_deals',
            ];
        } else {
            // Fallback gracioso: exibe os produtos publicados recentes sem cronômetro
            $selectedProducts = array_slice($allPublished, 0, $safeLimit);
            $cycle = $defaultCycle;
        }

        $cards = [];
        foreach ($selectedProducts as $product) {
            $cards[] = $this->presenter->present($product, $baseUrl);
        }

        return [
            'cards'              => $cards,
            'cycle'              => $cycle,
            'flash_deals_active' => $hasFlashDeals,
            'state'              => $cards === [] ? 'empty' : 'ok',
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
