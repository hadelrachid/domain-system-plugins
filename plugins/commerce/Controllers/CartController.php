<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Controllers;

use DomainException;
use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\JsonResponse;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\commerce\Contracts\CartCheckoutValidatorInterface;
use DomainSystem\Plugins\commerce\Contracts\CommerceSettingsInterface;
use DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface;
use DomainSystem\Plugins\commerce\Contracts\PaymentGatewayRegistryInterface;
use DomainSystem\Plugins\commerce\Contracts\PurchasableItemResolverInterface;
use DomainSystem\Plugins\commerce\Contracts\SellerAwarePurchasableInterface;
use DomainSystem\Plugins\commerce\Contracts\ShoppingCartServiceInterface;
use DomainSystem\Plugins\commerce\Services\MerchantEmailAlertService;
use DomainSystem\Plugins\commerce\Services\PaymentApprovalCoordinator;
use Throwable;

/**
 * Controlador síncrono do Carrinho de Compras e Checkout Multi-Item (SRP / DIP).
 */
final class CartController
{
    private const SESSION_CART_KEY = 'commerce_cart_session_key';
    /** Limite máximo de unidades por produto dropshipping em um mesmo pedido (Receita Federal / fornecedor). */
    public const MAX_DROPSHIP_QTY_PER_ITEM = 3;
    /** @var list<string> Gateways apenas de webhook externo (não aceitam cobrança direta no checkout) */
    private const WEBHOOK_ONLY_GATEWAYS = ['hotmart', 'eduzz', 'monetizze', 'clickbank'];

    /** @var callable|null */
    private $dropshipCustomerFinder;
    /** @var callable|null */
    private $dropshipCustomerAddressSaver;

    public function __construct(
        private readonly SessionManagerInterface $session,
        private readonly ShoppingCartServiceInterface $cartService,
        private readonly CartCheckoutValidatorInterface $validator,
        private readonly PurchasableItemResolverInterface $itemResolver,
        private readonly OrderRepositoryInterface $orderRepo,
        private readonly PaymentGatewayRegistryInterface $gatewayRegistry,
        private readonly PaymentApprovalCoordinator $approvalCoordinator,
        private readonly ?MerchantEmailAlertService $alertService = null,
        private readonly ?CommerceSettingsInterface $settings = null,
        ?callable $dropshipCustomerFinder = null,
        ?callable $dropshipCustomerAddressSaver = null,
        private readonly ?EventDispatcherInterface $dispatcher = null
    ) {
        $this->dropshipCustomerFinder = $dropshipCustomerFinder;
        $this->dropshipCustomerAddressSaver = $dropshipCustomerAddressSaver;
    }

    /**
     * Tela do Carrinho: GET /carrinho
     */
    public function showCart(Request $request): ResponseInterface
    {
        $cart = $this->resolveCurrentCart();
        $validation = !empty($cart['items']) ? $this->validator->validate($cart) : [
            'valid'          => false,
            'items'          => [],
            'divergences'    => [],
            'subtotal'       => 0.0,
            'shipping_total' => 0.0,
            'total'          => 0.0,
        ];
        $sellerGroups = $this->groupItemsBySeller(!empty($validation['items']) ? $validation['items'] : ($cart['items'] ?? []));
        $authUserId = $this->resolveAuthenticatedUserId();
        $isLoggedIn = $authUserId > 0;
        $cartHistory = $isLoggedIn
            ? $this->cartService->getUserHistory($authUserId, 20)
            : $this->cartService->getHistory((string)($cart['id'] ?? ''), 20);
        $csrfToken = (string)$this->session->getCsrfToken();
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        ob_start();
        require dirname(__DIR__) . '/views/front/cart.php';
        $html = (string)ob_get_clean();

        return new ViewResponse($html);
    }

    /**
     * API JSON do Carrinho: GET /api/cart
     */
    public function getCartJson(Request $request): ResponseInterface
    {
        $cart = $this->resolveCurrentCart();
        $sellerGroups = $this->groupItemsBySeller($cart['items'] ?? []);
        return new JsonResponse([
            'success'       => true,
            'cart'          => $cart,
            'seller_groups' => $sellerGroups,
            'logged_in'     => $this->resolveAuthenticatedUserId() > 0,
            'csrf_token'    => (string)$this->session->getCsrfToken(),
        ]);
    }

    /**
     * Adiciona item ao carrinho: POST /api/cart/add
     */
    public function addItem(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
        }

