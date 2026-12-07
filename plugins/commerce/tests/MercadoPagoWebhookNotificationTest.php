<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\tests;

use DomainSystem\Core\Events\EventDispatcher;
use DomainSystem\Core\Http\Request;
use DomainSystem\Plugins\commerce\Contracts\CommerceSettingsInterface;
use DomainSystem\Plugins\commerce\Controllers\WebhookController;
use DomainSystem\Plugins\commerce\Repositories\PdoOrderRepository;
use DomainSystem\Plugins\commerce\Services\Gateways\MercadoPagoGateway;
use DomainSystem\Plugins\commerce\Services\MerchantEmailAlertService;
use DomainSystem\Plugins\commerce\Services\PaymentApprovalCoordinator;
use DomainSystem\Plugins\commerce\Services\PaymentGatewayRegistry;
use PDO;
use PHPUnit\Framework\TestCase;

final class MercadoPagoWebhookNotificationTest extends TestCase
{
    private array $originalServer = [];

    protected function setUp(): void
    {
        $this->originalServer = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->originalServer;
    }

    public function testPixPaymentSendsAbsoluteNotificationUrlWhenBaseUrlIsEmptyOnProductionHost(): void
    {
        $_SERVER['HTTP_HOST'] = 'rachidd.com';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        unset($_SERVER['HTTPS']);

        $capturedPayload = null;
        $gateway = new class('APP_USR-prod-token-123', 'APP_USR-pub-123', null, $capturedPayload) extends MercadoPagoGateway {
            public mixed $lastPayload;

            public function __construct(string $t, string $p, ?CommerceSettingsInterface $s, mixed &$ref)
            {
                parent::__construct($t, $p, $s);
                $this->lastPayload = &$ref;
            }

            protected function sendHttpRequest(string $method, string $url, array $data = []): array
            {
                $this->lastPayload = $data;
                return [
                    'id'                 => 192812135019,
                    'status'             => 'pending',
                    'date_of_expiration' => '2026-12-07T18:00:00.000-03:00',
                    'point_of_interaction' => [
                        'transaction_data' => [
                            'qr_code'        => '00020126580014BR.GOV.BCB.PIX',
                            'qr_code_base64' => base64_encode('png'),
                        ],
                    ],
                ];
            }
        };

        $result = $gateway->processPayment([
            'order_ref'     => 'ORD_TEST_PIX_WH_01',
            'total'         => 1.00,
            'description'   => 'Produto Teste R$ 1,00',
            'student_name'  => 'Rachid Azevedo',
            'student_email' => 'cliente@rachidd.com',
            'payer_cpf'     => '12345678901',
        ], [
            'method' => 'pix',
        ]);

        $this->assertTrue($result->success);
        $this->assertSame('pending', $result->status);
        $this->assertSame('192812135019', $result->transactionId);
        $this->assertIsArray($capturedPayload);
        $this->assertArrayHasKey('notification_url', $capturedPayload);
        $this->assertSame('https://rachidd.com/webhook/payment/mercadopago', $capturedPayload['notification_url']);
    }

