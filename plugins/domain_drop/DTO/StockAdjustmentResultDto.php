<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\DTO;

/**
 * Resultado imutável de um ajuste/baixa de estoque local de produto próprio (OWN_*).
 */
final readonly class StockAdjustmentResultDto
{
    public function __construct(
        public bool $adjusted,
        public int $productId,
        public int $previousStock,
        public int $newStock,
        public bool $autoPaused,
        public string $message
    ) {
    }
}
