<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\JsonResponse;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Contracts\CurrencyConverterInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCustomerRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipDisputeRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductMediaSyncInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductMiningServiceInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use DomainSystem\Plugins\domain_drop\Services\OrderSlaProgressService;
use DomainSystem\Plugins\domain_drop\Services\SellerMediationService;
use Throwable;

/**
 * Controlador Administrativo do Hub DomainDrop (SRP / DIP).
 */
class DropshipAdminController
{
    private string $configFile;
    private ?string $basePathRoot = null;
    /** @var callable|null */
    private $refundExecutor;

    private ?DropshipOAuthAdminController $oauthController = null;
    private ?DropshipMediaAdminController $mediaController = null;
    private ?DropshipOrderAdminController $orderController = null;

    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalogRepo,
        private readonly ProductMiningServiceInterface $miningService,
        private readonly CurrencyConverterInterface $currencyConverter,
        private readonly SessionManagerInterface $session,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\DropshipOrderRepositoryInterface $orderRepo = null,
        private readonly ?ProductMediaSyncInterface $mediaSync = null,
        ?string $basePath = null,
        private readonly ?DropshipCustomerRepositoryInterface $customerRepo = null,
        private readonly ?DropshipDisputeRepositoryInterface $disputeRepo = null,
        private readonly ?OrderSlaProgressService $slaService = null,
        private readonly ?SellerMediationService $mediationService = null,
        private readonly ?AliExpressApiClientInterface $apiClient = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\DemandMetricsRepositoryInterface $metricsRepo = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\DemandLogStorageInterface $logStorage = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Services\DropshipCustomerNotificationService $notificationService = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\AliExpressAuthorizationUrlBuilderInterface $authUrlBuilder = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\TokenExchangeServiceInterface $tokenExchangeService = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Services\PricingConfigUpdater $pricingUpdater = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\AliExpressOrderDispatchServiceInterface $orderDispatcher = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Services\ProductVisibilityExpiryService $expiryService = null,
        ?callable $refundExecutor = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\DropshipReturnRepositoryInterface $returnRepo = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\OwnInventoryServiceInterface $ownInventoryService = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface $trackingContainer = null,
        private readonly ?\DomainSystem\Core\Contracts\EventDispatcherInterface $events = null
    ) {
        $this->refundExecutor = $refundExecutor;
        $root = $basePath ?? (defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4));
        $this->basePathRoot = $root;
        $this->configFile = $root . '/config/plugins/domain_drop.json';
    }

    public function getOAuthController(): DropshipOAuthAdminController
    {
        return $this->oauthController ??= new DropshipOAuthAdminController(
            session: $this->session,
            basePath: $this->basePathRoot,
            apiClient: $this->apiClient,
            authUrlBuilder: $this->authUrlBuilder,
            tokenExchangeService: $this->tokenExchangeService
        );
    }

    public function getMediaController(): DropshipMediaAdminController
    {
        return $this->mediaController ??= new DropshipMediaAdminController(
            catalogRepo: $this->catalogRepo,
            session: $this->session,
            currencyConverter: $this->currencyConverter,
            mediaSync: $this->mediaSync
        );
    }

    public function getOrderController(): DropshipOrderAdminController
    {
        return $this->orderController ??= new DropshipOrderAdminController(
            session: $this->session,
            orderRepo: $this->orderRepo,
            customerRepo: $this->customerRepo,
            disputeRepo: $this->disputeRepo,
            slaService: $this->slaService,
            mediationService: $this->mediationService,
            apiClient: $this->apiClient,
            metricsRepo: $this->metricsRepo,
            logStorage: $this->logStorage,
            notificationService: $this->notificationService,
            orderDispatcher: $this->orderDispatcher,
            refundExecutor: $this->refundExecutor,
            returnRepo: $this->returnRepo,
            trackingContainer: $this->trackingContainer
        );
    }

    public function index(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $category = (string)$request->input('category', '');
        $search = (string)$request->input('q', '');
        $status = trim((string)$request->input('status', ''));
        $page = max(1, (int)$request->input('page', 1));
        $perPage = 48; // 48 produtos por página (grade equilibrada para 2, 3 e 4 colunas, sem sobrar itens órfãos)

        $criteria = [];
        if ($category !== '') {
            $criteria['category'] = $category;
        }
        if ($search !== '') {
            $criteria['search'] = $search;
        }
        if ($status === 'supplier_alert') {
            $criteria['supplier_alert'] = true;
        } elseif ($status !== '' && in_array($status, ['published', 'draft', 'paused', 'quarantine', 'review'], true)) {
            $criteria['status'] = ($status === 'quarantine' || $status === 'review') ? 'draft' : $status;
        }

        // Auto-oculta produtos cuja validade de vitrine venceu (move para Quarentena / Revisão)
        try {
            ($this->expiryService ?? new \DomainSystem\Plugins\domain_drop\Services\ProductVisibilityExpiryService($this->catalogRepo, $this->apiClient))
                ->sweepExpiredProducts();
        } catch (Throwable $e) {
            // Isolamento gracioso
        }

        $totalCount = $this->catalogRepo->count($criteria);
        $totalAll = $this->catalogRepo->count();
        $totalPublished = $this->catalogRepo->count(['status' => 'published']);
        $totalDraft = $this->catalogRepo->count(['status' => 'draft']);
        $totalSupplierAlerts = $this->catalogRepo->count(['supplier_alert' => true]);

        $totalPages = max(1, (int)ceil($totalCount / $perPage));
        if ($page > $totalPages && $totalCount > 0) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $products = $this->catalogRepo->list($criteria, $perPage, $offset);
        $categories = $this->catalogRepo->getCategories();
        $rate = $this->currencyConverter->getExchangeRate('USD', 'BRL');
        $config = $this->loadConfig();
        $cycleInfo = $this->miningService->getDailyCycleInfo();
        $flashDeals = (new \DomainSystem\Plugins\domain_drop\Services\FlashDealService($this->catalogRepo))
            ->listActiveFlashDeals(24, false);

        $flash = $this->session->getFlash();
        $flashMsg = $flash['msg'] ?? null;
        $flashType = $flash['type'] ?? null;

        ob_start();
        $csrfToken = (string)$this->session->getCsrfToken();
        include dirname(__DIR__) . '/views/admin/index.php';
        $content = ob_get_clean();

        return new ViewResponse($content ?: '');
    }

    /**
     * Reverifica a saúde de um único produto na API oficial do AliExpress (POST /admin/dropship/product/{id}/recheck-health).
     */
    public function recheckSupplierHealth(Request $request, string $id): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
        }

        $product = $this->catalogRepo->findById((int)$id);
        if ($product === null) {
            return new JsonResponse(['success' => false, 'message' => 'Produto não encontrado.'], 404);
        }

        $sentinel = new \DomainSystem\Plugins\domain_drop\Services\SupplierHealthSentinelService(
            $this->catalogRepo,
            $this->apiClient,
            null,
            $this->events
        );
        $res = $sentinel->checkProduct($product, true);

        return new JsonResponse([
            'success' => true,
            'result'  => $res,
            'message' => match ($res['action']) {
                'ok'                  => '✅ Fornecedor ativo! Alerta removido' . ($res['status'] === 'published' ? ' e produto republicado.' : '.'),
                'paused_offline'      => '🔴 Confirmado offline/removido no fornecedor. Produto mantido pausado.',
                'paused_out_of_stock' => '🔴 Estoque zerado em todas as variações. Produto mantido pausado.',
                'transient_error'     => '⚠️ Erro temporário na API AliExpress. Status preservado: ' . $res['reason'],
                default               => $res['reason'],
            },
        ], 200);
    }

    /**
     * Executa uma varredura imediata de saúde de fornecedores (POST /admin/dropship/sentinel/health-sweep).
     */
    public function runSupplierHealthSweep(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
        }

        $limit = max(1, min(50, (int)$request->input('limit', 25)));
        $staleAfter = max(0, min(86400, (int)$request->input('stale_after', 0)));
        $sentinel = new \DomainSystem\Plugins\domain_drop\Services\SupplierHealthSentinelService(
            $this->catalogRepo,
            $this->apiClient,
            null,
            $this->events
        );
        $summary = $sentinel->sweepPublishedBatch($limit, $staleAfter);

        $pausedTotal = (int)$summary['offline'] + (int)$summary['out_of_stock'];
        $msg = sprintf(
            'Sentinela concluída: %d verificado(s) | %d OK | %d offline | %d esgotado(s) | %d falha(s) transitória(s).',
            (int)$summary['checked'],
            (int)$summary['ok'],
            (int)$summary['offline'],
            (int)$summary['out_of_stock'],
            (int)$summary['transient_errors']
        );

        return new JsonResponse([
            'success'      => true,
            'summary'      => $summary,
            'paused_total' => $pausedTotal,
            'message'      => $msg,
        ], 200);
    }

    /**
     * Exclui em lote apenas produtos marcados como offline/esgotados pela Sentinela (sem pedidos e não OWN_*).
     * POST /admin/dropship/sentinel/purge-offline
     */
    public function purgeOfflineSupplierProducts(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
        }

        $sentinel = new \DomainSystem\Plugins\domain_drop\Services\SupplierHealthSentinelService(
            $this->catalogRepo,
            $this->apiClient,
            null,
            $this->events
        );
        $res = $sentinel->purgeOfflinePaused($this->orderRepo);

        $deleted = (int)$res['deleted'];
        $deletedGhostDrafts = (int)($res['deleted_ghost_drafts'] ?? 0);
        $preservedOrders = (int)$res['preserved_orders'];

        $title = $deleted > 0 ? 'Limpeza concluída!' : 'Nenhum item elegível para exclusão';
        if ($deleted > 0) {
            $message = $deletedGhostDrafts > 0
                ? "Removemos {$deleted} produto(s) do catálogo (incluindo {$deletedGhostDrafts} rascunho(s) fantasma/sem estoque ou com capa genérica)."
                : "Removemos {$deleted} produto(s) fora do ar ou esgotado(s) da fila do catálogo.";
        } else {
            $message = 'Não há produtos fora do ar ou rascunhos fantasmas/genéricos sem pedidos para remover no momento.';
        }
        $hint = $preservedOrders > 0
            ? "{$preservedOrders} produto(s) com pedidos registrados foram preservados automaticamente para manter o histórico."
            : 'Produtos próprios (OWN_*) e pausados manualmente são sempre preservados.';

        return new JsonResponse([
            'success'      => true,
            'summary'      => $res,
            'message'      => $title . ' — ' . $message,
            'notification' => [
                'level'     => $deleted > 0 ? 'success' : 'info',
                'title'     => $title,
                'message'   => $message,
                'hint'      => $hint,
                'technical' => sprintf(
                    'deleted=%d | preserved_orders=%d | preserved_own=%d | preserved_manual=%d',
                    $deleted,
                    $preservedOrders,
                    (int)$res['preserved_own'],
                    (int)$res['preserved_manual']
                ),
                'action'    => null,
            ],
        ], 200);
    }

    public function mine(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isAjax = $this->isAjaxOrJson($request);

        if (!$this->verifyCsrf($request)) {
            if ($isAjax) {
                return new Response(json_encode(['success' => false, 'error' => 'Token de segurança expirado.']), 403, ['Content-Type' => 'application/json']);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $category = trim((string)$request->input('category', 'Moda, Roupas & Vestuário'));
        if ($category === '') {
            $category = 'Moda, Roupas & Vestuário';
        }
        $limit = max(1, min(100, (int)$request->input('limit', 10)));
        $sort = (string)$request->input('sort', 'volume_desc');
        $replaceCatalog = (bool)$request->input('replace_catalog', false);
        $warehouseOrigin = strtoupper(trim((string)$request->input('warehouse_origin', 'ALL')));
        if (!in_array($warehouseOrigin, ['ALL', 'BR', 'CN'], true)) {
            $warehouseOrigin = 'ALL';
        }
        $sendToQuarantine = (bool)$request->input('quarantine', false);

        try {
            if ($replaceCatalog) {
                $this->catalogRepo->clearAll(preserveOrdered: true);
            }
            $mined = $this->miningService->mineTrendingProducts($category, $limit, true, $sort, $warehouseOrigin);
            $autoMiningMode = strtolower(trim((string)($this->loadConfig()['auto_mining_publish_mode'] ?? 'draft')));
            if ($sendToQuarantine || $autoMiningMode !== 'published') {
                $minedIds = array_filter(array_map(fn($p) => (int)($p->id ?? 0), $mined));
                if (!empty($minedIds)) {
                    $this->catalogRepo->batchUpdateStatus($minedIds, 'draft');
                }
            } else {
                $this->catalogRepo->publishAll();
            }
            $count = count($mined);

            if ($count === 0) {
                $warnMsg = "⚠️ Nenhum produto encontrado para '{$category}' com os filtros selecionados (Reputação: {$sort}, Entreposto: {$warehouseOrigin}). Tente alterar para Entreposto 'Global' ou selecionar outra categoria.";
                if ($isAjax) {
                    return new Response(json_encode([
                        'success'     => false,
                        'warning'     => true,
                        'count'       => 0,
                        'mined_count' => 0,
                        'category'    => $category,
                        'message'     => $warnMsg,
                        'error'       => $warnMsg,
                    ]), 200, ['Content-Type' => 'application/json']);
                }
                $this->session->setFlash('warning', $warnMsg);
                return Response::redirect($baseUrl . '/admin/dropship');
            }

            $msg = $sendToQuarantine
                ? "🛡️ Mineração concluída com sucesso! {$count} produtos da categoria '{$category}' minerados e enviados para QUARENTENA / REVISÃO MANUAL antes de subirem para o site."
                : "🚀 Mineração concluída com sucesso! {$count} produtos da categoria '{$category}' minerados e ativos para venda no site.";

            if ($isAjax) {
                return new Response(json_encode([
                    'success'     => true,
                    'count'       => $count,
                    'mined_count' => $count,
                    'category'    => $category,
                    'message'     => $msg,
                ]), 200, ['Content-Type' => 'application/json']);
            }

            $this->session->setFlash('success', $msg);
        } catch (Throwable $e) {
            $errMsg = "Falha ao minerar produtos: " . $e->getMessage();
            if ($isAjax) {
                return new Response(json_encode([
                    'success' => false,
                    'error'   => $errMsg,
                ]), 500, ['Content-Type' => 'application/json']);
            }
            $this->session->setFlash('error', $errMsg);
        }

        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function importUrl(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $urlOrId = trim((string)$request->input('product_url_or_id', ''));
        if ($urlOrId === '') {
            $this->session->setFlash('error', 'Informe a URL ou ID do produto no AliExpress.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        try {
            $product = $this->miningService->importSingleProduct($urlOrId);
            $statusSuffix = $product->status === 'draft' ? ' (enviado para a Fila de Supervisão / Rascunho)' : '';
            $this->session->setFlash('success', "✅ Produto '{$product->title}' importado com sucesso{$statusSuffix}!");
        } catch (Throwable $e) {
            $this->session->setFlash('error', "Falha na importação: " . $e->getMessage());
        }

        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function importBrowserSource(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $rawSource = trim((string)$request->input('raw_source', ''));
        $category = trim((string)$request->input('category', ''));
        $category = $category !== '' ? $category : null;

        if ($rawSource === '') {
            $this->session->setFlash('error', 'Cole o código-fonte HTML ou JSON do produto na caixa de texto.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        try {
            $product = $this->miningService->importFromBrowserSource($rawSource, $category);
            $statusSuffix = $product->status === 'draft' ? ' (enviado para a Fila de Supervisão / Rascunho)' : '';
            $this->session->setFlash('success', "✅ Produto '{$product->title}' importado com sucesso a partir do navegador{$statusSuffix}!");
        } catch (Throwable $e) {
            $this->session->setFlash('error', "Falha ao processar código do produto: " . $e->getMessage());
        }

        return Response::redirect($baseUrl . '/admin/dropship');
    }

    /**
     * Download direto do vídeo do produto em MP4 (SRP / Streaming limpo).
     */
    public function downloadVideo(Request $request): ResponseInterface
    {
        return $this->getMediaController()->downloadVideo($request);
    }

    public function settings(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $config = $this->loadConfig();
        $csrfToken = (string)$this->session->getCsrfToken();
        $rate = $this->currencyConverter->getExchangeRate('USD', 'BRL');

        $usageTracker = new \DomainSystem\Plugins\domain_drop\Services\ApiUsageTracker($this->basePathRoot);
        $apiUsage = $usageTracker->getUsageStats();

        $dailyCycleInfo = method_exists($this->miningService, 'getDailyCycleInfo')
            ? $this->miningService->getDailyCycleInfo()
            : null;
        $priceSyncInfo = method_exists($this->miningService, 'getPriceSyncInfo')
            ? $this->miningService->getPriceSyncInfo()
            : null;

        $flash = $this->session->getFlash();
        $flashMsg = $flash['msg'] ?? null;
        $flashType = $flash['type'] ?? null;

        ob_start();
        include dirname(__DIR__) . '/views/admin/settings.php';
        $content = ob_get_clean();

        return new ViewResponse($content ?: '');
    }

    public function saveSettings(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship/settings');
        }

        $config = $this->loadConfig();
        $config['app_key'] = trim((string)$request->input('app_key', $config['app_key'] ?? ''));
        $newSecret = trim((string)$request->input('app_secret', ''));
        if ($newSecret !== '' && !str_starts_with($newSecret, '***') && !str_starts_with($newSecret, '•••')) {
            $config['app_secret'] = $newSecret;
        }
        $newAccessToken = trim((string)$request->input('access_token', ''));
        if ($newAccessToken !== '' && !str_starts_with($newAccessToken, '***') && !str_starts_with($newAccessToken, '•••')) {
            $config['access_token'] = $newAccessToken;
        }

        $updater = $this->pricingUpdater ?? new \DomainSystem\Plugins\domain_drop\Services\PricingConfigUpdater();
        $config = $updater->updateFromRequest($config, $request);

        $originInput = strtoupper(trim((string)$request->input('mining_warehouse_origin', '')));
        if (in_array($originInput, ['ALL', 'BR', 'CN'], true)) {
            $config['mining_warehouse_origin'] = $originInput;
        }

        $dispatchModeInput = strtolower(trim((string)$request->input('dispatch_mode', '')));
        if (in_array($dispatchModeInput, ['manual', 'automatic'], true)) {
            $config['dispatch_mode'] = $dispatchModeInput;
        }
        $miningModeInput = strtolower(trim((string)$request->input('auto_mining_publish_mode', '')));
        if (in_array($miningModeInput, ['draft', 'published'], true)) {
            $config['auto_mining_publish_mode'] = $miningModeInput;
        }
        if ((string)$request->input('supervision_config_submitted', '') === '1') {
            $config['auto_price_overwrite'] = (string)$request->input('auto_price_overwrite', '0') === '1';
        }
        $alertEmailInput = trim((string)$request->input('dispatch_alert_email', ''));
        if ($alertEmailInput === '' || filter_var($alertEmailInput, FILTER_VALIDATE_EMAIL) !== false) {
            $config['dispatch_alert_email'] = $alertEmailInput;
        }

        if ((string)$request->input('departments_config_submitted', '') === '1') {
            $deptSvc = new \DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontDepartmentVisibilityService(null, $this->configFile);
            $validCodes = array_keys($deptSvc->getAllDepartments());
            $rawDepts = $request->input('enabled_departments', []);
            if (!is_array($rawDepts)) {
                $rawDepts = $rawDepts !== '' ? [(string)$rawDepts] : [];
            }
            $selectedDepts = [];
            foreach ($rawDepts as $code) {
                $c = strtolower(trim((string)$code));
                if ($c !== '' && in_array($c, $validCodes, true) && !in_array($c, $selectedDepts, true)) {
                    $selectedDepts[] = $c;
                }
            }
            // Se todos forem desmarcados por acidente, mantém todos habilitados para evitar vitrine vazia
            $config['enabled_departments'] = $selectedDepts !== [] ? $selectedDepts : $validCodes;
            $config['filter_catalog_by_enabled_departments'] = (string)$request->input('filter_catalog_by_enabled_departments', '0') === '1';
        }

        $this->saveConfig($config);
        $this->session->setFlash('success', 'Configurações da API salvas com sucesso!');

        return Response::redirect($baseUrl . '/admin/dropship/settings');
    }

    public function savePricing(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $config = $this->loadConfig();
        $updater = $this->pricingUpdater ?? new \DomainSystem\Plugins\domain_drop\Services\PricingConfigUpdater();
        $config = $updater->updateFromRequest($config, $request);

        $originInput = strtoupper(trim((string)$request->input('mining_warehouse_origin', '')));
        if (in_array($originInput, ['ALL', 'BR', 'CN'], true)) {
            $config['mining_warehouse_origin'] = $originInput;
        }

        $dispatchModeInput = strtolower(trim((string)$request->input('dispatch_mode', '')));
        if (in_array($dispatchModeInput, ['manual', 'automatic'], true)) {
            $config['dispatch_mode'] = $dispatchModeInput;
        }
        $miningModeInput = strtolower(trim((string)$request->input('auto_mining_publish_mode', '')));
        if (in_array($miningModeInput, ['draft', 'published'], true)) {
            $config['auto_mining_publish_mode'] = $miningModeInput;
        }
        if ((string)$request->input('supervision_config_submitted', '') === '1') {
            $config['auto_price_overwrite'] = (string)$request->input('auto_price_overwrite', '0') === '1';
        }
        $alertEmailInput = trim((string)$request->input('dispatch_alert_email', ''));
        if ($alertEmailInput === '' || filter_var($alertEmailInput, FILTER_VALIDATE_EMAIL) !== false) {
            $config['dispatch_alert_email'] = $alertEmailInput;
        }

        if ((string)$request->input('departments_config_submitted', '') === '1') {
            $deptSvc = new \DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontDepartmentVisibilityService(null, $this->configFile);
            $validCodes = array_keys($deptSvc->getAllDepartments());
            $rawDepts = $request->input('enabled_departments', []);
            if (!is_array($rawDepts)) {
                $rawDepts = $rawDepts !== '' ? [(string)$rawDepts] : [];
            }
            $selectedDepts = [];
            foreach ($rawDepts as $code) {
                $c = strtolower(trim((string)$code));
                if ($c !== '' && in_array($c, $validCodes, true) && !in_array($c, $selectedDepts, true)) {
                    $selectedDepts[] = $c;
                }
            }
            // Se todos forem desmarcados por acidente, mantém todos habilitados para evitar vitrine vazia
            $config['enabled_departments'] = $selectedDepts !== [] ? $selectedDepts : $validCodes;
            $config['filter_catalog_by_enabled_departments'] = (string)$request->input('filter_catalog_by_enabled_departments', '0') === '1';
        }

        $this->saveConfig($config);

        if ($this->isAjaxOrJson($request)) {
            return new JsonResponse([
                'success' => true,
                'message' => 'Estratégia de precificação e Sentinela de Volatilidade salvas com sucesso!',
                'config'  => $config,
            ]);
        }

        $this->session->setFlash('success', 'Estratégia de precificação e Sentinela de Volatilidade salvas com sucesso!');

        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function testConnection(Request $request): ResponseInterface
    {
        return $this->getOAuthController()->testConnection($request);
    }

    public function oauthAuthorize(Request $request): ResponseInterface
    {
        return $this->getOAuthController()->oauthAuthorize($request);
    }

    public function oauthCallback(Request $request): ResponseInterface
    {
        return $this->getOAuthController()->oauthCallback($request);
    }

    public function orders(Request $request): ResponseInterface
    {
        return $this->getOrderController()->orders($request);
    }

    public function updateFulfillment(Request $request, string $id): ResponseInterface
    {
        return $this->getOrderController()->updateFulfillment($request, $id);
    }

    public function orderDetail(Request $request, string $id): ResponseInterface
    {
        return $this->getOrderController()->orderDetail($request, $id);
    }

    public function updateOrderRecipient(Request $request, string $id): ResponseInterface
    {
        return $this->getOrderController()->updateRecipient($request, $id);
    }

    public function dispatchToAliExpress(Request $request, string $id): ResponseInterface
    {
        return $this->getOrderController()->dispatchToAliExpress($request, $id);
    }

    public function reconcileAliExpressDispatch(Request $request, string $id): ResponseInterface
    {
        return $this->getOrderController()->reconcileAliExpressDispatch($request, $id);
    }

    public function checkOrderSdk(Request $request, string $id): ResponseInterface
    {
        return $this->getOrderController()->checkOrderSdk($request, $id);
    }

    public function sendOrderEmailManual(Request $request, string $id): ResponseInterface
    {
        return $this->getOrderController()->sendOrderEmailManual($request, $id);
    }

    public function mediateDispute(Request $request, string $id): ResponseInterface
    {
        return $this->getOrderController()->mediateDispute($request, $id);
    }

    public function updateDisputeLegs(Request $request, string $id): ResponseInterface
    {
        return $this->getOrderController()->updateDisputeLegs($request, $id);
    }

    public function refundDisputeViaGateway(Request $request, string $id): ResponseInterface
    {
        return $this->getOrderController()->refundDisputeViaGateway($request, $id);
    }

    public function saveReturnRma(Request $request, string $id): ResponseInterface
    {
        return $this->getOrderController()->saveReturnRma($request, $id);
    }

    /**
     * Retorna a fila JSON de produtos publicados para atualização de preços via API oficial:
     * GET /admin/dropship/price-sync-queue
     */
    public function priceSyncQueue(Request $request): ResponseInterface
    {
        $limit = max(1, min(500, (int)$request->input('limit', 200)));
        $svc = new \DomainSystem\Plugins\domain_drop\Services\ProductPriceSyncService(
            catalogRepo: $this->catalogRepo,
            apiClient: $this->apiClient,
            currencyConverter: $this->currencyConverter
        );
        $queue = $svc->getCatalogQueue($limit, true);

        return new JsonResponse([
            'success' => true,
            'total'   => count($queue),
            'queue'   => $queue,
        ]);
    }

    /**
     * Atualiza o preço e estoque de 1 produto da fila via API oficial do AliExpress (ZERO scraping):
     * POST /admin/dropship/product/{id}/sync-price
     */
    public function syncProductPrice(Request $request, string $id): ResponseInterface
    {
        $token = (string)($request->input('csrf_token') ?? ($request->server['HTTP_X_CSRF_TOKEN'] ?? ''));
        $expected = (string)$this->session->getCsrfToken();
        if ($token === '' || !hash_equals($expected, $token)) {
            return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
        }

        $config = is_file($this->configFile)
            ? (json_decode((string)@file_get_contents($this->configFile), true) ?: [])
            : [];

        $svc = new \DomainSystem\Plugins\domain_drop\Services\ProductPriceSyncService(
            catalogRepo: $this->catalogRepo,
            apiClient: $this->apiClient,
            currencyConverter: $this->currencyConverter
        );

        $res = $svc->syncSingleProduct((int)$id, is_array($config) ? $config : []);
        return new JsonResponse($res, $res['success'] ? 200 : 422);
    }

    public function syncImages(Request $request, string $id): ResponseInterface
    {
        return $this->getMediaController()->syncImages($request, $id);
    }

    public function updateImages(Request $request, string $id): ResponseInterface
    {
        return $this->getMediaController()->updateImages($request, $id);
    }

    public function syncQueue(Request $request): ResponseInterface
    {
        return $this->getMediaController()->syncQueue($request);
    }

    public function syncAllImages(Request $request): ResponseInterface
    {
        return $this->getMediaController()->syncAllImages($request);
    }

    public function delete(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isAjax = $this->isAjaxOrJson($request);

        if (!$this->verifyCsrf($request)) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $prodId = (int)$id;
        if ($prodId > 0) {
            $existingProd = $this->catalogRepo->findById($prodId);
            if ($this->catalogRepo->delete($prodId) && $existingProd !== null && trim((string)$existingProd->aliexpressId) !== '') {
                (new \DomainSystem\Plugins\domain_drop\Services\DeletedProductBlocklist())->block((string)$existingProd->aliexpressId);
            }
        }

        if ($isAjax) {
            return new JsonResponse([
                'success' => true,
                'deleted' => true,
                'id'      => $prodId,
                'message' => "Produto #{$prodId} removido do catálogo com sucesso."
            ]);
        }

        $this->session->setFlash('success', 'Produto removido do catálogo.');

        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function purgeInvalidProducts(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isAjax = $this->isAjaxOrJson($request);

        if (!$this->verifyCsrf($request)) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $jsonBody = $request->json();
        $rawIds = (is_array($jsonBody) && array_key_exists('ids', $jsonBody))
            ? $jsonBody['ids']
            : $request->input('ids', []);
        if (is_string($rawIds)) {
            $rawIds = json_decode($rawIds, true) ?: [];
        }

        $deletedCount = 0;
        if (is_array($rawIds)) {
            foreach ($rawIds as $id) {
                $pId = (int)$id;
                if ($pId > 0) {
                    $this->catalogRepo->delete($pId);
                    $deletedCount++;
                }
            }
        }

        $msg = "🗑️ {$deletedCount} produto(s) inválido(s) / com página não encontrada foram removidos com sucesso.";
        if ($isAjax) {
            return new JsonResponse([
                'success'       => true,
                'deleted_count' => $deletedCount,
                'message'       => $msg
            ]);
        }

        $this->session->setFlash('success', $msg);
        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function updatePrice(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $productId = (int)$id;
        $product = $this->catalogRepo->findById($productId);
        if ($product === null) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Produto não encontrado.'], 404);
            }
            $this->session->setFlash('error', 'Produto não encontrado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $rate = $this->currencyConverter->getExchangeRate('USD', 'BRL');
        if ($rate <= 0) {
            $rate = 5.50;
        }

        // Preço de venda em BRL
        $salePriceBrl = max(0.01, $this->parseCurrency($request->input('sale_price_brl')));

        // Custo pode ser informado em BRL ou USD
        $costPriceUsd = null;
        if ($request->input('cost_price_brl') !== null && $request->input('cost_price_brl') !== '') {
            $costBrl = max(0.0, $this->parseCurrency($request->input('cost_price_brl')));
            $costPriceUsd = round($costBrl / $rate, 2);
        } elseif ($request->input('cost_price_usd') !== null && $request->input('cost_price_usd') !== '') {
            $costPriceUsd = max(0.0, $this->parseCurrency($request->input('cost_price_usd')));
        }

        $this->catalogRepo->updatePrice($productId, $salePriceBrl, $costPriceUsd);

        $finalCostUsd = $costPriceUsd ?? $product->costPriceUsd;
        $finalCostBrl = ($request->input('cost_price_brl') !== null && $request->input('cost_price_brl') !== '')
            ? max(0.0, $this->parseCurrency($request->input('cost_price_brl')))
            : round($finalCostUsd * $rate, 2);

        // Desconto Promocional (De / Por) refletido automaticamente na Home (rachidd_store), /loja e /produto
        $promoPct = max(0, min(80, (int)round((float)str_replace(',', '.', (string)$request->input('promo_discount_percent', '0')))));
        $rawCompareAt = trim((string)$request->input('compare_at_price_brl', ''));
        $compareAtBrl = $rawCompareAt !== '' ? round(max(0.0, $this->parseCurrency($rawCompareAt)), 2) : 0.0;
        if ($promoPct > 0 && $compareAtBrl <= $salePriceBrl) {
            $compareAtBrl = round($salePriceBrl / (1 - ($promoPct / 100)), 2);
        }

        $attrs = $product->attributes;
        // Preços individuais por variação (Capacidade / Cor / Tamanho / Voltagem)
        $rawVariantPrices = trim((string)$request->input('variant_prices_json', ''));
        if ($rawVariantPrices !== '' && !empty($attrs['variants']) && is_array($attrs['variants'])) {
            $decodedVp = json_decode($rawVariantPrices, true);
            if (is_array($decodedVp)) {
                $vpMap = [];
                foreach ($decodedVp as $vpRow) {
                    if (!is_array($vpRow)) {
                        continue;
                    }
                    $vSku = trim((string)($vpRow['sku_id'] ?? ''));
                    $vSale = round((float)($vpRow['price_brl'] ?? 0.0), 2);
                    $vCostBrl = round(max(0.0, (float)($vpRow['cost_brl'] ?? 0.0)), 2);
                    if ($vSku !== '' && $vSale > 0.0) {
                        $vpMap[$vSku] = ['price_brl' => $vSale, 'cost_brl' => $vCostBrl];
                    }
                }
                if ($vpMap !== []) {
                    $lowestSale = null;
                    $lowestCostBrl = null;
                    foreach ($attrs['variants'] as $vIdx => $vRow) {
                        if (!is_array($vRow)) {
                            continue;
                        }
                        $vSku = trim((string)($vRow['sku_id'] ?? ''));
                        if (isset($vpMap[$vSku])) {
                            $attrs['variants'][$vIdx]['price_brl'] = $vpMap[$vSku]['price_brl'];
                            if ($vpMap[$vSku]['cost_brl'] > 0.0 && $rate > 0.0) {
                                $attrs['variants'][$vIdx]['cost_price_usd'] = round($vpMap[$vSku]['cost_brl'] / $rate, 2);
                            }
                        }
                        $curPrice = (float)($attrs['variants'][$vIdx]['price_brl'] ?? 0.0);
                        if ($curPrice > 0.0 && ($lowestSale === null || $curPrice < $lowestSale)) {
                            $lowestSale = $curPrice;
                            $lowestCostBrl = isset($vpMap[$vSku]) && $vpMap[$vSku]['cost_brl'] > 0.0
                                ? $vpMap[$vSku]['cost_brl']
                                : round((float)($attrs['variants'][$vIdx]['cost_price_usd'] ?? 0.0) * $rate, 2);
                        }
                    }
                    if ($lowestSale !== null && $lowestSale > 0.0) {
                        $salePriceBrl = round($lowestSale, 2);
                        if ($lowestCostBrl !== null && $lowestCostBrl > 0.0) {
                            $finalCostBrl = round($lowestCostBrl, 2);
                            $finalCostUsd = $rate > 0.0 ? round($finalCostBrl / $rate, 2) : $finalCostUsd;
                        }
                    }
                }
            }
        }
        $attrs['cost_price_brl'] = round($finalCostBrl, 2);
        if ($finalCostBrl > 0.0 && $salePriceBrl > 0.0) {
            $customMult = round($salePriceBrl / $finalCostBrl, 4);
            $attrs['custom_markup_multiplier'] = $customMult;
            $attrs['custom_markup_percent'] = round(($customMult - 1.0) * 100.0, 2);
        }
        if ($compareAtBrl > $salePriceBrl + 0.01) {
            $attrs['preco_original_brl'] = $compareAtBrl;
            $attrs['promo_discount_percent'] = $promoPct > 0
                ? $promoPct
                : (int)round((1 - ($salePriceBrl / $compareAtBrl)) * 100);
        } else {
            unset($attrs['preco_original_brl'], $attrs['original_price_brl'], $attrs['promo_discount_percent']);
        }

        $this->catalogRepo->save(new \DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto(
            aliexpressId: $product->aliexpressId,
            title: $product->title,
            slug: $product->slug,
            costPriceUsd: $finalCostUsd,
            salePriceBrl: $salePriceBrl,
            mainImageUrl: $product->mainImageUrl,
            images: $product->images,
            category: $product->category,
            description: $product->description,
            rating: $product->rating,
            ordersCount: $product->ordersCount,
            attributes: $attrs,
            status: $product->status,
            id: $product->id
        ));

        $profitBrl = $salePriceBrl - $finalCostBrl;
        $marginPercent = ($salePriceBrl > 0) ? round(($profitBrl / $salePriceBrl) * 100, 1) : 0;

        $msg = "💰 Preço de '{$product->title}' atualizado com sucesso! Venda: R$ " . number_format($salePriceBrl, 2, ',', '.') . " (Margem: {$marginPercent}% / R$ " . number_format($profitBrl, 2, ',', '.') . ")";
        if (!empty($attrs['preco_original_brl'])) {
            $msg .= " • Promoção: De R$ " . number_format((float)$attrs['preco_original_brl'], 2, ',', '.') . " (-" . (int)$attrs['promo_discount_percent'] . "% OFF)";
        }

        if ($this->isAjaxOrJson($request)) {
            return new JsonResponse([
                'success'                => true,
                'message'                => $msg,
                'sale_price_brl'         => $salePriceBrl,
                'sale_formatted'         => 'R$ ' . number_format($salePriceBrl, 2, ',', '.'),
                'compare_at_price_brl'   => isset($attrs['preco_original_brl']) ? (float)$attrs['preco_original_brl'] : null,
                'promo_discount_percent' => isset($attrs['promo_discount_percent']) ? (int)$attrs['promo_discount_percent'] : 0,
                'cost_price_usd'         => $finalCostUsd,
                'cost_price_brl'         => round($finalCostBrl, 2),
                'cost_formatted'         => 'R$ ' . number_format($finalCostBrl, 2, ',', '.'),
                'profit_brl'             => round($profitBrl, 2),
                'margin_percent'         => $marginPercent,
            ]);
        }

        $this->session->setFlash('success', $msg);
        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function updateCategory(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $productId = (int)$id;
        $product = $this->catalogRepo->findById($productId);
        if ($product === null) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Produto não encontrado.'], 404);
            }
            $this->session->setFlash('error', 'Produto não encontrado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $newCategory = trim((string)$request->input('category', ''));
        if ($newCategory === '') {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Categoria inválida informada.'], 400);
            }
            $this->session->setFlash('error', 'Categoria inválida informada.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $commercialCat = \DomainSystem\Plugins\domain_drop\Services\ProductMiningService::toCommercialCategory($newCategory);
        $this->catalogRepo->updateCategory($productId, $commercialCat);

        $msg = "🏷️ Categoria de '{$product->title}' alterada para '{$commercialCat}' com sucesso!";

        if ($this->isAjaxOrJson($request)) {
            return new JsonResponse([
                'success'  => true,
                'message'  => $msg,
                'category' => $commercialCat,
            ]);
        }

        $this->session->setFlash('success', $msg);
        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function updateOrigin(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $productId = (int)$id;
        $product = $this->catalogRepo->findById($productId);
        if ($product === null) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Produto não encontrado.'], 404);
            }
            $this->session->setFlash('error', 'Produto não encontrado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $origin = strtoupper(trim((string)$request->input('origin', 'GLOBAL')));
        if (!in_array($origin, ['BR', 'CN', 'GLOBAL'], true)) {
            $origin = 'GLOBAL';
        }

        $this->catalogRepo->updateOrigin($productId, $origin);

        $label = match ($origin) {
            'BR' => 'Estoque no Brasil (Nacional) 🇧🇷',
            'CN' => 'Importação Oficial AliExpress (China) 🇨🇳',
            default => 'Origem Internacional Certificada 🌐',
        };

        $badgeFlag = match ($origin) {
            'BR' => '<span>🇧🇷</span> BR',
            'CN' => '<span>🇨🇳</span> CN',
            default => '<span>🌐</span> GLOBAL',
        };

        $badgeBg = match ($origin) {
            'BR' => 'rgba(16, 185, 129, 0.9)',
            'CN' => 'rgba(59, 130, 246, 0.9)',
            default => 'rgba(100, 116, 139, 0.9)',
        };

        $msg = "📍 Procedência de '{$product->title}' alterada para {$label} com sucesso!";

        if ($this->isAjaxOrJson($request)) {
            return new JsonResponse([
                'success'    => true,
                'message'    => $msg,
                'origin'     => $origin,
                'label'      => $label,
                'badge_flag' => $badgeFlag,
                'badge_bg'   => $badgeBg,
            ]);
        }

        $this->session->setFlash('success', $msg);
        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function updateProductConfig(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $productId = (int)$id;
        $product = $this->catalogRepo->findById($productId);
        if ($product === null) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Produto não encontrado.'], 404);
            }
            $this->session->setFlash('error', 'Produto não encontrado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        // 0. Título, Subtítulo e Descrição Editáveis (SEO & Google Ads)
        $rawTitle = trim((string)$request->input('title', ''));
        $rawSubtitle = trim((string)$request->input('subtitle', ''));
        $hasDescriptionInput = $request->input('description', null) !== null;
        $rawDescriptionInput = $hasDescriptionInput ? trim((string)$request->input('description', '')) : null;
        $finalTitle = $product->title;
        if ($rawTitle !== '') {
            $finalTitle = mb_substr($rawTitle, 0, 255);
        }
        $finalDescription = $product->description;
        if ($rawDescriptionInput !== null && $rawDescriptionInput !== '') {
            $finalDescription = mb_substr($rawDescriptionInput, 0, 20000);
        }

        // 1. Processamento e higienização de Tamanhos
        $rawSizes = $request->input('sizes');
        $sizesList = [];
        if (is_array($rawSizes)) {
            $sizesList = $rawSizes;
        } elseif (is_string($rawSizes)) {
            $sizesList = explode(',', $rawSizes);
        }
        $cleanSizes = [];
        foreach ($sizesList as $s) {
            $s = trim((string)$s);
            if ($s !== '') {
                if (preg_match('/^[a-z]{1,4}$/i', $s)) {
                    $s = strtoupper($s);
                }
                if (!in_array($s, $cleanSizes, true)) {
                    $cleanSizes[] = $s;
                }
            }
        }

        // 2. Processamento e higienização de Cores
        $rawColors = $request->input('colors');
        $colorsList = [];
        if (is_array($rawColors)) {
            $colorsList = $rawColors;
        } elseif (is_string($rawColors)) {
            $colorsList = explode(',', $rawColors);
        }
        $cleanColors = [];
        foreach ($colorsList as $c) {
            $c = trim((string)$c);
            if ($c !== '') {
                $c = mb_convert_case($c, MB_CASE_TITLE, 'UTF-8');
                if (!in_array($c, $cleanColors, true)) {
                    $cleanColors[] = $c;
                }
            }
        }

        // 3. Processamento e higienização de Voltagens / Tensão Elétrica
        $rawVoltages = $request->input('voltages');
        $voltagesList = [];
        if (is_array($rawVoltages)) {
            $voltagesList = $rawVoltages;
        } elseif (is_string($rawVoltages)) {
            $voltagesList = explode(',', $rawVoltages);
        }
        $cleanVoltages = [];
        foreach ($voltagesList as $v) {
            $v = trim((string)$v);
            if ($v !== '' && !in_array($v, $cleanVoltages, true)) {
                $cleanVoltages[] = $v;
            }
        }

        // 4. Descrição Adicional / Especificações Técnicas em Markdown
        $additionalMarkdown = trim((string)$request->input('additional_markdown', ''));

        // 5. Observação de Compra / Aviso Promocional (ex: Máx. de 3 un./comprador por este preço)
        $purchaseNotice = trim((string)$request->input('purchase_notice', ''));

        // 6. Processamento de Política de Frete
        $rawFreteGratis = $request->input('frete_gratis');
        $freteGratis = ($rawFreteGratis === true || $rawFreteGratis === 1 || $rawFreteGratis === '1' || $rawFreteGratis === 'true');
        $freteTipo = trim((string)$request->input('frete_tipo', 'gratis'));
        if (!in_array($freteTipo, ['gratis', 'pago', 'expresso'], true)) {
            $freteTipo = $freteGratis ? 'gratis' : 'pago';
        }
        $freteValor = max(0.0, $this->parseCurrency($request->input('frete_valor', 0.0)));
        if ($freteTipo === 'gratis') {
            $freteGratis = true;
            $freteValor = 0.0;
        } else {
            $freteGratis = false;
            if ($freteValor <= 0.0) {
                if ($this->isAjaxOrJson($request)) {
                    return new JsonResponse(['success' => false, 'message' => 'Informe um valor maior que R$ 0,00 para frete pago/expresso.'], 422);
                }
                $this->session->setFlash('error', 'Informe um valor maior que R$ 0,00 para frete pago/expresso.');
                return Response::redirect($baseUrl . '/admin/dropship');
            }
        }

        // 6. Link oficial do Fornecedor / AliExpress
        $aliexpressUrl = trim((string)$request->input('aliexpress_url', ''));
        if ($aliexpressUrl !== '') {
            $parsedAe = parse_url($aliexpressUrl);
            $aeScheme = strtolower((string)($parsedAe['scheme'] ?? ''));
            if (!filter_var($aliexpressUrl, FILTER_VALIDATE_URL) || !in_array($aeScheme, ['http', 'https'], true)) {
                if ($this->isAjaxOrJson($request)) {
                    return new JsonResponse(['success' => false, 'message' => 'URL do fornecedor inválida. Utilize http:// ou https://.'], 422);
                }
                $this->session->setFlash('error', 'URL do fornecedor inválida. Utilize http:// ou https://.');
                return Response::redirect($baseUrl . '/admin/dropship');
            }
        }

        // 7. Atualização de atributos estruturados
        $attributes = $product->attributes;

        if ($rawSubtitle !== '') {
            $attributes['subtitle'] = mb_substr($rawSubtitle, 0, 255);
            $attributes['subtitulo'] = $attributes['subtitle'];
        } else {
            unset($attributes['subtitle'], $attributes['subtitulo']);
        }

        if (!empty($cleanSizes)) {
            $attributes['tamanhos_disponiveis'] = $cleanSizes;
            if (!isset($attributes['variation_axes']) || !is_array($attributes['variation_axes'])) {
                $attributes['variation_axes'] = [];
            }
            $attributes['variation_axes']['Tamanho'] = $cleanSizes;
        } else {
            unset($attributes['tamanhos_disponiveis']);
            if (isset($attributes['variation_axes']['Tamanho'])) {
                unset($attributes['variation_axes']['Tamanho']);
            }
            if (isset($attributes['variation_axes']['Size'])) {
                unset($attributes['variation_axes']['Size']);
            }
        }

        if (!empty($cleanColors)) {
            $attributes['cores_disponiveis'] = $cleanColors;
            if (!isset($attributes['variation_axes']) || !is_array($attributes['variation_axes'])) {
                $attributes['variation_axes'] = [];
            }
            $attributes['variation_axes']['Cor'] = $cleanColors;
        } else {
            unset($attributes['cores_disponiveis']);
            if (isset($attributes['variation_axes']['Cor'])) {
                unset($attributes['variation_axes']['Cor']);
            }
            if (isset($attributes['variation_axes']['Color'])) {
                unset($attributes['variation_axes']['Color']);
            }
        }

        if (!empty($cleanVoltages)) {
            $attributes['voltagens_disponiveis'] = $cleanVoltages;
            if (!isset($attributes['variation_axes']) || !is_array($attributes['variation_axes'])) {
                $attributes['variation_axes'] = [];
            }
            $attributes['variation_axes']['Voltagem'] = $cleanVoltages;
        } else {
            unset($attributes['voltagens_disponiveis']);
            if (isset($attributes['variation_axes']['Voltagem'])) {
                unset($attributes['variation_axes']['Voltagem']);
            }
            if (isset($attributes['variation_axes']['Voltage'])) {
                unset($attributes['variation_axes']['Voltage']);
            }
            if (isset($attributes['variation_axes']['Tensão'])) {
                unset($attributes['variation_axes']['Tensão']);
            }
        }

        if ($additionalMarkdown !== '') {
            $attributes['additional_markdown'] = $additionalMarkdown;
        } else {
            unset($attributes['additional_markdown']);
            unset($attributes['specifications_markdown']);
        }

        if ($purchaseNotice !== '') {
            $attributes['purchase_notice'] = $purchaseNotice;
        } else {
            unset($attributes['purchase_notice']);
            unset($attributes['observacao_compra']);
        }

        if (empty($attributes['variation_axes'])) {
            unset($attributes['variation_axes']);
        }

        $attributes['frete_gratis'] = $freteGratis;
        $attributes['frete_tipo'] = $freteTipo;
        $attributes['frete_valor'] = $freteValor;

        // 7.1 Local de Envio (Brasil / China) e Prazo de Entrega Editável (ex.: "17 de Dez até 29 de Dez")
        $rawShipFrom = strtoupper(trim((string)$request->input('ship_from', '')));
        if (in_array($rawShipFrom, ['BR', 'CN', 'UNKNOWN'], true)) {
            $attributes['ship_from'] = $rawShipFrom;
            $attributes['origem_brasil'] = ($rawShipFrom === 'BR');
            $attributes['origem_china'] = ($rawShipFrom === 'CN');
        }

        $rawDeliveryEstimate = $request->input('delivery_estimate');
        if ($rawDeliveryEstimate !== null) {
            $cleanDelivery = mb_substr(trim(strip_tags((string)$rawDeliveryEstimate)), 0, 120);
            if ($cleanDelivery !== '') {
                $attributes['delivery_estimate'] = $cleanDelivery;
            } else {
                unset($attributes['delivery_estimate']);
            }
        }

        if ($aliexpressUrl !== '') {
            $attributes['aliexpress_url'] = $aliexpressUrl;
        }

        // 8. Reconstituição da Matriz SKU (Product Variants Matrix)
        $voltageMatrix = !empty($cleanVoltages) ? $cleanVoltages : [null];
        $colorMatrix = !empty($cleanColors) ? $cleanColors : [null];
        $sizeMatrix = !empty($cleanSizes) ? $cleanSizes : [null];

        $existingVariants = $product->getVariants();
        $existingMap = [];
        $usedSkuIds = [];
        foreach ($existingVariants as $ev) {
            $usedSkuIds[] = $ev->skuId;
            $v = $ev->options['Voltagem'] ?? ($ev->options['voltagem'] ?? ($ev->options['Voltage'] ?? ($ev->options['Tensão'] ?? '')));
            $c = $ev->options['Cor'] ?? ($ev->options['cor'] ?? ($ev->options['Color'] ?? ''));
            $s = $ev->options['Tamanho'] ?? ($ev->options['tamanho'] ?? ($ev->options['Size'] ?? ''));
            $key = mb_strtolower(trim((string)$v)) . '|' . mb_strtolower(trim((string)$c)) . '|' . mb_strtolower(trim((string)$s));
            $existingMap[$key] = $ev;
        }

        $newVariants = [];
        $counter = 1;
        foreach ($voltageMatrix as $vVal) {
            foreach ($colorMatrix as $cVal) {
                foreach ($sizeMatrix as $sVal) {
                    $options = [];
                    if ($vVal !== null && $vVal !== '') {
                        $options['Voltagem'] = $vVal;
                    }
                    if ($cVal !== null && $cVal !== '') {
                        $options['Cor'] = $cVal;
                    }
                    if ($sVal !== null && $sVal !== '') {
                        $options['Tamanho'] = $sVal;
                    }
                    if (empty($options)) {
                        continue;
                    }

                    $lookupKey = mb_strtolower(trim((string)$vVal)) . '|' . mb_strtolower(trim((string)$cVal)) . '|' . mb_strtolower(trim((string)$sVal));
                    $match = $existingMap[$lookupKey] ?? null;

                    if ($match) {
                        $skuId = $match->skuId;
                    } else {
                        do {
                            $candidate = 'sku_' . $product->aliexpressId . '_' . $counter++;
                        } while (in_array($candidate, $usedSkuIds, true));
                        $skuId = $candidate;
                    }
                    $usedSkuIds[] = $skuId;
                    $skuAttr = $match ? $match->skuAttr : '';
                    $priceBrl = $match ? $match->priceBrl : $product->salePriceBrl;
                    $costUsd = $match ? $match->costPriceUsd : $product->costPriceUsd;
                    $imgUrl = $match ? $match->imageUrl : $product->mainImageUrl;
                    $stock = $match ? $match->stock : 100;
                    $ean = $match ? $match->eanCode : '';

                    $newVariants[] = [
                        'sku_id'         => $skuId,
                        'sku_attr'       => $skuAttr,
                        'options'        => $options,
                        'price_brl'      => $priceBrl,
                        'cost_price_usd' => $costUsd,
                        'image_url'      => $imgUrl,
                        'stock'          => $stock,
                        'ean_code'       => $ean,
                    ];
                    $counter++;
                }
            }
        }

        $recalculatedSaleBrl = $product->salePriceBrl;
        $recalculatedCostUsd = $product->costPriceUsd;
        if (!empty($newVariants)) {
            $attributes['variants'] = $newVariants;
            $minVarPrice = null;
            $minVarCostUsd = null;
            foreach ($newVariants as $nv) {
                $vp = (float)($nv['price_brl'] ?? 0.0);
                if ($vp > 0.0 && ($minVarPrice === null || $vp < $minVarPrice)) {
                    $minVarPrice = $vp;
                    $minVarCostUsd = (float)($nv['cost_price_usd'] ?? $product->costPriceUsd);
                }
            }
            if ($minVarPrice !== null && $minVarPrice > 0.0) {
                $recalculatedSaleBrl = round($minVarPrice, 2);
                if ($minVarCostUsd !== null && $minVarCostUsd > 0.0) {
                    $recalculatedCostUsd = round($minVarCostUsd, 2);
                }
            }
        } else {
            unset($attributes['variants']);
        }

        if (!isset($attributes['manual_overrides']) || !is_array($attributes['manual_overrides'])) {
            $attributes['manual_overrides'] = [];
        }
        $overrideNow = date('Y-m-d H:i:s');
        $attributes['manual_overrides']['config'] = $overrideNow;
        if ($finalTitle !== $product->title) {
            $attributes['manual_overrides']['title'] = $overrideNow;
        }
        if ($finalDescription !== $product->description) {
            $attributes['manual_overrides']['description'] = $overrideNow;
        }

        $updatedProduct = new DropshipProductDto(
            aliexpressId: $product->aliexpressId,
            title: $finalTitle,
            slug: $product->slug,
            costPriceUsd: $recalculatedCostUsd,
            salePriceBrl: $recalculatedSaleBrl,
            mainImageUrl: $product->mainImageUrl,
            images: $product->images,
            category: $product->category,
            description: $finalDescription,
            rating: $product->rating,
            ordersCount: $product->ordersCount,
            attributes: $attributes,
            status: $product->status,
            id: $product->id
        );

        $this->catalogRepo->save($updatedProduct);

        $msg = "⚙️ Configurações, título e variações de '{$finalTitle}' atualizadas com sucesso! " .
               (count($cleanVoltages) > 0 ? "Voltagem: " . implode(', ', $cleanVoltages) . ". " : "") .
               (count($cleanSizes) > 0 ? "Tamanhos: " . implode(', ', $cleanSizes) . ". " : "") .
               (count($cleanColors) > 0 ? "Cores: " . implode(', ', $cleanColors) . ". " : "") .
               "Frete: " . ($freteGratis ? 'Grátis' : 'R$ ' . number_format($freteValor, 2, ',', '.')) . ".";

        if ($this->isAjaxOrJson($request)) {
            return new JsonResponse([
                'success'             => true,
                'message'             => $msg,
                'product_id'          => $productId,
                'title'               => $finalTitle,
                'subtitle'            => $attributes['subtitle'] ?? '',
                'description'         => $finalDescription,
                'sizes'               => $cleanSizes,
                'colors'              => $cleanColors,
                'voltages'            => $cleanVoltages,
                'additional_markdown' => $additionalMarkdown,
                'purchase_notice'     => $purchaseNotice,
                'variants_count'      => count($newVariants),
                'frete_gratis'        => $freteGratis,
                'frete_tipo'          => $freteTipo,
                'frete_valor'         => $freteValor,
                'frete_formatted'     => $freteGratis ? 'Frete Grátis' : 'R$ ' . number_format($freteValor, 2, ',', '.'),
                'ship_from'           => (string)($attributes['ship_from'] ?? ''),
                'delivery_estimate'   => (string)($attributes['delivery_estimate'] ?? ''),
                'aliexpress_url'      => $attributes['aliexpress_url'] ?? '',
            ]);
        }

        $this->session->setFlash('success', $msg);
        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function updateVisibilityTtl(Request $request, string $id): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
        }

        $productId = (int)$id;
        $ttlValue = (int)$request->input('ttl_value', 0);
        $ttlUnit = (string)$request->input('ttl_unit', 'none');

        $svc = $this->expiryService ?? new \DomainSystem\Plugins\domain_drop\Services\ProductVisibilityExpiryService(
            $this->catalogRepo,
            $this->apiClient
        );
        $res = $svc->setProductTtl($productId, $ttlValue, $ttlUnit);

        return new JsonResponse($res, $res['success'] ? 200 : 404);
    }

    public function revalidateProduct(Request $request, string $id): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
        }

        $productId = (int)$id;
        $svc = $this->expiryService ?? new \DomainSystem\Plugins\domain_drop\Services\ProductVisibilityExpiryService(
            $this->catalogRepo,
            $this->apiClient
        );
        $res = $svc->revalidateAndRepublish($productId);

        return new JsonResponse($res, $res['success'] ? 200 : 422);
    }

    public function toggleFlashDeal(Request $request, string $id): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
        }

        $productId = (int)$id;
        $activeRaw = strtolower(trim((string)$request->input('active', '1')));
        $active = !in_array($activeRaw, ['0', 'false', 'off', 'no'], true);
        $durationHours = max(1, min(168, (int)$request->input('hours', 24)));

        $svc = new \DomainSystem\Plugins\domain_drop\Services\FlashDealService($this->catalogRepo);
        $res = $svc->setFlashDeal($productId, $active, $durationHours);

        return new JsonResponse($res, !empty($res['success']) ? 200 : 422);
    }

    public function updateStatus(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $productId = (int)$id;
        $product = $this->catalogRepo->findById($productId);
        if ($product === null) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Produto não encontrado.'], 404);
            }
            $this->session->setFlash('error', 'Produto não encontrado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $targetStatus = strtolower(trim((string)$request->input('status', 'published')));
        if (!in_array($targetStatus, ['published', 'draft', 'quarantine', 'review'], true)) {
            $targetStatus = 'published';
        }

        $normalizedStatus = ($targetStatus === 'quarantine' || $targetStatus === 'review') ? 'draft' : $targetStatus;
        $this->catalogRepo->updateStatus($productId, $normalizedStatus);

        $isLive = ($normalizedStatus === 'published');
        if ($this->events !== null) {
            try {
                $this->events->dispatch($isLive ? 'domain_drop.product.available' : 'domain_drop.product.unavailable', [
                    'product_id'    => $productId,
                    'aliexpress_id' => (string)$product->aliexpressId,
                    'slug'          => (string)$product->slug,
                    'reason'        => $isLive ? 'published' : 'hidden_by_admin',
                    'source'        => 'admin',
                ]);
            } catch (\Throwable) {
            }
        }
        $msg = $isLive
            ? "✅ Produto '{$product->title}' carregado e ativo para venda no site!"
            : "⏳ Produto '{$product->title}' movido para Quarentena/Revisão (oculto da vitrine).";

        if ($this->isAjaxOrJson($request)) {
            return new JsonResponse([
                'success' => true,
                'message' => $msg,
                'status'  => $normalizedStatus,
                'is_live' => $isLive,
                'id'      => $productId,
            ]);
        }

        $this->session->setFlash('success', $msg);
        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function batchStatus(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $rawIds = $request->input('ids');
        $ids = [];
        if (is_array($rawIds)) {
            $ids = array_values(array_filter(array_map('intval', $rawIds), fn($v) => $v > 0));
        } elseif (is_string($rawIds)) {
            $ids = array_values(array_filter(array_map('intval', explode(',', $rawIds)), fn($v) => $v > 0));
        }

        if (empty($ids)) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Nenhum produto selecionado.'], 400);
            }
            $this->session->setFlash('warning', 'Nenhum produto selecionado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $action = strtolower(trim((string)$request->input('action', 'publish')));
        $targetStatus = in_array($action, ['unpublish', 'draft', 'quarantine', 'review'], true) ? 'draft' : 'published';

        $updatedCount = $this->catalogRepo->batchUpdateStatus($ids, $targetStatus);

        $isLive = ($targetStatus === 'published');
        if ($this->events !== null && $updatedCount > 0) {
            foreach ($ids as $pid) {
                try {
                    $this->events->dispatch($isLive ? 'domain_drop.product.available' : 'domain_drop.product.unavailable', [
                        'product_id' => $pid,
                        'reason'     => $isLive ? 'published' : 'hidden_by_admin_batch',
                        'source'     => 'admin_batch',
                    ]);
                } catch (\Throwable) {
                }
            }
        }
        $msg = $isLive
            ? "🚀 {$updatedCount} produtos foram carregados com sucesso e já estão no ar no site!"
            : "⏸️ {$updatedCount} produtos foram movidos para Quarentena / Revisão (ocultos da vitrine).";

        if ($this->isAjaxOrJson($request)) {
            return new JsonResponse([
                'success'       => true,
                'message'       => $msg,
                'updated_count' => $updatedCount,
                'status'        => $targetStatus,
                'is_live'       => $isLive,
                'ids'           => $ids,
            ]);
        }

        $this->session->setFlash('success', $msg);
        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function batchDelete(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $rawIds = $request->input('ids');
        $ids = [];
        if (is_array($rawIds)) {
            $ids = array_values(array_filter(array_map('intval', $rawIds), fn($v) => $v > 0));
        } elseif (is_string($rawIds)) {
            $ids = array_values(array_filter(array_map('intval', explode(',', $rawIds)), fn($v) => $v > 0));
        }

        if (empty($ids)) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Nenhum produto selecionado para exclusão.'], 400);
            }
            $this->session->setFlash('warning', 'Nenhum produto selecionado para exclusão.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $aeIdsToBlock = [];
        foreach ($ids as $delId) {
            $found = $this->catalogRepo->findById($delId);
            if ($found !== null && trim((string)$found->aliexpressId) !== '') {
                $aeIdsToBlock[] = (string)$found->aliexpressId;
            }
        }
        $deletedCount = $this->catalogRepo->batchDelete($ids, preserveOrdered: true);
        if ($deletedCount > 0 && $aeIdsToBlock !== []) {
            (new \DomainSystem\Plugins\domain_drop\Services\DeletedProductBlocklist())->blockMany($aeIdsToBlock);
        }
        $msg = "🗑️ {$deletedCount} produtos foram excluídos do catálogo com sucesso!";

        if ($this->isAjaxOrJson($request)) {
            return new JsonResponse([
                'success'       => true,
                'message'       => $msg,
                'deleted_count' => $deletedCount,
                'ids'           => $ids,
            ]);
        }

        $this->session->setFlash('success', $msg);
        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function toggleDailyCycle(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            if ($this->isAjaxOrJson($request)) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $config = $this->loadConfig();
        $current = !empty($config['auto_sync_enabled'] ?? true);
        $newStatus = !$current;
        $config['auto_sync_enabled'] = $newStatus;
        $this->saveConfig($config);

        $statusLabel = $newStatus ? 'ativada' : 'pausada / desabilitada';
        $msg = "⚡ Rotação Automática de 24h foi {$statusLabel} com sucesso!";

        if ($this->isAjaxOrJson($request)) {
            return new JsonResponse([
                'success'           => true,
                'message'           => $msg,
                'auto_sync_enabled' => $newStatus,
                'status_label'      => $statusLabel,
            ]);
        }

        $this->session->setFlash('success', $msg);
        return Response::redirect($baseUrl . '/admin/dropship');
    }

    private function isAjaxOrJson(Request $request): bool
    {
        $serverAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
        $serverFetch = !empty($_SERVER['HTTP_SEC_FETCH_DEST']) && $_SERVER['HTTP_SEC_FETCH_DEST'] === 'empty';
        $serverAccept = !empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json');
        $reqIsAjax = method_exists($request, 'isAjax') && $request->isAjax();
        $hasHeader = method_exists($request, 'header');

        return $serverAjax
            || $serverFetch
            || $serverAccept
            || $reqIsAjax
            || (bool)$request->input('ajax', false)
            || ($hasHeader && str_contains((string)$request->header('Accept', ''), 'application/json'))
            || ($hasHeader && strtolower((string)$request->header('X-Requested-With', '')) === 'xmlhttprequest')
            || ($hasHeader && (string)$request->header('Sec-Fetch-Dest', '') === 'empty');
    }

    private function parseCurrency(mixed $value): float
    {
        return \DomainSystem\Plugins\domain_drop\Helpers\LocalePriceParser::parse($value);
    }

    public function runDailyCycle(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            if ($this->isAjaxOrJson($request)) {
                return new Response(json_encode(['success' => false, 'error' => 'Token CSRF inválido']), 403, ['Content-Type' => 'application/json']);
            }
            $this->session->setFlash('error', 'Token de segurança expirado. Tente novamente.');
            return new Response('', 302, ['Location' => $baseUrl . '/admin/dropship']);
        }

        try {
            $itemsPerCategory = max(1, min(20, (int)$request->input('items_per_category', 10)));
            $warehouseOrigin = strtoupper(trim((string)$request->input('warehouse_origin', 'ALL')));
            if (!in_array($warehouseOrigin, ['ALL', 'BR', 'CN'], true)) {
                $warehouseOrigin = 'ALL';
            }
            $result = $this->miningService->runDailyAutomatedRotation($itemsPerCategory, $warehouseOrigin);
            $cycleInfo = $this->miningService->getDailyCycleInfo();

            if ($this->isAjaxOrJson($request)) {
                return new Response(json_encode([
                    'success' => true,
                    'message' => "Ciclo diário 24h finalizado com sucesso! Total minerado: {$result['total_mined']} produtos.",
                    'result'  => $result,
                    'cycle'   => $cycleInfo,
                ]), 200, ['Content-Type' => 'application/json']);
            }

            $this->session->setFlash('success', "Ciclo diário 24h concluído com sucesso! {$result['total_mined']} novos produtos minerados nas 9 categorias oficiais.");
        } catch (Throwable $e) {
            if ($this->isAjaxOrJson($request)) {
                return new Response(json_encode(['success' => false, 'error' => $e->getMessage()]), 500, ['Content-Type' => 'application/json']);
            }
            $this->session->setFlash('error', "Falha ao executar ciclo diário: " . $e->getMessage());
        }

        return new Response('', 302, ['Location' => $baseUrl . '/admin/dropship']);
    }

    public function clearCatalog(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $action = (string)$request->input('action', 'clear_all');
        try {
            if ($action === 'purge_drafts') {
                $count = $this->catalogRepo->purgeDrafts();
                $this->session->setFlash('success', "🗑️ {$count} produtos em rascunho / despublicados foram removidos do catálogo.");
            } else {
                $count = $this->catalogRepo->clearAll(preserveOrdered: true);
                $this->session->setFlash('success', "✔️ Catálogo limpo com sucesso! {$count} produtos foram removidos. (Produtos com pedidos ativos foram preservados).");
            }
        } catch (Throwable $e) {
            $this->session->setFlash('error', "Falha ao limpar catálogo: " . $e->getMessage());
        }

        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function publishDrafts(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        try {
            $count = $this->catalogRepo->publishAll();
            $this->session->setFlash('success', "📢 {$count} produtos foram publicados e ativados para venda na loja!");
        } catch (Throwable $e) {
            $this->session->setFlash('error', "Falha ao publicar rascunhos: " . $e->getMessage());
        }

        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function acquireNew(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $replaceCatalog = (bool)$request->input('replace_catalog', true);
        $itemsPerCategory = max(1, min(20, (int)$request->input('items_per_category', 10)));
        $warehouseOrigin = strtoupper(trim((string)$request->input('warehouse_origin', 'ALL')));
        if (!in_array($warehouseOrigin, ['ALL', 'BR', 'CN'], true)) {
            $warehouseOrigin = 'ALL';
        }

        try {
            $purgedCount = 0;
            if ($replaceCatalog) {
                $purgedCount = $this->catalogRepo->clearAll(preserveOrdered: true);
            }

            $result = $this->miningService->runDailyAutomatedRotation($itemsPerCategory, $warehouseOrigin);

            $autoMiningMode = strtolower(trim((string)($this->loadConfig()['auto_mining_publish_mode'] ?? 'draft')));
            if ($autoMiningMode === 'published') {
                $this->catalogRepo->publishAll();
            }

            $totalMined = (int)($result['total_mined'] ?? 0);
            $msg = $autoMiningMode === 'published'
                ? "🚀 Aquisição concluída com sucesso! {$totalMined} novos produtos oficiais ativos em venda para as próximas 24 horas."
                : "📝 Aquisição concluída! {$totalMined} novos produtos enviados para a Fila de Supervisão (Rascunho/Ocultos) aguardando sua revisão.";
            if ($purgedCount > 0) {
                $msg .= " ({$purgedCount} produtos antigos foram limpos previamente).";
            }
            $this->session->setFlash('success', $msg);
        } catch (Throwable $e) {
            $this->session->setFlash('error', "Falha ao adquirir novos produtos: " . $e->getMessage());
        }

        return Response::redirect($baseUrl . '/admin/dropship');
    }

    /**
     * Mineração Progressiva em Lote por Categoria (AJAX Step-by-Step).
     * Evita timeout 504 Gateway Time-out na Hostinger executando cada categoria em 2-4 segundos.
     */
    public function mineCategoryStep(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new Response(json_encode(['success' => false, 'error' => 'Token CSRF inválido ou expirado.']), 403, ['Content-Type' => 'application/json']);
        }

        try {
            $category = trim((string)$request->input('category', 'Eletrônicos & Gadget'));
            $itemsPerCategory = max(1, min(20, (int)$request->input('items_per_category', 10)));
            $replaceCatalog = (bool)$request->input('replace_catalog', false);
            $warehouseOrigin = strtoupper(trim((string)$request->input('warehouse_origin', 'ALL')));
            if (!in_array($warehouseOrigin, ['ALL', 'BR', 'CN'], true)) {
                $warehouseOrigin = 'ALL';
            }
            $sendToQuarantine = (bool)$request->input('quarantine', false);

            $purgedCount = 0;
            if ($replaceCatalog) {
                $purgedCount = $this->catalogRepo->clearAll(preserveOrdered: true);
            }

            // Minera apenas a categoria solicitada no entreposto selecionado
            $mined = $this->miningService->mineTrendingProducts(
                category: $category,
                limit: $itemsPerCategory,
                autoPersist: true,
                sort: 'volume_desc',
                warehouseOrigin: $warehouseOrigin
            );
            $count = count($mined);

            $autoMiningMode = strtolower(trim((string)($this->loadConfig()['auto_mining_publish_mode'] ?? 'draft')));
            if ($sendToQuarantine || $autoMiningMode !== 'published') {
                $minedIds = array_filter(array_map(fn($p) => (int)($p->id ?? 0), $mined));
                if (!empty($minedIds)) {
                    $this->catalogRepo->batchUpdateStatus($minedIds, 'draft');
                }
            } else {
                $this->catalogRepo->publishAll();
            }
            $totalCatalog = $this->catalogRepo->count();

            return new Response(json_encode([
                'success'          => true,
                'category'         => $category,
                'mined_count'      => $count,
                'quarantine'       => $sendToQuarantine,
                'purged_count'     => $purgedCount,
                'total_in_catalog' => $totalCatalog,
            ]), 200, ['Content-Type' => 'application/json']);
        } catch (Throwable $e) {
            return new Response(json_encode([
                'success' => false,
                'error'   => $e->getMessage(),
            ]), 500, ['Content-Type' => 'application/json']);
        }
    }

    /**
     * Finaliza o ciclo diário de 24 horas atualizando o timestamp de rotação.
     */
    public function finishDailyCycle(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new Response(json_encode(['success' => false, 'error' => 'Token CSRF inválido']), 403, ['Content-Type' => 'application/json']);
        }

        try {
            $now = time();
            $this->miningService->updateConfigField('last_daily_cycle_at', $now);
            $cycleInfo = $this->miningService->getDailyCycleInfo();

            return new Response(json_encode([
                'success' => true,
                'message' => 'Ciclo diário 24h finalizado com sucesso!',
                'cycle'   => $cycleInfo,
            ]), 200, ['Content-Type' => 'application/json']);
        } catch (Throwable $e) {
            return new Response(json_encode([
                'success' => false,
                'error'   => $e->getMessage(),
            ]), 500, ['Content-Type' => 'application/json']);
        }
    }

    public function customers(Request $request): ResponseInterface
    {
        return $this->getOrderController()->customers($request);
    }

    public function updateCustomerStatus(Request $request, string $id): ResponseInterface
    {
        return $this->getOrderController()->updateCustomerStatus($request, $id);
    }

    public function demandLedger(Request $request): ResponseInterface
    {
        return $this->getOrderController()->demandLedger($request);
    }

    public function archiveDemandMonth(Request $request): ResponseInterface
    {
        return $this->getOrderController()->archiveDemandMonth($request);
    }

    public function createOwnProduct(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isAjax = strtolower((string)($request->server['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || (string)$request->input('ajax', '') === '1';

        if (!$this->verifyCsrf($request)) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
            }
            $this->session->set('flash_error', 'Token de segurança inválido. Recarregue a página e tente novamente.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        try {
            $service = $this->ownInventoryService ?? new \DomainSystem\Plugins\domain_drop\Services\OwnInventoryProductService(
                catalogRepo: $this->catalogRepo,
                policy: new \DomainSystem\Plugins\domain_drop\Services\ProductFulfillmentPolicy(),
                currencyConverter: $this->currencyConverter
            );

            $input = \DomainSystem\Plugins\domain_drop\DTO\OwnProductInputDto::fromArray([
                'title'                => $request->input('title', ''),
                'category'             => $request->input('category', 'Moda, Roupas & Vestuário'),
                'cost_price_brl'       => $request->input('cost_price_brl', 0),
                'sale_price_brl'       => $request->input('sale_price_brl', 0),
                'compare_at_price_brl' => $request->input('compare_at_price_brl', 0),
                'stock_quantity'       => $request->input('stock_quantity', 1),
                'main_image_url'       => $request->input('main_image_url', ''),
                'images'               => $request->input('images', ''),
                'description'          => $request->input('description', ''),
                'free_shipping'        => $request->input('free_shipping', '0'),
                'shipping_brl'         => $request->input('shipping_brl', 0),
                'status'               => $request->input('status', 'published'),
                'seller_name'          => $request->input('seller_name', 'Estoque Próprio (Envio Nacional)'),
                'ean_code'             => $request->input('ean_code', ''),
            ]);

            $created = $service->createOwnProduct($input);
            $msg = "📦 Produto próprio \"{$created->title}\" cadastrado com sucesso (SKU {$created->aliexpressId} — Estoque: {$input->stockQuantity} un.).";

            if ($isAjax) {
                return new JsonResponse([
                    'success'    => true,
                    'message'    => $msg,
                    'product_id' => $created->id,
                    'sku'        => $created->aliexpressId,
                    'slug'       => $created->slug,
                ]);
            }

            $this->session->set('flash_success', $msg);
            return Response::redirect($baseUrl . '/admin/dropship');
        } catch (\Throwable $e) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
            }
            $this->session->set('flash_error', 'Erro ao cadastrar produto próprio: ' . $e->getMessage());
            return Response::redirect($baseUrl . '/admin/dropship');
        }
    }

    public function clearDemandMonth(Request $request): ResponseInterface
    {
        return $this->getOrderController()->clearDemandMonth($request);
    }

    public function generateSignedState(string $appSecret): string
    {
        return $this->getOAuthController()->generateSignedState($appSecret);
    }

    public function verifySignedState(string $state, string $appSecret, int $ttl = 600): bool
    {
        return $this->getOAuthController()->verifySignedState($state, $appSecret, $ttl);
    }

    private function verifyCsrf(Request $request): bool
    {
        $token = (string)$request->input('csrf_token', (string)$request->input('_csrf', (string)($request->server['HTTP_X_CSRF_TOKEN'] ?? '')));
        $expected = (string)$this->session->getCsrfToken();
        return $token !== '' && hash_equals($expected, $token);
    }

    /**
     * GET /admin/dropship/titles-queue
     * Retorna lista leve de todos os produtos com título atual e sugestão higienizada pelo motor de títulos.
     */
    public function batchTitlesQueue(Request $request): ResponseInterface
    {
        $products = $this->catalogRepo->list(['sort' => 'updated_desc'], 500, 0);
        $enricher = new \DomainSystem\Plugins\domain_drop\Services\AiProductEnricherService();
        $items = [];
        foreach ($products as $p) {
            if ($p->id === null) {
                continue;
            }
            $items[] = [
                'id'             => $p->id,
                'title'          => $p->title,
                'polished_title' => $enricher->polishTitle($p->title, $p->category),
                'category'       => $p->category,
                'status'         => $p->status,
                'slug'           => $p->slug,
            ];
        }

        return new JsonResponse([
            'success' => true,
            'total'   => count($items),
            'items'   => $items,
        ], 200);
    }

    /**
     * POST /admin/dropship/batch-titles
     * Atualiza títulos de múltiplos produtos em lote sem alterar preço, estoque, SKU ou slug.
     */
    public function batchUpdateTitles(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
        }

        $rawItems = $request->input('items');
        if (is_string($rawItems)) {
            $decoded = json_decode($rawItems, true);
            $rawItems = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($rawItems) || $rawItems === []) {
            return new JsonResponse(['success' => false, 'message' => 'Nenhum título enviado para atualização.'], 400);
        }

        $updated = 0;
        $skipped = 0;
        foreach ($rawItems as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $pid = (int)($entry['id'] ?? 0);
            $newTitle = trim((string)($entry['title'] ?? ''));
            if ($pid <= 0 || $newTitle === '') {
                $skipped++;
                continue;
            }
            $newTitle = mb_substr($newTitle, 0, 255);
            $product = $this->catalogRepo->findById($pid);
            if ($product === null || $product->title === $newTitle) {
                $skipped++;
                continue;
            }

            $attrs = $product->attributes;
            if (!isset($attrs['manual_overrides']) || !is_array($attrs['manual_overrides'])) {
                $attrs['manual_overrides'] = [];
            }
            $attrs['manual_overrides']['title'] = true;

            $updatedDto = new DropshipProductDto(
                aliexpressId: $product->aliexpressId,
                title: $newTitle,
                slug: $product->slug,
                costPriceUsd: $product->costPriceUsd,
                salePriceBrl: $product->salePriceBrl,
                mainImageUrl: $product->mainImageUrl,
                images: $product->images,
                category: $product->category,
                description: $product->description,
                rating: $product->rating,
                ordersCount: $product->ordersCount,
                attributes: $attrs,
                status: $product->status,
                id: $product->id,
                updatedAt: $product->updatedAt,
                createdAt: $product->createdAt
            );
            $this->catalogRepo->save($updatedDto);
            $updated++;
        }

        return new JsonResponse([
            'success' => true,
            'updated' => $updated,
            'skipped' => $skipped,
            'message' => $updated > 0
                ? "✅ {$updated} título(s) atualizado(s) com sucesso!"
                : 'Nenhuma alteração detectada nos títulos.',
        ], 200);
    }

    private function loadConfig(): array
    {
        $config = \DomainSystem\Plugins\domain_drop\Services\AtomicConfigStorage::read($this->configFile);
        if (!empty($config)) {
            return $config;
        }
        return [
            'app_key' => '558628',
            'app_secret' => '',
            'default_markup_percent' => 30.0,
            'min_profit_margin_brl' => 10.0,
        ];
    }

    public function saveConfig(array $config): void
    {
        $saved = \DomainSystem\Plugins\domain_drop\Services\AtomicConfigStorage::write($this->configFile, $config);
        if (!$saved) {
            $dir = dirname($this->configFile);
            @chmod($dir, 0775);
            @chmod($this->configFile, 0664);
            $saved = \DomainSystem\Plugins\domain_drop\Services\AtomicConfigStorage::write($this->configFile, $config);
        }
        if (!$saved) {
            throw new \RuntimeException("Permissão negada ao gravar '{$this->configFile}'. Verifique as permissões de escrita na pasta 'config/plugins/'.");
        }
    }
}
