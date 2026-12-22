<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Controllers;

use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\JsonResponse;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\academy\Contracts\CourseRepositoryInterface;
use DomainSystem\Plugins\commerce\Contracts\CommerceSettingsInterface;
use DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface;
use DomainSystem\Plugins\commerce\Contracts\PaymentGatewayRegistryInterface;
use DomainSystem\Plugins\commerce\Contracts\PurchasableItemResolverInterface;
use DomainSystem\Plugins\commerce\Contracts\SellerAwarePurchasableInterface;
use DomainSystem\Plugins\commerce\Contracts\StockAvailabilityGuardInterface;
use DomainSystem\Plugins\commerce\Services\MerchantEmailAlertService;
use DomainSystem\Plugins\commerce\Services\OrderApprovalPayloadBuilder;
use DomainSystem\Plugins\commerce\Services\PaymentApprovalCoordinator;

/**
 * Controlador de Checkout e Finalização de Matrículas (SRP / DIP / Sem Superglobais).
 */
class CheckoutController
{
    /** Limite máximo de unidades por produto dropshipping em um único pedido (Receita Federal / fornecedor). */
    public const MAX_DROPSHIP_QTY_PER_ITEM = 3;

    private SessionManagerInterface $session;
    private OrderRepositoryInterface $orderRepo;
    private PaymentGatewayRegistryInterface $gatewayRegistry;
    private ?CourseRepositoryInterface $courseRepo;
    private ?EventDispatcherInterface $dispatcher;
    private ?PurchasableItemResolverInterface $itemResolver;
    private ?CommerceSettingsInterface $settings;
    /** @var callable|null */
    private $dropshipOrderFinder;
    /** @var callable|null */
    private $dropshipCustomerFinder;
    /** @var callable|null */
    private $dropshipCustomerAddressSaver;
    private ?MerchantEmailAlertService $alertService;
    private ?PaymentApprovalCoordinator $approvalCoordinator;
    /** @var array<int, StockAvailabilityGuardInterface> */
    private array $stockGuards;

    public function __construct(
        SessionManagerInterface $session,
        OrderRepositoryInterface $orderRepo,
        PaymentGatewayRegistryInterface $gatewayRegistry,
        ?CourseRepositoryInterface $courseRepo = null,
        ?EventDispatcherInterface $dispatcher = null,
        ?PurchasableItemResolverInterface $itemResolver = null,
        ?CommerceSettingsInterface $settings = null,
        ?callable $dropshipOrderFinder = null,
        ?callable $dropshipCustomerFinder = null,
        ?callable $dropshipCustomerAddressSaver = null,
        ?MerchantEmailAlertService $alertService = null,
        ?PaymentApprovalCoordinator $approvalCoordinator = null,
        array $stockGuards = []
    ) {
        $this->session = $session;
        $this->orderRepo = $orderRepo;
        $this->gatewayRegistry = $gatewayRegistry;
        $this->courseRepo = $courseRepo;
        $this->dispatcher = $dispatcher;
        $this->itemResolver = $itemResolver;
        $this->settings = $settings;
        $this->dropshipOrderFinder = $dropshipOrderFinder;
        $this->dropshipCustomerFinder = $dropshipCustomerFinder;
        $this->dropshipCustomerAddressSaver = $dropshipCustomerAddressSaver;
        $this->alertService = $alertService;
        $this->approvalCoordinator = $approvalCoordinator
            ?? ($dispatcher !== null ? new PaymentApprovalCoordinator($orderRepo, $dispatcher) : null);
        $this->stockGuards = array_values(array_filter(
            $stockGuards,
            static fn ($g): bool => $g instanceof StockAvailabilityGuardInterface
        ));
    }

    /**
     * Centraliza a aprovação financeira no PaymentApprovalCoordinator (N2: nunca aprova silenciosamente sem coordenador/dispatcher).
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $extraPayload
     * @return array{outcome: 'approved'|'already_paid'|'fulfillment_pending', error: ?string}
     */
    private function approveViaCoordinator(array $order, ?string $transactionId = null, array $extraPayload = []): array
    {
        if ($this->approvalCoordinator === null) {
            throw new \RuntimeException('commerce: PaymentApprovalCoordinator/core.events indisponível; aprovação de pagamento recusada.');
        }
        return $this->approvalCoordinator->approve($order, $transactionId, $extraPayload);
    }

