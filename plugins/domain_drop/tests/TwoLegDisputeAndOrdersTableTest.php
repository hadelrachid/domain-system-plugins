<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\tests;

use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Plugins\domain_drop\Controllers\CustomerAccountController;
use DomainSystem\Plugins\domain_drop\Controllers\DropshipOrderAdminController;
use DomainSystem\Plugins\domain_drop\Repositories\DomainDropSchemaEnsurer;
use DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipCustomerRepository;
use DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipDisputeRepository;
use DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipOrderRepository;
use DomainSystem\Plugins\domain_drop\Services\DisputeAttachmentService;
use DomainSystem\Plugins\domain_drop\Services\OrderSlaProgressService;
use PDO;
use PHPUnit\Framework\TestCase;

final class TwoLegDisputeAndOrdersTableTest extends TestCase
{
    private PDO $pdo;
    private PdoDropshipCustomerRepository $customerRepo;
    private PdoDropshipOrderRepository $orderRepo;
    private PdoDropshipDisputeRepository $disputeRepo;
    private SessionManagerInterface $session;
    private array $sessionData = [];

    protected function setUp(): void
    {
        DomainDropSchemaEnsurer::resetCache();
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->customerRepo = new PdoDropshipCustomerRepository($this->pdo);
        $this->orderRepo = new PdoDropshipOrderRepository($this->pdo);
        $this->disputeRepo = new PdoDropshipDisputeRepository($this->pdo);

        $this->sessionData = [
            'customer_id'    => 1,
            'customer_name'  => 'Rachid Cliente',
            'customer_email' => 'cliente@rachidd.com',
            'user_role'      => 'admin',
        ];

        $dataRef = &$this->sessionData;
        $this->session = new class($dataRef) implements SessionManagerInterface {
            public array $store;
            public ?array $flash = null;

            public function __construct(array &$store)
            {
                $this->store = &$store;
            }

            public function start(): void {}
            public function get(string $key, mixed $default = null): mixed { return $this->store[$key] ?? $default; }
            public function set(string $key, mixed $value): void { $this->store[$key] = $value; }
            public function has(string $key): bool { return array_key_exists($key, $this->store); }
            public function remove(string $key): void { unset($this->store[$key]); }
            public function destroy(): void { $this->store = []; }
            public function regenerate(): void {}
            public function getCsrfToken(): string { return 'csrf_test_token_123'; }
            public function validateCsrfToken(?string $token): bool { return $token === 'csrf_test_token_123'; }
            public function setFlash(string $type, string $message): void { $this->flash = ['type' => $type, 'msg' => $message]; }
            public function getFlash(): ?array { $f = $this->flash; $this->flash = null; return $f; }
        };
    }

    public function testOrderDisputePageRendersForOwnerAndBlocksForeignOrder(): void
    {
        $this->orderRepo->create([
            'order_ref'      => 'ORD_2LEG_001',
            'customer_name'  => 'Rachid Cliente',
            'customer_email' => 'cliente@rachidd.com',
            'product_title'  => 'Fone Bluetooth Pro',
            'total_paid_brl' => 45.00,
            'status'         => 'paid',
        ]);
        $this->orderRepo->create([
            'order_ref'      => 'ORD_OTHER_999',
            'customer_name'  => 'Outro Cliente',
            'customer_email' => 'outro@exemplo.com',
            'product_title'  => 'Outro Produto',
            'total_paid_brl' => 99.00,
            'status'         => 'paid',
        ]);

        $controller = new CustomerAccountController(
            customerRepo: $this->customerRepo,
            orderRepo: $this->orderRepo,
            disputeRepo: $this->disputeRepo,
            session: $this->session,
            attachmentService: new DisputeAttachmentService(),
            slaService: new OrderSlaProgressService()
        );

        // 1. Página dedicada carrega os dados do pedido do dono
        $okResp = $controller->orderDispute(new Request(), 'ORD_2LEG_001');
        $this->assertSame(200, $okResp->getStatusCode());
        $html = $okResp->getContent();
        $this->assertStringContainsString('ORD_2LEG_001', $html);
        $this->assertStringContainsString('Fone Bluetooth Pro', $html);
        $this->assertStringContainsString('45,00', $html);
        $this->assertStringContainsString('desired_resolution', $html);

        // 2. Bloqueia acesso IDOR ao pedido de outro cliente
        $blockedResp = $controller->orderDispute(new Request(), 'ORD_OTHER_999');
        $this->assertSame(302, $blockedResp->getStatusCode());

        // 3. Tabela de /meus-pedidos renderiza botão individual Abrir Disputa
        $accResp = $controller->account(new Request());
        $this->assertSame(200, $accResp->getStatusCode());
        $accHtml = $accResp->getContent();
        $this->assertStringContainsString('customer-orders-table', $accHtml);
        $this->assertStringContainsString('/meus-pedidos/disputa/ORD_2LEG_001', $accHtml);
    }

