<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Contracts\ThemeManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCustomerRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipDisputeRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipOrderRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Services\DisputeAttachmentService;
use DomainSystem\Plugins\domain_drop\Services\OrderSlaProgressService;
use Throwable;

/**
 * Controlador público para cadastro, login, pedidos, rastreio integrado e abertura de reclamações/dúvidas/observações de clientes.
 * Isolado da tabela `users` administrativa para impedir qualquer escalonamento de privilégio.
 */
class CustomerAccountController
{
    /** @var callable|null */
    private $commerceOrdersFinder;

    public function __construct(
        private readonly DropshipCustomerRepositoryInterface $customerRepo,
        private readonly DropshipOrderRepositoryInterface $orderRepo,
        private readonly DropshipDisputeRepositoryInterface $disputeRepo,
        private readonly SessionManagerInterface $session,
        private readonly DisputeAttachmentService $attachmentService,
        private readonly OrderSlaProgressService $slaService,
        private readonly ?ThemeManagerInterface $themeManager = null,
        private readonly ?AliExpressApiClientInterface $apiClient = null,
        private readonly ?DropshipCatalogRepositoryInterface $catalogRepo = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\DemandTrackerInterface $demandTracker = null,
        ?callable $commerceOrdersFinder = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\DropshipReturnRepositoryInterface $returnRepo = null
    ) {
        $this->commerceOrdersFinder = $commerceOrdersFinder;
    }

    public function showRegister(Request $request): ResponseInterface
    {
        $baseUrl = $this->baseUrl();
        $redirect = $this->sanitizeRedirect((string)$request->input('redirect', ''));
        if ($this->isLoggedIn()) {
            return Response::redirect($redirect !== '' ? $redirect : ($baseUrl . '/minha-conta'));
        }

        $csrfToken = (string)$this->session->getCsrfToken();
        $flash = $this->session->getFlash();
        $prefillEmail = trim((string)$request->input('email', ''));
        $prefillName = trim((string)$request->input('name', ''));

        ob_start();
        include dirname(__DIR__) . '/views/front/customer_register.php';
        $content = (string)ob_get_clean();

        return $this->wrapWithThemeOrRaw($content, 'Criar Conta - RachidD.com');
    }

    public function register(Request $request): ResponseInterface
    {
        $baseUrl = $this->baseUrl();
        $redirect = $this->sanitizeRedirect((string)$request->input('redirect', ''));
        $targetUrl = $redirect !== '' ? $redirect : ($baseUrl . '/minha-conta');
        $redirectQuery = $redirect !== '' ? ('?redirect=' . rawurlencode($redirect)) : '';

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado. Atualize a página e tente novamente.');
            return Response::redirect($baseUrl . '/cadastro' . $redirectQuery);
        }

        $name = trim((string)preg_replace('/\s+/', ' ', (string)$request->input('name', '')));
        $email = strtolower(trim((string)$request->input('email', '')));
        $cpf = preg_replace('/[^0-9.-]/', '', trim((string)$request->input('cpf', ''))) ?? '';
        $phone = trim((string)$request->input('phone', ''));
        $password = (string)$request->input('password', '');
        $confirm = (string)$request->input('password_confirm', '');