    public function testPixPaymentOmitsNotificationUrlOnLocalhost(): void
    {
        $_SERVER['HTTP_HOST'] = 'localhost';
        unset($_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTPS']);

        $capturedPayload = null;
        $gateway = new class('APP_USR-prod-token-123', 'APP_USR-pub-123', null, $capturedPayload) extends MercadoPagoGateway {
            public mixed $lastPayload;

            public function __construct(string $t, string $p, ?CommerceSettingsInterface $s, mixed &$ref)
            {
                parent::__construct($t, $p, $s);
                $this->lastPayload = &$ref;
            }

            protected function sendHttpRequest(string $method, string $url, array $data = []): array
            {
                $this->lastPayload = $data;
                return [
                    'id'     => 192812135020,
                    'status' => 'pending',
                    'point_of_interaction' => [
                        'transaction_data' => [
                            'qr_code'        => '00020126580014BR.GOV.BCB.PIX',
                            'qr_code_base64' => base64_encode('png'),
                        ],
                    ],
                ];
            }
        };

        $gateway->processPayment([
            'order_ref'     => 'ORD_TEST_PIX_LOCAL_01',
            'total'         => 1.00,
            'description'   => 'Produto Teste Local',
            'student_name'  => 'Rachid Azevedo',
            'student_email' => 'cliente@rachidd.com',
            'payer_cpf'     => '12345678901',
        ], [
            'method' => 'pix',
        ]);

        $this->assertIsArray($capturedPayload);
        $this->assertArrayNotHasKey('notification_url', $capturedPayload);
    }

    public function testMercadoPagoWebhookApprovesPendingPixOrderAndSendsMerchantPaidEmail(): void
    {
        $_SERVER['HTTP_HOST'] = 'rachidd.com';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';

        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $orderRepo = new PdoOrderRepository($pdo);
        $orderRepo->ensureTable();

        $orderRef = 'ORD_20261207_PIX_E2E';
        $orderRepo->createOrder([
            'user_id'        => 42,
            'item_type'      => 'dropship_product',
            'item_id'        => 99,
            'total'          => 1.00,
            'status'         => 'pending',
            'gateway'        => 'mercadopago',
            'payment_method' => 'pix',
            'order_ref'      => $orderRef,
            'transaction_id' => '192812135019',
            'metadata'       => [
                'customer_name'  => 'Rachid Azevedo',
                'customer_email' => 'comprador@rachidd.com',
                'product_title'  => 'Produto Teste R$ 1,00',
            ],
        ]);

        $settings = $this->createMock(CommerceSettingsInterface::class);
        $settings->method('all')->willReturn([
            'mercadopago_enabled'       => true,
            'merchant_alert_enabled'    => true,
            'merchant_alert_emails'     => 'contato@rachidd.com',
            'merchant_alert_on_attempt' => true,
            'merchant_alert_on_paid'    => true,
        ]);
        $settings->method('get')->willReturnCallback(static function (string $key, mixed $default = null) {
            return match ($key) {
                'merchant_alert_enabled', 'merchant_alert_on_attempt', 'merchant_alert_on_paid' => true,
                'merchant_alert_emails' => 'contato@rachidd.com',
                'merchant_smtp_host'    => 'smtp.hostinger.com',
                'merchant_smtp_port'    => 465,
                'merchant_smtp_user'    => 'contato@rachidd.com',
                'merchant_smtp_pass'    => 'secret',
                'merchant_smtp_from_name' => 'RachidD Store',
                default => $default,
            };
        });

        $sentEmails = [];
        $alertService = new MerchantEmailAlertService(
            settings: $settings,
            fallbackMailer: null,
            orderRepo: $orderRepo,
            smtpTransport: static function (string $to, string $subject, string $html, array $cfg) use (&$sentEmails): void {
                $sentEmails[] = ['to' => $to, 'subject' => $subject, 'html' => $html];
            }
        );

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener('payment.approved', static function (array $payload) use ($alertService): void {
            $alertService->notifyPaymentApproved($payload);
        });

        $mpGateway = new class('APP_USR-prod-token-123', 'APP_USR-pub-123', $settings, $orderRef) extends MercadoPagoGateway {
            public function __construct(string $t, string $p, ?CommerceSettingsInterface $s, private readonly string $ref)
            {
                parent::__construct($t, $p, $s);
            }

            protected function sendHttpRequest(string $method, string $url, array $data = []): array
            {
                return [
                    'id'                 => 192812135019,
                    'status'             => 'approved',
                    'external_reference' => $this->ref,
                    'transaction_amount' => 1.00,
                ];
            }
        };

        $registry = new PaymentGatewayRegistry();
        $registry->register($mpGateway);

        $coordinator = new PaymentApprovalCoordinator($orderRepo, $dispatcher);
        $controller = new WebhookController(
            orderRepo: $orderRepo,
            gatewayRegistry: $registry,
            dispatcher: $dispatcher,
            db: $pdo,
            settings: $settings,
            approvalCoordinator: $coordinator
        );

        $webhookPayload = [
            'type'   => 'payment',
            'action' => 'payment.updated',
            'data'   => ['id' => '192812135019'],
        ];
        $request = new Request(
            query: [],
            request: [],
            server: ['REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => 'application/json'],
            cookies: [],
            files: [],
            jsonBody: $webhookPayload,
            rawBody: json_encode($webhookPayload, JSON_THROW_ON_ERROR)
        );

        $response = $controller->handle($request, 'mercadopago');
        $this->assertSame(200, $response->getStatusCode());

        $updatedOrder = $orderRepo->findByOrderRef($orderRef);
        $this->assertNotNull($updatedOrder);
        $this->assertSame('paid', $updatedOrder['status']);

        $this->assertCount(1, $sentEmails);
        $this->assertSame('contato@rachidd.com', $sentEmails[0]['to']);
        $this->assertStringContainsString('Venda Aprovada', $sentEmails[0]['subject']);
        $this->assertStringContainsString($orderRef, $sentEmails[0]['subject']);
        $this->assertStringContainsString('https://rachidd.com/admin/dropship/orders', $sentEmails[0]['html']);
    }
}