    public function testTwoLegDisputeLifecyclePersistsCustomerRefundAndSupplierRecovery(): void
    {
        $this->orderRepo->create([
            'order_ref'      => 'ORD_2LEG_002',
            'customer_name'  => 'Rachid Cliente',
            'customer_email' => 'cliente@rachidd.com',
            'product_title'  => 'Relógio Smart Watch',
            'total_paid_brl' => 45.00,
            'status'         => 'paid',
        ]);

        $customerCtrl = new CustomerAccountController(
            customerRepo: $this->customerRepo,
            orderRepo: $this->orderRepo,
            disputeRepo: $this->disputeRepo,
            session: $this->session,
            attachmentService: new DisputeAttachmentService(),
            slaService: new OrderSlaProgressService()
        );

        $submitReq = new Request(
            request: [
                'csrf_token'         => 'csrf_test_token_123',
                'order_ref'          => 'ORD_2LEG_002',
                'return_to'          => 'dispute',
                'reason'             => 'produto_danificado',
                'desired_resolution' => 'full_refund',
                'affected_item'      => 'Relógio Smart Watch',
                'description'        => 'Produto chegou com a tela trincada na embalagem.',
            ],
            server: ['REQUEST_METHOD' => 'POST']
        );

        $submitResp = $customerCtrl->submitComplaint($submitReq);
        $this->assertSame(302, $submitResp->getStatusCode());

        $disputes = $this->disputeRepo->findByOrderRef('ORD_2LEG_002');
        $this->assertCount(1, $disputes);
        $disputeId = (int)$disputes[0]['id'];
        $this->assertSame('full_refund', $disputes[0]['desired_resolution']);
        $this->assertSame('pending', $disputes[0]['customer_leg_status']);
        $this->assertSame('pending', $disputes[0]['supplier_leg_status']);

        // Admin atualiza Perna 1 (reembolso R$ 45,00 ao cliente) e Perna 2 (recuperação R$ 20,00 do fornecedor)
        $adminCtrl = new DropshipOrderAdminController(
            session: $this->session,
            orderRepo: $this->orderRepo,
            disputeRepo: $this->disputeRepo
        );

        $legsReq = new Request(
            request: [
                'csrf_token'            => 'csrf_test_token_123',
                'customer_leg_status'   => 'refunded',
                'customer_refund_brl'   => '45.00',
                'supplier_leg_status'   => 'recovered',
                'supplier_recovery_brl' => '20.00',
                'resolution_notes'      => 'Estorno integral de R$ 45,00 efetuado via Mercado Pago e R$ 20,00 recuperados do fornecedor.',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
        );

        $legsResp = $adminCtrl->updateDisputeLegs($legsReq, (string)$disputeId);
        $this->assertSame(200, $legsResp->getStatusCode());

        $updated = $this->disputeRepo->findById($disputeId);
        $this->assertNotNull($updated);
        $this->assertSame('refunded', $updated['customer_leg_status']);
        $this->assertEqualsWithDelta(45.00, (float)$updated['customer_refund_brl'], 0.001);
        $this->assertSame('recovered', $updated['supplier_leg_status']);
        $this->assertEqualsWithDelta(20.00, (float)$updated['supplier_recovery_brl'], 0.001);
        $this->assertStringContainsString('Estorno integral', (string)$updated['resolution_notes']);
    }

    public function testSchemaEnsurerUpgradesLegacyDisputesTableMissingTwoLegColumns(): void
    {
        DomainDropSchemaEnsurer::resetCache();
        $legacyPdo = new PDO('sqlite::memory:');
        $legacyPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Simula banco pré-v2.11.3: todas as tabelas antigas existem, mas domain_drop_disputes NÃO tem desired_resolution nem colunas 2 pernas
        $migrationsDir = dirname(__DIR__) . '/migrations';
        foreach ([
            '2026_11_10_000001_create_domain_drop_tables.php',
            '2026_11_12_000001_create_customer_disputes_and_mediation.php',
            '2026_11_16_000001_create_domain_drop_demand_table.php',
            '2026_11_16_000002_create_domain_drop_demand_activity_logs_table.php',
            '2026_11_18_000001_add_shipping_address_to_customers.php',
            '2026_11_27_000001_add_order_dossier_columns_and_indexes.php',
        ] as $mFile) {
            $m = require $migrationsDir . '/' . $mFile;
            ($m['up'])($legacyPdo);
        }

        // Instanciar PdoDropshipDisputeRepository deve disparar DomainDropSchemaEnsurer e adicionar desired_resolution automaticamente
        $repo = new PdoDropshipDisputeRepository($legacyPdo);
        $newId = $repo->create([
            'order_ref'          => 'ORD_LEGACY_UPGRADE_01',
            'customer_email'     => 'legacy@rachidd.com',
            'reason'             => 'produto_danificado',
            'desired_resolution' => 'full_refund',
            'description'        => 'Teste de upgrade automático em banco legado.',
        ]);

        $this->assertGreaterThan(0, $newId);
        $saved = $repo->findById($newId);
        $this->assertNotNull($saved);
        $this->assertSame('full_refund', $saved['desired_resolution']);
        $this->assertSame('pending', $saved['customer_leg_status']);
        $this->assertSame('pending', $saved['supplier_leg_status']);
    }

    public function testOneClickMercadoPagoRefundUpdatesLegOneAndOrderStatus(): void
    {
        $this->orderRepo->create([
            'order_ref'      => 'ORD_1CLICK_REFUND_01',
            'customer_name'  => 'Rachid Cliente',
            'customer_email' => 'cliente@rachidd.com',
            'product_title'  => 'Carregador Turbo',
            'total_paid_brl' => 45.00,
            'status'         => 'paid',
        ]);

        $disputeId = $this->disputeRepo->create([
            'order_ref'          => 'ORD_1CLICK_REFUND_01',
            'customer_email'     => 'cliente@rachidd.com',
            'reason'             => 'produto_danificado',
            'desired_resolution' => 'full_refund',
            'description'        => 'Produto não liga.',
        ]);

        $adminCtrl = new DropshipOrderAdminController(
            session: $this->session,
            orderRepo: $this->orderRepo,
            disputeRepo: $this->disputeRepo,
            refundExecutor: static function (string $orderRef, ?float $amount, string $reason): array {
                return [
                    'success'    => true,
                    'order_ref'  => $orderRef,
                    'gateway'    => 'mercadopago',
                    'refund_id'  => 'MP_RFND_777',
                    'status'     => 'approved',
                    'amount'     => $amount ?? 45.00,
                    'is_partial' => $amount !== null && $amount < 45.00,
                    'message'    => 'Estorno confirmado.',
                ];
            }
        );

        $req = new Request(
            request: [
                'csrf_token'        => 'csrf_test_token_123',
                'order_ref'         => 'ORD_1CLICK_REFUND_01',
                'refund_amount_brl' => '',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
        );

        $resp = $adminCtrl->refundDisputeViaGateway($req, (string)$disputeId);
        $this->assertSame(200, $resp->getStatusCode());

        $updatedDispute = $this->disputeRepo->findById($disputeId);
        $this->assertSame('refunded', $updatedDispute['customer_leg_status']);
        $this->assertEqualsWithDelta(45.00, (float)$updatedDispute['customer_refund_brl'], 0.001);
        $this->assertStringContainsString('MP_RFND_777', (string)$updatedDispute['resolution_notes']);

        $updatedOrder = $this->orderRepo->findByOrderRef('ORD_1CLICK_REFUND_01');
        $this->assertSame('refunded', $updatedOrder['status']);
    }

    public function testPendingMercadoPagoRefundKeepsLegOneAndOrderPending(): void
    {
        $this->orderRepo->create([
            'order_ref'      => 'ORD_1CLICK_PENDING_01',
            'customer_name'  => 'Rachid Cliente',
            'customer_email' => 'cliente@rachidd.com',
            'product_title'  => 'Fone Gamer',
            'total_paid_brl' => 80.00,
            'status'         => 'paid',
        ]);

        $disputeId = $this->disputeRepo->create([
            'order_ref'          => 'ORD_1CLICK_PENDING_01',
            'customer_email'     => 'cliente@rachidd.com',
            'reason'             => 'arrependimento',
            'desired_resolution' => 'full_refund',
            'description'        => 'Solicito devolução em 7 dias.',
        ]);

        $adminCtrl = new DropshipOrderAdminController(
            session: $this->session,
            orderRepo: $this->orderRepo,
            disputeRepo: $this->disputeRepo,
            refundExecutor: static function (string $orderRef, ?float $amount, string $reason): array {
                return [
                    'success'    => true,
                    'order_ref'  => $orderRef,
                    'gateway'    => 'mercadopago',
                    'refund_id'  => 'MP_PEND_888',
                    'status'     => 'pending',
                    'amount'     => 80.00,
                    'is_partial' => false,
                    'message'    => 'Estorno pendente.',
                ];
            }
        );

        $req = new Request(
            request: ['csrf_token' => 'csrf_test_token_123', 'order_ref' => 'ORD_1CLICK_PENDING_01'],
            server: ['REQUEST_METHOD' => 'POST', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
        );

        $resp = $adminCtrl->refundDisputeViaGateway($req, (string)$disputeId);
        $this->assertSame(200, $resp->getStatusCode());

        $updatedDispute = $this->disputeRepo->findById($disputeId);
        $this->assertSame('pending', $updatedDispute['customer_leg_status']);
        $this->assertStringContainsString('PENDENTE', (string)$updatedDispute['resolution_notes']);
        $this->assertSame('paid', $this->orderRepo->findByOrderRef('ORD_1CLICK_PENDING_01')['status']);
    }

    public function testSellerMediationDistinguishesEmailSentLoggedOnlyAndFailed(): void
    {
        $disputeId = $this->disputeRepo->create([
            'order_ref'      => 'ORD_MED_01',
            'customer_email' => 'cliente@rachidd.com',
            'reason'         => 'produto_danificado',
            'description'    => 'Produto danificado.',
            'seller_origin'  => 'CN',
        ]);
        $dispute = $this->disputeRepo->findById($disputeId);

        // 1. Sem e-mail de fornecedor -> logged_only
        $svcNoEmail = new \DomainSystem\Plugins\domain_drop\Services\SellerMediationService($this->disputeRepo, null);
        $rLogged = $svcNoEmail->sendMediation(['order_ref' => 'ORD_MED_01', 'seller_origin' => 'CN'], $dispute);
        $this->assertTrue($rLogged['success']);
        $this->assertSame('logged_only', $rLogged['delivery_status']);
        $this->assertFalse($rLogged['email_dispatched']);

        // 2. Com e-mail válido + mailer OK -> email_sent
        $okMailer = $this->createMock(\DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface::class);
        $okMailer->expects($this->once())->method('send');
        $svcOk = new \DomainSystem\Plugins\domain_drop\Services\SellerMediationService($this->disputeRepo, $okMailer);
        $rSent = $svcOk->sendMediation(['order_ref' => 'ORD_MED_01', 'seller_origin' => 'BR', 'seller_email' => 'fornecedor@loja.com.br'], $dispute);
        $this->assertTrue($rSent['success']);
        $this->assertSame('email_sent', $rSent['delivery_status']);
        $this->assertTrue($rSent['email_dispatched']);

        // 3. Mailer lança exceção SMTP -> failed (success = false)
        $failMailer = $this->createMock(\DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface::class);
        $failMailer->method('send')->willThrowException(new \RuntimeException('SMTP Auth Failed'));
        $svcFail = new \DomainSystem\Plugins\domain_drop\Services\SellerMediationService($this->disputeRepo, $failMailer);
        $rFail = $svcFail->sendMediation(['order_ref' => 'ORD_MED_01', 'seller_origin' => 'BR', 'seller_email' => 'fornecedor@loja.com.br'], $dispute);
        $this->assertFalse($rFail['success']);
        $this->assertSame('failed', $rFail['delivery_status']);
        $this->assertStringContainsString('SMTP Auth Failed', (string)$rFail['error']);
    }

    public function testReverseLogisticsRmaLifecycleFromAuthorizedToInspectedApproved(): void
    {
        $returnRepo = new \DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipReturnRepository($this->pdo);
        $this->orderRepo->create([
            'order_ref'      => 'ORD_RMA_01',
            'customer_name'  => 'Rachid Cliente',
            'customer_email' => 'cliente@rachidd.com',
            'product_title'  => 'Teclado Mecânico',
            'total_paid_brl' => 150.00,
            'status'         => 'delivered',
        ]);
        $disputeId = $this->disputeRepo->create([
            'order_ref'          => 'ORD_RMA_01',
            'customer_email'     => 'cliente@rachidd.com',
            'reason'             => 'arrependimento',
            'desired_resolution' => 'full_refund',
            'description'        => 'Quero devolver dentro de 7 dias.',
        ]);

        // 1. Admin autoriza RMA com endereço de devolução
        $adminCtrl = new DropshipOrderAdminController(
            session: $this->session,
            orderRepo: $this->orderRepo,
            disputeRepo: $this->disputeRepo,
            returnRepo: $returnRepo
        );
        $authResp = $adminCtrl->saveReturnRma(new Request(
            request: [
                'csrf_token'     => 'csrf_test_token_123',
                'rma_status'     => 'authorized',
                'return_address' => 'Rua Exemplo, 100 - São José dos Campos/SP',
                'return_carrier' => 'Correios',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
        ), (string)$disputeId);
        $this->assertSame(200, $authResp->getStatusCode());

        $rma = $returnRepo->findByDisputeId($disputeId);
        $this->assertNotNull($rma);
        $this->assertStringStartsWith('RMA-', (string)$rma['rma_code']);
        $this->assertSame('authorized', $rma['status']);
        $this->assertNull($rma['received_at']);

        // 2. Cliente informa código de rastreio da devolução -> transita automaticamente para in_transit
        $custCtrl = new CustomerAccountController(
            customerRepo: $this->customerRepo,
            orderRepo: $this->orderRepo,
            disputeRepo: $this->disputeRepo,
            session: $this->session,
            attachmentService: new DisputeAttachmentService(),
            slaService: new OrderSlaProgressService(),
            returnRepo: $returnRepo
        );
        $trackResp = $custCtrl->submitReturnTracking(new Request(
            request: [
                'csrf_token'      => 'csrf_test_token_123',
                'dispute_id'      => $disputeId,
                'return_carrier'  => 'Correios',
                'return_tracking' => 'BR987654321BR',
            ],
            server: ['REQUEST_METHOD' => 'POST']
        ), 'ORD_RMA_01');
        $this->assertSame(302, $trackResp->getStatusCode());

        $inTransit = $returnRepo->findByDisputeId($disputeId);
        $this->assertSame('in_transit', $inTransit['status']);
        $this->assertSame('BR987654321BR', $inTransit['return_tracking']);

        // 3. Admin confirma recebimento & inspeção aprovada -> preenche received_at automaticamente
        $adminCtrl->saveReturnRma(new Request(
            request: [
                'csrf_token' => 'csrf_test_token_123',
                'rma_status' => 'inspected_approved',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
        ), (string)$disputeId);

        $done = $returnRepo->findByDisputeId($disputeId);
        $this->assertSame('inspected_approved', $done['status']);
        $this->assertNotEmpty($done['received_at']);
    }
}