        if (mb_strlen($name) < 5 || !preg_match('/^\p{L}{2,}(?:\s+\p{L}+)+$/u', $name)) {
            $this->session->setFlash('error', 'Informe seu Nome Completo (nome e sobrenome, exatamente como consta no CPF) para verificação alfandegária e nota fiscal na Receita Federal.');
            return Response::redirect($baseUrl . '/cadastro' . $redirectQuery);
        }
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->session->setFlash('error', 'Informe um endereço de e-mail válido.');
            return Response::redirect($baseUrl . '/cadastro' . $redirectQuery);
        }
        if (strlen($password) < 8) {
            $this->session->setFlash('error', 'A senha deve conter no mínimo 8 caracteres.');
            return Response::redirect($baseUrl . '/cadastro' . $redirectQuery);
        }
        if ($password !== $confirm) {
            $this->session->setFlash('error', 'A confirmação de senha não confere.');
            return Response::redirect($baseUrl . '/cadastro' . $redirectQuery);
        }

        if ($this->customerRepo->findByEmail($email) !== null) {
            $this->session->setFlash('error', 'Este e-mail já possui cadastro. Faça login para acessar seus pedidos.');
            $sep = $redirectQuery !== '' ? '&' : '?';
            return Response::redirect($baseUrl . '/entrar' . $redirectQuery . $sep . 'email=' . rawurlencode($email));
        }

        $customerId = $this->customerRepo->create([
            'name'          => $name,
            'email'         => $email,
            'cpf'           => $cpf,
            'phone'         => $phone,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'status'        => 'active',
        ]);

        $this->authenticateCustomerSession([
            'id'    => $customerId,
            'name'  => $name,
            'email' => $email,
            'cpf'   => $cpf,
        ]);

        $this->session->setFlash('success', 'Cadastro realizado com sucesso! Seus pedidos e garantias estão disponíveis aqui.');
        return Response::redirect($targetUrl);
    }

    public function showLogin(Request $request): ResponseInterface
    {
        $baseUrl = $this->baseUrl();
        $redirect = $this->sanitizeRedirect((string)$request->input('redirect', ''));
        if ($this->isLoggedIn()) {
            return Response::redirect($redirect !== '' ? $redirect : ($baseUrl . '/minha-conta'));
        }

        $csrfToken = (string)$this->session->getCsrfToken();
        $flash = $this->session->getFlash();
        $prefillEmail = trim((string)$request->input('email', ''));
        $prefillName = trim((string)$request->input('name', ''));

        ob_start();
        include dirname(__DIR__) . '/views/front/customer_login.php';
        $content = (string)ob_get_clean();

        return $this->wrapWithThemeOrRaw($content, 'Entrar na Minha Conta - RachidD.com');
    }

    public function login(Request $request): ResponseInterface
    {
        $baseUrl = $this->baseUrl();
        $redirect = $this->sanitizeRedirect((string)$request->input('redirect', ''));
        $targetUrl = $redirect !== '' ? $redirect : ($baseUrl . '/minha-conta');
        $redirectQuery = $redirect !== '' ? ('?redirect=' . rawurlencode($redirect)) : '';

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado. Tente novamente.');
            return Response::redirect($baseUrl . '/entrar' . $redirectQuery);
        }

        $email = strtolower(trim((string)$request->input('email', '')));
        $password = (string)$request->input('password', '');

        if ($email === '' || $password === '') {
            $this->session->setFlash('error', 'Informe e-mail e senha para entrar.');
            return Response::redirect($baseUrl . '/entrar' . $redirectQuery);
        }

        $rateKey = 'drop_login_attempts';
        $attempts = $this->session->get($rateKey, ['count' => 0, 'locked_until' => 0]);
        if (is_array($attempts) && (int)($attempts['locked_until'] ?? 0) > time()) {
            $this->session->setFlash('error', 'Muitas tentativas de login. Aguarde alguns instantes e tente novamente.');
            return Response::redirect($baseUrl . '/entrar' . $redirectQuery);
        }

        $customer = $this->customerRepo->findByEmail($email);
        if ($customer === null || !password_verify($password, (string)($customer['password_hash'] ?? ''))) {
            $failCount = (int)($attempts['count'] ?? 0) + 1;
            $lockedUntil = $failCount >= 5 ? (time() + 120) : 0;
            $this->session->set($rateKey, ['count' => $failCount >= 5 ? 0 : $failCount, 'locked_until' => $lockedUntil]);
            $this->session->setFlash('error', 'E-mail ou senha inválidos.');
            return Response::redirect($baseUrl . '/entrar' . $redirectQuery);
        }

        $this->session->remove($rateKey);

        if (($customer['status'] ?? 'active') !== 'active') {
            $this->session->setFlash('error', 'E-mail ou senha inválidos.');
            return Response::redirect($baseUrl . '/entrar' . $redirectQuery);
        }

        $this->authenticateCustomerSession($customer);
        $this->session->setFlash('success', 'Bem-vindo de volta!');

        return Response::redirect($targetUrl);
    }

    private function sanitizeRedirect(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '' || !str_starts_with($raw, '/') || str_starts_with($raw, '//') || str_contains($raw, '\\') || str_contains($raw, '://') || preg_match('/[\x00-\x1F\x7F]/', $raw)) {
            return '';
        }
        return $raw;
    }

    public function logout(Request $request): ResponseInterface
    {
        $baseUrl = $this->baseUrl();
        $this->session->remove('customer_id');
        $this->session->remove('customer_name');
        $this->session->remove('customer_email');
        $this->session->remove('customer_cpf');
        $this->session->remove('customer_phone');

        $this->session->setFlash('success', 'Você saiu da sua conta com segurança.');
        return Response::redirect($baseUrl . '/');
    }

    public function account(Request $request): ResponseInterface
    {
        $baseUrl = $this->baseUrl();
        if (!$this->isLoggedIn()) {
            $rawReq = trim((string)($request->server['REQUEST_URI'] ?? ''));
            $reqPath = ($rawReq !== '' && str_starts_with($rawReq, '/'))
                ? $rawReq
                : ($baseUrl . '/meus-pedidos');
            if ($baseUrl !== '' && !str_starts_with($reqPath, $baseUrl . '/') && $reqPath !== $baseUrl) {
                $reqPath = $baseUrl . $reqPath;
            }
            $this->session->setFlash('info', '📦 Faça login ou crie sua conta para visualizar seus pedidos (pendentes, pagos e cancelados) e rastreios.');
            return Response::redirect($baseUrl . '/entrar?redirect=' . rawurlencode($reqPath));
        }

        $customerId = (int)$this->session->get('customer_id', 0);
        $customerEmail = (string)$this->session->get('customer_email', '');
        $customer = $this->customerRepo->findById($customerId) ?? [
            'id'    => $customerId,
            'name'  => (string)$this->session->get('customer_name', 'Cliente'),
            'email' => $customerEmail,
            'cpf'   => (string)$this->session->get('customer_cpf', ''),
        ];

        $orders = $this->orderRepo->findByCustomerEmail($customerEmail, 500);
        $orderRefs = array_values(array_filter(array_map(static fn (array $o): string => (string)($o['order_ref'] ?? ''), $orders)));
        $disputesByOrder = $this->disputeRepo->mapByOrderRefs($orderRefs);

        $dropshipByBaseRef = [];
        foreach ($orders as &$order) {
            $ref = (string)($order['order_ref'] ?? '');
            $orderDisputes = $disputesByOrder[$ref] ?? [];
            $order['disputes'] = $orderDisputes;
            $order['sla'] = $this->slaService->calculate($order, $orderDisputes);
            $st = strtolower(trim((string)($order['status'] ?? 'paid')));
            $order['status_bucket'] = match ($st) {
                'pending'                         => 'pending',
                'cancelled', 'canceled', 'refunded', 'failed' => 'cancelled',
                default                           => 'paid',
            };
            $baseRef = preg_replace('/-L\d+$/', '', $ref) ?? $ref;
            $dropshipByBaseRef[$baseRef] = true;
        }
        unset($order);

        // Mescla pedidos financeiros do commerce (pendentes PIX/Boleto, cancelados, estornados ou pagos ainda em fila)
        if ($this->commerceOrdersFinder !== null) {
            try {
                $commerceOrders = ($this->commerceOrdersFinder)($customerId, $customerEmail);
                if (is_array($commerceOrders)) {
                    foreach ($commerceOrders as $co) {
                        if (!is_array($co)) {
                            continue;
                        }
                        $itemType = strtolower(trim((string)($co['item_type'] ?? '')));
                        if (!in_array($itemType, ['dropship_product', 'dropship', 'product'], true)) {
                            continue;
                        }
                        $cRef = trim((string)($co['order_ref'] ?? ''));
                        if ($cRef === '' || isset($dropshipByBaseRef[$cRef])) {
                            continue;
                        }
                        $meta = [];
                        if (!empty($co['metadata_json']) && is_string($co['metadata_json'])) {
                            $decoded = json_decode($co['metadata_json'], true);
                            if (is_array($decoded)) {
                                $meta = $decoded;
                            }
                        }
                        $cStatus = strtolower(trim((string)($co['status'] ?? 'pending')));
                        $bucket = match ($cStatus) {
                            'pending'                                      => 'pending',
                            'cancelled', 'canceled', 'refunded', 'failed'  => 'cancelled',
                            default                                        => 'paid',
                        };
                        $cItems = is_array($co['items'] ?? null) ? $co['items'] : [];
                        $title = (string)($meta['item_title'] ?? $meta['product_title'] ?? 'Pedido na Loja');
                        if ($cItems !== [] && count($cItems) > 1) {
                            $title = sprintf('%s (+%d item(ns))', (string)($cItems[0]['title'] ?? $title), count($cItems) - 1);
                        } elseif ($cItems !== [] && !empty($cItems[0]['title'])) {
                            $title = (string)$cItems[0]['title'];
                        }
                        $orders[] = [
                            'order_ref'      => $cRef,
                            'product_title'  => $title,
                            'total_paid_brl' => round((float)($co['total'] ?? 0.0), 2),
                            'status'         => $cStatus,
                            'status_bucket'  => $bucket,
                            'gateway'        => (string)($co['gateway'] ?? ''),
                            'payment_method' => (string)($co['payment_method'] ?? ''),
                            'created_at'     => (string)($co['created_at'] ?? ''),
                            'tracking_code'  => '',
                            'items'          => $cItems,
                            'has_pending_pay'=> !empty($meta['pending_payment']),
                            'source'         => 'commerce',
                            'sla'            => [
                                'label'         => $bucket === 'pending'
                                    ? 'Aguardando Pagamento'
                                    : ($bucket === 'cancelled' ? 'Pedido Cancelado / Estornado' : 'Pagamento Aprovado • Em Fila de Separação'),
                                'tone'          => $bucket === 'pending' ? 'warning' : ($bucket === 'cancelled' ? 'danger' : 'info'),
                                'bar_percent'   => $bucket === 'paid' ? 25 : 0,
                                'expected_days' => 7,
                            ],
                        ];
                    }
                }
            } catch (Throwable $ignored) {
            }
        }

        // Ordena do mais recente para o mais antigo
        usort($orders, static function (array $a, array $b): int {
            return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
        });

        $orderCounts = ['all' => count($orders), 'pending' => 0, 'paid' => 0, 'cancelled' => 0];
        foreach ($orders as $oItem) {
            $b = (string)($oItem['status_bucket'] ?? 'paid');
            if (isset($orderCounts[$b])) {
                $orderCounts[$b]++;
            }
        }
        $activeOrderTab = strtolower(trim((string)$request->input('status', 'all')));
        if (!in_array($activeOrderTab, ['all', 'pending', 'paid', 'cancelled'], true)) {
            $activeOrderTab = 'all';
        }

        $disputes = $this->disputeRepo->findByCustomerEmail($customerEmail);
        $csrfToken = (string)$this->session->getCsrfToken();
        $flash = $this->session->getFlash();
        $selectedOrderRef = trim((string)$request->input('pedido', ''));
        $selectedProductId = (int)$request->input('produto', 0);
        $catalogProducts = $this->catalogRepo !== null
            ? $this->catalogRepo->list(['status' => 'published', 'sort' => 'updated_desc'], 100, 0)
            : [];

        // Rastreio integrado dentro da Área do Cliente (/minha-conta?rastrear=...)
        $trackQuery = trim((string)$request->input('rastrear', ''));
        $trackedOrder = null;
        $trackedCodeOnly = '';
        $sdkEvents = [];
        $sdkOfficialUrl = '';

        if ($trackQuery !== '') {
            foreach ($orders as $ord) {
                $oRef = (string)($ord['order_ref'] ?? '');
                $tCode = (string)($ord['tracking_code'] ?? '');
                if (strcasecmp($oRef, $trackQuery) === 0 || ($tCode !== '' && strcasecmp($tCode, $trackQuery) === 0)) {
                    $trackedOrder = $ord;
                    break;
                }
            }
            if ($trackedOrder === null && preg_match('/^[A-Z0-9\-]{6,32}$/i', $trackQuery)) {
                $trackedCodeOnly = strtoupper($trackQuery);
            }
        } elseif (!empty($orders)) {
            $trackedOrder = $orders[0];
        }

        if ($trackedOrder !== null && $this->apiClient !== null) {
            $tCode = trim((string)($trackedOrder['tracking_code'] ?? ''));
            $aliOrderId = trim((string)($trackedOrder['aliexpress_order_id'] ?? ''));
            if ($tCode !== '' && $aliOrderId !== '') {
                try {
                    $sdkRes = $this->apiClient->queryTrackingInfo(
                        logisticsNo: $tCode,
                        origin: 'ESCROW',
                        outRef: $aliOrderId,
                        serviceName: 'CAINIAO_STANDARD',
                        toArea: \DomainSystem\Plugins\domain_drop\Helpers\StoreRegionResolver::resolveStoreCountry($this->apiClient)
                    );
                    if (!empty($sdkRes['details']) && is_array($sdkRes['details'])) {
                        $sdkEvents = $sdkRes['details'];
                    }
                    if (!empty($sdkRes['official_website'])) {
                        $sdkOfficialUrl = (string)$sdkRes['official_website'];
                    }
                } catch (Throwable $e) {
                }
            }
        }

        ob_start();
        include dirname(__DIR__) . '/views/front/customer_account.php';
        $content = (string)ob_get_clean();

        return $this->wrapWithThemeOrRaw($content, 'Minha Conta, Rastreio e Atendimento - RachidD.com');
    }

    /**
     * Página dedicada de Disputa, Devolução & Suporte por Pedido/Produto:
     * GET /meus-pedidos/disputa/{orderRef} e GET /minha-conta/disputa/{orderRef}
     */
    public function orderDispute(Request $request, string $orderRef): ResponseInterface
    {
        $baseUrl = $this->baseUrl();
        $cleanRef = trim(urldecode($orderRef));
        if (!$this->isLoggedIn()) {
            $redirectTarget = $baseUrl . '/meus-pedidos/disputa/' . rawurlencode($cleanRef);
            $this->session->setFlash('info', 'Faça login para abrir ou acompanhar a disputa deste pedido.');
            return Response::redirect($baseUrl . '/entrar?redirect=' . rawurlencode($redirectTarget));
        }

        $customerId = (int)$this->session->get('customer_id', 0);
        $customerEmail = strtolower(trim((string)$this->session->get('customer_email', '')));
        $order = $this->findOwnedOrderForCustomer($cleanRef, $customerId, $customerEmail);

        if ($order === null) {
            $this->session->setFlash('error', 'Pedido não encontrado ou não vinculado à sua conta.');
            return Response::redirect($baseUrl . '/meus-pedidos');
        }

        $disputes = $this->disputeRepo->findByOrderRef((string)$order['order_ref']);
        if ($this->returnRepo !== null && $disputes !== []) {
            $dIds = array_values(array_filter(array_map(static fn (array $d): int => (int)($d['id'] ?? 0), $disputes)));
            $rmaMap = $this->returnRepo->mapByDisputeIds($dIds);
            foreach ($disputes as &$dItem) {
                $dItem['rma'] = $rmaMap[(int)($dItem['id'] ?? 0)] ?? null;
            }
            unset($dItem);
        }
        $csrfToken = (string)$this->session->getCsrfToken();
        $flash = $this->session->getFlash();

        ob_start();
        include dirname(__DIR__) . '/views/front/order_dispute.php';
        $content = (string)ob_get_clean();

        return $this->wrapWithThemeOrRaw($content, 'Disputa & Resolução do Pedido ' . $order['order_ref'] . ' - RachidD.com');
    }

    /**
     * Cliente informa o código de rastreio de postagem da devolução física (RMA):
     * POST /meus-pedidos/disputa/{orderRef}/rma-rastreio
     */
    public function submitReturnTracking(Request $request, string $orderRef): ResponseInterface
    {
        $baseUrl = $this->baseUrl();
        $cleanRef = trim(urldecode($orderRef));
        if (!$this->isLoggedIn()) {
            return Response::redirect($baseUrl . '/entrar?redirect=' . rawurlencode($baseUrl . '/meus-pedidos/disputa/' . rawurlencode($cleanRef)));
        }

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado. Tente novamente.');
            return Response::redirect($baseUrl . '/meus-pedidos/disputa/' . rawurlencode($cleanRef));
        }

        $customerId = (int)$this->session->get('customer_id', 0);
        $customerEmail = strtolower(trim((string)$this->session->get('customer_email', '')));
        $order = $this->findOwnedOrderForCustomer($cleanRef, $customerId, $customerEmail);
        if ($order === null || $this->returnRepo === null) {
            $this->session->setFlash('error', 'Pedido ou autorização de devolução (RMA) não localizado.');
            return Response::redirect($baseUrl . '/meus-pedidos');
        }

        $disputeId = (int)$request->input('dispute_id', 0);
        $trackingCode = strtoupper(trim((string)$request->input('return_tracking', '')));
        $carrier = trim((string)$request->input('return_carrier', 'Correios'));

        if ($trackingCode === '' || strlen($trackingCode) < 5) {
            $this->session->setFlash('error', 'Informe um código de rastreio de devolução válido.');
            return Response::redirect($baseUrl . '/meus-pedidos/disputa/' . rawurlencode($cleanRef));
        }

        $rma = $disputeId > 0 ? $this->returnRepo->findByDisputeId($disputeId) : null;
        if ($rma === null || strcasecmp((string)($rma['order_ref'] ?? ''), (string)$order['order_ref']) !== 0) {
            $this->session->setFlash('error', 'Autorização de devolução (RMA) não encontrada para este pedido.');
            return Response::redirect($baseUrl . '/meus-pedidos/disputa/' . rawurlencode($cleanRef));
        }

        $this->returnRepo->attachCustomerReturnTracking((int)$rma['id'], $trackingCode, $carrier);
        $this->session->setFlash('success', "📦 Código de devolução {$trackingCode} registrado! Assim que o pacote chegar e for conferido, liberaremos a conclusão da disputa.");
        return Response::redirect($baseUrl . '/meus-pedidos/disputa/' . rawurlencode($cleanRef));
    }

    /**
     * Localiza um pedido pertencente ao cliente autenticado (em domain_drop_orders ou commerce_orders).
     *
     * @return array<string, mixed>|null
     */
    private function findOwnedOrderForCustomer(string $orderRef, int $customerId, string $customerEmail): ?array
    {
        $ref = trim($orderRef);
        if ($ref === '') {
            return null;
        }

        $dropOrder = $this->orderRepo->findByOrderRef($ref);
        if ($dropOrder !== null && strtolower(trim((string)($dropOrder['customer_email'] ?? ''))) === $customerEmail) {
            $dropOrder['source'] = 'dropship';
            return $dropOrder;
        }

        if ($this->commerceOrdersFinder !== null) {
            try {
                $commerceOrders = ($this->commerceOrdersFinder)($customerId, $customerEmail);
                if (is_array($commerceOrders)) {
                    foreach ($commerceOrders as $co) {
                        if (!is_array($co)) {
                            continue;
                        }
                        if (strcasecmp(trim((string)($co['order_ref'] ?? '')), $ref) !== 0) {
                            continue;
                        }
                        $meta = [];
                        if (!empty($co['metadata_json']) && is_string($co['metadata_json'])) {
                            $decoded = json_decode($co['metadata_json'], true);
                            if (is_array($decoded)) {
                                $meta = $decoded;
                            }
                        }
                        $cItems = is_array($co['items'] ?? null) ? $co['items'] : [];
                        $title = (string)($meta['item_title'] ?? $meta['product_title'] ?? 'Pedido na Loja');
                        if ($cItems !== [] && count($cItems) > 1) {
                            $title = sprintf('%s (+%d item(ns))', (string)($cItems[0]['title'] ?? $title), count($cItems) - 1);
                        } elseif ($cItems !== [] && !empty($cItems[0]['title'])) {
                            $title = (string)$cItems[0]['title'];
                        }
                        return [
                            'order_ref'      => (string)$co['order_ref'],
                            'product_title'  => $title,
                            'total_paid_brl' => round((float)($co['total'] ?? 0.0), 2),
                            'status'         => strtolower(trim((string)($co['status'] ?? 'pending'))),
                            'gateway'        => (string)($co['gateway'] ?? ''),
                            'payment_method' => (string)($co['payment_method'] ?? ''),
                            'created_at'     => (string)($co['created_at'] ?? ''),
                            'tracking_code'  => '',
                            'seller_origin'  => (string)($meta['origin'] ?? 'CN'),
                            'seller_name'    => (string)($meta['seller_name'] ?? ''),
                            'items'          => $cItems,
                            'source'         => 'commerce',
                        ];
                    }
                }
            } catch (Throwable $ignored) {
            }
        }

        return null;
    }

    public function updateAddress(Request $request): ResponseInterface
    {
        $baseUrl = $this->baseUrl();
        if (!$this->isLoggedIn()) {
            $this->session->setFlash('error', 'Faça login para gerenciar seu endereço.');
            return Response::redirect($baseUrl . '/entrar');
        }

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado. Tente novamente.');
            return Response::redirect($baseUrl . '/minha-conta#meu-endereco');
        }

        $customerId = (int)$this->session->get('customer_id', 0);
        $shippingZip = trim((string)$request->input('shipping_zip', ''));
        $shippingAddress = trim((string)$request->input('shipping_address', ''));
        $shippingNumber = trim((string)$request->input('shipping_number', ''));
        $shippingComplement = trim((string)$request->input('shipping_complement', ''));
        $shippingNeighborhood = trim((string)$request->input('shipping_neighborhood', ''));
        $shippingCity = trim((string)$request->input('shipping_city', ''));
        $shippingState = strtoupper(trim((string)$request->input('shipping_state', '')));
        $phone = trim((string)$request->input('phone', ''));
        $cpf = trim((string)$request->input('cpf', ''));
        $name = trim((string)$request->input('name', ''));

        if ($shippingZip === '' || $shippingAddress === '' || $shippingNumber === '' || $shippingNeighborhood === '' || $shippingCity === '' || $shippingState === '') {
            $this->session->setFlash('error', 'Por favor, preencha todos os campos obrigatórios do endereço (CEP, Rua, Número, Bairro, Cidade e UF).');
            return Response::redirect($baseUrl . '/minha-conta#meu-endereco');
        }

        $addressData = [
            'shipping_zip'          => $shippingZip,
            'shipping_address'      => $shippingAddress,
            'shipping_number'       => $shippingNumber,
            'shipping_complement'   => $shippingComplement,
            'shipping_neighborhood' => $shippingNeighborhood,
            'shipping_city'         => $shippingCity,
            'shipping_state'        => $shippingState,
            'phone'                 => $phone,
            'cpf'                   => $cpf,
        ];

        $this->customerRepo->updateAddress($customerId, $addressData);

        if ($name !== '' && mb_strlen($name) >= 2) {
            $this->customerRepo->updateProfile($customerId, ['name' => $name]);
            $this->session->set('customer_name', $name);
        }
        if ($phone !== '') {
            $this->session->set('customer_phone', $phone);
        }
        if ($cpf !== '') {
            $this->session->set('customer_cpf', $cpf);
        }

        $this->session->setFlash('success', '📍 Endereço de entrega salvo com sucesso! Em suas próximas compras, os dados serão autocompletados automaticamente no checkout.');
        return Response::redirect($baseUrl . '/minha-conta#meu-endereco');
    }

    public function submitComplaint(Request $request): ResponseInterface
    {
        $baseUrl = $this->baseUrl();
        if (!$this->isLoggedIn()) {
            $this->session->setFlash('error', 'É necessário estar conectado para abrir uma reclamação ou mensagem.');
            return Response::redirect($baseUrl . '/entrar');
        }

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado. Tente novamente.');
            return Response::redirect($baseUrl . '/minha-conta');
        }

        $customerId = (int)$this->session->get('customer_id', 0);
        $customerEmail = strtolower(trim((string)$this->session->get('customer_email', '')));
        $orderRef = trim((string)$request->input('order_ref', ''));
        $manualOrderRef = trim((string)$request->input('manual_order_ref', ''));
        $catalogProductId = (int)$request->input('catalog_product_id', 0);
        $reason = trim((string)$request->input('reason', 'produto_danificado'));
        $desiredResolution = trim((string)$request->input('desired_resolution', 'full_refund'));
        $affectedItem = trim((string)$request->input('affected_item', ''));
        $returnTo = trim((string)$request->input('return_to', 'account'));
        $description = trim((string)$request->input('description', ''));

        $allowedReasons = [
            'produto_danificado',
            'entrega_atrasada',
            'item_errado',
            'arrependimento',
            'duvida_entrega',
            'duvida_produto',
            'observacao_pedido',
            'outro',
        ];
        if (!in_array($reason, $allowedReasons, true)) {
            $reason = 'outro';
        }
        $allowedResolutions = ['full_refund', 'partial_refund', 'replacement', 'support'];
        if (!in_array($desiredResolution, $allowedResolutions, true)) {
            $desiredResolution = 'full_refund';
        }

        $redirectBackUrl = ($returnTo === 'dispute' && $orderRef !== '' && strtoupper($orderRef) !== 'GERAL')
            ? ($baseUrl . '/meus-pedidos/disputa/' . rawurlencode($orderRef))
            : ($baseUrl . '/minha-conta?pedido=' . rawurlencode($orderRef ?: 'GERAL'));

        if (mb_strlen($description) < 10) {
            $this->session->setFlash('error', 'Descreva sua dúvida, observação ou reclamação com pelo menos 10 caracteres.');
            return Response::redirect($redirectBackUrl);
        }

        $isGeneralInquiry = ($orderRef === '' || strtoupper($orderRef) === 'GERAL');
        $order = null;

        if (!$isGeneralInquiry) {
            $order = $this->findOwnedOrderForCustomer($orderRef, $customerId, $customerEmail);
            if ($order === null) {
                $this->session->setFlash('error', 'Você ainda não possui o pedido selecionado vinculado à sua conta.');
                return Response::redirect($baseUrl . '/meus-pedidos');
            }
        } elseif ($manualOrderRef !== '') {
            $cleanManualRef = preg_replace('/[^A-Za-z0-9\-_#\/]/', '', $manualOrderRef) ?: '';
            $cleanManualRef = substr(strtoupper($cleanManualRef), 0, 60);
            if ($cleanManualRef !== '') {
                $candidateOrder = $this->orderRepo->findByOrderRef($cleanManualRef);
                // Garante que o cliente só vincule metadados/produto de pedidos que pertencem a ele (evita IDOR)
                if ($candidateOrder !== null && strtolower(trim((string)($candidateOrder['customer_email'] ?? ''))) === strtolower(trim($customerEmail))) {
                    $order = $candidateOrder;
                    $orderRef = $cleanManualRef;
                } else {
                    $orderRef = 'GERAL';
                    $isGeneralInquiry = true;
                }
            } else {
                $orderRef = 'GERAL';
            }
        } else {
            $orderRef = 'GERAL';
        }

        $linkedProduct = ($catalogProductId > 0 && $this->catalogRepo !== null)
            ? $this->catalogRepo->findById($catalogProductId)
            : null;

        $contextPrefixParts = [];
        if ($manualOrderRef !== '' && $isGeneralInquiry) {
            $contextPrefixParts[] = 'Ref. Informada: ' . $manualOrderRef;
        }
        if ($linkedProduct !== null) {
            $contextPrefixParts[] = 'Produto: #' . $linkedProduct->id . ' - ' . $linkedProduct->title;
            if ($orderRef === 'GERAL') {
                $orderRef = 'PROD-' . $linkedProduct->id;
            }
        } elseif ($affectedItem !== '') {
            $contextPrefixParts[] = 'Item Afetado: ' . mb_substr($affectedItem, 0, 140);
        } elseif (!empty($order['product_title'])) {
            $contextPrefixParts[] = 'Produto do Pedido: ' . (string)$order['product_title'];
        }

        if (!empty($contextPrefixParts)) {
            $description = '[' . implode(' | ', $contextPrefixParts) . "]\n" . $description;
        }

        if (mb_strlen($description) > 3000) {
            $description = mb_substr($description, 0, 3000);
        }

        $fileInput = $request->files['evidences'] ?? null;
        $uploadResult = $this->attachmentService->storeUploadedFiles(is_array($fileInput) ? $fileInput : null);
        if (!empty($uploadResult['errors'])) {
            $this->session->setFlash('error', implode(' ', $uploadResult['errors']));
            return Response::redirect($baseUrl . '/minha-conta?pedido=' . rawurlencode($orderRef));
        }

        $sellerOrigin = strtoupper(trim((string)($order['seller_origin'] ?? '')));
        $sellerName = $order['seller_name'] ?? null;
        $sellerEmail = $order['seller_email'] ?? null;

        if ($linkedProduct !== null) {
            $sellerInfo = $linkedProduct->getSellerInfo();
            if ($sellerOrigin === '') {
                $isNational = !empty($linkedProduct->attributes['origem_brasil'])
                    || (($linkedProduct->attributes['ship_from'] ?? '') === 'BR');
                $sellerOrigin = $isNational ? 'BR' : 'CN';
            }
            if ($sellerName === null || $sellerName === '') {
                $sellerName = $sellerInfo['store_name'] . ' (' . $sellerInfo['seller_id'] . ')';
            }
        }

        if ($sellerOrigin !== 'BR' && $sellerOrigin !== 'CN') {
            $sellerOrigin = 'BR';
        }

        $this->disputeRepo->create([
            'order_ref'           => $orderRef,
            'customer_id'         => $customerId > 0 ? $customerId : null,
            'customer_email'      => $customerEmail,
            'reason'              => $reason,
            'desired_resolution'  => $desiredResolution,
            'description'         => $description,
            'attachments_json'    => $uploadResult['attachments'],
            'seller_origin'       => $sellerOrigin,
            'seller_name'         => $sellerName,
            'seller_email'        => $sellerEmail,
            'mediation_status'    => 'open',
            'customer_leg_status' => 'pending',
            'supplier_leg_status' => 'pending',
        ]);

        $this->session->setFlash('success', 'Disputa registrada com sucesso! Nossa equipe analisará o seu caso (Perna 1 — Loja/Cliente) e intermediará com o fornecedor (Perna 2) quando aplicável.');
        return Response::redirect($returnTo === 'dispute' ? ($baseUrl . '/meus-pedidos/disputa/' . rawurlencode($orderRef)) : ($baseUrl . '/minha-conta'));
    }

    public function serveAttachment(Request $request, string $id, string $file): ResponseInterface
    {
        $dispute = $this->disputeRepo->findById((int)$id);
        if ($dispute === null) {
            return new Response('Arquivo não encontrado.', 404);
        }

        $role = (string)$this->session->get('user_role', '');
        $isAdmin = in_array($role, ['admin', 'manager'], true);
        $sessionCustomerEmail = strtolower(trim((string)$this->session->get('customer_email', '')));
        $isOwner = $sessionCustomerEmail !== '' && $sessionCustomerEmail === strtolower(trim((string)($dispute['customer_email'] ?? '')));

        if (!$isAdmin && !$isOwner) {
            return new Response('Acesso negado ao anexo solicitado.', 403);
        }

        $matchedMeta = null;
        $attachments = is_array($dispute['attachments'] ?? null) ? $dispute['attachments'] : [];
        foreach ($attachments as $att) {
            if (is_array($att) && ($att['filename'] ?? '') === $file) {
                $matchedMeta = $att;
                break;
            }
        }
        if ($matchedMeta === null) {
            return new Response('Anexo não pertence a esta solicitação.', 404);
        }

        $safePath = $this->attachmentService->resolveSafePath($file);
        if ($safePath === null) {
            return new Response('Arquivo indisponível no armazenamento.', 404);
        }

        $bytes = @file_get_contents($safePath);
        if ($bytes === false) {
            return new Response('Erro ao ler anexo.', 500);
        }

        $mime = (string)($matchedMeta['mime'] ?? 'application/octet-stream');
        $downloadName = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string)($matchedMeta['original_name'] ?? $file)) ?: $file;

        return new Response($bytes, 200, [
            'Content-Type'           => $mime,
            'Content-Disposition'    => 'inline; filename="' . $downloadName . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, max-age=3600',
        ]);
    }

    /**
     * @param array<string, mixed> $customer
     */
    private function authenticateCustomerSession(array $customer): void
    {
        $oldSessionId = session_id() ?: '';
        if ($oldSessionId === '' && method_exists($this->session, 'getId')) {
            $oldSessionId = (string)$this->session->getId();
        }

        $this->session->regenerate();
        $this->session->set('customer_id', (int)($customer['id'] ?? 0));
        $this->session->set('customer_name', (string)($customer['name'] ?? 'Cliente'));
        $this->session->set('customer_email', strtolower(trim((string)($customer['email'] ?? ''))));
        $this->session->set('customer_cpf', (string)($customer['cpf'] ?? ''));
        $this->session->set('customer_phone', (string)($customer['phone'] ?? ''));

        $newSessionId = session_id() ?: '';
        if ($newSessionId === '' && method_exists($this->session, 'getId')) {
            $newSessionId = (string)$this->session->getId();
        }

        if ($this->demandTracker !== null) {
            $cId = (int)($customer['id'] ?? 0);
            $cName = (string)($customer['name'] ?? 'Cliente');
            $cEmail = strtolower(trim((string)($customer['email'] ?? '')));
            $clientIp = \DomainSystem\Plugins\domain_drop\DTO\DemandEvent::resolveClientIp();

            if ($oldSessionId !== '') {
                $this->demandTracker->promoteSession($oldSessionId, $cId, $cName, $cEmail, $clientIp);
            }
            if ($newSessionId !== '' && $newSessionId !== $oldSessionId) {
                $this->demandTracker->promoteSession($newSessionId, $cId, $cName, $cEmail, $clientIp);
            }
        }
    }

    private function isLoggedIn(): bool
    {
        return (int)$this->session->get('customer_id', 0) > 0
            && trim((string)$this->session->get('customer_email', '')) !== '';
    }

    private function verifyCsrf(Request $request): bool
    {
        $token = (string)$request->input('csrf_token', (string)$request->input('_csrf', (string)($request->server['HTTP_X_CSRF_TOKEN'] ?? '')));
        $expected = (string)$this->session->getCsrfToken();

        return $token !== '' && hash_equals($expected, $token);
    }

    private function baseUrl(): string
    {
        return defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
    }

    private function wrapWithThemeOrRaw(string $content, string $title): ResponseInterface
    {
        if ($this->themeManager !== null) {
            try {
                $wrapped = $this->themeManager->render('page', [
                    'title'   => $title,
                    'content' => $content,
                ]);
                return new Response($wrapped);
            } catch (Throwable $e) {
                // Fallback direto
            }
        }

        return new Response($content ?: '');
    }
}
