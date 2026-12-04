<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;

/**
 * Gerenciador de Ofertas Relâmpago (24h) selecionadas manualmente pelo lojista (SRP).
 *
 * Totalmente desacoplado do Ciclo Autônomo de Mineração:
 * - O lojista marca qualquer produto do catálogo como Oferta Relâmpago por 24 horas.
 * - O produto entra no container dedicado no Admin e na seção Ofertas Relâmpago da Home.
 * - Ao vencer as 24 horas, sai automaticamente das Ofertas Relâmpago mas continua publicado na Loja.
 */
final class FlashDealService
{
    public const DEFAULT_DURATION_HOURS = 24;

    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalogRepo
    ) {
    }

    /**
     * Ativa (por 24h) ou remove um produto da seção Ofertas Relâmpago.
     *
     * @return array<string, mixed>
     */
    public function setFlashDeal(int $productId, bool $active, int $durationHours = self::DEFAULT_DURATION_HOURS, ?int $nowTs = null): array
    {
        $product = $this->catalogRepo->findById($productId);
        if ($product === null) {
            return [
                'success' => false,
                'message' => 'Produto não encontrado.',
            ];
        }

        $now = $nowTs ?? time();
        $safeHours = max(1, min(168, $durationHours));
        $attrs = $product->attributes;

        if ($active) {
            $expiresAt = date('Y-m-d H:i:s', $now + ($safeHours * 3600));
            $attrs['flash_deal_active'] = true;
            $attrs['flash_deal_expires_at'] = $expiresAt;
            $attrs['flash_deal_started_at'] = date('Y-m-d H:i:s', $now);
            $remaining = $safeHours * 3600;
            $message = sprintf(
                'Produto adicionado às Ofertas Relâmpago por %dh (até %s).',
                $safeHours,
                date('d/m/Y H:i', strtotime($expiresAt))
            );
        } else {
            $expiresAt = null;
            $attrs['flash_deal_active'] = false;
            unset($attrs['flash_deal_expires_at'], $attrs['flash_deal_started_at']);
            $remaining = 0;
            $message = 'Produto removido das Ofertas Relâmpago (continua disponível na loja).';
        }

        $updated = $this->rebuildDto($product, $attrs);
        $this->catalogRepo->save($updated);

        return [
            'success'             => true,
            'message'             => $message,
            'flash_deal_active'   => $active,
            'expires_at'          => $expiresAt,
            'remaining_seconds'   => $remaining,
            'formatted_remaining' => self::formatSeconds($remaining),
            'product'             => [
                'id'        => (int)$updated->id,
                'title'     => $updated->title,
                'slug'      => $updated->slug,
                'price_brl' => round($updated->salePriceBrl, 2),
                'image'     => $updated->mainImageUrl,
                'status'    => $updated->status,
            ],
        ];
    }

    /**
     * Lista os produtos atualmente ativos em Oferta Relâmpago (não expirados).
     *
     * @return DropshipProductDto[]
     */
    public function listActiveFlashDeals(int $limit = 24, bool $onlyPublished = true, ?int $nowTs = null): array
    {
        $now = $nowTs ?? time();
        $criteria = $onlyPublished
            ? ['status' => 'published', 'sort' => 'updated_desc']
            : ['sort' => 'updated_desc'];

        $candidates = $this->catalogRepo->list($criteria, max(100, $limit * 4), 0);
        $active = [];

        foreach ($candidates as $product) {
            if (!($product instanceof DropshipProductDto)) {
                continue;
            }
            if ($product->isFlashDealActive($now)) {
                $active[] = $product;
            }
        }

        usort($active, static function (DropshipProductDto $a, DropshipProductDto $b) use ($now): int {
            return $a->getFlashDealRemainingSeconds($now) <=> $b->getFlashDealRemainingSeconds($now);
        });

        return array_slice($active, 0, max(1, $limit));
    }

    /**
     * Retorna o resumo das Ofertas Relâmpago ativas para a Home (ou Admin),
     * com contagem regressiva real sincronizada com a oferta ativa.
     *
     * @return array{products: DropshipProductDto[], seconds_remaining: int, formatted_remaining: string, count: int}
     */
    public function getSummary(int $limit = 12, bool $onlyPublished = true, ?int $nowTs = null): array
    {
        $now = $nowTs ?? time();
        $products = $this->listActiveFlashDeals($limit, $onlyPublished, $now);

        $maxRemaining = 0;
        foreach ($products as $p) {
            $rem = $p->getFlashDealRemainingSeconds($now);
            if ($rem > $maxRemaining) {
                $maxRemaining = $rem;
            }
        }

        return [
            'products'            => $products,
            'seconds_remaining'   => $maxRemaining,
            'formatted_remaining' => self::formatSeconds($maxRemaining),
            'count'               => count($products),
        ];
    }

    public static function formatSeconds(int $seconds): string
    {
        $sec = max(0, $seconds);
        $h = str_pad((string)intdiv($sec, 3600), 2, '0', STR_PAD_LEFT);
        $m = str_pad((string)intdiv($sec % 3600, 60), 2, '0', STR_PAD_LEFT);
        $s = str_pad((string)($sec % 60), 2, '0', STR_PAD_LEFT);
        return "{$h}:{$m}:{$s}";
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function rebuildDto(DropshipProductDto $p, array $attributes): DropshipProductDto
    {
        return new DropshipProductDto(
            aliexpressId: $p->aliexpressId,
            title: $p->title,
            slug: $p->slug,
            costPriceUsd: $p->costPriceUsd,
            salePriceBrl: $p->salePriceBrl,
            mainImageUrl: $p->mainImageUrl,
            images: $p->images,
            category: $p->category,
            description: $p->description,
            rating: $p->rating,
            ordersCount: $p->ordersCount,
            attributes: $attributes,
            status: $p->status,
            id: $p->id,
            updatedAt: date('Y-m-d H:i:s'),
            createdAt: $p->createdAt
        );
    }
}