        $itemType = trim((string)($request->input('item_type', 'dropship_product')));
        $itemId = (int)$request->input('item_id', 0);
        $sku = trim((string)$request->input('sku', ''));
        $quantity = max(1, min(99, (int)$request->input('quantity', 1)));
        $clearOnConflict = filter_var($request->input('clear_on_conflict', false), FILTER_VALIDATE_BOOLEAN);

        if ($itemId <= 0) {
            return new JsonResponse(['success' => false, 'message' => 'Item inválido.'], 422);
        }

        $context = $sku !== '' ? ['sku' => $sku] : [];
        $resolved = $this->itemResolver->resolve($itemType, $itemId, $context);
        if ($resolved === null || !$resolved->isAvailable()) {
            return new JsonResponse(['success' => false, 'message' => 'Produto indisponível no momento.'], 404);
        }

        if ($sku === '' && method_exists($resolved, 'requiresVariantSelection') && $resolved->requiresVariantSelection()) {
            return new JsonResponse([
                'success' => false,
                'code'    => 'variant_required',
                'message' => 'Selecione a variação desejada (cor/tamanho) antes de adicionar ao carrinho.',
            ], 422);
        }
        if ($sku !== '' && method_exists($resolved, 'hasInvalidSku') && $resolved->hasInvalidSku()) {
            return new JsonResponse([
                'success' => false,
                'code'    => 'invalid_sku',
                'message' => 'A variação selecionada é inválida ou não está mais disponível.',
            ], 422);
        }

        $resolvedType = $resolved->getItemType();
        $cart = $this->resolveCurrentCart();
        $cartId = (string)$cart['id'];

        if ($resolvedType === 'dropship_product') {
            $existingQty = 0;
            foreach ((array)($cart['items'] ?? []) as $cartItem) {
                if (
                    (string)($cartItem['item_type'] ?? '') === $resolvedType
                    && (int)($cartItem['item_id'] ?? 0) === $resolved->getId()
                    && (string)($cartItem['sku'] ?? '') === $sku
                ) {
                    $existingQty += max(0, (int)($cartItem['quantity'] ?? 0));
                }
            }
            if (($existingQty + $quantity) > self::MAX_DROPSHIP_QTY_PER_ITEM) {
                return new JsonResponse([
                    'success' => false,
                    'code'    => 'max_quantity_exceeded',
                    'message' => 'Limite máximo de ' . self::MAX_DROPSHIP_QTY_PER_ITEM . ' unidades por produto em um único pedido (regra do fornecedor e envio seguro).',
                ], 422);
            }
        }

        $sellerName = 'Loja Oficial';
        $origin = 'UNKNOWN';
        if ($resolved instanceof SellerAwarePurchasableInterface) {
            $sellerInfo = $resolved->getSellerInfo();
            $storeName = trim((string)($sellerInfo['store_name'] ?? ''));
            if ($storeName !== '') {
                $sellerName = $storeName;
            }
            $shipFrom = strtoupper(trim((string)($sellerInfo['ship_from'] ?? 'UNKNOWN')));
            if ($shipFrom !== '') {
                $origin = $shipFrom;
            }
        }

        $snapshot = [
            'title'       => $resolved->getTitle(),
            'unit_price'  => round($resolved->getPrice(), 2),
            'currency'    => \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCurrency(),
            'store_scope' => $resolvedType,
            'metadata'    => [
                'thumbnail'       => $resolved->getThumbnailUrl(),
                'seller_name'     => $sellerName,
                'origin_snapshot' => $origin,
            ],
        ];

        try {
            $updatedCart = $this->cartService->addItem($cartId, $resolvedType, $resolved->getId(), $sku, $quantity, $snapshot);
        } catch (DomainException $e) {
            if ($clearOnConflict) {
                $this->cartService->clear($cartId);
                $updatedCart = $this->cartService->addItem($cartId, $resolvedType, $resolved->getId(), $sku, $quantity, $snapshot);
            } else {
                return new JsonResponse([
                    'success' => false,
                    'code'    => 'scope_conflict',
                    'message' => $e->getMessage(),
                ], 409);
            }
        }

