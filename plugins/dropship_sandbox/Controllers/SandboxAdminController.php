<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\dropship_sandbox\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Responses\JsonResponse;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ShipmentRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use DomainSystem\Plugins\dropship_sandbox\Services\SandboxGateStorage;
use Throwable;

/**
 * Painel de Controle do Disjuntor de Teste AliExpress (ON/OFF) e Simulador de Rastreio (SRP / DIP).
 */
final class SandboxAdminController
{
    public function __construct(
        private readonly SessionManagerInterface $session,
        private readonly SandboxGateStorage $storage,
        private readonly ?TrackingContainerInterface $trackingContainer = null,
        private readonly ?ShipmentRepositoryInterface $shipmentRepo = null,
        private readonly ?DropshipCatalogRepositoryInterface $catalogRepo = null
    ) {
    }

    public function index(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $state = $this->storage->read();
        $breakerOn = (bool)$state['breaker_on'];
        $sandboxMode = (string)($state['sandbox_mode'] ?? SandboxGateStorage::MODE_SANDBOX_FULL);
        $shipments = [];
        $sandboxProducts = [];

        if ($this->shipmentRepo !== null) {
            try {
                $shipments = $this->shipmentRepo->findActiveForSync(50);
            } catch (Throwable $ignored) {
            }
        }

        if ($this->catalogRepo !== null) {
            try {
                foreach ($this->catalogRepo->list(['sort' => 'updated_desc', 'include_sandbox' => true], 100, 0) as $prod) {
                    if ($prod instanceof DropshipProductDto && str_starts_with($prod->aliexpressId, 'SANDBOX_')) {
                        $sandboxProducts[] = $prod;
                    }
                }
            } catch (Throwable $ignored) {
            }
        }

        $csrfToken = (string)$this->session->getCsrfToken();

        ob_start();
        require dirname(__DIR__) . '/views/admin/panel.php';
        $html = (string)ob_get_clean();

        return new ViewResponse($html, true);
    }

    /**
     * Liga/Desliga o Disjuntor de Teste (Porteira AliExpress): POST /admin/dropship-sandbox/toggle
     */
    public function toggleBreaker(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
        }

        $raw = $request->input('breaker_on');
        $nextOn = $raw !== null
            ? filter_var($raw, FILTER_VALIDATE_BOOLEAN)
            : !$this->storage->isBreakerOn();
        $reqMode = $request->input('sandbox_mode');
        $modeArg = is_string($reqMode) && trim($reqMode) !== '' ? trim($reqMode) : null;