    private function isDemoModeEnabled(): bool
    {
        $appEnv = strtolower((string)(getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? '')));
        if ($appEnv === 'production') {
            return false;
        }
        return $this->settings !== null && (bool)$this->settings->get('commerce_demo_mode', false);
    }

    /**
     * Tela de Checkout: GET /checkout/curso/{id}
     */
    public function showCheckout(Request $request, $id, ?string $forcedItemType = null): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $courseId = (int)$id;
        $isProductRoute = ($forcedItemType === 'dropship_product')
            || str_contains((string)($request->server['REQUEST_URI'] ?? ''), '/checkout/produto/');

        $course = null;
        $sellerInfo = null;
        $resolvedItem = null;
        if (!$isProductRoute && $this->courseRepo !== null) {
            $c = $this->courseRepo->findById($courseId);
            if ($c && ($c['status'] ?? '') === 'published') {
                $course = $c;
            }
        }

        if ($course === null && $this->itemResolver !== null) {
            $resolveContext = ['sku' => (string)($request->input('sku') ?? '')];
            if ($isProductRoute) {
                $item = $this->itemResolver->resolve('dropship_product', $courseId, $resolveContext)
                     ?? $this->itemResolver->resolve('product', $courseId, $resolveContext);
            } else {
                $item = $this->itemResolver->resolve('course', $courseId, $resolveContext)
                     ?? $this->itemResolver->resolve('dropship_product', $courseId, $resolveContext)
                     ?? $this->itemResolver->resolve('product', $courseId, $resolveContext);
            }
            if ($item !== null && method_exists($item, 'hasInvalidSku') && $item->hasInvalidSku()) {
                // Na tela HTML de checkout, se vier SKU obsoleta na URL, re-resolve sem SKU para o cliente escolher uma variação válida
                if ($isProductRoute) {
                    $item = $this->itemResolver->resolve('dropship_product', $courseId, [])
                         ?? $this->itemResolver->resolve('product', $courseId, []);
                } else {
                    $item = $this->itemResolver->resolve('course', $courseId, [])
                         ?? $this->itemResolver->resolve('dropship_product', $courseId, [])
                         ?? $this->itemResolver->resolve('product', $courseId, []);
                }
            }
            if ($item && $item->isAvailable()) {
                $resolvedItem = $item;
                $course = [
                    'id'          => $item->getId(),
                    'title'       => $item->getTitle(),
                    'price'       => $item->getPrice(),
                    'status'      => 'published',
                    'description' => $item->getDescription(),
                    'image'       => $item->getThumbnailUrl(),
                    'type'        => $item->getItemType(),
                ];
                if ($item instanceof SellerAwarePurchasableInterface) {
                    $sellerInfo = $item->getSellerInfo();
                } elseif (method_exists($item, 'getProduct')) {
                    $innerProduct = $item->getProduct();
                    if (is_object($innerProduct) && method_exists($innerProduct, 'getSellerInfo')) {
                        $sellerInfo = $innerProduct->getSellerInfo();
                    }
                }
            }
        }

        if (!$course) {
            return new Response("<h1>404 - Item não encontrado</h1>", 404);
        }

        $isPhysicalOrDropship = (($course['type'] ?? '') === 'dropship_product')
            || (($course['type'] ?? '') === 'product')
            || (str_contains($request->server['REQUEST_URI'] ?? '', '/checkout/produto/'));

        $isStudentLoggedOut = (bool)$this->session->get('academy_logged_out', false);
        $studentId = $isStudentLoggedOut ? 0 : (int)$this->session->get('academy_student_id', 0);
        $customerId = (int)$this->session->get('customer_id', 0);

        if ($isPhysicalOrDropship) {
            // Produtos da Loja exigem que o Cliente (ou Aluno) esteja logado; caso contrário, vai para Login/Cadastro (2 cards lado a lado)
            if ($customerId <= 0 && $studentId <= 0) {
                $maxQtyCap = (($course['type'] ?? '') === 'dropship_product' || $isProductRoute)
                    ? self::MAX_DROPSHIP_QTY_PER_ITEM
                    : 99;
                $qtyParam = max(1, min($maxQtyCap, (int)$request->input('qty', 1)));
                $skuParam = trim((string)$request->input('sku', ''));
                $params = [];
                if ($qtyParam > 1) {
                    $params['qty'] = $qtyParam;
                }
                if ($skuParam !== '') {
                    $params['sku'] = $skuParam;
                }
                $queryStr = !empty($params) ? '?' . http_build_query($params) : '';
                $checkoutUri = $baseUrl . '/checkout/produto/' . $courseId . $queryStr;
                $this->session->setFlash('info', '🛍️ Para finalizar a compra do produto, entre na sua conta ou cadastre-se ao lado. Você será direcionado automaticamente para a página de venda!');
                return Response::redirect($baseUrl . '/entrar?redirect=' . urlencode($checkoutUri));
            }
            $userId = $customerId > 0 ? $customerId : $studentId;
        } else {
            // Cursos Academy exigem que o Aluno esteja logado na Área de Estudos; caso contrário, vai para Login/Cadastro (2 cards lado a lado)
            if ($studentId <= 0) {
                $checkoutUri = $baseUrl . '/checkout/curso/' . $courseId;
                $this->session->set('academy_student_flash', [
                    'type' => 'success',
                    'msg'  => '🎓 Para adquirir este curso e liberá-lo na sua Área de Estudos, entre na sua conta ou cadastre-se ao lado. Você será direcionado automaticamente para a página de matrícula!',
                ]);
                return Response::redirect($baseUrl . '/aluno/login?redirect=' . urlencode($checkoutUri));
            }
            $userId = $studentId;
        }

        // REGRA DE INJEÇÃO E DISPONIBILIDADE:
        // Só disponibiliza gateways que possuem credenciais/chaves REALMENTE configuradas.
        $allConfiguredGateways = array_values(array_filter(
            $this->gatewayRegistry->getAll(),
            function ($g) {
                $id = $g->getId();
                // Exclui webhooks de afiliados externos (Hotmart, Eduzz, etc.)
                if (in_array($id, ['hotmart', 'eduzz', 'monetizze', 'clickbank'], true)) {
                    return false;
                }
                // REGRA CRÍTICA: Se não há chave/credencial configurada, não pode ficar disponível
                if (!$g->isConfigured()) {
                    return false;
                }
                if ($this->settings !== null) {
                    $enabledKey = $id . '_enabled';
                    $isEnabled = (bool)$this->settings->get($enabledKey, $id === 'mercadopago');
                    if (!$isEnabled) {
                        return false;
                    }
                }
                return true;
            }
        ));

        // Modalidade configurada especificamente para este curso (ex: 'paypal', 'mercadopago', 'stripe')
        $coursePlatform = strtolower(trim((string)($course['external_platform'] ?? '')));
        $gateways = $allConfiguredGateways;

        if ($coursePlatform !== '' && in_array($coursePlatform, ['paypal', 'stripe', 'mercadopago'], true)) {
            $specificGateways = array_values(array_filter($allConfiguredGateways, function ($g) use ($coursePlatform) {
                return $g->getId() === $coursePlatform;
            }));
            // Se o gateway específico escolhido para o curso estiver configurado com chave, usa ele exclusivamente!
            if (!empty($specificGateways)) {
                $gateways = $specificGateways;
            }
        }
        $csrfToken = (string)$this->session->getCsrfToken();
        $userEmail = trim((string)($this->session->get('academy_student_email') ?: $this->session->get('customer_email') ?: $this->session->get('user_email') ?: ''));
        $userName = trim((string)($this->session->get('academy_student_name') ?: $this->session->get('customer_name') ?: $this->session->get('user_name') ?: ($isPhysicalOrDropship ? '' : 'Aluno')));
        $userUsername = trim((string)($this->session->get('academy_student_username') ?: ''));
        $userCpf = trim((string)($this->session->get('academy_student_cpf') ?: $this->session->get('customer_cpf') ?: $this->session->get('user_cpf') ?: ''));
        $userPhone = trim((string)($this->session->get('customer_phone') ?: ''));
        $savedCustomerAddress = null;

        if ($this->dropshipCustomerFinder !== null) {
            $savedCustomer = ($this->dropshipCustomerFinder)($customerId, $userEmail);
            if (is_array($savedCustomer)) {
                if ($userName === '' || $userName === 'Aluno') {
                    if (!empty($savedCustomer['name'])) {
                        $userName = (string)$savedCustomer['name'];
                    }
                }
                if ($userCpf === '' && !empty($savedCustomer['cpf'])) {
                    $userCpf = (string)$savedCustomer['cpf'];
                }
                if ($userPhone === '' && !empty($savedCustomer['phone'])) {
                    $userPhone = (string)$savedCustomer['phone'];
                }
                $parsed = is_array($savedCustomer['parsed_shipping_address'] ?? null) ? $savedCustomer['parsed_shipping_address'] : [];
                $zip = (string)($savedCustomer['shipping_zip'] ?? ($parsed['zip'] ?? ''));
                $street = (string)($savedCustomer['shipping_address'] ?? ($parsed['street'] ?? ''));
                if ($zip !== '' || $street !== '') {
                    $savedCustomerAddress = [
                        'zip'          => $zip,
                        'street'       => $street,
                        'number'       => (string)($savedCustomer['shipping_number'] ?? ($parsed['number'] ?? '')),
                        'complement'   => (string)($savedCustomer['shipping_complement'] ?? ($parsed['complement'] ?? '')),
                        'neighborhood' => (string)($savedCustomer['shipping_neighborhood'] ?? ($parsed['neighborhood'] ?? '')),
                        'city'         => (string)($savedCustomer['shipping_city'] ?? ($parsed['city'] ?? '')),
                        'state'        => (string)($savedCustomer['shipping_state'] ?? ($parsed['state'] ?? '')),
                        'phone'        => (string)($savedCustomer['phone'] ?? ($parsed['phone'] ?? $userPhone)),
                        'cpf'          => (string)($savedCustomer['cpf'] ?? ($parsed['cpf'] ?? $userCpf)),
                    ];
                }
            }
        }

        $courseImage = '';
        if (!empty($course['image'])) {
            $courseImage = (string)$course['image'];
        } elseif (!empty($course['thumbnail'])) {
            $thumb = (string)$course['thumbnail'];
            if (str_starts_with($thumb, 'http://') || str_starts_with($thumb, 'https://') || str_starts_with($thumb, 'data:')) {
                $courseImage = $thumb;
            } else {
                $courseImage = $baseUrl . '/' . ltrim($thumb, '/');
            }
        }

        $unitPrice = (float)($course['price'] ?? 0.0);
        $maxQtyCap = (($course['type'] ?? '') === 'dropship_product' || $isProductRoute)
            ? self::MAX_DROPSHIP_QTY_PER_ITEM
            : 99;
        $quantity = $isPhysicalOrDropship ? max(1, min($maxQtyCap, (int)$request->input('qty', 1))) : 1;
        $standardShippingPrice = 0.0;
        if ($isPhysicalOrDropship && $resolvedItem !== null && method_exists($resolvedItem, 'getStandardShippingPrice')) {
            $standardShippingPrice = (float)$resolvedItem->getStandardShippingPrice();
        }
        $total = round(($unitPrice * $quantity) + $standardShippingPrice, 2);

        $productWeightInGrams = 200;
        $expressShippingBasePrice = 19.90;
        $productVariants = [];
        $variationAxes = [];
        $selectedVariant = null;
        $publicoAlvo = '';
        $productOrigin = '';

        if ($resolvedItem !== null) {
            if (method_exists($resolvedItem, 'getWeightInGrams')) {
                $productWeightInGrams = $resolvedItem->getWeightInGrams();
                $expressShippingBasePrice = $resolvedItem->getExpressShippingPrice($quantity);
            } elseif (method_exists($resolvedItem, 'getProduct')) {
                $innerProduct = $resolvedItem->getProduct();
                if (is_object($innerProduct) && method_exists($innerProduct, 'getEstimatedWeightInGrams')) {
                    $productWeightInGrams = $innerProduct->getEstimatedWeightInGrams();
                    $expressShippingBasePrice = $innerProduct->calculateExpressShippingPrice($quantity);
                }
            }

            if (method_exists($resolvedItem, 'getProduct')) {
                $pDto = $resolvedItem->getProduct();
                if (is_object($pDto)) {
                    if (method_exists($pDto, 'getVariants')) {
                        $productVariants = $pDto->getVariants();
                    }
                    if (method_exists($pDto, 'getVariationAxes')) {
                        $variationAxes = $pDto->getVariationAxes();
                    }
                    if (isset($pDto->attributes) && is_array($pDto->attributes)) {
                        $publicoAlvo = (string)($pDto->attributes['publico_alvo'] ?? ($pDto->attributes['Público'] ?? ''));
                        $isBr = !empty($pDto->attributes['origem_brasil']) || (($pDto->attributes['ship_from'] ?? '') === 'BR');
                        $productOrigin = $isBr ? 'BR' : 'CN';
                    }
                }
            }
            if (method_exists($resolvedItem, 'getVariant')) {
                $selectedVariant = $resolvedItem->getVariant();
            }
        }

        $html = $this->renderView('front/checkout', [
            'baseUrl'                  => $baseUrl,
            'course'                   => $course,
            'courseImage'              => $courseImage,
            'gateways'                 => $gateways,
            'coursePlatform'           => $coursePlatform,
            'csrfToken'                => $csrfToken,
            'standardShippingPrice'    => $standardShippingPrice,
            'userEmail'                => $userEmail,
            'userName'                 => $userName,
            'userUsername'             => $userUsername,
            'userCpf'                  => $userCpf,
            'userPhone'                => $userPhone,
            'savedCustomerAddress'     => $savedCustomerAddress,
            'unitPrice'                => $unitPrice,
            'quantity'                 => $quantity,
            'total'                    => $total,
            'sellerInfo'               => $sellerInfo,
            'isPhysicalOrDropship'     => $isPhysicalOrDropship,
            'productWeightInGrams'     => $productWeightInGrams,
            'expressShippingBasePrice' => $expressShippingBasePrice,
            'productVariants'          => $productVariants,
            'variationAxes'            => $variationAxes,
            'selectedVariant'          => $selectedVariant,
            'publicoAlvo'              => $publicoAlvo,
            'productOrigin'            => $productOrigin,
            'selectedSku'              => trim((string)$request->input('sku', '')),
        ]);

        return new ViewResponse($html);
    }

    /**
     * Tela de Checkout de Produtos Físicos / Dropshipping: GET /checkout/produto/{id}
     */
    public function showProductCheckout(Request $request, $id): ResponseInterface
    {
        return $this->showCheckout($request, $id, 'dropship_product');
    }

    /**
     * Processamento de Cobrança: POST /checkout/process
     */
    public function process(Request $request): ResponseInterface
    {
        $token = (string)($request->input('csrf_token') ?? ($request->server['HTTP_X_CSRF_TOKEN'] ?? ''));
        $expectedToken = (string)$this->session->getCsrfToken();
        if ($token === '' || !hash_equals($expectedToken, $token)) {
            return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
        }

        $courseId = (int)($request->input('item_id') ?? $request->input('course_id'));
        $itemType = (string)($request->input('item_type') ?? '');
        $course = null;
        $sellerInfo = null;
        $resolvedItem = null;

        if ($this->itemResolver !== null) {
            $resolveContext = ['sku' => (string)($request->input('sku') ?? '')];
            if ($itemType !== '') {
                $item = $this->itemResolver->resolve($itemType, $courseId, $resolveContext);
            } else {
                $item = $this->itemResolver->resolve('course', $courseId, $resolveContext)
                     ?? $this->itemResolver->resolve('dropship_product', $courseId, $resolveContext);
            }
            if ($item !== null && method_exists($item, 'hasInvalidSku') && $item->hasInvalidSku()) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'A variação (SKU) selecionada é inválida ou não está mais disponível.',
                ], 422);
            }
            if ($item && $item->isAvailable()) {
                $resolvedItem = $item;
                $course = [
                    'id'    => $item->getId(),
                    'title' => $item->getTitle(),
                    'price' => $item->getPrice(),
                    'type'  => $item->getItemType(),
                ];
                $itemType = $item->getItemType();
                if ($item instanceof SellerAwarePurchasableInterface) {
                    $sellerInfo = $item->getSellerInfo();
                } elseif (method_exists($item, 'getProduct')) {
                    $innerProduct = $item->getProduct();
                    if (is_object($innerProduct) && method_exists($innerProduct, 'getSellerInfo')) {
                        $sellerInfo = $innerProduct->getSellerInfo();
                    }
                }
            }
        }

        if ($course === null && $this->courseRepo !== null) {
            $c = $this->courseRepo->findById($courseId);
            if ($c && ($c['status'] ?? 'published') === 'published') {
                $course = $c;
                $itemType = 'course';
            }
        }

        if (!$course) {
            return new JsonResponse(['success' => false, 'message' => 'Item não encontrado.'], 404);
        }

        if ($itemType === '') {
            $itemType = 'course';
        }

        $isPhysicalOrDropship = in_array($itemType, ['dropship_product', 'dropship', 'product'], true);

        $studentId = (bool)$this->session->get('academy_logged_out', false)
            ? 0
            : (int)$this->session->get('academy_student_id', 0);

        if ($isPhysicalOrDropship) {
            $userId = (int)$this->session->get('customer_id', 0);
            if ($userId <= 0) {
                $userId = $studentId;
            }
            if ($userId <= 0) {
                $userId = (int)$this->session->get('user_id', 0);
            }
        } else {
            $userId = $studentId;
            if ($userId <= 0) {
                $userId = (int)$this->session->get('user_id', 0);
            }
        }

        if ($userId <= 0) {
            return new JsonResponse(['success' => false, 'message' => 'Faça login para concluir o pagamento.'], 401);
        }

        $unitPrice = (float)($course['price'] ?? 0.0);
        $rawRequestedQty = (int)$request->input('quantity', 1);
        $isDropshipItem = (($course['type'] ?? '') === 'dropship_product') || ($itemType === 'dropship_product');
        if ($isDropshipItem && $rawRequestedQty > self::MAX_DROPSHIP_QTY_PER_ITEM) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Limite máximo de ' . self::MAX_DROPSHIP_QTY_PER_ITEM . ' unidades por produto em um único pedido (regra do fornecedor e envio seguro).',
            ], 422);
        }
        $quantity = $isPhysicalOrDropship ? max(1, min($isDropshipItem ? self::MAX_DROPSHIP_QTY_PER_ITEM : 99, $rawRequestedQty)) : 1;
        $shippingMethod = trim((string)$request->input('shipping_method', 'standard'));
        $shippingPrice = 0.0;
        if ($isPhysicalOrDropship) {
            if ($shippingMethod === 'express') {
                if ($resolvedItem !== null && method_exists($resolvedItem, 'getExpressShippingPrice')) {
                    $shippingPrice = $resolvedItem->getExpressShippingPrice($quantity);
                } elseif ($resolvedItem !== null && method_exists($resolvedItem, 'getProduct') && method_exists($resolvedItem->getProduct(), 'calculateExpressShippingPrice')) {
                    $shippingPrice = $resolvedItem->getProduct()->calculateExpressShippingPrice($quantity);
                } else {
                    $shippingPrice = 19.90;
                }
            } elseif ($resolvedItem !== null && method_exists($resolvedItem, 'getStandardShippingPrice')) {
                $shippingPrice = (float)$resolvedItem->getStandardShippingPrice();
            }
        }
        $selectedSku = trim((string)($request->input('sku') ?? ''));
        if ($selectedSku === '' && $resolvedItem !== null && method_exists($resolvedItem, 'getVariant')) {
            $vObj = $resolvedItem->getVariant();
            if (is_object($vObj) && !empty($vObj->skuId)) {
                $selectedSku = (string)$vObj->skuId;
            }
        }
        if ($isPhysicalOrDropship && $resolvedItem !== null) {
            if (method_exists($resolvedItem, 'requiresVariantSelection') && $resolvedItem->requiresVariantSelection() && $selectedSku === '') {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'Selecione uma variação válida (cor/tamanho) antes de finalizar a compra.',
                ], 422);
            }
            if (method_exists($resolvedItem, 'getAvailableStock')) {
                $availableStock = $resolvedItem->getAvailableStock();
                if ($availableStock !== null && $quantity > $availableStock) {
                    return new JsonResponse([
                        'success' => false,
                        'message' => $availableStock <= 0
                            ? 'Este item ou variação está temporariamente sem estoque.'
                            : "Estoque insuficiente. Quantidade máxima disponível: {$availableStock}.",
                    ], 422);
                }
            }
        }

        // Guarda de estoque em tempo real no fornecedor (ex.: API oficial AliExpress) + sugestão de similares
        if (!empty($this->stockGuards) && $courseId > 0) {
            $guardItemType = $resolvedItem !== null ? $resolvedItem->getItemType() : $itemType;
            foreach ($this->stockGuards as $guard) {
                if (!$guard->supports($guardItemType)) {
                    continue;
                }
                try {
                    $liveCheck = $guard->checkAvailability($courseId, $selectedSku !== '' ? $selectedSku : null, $quantity);
                } catch (\Throwable $e) {
                    error_log('[Commerce][LiveStockGuard] Falha ao consultar guarda de estoque (fail-closed): ' . $e->getMessage());
                    return new JsonResponse([
                        'success'                 => false,
                        'out_of_stock'            => false,
                        'stock_check_unavailable' => true,
                        'message'                 => 'Não foi possível confirmar a disponibilidade de estoque neste momento. Tente novamente em alguns segundos.',
                    ], 503);
                }
                if (empty($liveCheck['available'])) {
                    return new JsonResponse([
                        'success'          => false,
                        'out_of_stock'     => true,
                        'available_stock'  => $liveCheck['available_stock'] ?? 0,
                        'message'          => (string)($liveCheck['message'] ?? 'Este produto não está disponível no momento. Gostaria de ver outro produto semelhante?'),
                        'similar_products' => is_array($liveCheck['similar_products'] ?? null) ? $liveCheck['similar_products'] : [],
                    ], 409);
                }
            }
        }

        $originSnapshot = 'UNKNOWN';
        if ($resolvedItem !== null && method_exists($resolvedItem, 'getOriginSnapshot')) {
            $originSnapshot = (string)$resolvedItem->getOriginSnapshot();
        } elseif (is_array($sellerInfo)) {
            $shipFromSnap = strtoupper(trim((string)($sellerInfo['ship_from'] ?? '')));
            if (!empty($sellerInfo['is_brazil']) || $shipFromSnap === 'BR') {
                $originSnapshot = 'BR';
            } elseif ($shipFromSnap === 'CN') {
                $originSnapshot = 'CN';
            }
        }
        $total = round(($unitPrice * $quantity) + $shippingPrice, 2);
        $gatewayId = strtolower(trim((string)($request->input('gateway') ?? 'mercadopago')));
        $paymentMethod = strtolower(trim((string)($request->input('payment_method') ?? 'pix')));
        $activeCurrency = \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCurrency();
        if (strtolower($paymentMethod) === 'pix' && !\DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::isPixAllowed($activeCurrency)) {
            return new JsonResponse([
                'success' => false,
                'message' => "O método Pix está disponível apenas para cobranças em BRL (moeda atual da loja: {$activeCurrency}).",
            ], 422);
        }
        $payerCpf = preg_replace('/\D/', '', (string)(
            $request->input('payer_cpf')
            ?? ($this->session->get('customer_cpf')
                ?: $this->session->get('user_cpf')
                ?: $this->session->get('academy_student_cpf')
                ?: '')
        ));

        if ($payerCpf !== '') {
            $this->session->set('customer_cpf', $payerCpf);
            $this->session->set('user_cpf', $payerCpf);
            $this->session->set('academy_student_cpf', $payerCpf);
        }

        $payerPhone = trim((string)(
            $request->input('payer_phone')
            ?: $request->input('customer_phone')
            ?: $this->session->get('customer_phone')
            ?: ''
        ));
        if ($payerPhone !== '') {
            $this->session->set('customer_phone', $payerPhone);
        }

        $gateway = $this->gatewayRegistry->get($gatewayId);
        if (!$gateway || in_array($gateway->getId(), ['hotmart', 'eduzz', 'monetizze', 'clickbank'], true)) {
            return new JsonResponse(['success' => false, 'message' => 'Meio de pagamento inválido.'], 422);
        }

        // Só cobra por gateway com credenciais reais. Modo demonstração exige flag explícita.
        if (!$gateway->isConfigured() && !$this->isDemoModeEnabled()) {
            return new JsonResponse(['success' => false, 'message' => 'Este meio de pagamento não está disponível no momento.'], 409);
        }

        if ($this->settings !== null) {
            $allSettings = $this->settings->all();
            $enabledKey = $gateway->getId() . '_enabled';
            if (is_array($allSettings) && array_key_exists($enabledKey, $allSettings) && !$allSettings[$enabledKey]) {
                return new JsonResponse(['success' => false, 'message' => 'Este gateway de pagamento está desativado.'], 409);
            }
        }

        // Para produto físico/dropship em ambiente real, exige CPF (BR), Telefone e Endereço completo antes de cobrar
        // (evita pagamento aprovado que travaria na Receita Federal / transportadora do AliExpress).
        $shipCountry = strtoupper(trim((string)($request->input('shipping_country') ?: \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCountry())));
        if ($isPhysicalOrDropship && !$this->isDemoModeEnabled()) {
            $rawPhoneDigits = preg_replace('/\D+/', '', $payerPhone) ?? '';
            $minPhoneDigits = ($shipCountry === 'BR') ? 10 : 8;
            if (strlen($rawPhoneDigits) < $minPhoneDigits) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'Informe seu WhatsApp / Telefone com DDD para recebimento do rastreio e contato da transportadora.',
                ], 422);
            }
            if ($shipCountry === 'BR' && !in_array(strlen($payerCpf), [11, 14], true)) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'Informe seu CPF (11 dígitos) ou CNPJ (14 dígitos) — obrigatório pela Receita Federal para entrega no Brasil.',
                ], 422);
            }
            $reqZip = trim((string)$request->input('shipping_zip', ''));
            $reqStreet = trim((string)($request->input('shipping_street') ?? $request->input('shipping_address') ?? ''));
            $reqNumber = trim((string)$request->input('shipping_number', ''));
            $reqNeighborhood = trim((string)$request->input('shipping_neighborhood', ''));
            $reqCity = trim((string)$request->input('shipping_city', ''));
            $reqState = trim((string)$request->input('shipping_state', ''));
            if (
                $reqZip === '' || $reqStreet === '' || $reqNumber === '' || $reqCity === ''
                || ($shipCountry === 'BR' && ($reqNeighborhood === '' || strlen($reqState) < 2))
            ) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'Preencha seu endereço completo de entrega (CEP, rua, número, bairro, cidade e estado) antes de finalizar o pagamento.',
                ], 422);
            }
        }

        // Para Pix e Boleto em ambiente real do Mercado Pago, CPF com 11 dígitos é obrigatório
        if (in_array($paymentMethod, ['pix', 'boleto'], true) && strlen($payerCpf) !== 11 && $gateway->getId() === 'mercadopago') {
            if ($gateway instanceof \DomainSystem\Plugins\commerce\Services\Gateways\MercadoPagoGateway && !$gateway->isSandbox() && !$this->isDemoModeEnabled()) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'Por favor, informe seu CPF (11 dígitos) para emitir o ' . ($paymentMethod === 'pix' ? 'Pix' : 'Boleto Bancário') . '.',
                ], 422);
            }
        }

        $orderRef = 'ORD_' . date('YmdHis') . '_' . bin2hex(random_bytes(3));
        $customerNamePre = trim((string)(
            $request->input('customer_name')
            ?: $request->input('payer_name')
            ?: ($isPhysicalOrDropship
                ? ($this->session->get('customer_name') ?: $this->session->get('user_name') ?: $this->session->get('academy_student_name') ?: 'Cliente')
                : ($this->session->get('academy_student_name') ?: $this->session->get('customer_name') ?: $this->session->get('user_name') ?: 'Aluno'))
        ));
        $customerEmailPre = trim((string)(
            $request->input('customer_email')
            ?: $request->input('payer_email')
            ?: ($isPhysicalOrDropship
                ? ($this->session->get('customer_email') ?: $this->session->get('user_email') ?: $this->session->get('academy_student_email') ?: '')
                : ($this->session->get('academy_student_email') ?: $this->session->get('customer_email') ?: $this->session->get('user_email') ?: ''))
        ));

        $orderId = $this->orderRepo->createOrder([
            'user_id'        => $userId,
            'item_type'      => $itemType,
            'item_id'        => $courseId,
            'total'          => $total,
            'status'         => 'pending',
            'gateway'        => $gateway->getId(),
            'payment_method' => $paymentMethod,
            'order_ref'      => $orderRef,
            'metadata'       => [
                'currency'          => $activeCurrency,
                'country'           => \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCountry(),
                'product_title'     => (string)($course['title'] ?? ''),
                'sku'               => $selectedSku,
                'quantity'          => $quantity,
                'unit_price'        => $unitPrice,
                'origin_snapshot'   => $originSnapshot,
                'seller_info'       => $sellerInfo,
                'customer_name'     => $customerNamePre,
                'customer_email'    => $customerEmailPre,
                'customer_phone'    => $payerPhone,
                'customer_document' => $payerCpf,
                'shipping_address'  => [
                    'country'         => strtoupper(trim((string)($request->input('shipping_country') ?: \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCountry()))),
                    'birth_date'      => trim((string)($request->input('payer_birth_date') ?? ($request->input('birth_date') ?? ($this->session->get('customer_birth_date') ?: '')))),
                    'zip'             => $request->input('shipping_zip'),
                    'street'          => $request->input('shipping_street') ?? $request->input('shipping_address'),
                    'number'          => $request->input('shipping_number'),
                    'complement'      => $request->input('shipping_complement'),
                    'neighborhood'    => $request->input('shipping_neighborhood'),
                    'city'            => $request->input('shipping_city'),
                    'state'           => $request->input('shipping_state'),
                    'phone'           => $payerPhone,
                    'sku'             => $selectedSku,
                    'shipping_method' => $shippingMethod,
                    'shipping_price'  => $shippingPrice,
                ],
            ],
        ]);

        // Registra o order_ref como pertencente à sessão atual (permite acompanhamento seguro para guest checkout)
        $ownedRefs = $this->session->get('checkout_owned_order_refs', []);
        if (!is_array($ownedRefs)) {
            $ownedRefs = [];
        }
        $ownedRefs[] = $orderRef;
        $this->session->set('checkout_owned_order_refs', array_slice(array_values(array_unique($ownedRefs)), -20));

        $studentName = trim((string)(
            $request->input('customer_name')
            ?: $request->input('payer_name')
            ?: ($isPhysicalOrDropship
                ? ($this->session->get('customer_name') ?: $this->session->get('academy_student_name') ?: $this->session->get('user_name') ?: 'Cliente')
                : ($this->session->get('academy_student_name') ?: $this->session->get('customer_name') ?: $this->session->get('user_name') ?: 'Aluno'))
        ));
        $studentEmail = trim((string)(
            $request->input('customer_email')
            ?: $request->input('payer_email')
            ?: ($isPhysicalOrDropship
                ? ($this->session->get('customer_email') ?: $this->session->get('academy_student_email') ?: $this->session->get('user_email') ?: 'cliente@exemplo.com')
                : ($this->session->get('academy_student_email') ?: $this->session->get('customer_email') ?: $this->session->get('user_email') ?: 'aluno@exemplo.com'))
        ));

        // Dispara evento reativo de criação do pedido para inteligência de demanda e telemetria de dropship/físico
        if ($isPhysicalOrDropship && $this->dispatcher !== null) {
            $this->dispatcher->dispatch('dropship.order_created', [
                'order_id'          => $orderId,
                'order_ref'         => $orderRef,
                'user_id'           => $userId,
                'item_id'           => $courseId,
                'item_type'         => $itemType,
                'total'             => $total,
                'customer_name'     => $studentName,
                'customer_email'    => $studentEmail,
                'customer_phone'    => $payerPhone,
                'customer_document' => $payerCpf,
                'gateway'           => $gateway->getId(),
                'payment_method'    => $paymentMethod,
                'status'            => 'pending',
                'seller_info'       => $sellerInfo,
                'sku'               => $selectedSku,
                'shipping_method'   => $shippingMethod,
                'shipping_price'    => $shippingPrice,
            ]);
        }

        // Salva endereço e contato apenas para cliente autenticado (evita sobrescrita por e-mail de terceiros)
        $saveAddressToAccount = (bool)$request->input('save_address_to_account', true);
        $customerIdToSave = (int)$this->session->get('customer_id', 0);
        if ($isPhysicalOrDropship && $saveAddressToAccount && $customerIdToSave > 0 && $this->dropshipCustomerAddressSaver !== null) {
            $shipZipVal = trim((string)$request->input('shipping_zip', ''));
            $shipStreetVal = trim((string)($request->input('shipping_street') ?? $request->input('shipping_address') ?? ''));
            if ($shipZipVal !== '' && $shipStreetVal !== '') {
                ($this->dropshipCustomerAddressSaver)($customerIdToSave, $studentEmail, [
                    'shipping_zip'          => $shipZipVal,
                    'shipping_address'      => $shipStreetVal,
                    'shipping_number'       => trim((string)$request->input('shipping_number', '')),
                    'shipping_complement'   => trim((string)$request->input('shipping_complement', '')),
                    'shipping_neighborhood' => trim((string)$request->input('shipping_neighborhood', '')),
                    'shipping_city'         => trim((string)$request->input('shipping_city', '')),
                    'shipping_state'        => strtoupper(trim((string)$request->input('shipping_state', ''))),
                    'phone'                 => $payerPhone,
                    'cpf'                   => $payerCpf,
                ]);
            }
        }

        $qtySuffix = ($isPhysicalOrDropship && $quantity > 1) ? " ({$quantity}x)" : '';
        $orderData = [
            'order_ref'     => $orderRef,
            'item_id'       => $courseId,
            'item_type'     => $itemType,
            'total'         => $total,
            'currency'      => $activeCurrency,
            'description'   => $isPhysicalOrDropship ? ("Compra{$qtySuffix}: " . $course['title']) : ("Matrícula no Curso: " . $course['title']),
            'student_name'  => $studentName,
            'student_email' => $studentEmail,
            'payer_cpf'     => $payerCpf,
        ];

        $paymentResult = $gateway->processPayment($orderData, [
            'method'            => $paymentMethod,
            'card_token'        => $request->input('card_token'),
            'installments'      => $request->input('installments', 1),
            'payment_method_id' => $request->input('payment_method_id'),
            'payer_cpf'         => $payerCpf,
        ]);

        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if ($paymentResult->status === 'approved') {
            $snapshotCountry = strtoupper(trim((string)(
                $request->input('shipping_country')
                ?: \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCountry()
            )));
            $orderSnapshot = [
                'id'        => $orderId,
                'user_id'   => $userId,
                'item_id'   => $courseId,
                'item_type' => $itemType,
                'order_ref' => $orderRef,
                'total'     => $total,
                'currency'  => $activeCurrency,
                'metadata'  => [
                    'currency'          => $activeCurrency,
                    'country'           => $snapshotCountry,
                    'sku'               => $selectedSku,
                    'quantity'          => $quantity,
                    'unit_price'        => $unitPrice,
                    'origin_snapshot'   => $originSnapshot,
                    'seller_info'       => is_array($sellerInfo) ? $sellerInfo : [],
                    'customer_name'     => $studentName,
                    'customer_email'    => $studentEmail,
                    'customer_phone'    => $payerPhone,
                    'customer_document' => $payerCpf,
                    'shipping_address'  => [
                        'country'         => $snapshotCountry,
                        'zip'             => $request->input('shipping_zip'),
                        'street'          => $request->input('shipping_street') ?? $request->input('shipping_address'),
                        'number'          => $request->input('shipping_number'),
                        'complement'      => $request->input('shipping_complement'),
                        'neighborhood'    => $request->input('shipping_neighborhood'),
                        'city'            => $request->input('shipping_city'),
                        'state'           => $request->input('shipping_state'),
                        'phone'           => $payerPhone,
                        'sku'             => $selectedSku,
                        'shipping_method' => $shippingMethod,
                        'shipping_price'  => $shippingPrice,
                    ],
                ],
            ];

            $approvalRes = $this->approveViaCoordinator($orderSnapshot, $paymentResult->transactionId);
            $fulfillmentPending = ($approvalRes['outcome'] === 'fulfillment_pending');

            $message = $isPhysicalOrDropship
                ? ($fulfillmentPending
                    ? 'Pagamento aprovado! Estamos finalizando o registro do seu pedido.'
                    : 'Pagamento aprovado com sucesso! Estamos preparando o seu pedido.')
                : 'Pagamento aprovado com sucesso! Sua matrícula foi liberada.';

            return new JsonResponse([
                'success'      => true,
                'status'       => 'approved',
                'order_ref'    => $orderRef,
                'redirect_url' => $isPhysicalOrDropship
                    ? ($baseUrl . '/checkout/sucesso/' . urlencode($orderRef))
                    : ($baseUrl . '/aluno/painel'),
                'message'      => $message,
            ]);
        }

        if ($paymentResult->status === 'pending') {
            if (!empty($paymentResult->transactionId)) {
                try {
                    $this->orderRepo->updateStatus($orderId, 'pending', (string)$paymentResult->transactionId);
                } catch (\Throwable $e) {
                    // Mantém fluxo mesmo se falhar gravação do txId pendente
                }
            }
            $successUrl = $baseUrl . '/checkout/sucesso/' . urlencode($orderRef);
            if ($paymentResult->pixQrCode || $paymentResult->pixCopiaECola || $paymentResult->boletoUrl) {
                $expiresAt = trim((string)($paymentResult->rawPayload['expires_at'] ?? ''));
                if ($expiresAt === '' && ($paymentResult->pixQrCode || $paymentResult->pixCopiaECola)) {
                    $expiresAt = (new \DateTimeImmutable('+10 minutes', new \DateTimeZone('America/Sao_Paulo')))->format('Y-m-d\TH:i:s.000P');
                }
                $pendingData = [
                    'pix_qr_code'      => $paymentResult->pixQrCode,
                    'pix_copia_e_cola' => $paymentResult->pixCopiaECola,
                    'boleto_url'       => $paymentResult->boletoUrl,
                    'payment_method'   => (string)($paymentResult->paymentMethod ?: $paymentMethod),
                    'gateway'          => $gatewayId,
                    'expires_at'       => $expiresAt,
                    'saved_at'         => date('Y-m-d H:i:s'),
                ];
                $this->session->set('commerce_pending_payment_' . $orderRef, $pendingData);
                try {
                    $this->orderRepo->updateMetadata($orderId, ['pending_payment' => $pendingData]);
                } catch (\Throwable $e) {
                }
            }
            $payload = [
                'success'           => true,
                'status'            => 'pending',
                'order_ref'         => $orderRef,
                'payment_method'    => $paymentResult->paymentMethod,
                'pix_copia_e_cola'  => $paymentResult->pixCopiaECola,
                'pix_qr_code'       => $paymentResult->pixQrCode,
                'boleto_url'        => $paymentResult->boletoUrl,
                'success_url'       => $successUrl,
                'redirect_url'      => $paymentResult->redirectUrl,
                'message'           => $paymentResult->message,
            ];

            if (!empty($paymentResult->rawPayload['demo_mode']) || !empty($paymentResult->rawPayload['simulated'])) {
                $payload['demo_mode'] = true;
                $payload['simulated'] = true;
                $payload['warning'] = 'MODO DEMONSTRAÇÃO: Nenhum pagamento real foi processado.';
            }

            if ($this->alertService !== null) {
                try {
                    $this->alertService->notifyCheckoutAttempted([
                        'status'         => 'pending',
                        'order_ref'      => $orderRef,
                        'item_type'      => $itemType,
                        'item_id'        => $courseId,
                        'product_title'  => (string)($orderData['description'] ?? ''),
                        'total'          => $total,
                        'customer_name'  => $studentName,
                        'customer_email' => $studentEmail,
                        'customer_phone' => $payerPhone,
                        'gateway'        => $gatewayId,
                        'payment_method' => (string)($paymentResult->paymentMethod ?: $paymentMethod),
                    ]);
                } catch (\Throwable $e) {
                    error_log("[Commerce] Falha ao notificar tentativa de compra (pending) order={$orderRef}: " . $e->getMessage());
                }
            }

            return new JsonResponse($payload);
        }

        if ($this->alertService !== null) {
            try {
                $this->alertService->notifyCheckoutAttempted([
                    'status'         => 'failed',
                    'order_ref'      => $orderRef,
                    'item_type'      => $itemType,
                    'item_id'        => $courseId,
                    'product_title'  => (string)($orderData['description'] ?? ''),
                    'total'          => $total,
                    'customer_name'  => $studentName,
                    'customer_email' => $studentEmail,
                    'customer_phone' => $payerPhone,
                    'gateway'        => $gatewayId,
                    'payment_method' => $paymentMethod,
                    'failure_reason' => (string)($paymentResult->message ?: 'Falha ao processar o pagamento.'),
                ]);
            } catch (\Throwable $e) {
                error_log("[Commerce] Falha ao notificar tentativa de compra (failed) order={$orderRef}: " . $e->getMessage());
            }
        }

        return new JsonResponse([
            'success' => false,
            'status'  => 'failed',
            'message' => $paymentResult->message ?: 'Falha ao processar o pagamento.',
        ], 422);
    }

    /**
     * Consulta status do pedido para polling do Pix em tempo real: GET /checkout/status/{orderRef}
     */
    public function checkStatus(Request $request, string $orderRef): ResponseInterface
    {
        $order = $this->orderRepo->findByOrderRef($orderRef);
        if (!$order) {
            return new JsonResponse(['success' => false, 'paid' => false, 'message' => 'Pedido não encontrado.'], 404);
        }

        if (!$this->canAccessOrder($order)) {
            return new JsonResponse(['success' => false, 'paid' => false, 'message' => 'Acesso negado ao pedido.'], 403);
        }

        $status = (string)($order['status'] ?? 'pending');
        $isPaid = $status === 'paid';

        // Confirmação ativa (fallback de webhook): consulta a API oficial do gateway e delega ao
        // PaymentApprovalCoordinator (transição atômica pending -> paid + lease + fulfillment recuperável).
        if (!$isPaid && $status === 'pending' && (!empty($order['transaction_id']) || ($order['gateway'] ?? '') === 'infinitepay')) {
            $gwId = (string)($order['gateway'] ?? '');
            $gateway = $gwId !== '' ? $this->gatewayRegistry->get($gwId) : null;
            if ($gateway !== null && method_exists($gateway, 'checkPaymentStatus')) {
                $lookupKey = ($gwId === 'infinitepay') ? $orderRef : (string)$order['transaction_id'];
                $remote = $gateway->checkPaymentStatus($lookupKey);
                if (is_array($remote) && ($remote['status'] ?? '') === 'approved') {
                    $paidAmt = round((float)($remote['total'] ?? 0.0), 2);
                    $expectedAmt = round((float)($order['total'] ?? 0.0), 2);
                    if ($expectedAmt <= 0.0 || $paidAmt + 0.01 >= $expectedAmt) {
                        $txId = (string)($remote['transaction_id'] ?? $order['transaction_id'] ?? $orderRef);
                        $approvalRes = $this->approveViaCoordinator(
                            $order,
                            $txId,
                            ['order_ref' => $orderRef]
                        );
                        if (in_array($approvalRes['outcome'], ['approved', 'fulfillment_pending'], true)) {
                            $status = 'paid';
                            $isPaid = true;
                        } else {
                            $freshOrder = $this->orderRepo->findById((int)$order['id']);
                            if (is_array($freshOrder) && ($freshOrder['status'] ?? '') === 'paid') {
                                $status = 'paid';
                                $isPaid = true;
                            }
                        }
                    }
                }
            }
        }

        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isPhysicalOrder = in_array((string)($order['item_type'] ?? ''), ['dropship_product', 'dropship', 'product'], true);

        return new JsonResponse([
            'success'      => true,
            'status'       => $status,
            'paid'         => $isPaid,
            'order_ref'    => $orderRef,
            'redirect_url' => $isPhysicalOrder
                ? ($baseUrl . '/checkout/sucesso/' . urlencode($orderRef))
                : ($baseUrl . '/aluno/painel'),
        ]);
    }

    /**
     * Retorno após checkout no Stripe: GET /checkout/stripe/success
     */
    public function stripeSuccess(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $sessionId = (string)($request->input('session_id') ?? '');
        $orderRef = (string)($request->input('order_ref') ?? '');

        $order = $this->orderRepo->findByOrderRef($orderRef);
        if (!$order) {
            return Response::redirect($baseUrl . '/aluno/painel?payment_status=error&message=' . urlencode('Pedido não localizado.'));
        }

        $isPhysical = in_array((string)($order['item_type'] ?? ''), ['dropship_product', 'dropship', 'product'], true);
        $fallbackBase = $isPhysical ? ($baseUrl . '/minha-conta') : ($baseUrl . '/aluno/painel');
        $approvedRedirect = $isPhysical
            ? ($baseUrl . '/checkout/sucesso/' . urlencode($orderRef) . '?payment_status=approved&gateway=stripe')
            : ($baseUrl . '/aluno/painel?payment_status=approved&gateway=stripe&order_ref=' . urlencode($orderRef));
        $pendingRedirect = $isPhysical
            ? ($baseUrl . '/checkout/sucesso/' . urlencode($orderRef) . '?payment_status=pending&gateway=stripe')
            : ($baseUrl . '/aluno/painel?payment_status=pending&gateway=stripe&order_ref=' . urlencode($orderRef));

        if (($order['status'] ?? '') === 'paid') {
            return Response::redirect($approvedRedirect);
        }

        $gateway = $this->gatewayRegistry->get('stripe');
        if ($gateway instanceof \DomainSystem\Plugins\commerce\Services\Gateways\StripeGateway && !empty($sessionId) && $gateway->isConfigured()) {
            $verified = $gateway->verifySession($sessionId);
            if ($verified && ($verified['status'] ?? '') === 'approved') {
                if (array_key_exists('order_ref', $verified) && (string)$verified['order_ref'] !== $orderRef) {
                    return Response::redirect($fallbackBase . '?payment_status=error&message=' . urlencode('Sessão de pagamento não pertence a este pedido.'));
                }

                $expectedTotal = (float)($order['total'] ?? 0.0);
                $paidTotal = (float)($verified['total'] ?? 0.0);
                if ($expectedTotal > 0.0 && abs($paidTotal - $expectedTotal) > 0.01) {
                    error_log(sprintf(
                        '[commerce] Valor divergente no Stripe order=%s pago=%.2f esperado=%.2f',
                        $orderRef,
                        $paidTotal,
                        $expectedTotal
                    ));
                    return Response::redirect($fallbackBase . '?payment_status=error&message=' . urlencode('Valor do pagamento divergente do pedido.'));
                }

                $paidCurrency = strtoupper(trim((string)($verified['currency'] ?? '')));
                $rawMeta = $order['metadata'] ?? ($order['metadata_json'] ?? null);
                $orderMeta = is_array($rawMeta)
                    ? $rawMeta
                    : (is_string($rawMeta) ? (json_decode($rawMeta, true) ?: []) : []);
                $expectedCurrency = strtoupper(trim((string)($order['currency'] ?? ($orderMeta['currency'] ?? ''))));
                if ($paidCurrency !== '' && $expectedCurrency !== '' && $paidCurrency !== $expectedCurrency) {
                    error_log("[commerce] Moeda divergente no Stripe order={$orderRef} pago={$paidCurrency} esperado={$expectedCurrency}");
                    return Response::redirect($fallbackBase . '?payment_status=error&message=' . urlencode('Moeda do pagamento divergente do pedido.'));
                }

                $txId = (string)($verified['transaction_id'] ?? $sessionId);
                $this->approveViaCoordinator($order, $txId, ['order_ref' => $orderRef]);

                return Response::redirect($approvedRedirect);
            }
        }

        if ((!$gateway || !$gateway->isConfigured()) && !empty($sessionId) && $this->isDemoModeEnabled()) {
            $txId = 'STRIPE_DEMO_' . time();
            $this->approveViaCoordinator($order, $txId, ['order_ref' => $orderRef]);
            return Response::redirect($approvedRedirect);
        }

        return Response::redirect($pendingRedirect);
    }

    /**
     * Retorno após aprovação no PayPal: GET /checkout/paypal/success
     */
    public function paypalSuccess(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $token = (string)($request->input('token') ?? ''); // PayPal order ID
        $orderRef = (string)($request->input('order_ref') ?? '');

        $order = $this->orderRepo->findByOrderRef($orderRef);
        if (!$order) {
            return Response::redirect($baseUrl . '/aluno/painel?payment_status=error&message=' . urlencode('Pedido não localizado.'));
        }

        $isPhysical = in_array((string)($order['item_type'] ?? ''), ['dropship_product', 'dropship', 'product'], true);
        $fallbackBase = $isPhysical ? ($baseUrl . '/minha-conta') : ($baseUrl . '/aluno/painel');
        $approvedRedirect = $isPhysical
            ? ($baseUrl . '/checkout/sucesso/' . urlencode($orderRef) . '?payment_status=approved&gateway=paypal')
            : ($baseUrl . '/aluno/painel?payment_status=approved&gateway=paypal&order_ref=' . urlencode($orderRef));
        $pendingRedirect = $isPhysical
            ? ($baseUrl . '/checkout/sucesso/' . urlencode($orderRef) . '?payment_status=pending&gateway=paypal')
            : ($baseUrl . '/aluno/painel?payment_status=pending&gateway=paypal&order_ref=' . urlencode($orderRef));

        if (($order['status'] ?? '') === 'paid') {
            return Response::redirect($approvedRedirect);
        }

        $gateway = $this->gatewayRegistry->get('paypal');
        if ($gateway instanceof \DomainSystem\Plugins\commerce\Services\Gateways\PayPalGateway && !empty($token) && $gateway->isConfigured()) {
            $captured = $gateway->captureOrder($token);
            if ($captured && ($captured['status'] ?? '') === 'approved') {
                if (array_key_exists('order_ref', $captured) && (string)$captured['order_ref'] !== $orderRef) {
                    return Response::redirect($fallbackBase . '?payment_status=error&message=' . urlencode('Transação PayPal não pertence a este pedido.'));
                }

                $expectedTotal = (float)($order['total'] ?? 0.0);
                $paidTotal = (float)($captured['total'] ?? 0.0);
                if ($expectedTotal > 0.0 && abs($paidTotal - $expectedTotal) > 0.01) {
                    error_log(sprintf(
                        '[commerce] Valor divergente no PayPal order=%s pago=%.2f esperado=%.2f',
                        $orderRef,
                        $paidTotal,
                        $expectedTotal
                    ));
                    return Response::redirect($fallbackBase . '?payment_status=error&message=' . urlencode('Valor do pagamento divergente do pedido.'));
                }

                $paidCurrency = strtoupper(trim((string)($captured['currency'] ?? '')));
                $rawMeta = $order['metadata'] ?? ($order['metadata_json'] ?? null);
                $orderMeta = is_array($rawMeta)
                    ? $rawMeta
                    : (is_string($rawMeta) ? (json_decode($rawMeta, true) ?: []) : []);
                $expectedCurrency = strtoupper(trim((string)($order['currency'] ?? ($orderMeta['currency'] ?? ''))));
                if ($paidCurrency !== '' && $expectedCurrency !== '' && $paidCurrency !== $expectedCurrency) {
                    error_log("[commerce] Moeda divergente no PayPal order={$orderRef} pago={$paidCurrency} esperado={$expectedCurrency}");
                    return Response::redirect($fallbackBase . '?payment_status=error&message=' . urlencode('Moeda do pagamento divergente do pedido.'));
                }

                $txId = (string)($captured['transaction_id'] ?? $token);
                $this->approveViaCoordinator($order, $txId, ['order_ref' => $orderRef]);

                return Response::redirect($approvedRedirect);
            }
        }

        if ((!$gateway || !$gateway->isConfigured()) && !empty($token) && $this->isDemoModeEnabled()) {
            $txId = 'PAYPAL_DEMO_' . time();
            $this->approveViaCoordinator($order, $txId, ['order_ref' => $orderRef]);
            return Response::redirect($approvedRedirect);
        }

        return Response::redirect($pendingRedirect);
    }

    /**
     * Retorno após pagamento na InfinitePay: GET /checkout/infinitepay/success
     */
    public function infinitePaySuccess(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $orderRef = trim((string)($request->input('order_ref') ?? $request->input('order_nsu') ?? ''));
        $transactionNsu = trim((string)($request->input('transaction_nsu') ?? ''));
        $slug = trim((string)($request->input('slug') ?? $request->input('invoice_slug') ?? ''));

        $order = $orderRef !== '' ? $this->orderRepo->findByOrderRef($orderRef) : null;
        if (!$order) {
            return Response::redirect($baseUrl . '/minha-conta?payment_status=error&message=' . urlencode('Pedido não localizado.'));
        }

        $isPhysical = in_array((string)($order['item_type'] ?? ''), ['dropship_product', 'dropship', 'product'], true);
        $fallbackBase = $isPhysical ? ($baseUrl . '/minha-conta') : ($baseUrl . '/aluno/painel');
        $approvedRedirect = $isPhysical
            ? ($baseUrl . '/checkout/sucesso/' . urlencode($orderRef) . '?payment_status=approved&gateway=infinitepay')
            : ($baseUrl . '/aluno/painel?payment_status=approved&gateway=infinitepay&order_ref=' . urlencode($orderRef));
        $pendingRedirect = $isPhysical
            ? ($baseUrl . '/checkout/sucesso/' . urlencode($orderRef) . '?payment_status=pending&gateway=infinitepay')
            : ($baseUrl . '/aluno/painel?payment_status=pending&gateway=infinitepay&order_ref=' . urlencode($orderRef));

        if (($order['status'] ?? '') === 'paid') {
            return Response::redirect($approvedRedirect);
        }

        $gateway = $this->gatewayRegistry->get('infinitepay');
        if ($gateway instanceof \DomainSystem\Plugins\commerce\Services\Gateways\InfinitePayGateway && $gateway->isConfigured()) {
            $verified = $gateway->checkPaymentStatus(
                $orderRef,
                $transactionNsu !== '' ? $transactionNsu : null,
                $slug !== '' ? $slug : null
            );
            if (is_array($verified) && ($verified['status'] ?? '') === 'approved') {
                $expectedTotal = round((float)($order['total'] ?? 0.0), 2);
                $paidTotal = round((float)($verified['total'] ?? 0.0), 2);
                if ($expectedTotal > 0.0 && $paidTotal > 0.0 && ($paidTotal + 0.01) < $expectedTotal) {
                    error_log(sprintf(
                        '[commerce] Valor divergente na InfinitePay order=%s pago=%.2f esperado=%.2f',
                        $orderRef,
                        $paidTotal,
                        $expectedTotal
                    ));
                    return Response::redirect($fallbackBase . '?payment_status=error&message=' . urlencode('Valor do pagamento divergente do pedido.'));
                }

                $txId = (string)($verified['transaction_id'] ?? ($transactionNsu !== '' ? $transactionNsu : $orderRef));
                $this->approveViaCoordinator($order, $txId, ['order_ref' => $orderRef]);

                return Response::redirect($approvedRedirect);
            }
        }

        return Response::redirect($pendingRedirect);
    }

    private function canAccessOrder(array $order): bool
    {
        $role = (string)$this->session->get('user_role', '');
        if (in_array($role, ['admin', 'manager'], true)) {
            return true;
        }

        $orderRef = (string)($order['order_ref'] ?? '');
        $ownedRefs = $this->session->get('checkout_owned_order_refs', []);
        if ($orderRef !== '' && is_array($ownedRefs) && in_array($orderRef, $ownedRefs, true)) {
            return true;
        }

        $orderUserId = (int)($order['user_id'] ?? 0);
        if ($orderUserId <= 0) {
            return false;
        }

        $academyStudentId = $this->session->get('academy_logged_out')
            ? 0
            : (int)$this->session->get('academy_student_id', 0);

        $isPhysical = in_array((string)($order['item_type'] ?? ''), ['dropship_product', 'dropship', 'product'], true);
        $scopedIds = $isPhysical
            ? array_filter([
                (int)$this->session->get('customer_id', 0),
                $academyStudentId,
                (int)$this->session->get('user_id', 0),
            ])
            : array_filter([
                $academyStudentId,
                (int)$this->session->get('user_id', 0),
            ]);
        if (empty($scopedIds)) {
            return false;
        }
        return in_array($orderUserId, $scopedIds, true);
    }

    /**
     * Tela de Confirmação de Pedido: GET /checkout/sucesso/{orderRef}
     */
    public function orderSuccess(Request $request, string $orderRef): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $order = $this->orderRepo->findByOrderRef($orderRef);

        if (!$order || !$this->canAccessOrder($order)) {
            return Response::redirect($baseUrl . '/');
        }

        // Retorno do Mercado Pago Checkout Pro: captura payment_id / collection_id para confirmar ou habilitar polling
        $incomingPaymentId = trim((string)($request->input('payment_id') ?: ($request->input('collection_id') ?: '')));
        if (
            ($order['status'] ?? 'pending') === 'pending'
            && $incomingPaymentId !== ''
            && strtolower($incomingPaymentId) !== 'null'
            && preg_match('/^[A-Za-z0-9_-]{4,64}$/', $incomingPaymentId) === 1
            && ($order['gateway'] ?? '') === 'mercadopago'
        ) {
            $mpGateway = $this->gatewayRegistry->get('mercadopago');
            if ($mpGateway !== null && method_exists($mpGateway, 'checkPaymentStatus')) {
                try {
                    $remote = $mpGateway->checkPaymentStatus($incomingPaymentId);
                    if (is_array($remote)) {
                        $remoteRef = trim((string)($remote['order_ref'] ?? ''));
                        if ($remoteRef !== '' && $remoteRef === $orderRef) {
                            if (($remote['status'] ?? '') === 'approved') {
                                $paidAmt = round((float)($remote['total'] ?? 0.0), 2);
                                $expectedAmt = round((float)($order['total'] ?? 0.0), 2);
                                if ($expectedAmt <= 0.0 || $paidAmt + 0.01 >= $expectedAmt) {
                                    $txId = (string)($remote['transaction_id'] ?? $incomingPaymentId);
                                    $this->approveViaCoordinator($order, $txId, ['order_ref' => $orderRef]);
                                    $reloaded = $this->orderRepo->findByOrderRef($orderRef);
                                    if (is_array($reloaded)) {
                                        $order = $reloaded;
                                    }
                                }
                            } elseif (empty($order['transaction_id']) && !empty($order['id'])) {
                                $this->orderRepo->updateStatus((int)$order['id'], 'pending', $incomingPaymentId);
                                $order['transaction_id'] = $incomingPaymentId;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    // Fallback silencioso: webhook/polling assumem a confirmação
                }
            }
        }

        $itemId = (int)($order['item_id'] ?? 0);
        $itemType = (string)($order['item_type'] ?? 'course');
        $itemData = null;

        if ($this->itemResolver !== null) {
            $resolved = $this->itemResolver->resolve($itemType, $itemId)
                     ?? $this->itemResolver->resolve('dropship_product', $itemId)
                     ?? $this->itemResolver->resolve('product', $itemId);
            if ($resolved) {
                $itemData = [
                    'title' => $resolved->getTitle(),
                    'image' => $resolved->getThumbnailUrl(),
                    'price' => $resolved->getPrice(),
                ];
            }
        }

        if ($itemData === null && $this->courseRepo !== null) {
            $c = $this->courseRepo->findById($itemId);
            if ($c) {
                $itemData = [
                    'title' => $c['title'] ?? 'Curso',
                    'image' => $c['thumbnail'] ?? '',
                    'price' => $c['price'] ?? 0.0,
                ];
            }
        }

        // Obtém os dados do pedido de dropshipping via callback desacoplado injetado pelo container (DIP)
        $dropshipOrder = null;
        try {
            if ($this->dropshipOrderFinder !== null) {
                $dropshipOrder = ($this->dropshipOrderFinder)($orderRef);
            }
        } catch (\Throwable $e) {
            // Silencioso
        }

        $orderItems = [];
        if (!empty($order['id'])) {
            try {
                $orderItems = $this->orderRepo->findOrderItems((int)$order['id']);
            } catch (\Throwable $e) {
                $orderItems = [];
            }
        }

        $pendingPayment = null;
        if (!empty($order['metadata_json']) && is_string($order['metadata_json'])) {
            $decodedOrderMeta = json_decode($order['metadata_json'], true);
            if (is_array($decodedOrderMeta) && isset($decodedOrderMeta['pending_payment']) && is_array($decodedOrderMeta['pending_payment'])) {
                $pendingPayment = $decodedOrderMeta['pending_payment'];
            }
        }
        if ($pendingPayment === null) {
            $sessionPending = $this->session->get('commerce_pending_payment_' . $orderRef, null);
            if (is_array($sessionPending)) {
                $pendingPayment = $sessionPending;
            }
        }

        $googleMerchantId = $this->settings !== null
            ? (int)(preg_replace('/\D+/', '', (string)$this->settings->get('google_merchant_id', '')) ?: '0')
            : 0;
        $googleReviewsDeliveryDays = $this->settings !== null
            ? max(1, min(60, (int)$this->settings->get('google_reviews_delivery_days', 12)))
            : 12;

        $html = $this->renderView('front/success', [
            'baseUrl'                   => $baseUrl,
            'order'                     => $order,
            'item'                      => $itemData,
            'orderItems'                => $orderItems,
            'dropshipOrder'             => $dropshipOrder,
            'pendingPayment'            => $pendingPayment,
            'csrfToken'                 => (string)$this->session->getCsrfToken(),
            'googleMerchantId'          => $googleMerchantId,
            'googleReviewsDeliveryDays' => $googleReviewsDeliveryDays,
        ]);

        return new ViewResponse($html);
    }

    /**
     * Gera um novo QR Code PIX (validade 10 minutos) para um pedido ainda pendente:
     * POST /checkout/pix/regenerate/{orderRef}
     */
    public function regeneratePix(Request $request, string $orderRef): ResponseInterface
    {
        $token = (string)($request->input('csrf_token') ?? ($request->server['HTTP_X_CSRF_TOKEN'] ?? ''));
        $expectedToken = (string)$this->session->getCsrfToken();
        if ($token === '' || !hash_equals($expectedToken, $token)) {
            return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
        }

        $order = $this->orderRepo->findByOrderRef($orderRef);
        if (!$order || !$this->canAccessOrder($order)) {
            return new JsonResponse(['success' => false, 'message' => 'Pedido não localizado ou acesso negado.'], 404);
        }

        if (strtolower((string)($order['status'] ?? '')) !== 'pending') {
            return new JsonResponse(['success' => false, 'message' => 'Este pedido não está mais pendente de pagamento.'], 409);
        }

        $gatewayId = strtolower(trim((string)($order['gateway'] ?? 'mercadopago'))) ?: 'mercadopago';
        $gateway = $this->gatewayRegistry->get($gatewayId);
        if (!$gateway || !$gateway->isConfigured()) {
            return new JsonResponse(['success' => false, 'message' => 'Gateway PIX indisponível no momento.'], 422);
        }

        $meta = [];
        if (!empty($order['metadata_json']) && is_string($order['metadata_json'])) {
            $decoded = json_decode($order['metadata_json'], true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }

        $customerName = trim((string)($meta['customer_name'] ?? $this->session->get('customer_name', 'Cliente')));
        $customerEmail = trim((string)($meta['customer_email'] ?? $this->session->get('customer_email', '')));
        $customerCpf = preg_replace('/\D/', '', (string)($meta['customer_document'] ?? $this->session->get('customer_cpf', ''))) ?? '';
        $title = trim((string)($meta['item_title'] ?? $meta['product_title'] ?? "Pedido {$orderRef}"));

        $paymentResult = $gateway->processPayment([
            'order_ref'     => $orderRef,
            'item_id'       => (int)($order['item_id'] ?? 0),
            'item_type'     => (string)($order['item_type'] ?? 'dropship_product'),
            'total'         => round((float)($order['total'] ?? 0.0), 2),
            'description'   => "Pedido #{$orderRef}: {$title}",
            'student_name'  => $customerName,
            'student_email' => $customerEmail,
            'payer_name'    => $customerName,
            'payer_email'   => $customerEmail,
            'payer_cpf'     => $customerCpf,
        ], [
            'method'    => 'pix',
            'payer_cpf' => $customerCpf,
        ]);

        if (!$paymentResult->success || (!$paymentResult->pixQrCode && !$paymentResult->pixCopiaECola)) {
            return new JsonResponse([
                'success' => false,
                'message' => $paymentResult->message ?: 'Não foi possível gerar um novo QR Code PIX.',
            ], 422);
        }

        if (!empty($paymentResult->transactionId)) {
            $this->orderRepo->updateStatus((int)$order['id'], 'pending', (string)$paymentResult->transactionId);
        }

        $expiresAt = trim((string)($paymentResult->rawPayload['expires_at'] ?? ''));
        if ($expiresAt === '') {
            $expiresAt = (new \DateTimeImmutable('+10 minutes', new \DateTimeZone('America/Sao_Paulo')))->format('Y-m-d\TH:i:s.000P');
        }
        $pendingData = [
            'pix_qr_code'      => $paymentResult->pixQrCode,
            'pix_copia_e_cola' => $paymentResult->pixCopiaECola,
            'boleto_url'       => null,
            'payment_method'   => 'pix',
            'gateway'          => $gatewayId,
            'expires_at'       => $expiresAt,
            'saved_at'         => date('Y-m-d H:i:s'),
        ];
        $this->session->set('commerce_pending_payment_' . $orderRef, $pendingData);
        try {
            $this->orderRepo->updateMetadata((int)$order['id'], ['pending_payment' => $pendingData]);
        } catch (\Throwable $ignored) {
        }

        return new JsonResponse([
            'success'    => true,
            'expires_at' => $expiresAt,
            'message'    => 'Novo QR Code PIX gerado com validade de 10 minutos!',
        ]);
    }

    private function renderView(string $viewName, array $data = []): string
    {
        $viewFile = dirname(__DIR__) . '/views/' . ltrim($viewName, '/\\') . '.php';
        if (!is_file($viewFile)) {
            return "<h1>Checkout</h1><p>Visualização em configuração.</p>";
        }

        ob_start();
        extract($data, EXTR_SKIP);
        include $viewFile;
        return (string)ob_get_clean();
    }
}
