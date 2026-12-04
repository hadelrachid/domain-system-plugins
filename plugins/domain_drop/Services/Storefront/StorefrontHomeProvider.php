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
        ];

        try {
            $products = $this->catalog->list(['status' => 'published', 'sort' => 'updated_desc'], max(1, $limit));
        } catch (Throwable $e) {
            $this->logError('catalog_load_failed', $e);
            return [
                'cards' => [],
                'cycle' => $defaultCycle,
                'state' => 'error',
            ];
        }

        try {
            $cycle = array_merge($defaultCycle, $this->mining->getDailyCycleInfo());
        } catch (Throwable $e) {
            $this->logError('mining_cycle_failed', $e);
            $cycle = $defaultCycle;
        }

        $cards = [];
        foreach ($products as $product) {
            $cards[] = $this->presenter->present($product, $baseUrl);
        }

        return [
            'cards' => $cards,
            'cycle' => $cycle,
            'state' => $cards === [] ? 'empty' : 'ok',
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