        try {
            $state = $this->storage->setBreakerOn($nextOn, $modeArg);
        } catch (Throwable $e) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Falha ao persistir estado do Disjuntor: ' . $e->getMessage(),
            ], 500);
        }

        $modeLabel = $state['sandbox_mode'] === SandboxGateStorage::MODE_LIVE_PAYMENT_TEST
            ? 'LIVE_PAYMENT_TEST (Cobrança real até R$ 5,00 + Fornecedor Simulado)'
            : 'SANDBOX_FULL (Zero cobrança real + Fornecedor Simulado)';

        return new JsonResponse([
            'success'       => true,
            'breaker_on'    => $state['breaker_on'],
            'sandbox_mode'  => $state['sandbox_mode'],
            'updated_at'    => $state['updated_at'],
            'toast_type'    => $state['breaker_on'] ? 'danger' : 'success',
            'toast_message' => $state['breaker_on']
                ? "🔴 AliExpress OFFLINE — Modo {$modeLabel}"
                : '🟢 AliExpress está ONLINE (Disjuntor de Teste DESLIGADO — Porteira Aberta para API Oficial)',
        ]);
    }

    /**
     * Gera código de rastreio simulado ou avança etapa logística de um pedido na esteira:
     * POST /admin/dropship-sandbox/advance
     */
    public function advanceShipment(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
        }

        if (!$this->storage->isBreakerOn()) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Ligue o Disjuntor de Teste (AliExpress OFFLINE) antes de simular etapas de rastreio.',
            ], 409);
        }

        if ($this->trackingContainer === null) {
            return new JsonResponse(['success' => false, 'message' => 'Container de rastreio do DomainDrop indisponível.'], 503);
        }

        $orderRef = trim((string)$request->input('order_ref', ''));
        $action = trim((string)$request->input('action', 'advance'));

        if ($action === 'sync_all') {
            $summary = $this->trackingContainer->syncPendingShipments(50);
            return new JsonResponse([
                'success' => true,
                'message' => sprintf(
                    'Sincronização concluída: %d verificado(s), %d atualizado(s), %d erro(s).',
                    $summary['checked'],
                    $summary['updated'],
                    $summary['errors']
                ),
                'summary' => $summary,
            ]);
        }

        if ($orderRef === '') {
            return new JsonResponse(['success' => false, 'message' => 'Informe o order_ref do pedido para simular.'], 422);
        }

        try {
            $shipment = $this->shipmentRepo?->findByOrderRef($orderRef);
            $trackingCode = trim((string)($shipment['tracking_code'] ?? ''));

            if ($trackingCode === '' || $action === 'attach_code') {
                $fakeCode = 'SIM' . date('mdHis') . 'BR';
                $fakeAeId = 'SIM_AE_' . date('YmdHis');
                $updated = $this->trackingContainer->attachTrackingCode($orderRef, $fakeCode, 'CAINIAO_SANDBOX', $fakeAeId);
                return new JsonResponse([
                    'success'       => true,
                    'message'       => "📦 Código de rastreio de teste gerado ({$fakeCode}) e e-mail de envio disparado ao cliente!",
                    'shipment'      => $updated,
                ]);
            }

            $step = $this->storage->advanceTrackingStep($trackingCode);
            $updated = $this->trackingContainer->syncShipment($orderRef);

            $stepLabel = match ($step) {
                1 => 'Em Trânsito Internacional (60%)',
                2 => 'Fiscalização Aduaneira / Alfândega (75%)',
                3 => 'Saiu para Entrega ao Destinatário (90%)',
                4 => 'Entregue ao Destinatário (100% — E-mail de entrega enviado!)',
                default => 'Postado pelo Vendedor (40%)',
            };

            return new JsonResponse([
                'success'  => true,
                'step'     => $step,
                'message'  => "🚚 Etapa avançada para: {$stepLabel}",
                'shipment' => $updated,
            ]);
        } catch (Throwable $e) {
            return new JsonResponse(['success' => false, 'message' => 'Erro na simulação: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Cria um produto de teste (estilo loja física, ex.: R$ 1,00) usando o contrato oficial do DomainDrop:
     * POST /admin/dropship-sandbox/product/create
     */
    public function createTestProduct(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
        }
        if ($this->catalogRepo === null) {
            return new JsonResponse(['success' => false, 'message' => 'Catálogo do DomainDrop indisponível.'], 503);
        }

        $title = trim((string)$request->input('title', ''));
        if (mb_strlen($title) < 3) {
            return new JsonResponse(['success' => false, 'message' => 'Informe um título com pelo menos 3 caracteres.'], 422);
        }

        $rawPrice = str_replace(',', '.', trim((string)$request->input('price_brl', '1.00')));
        $priceBrl = round((float)$rawPrice, 2);
        if ($priceBrl <= 0.0) {
            return new JsonResponse(['success' => false, 'message' => 'Informe um preço válido maior que zero (ex.: 1.00).'], 422);
        }

        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $imageUrl = trim((string)$request->input('image_url', ''));
        if ($imageUrl === '') {
            $imageUrl = $baseUrl . '/assets/img/site-home/logo-lampada.svg';
        }
        $description = trim((string)$request->input('description', 'Produto de homologação e teste ponta a ponta (Pagamento + Rastreio + E-mail).'));
        $category = trim((string)$request->input('category', 'Eletrônicos & Telefonia')) ?: 'Geral';
        $sellerName = trim((string)$request->input('seller_name', 'Loja Teste RachidD')) ?: 'Loja Teste RachidD';

        $seed = date('YmdHis') . '_' . bin2hex(random_bytes(2));
        $aeId = 'SANDBOX_' . strtoupper($seed);
        $slugBase = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT', $title) ?: $title) ?: 'produto-teste', '-'));
        $slug = ($slugBase !== '' ? substr($slugBase, 0, 50) : 'produto-teste') . '-sandbox-' . substr($seed, -4);

        $dto = new DropshipProductDto(
            aliexpressId: $aeId,
            title: $title,
            slug: $slug,
            costPriceUsd: round($priceBrl / 5.5, 2),
            salePriceBrl: $priceBrl,
            mainImageUrl: $imageUrl,
            images: [$imageUrl],
            category: $category,
            description: $description,
            rating: 0.0,
            ordersCount: 0,
            attributes: [
                'ship_from'          => 'BR',
                'origem_brasil'      => true,
                'seller_name'        => $sellerName,
                'seller_id'          => 'SANDBOX-SELLER',
                'stock_quantity'     => 99,
                'is_sandbox_product' => true,
            ],
            status: 'published'
        );

        try {
            $id = $this->catalogRepo->save($dto);
            return new JsonResponse([
                'success'     => true,
                'product_id'  => $id,
                'slug'        => $slug,
                'product_url' => $baseUrl . '/produto/' . $slug,
                'message'     => "🛍️ Produto de teste criado (ID #{$id} — R$ " . number_format($priceBrl, 2, ',', '.') . ")! Já está visível na loja.",
            ]);
        } catch (Throwable $e) {
            return new JsonResponse(['success' => false, 'message' => 'Falha ao salvar produto de teste: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Remove um produto de teste (`SANDBOX_*`) sem nunca permitir apagar produtos reais da loja:
     * POST /admin/dropship-sandbox/product/delete
     */
    public function deleteTestProduct(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
        }
        if ($this->catalogRepo === null) {
            return new JsonResponse(['success' => false, 'message' => 'Catálogo do DomainDrop indisponível.'], 503);
        }

        $productId = (int)$request->input('product_id', 0);
        $product = $productId > 0 ? $this->catalogRepo->findById($productId) : null;
        if ($product === null || !str_starts_with($product->aliexpressId, 'SANDBOX_')) {
            return new JsonResponse(['success' => false, 'message' => 'Apenas produtos marcados como SANDBOX_* podem ser excluídos por esta bancada.'], 403);
        }

        $this->catalogRepo->delete($productId);

        return new JsonResponse([
            'success' => true,
            'message' => "🗑️ Produto de teste #{$productId} removido da vitrine.",
        ]);
    }

    private function verifyCsrf(Request $request): bool
    {
        $token = (string)($request->input('csrf_token') ?? ($request->server['HTTP_X_CSRF_TOKEN'] ?? ''));
        $expected = (string)$this->session->getCsrfToken();
        return $token !== '' && $expected !== '' && hash_equals($expected, $token);
    }
}
