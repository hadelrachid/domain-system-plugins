<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use Throwable;

/**
 * Gerenciador de Validade de Vitrine por Produto (Horas ou Dias) com Auto-Ocultação
 * para Quarentena/Revisão e Revalidação em 1 clique via API Oficial AliExpress (SRP / SOLID).
 */
final class ProductVisibilityExpiryService
{
    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalogRepo,
        private readonly ?AliExpressApiClientInterface $apiClient = null
    ) {
    }

    /**
     * Define ou remove a validade de exibição na vitrine para um produto específico.
     *
     * @return array{success: bool, message: string, expires_at: ?string, label: ?string, ttl_value: int, ttl_unit: string}
     */
    public function setProductTtl(int $productId, int $value, string $unit, ?int $nowTs = null): array
    {
        $product = $this->catalogRepo->findById($productId);
        if ($product === null) {
            return [
                'success'    => false,
                'message'    => 'Produto não encontrado.',
                'expires_at' => null,
                'label'      => null,
                'ttl_value'  => 0,
                'ttl_unit'   => 'none',
            ];
        }

        $unit = strtolower(trim($unit));
        if (!in_array($unit, ['hours', 'days', 'none'], true)) {
            $unit = 'none';
        }
        $safeValue = ($unit === 'none') ? 0 : max(0, min(365, $value));
        if ($safeValue <= 0) {
            $unit = 'none';
        }

        $now = $nowTs ?? time();
        $expiresAt = null;
        if ($unit === 'hours' && $safeValue > 0) {
            $expiresAt = date('Y-m-d H:i:s', $now + ($safeValue * 3600));
        } elseif ($unit === 'days' && $safeValue > 0) {
            $expiresAt = date('Y-m-d H:i:s', $now + ($safeValue * 86400));
        }

        $attrs = $product->attributes;
        $attrs['visibility_ttl_value'] = $safeValue;
        $attrs['visibility_ttl_unit'] = $unit;
        $attrs['visibility_expires_at'] = $expiresAt;
        if ($expiresAt !== null || $unit === 'none') {
            unset($attrs['visibility_expired_reason']);
        }

        $updated = $this->rebuildDto($product, $attrs, $product->status);
        $this->catalogRepo->save($updated);

        $label = $this->formatRemainingLabel($updated, $now);
        $msg = $expiresAt !== null
            ? sprintf('Validade definida para %d %s (expira em %s).', $safeValue, $unit === 'hours' ? 'hora(s)' : 'dia(s)', date('d/m/Y H:i', strtotime($expiresAt)))
            : 'Validade removida (produto sem prazo de expiração na vitrine).';

        return [
            'success'    => true,
            'message'    => $msg,
            'expires_at' => $expiresAt,
            'label'      => $label,
            'ttl_value'  => $safeValue,
            'ttl_unit'   => $unit,
        ];
    }

    /**
     * Varre produtos publicados cuja validade venceu e os move automaticamente para `draft` (Quarentena / Revisão).
     *
     * @return int Quantidade de produtos ocultados automaticamente.
     */
    public function sweepExpiredProducts(?int $nowTs = null, int $limit = 200): int
    {
        $now = $nowTs ?? time();
        $published = $this->catalogRepo->list(['status' => 'published'], $limit, 0);
        $expiredCount = 0;

        foreach ($published as $product) {
            if (!($product instanceof DropshipProductDto) || $product->id === null) {
                continue;
            }
            if (!$product->isVisibilityExpired($now)) {
                continue;
            }

            $attrs = $product->attributes;
            $attrs['visibility_expired_reason'] = 'Validade na vitrine expirada em ' . date('d/m/Y H:i', $now) . ' — revalidar preço e frete antes de republicar.';
            $updated = $this->rebuildDto($product, $attrs, 'draft');
            $this->catalogRepo->save($updated);
            $expiredCount++;
        }

        return $expiredCount;
    }

    /**
     * Revalida disponibilidade na API oficial do AliExpress, renova a validade pelo TTL configurado e republica na vitrine.
     *
     * @return array{success: bool, message: string, expires_at: ?string, status: string}
     */
    public function revalidateAndRepublish(int $productId, ?int $nowTs = null): array
    {
        $product = $this->catalogRepo->findById($productId);
        if ($product === null) {
            return [
                'success'    => false,
                'message'    => 'Produto não encontrado.',
                'expires_at' => null,
                'status'     => 'missing',
            ];
        }

        // 1. Se API oficial estiver disponível e produto for AliExpress real (não OWN_*/SANDBOX_*), valida se o anúncio continua ativo
        $aeId = (new ProductFulfillmentPolicy())->allowsAliExpressPriceSync($product)
            ? (preg_replace('/\D/', '', $product->aliexpressId) ?: '')
            : '';
        if ($this->apiClient !== null && $aeId !== '') {
            try {
                $resp = $this->apiClient->getProductDetails($aeId);
                $result = $resp['aliexpress_ds_product_get_response']['result'] ?? ($resp['result'] ?? $resp);
                if (is_array($result) && !empty($result)) {
                    $baseInfo = is_array($result['ae_item_base_info_dto'] ?? null) ? $result['ae_item_base_info_dto'] : [];
                    $statusType = strtolower(trim((string)($baseInfo['product_status_type'] ?? ($result['product_status_type'] ?? 'onSelling'))));
                    if ($statusType !== '' && $statusType !== 'onselling' && $statusType !== 'active') {
                        return [
                            'success'    => false,
                            'message'    => "Anúncio indisponível no AliExpress (status: {$statusType}). Produto mantido em revisão.",
                            'expires_at' => $product->getVisibilityExpiresAt(),
                            'status'     => $product->status,
                        ];
                    }
                }
            } catch (Throwable $e) {
                error_log("[DomainDrop][ExpiryRevalidate] Erro ao consultar API AliExpress para #{$productId}: " . $e->getMessage());
            }
        }

        // 2. Renova validade usando o mesmo TTL configurado no produto
        $now = $nowTs ?? time();
        $ttlValue = $product->getVisibilityTtlValue();
        $ttlUnit = $product->getVisibilityTtlUnit();
        $newExpiresAt = null;
        if ($ttlUnit === 'hours' && $ttlValue > 0) {
            $newExpiresAt = date('Y-m-d H:i:s', $now + ($ttlValue * 3600));
        } elseif ($ttlUnit === 'days' && $ttlValue > 0) {
            $newExpiresAt = date('Y-m-d H:i:s', $now + ($ttlValue * 86400));
        }

        $attrs = $product->attributes;
        $attrs['visibility_expires_at'] = $newExpiresAt;
        unset($attrs['visibility_expired_reason']);

        $republished = $this->rebuildDto($product, $attrs, 'published');
        $this->catalogRepo->save($republished);

        $msg = $newExpiresAt !== null
            ? 'Produto revalidado e republicado na vitrine! Nova validade até ' . date('d/m/Y H:i', strtotime($newExpiresAt)) . '.'
            : 'Produto revalidado e republicado na vitrine (sem prazo de expiração).';

        return [
            'success'    => true,
            'message'    => $msg,
            'expires_at' => $newExpiresAt,
            'status'     => 'published',
        ];
    }

    /**
     * Formata rótulo humano do tempo restante de validade para exibição no card do Admin.
     */
    public function formatRemainingLabel(DropshipProductDto $product, ?int $nowTs = null): ?string
    {
        $expiresAt = $product->getVisibilityExpiresAt();
        if ($expiresAt === null) {
            return null;
        }

        $expTs = strtotime($expiresAt);
        if ($expTs === false) {
            return null;
        }

        $diff = $expTs - ($nowTs ?? time());
        if ($diff <= 0) {
            return '⌛ Expirado (revalidar)';
        }

        $days = intdiv($diff, 86400);
        $hours = intdiv($diff % 86400, 3600);
        $mins = intdiv($diff % 3600, 60);

        if ($days > 0) {
            return sprintf('⏳ Expira em %dd %dh', $days, $hours);
        }
        if ($hours > 0) {
            return sprintf('⏳ Expira em %dh %dm', $hours, $mins);
        }
        return sprintf('⏳ Expira em %dm', max(1, $mins));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function rebuildDto(DropshipProductDto $p, array $attributes, string $status): DropshipProductDto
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
            status: $status,
            id: $p->id,
            updatedAt: date('Y-m-d H:i:s'),
            createdAt: $p->createdAt
        );
    }
}
