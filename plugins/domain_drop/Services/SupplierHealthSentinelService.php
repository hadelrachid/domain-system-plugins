<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductFulfillmentPolicyInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use Throwable;

/**
 * Sentinela de Saúde de Fornecedor (12h + Pausa Automática + Alerta Vermelho).
 *
 * Consulta a API oficial do AliExpress para produtos publicados de dropshipping:
 * - Ignora produtos próprios (OWN_* / own_inventory).
 * - Nunca pausa por erro transitório de rede/timeout/5xx/rate-limit (zero falso positivo).
 * - Pausa automaticamente (`status = 'paused'`) quando há confirmação factual de
 *   anúncio removido/offline/404 ou estoque zerado em todas as variações.
 * - Marca metadados em `attributes` para destaque vermelho no `/admin/dropship`.
 */
final class SupplierHealthSentinelService
{
    public const HEALTH_OK = 'ok';
    public const HEALTH_OFFLINE = 'offline';
    public const HEALTH_OUT_OF_STOCK = 'out_of_stock';

    private readonly ProductFulfillmentPolicyInterface $policy;

    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalogRepo,
        private readonly AliExpressApiClientInterface $apiClient,
        ?ProductFulfillmentPolicyInterface $policy = null,
        private readonly ?EventDispatcherInterface $events = null
    ) {
        $this->policy = $policy ?? new ProductFulfillmentPolicy();
    }

    /**
     * Exclui em lote produtos pausados pela Sentinela (`offline` ou `out_of_stock`) E rascunhos
     * fantasmas/corrompidos (sem estoque/frete reais da API ou com capa de banco de imagem genérico como Unsplash),
     * preservando automaticamente estoque próprio (`OWN_*`), pausados manualmente, rascunhos saudáveis e itens com pedidos registrados.
     *
     * @return array{deleted: int, deleted_ghost_drafts: int, preserved_orders: int, preserved_own: int, preserved_manual: int}
     */
    public function purgeOfflinePaused(
        ?\DomainSystem\Plugins\domain_drop\Contracts\DropshipOrderRepositoryInterface $orderRepo = null,
        int $maxScan = 2000
    ): array {
        $protectedAeIds = [];
        if ($orderRepo !== null) {
            try {
                foreach ($orderRepo->list([], 2000, 0) as $ord) {
                    $aeId = trim((string)($ord['aliexpress_product_id'] ?? ''));
                    if ($aeId !== '') {
                        $protectedAeIds[$aeId] = true;
                    }
                }
            } catch (Throwable $e) {
                error_log('[SupplierHealthSentinel] Falha ao consultar pedidos para guarda de exclusão: ' . $e->getMessage());
            }
        }

        $deleted = 0;
        $deletedGhostDrafts = 0;
        $preservedOrders = 0;
        $preservedOwn = 0;
        $preservedManual = 0;

        $toDeleteMap = [];
        $ghostDraftIds = [];
        $offset = 0;
        $chunkSize = 100;

        // Pass 1: Pausados pela Sentinela (offline / out_of_stock)
        while ($offset < $maxScan) {
            $chunk = $this->catalogRepo->list(['status' => 'paused'], $chunkSize, $offset);
            if ($chunk === []) {
                break;
            }
            foreach ($chunk as $product) {
                if ($this->policy->isOwnInventory($product)) {
                    $preservedOwn++;
                    continue;
                }
                $health = strtolower(trim((string)($product->attributes['supplier_health'] ?? ($product->attributes['supplier_health_status'] ?? ''))));
                if (!in_array($health, [self::HEALTH_OFFLINE, self::HEALTH_OUT_OF_STOCK], true)) {
                    $preservedManual++;
                    continue;
                }
                $aeId = trim((string)$product->aliexpressId);
                if ($aeId !== '' && isset($protectedAeIds[$aeId])) {
                    $preservedOrders++;
                    continue;
                }
                if ($product->id !== null && $product->id > 0) {
                    $toDeleteMap[(int)$product->id] = $aeId;
                }
            }
            if (count($chunk) < $chunkSize) {
                break;
            }
            $offset += $chunkSize;
        }

        // Pass 2: Higiene inteligente na Fila de Supervisão (rascunhos fantasmas sem dados vivos da API ou com capa Unsplash)
        $draftOffset = 0;
        while ($draftOffset < $maxScan) {
            $draftChunk = $this->catalogRepo->list(['status' => 'draft'], $chunkSize, $draftOffset);
            if ($draftChunk === []) {
                break;
            }
            foreach ($draftChunk as $product) {
                if ($product->status !== 'draft') {
                    continue;
                }
                if ($this->policy->isOwnInventory($product)) {
                    $preservedOwn++;
                    continue;
                }
                if (!self::isGhostOrPlaceholderDraft($product)) {
                    continue;
                }
                $aeId = trim((string)$product->aliexpressId);
                if ($aeId !== '' && isset($protectedAeIds[$aeId])) {
                    $preservedOrders++;
                    continue;
                }
                if ($product->id !== null && $product->id > 0 && !isset($toDeleteMap[(int)$product->id])) {
                    $toDeleteMap[(int)$product->id] = $aeId;
                    $ghostDraftIds[(int)$product->id] = true;
                }
            }
            if (count($draftChunk) < $chunkSize) {
                break;
            }
            $draftOffset += $chunkSize;
        }

        $deletedAeIds = [];
        foreach ($toDeleteMap as $prodId => $aeId) {
            if ($this->catalogRepo->delete($prodId)) {
                $deleted++;
                if (isset($ghostDraftIds[$prodId])) {
                    $deletedGhostDrafts++;
                }
                if ($aeId !== '') {
                    $deletedAeIds[] = $aeId;
                }
            }
        }
        if ($deletedAeIds !== []) {
            (new DeletedProductBlocklist())->blockMany($deletedAeIds);
        }

        return [
            'deleted'              => $deleted,
            'deleted_ghost_drafts' => $deletedGhostDrafts,
            'preserved_orders'     => $preservedOrders,
            'preserved_own'        => $preservedOwn,
            'preserved_manual'     => $preservedManual,
        ];
    }

    /**
     * Identifica rascunhos fantasmas/legados na Fila de Supervisão:
     * 1) Capa principal de banco de imagem genérico/placeholder (Unsplash, via.placeholder, etc.);
     * 2) Marcado offline/esgotado pela Sentinela;
     * 3) Sem estoque real, sem estimativa de frete, sem matriz de SKUs e com <= 1 foto (padrão típico de fallback offline).
     */
    public static function isGhostOrPlaceholderDraft(DropshipProductDto $product): bool
    {
        $attrs = is_array($product->attributes) ? $product->attributes : [];
        $health = strtolower(trim((string)($attrs['supplier_health'] ?? ($attrs['supplier_health_status'] ?? ''))));
        if (in_array($health, [self::HEALTH_OFFLINE, self::HEALTH_OUT_OF_STOCK], true)) {
            return true;
        }

        $mainImage = trim((string)$product->mainImageUrl);
        $host = strtolower((string)(parse_url($mainImage, PHP_URL_HOST) ?? ''));
        foreach (['images.unsplash.com', 'unsplash.com', 'via.placeholder.com', 'placehold.co', 'picsum.photos'] as $blockedHost) {
            if ($host === $blockedHost || ($host !== '' && str_ends_with($host, '.' . $blockedHost))) {
                return true;
            }
        }

        $hasStock = isset($attrs['stock_quantity']) && is_numeric($attrs['stock_quantity']) && (int)$attrs['stock_quantity'] > 0;
        $hasFreight = trim((string)($attrs['delivery_estimate'] ?? ($attrs['shipping_estimate'] ?? ''))) !== '';
        $hasSkus = !empty($attrs['skus']) || !empty($attrs['ae_item_sku_info_dtos']) || !empty($attrs['sku_variants']);
        $imagesCount = is_array($product->images) ? count($product->images) : 0;

        if (!$hasStock && !$hasFreight && !$hasSkus && $imagesCount <= 1) {
            return true;
        }

        return false;
    }

    /**
     * Varre um lote de produtos publicados cuja última verificação passou do intervalo (padrão 12h).
     * Pagina a leitura em chunks para nunca deixar produtos além do 300º sem verificação.
     *
     * @return array{checked: int, ok: int, offline: int, out_of_stock: int, transient_errors: int, skipped: int}
     */
    public function sweepPublishedBatch(int $batchSize = 20, int $staleAfterSeconds = 43200): array
    {
        $batchSize = max(1, min(100, $batchSize));
        $now = time();

        $candidates = [];
        $chunkSize = 100;
        $offset = 0;
        $maxScan = 2000;

        while ($offset < $maxScan) {
            $chunk = $this->catalogRepo->list(['status' => 'published'], $chunkSize, $offset);
            if ($chunk === []) {
                break;
            }
            foreach ($chunk as $product) {
                if ($this->policy->isOwnInventory($product)) {
                    continue;
                }
                $lastCheckedRaw = trim((string)($product->attributes['supplier_health_checked_at'] ?? ''));
                $lastCheckedTs = $lastCheckedRaw !== '' ? (strtotime($lastCheckedRaw) ?: 0) : 0;

                if ($staleAfterSeconds > 0 && $lastCheckedTs > 0 && ($now - $lastCheckedTs) < $staleAfterSeconds) {
                    continue;
                }

                $candidates[] = ['ts' => $lastCheckedTs, 'product' => $product];
            }
            if (count($chunk) < $chunkSize) {
                break;
            }
            $offset += $chunkSize;
        }

        // Prioriza os nunca verificados ou verificados há mais tempo
        usort($candidates, static fn (array $a, array $b): int => $a['ts'] <=> $b['ts']);

        $batchSlice = array_slice($candidates, 0, $batchSize);
        $summary = [
            'checked'          => 0,
            'ok'               => 0,
            'offline'          => 0,
            'out_of_stock'     => 0,
            'transient_errors' => 0,
            'skipped'          => 0,
            'candidates_total' => count($candidates),
            'remaining'        => max(0, count($candidates) - count($batchSlice)),
        ];

        foreach ($batchSlice as $entry) {
            /** @var DropshipProductDto $product */
            $product = $entry['product'];
            $res = $this->checkProduct($product, false);
            $action = (string)($res['action'] ?? 'skipped');

            if ($action === 'ok') {
                $summary['checked']++;
                $summary['ok']++;
            } elseif ($action === 'paused_offline') {
                $summary['checked']++;
                $summary['offline']++;
            } elseif ($action === 'paused_out_of_stock') {
                $summary['checked']++;
                $summary['out_of_stock']++;
            } elseif ($action === 'transient_error') {
                $summary['checked']++;
                $summary['transient_errors']++;
            } else {
                $summary['skipped']++;
            }
        }

        return $summary;
    }

    /**
     * Verifica um único produto na API oficial do AliExpress e atualiza status/saúde factual.
     *
     * @return array{action: string, health: string, status: string, reason: string, total_stock: ?int}
     */
    public function checkProduct(DropshipProductDto $product, bool $allowAutoReactivate = false): array
    {
        if ($this->policy->isOwnInventory($product)) {
            return [
                'action'      => 'skipped_own',
                'health'      => self::HEALTH_OK,
                'status'      => $product->status,
                'reason'      => 'Produto de estoque próprio (ignorado pela sentinela externa).',
                'total_stock' => null,
            ];
        }

        $aeId = preg_replace('/\D+/', '', (string)$product->aliexpressId) ?? '';
        if ($aeId === '') {
            return [
                'action'      => 'skipped_no_ae_id',
                'health'      => self::HEALTH_OK,
                'status'      => $product->status,
                'reason'      => 'Produto sem ID numérico do AliExpress.',
                'total_stock' => null,
            ];
        }

        $checkedAt = gmdate('c');
        $rawResponse = null;
        $lastError = '';

        try {
            $rawResponse = $this->apiClient->getProductDetails($aeId);
            $lastError = trim((string)$this->apiClient->getLastError());
        } catch (Throwable $e) {
            $lastError = trim($e->getMessage());
            if ($this->isFactualOfflineError($lastError)) {
                $this->pauseProductWithHealth($product, self::HEALTH_OFFLINE, $lastError, $checkedAt);
                return [
                    'action'      => 'paused_offline',
                    'health'      => self::HEALTH_OFFLINE,
                    'status'      => 'paused',
                    'reason'      => $lastError,
                    'total_stock' => 0,
                ];
            }
            $this->recordTransientFailure($product, $lastError !== '' ? $lastError : 'Exceção de rede/API', $checkedAt);
            return [
                'action'      => 'transient_error',
                'health'      => (string)($product->attributes['supplier_health'] ?? self::HEALTH_OK),
                'status'      => $product->status,
                'reason'      => 'Erro transitório de comunicação (produto mantido no ar): ' . ($lastError !== '' ? $lastError : 'timeout'),
                'total_stock' => null,
            ];
        }

        // Resposta vazia: distingue erro factual de produto removido/404 vs falha transitória de rede/token/cota
        if (!is_array($rawResponse) || $rawResponse === []) {
            if ($this->isFactualOfflineError($lastError)) {
                $reason = $lastError !== '' ? $lastError : 'Anúncio removido ou página não encontrada no fornecedor.';
                $this->pauseProductWithHealth($product, self::HEALTH_OFFLINE, $reason, $checkedAt);
                return [
                    'action'      => 'paused_offline',
                    'health'      => self::HEALTH_OFFLINE,
                    'status'      => 'paused',
                    'reason'      => $reason,
                    'total_stock' => 0,
                ];
            }

            $this->recordTransientFailure($product, $lastError !== '' ? $lastError : 'Resposta vazia/timeout da API', $checkedAt);
            return [
                'action'      => 'transient_error',
                'health'      => (string)($product->attributes['supplier_health'] ?? self::HEALTH_OK),
                'status'      => $product->status,
                'reason'      => 'Falha temporária na API AliExpress (produto não pausado): ' . ($lastError !== '' ? $lastError : 'sem resposta'),
                'total_stock' => null,
            ];
        }

        // Erro explícito estruturado na resposta da API (incluindo rsp_code/rsp_msg do envelope IOP)
        $iopEnvelope = is_array($rawResponse['aliexpress_ds_product_get_response'] ?? null)
            ? $rawResponse['aliexpress_ds_product_get_response']
            : [];
        $iopRspCode = trim((string)($iopEnvelope['rsp_code'] ?? ''));
        $iopRspMsg = trim((string)($iopEnvelope['rsp_msg'] ?? ''));

        $errCode = trim((string)($rawResponse['error_response']['code'] ?? ($rawResponse['error_code'] ?? ($iopRspCode !== '' && $iopRspCode !== '200' ? $iopRspCode : ''))));
        $errMsg = trim((string)($rawResponse['error_response']['msg'] ?? ($rawResponse['error_msg'] ?? ($iopRspCode !== '' && $iopRspCode !== '200' ? $iopRspMsg : ''))));
        $combinedErr = trim($errCode . ' ' . $errMsg);
        if ($combinedErr !== '') {
            if ($this->isFactualOfflineError($combinedErr)) {
                $this->pauseProductWithHealth($product, self::HEALTH_OFFLINE, $combinedErr, $checkedAt);
                return [
                    'action'      => 'paused_offline',
                    'health'      => self::HEALTH_OFFLINE,
                    'status'      => 'paused',
                    'reason'      => $combinedErr,
                    'total_stock' => 0,
                ];
            }

            $this->recordTransientFailure($product, $combinedErr, $checkedAt);
            return [
                'action'      => 'transient_error',
                'health'      => (string)($product->attributes['supplier_health'] ?? self::HEALTH_OK),
                'status'      => $product->status,
                'reason'      => 'Erro transitório da API (produto mantido no ar): ' . $combinedErr,
                'total_stock' => null,
            ];
        }

        // Desembrulha payload padrão IOP (`aliexpress_ds_product_get_response.result`) se presente
        $result = $rawResponse['aliexpress_ds_product_get_response']['result']
            ?? ($rawResponse['result'] ?? $rawResponse);

        // Quando o envelope IOP confirma HTTP/API 200 (Call succeeds) mas `result` vem explicitamente vazio,
        // significa que o anúncio foi ocultado/removido ou bloqueado para o país de destino (BR).
        if (
            $iopRspCode === '200'
            && (!is_array($result) || $result === [])
        ) {
            $reason = 'Anúncio ocultado, removido ou indisponível para o Brasil no fornecedor (API 200 sem dados do item).';
            $this->pauseProductWithHealth($product, self::HEALTH_OFFLINE, $reason, $checkedAt);
            return [
                'action'      => 'paused_offline',
                'health'      => self::HEALTH_OFFLINE,
                'status'      => 'paused',
                'reason'      => $reason,
                'total_stock' => 0,
            ];
        }
        if (
            !is_array($result)
            || isset($result['raw_response'])
            || (
                !isset($result['ae_item_base_info_dto'])
                && !isset($result['ae_item_sku_info_dtos'])
                && !isset($result['product_status_type'])
            )
        ) {
            $this->recordTransientFailure($product, 'Estrutura inesperada ou não-JSON retornada pela API', $checkedAt);
            return [
                'action'      => 'transient_error',
                'health'      => (string)($product->attributes['supplier_health'] ?? self::HEALTH_OK),
                'status'      => $product->status,
                'reason'      => 'Estrutura inesperada retornada pela API (produto não pausado).',
                'total_stock' => null,
            ];
        }

        $baseInfo = is_array($result['ae_item_base_info_dto'] ?? null) ? $result['ae_item_base_info_dto'] : [];
        $statusType = strtolower(trim((string)($baseInfo['product_status_type'] ?? ($result['product_status_type'] ?? 'onSelling'))));

        if ($statusType !== '' && $statusType !== 'onselling' && $statusType !== 'active') {
            $reason = "Anúncio fora do ar no fornecedor (status: {$statusType}).";
            $this->pauseProductWithHealth($product, self::HEALTH_OFFLINE, $reason, $checkedAt);
            return [
                'action'      => 'paused_offline',
                'health'      => self::HEALTH_OFFLINE,
                'status'      => 'paused',
                'reason'      => $reason,
                'total_stock' => 0,
            ];
        }

        // Verifica estoque total nas SKUs apenas quando campos explícitos de estoque estão presentes
        $rawSkus = $result['ae_item_sku_info_dtos']['ae_item_sku_info_d_t_o']
            ?? ($result['ae_item_sku_info_dtos'] ?? []);

        $totalStock = null;
        if (is_array($rawSkus) && $rawSkus !== []) {
            if (isset($rawSkus['sku_id']) || isset($rawSkus['sku_available_stock']) || isset($rawSkus['ipm_sku_stock']) || isset($rawSkus['sku_stock'])) {
                $rawSkus = [$rawSkus];
            }
            $sum = 0;
            $counted = 0;
            foreach ($rawSkus as $skuRow) {
                if (!is_array($skuRow)) {
                    continue;
                }
                if (array_key_exists('sku_available_stock', $skuRow)) {
                    $counted++;
                    $sum += max(0, (int)$skuRow['sku_available_stock']);
                } elseif (array_key_exists('ipm_sku_stock', $skuRow)) {
                    $counted++;
                    $sum += max(0, (int)$skuRow['ipm_sku_stock']);
                } elseif (array_key_exists('sku_stock', $skuRow)) {
                    $counted++;
                    $sum += is_bool($skuRow['sku_stock'])
                        ? ($skuRow['sku_stock'] ? 1 : 0)
                        : max(0, (int)$skuRow['sku_stock']);
                }
            }
            if ($counted > 0) {
                $totalStock = $sum;
            }
        }

        if ($totalStock !== null && $totalStock <= 0) {
            $reason = 'Estoque zerado em todas as variações no fornecedor (0 unidades).';
            $this->pauseProductWithHealth($product, self::HEALTH_OUT_OF_STOCK, $reason, $checkedAt);
            return [
                'action'      => 'paused_out_of_stock',
                'health'      => self::HEALTH_OUT_OF_STOCK,
                'status'      => 'paused',
                'reason'      => $reason,
                'total_stock' => 0,
            ];
        }

        // Produto saudável e disponível: só auto-reativa se foi pausado automaticamente pela sentinela
        $wasAutoPaused = !empty($product->attributes['supplier_auto_paused']);
        $newStatus = ($allowAutoReactivate && $product->status === 'paused' && $wasAutoPaused)
            ? 'published'
            : $product->status;
        $attrs = $product->attributes;
        $attrs['supplier_health'] = self::HEALTH_OK;
        $attrs['supplier_health_reason'] = '';
        $attrs['supplier_health_checked_at'] = $checkedAt;
        $attrs['supplier_health_consecutive_failures'] = 0;
        $attrs['supplier_auto_paused'] = false;
        unset($attrs['supplier_health_last_error']);

        $this->persistProductState($product, $attrs, $newStatus);

        if ($newStatus === 'published' && $product->status !== 'published' && $this->events !== null) {
            try {
                $this->events->dispatch('domain_drop.product.available', [
                    'product_id'    => (int)($product->id ?? 0),
                    'aliexpress_id' => (string)$product->aliexpressId,
                    'slug'          => (string)$product->slug,
                    'source'        => 'sentinel',
                ]);
            } catch (Throwable) {
            }
        }

        return [
            'action'      => 'ok',
            'health'      => self::HEALTH_OK,
            'status'      => $newStatus,
            'reason'      => $totalStock !== null ? "Fornecedor ativo ({$totalStock} un. em estoque)." : 'Fornecedor ativo.',
            'total_stock' => $totalStock,
        ];
    }

    /**
     * Identifica códigos/mensagens factuais de produto removido, offline ou inexistente (nunca timeout/5xx).
     */
    private function isFactualOfflineError(string $errorText): bool
    {
        if ($errorText === '') {
            return false;
        }
        // Nunca classificar timeout, cURL, erro de conexão, 5xx, manutenção, token ou cota como produto offline
        if (preg_match('/timeout|timed out|curl error|connection_error|falha na conex|could not resolve|failed to connect|http 5\d\d|502|503|504|gateway.*offline|service.*offline|maintenance|illegalaccesstoken|invalid_token|token expired|apicalllimit|rate.?limit/i', $errorText) === 1) {
            return false;
        }

        return preg_match(
            '/ITEM_ID_NOT_FOUND|ITEM_NOT_FOUND|PRODUCT_NOT_FOUND|PRODUCT_OFFLINE|ITEM_OFFLINE|PRODUCT_DELETED|ITEM_NOT_EXIST|NOT_EXIST|INVALID_ITEM|INVALID_PRODUCT|PRODUCT_NOT_AVAILABLE|ITEM_NOT_AVAILABLE|NOT_AVAILABLE|CANNOT_BE_SOLD|CANNOT_SHIP|NO_VALID_SKU|PRODUCT_REMOVED|ITEM_REMOVED|DELISTED|UNAVAILABLE|SOLD_OUT|ALL\s+SKU\s+UNSALEABLE|ITEM\s+IS\s+NOT\s+ALLOWED\s+TO\s+THIS\s+COUNTRY|SHIP_TO_COUNTRY_PROHIBITED|DELIVERY_NOT_AVAILABLE_TO_YOUR_ADDRESS|DELIVERY_INFO_EMPTY|PAGE NOT FOUND|PÁGINA NÃO ENCONTRADA|PAGINA NAO ENCONTRADA|\bproduct\b.*\boffline\b|\bitem\b.*\boffline\b|\bproduct\b.*\bnot\s+available\b|\bitem\b.*\bnot\s+available\b|HTTP\s+404|\b404\s+not\s+found\b/i',
            $errorText
        ) === 1;
    }

    private function pauseProductWithHealth(DropshipProductDto $product, string $health, string $reason, string $checkedAt): void
    {
        $attrs = $product->attributes;
        $attrs['supplier_health'] = $health;
        $attrs['supplier_health_reason'] = mb_substr($reason, 0, 240, 'UTF-8');
        $attrs['supplier_health_checked_at'] = $checkedAt;
        $attrs['supplier_auto_paused'] = true;
        $attrs['supplier_health_consecutive_failures'] = 0;

        $this->persistProductState($product, $attrs, 'paused');

        if ($this->events !== null) {
            try {
                $this->events->dispatch('domain_drop.product.unavailable', [
                    'product_id'    => (int)($product->id ?? 0),
                    'aliexpress_id' => (string)$product->aliexpressId,
                    'slug'          => (string)$product->slug,
                    'reason'        => $health,
                    'source'        => 'sentinel',
                ]);
            } catch (Throwable) {
            }
        }
    }

    private function recordTransientFailure(DropshipProductDto $product, string $errorMsg, string $checkedAt): void
    {
        $attrs = $product->attributes;
        $attrs['supplier_health_consecutive_failures'] = (int)($attrs['supplier_health_consecutive_failures'] ?? 0) + 1;
        $attrs['supplier_health_last_error'] = mb_substr($errorMsg, 0, 240, 'UTF-8');
        $attrs['supplier_health_checked_at'] = $checkedAt;

        // Mantém status atual intacto (zero falso positivo)
        $this->persistProductState($product, $attrs, $product->status);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function persistProductState(DropshipProductDto $product, array $attributes, string $status): void
    {
        $updated = new DropshipProductDto(
            aliexpressId: $product->aliexpressId,
            title: $product->title,
            slug: $product->slug,
            costPriceUsd: $product->costPriceUsd,
            salePriceBrl: $product->salePriceBrl,
            mainImageUrl: $product->mainImageUrl,
            images: $product->images,
            category: $product->category,
            description: $product->description,
            rating: $product->rating,
            ordersCount: $product->ordersCount,
            attributes: $attributes,
            status: $status,
            id: $product->id,
            updatedAt: $product->updatedAt,
            createdAt: $product->createdAt
        );
        $this->catalogRepo->save($updated);
    }
}
