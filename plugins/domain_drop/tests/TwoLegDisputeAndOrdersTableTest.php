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
}
