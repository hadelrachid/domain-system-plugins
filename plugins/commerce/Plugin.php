<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce;

use DomainSystem\Core\Contracts\EventDispatcherInterface;
use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Plugins\commerce\Contracts\CartCheckoutValidatorInterface;
use DomainSystem\Plugins\commerce\Contracts\CartEventRepositoryInterface;
use DomainSystem\Plugins\commerce\Contracts\CartRepositoryInterface;
use DomainSystem\Plugins\commerce\Contracts\CommerceSettingsInterface;
use DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface;
use DomainSystem\Plugins\commerce\Contracts\PaymentGatewayRegistryInterface;
use DomainSystem\Plugins\commerce\Contracts\PaymentRefundServiceInterface;
use DomainSystem\Plugins\commerce\Contracts\PurchasableItemResolverInterface;
use DomainSystem\Plugins\commerce\Contracts\RefundRepositoryInterface;
use DomainSystem\Plugins\commerce\Contracts\ShoppingCartServiceInterface;
use DomainSystem\Plugins\commerce\Controllers\CartController;
use DomainSystem\Plugins\commerce\Controllers\CheckoutController;
use DomainSystem\Plugins\commerce\Controllers\OrdersAdminController;
use DomainSystem\Plugins\commerce\Controllers\WebhookController;
use DomainSystem\Plugins\commerce\Repositories\PdoCartEventRepository;
use DomainSystem\Plugins\commerce\Repositories\PdoCartRepository;
use DomainSystem\Plugins\commerce\Repositories\PdoOrderRepository;
use DomainSystem\Plugins\commerce\Repositories\PdoRefundRepository;
use DomainSystem\Plugins\commerce\Services\CartCheckoutValidator;
use DomainSystem\Plugins\commerce\Services\Gateways\ClickBankGateway;
use DomainSystem\Plugins\commerce\Services\Gateways\EduzzGateway;
use DomainSystem\Plugins\commerce\Services\Gateways\HotmartGateway;
use DomainSystem\Plugins\commerce\Services\Gateways\InfinitePayGateway;
use DomainSystem\Plugins\commerce\Services\Gateways\MercadoPagoGateway;
use DomainSystem\Plugins\commerce\Services\Gateways\MonetizzeGateway;
use DomainSystem\Plugins\commerce\Services\Gateways\PayPalGateway;
use DomainSystem\Plugins\commerce\Services\Gateways\StripeGateway;
use DomainSystem\Plugins\commerce\Services\FulfillmentReconciler;
use DomainSystem\Plugins\commerce\Services\JsonCommerceSettings;
use DomainSystem\Plugins\commerce\Services\MerchantEmailAlertService;
use DomainSystem\Plugins\commerce\Services\PaymentApprovalCoordinator;
use DomainSystem\Plugins\commerce\Services\PaymentGatewayRegistry;
use DomainSystem\Plugins\commerce\Services\PaymentRefundService;
use DomainSystem\Plugins\commerce\Services\PurchasableItemResolver;
use DomainSystem\Plugins\commerce\Services\ShoppingCartService;

class Plugin extends AbstractPlugin implements OsExtensionInterface
{
    public function register(): void {}

    public function osRegister(OsConnectorInterface $os): void
    {
        $os->requireLink('core.db.schema');
        $os->requireLink('core.db');
        $os->requireLink('core.events');
        $os->requireLink('core.session');
        $os->provideHook('commerce.register_item_resolvers');
        $os->provideHook('commerce.register_gateways');
        $os->provideHook('commerce.register_stock_guards');
        $os->provideHook('commerce.register_external_order_context');
        $os->provideHook('commerce.register_currency_context');
        $os->provideHook('commerce.cart.activity');
        $os->provideHook('commerce.checkout.before_process');
        $os->provideHook('commerce.resolve_gateway');
        $os->provideHook('payment.approved');
        $os->provideHook('payment.refunded');
        $os->provideHook('dropship.order_created');
        $os->listenHook('payment.approved');
        $os->listenHook('router.register');
        $os->listenHook('admin.menu');
        $os->listenHook('domain_mcp.register');
        $os->listenHook('dashboard.register_widgets');
    }

