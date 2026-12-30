<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\ThemeManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipOrderRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductMiningServiceInterface;
use Throwable;

/**
 * Controlador Público da Loja Virtual de Dropshipping (SRP / DIP).
 */
class DropshipFrontController
{
    /** @var callable(int): array<string, int>|null */
    private $mediaIngestTicker;
    /** @var callable(int): array<string, int>|null */
    private $notificationOutboxDrainer;

    /**
     * @param ?callable(int): array<string, int> $mediaIngestTicker
     * @param ?callable(int): array<string, int> $notificationOutboxDrainer
     */
    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalogRepo,
        private readonly ?ThemeManagerInterface $themeManager = null,
        private readonly ?ProductMiningServiceInterface $miningService = null,
        private readonly ?DropshipOrderRepositoryInterface $orderRepo = null,
        private readonly ?AliExpressApiClientInterface $apiClient = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\DemandTrackerInterface $demandTracker = null,
        private readonly ?\DomainSystem\Core\Contracts\SessionManagerInterface $session = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\DropshipCustomerRepositoryInterface $customerRepo = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Services\LocalizedProductPresenter $productPresenter = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface $trackingContainer = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Services\SupplierDispatchQueueService $dispatchQueue = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\AliExpressOrderDispatchServiceInterface $orderDispatcher = null,
        ?callable $mediaIngestTicker = null,
        ?callable $notificationOutboxDrainer = null,
        private readonly ?\DomainSystem\Core\Contracts\EventDispatcherInterface $events = null
    ) {
        $this->mediaIngestTicker = $mediaIngestTicker;
        $this->notificationOutboxDrainer = $notificationOutboxDrainer;
    }

    /**
     * Resolve a identidade do usuário da sessão atual de forma unificada:
     * 1. Cliente da loja DomainDrop (customer_id / customer_email / customer_name)
     * 2. Aluno da Academy (academy_student_id / academy_student_email / academy_student_name)
     * 3. Administrador ou usuário do sistema (user_id / user_name / user_email)
     */
    private function resolveSessionIdentity(): array
    {
        $session = $this->session;
        if ($session === null && isset($GLOBALS['app'])) {
            try {
                $session = $GLOBALS['app']->getContainer()->make(\DomainSystem\Core\Contracts\SessionManagerInterface::class);
            } catch (\Throwable $e) {}
        }

        $customerId = null;
        $customerName = null;
        $customerEmail = null;
        $userType = 'externo';

        if ($session instanceof \DomainSystem\Core\Contracts\SessionManagerInterface) {
            // 1. Cliente da Loja DomainDrop
            $cId = (int)($session->get('customer_id') ?: 0);
            $cEmail = strtolower(trim((string)($session->get('customer_email') ?: '')));
            $cName = trim((string)($session->get('customer_name') ?: ''));

            if ($cId > 0 && ($cEmail === '' || $cName === '')) {
                if ($this->customerRepo !== null) {
                    try {
                        $cust = $this->customerRepo->findById($cId);
                        if ($cust) {
                            if ($cEmail === '' && !empty($cust['email'])) {
                                $cEmail = strtolower(trim((string)$cust['email']));
                            }
                            if ($cName === '' && !empty($cust['name'])) {
                                $cName = trim((string)$cust['name']);
                            }
                        }
                    } catch (\Throwable $e) {}
                }
            }

            // 2. Aluno da Academy
            if ($cId <= 0 && $cEmail === '') {
                $cId = (int)($session->get('academy_student_id') ?: 0);
                $cEmail = strtolower(trim((string)($session->get('academy_student_email') ?: '')));
                $cName = trim((string)($session->get('academy_student_name') ?: ''));
            }

            // 3. Usuário / Administrador logado no sistema
            if ($cId <= 0 && $cEmail === '') {
                $uId = (int)($session->get('user_id') ?: 0);
                if ($uId > 0) {
                    $cId = $uId;
                    $cName = trim((string)($session->get('user_name') ?: ''));
                    $cEmail = strtolower(trim((string)($session->get('user_email') ?: $session->get('email') ?: '')));
                }
            }

            if ($cId > 0 || $cEmail !== '') {
                $customerId = $cId > 0 ? $cId : null;
                $customerName = $cName !== '' ? $cName : 'Cliente Cadastrado';
                $customerEmail = $cEmail !== '' ? $cEmail : null;
                $userType = 'cliente_logado';
            }
        }

        return [
            'id'        => $customerId,
            'name'      => $customerName,
            'email'     => $customerEmail,
            'user_type' => $userType,
            'sess_id'   => session_id() ?: null,
        ];
    }

    /**
     * Endpoint Assíncrono de Rastreamento de Demanda: POST /api/drop/track-demand
     */
    public function trackDemand(Request $request): ResponseInterface
    {
        $payload = $request->json();
        if (empty($payload) || !is_array($payload)) {
            $payload = $request->all();
        }

        if ($this->demandTracker !== null && !empty($payload)) {
            $identity = $this->resolveSessionIdentity();
            // Remove campos de identidade/conversão forjáveis do payload público
            unset($payload['customer_id'], $payload['customer_name'], $payload['customer_email'], $payload['ip_address']);
            $rawAct = strtolower(trim((string)($payload['action'] ?? ($payload['event_type'] ?? 'view_details'))));
            if (in_array($rawAct, ['conversion', 'purchase'], true)) {
                $payload['action'] = 'view_details';
                $payload['event_type'] = 'view_details';
            }
            // Automação headless (navigator.webdriver=true): registra na aba Robôs/SEO sem inflar métricas humanas
            if (!empty($payload['webdriver'])) {
                $botEvent = new \DomainSystem\Plugins\domain_drop\DTO\DemandEvent(
                    productId: trim((string)($payload['product_id'] ?? ($payload['ali_product_id'] ?? ''))),
                    productTitle: trim(mb_substr((string)($payload['title'] ?? ($payload['product_title'] ?? '')), 0, 255)),
                    categorySlug: trim(mb_substr((string)($payload['category'] ?? ($payload['category_slug'] ?? 'geral')), 0, 64)),
                    actionType: $rawAct === 'buy_click' ? 'buy_click' : 'view_details',
                    timestamp: (int)($payload['timestamp'] ?? time()),
                    sessionId: $identity['sess_id'],
                    customerId: null,
                    customerName: null,
                    customerEmail: null,
                    userType: 'bot_crawler',
                    ipAddress: \DomainSystem\Plugins\domain_drop\DTO\DemandEvent::resolveClientIp()
                );
                $this->demandTracker->recordInteraction($botEvent);
                return Response::json(['success' => true, 'tracked' => false, 'user_type' => 'bot_crawler']);
            }

            // Rejeita explicitamente payloads que sinalizam js_verified=0/false (mantendo retrocompatibilidade com clientes legados)
            $resolvedAction = in_array($rawAct, ['buy_click', 'click_buy', 'buy'], true) ? 'buy_click' : 'view_details';
            if (
                $resolvedAction === 'view_details'
                && ($identity['user_type'] ?? 'externo') !== 'cliente_logado'
                && array_key_exists('js_verified', $payload)
                && empty($payload['js_verified'])
            ) {
                return Response::json(['success' => true, 'tracked' => false, 'user_type' => 'externo', 'reason' => 'js_unverified']);
            }

            $event = \DomainSystem\Plugins\domain_drop\DTO\DemandEvent::fromArray(
                payload: $payload,
                sessionId: $identity['sess_id'],
                customerId: $identity['id'],
                customerName: $identity['name'],
                customerEmail: $identity['email'],
                ipAddress: \DomainSystem\Plugins\domain_drop\DTO\DemandEvent::resolveClientIp()
            );
            $tracked = $this->demandTracker->recordInteraction($event);
            return Response::json([
                'success'   => true,
                'tracked'   => $tracked,
                'user_type' => $event->userType,
                'identity'  => [
                    'id'    => $event->customerId,
                    'name'  => $event->customerName,
                    'email' => $event->customerEmail,
                ],
            ]);
        }

        return Response::json(['success' => false, 'message' => 'Rastreador de demanda indisponível'], 400);
    }

    /**
     * Contrato REST Oficial de Departamentos e Categorias: GET /api/drop/departments
     */
    public function getDepartments(Request $request): ResponseInterface
    {
        $registry = null;
        if (isset($GLOBALS['app'])) {
            try {
                $registry = $GLOBALS['app']->getContainer()->make(\DomainSystem\Plugins\domain_drop\Contracts\CategoryRegistryInterface::class);
            } catch (\Throwable $e) {}
        }

        if ($registry === null) {
            $registry = new \DomainSystem\Plugins\domain_drop\Services\CategoryTaxonomyService();
        }

        $visibility = new \DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontDepartmentVisibilityService($registry);
        $enabledCodes = $visibility->getEnabledDepartmentCodes();
        $list = array_values(array_map(
            fn($d) => $d->toArray(),
            array_filter(
                $registry->getAllDepartments(),
                static fn($d): bool => in_array($d->code, $enabledCodes, true)
            )
        ));
        return Response::json([
            'success'     => true,
            'departments' => $list,
        ]);
    }

    /**
     * Endpoint de Verificação ao Vivo no Clique de Compra: POST /api/drop/check-availability
     */
    public function checkAvailability(Request $request): ResponseInterface
    {
        $payload = $request->json();
        if (empty($payload) || !is_array($payload)) {
            $payload = $request->all();
        }

        $productId = (int)($payload['product_id'] ?? 0);
        $slug = trim((string)($payload['slug'] ?? ''));
        $skuId = trim((string)($payload['sku'] ?? ''));

        $product = null;
        if ($productId > 0) {
            $product = $this->catalogRepo->findById($productId);
        } elseif ($slug !== '') {
            $product = $this->catalogRepo->findBySlug($slug);
        }

        if ($product === null || $product->status !== 'published' || $product->isVisibilityExpired()) {
            if ($product !== null && $product->status === 'published' && $product->isVisibilityExpired()) {
                try {
                    (new \DomainSystem\Plugins\domain_drop\Services\ProductVisibilityExpiryService($this->catalogRepo, $this->apiClient))
                        ->sweepExpiredProducts();
                } catch (\Throwable $e) {
                }
            }
            return Response::json([
                'success'      => true,
                'available'    => false,
                'reason'       => 'not_found',
                'message'      => 'O estoque deste produto já acabou ou está em revalidação e não está disponível no momento.',
                'stock'        => 0,
                'stock_source' => 'catalog',
            ]);
        }

        if ($this->miningService !== null && method_exists($this->miningService, 'checkLiveProductAvailability')) {
            $check = $this->miningService->checkLiveProductAvailability($product, $skuId);
            return Response::json(array_merge(['success' => true], $check));
        }

        return Response::json([
            'success'      => true,
            'available'    => true,
            'reason'       => 'available',
            'message'      => 'Produto disponível para compra.',
            'stock'        => null,
            'stock_source' => 'catalog',
        ]);
    }

    /**
     * Vitrine Completa da Loja: GET /loja
     */
    public function storefront(Request $request): ResponseInterface
    {
        return $this->renderCatalogPage($request, [
            'dedicatedSection' => '',
            'pageBaseRoute'    => '/loja',
            'pageTitle'        => 'Loja Oficial - Produtos Selecionados',
        ]);
    }

    /**
     * Página Dedicada: Moda, Roupas, Lingeries, Meias-Calça, Espartilhos & Íntima Masculina:
     * GET /moda-intima (e alias GET /roupas)
     */
    public function fashionAndLingerie(Request $request): ResponseInterface
    {
        $sub = strtolower(trim((string)$request->input('sub', '')));
        $forcedCategory = match ($sub) {
            'roupas'    => 'Roupas, Bolsas & Calçados',
            'intima'    => 'Roupa Íntima & Pijamas',
            'masculina' => 'Roupa Íntima & Pijamas',
            default     => ['Roupas, Bolsas & Calçados', 'Roupa Íntima & Pijamas'],
        };

        $forcedSearch = '';
        if ($sub === 'masculina') {
            $forcedSearch = 'cueca';
        } elseif ($sub === 'meias') {
            $forcedSearch = 'meia';
        }

        $displayCategory = is_array($forcedCategory)
            ? 'Roupas, Bolsas & Calçados + Roupa Íntima & Pijamas'
            : $forcedCategory;

        return $this->renderCatalogPage($request, [
            'dedicatedSection' => 'fashion',
            'dedicatedSub'     => $sub,
            'pageBaseRoute'    => '/moda-intima',
            'pageTitle'        => 'Moda, Roupas & Moda Íntima - Loja Oficial',
            'forcedCategory'   => $forcedCategory,
            'displayCategory'  => $displayCategory,
            'forcedSearch'     => $forcedSearch,
        ]);
    }

    /**
     * Página Dedicada: Sex Shop & Bem-Estar Íntimo (+18 com Age Gate)
     * GET /sexshop
     */
    public function sexShop(Request $request): ResponseInterface
    {
        return $this->renderCatalogPage($request, [
            'dedicatedSection' => 'sexshop',
            'pageBaseRoute'    => '/sexshop',
            'pageTitle'        => 'Sex Shop & Bem-Estar Íntimo (+18) - Loja Oficial',
            'forcedCategory'   => 'Novidades & Uso Especial',
            'displayCategory'  => 'Novidades & Uso Especial',
            'forcedSearch'     => '',
        ]);
    }

    /**
     * Renderizador compartilhado da vitrine principal e das páginas dedicadas (SRP / DRY).
     *
     * @param array<string, mixed> $options
     */
    private function renderCatalogPage(Request $request, array $options): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $dedicatedSection = (string)($options['dedicatedSection'] ?? '');
        $dedicatedSub = (string)($options['dedicatedSub'] ?? '');
        $pageBaseRoute = (string)($options['pageBaseRoute'] ?? '/loja');
        $pageTitle = (string)($options['pageTitle'] ?? 'Loja Oficial - Produtos Selecionados');

        $selectedCategory = isset($options['displayCategory'])
            ? (string)$options['displayCategory']
            : trim((string)$request->input('cat', ''));
        $search = trim((string)$request->input('q', ''));
        if ($search === '' && !empty($options['forcedSearch'])) {
            $search = (string)$options['forcedSearch'];
        }

        // Metadados do Ciclo Diário de 24 Horas (somente leitura na vitrine; execução via CLI dropship:cycle ou Admin)
        $cycleInfo = $this->miningService ? $this->miningService->getDailyCycleInfo() : [
            'formatted_remaining' => '24:00:00',
            'seconds_remaining'   => 86400,
            'is_due'              => false,
            'auto_sync_enabled'   => true,
        ];

        $sort = trim((string)$request->input('sort', ''));
        $page = max(1, (int)$request->input('page', 1));
        $perPage = 24; // 24 produtos por página (grade equilibrada para 2, 3 e 4 colunas com HTML ~2x mais leve no mobile)

        $deptVisibility = new \DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontDepartmentVisibilityService();
        $criteria = ['status' => 'published'];
        if (isset($options['forcedCategory'])) {
            $criteria['category'] = $options['forcedCategory'];
        } elseif ($selectedCategory !== '') {
            $criteria['category'] = $selectedCategory;
        } elseif ($deptVisibility->shouldFilterCatalogProducts()) {
            $enabledCategories = $deptVisibility->getEnabledCategoryNames();
            if ($enabledCategories !== []) {
                $criteria['category'] = $enabledCategories;
            }
        }
        if ($search !== '') {
            $criteria['search'] = $search;
        }
        if ($sort !== '') {
            $criteria['sort'] = $sort;
        }

        // Auto-oculta produtos cuja validade de vitrine expirou ANTES de calcular count/paginação
        try {
            (new \DomainSystem\Plugins\domain_drop\Services\ProductVisibilityExpiryService($this->catalogRepo, $this->apiClient))
                ->sweepExpiredProducts();
        } catch (\Throwable $e) {
        }

        $totalCount = $this->catalogRepo->count($criteria);

        // Se uma busca na vitrine geral com categoria restrita não encontrou nada, expande para busca global na loja
        if ($totalCount === 0 && $dedicatedSection === '' && $selectedCategory !== '' && $search !== '') {
            $fallbackCriteria = $criteria;
            unset($fallbackCriteria['category']);
            $fallbackCount = $this->catalogRepo->count($fallbackCriteria);
            if ($fallbackCount > 0) {
                $criteria = $fallbackCriteria;
                $totalCount = $fallbackCount;
                $selectedCategory = ''; // Expande visualmente para exibir o resultado global
            }
        }

        $totalPages = max(1, (int)ceil($totalCount / $perPage));
        if ($page > $totalPages && $totalCount > 0) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $products = $this->catalogRepo->list($criteria, $perPage, $offset);
        $categories = $this->catalogRepo->getCategories();

        // Resposta ultra-rápida de AJAX para o Palco Dinâmico (Sem recarregar página nem pular para cima!)
        $isAjaxFront = ($request->input('ajax') === '1')
            || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (method_exists($request, 'isAjax') && $request->isAjax())
            || (method_exists($request, 'header') && strtolower((string)$request->header('X-Requested-With', '')) === 'xmlhttprequest');

        $formatMoney = $this->productPresenter !== null
            ? fn (float $brl): string => $this->productPresenter->formatMoney($brl)
            : static fn (float $brl): string => 'R$ ' . number_format($brl, 2, ',', '.');

        if ($this->productPresenter !== null && is_array($products)) {
            $products = array_map(
                fn ($item) => $item instanceof \DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto
                    ? $this->productPresenter->presentDto($item)
                    : $item,
                $products
            );
        }

        if ($isAjaxFront) {
            ob_start();
            include dirname(__DIR__) . '/views/front/stage.php';
            $stageHtml = ob_get_clean();

            return new Response(json_encode([
                'success'          => true,
                'totalCount'       => $totalCount,
                'count'            => count($products),
                'page'             => $page,
                'totalPages'       => $totalPages,
                'selectedCategory' => $selectedCategory,
                'search'           => $search,
                'sort'             => $sort,
                'html'             => $stageHtml ?: '',
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        }

        $catalogHeading = $dedicatedSection !== ''
            ? $dedicatedSection
            : ($selectedCategory !== '' ? $selectedCategory : 'Loja Oficial RachidD.com');
        if ($selectedCategory !== '' && $dedicatedSection === '') {
            $pageTitle = $selectedCategory . ' — Loja Oficial RachidD.com';
        }
        $catalogDescription = $dedicatedSub !== ''
            ? $dedicatedSub
            : ($selectedCategory !== ''
                ? "Confira ofertas selecionadas em {$selectedCategory} na RachidD.com com curadoria especializada, envio rastreado e compra protegida."
                : 'Loja online RachidD.com com curadoria especializada de produtos físicos no Brasil e exterior, envio rastreado e garantia de entrega.');

        $this->applyCatalogSeoMetadata(
            $pageTitle,
            $catalogDescription,
            $baseUrl,
            $pageBaseRoute,
            $selectedCategory,
            $page
        );

        ob_start();
        include dirname(__DIR__) . '/views/front/storefront.php';
        $content = (string)ob_get_clean();

        return $this->wrapWithThemeOrRaw($content, $pageTitle);
    }

    /**
     * Página Dedicada do Produto: GET /produto/{slug}
     */
    public function singleProduct(Request $request, string $slug): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $rawSlug = trim($slug);
        $cleanSlug = trim(urldecode($slug));

        // 1. Tenta buscar por ID numérico ou pelo slug amigável do produto
        $product = null;
        if (is_numeric($cleanSlug)) {
            $product = $this->catalogRepo->findById((int)$cleanSlug);
        } else {
            $product = $this->catalogRepo->findBySlug($cleanSlug);
            if (!$product && $rawSlug !== $cleanSlug) {
                $product = $this->catalogRepo->findBySlug($rawSlug);
            }
        }

        // 2. Tenta por ID original do AliExpress se fornecido na URL
        if (!$product && strlen($cleanSlug) >= 10) {
            $product = $this->catalogRepo->findByAliExpressId($cleanSlug);
        }

        // 3. Se ainda não encontrado no banco (ex: produto minerado dinâmico ou do catálogo curado), busca e auto-persiste
        if (!$product) {
            $product = $this->resolveAndPersistMinedProduct($cleanSlug);
        }

        if (!$product || !in_array((string)$product->status, ['published', 'active'], true) || $product->isVisibilityExpired()) {
            if ($product !== null && in_array((string)$product->status, ['published', 'active'], true) && $product->isVisibilityExpired()) {
                try {
                    (new \DomainSystem\Plugins\domain_drop\Services\ProductVisibilityExpiryService($this->catalogRepo, $this->apiClient))
                        ->sweepExpiredProducts();
                } catch (\Throwable $e) {
                }
            }
            return $this->render404ProductNotFound($baseUrl);
        }

        // Redireciona 301 acessos por ID numérico ou AliExpress ID para o slug canônico (evita conteúdo duplicado)
        $canonicalSlug = trim((string)$product->slug, '/');
        if ($canonicalSlug !== '' && $cleanSlug !== $canonicalSlug) {
            return Response::redirect($baseUrl . '/produto/' . rawurlencode($canonicalSlug), 301);
        }

        // Rastreamento Server-Side Garantido de 'Ver Detalhes' (clientes logados e bots conhecidos)
        $serverDemandTracked = $this->recordDemandForProduct($product, 'view_details');

        $checkoutUrl = $baseUrl . '/checkout/produto/' . (int)$product->id;

        // Busca ofertas alternativas / outros vendedores (estilo AliExpress, Amazon, Shopee)
        $similarOffers = $this->catalogRepo->findSimilarOffers(
            excludeId: (int)$product->id,
            category: (string)$product->category,
            title: (string)$product->title,
            limit: 4,
            targetPrice: (float)$product->salePriceBrl
        );

        $csrfToken = $this->session !== null ? (string)$this->session->getCsrfToken() : '';

        // Apresentação internacionalizada via DI (sem mutar o DTO original; fallback seguro para idioma-base)
        if ($this->productPresenter !== null) {
            $product = $this->productPresenter->presentDto($product);
            if (is_array($similarOffers)) {
                $similarOffers = array_map(
                    fn ($sim) => $sim instanceof \DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto
                        ? $this->productPresenter->presentDto($sim)
                        : $sim,
                    $similarOffers
                );
            }
        }

        $formatMoney = $this->productPresenter !== null
            ? fn (float $brl): string => $this->productPresenter->formatMoney($brl)
            : static fn (float $brl): string => 'R$ ' . number_format($brl, 2, ',', '.');

        ob_start();
        include dirname(__DIR__) . '/views/front/product.php';
        $content = (string)ob_get_clean();

        $this->applyProductSeoMetadata($product, $baseUrl);

        return $this->wrapWithThemeOrRaw($content, $product->title . ' - Loja Oficial');
    }

    /**
     * Publica uma avaliação real de cliente na página do produto: POST /produto/{slug}/avaliar
     */
    public function submitReview(Request $request, string $slug): ResponseInterface
    {
        $token = (string)($request->input('csrf_token') ?? ($request->server['HTTP_X_CSRF_TOKEN'] ?? ''));
        $expected = $this->session !== null ? (string)$this->session->getCsrfToken() : '';
        if ($expected === '' || $token === '' || !hash_equals($expected, $token)) {
            return Response::json(['success' => false, 'message' => 'Token de segurança inválido. Recarregue a página.'], 403);
        }

        $cleanSlug = trim(urldecode($slug));
        $product = ctype_digit($cleanSlug)
            ? $this->catalogRepo->findById((int)$cleanSlug)
            : $this->catalogRepo->findBySlug($cleanSlug);

        if ($product === null || $product->id === null) {
            return Response::json(['success' => false, 'message' => 'Produto não encontrado.'], 404);
        }

        $author = (string)$request->input('author', '');
        $rating = (int)$request->input('rating', 5);
        $comment = (string)$request->input('comment', '');

        // Verifica se o cliente logado comprou este produto na loja para conceder selo real de Compra Verificada
        $verifiedPurchase = false;
        if ($this->session !== null && $this->orderRepo !== null) {
            $custEmail = strtolower(trim((string)($this->session->get('customer_email', '') ?: $this->session->get('user_email', ''))));
            if ($custEmail !== '') {
                try {
                    foreach ($this->orderRepo->findByCustomerEmail($custEmail, 50) as $ord) {
                        $ordStatus = strtolower((string)($ord['status'] ?? ''));
                        $matchesAe = ((string)($ord['aliexpress_product_id'] ?? '') !== '' && (string)$ord['aliexpress_product_id'] === $product->aliexpressId);
                        $matchesSlug = ((string)($ord['product_slug'] ?? '') !== '' && (string)$ord['product_slug'] === $product->slug);
                        if (in_array($ordStatus, ['paid', 'shipped', 'delivered'], true) && ($matchesAe || $matchesSlug)) {
                            $verifiedPurchase = true;
                            break;
                        }
                    }
                } catch (Throwable $e) {
                }
            }
        }

        $svc = new \DomainSystem\Plugins\domain_drop\Services\ProductReviewService($this->catalogRepo);
        $res = $svc->addReview($product->id, $author, $rating, $comment, $verifiedPurchase, 'Brasil');

        return Response::json($res, $res['success'] ? 200 : 422);
    }

    /**
     * Injeta Rich Snippets (Product + BreadcrumbList JSON-LD) e Social Card (WhatsApp/OpenGraph)
     * no motor de SEO sem acoplamento rígido caso o plugin `seo` esteja desativado.
     */
    private function applyProductSeoMetadata(object $product, string $baseUrl): void
    {
        try {
            if (!isset($GLOBALS['app'])) {
                return;
            }
            $container = $GLOBALS['app']->getContainer();
            $seoContract = \DomainSystem\Plugins\seo\Contracts\SeoManagerInterface::class;
            if (!interface_exists($seoContract) || !$container->has($seoContract)) {
                return;
            }

            $seo = $container->make($seoContract);
            $title = trim((string)($product->title ?? ''));
            $sanitizedDesc = \DomainSystem\Plugins\domain_drop\Services\Storefront\MerchantFeedItemBuilder::sanitizeDescription(
                (string)($product->description ?? ''),
                $title,
                (string)($product->category ?? '')
            );
            $description = mb_substr($sanitizedDesc !== '' ? $sanitizedDesc : $title, 0, 160);
            $slug = trim((string)($product->slug ?? ''), '/');
            $absBase = $baseUrl;
            if (!str_starts_with($absBase, 'http://') && !str_starts_with($absBase, 'https://')) {
                if (defined('APP_URL') && (str_starts_with((string)APP_URL, 'http://') || str_starts_with((string)APP_URL, 'https://'))) {
                    $absBase = rtrim((string)APP_URL, '/') . $baseUrl;
                } else {
                    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $rawHost = (string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? ''));
                    if ($rawHost !== '' && preg_match('/^[a-zA-Z0-9.-]+(?::\d{1,5})?$/', $rawHost)) {
                        $absBase = $scheme . '://' . $rawHost . $baseUrl;
                    }
                }
            }
            $absBase = rtrim($absBase, '/');
            $productUrl = $slug !== '' ? ($absBase . '/produto/' . rawurlencode($slug)) : '';
            $images = is_array($product->images ?? null) ? array_values(array_filter(array_map('strval', $product->images))) : [];
            $primaryImage = $images[0] ?? (string)($product->mainImageUrl ?? '');
            $price = (float)($product->salePriceBrl ?? 0.0);
            $sku = trim((string)($product->aliexpressId ?? ''));
            if ($sku === '') {
                $sku = (string)($product->id ?? '');
            }

            if ($title !== '') {
                $seo->setTitle($title . ' - Loja Oficial');
            }
            if ($description !== '') {
                $seo->setDescription($description);
            }
            if ($productUrl !== '') {
                $seo->setCanonical($productUrl);
            }

            if (method_exists($seo, 'setSocialCard')) {
                $seo->setSocialCard([
                    'type'        => 'product',
                    'title'       => $title,
                    'description' => $description,
                    'image'       => $primaryImage,
                    'image_alt'   => $title,
                    'site_name'   => 'RachidD.com',
                    'url'         => $productUrl,
                    'price'       => $price,
                    'currency'    => 'BRL',
                ]);
            }

            $schemaContract = \DomainSystem\Plugins\seo\Contracts\StructuredDataBuilderInterface::class;
            if (method_exists($seo, 'addJsonLd') && interface_exists($schemaContract) && $container->has($schemaContract)) {
                $builder = $container->make($schemaContract);

                $sellerInfo = method_exists($product, 'getSellerInfo') ? $product->getSellerInfo() : [];
                $brandName = trim((string)($product->attributes['brand'] ?? ''));
                if ($brandName === '') {
                    $realStore = trim((string)($sellerInfo['real_store_name'] ?? ''));
                    $brandName = $realStore !== '' ? $realStore : 'RachidD';
                }

                $gtinCode = method_exists($product, 'getEanCode') ? trim((string)$product->getEanCode()) : '';
                $isBrazil = !empty($sellerInfo['is_brazil'])
                    || strtoupper(trim((string)($product->attributes['ship_from'] ?? ''))) === 'BR'
                    || str_starts_with(strtoupper(trim((string)$product->aliexpressId)), 'OWN_');
                $freteTipo = strtolower(trim((string)($product->attributes['frete_tipo'] ?? '')));
                $shipValPt = max(0.0, (float)($product->attributes['frete_valor'] ?? 0.0));
                if ($shipValPt > 0.0) {
                    $shippingRate = $shipValPt;
                } elseif (array_key_exists('frete_gratis', $product->attributes)) {
                    $shippingRate = !empty($product->attributes['frete_gratis']) ? 0.0 : $shipValPt;
                } elseif (in_array($freteTipo, ['pago', 'expresso'], true)) {
                    $shippingRate = max(0.0, (float)($product->attributes['shipping_brl'] ?? 0.0));
                } else {
                    $freeShipping = !isset($product->attributes['free_shipping']) || (bool)$product->attributes['free_shipping'];
                    $shippingRate = $freeShipping ? 0.0 : max(0.0, (float)($product->attributes['shipping_brl'] ?? 0.0));
                }

                // Avaliações reais gravadas localmente (nunca fabricar avaliações falsas)
                $realReviews = [];
                $realReviewCount = (int)($product->attributes['reviews_count'] ?? 0);
                $realRatingValue = (float)($product->rating ?? 0.0);
                try {
                    if (class_exists(\DomainSystem\Plugins\domain_drop\Services\ProductReviewService::class)) {
                        $revSvc = new \DomainSystem\Plugins\domain_drop\Services\ProductReviewService($this->catalogRepo);
                        $localRevs = $revSvc->getReviews($product);
                        if ($localRevs !== []) {
                            $sumRating = 0.0;
                            foreach ($localRevs as $lr) {
                                $rVal = (float)($lr['rating'] ?? 0);
                                $rAuthor = trim((string)($lr['author'] ?? ''));
                                if ($rVal >= 1.0 && $rAuthor !== '') {
                                    $sumRating += $rVal;
                                    $realReviews[] = [
                                        'author'  => $rAuthor,
                                        'rating'  => $rVal,
                                        'comment' => trim((string)($lr['comment'] ?? '')),
                                        'date'    => (string)($lr['created_at'] ?? ''),
                                    ];
                                }
                            }
                            if ($realReviews !== []) {
                                $realReviewCount = max($realReviewCount, count($realReviews));
                                $realRatingValue = round($sumRating / count($realReviews), 1);
                            }
                        }
                    }
                } catch (\Throwable $ignored) {
                }

                $seoCurrency = 'BRL';
                $seoCountry = 'BR';
                try {
                    if (interface_exists(\DomainSystem\Plugins\multilang\Contracts\MultilangManagerInterface::class)
                        && $container->has(\DomainSystem\Plugins\multilang\Contracts\MultilangManagerInterface::class)
                    ) {
                        $ml = $container->make(\DomainSystem\Plugins\multilang\Contracts\MultilangManagerInterface::class);
                        $cfg = $ml->getConfig();
                        // Usa sempre a moeda base real da loja (a mesma precificada na vitrine) para evitar price mismatch no Google Merchant
                        $seoCurrency = strtoupper($cfg->baseCurrency ?: 'BRL');
                        $seoCountry = strtoupper($cfg->defaultCountry ?: 'BR');
                    }
                } catch (\Throwable $ignored) {
                }

                $seo->addJsonLd($builder->buildProduct([
                    'name'             => $title,
                    'description'      => $description,
                    'images'           => !empty($images) ? $images : ($primaryImage !== '' ? [$primaryImage] : []),
                    'sku'              => $sku,
                    'mpn'              => $sku,
                    'gtin'             => $gtinCode,
                    'brand'            => $brandName,
                    'price'            => $price,
                    'currency'         => $seoCurrency,
                    'in_stock'         => ((string)($product->status ?? 'published')) === 'published',
                    'url'              => $productUrl,
                    'rating_value'     => $realRatingValue,
                    'review_count'     => $realReviewCount,
                    'reviews'          => $realReviews,
                    'return_policy'    => [
                        'country'     => $seoCountry,
                        'days'        => 7,
                        'free_return' => true,
                    ],
                    'shipping_details' => [
                        'country'      => $seoCountry,
                        'rate'         => $shippingRate,
                        'currency'     => $seoCurrency,
                        'handling_min' => 1,
                        'handling_max' => $isBrazil ? 2 : 3,
                        'transit_min'  => $isBrazil ? 3 : 12,
                        'transit_max'  => $isBrazil ? 7 : 25,
                    ],
                ]));

                $crumbs = [
                    ['name' => 'Início', 'url' => $absBase . '/'],
                    ['name' => 'Loja', 'url' => $absBase . '/loja'],
                ];
                $cat = trim((string)($product->category ?? ''));
                if ($cat !== '') {
                    $crumbs[] = ['name' => $cat, 'url' => $absBase . '/loja?cat=' . rawurlencode($cat)];
                }
                $crumbs[] = ['name' => $title, 'url' => $productUrl];
                $seo->addJsonLd($builder->buildBreadcrumb($crumbs));
            }
        } catch (\Throwable $e) {
            // Isolamento gracioso — nunca interrompe a renderização da página do produto
        }
    }

    /**
     * Rastreamento Público de Pedidos: GET /rastrear
     */
    public function trackOrder(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $searchCode = trim((string)($request->input('codigo', '') ?: $request->input('q', '')));
        $matchedOrders = [];
        $trackingCodeToInspect = '';
        $aliExpressOrderId = '';
        $sdkEvents = [];
        $sdkOfficialUrl = '';

        if ($searchCode !== '' && $this->orderRepo !== null) {
            // Busca exata por referência individual ou pela referência-mãe (pedidos multi-item ORD_X-L1, ORD_X-L2)
            $exact = $this->orderRepo->findByOrderRef($searchCode);
            if ($exact !== null) {
                $matchedOrders[] = $exact;
            } elseif (method_exists($this->orderRepo, 'findByParentOrderRef')) {
                $children = $this->orderRepo->findByParentOrderRef($searchCode);
                if (is_array($children) && $children !== []) {
                    $matchedOrders = $children;
                }
            }
            if ($matchedOrders === [] && method_exists($this->orderRepo, 'findByTrackingCode')) {
                $byTrack = $this->orderRepo->findByTrackingCode($searchCode);
                if (is_array($byTrack) && $byTrack !== []) {
                    $matchedOrders = $byTrack;
                }
            }

            foreach ($matchedOrders as &$ord) {
                if (!empty($ord['customer_email'])) {
                    $ord['customer_email_masked'] = $this->maskEmail((string)$ord['customer_email']);
                    unset($ord['customer_email']);
                }
                if (!empty($ord['customer_name'])) {
                    $parts = preg_split('/\s+/', trim((string)$ord['customer_name'])) ?: [];
                    $ord['customer_name'] = ($parts[0] ?? 'Cliente') . (count($parts) > 1 ? ' ***' : '');
                }
                if ($trackingCodeToInspect === '' && !empty($ord['tracking_code'])) {
                    $trackingCodeToInspect = trim((string)$ord['tracking_code']);
                    $aliExpressOrderId = trim((string)($ord['aliexpress_order_id'] ?? ''));
                }
            }
            unset($ord);
        }

        // Se o visitante digitou diretamente um código de objeto (ex: BR123456789CN ou NM123456789BR)
        if ($trackingCodeToInspect === '' && $searchCode !== '' && !str_contains($searchCode, '@')) {
            if (preg_match('/^[A-Z]{2}\d{8,12}[A-Z]{2}$/i', $searchCode) || str_starts_with(strtoupper($searchCode), 'LP') || str_starts_with(strtoupper($searchCode), 'CN')) {
                $trackingCodeToInspect = strtoupper($searchCode);
            }
        }

        if ($trackingCodeToInspect !== '' && $this->apiClient !== null) {
            try {
                $serviceName = preg_match('/BR$/i', $trackingCodeToInspect) ? 'CORREIOS' : 'CAINIAO';
                $sdkRes = $this->apiClient->queryTrackingInfo(
                    logisticsNo: $trackingCodeToInspect,
                    origin: 'ESCROW',
                    outRef: $aliExpressOrderId,
                    serviceName: $serviceName,
                    toArea: \DomainSystem\Plugins\domain_drop\Helpers\StoreRegionResolver::resolveStoreCountry($this->apiClient)
                );
                if (!empty($sdkRes['details']) && is_array($sdkRes['details'])) {
                    $sdkEvents = $sdkRes['details'];
                }
                if (!empty($sdkRes['official_website'])) {
                    $sdkOfficialUrl = (string)$sdkRes['official_website'];
                }
            } catch (Throwable $e) {
                // Silencioso: fallback para links oficiais Correios/Cainiao e linha do tempo do pedido
            }
        }

        ob_start();
        include dirname(__DIR__) . '/views/front/track_order.php';
        $content = (string)ob_get_clean();

        return $this->wrapWithThemeOrRaw($content, 'Rastrear Meu Pedido - RachidD.com');
    }

    /**
     * Gatilho assíncrono em background (auto-tick de 24h quando o cronômetro zera): POST /dropship/cron-tick
     * Protegido por throttle global atômico (1 execução por 60s via flock não-bloqueante),
     * limite curto de tempo web e lock exclusivo dentro de runDailyAutomatedRotation().
     */
    public function cronTick(Request $request): ResponseInterface
    {
        if ($this->miningService === null) {
            return new Response(json_encode(['success' => false, 'reason' => 'service_unavailable']), 200, ['Content-Type' => 'application/json']);
        }

        $info = $this->miningService->getDailyCycleInfo();
        $priceInfo = method_exists($this->miningService, 'getPriceSyncInfo') ? $this->miningService->getPriceSyncInfo() : null;
        $needsDaily = !empty($info['auto_sync_enabled']) && !empty($info['is_due']);
        $needsPrice = $priceInfo !== null && !empty($priceInfo['auto_sync_enabled']) && !empty($priceInfo['is_due']);

        $rotated = false;
        $pricesSynced = false;
        $throttled = false;

        if ($needsDaily || $needsPrice) {
            if (!$this->acquireCronTickThrottle(60)) {
                $throttled = true;
            } else {
                if (PHP_SAPI !== 'cli' && function_exists('set_time_limit')) {
                    @set_time_limit(25);
                }

                if ($needsDaily) {
                    try {
                        $res = $this->miningService->runDailyAutomatedRotation(10);
                        $rotated = !empty($res['success']);
                    } catch (Throwable $e) {
                        $rotated = false;
                    }
                    $info = $this->miningService->getDailyCycleInfo();
                }

                if ($needsPrice) {
                    try {
                        $syncRes = $this->miningService->runPriceAndStockSync(50);
                        $pricesSynced = !empty($syncRes['success']);
                    } catch (Throwable $e) {
                        $pricesSynced = false;
                    }
                    $priceInfo = $this->miningService->getPriceSyncInfo();
                }
            }
        }

        $trackingSync = ['checked' => 0, 'updated' => 0, 'errors' => 0];
        if (!$throttled && $this->trackingContainer !== null && $this->acquireCronTickThrottle(300, 'tracking')) {
            try {
                $trackingSync = $this->trackingContainer->syncPendingShipments(20);
            } catch (Throwable $e) {
                error_log('[DomainDrop][cronTick] Falha ao sincronizar rastreios pendentes: ' . $e->getMessage());
            }
        }

        $dispatchQueueStats = ['processed' => 0, 'dispatched' => 0, 'deferred' => 0, 'failed' => 0, 'remaining' => 0, 'reconciled_orphans' => 0];
        if ($this->dispatchQueue !== null && $this->orderDispatcher !== null && $this->acquireCronTickThrottle(15, 'dispatch_queue')) {
            try {
                // Reconciliação de segurança: em modo automático, garante que nenhum pedido `paid` sem ID AliExpress fique órfão fora da fila
                $reconciledOrphans = 0;
                $cfgFile = (defined('DOMAIN_SYSTEM_ROOT') ? rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') : dirname(__DIR__, 4)) . '/config/plugins/domain_drop.json';
                $isAutoDispatch = false;
                if (is_file($cfgFile)) {
                    $cfgData = @json_decode((string)@file_get_contents($cfgFile), true);
                    $isAutoDispatch = is_array($cfgData) && strtolower(trim((string)($cfgData['dispatch_mode'] ?? 'manual'))) === 'automatic';
                }
                if ($isAutoDispatch && $this->orderRepo !== null && method_exists($this->orderRepo, 'list')) {
                    $paidOrders = $this->orderRepo->list(['status' => 'paid'], 25);
                    foreach ($paidOrders as $po) {
                        $poRef = trim((string)($po['order_ref'] ?? ''));
                        $poAeOrderId = trim((string)($po['aliexpress_order_id'] ?? ''));
                        $poProductAeId = trim((string)($po['aliexpress_product_id'] ?? ''));
                        if (
                            $poRef !== ''
                            && $poAeOrderId === ''
                            && $poProductAeId !== ''
                            && !str_starts_with(strtoupper($poProductAeId), 'OWN_')
                            && !$this->dispatchQueue->isInTerminalCooldown($poRef)
                        ) {
                            $this->dispatchQueue->enqueue($poRef, true);
                            $reconciledOrphans++;
                        }
                    }
                }

                $alertEmail = is_array($cfgData ?? null) ? trim((string)($cfgData['dispatch_alert_email'] ?? '')) : '';
                if ($alertEmail === '') {
                    $alertEmail = trim((string)(getenv('ADMIN_EMAIL') ?: getenv('MAIL_FROM_ADDRESS') ?: ''));
                }

                $dispatchQueueStats = $this->dispatchQueue->processPending(
                    $this->orderDispatcher,
                    5,
                    static function (string $cRef, array $res) use ($alertEmail): void {
                        $st = (string)($res['supplier_status'] ?? 'unknown');
                        $msg = (string)($res['message'] ?? 'Ação manual necessária no fornecedor.');
                        error_log("[DomainDrop][DispatchWorker] Atenção em {$cRef} ({$st}): {$msg}");
                        if ($alertEmail !== '' && filter_var($alertEmail, FILTER_VALIDATE_EMAIL) !== false && class_exists(\DomainSystem\Core\Application::class)) {
                            try {
                                $app = \DomainSystem\Core\Application::getInstance();
                                $container = $app?->getContainer();
                                if ($container !== null && $container->has(\DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface::class)) {
                                    /** @var \DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface $mailer */
                                    $mailer = $container->make(\DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface::class);
                                    $safeRef = htmlspecialchars($cRef, ENT_QUOTES, 'UTF-8');
                                    $safeSt = htmlspecialchars($st, ENT_QUOTES, 'UTF-8');
                                    $safeMsg = htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');
                                    $mailer->send(
                                        $alertEmail,
                                        "[Atenção DomainDrop] Intervenção necessária no pedido {$cRef} ({$st})",
                                        "<p>O despacho automático do pedido <strong>{$safeRef}</strong> exigiu atenção manual.</p>"
                                        . "<p><strong>Status:</strong> {$safeSt}<br><strong>Detalhes:</strong> {$safeMsg}</p>"
                                        . "<p>Acesse o painel <code>/admin/dropship/orders</code> para conferir ou finalizar.</p>"
                                    );
                                }
                            } catch (Throwable $mailErr) {
                                error_log("[DomainDrop][DispatchWorker] Falha ao enviar e-mail de alerta para {$alertEmail}: " . $mailErr->getMessage());
                            }
                        }
                    }
                );
                $dispatchQueueStats['reconciled_orphans'] = $reconciledOrphans;
            } catch (Throwable $e) {
                error_log('[DomainDrop][cronTick] Falha ao drenar fila de despacho automático: ' . $e->getMessage());
            }
        }

        $mediaIngestStats = ['processed' => 0, 'ready' => 0, 'skipped' => 0, 'failed' => 0, 'recovered' => 0];
        if ($this->mediaIngestTicker !== null && $this->acquireCronTickThrottle(30, 'media_ingest')) {
            try {
                $res = ($this->mediaIngestTicker)(8);
                if (is_array($res)) {
                    $mediaIngestStats = $res;
                }
            } catch (Throwable $e) {
                error_log('[DomainDrop][cronTick] Falha ao drenar fila de ingestão de mídia: ' . $e->getMessage());
            }
        }

        $notificationOutboxStats = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'remaining' => 0];
        if ($this->notificationOutboxDrainer !== null && $this->acquireCronTickThrottle(30, 'notification_outbox')) {
            try {
                $outboxRes = ($this->notificationOutboxDrainer)(10);
                if (is_array($outboxRes)) {
                    $notificationOutboxStats = $outboxRes;
                }
            } catch (Throwable $e) {
                error_log('[DomainDrop][cronTick] Falha ao drenar outbox de notificações: ' . $e->getMessage());
            }
        }

        $supplierHealthStats = ['checked' => 0, 'ok' => 0, 'offline' => 0, 'out_of_stock' => 0, 'transient_errors' => 0, 'skipped' => 0];
        if (!$throttled && $this->apiClient !== null && $this->acquireCronTickThrottle(1800, 'supplier_health')) {
            try {
                $healthSentinel = new \DomainSystem\Plugins\domain_drop\Services\SupplierHealthSentinelService(
                    $this->catalogRepo,
                    $this->apiClient,
                    null,
                    $this->events
                );
                $supplierHealthStats = $healthSentinel->sweepPublishedBatch(5, 43200);
            } catch (Throwable $e) {
                error_log('[DomainDrop][cronTick] Falha na sentinela de saúde de fornecedores (12h): ' . $e->getMessage());
            }
        }

        return new Response(json_encode([
            'success'               => true,
            'rotated'               => $rotated,
            'throttled'             => $throttled,
            'supplier_health'       => $supplierHealthStats,
            'seconds_remaining'     => (int)($info['seconds_remaining'] ?? 86400),
            'formatted_remaining'   => (string)($info['formatted_remaining'] ?? '24:00:00'),
            'last_cycle_date'       => (string)($info['last_cycle_date'] ?? ''),
            'prices_synced'         => $pricesSynced,
            'price_sync_remaining'  => (int)($priceInfo['seconds_remaining'] ?? 21600),
            'media_ingest'          => $mediaIngestStats,
            'notification_outbox'   => $notificationOutboxStats,
            'price_sync_formatted'  => (string)($priceInfo['formatted_remaining'] ?? '06:00:00'),
            'last_price_sync_date'  => (string)($priceInfo['last_sync_date'] ?? ''),
            'volatility_applied'    => (float)($priceInfo['volatility_percent'] ?? 12.0),
            'tracking_sync'         => $trackingSync,
            'dispatch_queue'        => $dispatchQueueStats,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 200, [
            'Content-Type'  => 'application/json',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    /**
     * Limita disparos públicos de /dropship/cron-tick a no máximo 1 tentativa a cada $cooldownSeconds por canal.
     */
    private function acquireCronTickThrottle(int $cooldownSeconds = 60, string $channel = 'cycle'): bool
    {
        $root = defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4);
        $cacheDir = $root . '/storage/cache';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }

        $safeChannel = preg_replace('/[^a-z0-9_-]/i', '', $channel) ?: 'cycle';
        $lockPath = $cacheDir . '/dropship_cron_tick_' . $safeChannel . '.throttle';
        $fp = @fopen($lockPath, 'c+b');
        if ($fp === false) {
            return false;
        }

        try {
            if (!@flock($fp, LOCK_EX | LOCK_NB)) {
                return false;
            }

            rewind($fp);
            $lastTs = (int)trim((string)stream_get_contents($fp));
            $now = time();

            if ($lastTs > 0 && ($now - $lastTs) < $cooldownSeconds) {
                return false;
            }

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string)$now);
            fflush($fp);

            return true;
        } finally {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
    }

    /**
     * Página Oficial de Política de Envio & Prazos: GET /politica-de-envio
     */
    public function shippingPolicy(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        ob_start();
        include dirname(__DIR__) . '/views/front/shipping_policy.php';
        $content = (string)ob_get_clean();

        return $this->wrapWithThemeOrRaw($content, 'Política de Envio & Prazos - RachidD.com');
    }

    /**
     * Página Oficial de Política de Trocas, Devoluções & Reembolso: GET /politica-de-devolucao
     */
    public function returnPolicy(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        $this->applyCatalogSeoMetadata(
            'Política de Trocas, Devoluções & Reembolso — RachidD.com',
            'Conheça nossa política de trocas, devoluções em até 7 dias (CDC), logística reversa e prazos de reembolso na RachidD.com.',
            $baseUrl,
            '/politica-de-devolucao',
            '',
            1
        );

        ob_start();
        include dirname(__DIR__) . '/views/front/return_policy.php';
        $content = (string)ob_get_clean();

        return $this->wrapWithThemeOrRaw($content, 'Política de Trocas, Devoluções & Reembolso - RachidD.com');
    }

    private function applyCatalogSeoMetadata(
        string $title,
        string $description,
        string $baseUrl,
        string $pageBaseRoute,
        string $selectedCategory,
        int $page
    ): void {
        try {
            $container = \DomainSystem\Core\Application::getInstance()->getContainer();
            $seoContract = \DomainSystem\Plugins\seo\Contracts\SeoManagerInterface::class;
            if (!interface_exists($seoContract) || !$container->has($seoContract)) {
                return;
            }
            $seo = $container->make($seoContract);
            $absBase = $baseUrl;
            if (!str_starts_with($absBase, 'http://') && !str_starts_with($absBase, 'https://')) {
                if (defined('APP_URL') && (str_starts_with((string)APP_URL, 'http://') || str_starts_with((string)APP_URL, 'https://'))) {
                    $absBase = rtrim((string)APP_URL, '/') . $baseUrl;
                } else {
                    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $rawHost = (string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? ''));
                    if ($rawHost !== '' && preg_match('/^[a-zA-Z0-9.-]+(?::\d{1,5})?$/', $rawHost)) {
                        $absBase = $scheme . '://' . $rawHost . $baseUrl;
                    }
                }
            }
            $absBase = rtrim($absBase, '/');
            $route = $pageBaseRoute !== '' ? $pageBaseRoute : '/loja';
            $query = [];
            if ($selectedCategory !== '' && $route === '/loja') {
                $query['cat'] = $selectedCategory;
            }
            if ($page > 1) {
                $query['page'] = $page;
            }
            $canonical = $absBase . $route . ($query !== [] ? ('?' . http_build_query($query)) : '');

            if ($title !== '') {
                $seo->setTitle($title);
            }
            if ($description !== '') {
                $seo->setDescription(mb_substr($description, 0, 160));
            }
            if ($canonical !== '') {
                $seo->setCanonical($canonical);
            }
        } catch (Throwable) {
            // Isolamento gracioso
        }
    }

    private function wrapWithThemeOrRaw(string $content, string $title, int $statusCode = 200): ResponseInterface
    {
        $headers = $statusCode === 200
            ? [
                'Cache-Control' => 'public, max-age=60, stale-while-revalidate=300',
                'Vary'          => 'Cookie, Accept-Encoding',
            ]
            : [
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma'        => 'no-cache',
                'Expires'       => 'Thu, 01 Jan 1970 00:00:00 GMT',
                'Vary'          => 'Cookie, Accept-Encoding',
            ];

        if ($this->themeManager !== null) {
            try {
                $wrapped = $this->themeManager->render('page', [
                    'title'   => $title,
                    'content' => $content,
                ]);
                return new Response($wrapped, $statusCode, $headers);
            } catch (Throwable $e) {
                // Fallback para entrega direta
            }
        }

        return new Response($content ?: '', $statusCode, $headers);
    }

    /**
     * Resolve um produto do catálogo curado / padrões de mineração e auto-persiste no repositório.
     */
    private function resolveAndPersistMinedProduct(string $slug): ?\DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto
    {
        if ($this->miningService === null) {
            return null;
        }

        try {
            $rawItem = null;
            if (is_numeric($slug)) {
                $rawItem = $this->miningService->findCuratedProductById($slug);
            }
            if ($rawItem === null) {
                $rawItem = $this->miningService->findCuratedProductBySlug($slug);
            }

            if ($rawItem !== null && is_array($rawItem)) {
                $rawAeId = trim((string)($rawItem['aliexpress_id'] ?? ($rawItem['product_id'] ?? ($rawItem['id'] ?? ''))));
                if ($rawAeId !== '' && (new \DomainSystem\Plugins\domain_drop\Services\DeletedProductBlocklist())->isBlocked($rawAeId)) {
                    return null;
                }
                $dto = $this->miningService->transformRawItemToDto($rawItem, (string)($rawItem['category_name'] ?? 'Eletrônicos & Gadget'));
                if (!empty($slug) && !is_numeric($slug)) {
                    $dto = $dto->withSlug($slug);
                }
                $savedId = $this->catalogRepo->save($dto);
                return $this->catalogRepo->findById($savedId) ?? $dto;
            }
        } catch (\Throwable $e) {
            // Isolamento gracioso
        }

        return null;
    }

    /**
     * Renderiza página amigável integrada ao tema quando o produto não existe.
     */
    private function render404ProductNotFound(string $baseUrl): ResponseInterface
    {
        ob_start();
        ?>
        <div class="container" style="max-width: 850px; margin: 60px auto; padding: 45px 25px; text-align: center; background: rgba(18,24,38,0.7); border: 1px solid rgba(255,255,255,0.08); border-radius: 16px; backdrop-filter: blur(12px);">
            <div style="font-size: 56px; margin-bottom: 16px;">🛍️</div>
            <h1 style="color: #fff; font-size: 26px; font-weight: 800; margin: 0 0 12px 0;">Produto Indisponível no Momento</h1>
            <p style="color: #94a3b8; font-size: 15px; max-width: 550px; margin: 0 auto 28px; line-height: 1.6;">
                O produto que você procura pode ter esgotado o estoque no lote de 24h ou foi atualizado pelo fornecedor. Explore centenas de outras ofertas ativas com frete grátis na nossa vitrine!
            </p>
            <div style="display: flex; justify-content: center; gap: 14px; flex-wrap: wrap;">
                <a href="<?= htmlspecialchars($baseUrl) ?>/loja" class="gold-button" style="padding: 12px 28px; font-size: 14px; text-decoration: none;">
                    Ver Todas as Ofertas ➔
                </a>
                <a href="<?= htmlspecialchars($baseUrl) ?>/" style="padding: 12px 24px; border-radius: 8px; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.18); color: #fff; font-weight: 600; font-size: 14px; text-decoration: none;">
                    Ir para a Página Inicial
                </a>
            </div>
        </div>
        <?php
        $content = (string)ob_get_clean();
        return $this->wrapWithThemeOrRaw($content, 'Produto Indisponível - Loja Oficial', 404);
    }

    /**
     * Registra evento de demanda no servidor:
     * - Clientes logados (`cliente_logado`) e ações de conversão/compra são registrados imediatamente.
     * - Bots/crawlers conhecidos são registrados como `bot_crawler` na aba Robôs/SEO.
     * - Visitas anônimas (`externo` + `view_details`) aguardam o JS Human Beacon (`POST /api/drop/track-demand`)
     *   para filtrar proxies móveis/residenciais que fazem apenas GET HTTP seco sem executar JavaScript.
     */
    private function recordDemandForProduct(object $product, string $actionType): bool
    {
        if ($this->demandTracker === null) {
            return false;
        }

        try {
            $identity = $this->resolveSessionIdentity();
            $clientIp = \DomainSystem\Plugins\domain_drop\DTO\DemandEvent::resolveClientIp();

            if (
                $actionType === 'view_details'
                && ($identity['user_type'] ?? 'externo') !== 'cliente_logado'
                && !\DomainSystem\Plugins\domain_drop\Services\BotUserAgentDetector::isBot(null, $clientIp)
            ) {
                // Visitante anônimo ainda não verificado por JS: será confirmado via JS Human Beacon (/api/drop/track-demand)
                return false;
            }

            $productId = (string)($product->aliexpressId ?? ($product->aliProductId ?? ($product->id ?? '')));
            if ($productId === '') {
                $productId = (string)($product->id ?? '');
            }

            $event = new \DomainSystem\Plugins\domain_drop\DTO\DemandEvent(
                productId: $productId,
                productTitle: (string)($product->title ?? 'Produto Sem Nome'),
                categorySlug: (string)($product->category ?? 'geral'),
                actionType: $actionType,
                sessionId: $identity['sess_id'],
                customerId: $identity['id'],
                customerName: $identity['name'],
                customerEmail: $identity['email'],
                userType: $identity['user_type'],
                ipAddress: $clientIp
            );

            $this->demandTracker->recordInteraction($event);
            return ($identity['user_type'] ?? 'externo') === 'cliente_logado';
        } catch (\Throwable $e) {
            // Silencioso para não interromper navegação do usuário
            return false;
        }
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', trim($email));
        if (count($parts) !== 2) {
            return '';
        }
        $local = $parts[0];
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));
        return $visible . '***@' . $parts[1];
    }
}