        return new JsonResponse([
            'success' => true,
            'message' => 'Item adicionado ao carrinho!',
            'cart'    => $updatedCart,
        ]);
    }

    /**
     * Atualiza quantidade de um item: POST /api/cart/update
     */
    public function updateItem(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
        }

        $itemType = trim((string)$request->input('item_type', 'dropship_product'));
        $itemId = (int)$request->input('item_id', 0);
        $sku = trim((string)$request->input('sku', ''));
        $quantity = (int)$request->input('quantity', 0);

        if ($itemType === 'dropship_product' && $quantity > self::MAX_DROPSHIP_QTY_PER_ITEM) {
            return new JsonResponse([
                'success' => false,
                'code'    => 'max_quantity_exceeded',
                'message' => 'Limite máximo de ' . self::MAX_DROPSHIP_QTY_PER_ITEM . ' unidades por produto em um único pedido (regra do fornecedor e envio seguro).',
            ], 422);
        }

        $cart = $this->resolveCurrentCart();
        $updated = $this->cartService->updateQuantity((string)$cart['id'], $itemType, $itemId, $sku, $quantity);

        return new JsonResponse([
            'success' => true,
            'cart'    => $updated,
        ]);
    }

    /**
     * Remove um item do carrinho: POST /api/cart/remove
     */
    public function removeItem(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
        }

        $itemType = trim((string)$request->input('item_type', 'dropship_product'));
        $itemId = (int)$request->input('item_id', 0);
        $sku = trim((string)$request->input('sku', ''));

        $cart = $this->resolveCurrentCart();
        $updated = $this->cartService->removeItem((string)$cart['id'], $itemType, $itemId, $sku);

        return new JsonResponse([
            'success' => true,
            'cart'    => $updated,
        ]);
    }

    /**
     * Cancela um item específico do carrinho registrando motivo no histórico comportamental: POST /api/cart/cancel
     */
    public function cancelItem(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
        }

        $itemType = trim((string)$request->input('item_type', 'dropship_product'));
        $itemId = (int)$request->input('item_id', 0);
        $sku = trim((string)$request->input('sku', ''));
        $reason = trim((string)$request->input('reason', 'cancelado_pelo_cliente'));

        $cart = $this->resolveCurrentCart();
        $updated = $this->cartService->cancelItem((string)$cart['id'], $itemType, $itemId, $sku, $reason);

        return new JsonResponse([
            'success' => true,
            'cart'    => $updated,
        ]);
    }

    /**
     * Limpa todos os itens do carrinho: POST /api/cart/clear
     */
    public function clearCart(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
        }

        $cart = $this->resolveCurrentCart();
        $this->cartService->clear((string)$cart['id']);
        $fresh = $this->cartService->getCart((string)$cart['id']);

        return new JsonResponse([
            'success' => true,
            'cart'    => $fresh,
        ]);
    }

    /**
     * Valida preços e estoque do carrinho antes do checkout: POST /api/cart/validate
     */
    public function validateCart(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
        }

        $cart = $this->resolveCurrentCart();
        $validation = $this->validator->validate($cart);

        return new JsonResponse([
            'success'    => $validation['valid'],
            'validation' => $validation,
        ], $validation['valid'] ? 200 : 409);
    }

    /**
     * Tela de Checkout Multi-Item: GET /checkout/carrinho
     */
    public function showCartCheckout(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        // Verificação obrigatória de login antes de concluir compra (igual ao CheckoutController)
        $authUserId = $this->resolveAuthenticatedUserId();
        if ($authUserId <= 0) {
            $checkoutUri = $baseUrl . '/checkout/carrinho';
            $this->session->setFlash('info', '🛍️ Para concluir a compra do seu carrinho, entre na sua conta ou cadastre-se ao lado. Você voltará automaticamente para finalizar o pedido!');
            return Response::redirect($baseUrl . '/entrar?redirect=' . urlencode($checkoutUri));
        }

        $cart = $this->resolveCurrentCart();
        $validation = $this->validator->validate($cart);

        if (!$validation['valid']) {
            return Response::redirect($baseUrl . '/carrinho');
        }

        $sellerGroups = $this->groupItemsBySeller($validation['items']);
        $prefillCustomer = $this->resolvePrefillCustomer($authUserId);

        $gateways = [];
        foreach ($this->gatewayRegistry->getAll() as $gw) {
            $gwId = strtolower((string)$gw->getId());
            if (in_array($gwId, self::WEBHOOK_ONLY_GATEWAYS, true)) {
                continue;
            }
            if (!$gw->isConfigured()) {
                continue;
            }
            if ($this->settings !== null) {
                $isEnabled = (bool)$this->settings->get($gwId . '_enabled', $gwId === 'mercadopago');
                if (!$isEnabled) {
                    continue;
                }
            }
            $gateways[] = $gw;
        }
        $csrfToken = (string)$this->session->getCsrfToken();
        $pixLogoUrl = $this->resolvePaymentLogoUrl('pix', $baseUrl);
        $infinitePayLogoUrl = $this->resolvePaymentLogoUrl('infinitepay', $baseUrl);

        ob_start();
        require dirname(__DIR__) . '/views/front/cart_checkout.php';
        $html = (string)ob_get_clean();

        return new ViewResponse($html);
    }

    /**
     * Processa o Checkout Multi-Item: POST /checkout/carrinho/process
     */
    public function processCartCheckout(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['success' => false, 'message' => 'Token CSRF inválido.'], 403);
        }

        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $authUserId = $this->resolveAuthenticatedUserId();
        if ($authUserId <= 0) {
            return new JsonResponse([
                'success'        => false,
                'requires_login' => true,
                'login_url'      => $baseUrl . '/entrar?redirect=' . urlencode($baseUrl . '/checkout/carrinho'),
                'message'        => 'Faça login ou cadastre-se para concluir sua compra.',
            ], 401);
        }

        $cart = $this->resolveCurrentCart();
        $validation = $this->validator->validate($cart);
        if (!$validation['valid']) {
            return new JsonResponse([
                'success'     => false,
                'message'     => 'Há divergências de preço ou disponibilidade no carrinho. Revise antes de pagar.',
                'divergences' => $validation['divergences'],
                'subtotal'    => $validation['subtotal'],
            ], 409);
        }

        $gatewayId = strtolower(trim((string)$request->input('gateway', 'mercadopago')));
        $paymentMethod = strtolower(trim((string)$request->input('payment_method', 'pix')));
        if (in_array($gatewayId, self::WEBHOOK_ONLY_GATEWAYS, true)) {
            return new JsonResponse(['success' => false, 'message' => 'Este gateway não suporta checkout direto pelo carrinho.'], 422);
        }
        $gateway = $this->gatewayRegistry->get($gatewayId);
        if ($this->dispatcher !== null && method_exists($this->dispatcher, 'applyFilters')) {
            try {
                $filteredGateway = $this->dispatcher->applyFilters('commerce.resolve_gateway', $gateway, [
                    'gateway_id'     => $gatewayId,
                    'payment_method' => $paymentMethod,
                ]);
                if ($filteredGateway instanceof \DomainSystem\Plugins\commerce\Contracts\PaymentGatewayInterface) {
                    $gateway = $filteredGateway;
                }
            } catch (Throwable $ignored) {
            }
        }
        if ($gateway === null || !$gateway->isConfigured()) {
            return new JsonResponse(['success' => false, 'message' => 'Gateway de pagamento inválido ou não configurado.'], 422);
        }
        if ($this->settings !== null) {
            $allSettings = $this->settings->all();
            $enabledKey = $gatewayId . '_enabled';
            if (is_array($allSettings) && array_key_exists($enabledKey, $allSettings) && !$allSettings[$enabledKey]) {
                return new JsonResponse(['success' => false, 'message' => 'Este meio de pagamento está desativado no momento.'], 409);
            }
        }

        $customerName = trim((string)$request->input('customer_name', (string)$this->session->get('user_name', 'Cliente')));
        $customerEmail = strtolower(trim((string)$request->input('customer_email', (string)$this->session->get('user_email', ''))));
        $customerCpf = preg_replace('/\D/', '', trim((string)$request->input('customer_cpf', ''))) ?? '';
        $customerPhone = trim((string)$request->input('customer_phone', ''));

        if ($customerEmail === '' || !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
            return new JsonResponse(['success' => false, 'message' => 'Informe um e-mail válido para continuar.'], 422);
        }

        if (
            in_array($paymentMethod, ['pix', 'boleto'], true)
            && strlen($customerCpf) !== 11
            && $gateway instanceof \DomainSystem\Plugins\commerce\Services\Gateways\MercadoPagoGateway
            && !$gateway->isSandbox()
        ) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Por favor, informe seu CPF (11 dígitos) para emitir o ' . ($paymentMethod === 'pix' ? 'PIX' : 'Boleto Bancário') . '.',
            ], 422);
        }

        $shippingTotal = round((float)($validation['shipping_total'] ?? 0.0), 2);
        $shippingCountry = strtoupper(trim((string)($request->input('shipping_country') ?: \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCountry())));
        $shippingAddress = [
            'country'         => $shippingCountry,
            'zip'             => trim((string)$request->input('shipping_zip', '')),
            'street'          => trim((string)$request->input('shipping_street', '')),
            'number'          => trim((string)$request->input('shipping_number', '')),
            'complement'      => trim((string)$request->input('shipping_complement', '')),
            'neighborhood'    => trim((string)$request->input('shipping_neighborhood', '')),
            'city'            => trim((string)$request->input('shipping_city', '')),
            'state'           => strtoupper(trim((string)$request->input('shipping_state', ''))),
            'phone'           => $customerPhone,
            'shipping_method' => $shippingTotal > 0.0 ? 'Frete Padrão' : 'Frete Grátis',
            'shipping_price'  => $shippingTotal,
        ];

        $validatedItems = $validation['items'];
        $hasPhysicalItem = false;
        foreach ($validatedItems as $vItem) {
            if (in_array((string)($vItem['item_type'] ?? ''), ['dropship_product', 'physical_product', 'dropship', 'product'], true)) {
                $hasPhysicalItem = true;
                break;
            }
        }
        if ($hasPhysicalItem) {
            $rawPhoneDigits = preg_replace('/\D+/', '', $customerPhone) ?? '';
            $minPhoneDigits = ($shippingCountry === 'BR') ? 10 : 8;
            if (strlen($rawPhoneDigits) < $minPhoneDigits) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'Informe seu WhatsApp / Telefone com DDD para recebimento do rastreio e contato da transportadora.',
                ], 422);
            }
            if ($shippingCountry === 'BR' && !in_array(strlen($customerCpf), [11, 14], true)) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'Informe seu CPF (11 dígitos) ou CNPJ (14 dígitos) — obrigatório pela Receita Federal para entrega no Brasil.',
                ], 422);
            }
            if (
                $shippingAddress['zip'] === ''
                || $shippingAddress['street'] === ''
                || $shippingAddress['number'] === ''
                || $shippingAddress['city'] === ''
                || ($shippingCountry === 'BR' && ($shippingAddress['neighborhood'] === '' || strlen($shippingAddress['state']) < 2))
            ) {
                return new JsonResponse([
                    'success' => false,
                    'message' => 'Preencha seu endereço completo de entrega (CEP, rua, número, bairro, cidade e estado) antes de finalizar o pagamento.',
                ], 422);
            }
        }
        $firstItem = $validatedItems[0];
        $total = round((float)($validation['total'] ?? $validation['subtotal']), 2);

        // Trava extensível pré-cobrança (ex.: teto de segurança do dropship_sandbox em modo simulação)
        if ($this->dispatcher !== null) {
            $guardDecision = $this->dispatcher->applyFilters(
                'commerce.checkout.before_process',
                ['allowed' => true, 'message' => ''],
                [
                    'total'          => $total,
                    'items'          => $validatedItems,
                    'gateway'        => $gatewayId,
                    'payment_method' => $paymentMethod,
                ]
            );
            if (is_array($guardDecision) && array_key_exists('allowed', $guardDecision) && $guardDecision['allowed'] === false) {
                return new JsonResponse([
                    'success' => false,
                    'code'    => 'checkout_guard_blocked',
                    'message' => (string)($guardDecision['message'] ?? 'Checkout bloqueado por trava de segurança.'),
                ], 409);
            }
        }

        $activeCurrency = \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCurrency();
        if (strtolower($paymentMethod) === 'pix' && !\DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::isPixAllowed($activeCurrency)) {
            return new JsonResponse([
                'success' => false,
                'message' => "O método Pix está disponível apenas para cobranças em BRL (moeda atual da loja: {$activeCurrency}).",
            ], 422);
        }

        $userId = $authUserId;
        $orderRef = 'ORD_' . date('YmdHis') . '_' . bin2hex(random_bytes(3));
        $summaryTitle = count($validatedItems) > 1
            ? sprintf('%s (+%d item(ns))', (string)($firstItem['title'] ?? 'Produto'), count($validatedItems) - 1)
            : (string)($firstItem['title'] ?? 'Produto');

        $activeCountry = \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::resolveActiveCountry();
        if (empty($shippingAddress['country'])) {
            $shippingAddress['country'] = strtoupper(trim((string)($request->input('shipping_country', '') ?: $activeCountry)));
        }
        $reqBirthDate = trim((string)($request->input('customer_birth_date') ?? ($request->input('birth_date') ?? '')));
        if ($reqBirthDate !== '') {
            $shippingAddress['birth_date'] = $reqBirthDate;
        }

        $orderId = $this->orderRepo->createOrder([
            'user_id'        => $userId,
            'item_type'      => (string)$firstItem['item_type'],
            'item_id'        => (int)$firstItem['item_id'],
            'total'          => $total,
            'status'         => 'pending',
            'gateway'        => $gatewayId,
            'payment_method' => $paymentMethod,
            'order_ref'      => $orderRef,
            'metadata'       => [
                'currency'          => $activeCurrency,
                'country'           => $shippingAddress['country'],
                'cart_id'           => (string)$cart['id'],
                'items_count'       => count($validatedItems),
                'item_title'        => $summaryTitle,
                'sku'               => (string)($firstItem['sku'] ?? ''),
                'quantity'          => (int)($firstItem['quantity'] ?? 1),
                'unit_price'        => (float)($firstItem['unit_price'] ?? $total),
                'shipping_price'    => $shippingTotal,
                'customer_name'     => $customerName,
                'customer_email'    => $customerEmail,
                'customer_document' => $customerCpf,
                'customer_phone'    => $customerPhone,
                'shipping_address'  => $shippingAddress,
            ],
            'items'          => $validatedItems,
        ]);

        // Registra posse do pedido na sessão para permitir acesso a /checkout/sucesso/{orderRef}
        $ownedRefs = $this->session->get('checkout_owned_order_refs', []);
        if (!is_array($ownedRefs)) {
            $ownedRefs = [];
        }
        if (!in_array($orderRef, $ownedRefs, true)) {
            $ownedRefs[] = $orderRef;
            if (count($ownedRefs) > 25) {
                $ownedRefs = array_slice($ownedRefs, -25);
            }
            $this->session->set('checkout_owned_order_refs', $ownedRefs);
        }

        // Salva endereço e contato na conta do cliente autenticado para próximas compras
        $isPhysicalCart = in_array((string)$firstItem['item_type'], ['dropship_product', 'dropship', 'product'], true);
        $customerIdToSave = (int)$this->session->get('customer_id', 0);
        if ($isPhysicalCart && $customerIdToSave > 0 && $this->dropshipCustomerAddressSaver !== null) {
            if ($shippingAddress['zip'] !== '' && $shippingAddress['street'] !== '') {
                try {
                    ($this->dropshipCustomerAddressSaver)($customerIdToSave, $customerEmail, [
                        'shipping_zip'          => $shippingAddress['zip'],
                        'shipping_address'      => $shippingAddress['street'],
                        'shipping_number'       => $shippingAddress['number'],
                        'shipping_complement'   => $shippingAddress['complement'],
                        'shipping_neighborhood' => $shippingAddress['neighborhood'],
                        'shipping_city'         => $shippingAddress['city'],
                        'shipping_state'        => $shippingAddress['state'],
                        'phone'                 => $customerPhone,
                        'cpf'                   => $customerCpf,
                    ]);
                } catch (Throwable $ignored) {
                }
            }
        }

        if ($isPhysicalCart && $this->dispatcher !== null) {
            try {
                $this->dispatcher->dispatch('dropship.order_created', [
                    'order_id'          => $orderId,
                    'order_ref'         => $orderRef,
                    'user_id'           => $userId,
                    'item_id'           => (int)$firstItem['item_id'],
                    'item_type'         => (string)$firstItem['item_type'],
                    'total'             => $total,
                    'customer_name'     => $customerName,
                    'customer_email'    => $customerEmail,
                    'customer_phone'    => $customerPhone,
                    'customer_document' => $customerCpf,
                    'gateway'           => $gatewayId,
                    'payment_method'    => $paymentMethod,
                    'status'            => 'pending',
                    'shipping_price'    => $shippingTotal,
                    'items_count'       => count($validatedItems),
                ]);
            } catch (Throwable $ignored) {
            }
        }

        try {
            $paymentResult = $gateway->processPayment(
                [
                    'order_ref'      => $orderRef,
                    'item_type'      => (string)$firstItem['item_type'],
                    'item_id'        => (int)$firstItem['item_id'],
                    'is_cart'        => true,
                    'total'          => $total,
                    'amount'         => $total,
                    'currency'       => $activeCurrency,
                    'description'    => sprintf('Pedido #%s (%d itens)', $orderRef, count($validatedItems)),
                    'student_name'   => $customerName,
                    'student_email'  => $customerEmail,
                    'payer_name'     => $customerName,
                    'payer_email'    => $customerEmail,
                    'payer_cpf'      => $customerCpf,
                    'customer_phone' => $customerPhone,
                    'items'          => $validatedItems,
                ],
                [
                    'method'         => $paymentMethod,
                    'payment_method' => $paymentMethod,
                    'card_token'     => trim((string)$request->input('card_token', '')),
                    'installments'   => max(1, (int)$request->input('installments', 1)),
                ]
            );
        } catch (Throwable $e) {
            return new JsonResponse(['success' => false, 'message' => 'Falha ao iniciar pagamento: ' . $e->getMessage()], 502);
        }

        if (!$paymentResult->success) {
            if ($this->alertService !== null) {
                try {
                    $this->alertService->notifyCheckoutAttempted([
                        'order_ref'      => $orderRef,
                        'product_title'  => $summaryTitle,
                        'total'          => $total,
                        'customer_name'  => $customerName,
                        'customer_email' => $customerEmail,
                        'customer_phone' => $customerPhone,
                        'gateway'        => $gatewayId,
                        'payment_method' => $paymentMethod,
                        'status'         => 'failed',
                        'error_message'  => $paymentResult->message,
                    ]);
                } catch (Throwable $ignored) {
                }
            }
            return new JsonResponse([
                'success' => false,
                'message' => $paymentResult->message ?: 'Pagamento recusado pelo gateway.',
            ], 402);
        }

        if ($paymentResult->transactionId !== null && $paymentResult->transactionId !== '') {
            $this->orderRepo->updateStatus($orderId, 'pending', $paymentResult->transactionId);
        }

        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $this->cartService->markConverted((string)$cart['id']);

        if ($paymentResult->status === 'approved') {
            $orderSnapshot = $this->orderRepo->findById($orderId) ?? ['id' => $orderId, 'order_ref' => $orderRef];
            $approval = $this->approvalCoordinator->approve($orderSnapshot, $paymentResult->transactionId, [
                'items' => $validatedItems,
            ]);

            return new JsonResponse([
                'success'             => true,
                'status'              => 'approved',
                'order_ref'           => $orderRef,
                'fulfillment_pending' => $approval['outcome'] === 'fulfillment_pending',
                'redirect_url'        => $baseUrl . '/checkout/sucesso/' . urlencode($orderRef),
            ]);
        }

        if ($this->alertService !== null) {
            try {
                $this->alertService->notifyCheckoutAttempted([
                    'order_ref'      => $orderRef,
                    'product_title'  => $summaryTitle,
                    'total'          => $total,
                    'customer_name'  => $customerName,
                    'customer_email' => $customerEmail,
                    'customer_phone' => $customerPhone,
                    'gateway'        => $gatewayId,
                    'payment_method' => $paymentMethod,
                    'status'         => 'pending',
                ]);
            } catch (Throwable $ignored) {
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
                'payment_method'   => $paymentMethod,
                'gateway'          => $gatewayId,
                'expires_at'       => $expiresAt,
                'saved_at'         => date('Y-m-d H:i:s'),
            ];
            $this->session->set('commerce_pending_payment_' . $orderRef, $pendingData);
            try {
                $this->orderRepo->updateMetadata($orderId, ['pending_payment' => $pendingData]);
            } catch (Throwable $ignored) {
            }
        }

        return new JsonResponse([
            'success'          => true,
            'status'           => $paymentResult->status,
            'order_ref'        => $orderRef,
            'pix_qr_code'      => $paymentResult->pixQrCode,
            'pix_copia_e_cola' => $paymentResult->pixCopiaECola,
            'boleto_url'       => $paymentResult->boletoUrl,
            'success_url'      => $successUrl,
            'redirect_url'     => $paymentResult->redirectUrl ?: $successUrl,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveCurrentCart(string $defaultScope = 'default'): array
    {
        $userId = $this->resolveAuthenticatedUserId();
        $sessionKey = (string)$this->session->get(self::SESSION_CART_KEY, '');
        if ($sessionKey === '') {
            $sessionKey = 'csess_' . bin2hex(random_bytes(10));
            $this->session->set(self::SESSION_CART_KEY, $sessionKey);
        }

        // P1: Se o cliente acabou de autenticar e tinha um carrinho anônimo na sessão, mescla automaticamente sem duplicar itens.
        if ($userId > 0) {
            $guestCart = $this->cartService->getOrCreateCart(null, $sessionKey, $defaultScope);
            if (!empty($guestCart['id']) && empty($guestCart['user_id']) && !empty($guestCart['items'])) {
                try {
                    $merged = $this->cartService->mergeGuestCartIntoUser((string)$guestCart['id'], $userId);
                    if (is_array($merged)) {
                        return $merged;
                    }
                } catch (Throwable $ignored) {
                }
            }
        }

        return $this->cartService->getOrCreateCart(
            $userId > 0 ? $userId : null,
            $sessionKey,
            $defaultScope
        );
    }

    private function resolveAuthenticatedUserId(): int
    {
        $customerId = (int)$this->session->get('customer_id', 0);
        if ($customerId > 0) {
            return $customerId;
        }
        $userId = (int)$this->session->get('user_id', 0);
        if ($userId > 0) {
            return $userId;
        }
        $isStudentLoggedOut = (bool)$this->session->get('academy_logged_out', false);
        return $isStudentLoggedOut ? 0 : (int)$this->session->get('academy_student_id', 0);
    }

    /**
     * @return array<string, string>
     */
    private function resolvePrefillCustomer(int $authUserId): array
    {
        $email = (string)($this->session->get('customer_email', '') ?: $this->session->get('user_email', ''));
        $name = (string)($this->session->get('customer_name', '') ?: $this->session->get('user_name', ''));
        $found = null;

        if ($this->dropshipCustomerFinder !== null) {
            try {
                $found = ($this->dropshipCustomerFinder)($authUserId, $email);
            } catch (Throwable $ignored) {
                $found = null;
            }
        }

        return [
            'name'         => (string)($found['name'] ?? $name),
            'email'        => (string)($found['email'] ?? $email),
            'cpf'          => (string)($found['cpf'] ?? ''),
            'phone'        => (string)($found['phone'] ?? ''),
            'zip'          => (string)($found['shipping_zip'] ?? ''),
            'street'       => (string)($found['shipping_address'] ?? ''),
            'number'       => (string)($found['shipping_number'] ?? ''),
            'complement'   => (string)($found['shipping_complement'] ?? ''),
            'neighborhood' => (string)($found['shipping_neighborhood'] ?? ''),
            'city'         => (string)($found['shipping_city'] ?? ''),
            'state'        => (string)($found['shipping_state'] ?? ''),
        ];
    }

    /**
     * Agrupa os itens do carrinho por vendedor/fornecedor com subtotais e frete somados por loja.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private function groupItemsBySeller(array $items): array
    {
        $groups = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $meta = is_array($item['metadata'] ?? null) ? $item['metadata'] : [];
            $seller = trim((string)($meta['seller_name'] ?? 'Loja Oficial'));
            if ($seller === '') {
                $seller = 'Loja Oficial';
            }
            $key = mb_strtolower($seller, 'UTF-8');
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'seller_name'    => $seller,
                    'origin'         => (string)($meta['origin_snapshot'] ?? 'UNKNOWN'),
                    'items'          => [],
                    'total_quantity' => 0,
                    'items_subtotal' => 0.0,
                    'shipping_total' => 0.0,
                    'seller_total'   => 0.0,
                ];
            }
            $qty = max(1, (int)($item['quantity'] ?? 1));
            $sub = round((float)($item['subtotal'] ?? ((float)($item['unit_price'] ?? 0.0) * $qty)), 2);
            $ship = round((float)($item['shipping_price'] ?? 0.0), 2);

            $groups[$key]['items'][] = $item;
            $groups[$key]['total_quantity'] += $qty;
            $groups[$key]['items_subtotal'] = round($groups[$key]['items_subtotal'] + $sub, 2);
            $groups[$key]['shipping_total'] = round($groups[$key]['shipping_total'] + $ship, 2);
            $groups[$key]['seller_total'] = round($groups[$key]['items_subtotal'] + $groups[$key]['shipping_total'], 2);
        }

        return array_values($groups);
    }

    /**
     * Detecta automaticamente o logo do meio de pagamento em public/assets/img/payments/{slug}.{svg|png|webp}.
     */
    private function resolvePaymentLogoUrl(string $slug, string $baseUrl): string
    {
        $publicRoot = defined('BASE_PATH')
            ? rtrim((string)BASE_PATH, '/\\') . DIRECTORY_SEPARATOR . 'public'
            : dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . 'public';

        foreach (['svg', 'png', 'webp'] as $ext) {
            $file = $publicRoot . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img'
                . DIRECTORY_SEPARATOR . 'payments' . DIRECTORY_SEPARATOR . $slug . '.' . $ext;
            if (is_file($file)) {
                return $baseUrl . '/assets/img/payments/' . $slug . '.' . $ext;
            }
        }

        return '';
    }

    private function verifyCsrf(Request $request): bool
    {
        $token = (string)($request->input('csrf_token') ?? ($request->server['HTTP_X_CSRF_TOKEN'] ?? ''));
        $expected = (string)$this->session->getCsrfToken();
        return $token !== '' && $expected !== '' && hash_equals($expected, $token);
    }
}