    public function osBoot(OsRuntimeInterface $runtime): void
    {
        // 1. Configurações do DomainCommerce (DIP)
        $runtime->singleton(CommerceSettingsInterface::class, function () {
            return new JsonCommerceSettings();
        });

        // 1.1 Contexto monetário/regional desacoplado (fornecido por plugins como multilang via hook)
        try {
            $dispatcherForCurrency = $runtime->getLink('core.events');
            if ($dispatcherForCurrency instanceof EventDispatcherInterface) {
                $curBucket = new \ArrayObject();
                $dispatcherForCurrency->dispatch('commerce.register_currency_context', $curBucket);
                foreach ($curBucket as $ctxCandidate) {
                    if ($ctxCandidate instanceof \DomainSystem\Plugins\commerce\Contracts\CommerceCurrencyContextInterface) {
                        \DomainSystem\Plugins\commerce\Services\CommerceCurrencyResolver::setContext($ctxCandidate);
                        break;
                    }
                }
            }
        } catch (\Throwable) {
            // Fallback gracioso para settings/BRL
        }

        // 2. Repositório de Pedidos Financeiros (DIP)
        $runtime->singleton(OrderRepositoryInterface::class, function () use ($runtime) {
            return new PdoOrderRepository($runtime->getLink('core.db'));
        });

        // 2.1 Carrinho de Compras Síncrono (Container Abstrato) + Trilha Comportamental + Validador Pré-Checkout
        $runtime->singleton(CartRepositoryInterface::class, function () use ($runtime) {
            return new PdoCartRepository($runtime->getLink('core.db'));
        });

        $runtime->singleton(CartEventRepositoryInterface::class, function () use ($runtime) {
            return new PdoCartEventRepository($runtime->getLink('core.db'));
        });

        $runtime->singleton(ShoppingCartServiceInterface::class, function () use ($runtime) {
            $dispatcher = null;
            try {
                $link = $runtime->getLink('core.events');
                if ($link instanceof EventDispatcherInterface) {
                    $dispatcher = $link;
                }
            } catch (\Throwable $e) {
                $dispatcher = null;
            }
            return new ShoppingCartService(
                cartRepo: $runtime->make(CartRepositoryInterface::class),
                eventRepo: $runtime->make(CartEventRepositoryInterface::class),
                dispatcher: $dispatcher
            );
        });

        $runtime->singleton(CartCheckoutValidatorInterface::class, function () use ($runtime) {
            $stockGuards = [];
            try {
                $dispatcher = $runtime->getLink('core.events');
                if ($dispatcher instanceof EventDispatcherInterface) {
                    $guardBucket = new \ArrayObject();
                    $dispatcher->dispatch('commerce.register_stock_guards', $guardBucket);
                    foreach ($guardBucket as $guard) {
                        if ($guard instanceof \DomainSystem\Plugins\commerce\Contracts\StockAvailabilityGuardInterface) {
                            $stockGuards[] = $guard;
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Isolamento gracioso
            }

            return new CartCheckoutValidator(
                itemResolver: $runtime->make(PurchasableItemResolverInterface::class),
                stockGuards: $stockGuards
            );
        });

        // 2.2 Coordenador de Aprovação Financeira + Reconciliador de Fulfillment (SRP / DIP — N2: falha ruidosa sem core.events)
        $runtime->singleton(PaymentApprovalCoordinator::class, function () use ($runtime) {
            $dispatcher = $runtime->getLink('core.events');
            if (!$dispatcher instanceof EventDispatcherInterface) {
                throw new \RuntimeException('commerce: core.events indisponível; aprovação de pagamento não pode operar.');
            }
            return new PaymentApprovalCoordinator(
                orderRepo: $runtime->make(OrderRepositoryInterface::class),
                dispatcher: $dispatcher
            );
        });

        $runtime->singleton(FulfillmentReconciler::class, function () use ($runtime) {
            $dispatcher = $runtime->getLink('core.events');
            if (!$dispatcher instanceof EventDispatcherInterface) {
                throw new \RuntimeException('commerce: core.events indisponível; reconciliação de fulfillment não pode operar.');
            }
            return new FulfillmentReconciler(
                orderRepo: $runtime->make(OrderRepositoryInterface::class),
                dispatcher: $dispatcher
            );
        });

        // 2.5 Serviço de Alertas por E-mail para o Lojista (SRP / DIP)
        $runtime->singleton(MerchantEmailAlertService::class, function ($c = null) use ($runtime) {
            $fallbackMailer = null;
            try {
                if (interface_exists(\DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface::class)) {
                    if ($runtime->has(\DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface::class)) {
                        $fallbackMailer = $runtime->make(\DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface::class);
                    } elseif (is_object($c) && method_exists($c, 'has') && $c->has(\DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface::class)) {
                        $fallbackMailer = $c->make(\DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface::class);
                    }
                }
            } catch (\Throwable $e) {
                $fallbackMailer = null;
            }

            return new MerchantEmailAlertService(
                settings: $runtime->make(CommerceSettingsInterface::class),
                fallbackMailer: $fallbackMailer,
                orderRepo: $runtime->make(OrderRepositoryInterface::class)
            );
        });

        // 3. Registro e Resolução de Gateways de Pagamento (Mercado Pago, PayPal, Stripe e Extensíveis)
        $runtime->singleton(PaymentGatewayRegistryInterface::class, function () use ($runtime) {
            /** @var CommerceSettingsInterface $settings */
            $settings = $runtime->make(CommerceSettingsInterface::class);

            $registry = new PaymentGatewayRegistry();
            $registry->register(new MercadoPagoGateway(settings: $settings));
            $registry->register(new InfinitePayGateway(settings: $settings));
            $registry->register(new PayPalGateway(settings: $settings));
            $registry->register(new StripeGateway(settings: $settings));
            $registry->register(new HotmartGateway(settings: $settings));
            $registry->register(new EduzzGateway(settings: $settings));
            $registry->register(new MonetizzeGateway(settings: $settings));
            $registry->register(new ClickBankGateway(settings: $settings));

            // Permite que outros plugins registrem gateways adicionais via Hook (ex: Asaas, PagSeguro)
            try {
                $dispatcher = $runtime->getLink('core.events');
                if ($dispatcher instanceof EventDispatcherInterface) {
                    $dispatcher->dispatch('commerce.register_gateways', $registry);
                }
            } catch (\Throwable $e) {
                // Silencia se não houver listeners externos
            }

            return $registry;
        });

        // 3.5 Livro-Razão e Serviço Desacoplado de Estornos / Reembolsos via Gateway (Mercado Pago Refunds API)
        $runtime->singleton(RefundRepositoryInterface::class, function () use ($runtime) {
            return new PdoRefundRepository($runtime->getLink('core.db'));
        });

        $runtime->singleton(PaymentRefundServiceInterface::class, function () use ($runtime) {
            $dispatcher = null;
            try {
                $link = $runtime->getLink('core.events');
                if ($link instanceof EventDispatcherInterface) {
                    $dispatcher = $link;
                }
            } catch (\Throwable $e) {
            }

            return new PaymentRefundService(
                orderRepo: $runtime->make(OrderRepositoryInterface::class),
                gatewayRegistry: $runtime->make(PaymentGatewayRegistryInterface::class),
                dispatcher: $dispatcher,
                refundRepo: $runtime->make(RefundRepositoryInterface::class)
            );
        });

        // 4. Resolvedor Desacoplado de Itens Vendíveis (SOLID / DIP)
        $runtime->singleton(PurchasableItemResolverInterface::class, function () use ($runtime) {
            $resolver = new PurchasableItemResolver();
            try {
                $dispatcher = $runtime->getLink('core.events');
                if ($dispatcher instanceof EventDispatcherInterface) {
                    $dispatcher->dispatch('commerce.register_item_resolvers', $resolver);
                }
            } catch (\Throwable $e) {
                // Silencia se não houver listeners externos
            }
            return $resolver;
        });

        // 5. Fábrica Controladora do Checkout
        $runtime->singleton(CheckoutController::class, function ($c = null) use ($runtime) {
            $courseRepo = null;
            try {
                if (is_object($c) && method_exists($c, 'has') && $c->has(\DomainSystem\Plugins\academy\Contracts\CourseRepositoryInterface::class)) {
                    $courseRepo = $c->make(\DomainSystem\Plugins\academy\Contracts\CourseRepositoryInterface::class);
                }
            } catch (\Throwable $e) {
                $courseRepo = null;
            }

            $dispatcher = null;
            try {
                $dispatcher = $runtime->getLink('core.events');
            } catch (\Throwable $e) {
                $dispatcher = null;
            }

            $externalContext = null;
            if ($runtime->has(\DomainSystem\Plugins\commerce\Contracts\ExternalOrderContextInterface::class)) {
                try {
                    $resolvedCtx = $runtime->make(\DomainSystem\Plugins\commerce\Contracts\ExternalOrderContextInterface::class);
                    if ($resolvedCtx instanceof \DomainSystem\Plugins\commerce\Contracts\ExternalOrderContextInterface) {
                        $externalContext = $resolvedCtx;
                    }
                } catch (\Throwable) {
                }
            }
            if ($externalContext === null && $dispatcher instanceof EventDispatcherInterface) {
                try {
                    $ctxBucket = new \ArrayObject();
                    $dispatcher->dispatch('commerce.register_external_order_context', $ctxBucket);
                    foreach ($ctxBucket as $candidate) {
                        if ($candidate instanceof \DomainSystem\Plugins\commerce\Contracts\ExternalOrderContextInterface) {
                            $externalContext = $candidate;
                            break;
                        }
                    }
                } catch (\Throwable) {
                }
            }

            $dropshipOrderFinder = $externalContext !== null
                ? static fn (string $ref): ?array => $externalContext->findOrder($ref)
                : null;
            $dropshipCustomerFinder = $externalContext !== null
                ? static fn (int $id, string $email = ''): ?array => $externalContext->findCustomer($id, $email)
                : null;
            $dropshipCustomerAddressSaver = $externalContext !== null
                ? static fn (int $id, string $email, array $addressData): bool => $externalContext->saveCustomerAddress($id, $email, $addressData)
                : null;

            $stockGuards = [];
            if ($dispatcher instanceof EventDispatcherInterface) {
                try {
                    $guardBucket = new \ArrayObject();
                    $dispatcher->dispatch('commerce.register_stock_guards', $guardBucket);
                    foreach ($guardBucket as $guard) {
                        if ($guard instanceof \DomainSystem\Plugins\commerce\Contracts\StockAvailabilityGuardInterface) {
                            $stockGuards[] = $guard;
                        }
                    }
                } catch (\Throwable $e) {
                    // Isolamento gracioso
                }
            }

            return new CheckoutController(
                session: $runtime->getLink('core.session'),
                orderRepo: $runtime->make(OrderRepositoryInterface::class),
                gatewayRegistry: $runtime->make(PaymentGatewayRegistryInterface::class),
                courseRepo: $courseRepo,
                dispatcher: $dispatcher,
                itemResolver: $runtime->make(PurchasableItemResolverInterface::class),
                settings: $runtime->make(CommerceSettingsInterface::class),
                dropshipOrderFinder: $dropshipOrderFinder,
                dropshipCustomerFinder: $dropshipCustomerFinder,
                dropshipCustomerAddressSaver: $dropshipCustomerAddressSaver,
                alertService: $runtime->make(MerchantEmailAlertService::class),
                approvalCoordinator: $runtime->make(PaymentApprovalCoordinator::class),
                stockGuards: $stockGuards
            );
        });

        $runtime->singleton(WebhookController::class, function () use ($runtime) {
            $dispatcher = $runtime->getLink('core.events');
            if (!$dispatcher instanceof EventDispatcherInterface) {
                throw new \RuntimeException('commerce: core.events indisponível; webhooks de pagamento não podem operar.');
            }

            return new WebhookController(
                orderRepo: $runtime->make(OrderRepositoryInterface::class),
                gatewayRegistry: $runtime->make(PaymentGatewayRegistryInterface::class),
                dispatcher: $dispatcher,
                db: $runtime->getLink('core.db'),
                settings: $runtime->make(CommerceSettingsInterface::class),
                approvalCoordinator: $runtime->make(PaymentApprovalCoordinator::class)
            );
        });

        $runtime->singleton(OrdersAdminController::class, function () use ($runtime) {
            $dispatcher = $runtime->getLink('core.events');
            if (!$dispatcher instanceof EventDispatcherInterface) {
                throw new \RuntimeException('commerce: core.events indisponível; painel administrativo de pedidos não pode operar.');
            }

            return new OrdersAdminController(
                session: $runtime->getLink('core.session'),
                orderRepo: $runtime->make(OrderRepositoryInterface::class),
                gatewayRegistry: $runtime->make(PaymentGatewayRegistryInterface::class),
                settings: $runtime->make(CommerceSettingsInterface::class),
                dispatcher: $dispatcher,
                alertService: $runtime->make(MerchantEmailAlertService::class),
                reconciler: $runtime->make(FulfillmentReconciler::class)
            );
        });

        $runtime->singleton(CartController::class, function () use ($runtime) {
            $dispatcher = null;
            try {
                $dispatcher = $runtime->getLink('core.events');
            } catch (\Throwable $e) {
                $dispatcher = null;
            }

            $externalContext = null;
            if ($runtime->has(\DomainSystem\Plugins\commerce\Contracts\ExternalOrderContextInterface::class)) {
                try {
                    $resolvedCtx = $runtime->make(\DomainSystem\Plugins\commerce\Contracts\ExternalOrderContextInterface::class);
                    if ($resolvedCtx instanceof \DomainSystem\Plugins\commerce\Contracts\ExternalOrderContextInterface) {
                        $externalContext = $resolvedCtx;
                    }
                } catch (\Throwable) {
                }
            }
            if ($externalContext === null && $dispatcher instanceof EventDispatcherInterface) {
                try {
                    $ctxBucket = new \ArrayObject();
                    $dispatcher->dispatch('commerce.register_external_order_context', $ctxBucket);
                    foreach ($ctxBucket as $candidate) {
                        if ($candidate instanceof \DomainSystem\Plugins\commerce\Contracts\ExternalOrderContextInterface) {
                            $externalContext = $candidate;
                            break;
                        }
                    }
                } catch (\Throwable) {
                }
            }

            $dropshipCustomerFinder = $externalContext !== null
                ? static fn (int $id, string $email = ''): ?array => $externalContext->findCustomer($id, $email)
                : null;
            $dropshipCustomerAddressSaver = $externalContext !== null
                ? static fn (int $id, string $email, array $addressData): bool => $externalContext->saveCustomerAddress($id, $email, $addressData)
                : null;

            return new CartController(
                session: $runtime->getLink('core.session'),
                cartService: $runtime->make(ShoppingCartServiceInterface::class),
                validator: $runtime->make(CartCheckoutValidatorInterface::class),
                itemResolver: $runtime->make(PurchasableItemResolverInterface::class),
                orderRepo: $runtime->make(OrderRepositoryInterface::class),
                gatewayRegistry: $runtime->make(PaymentGatewayRegistryInterface::class),
                approvalCoordinator: $runtime->make(PaymentApprovalCoordinator::class),
                alertService: $runtime->make(MerchantEmailAlertService::class),
                settings: $runtime->make(CommerceSettingsInterface::class),
                dropshipCustomerFinder: $dropshipCustomerFinder,
                dropshipCustomerAddressSaver: $dropshipCustomerAddressSaver,
                dispatcher: $dispatcher instanceof EventDispatcherInterface ? $dispatcher : null
            );
        });

        // 5. Menu Administrativo do DomainCommerce
        $runtime->onHook('admin.menu', function ($menus, $role = 'guest') {
            if ($role === 'admin') {
                $menus[] = [
                    'title'   => 'DomainCommerce',
                    'url'     => '#',
                    'icon'    => '🛒',
                    'submenu' => [
                        [
                            'title' => 'Painel & Vendas',
                            'url'   => '/admin/commerce',
                            'icon'  => '📊',
                        ],
                        [
                            'title' => 'Gateways & Configs',
                            'url'   => '/admin/commerce/settings',
                            'icon'  => '⚙️',
                        ],
                    ],
                ];
            }
            return $menus;
        });

        // 6. Rotas Públicas e Administrativas
        $runtime->onHook('router.register', function (Router $router) {
            // Front / Carrinho de Compras & Checkout Multi-Item
            $router->addRoute('GET', '/carrinho', [CartController::class, 'showCart'], 'commerce');
            $router->addRoute('GET', '/api/cart', [CartController::class, 'getCartJson'], 'commerce');
            $router->addRoute('POST', '/api/cart/add', [CartController::class, 'addItem'], 'commerce');
            $router->addRoute('POST', '/api/cart/update', [CartController::class, 'updateItem'], 'commerce');
            $router->addRoute('POST', '/api/cart/remove', [CartController::class, 'removeItem'], 'commerce');
            $router->addRoute('POST', '/api/cart/cancel', [CartController::class, 'cancelItem'], 'commerce');
            $router->addRoute('POST', '/api/cart/clear', [CartController::class, 'clearCart'], 'commerce');
            $router->addRoute('POST', '/api/cart/validate', [CartController::class, 'validateCart'], 'commerce');
            $router->addRoute('GET', '/checkout/carrinho', [CartController::class, 'showCartCheckout'], 'commerce');
            $router->addRoute('POST', '/checkout/carrinho/process', [CartController::class, 'processCartCheckout'], 'commerce');

            // Front / Checkout & Webhooks
            $router->addRoute('GET', '/checkout/curso/{id}', [CheckoutController::class, 'showCheckout'], 'commerce');
            $router->addRoute('GET', '/checkout/produto/{id}', [CheckoutController::class, 'showProductCheckout'], 'commerce');
            $router->addRoute('GET', '/checkout/sucesso/{orderRef}', [CheckoutController::class, 'orderSuccess'], 'commerce');
            $router->addRoute('POST', '/checkout/process', [CheckoutController::class, 'process'], 'commerce');
            $router->addRoute('GET', '/checkout/status/{orderRef}', [CheckoutController::class, 'checkStatus'], 'commerce');
            $router->addRoute('POST', '/checkout/pix/regenerate/{orderRef}', [CheckoutController::class, 'regeneratePix'], 'commerce');
            $router->addRoute('GET', '/checkout/stripe/success', [CheckoutController::class, 'stripeSuccess'], 'commerce');
            $router->addRoute('GET', '/checkout/paypal/success', [CheckoutController::class, 'paypalSuccess'], 'commerce');
            $router->addRoute('GET', '/checkout/infinitepay/success', [CheckoutController::class, 'infinitePaySuccess'], 'commerce');
            $router->addRoute('POST', '/webhook/payment/{gateway}', [WebhookController::class, 'handle'], 'commerce');

            // Admin / Painel de Vendas e Configuração de Gateways
            $router->addRoute('GET', '/admin/commerce', [OrdersAdminController::class, 'index'], 'commerce', ['admin']);
            $router->addRoute('GET', '/admin/commerce/export', [OrdersAdminController::class, 'export'], 'commerce', ['admin']);
            $router->addRoute('GET', '/admin/commerce/settings', [OrdersAdminController::class, 'settings'], 'commerce', ['admin']);
            $router->addRoute('POST', '/admin/commerce/settings', [OrdersAdminController::class, 'saveSettings'], 'commerce', ['admin']);
            $router->addRoute('POST', '/admin/commerce/test-mercadopago', [OrdersAdminController::class, 'testMercadoPago'], 'commerce', ['admin']);
            $router->addRoute('POST', '/admin/commerce/test-stripe', [OrdersAdminController::class, 'testStripe'], 'commerce', ['admin']);
            $router->addRoute('POST', '/admin/commerce/test-paypal', [OrdersAdminController::class, 'testPayPal'], 'commerce', ['admin']);
            $router->addRoute('POST', '/admin/commerce/test-infinitepay', [OrdersAdminController::class, 'testInfinitePay'], 'commerce', ['admin']);
            $router->addRoute('POST', '/admin/commerce/test-alert-email', [OrdersAdminController::class, 'testAlertEmail'], 'commerce', ['admin']);
            $router->addRoute('POST', '/admin/commerce/reconcile-fulfillment', [OrdersAdminController::class, 'reconcileFulfillment'], 'commerce', ['admin']);
            $router->addRoute('POST', '/admin/commerce/orders/{id}/status', [OrdersAdminController::class, 'updateOrderStatus'], 'commerce', ['admin']);
        });

        // 7. Alerta de E-mail para o Lojista em pagamentos aprovados (todos os gateways e webhooks)
        $runtime->onHook('payment.approved', function ($payload) use ($runtime) {
            if (!is_array($payload)) {
                return;
            }
            try {
                /** @var MerchantEmailAlertService $alertService */
                $alertService = $runtime->make(MerchantEmailAlertService::class);
                $alertService->notifyPaymentApproved($payload);
            } catch (\Throwable $e) {
                error_log('[Commerce] Falha no alerta de venda aprovada: ' . $e->getMessage());
            }
        });

        // 8. Plugue MCP somente leitura para consulta operacional de pedidos (Hard-Deny financeiro, zero PII)
        $runtime->onHook('domain_mcp.register', static function (mixed $registry) use ($runtime): void {
            if (!interface_exists(\DomainSystem\Plugins\domain_mcp\Contracts\McpRegistryInterface::class)) {
                return;
            }
            if (!$registry instanceof \DomainSystem\Plugins\domain_mcp\Contracts\McpRegistryInterface) {
                return;
            }
            try {
                /** @var OrderRepositoryInterface $orderRepo */
                $orderRepo = $runtime->make(OrderRepositoryInterface::class);
                $registry->registerTool(
                    new \DomainSystem\Plugins\commerce\Mcp\CommerceGetOrderStatusTool($orderRepo),
                    'commerce'
                );
            } catch (\Throwable $e) {
                error_log('[Commerce][domain_mcp.register] ' . $e->getMessage());
            }
        });

        $runtime->onHook('dashboard.register_widgets', static function ($registry) use ($runtime): void {
            try {
                $pdo = $runtime->getLink('core.db')->getPdo();
                $registry->registerProvider(new \DomainSystem\Plugins\commerce\Widgets\CommerceWidgetProvider($pdo));
            } catch (\Throwable) {
            }
        });
    }

    public function activate(OsRuntimeInterface $runtime): void
    {
        $db = $runtime->getLink('core.db');
        $orderRepo = new PdoOrderRepository($db);
        $orderRepo->ensureTable();
        $cartRepo = new PdoCartRepository($db);
        $cartRepo->ensureTables();
        $cartEventRepo = new PdoCartEventRepository($db);
        $cartEventRepo->ensureTable();
    }
}
