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
use DomainSystem\Plugins\domain_drop\Contracts\AliExpressOrderDispatchServiceInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DemandLogStorageInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DemandMetricsRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCustomerRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipDisputeRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipOrderRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Services\DropshipCustomerNotificationService;
use DomainSystem\Plugins\domain_drop\Services\OperationalMessageTranslator;
use DomainSystem\Plugins\domain_drop\Services\OrderSlaProgressService;
use DomainSystem\Plugins\domain_drop\Services\SellerMediationService;
use Throwable;

/**
 * Controller especializado em Pedidos, Rastreamento, Intermediações e Clientes (SRP).
 */
class DropshipOrderAdminController
{
    /** @var callable|null */
    private $refundExecutor;

    public function __construct(
        private readonly SessionManagerInterface $session,
        private readonly ?DropshipOrderRepositoryInterface $orderRepo = null,
        private readonly ?DropshipCustomerRepositoryInterface $customerRepo = null,
        private readonly ?DropshipDisputeRepositoryInterface $disputeRepo = null,
        private readonly ?OrderSlaProgressService $slaService = null,
        private readonly ?SellerMediationService $mediationService = null,
        private readonly ?AliExpressApiClientInterface $apiClient = null,
        private readonly ?DemandMetricsRepositoryInterface $metricsRepo = null,
        private readonly ?DemandLogStorageInterface $logStorage = null,
        private readonly ?DropshipCustomerNotificationService $notificationService = null,
        private readonly ?AliExpressOrderDispatchServiceInterface $orderDispatcher = null,
        ?callable $refundExecutor = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\DropshipReturnRepositoryInterface $returnRepo = null,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface $trackingContainer = null
    ) {
        $this->refundExecutor = $refundExecutor;
    }

    public function orders(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $csrfToken = (string)$this->session->getCsrfToken();
        $status = (string)$request->input('status', '');
        $search = (string)$request->input('q', '');
        $activeTab = trim((string)$request->input('tab', 'all'));
        if (!in_array($activeTab, ['all', 'awaiting_dispatch', 'shipped', 'disputes', 'delivered'], true)) {
            $activeTab = 'all';
        }
        $currentPage = max(1, (int)$request->input('page', 1));
        $perPage = 15;

        $filters = [];
        if ($status !== '') {
            $filters['status'] = $status;
        }
        if ($search !== '') {
            $filters['search'] = $search;
        }

        $orders = $this->orderRepo !== null ? $this->orderRepo->list($filters, 500, 0) : [];
        $registeredCustomers = $this->customerRepo !== null ? $this->customerRepo->listAll(200, 0) : [];
        $customersByEmail = [];
        foreach ($registeredCustomers as $cust) {
            $em = strtolower(trim((string)($cust['email'] ?? '')));
            if ($em !== '') {
                $customersByEmail[$em] = $cust;
            }
        }

        $orderRefs = array_values(array_filter(array_map(static fn (array $o): string => (string)($o['order_ref'] ?? ''), $orders)));
        $disputesByOrder = $this->disputeRepo !== null ? $this->disputeRepo->mapByOrderRefs($orderRefs) : [];
        $allDisputeIds = [];
        foreach ($disputesByOrder as $dList) {
            foreach ($dList as $dRow) {
                if (!empty($dRow['id'])) {
                    $allDisputeIds[] = (int)$dRow['id'];
                }
            }
        }
        $returnsByDispute = ($this->returnRepo !== null && $allDisputeIds !== [])
            ? $this->returnRepo->mapByDisputeIds($allDisputeIds)
            : [];
        $slaCalc = $this->slaService ?? new OrderSlaProgressService();

        foreach ($orders as &$ord) {
            $ref = (string)($ord['order_ref'] ?? '');
            $em = strtolower(trim((string)($ord['customer_email'] ?? '')));
            $ordDisputes = $disputesByOrder[$ref] ?? [];
            foreach ($ordDisputes as &$dItem) {
                $dId = (int)($dItem['id'] ?? 0);
                $dItem['rma'] = $returnsByDispute[$dId] ?? null;
            }
            unset($dItem);
            $ord['disputes'] = $ordDisputes;
            $ord['is_registered_customer'] = isset($customersByEmail[$em]);
            $ord['sla'] = $slaCalc->calculate($ord, $ordDisputes);
        }
        unset($ord);

        $flash = $this->session->getFlash();
        $flashMsg = $flash['msg'] ?? null;
        $flashType = $flash['type'] ?? null;

        ob_start();
        include dirname(__DIR__) . '/views/admin/orders.php';
        $content = ob_get_clean();

        return new ViewResponse($content ?: '');
    }

    /**
     * Ficha dedicada do Pedido & Cliente (`/admin/dropship/orders/{id}`):
     * separa claramente despacho AliExpress, dados do cliente/endereço/marketing e disputas/RMA.
     */
    public function orderDetail(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $csrfToken = (string)$this->session->getCsrfToken();

        if ($this->orderRepo === null) {
            $this->session->setFlash('error', 'Repositório de pedidos indisponível.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $order = null;
        if (ctype_digit($id) && method_exists($this->orderRepo, 'findById')) {
            $order = $this->orderRepo->findById((int)$id);
        }
        if ($order === null) {
            $order = $this->orderRepo->findByOrderRef($id);
        }
        if (!is_array($order)) {
            $this->session->setFlash('error', 'Pedido não encontrado.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $ref = (string)($order['order_ref'] ?? '');
        $email = strtolower(trim((string)($order['customer_email'] ?? '')));

        $customerRecord = ($this->customerRepo !== null && $email !== '')
            ? $this->customerRepo->findByEmail($email)
            : null;
        $order['is_registered_customer'] = is_array($customerRecord);

        $disputesByOrder = ($this->disputeRepo !== null && $ref !== '')
            ? $this->disputeRepo->mapByOrderRefs([$ref])
            : [];
        $ordDisputes = $disputesByOrder[$ref] ?? [];
        $disputeIds = array_values(array_filter(array_map(static fn (array $d): int => (int)($d['id'] ?? 0), $ordDisputes)));
        $returnsByDispute = ($this->returnRepo !== null && $disputeIds !== [])
            ? $this->returnRepo->mapByDisputeIds($disputeIds)
            : [];
        foreach ($ordDisputes as &$dItem) {
            $dId = (int)($dItem['id'] ?? 0);
            $dItem['rma'] = $returnsByDispute[$dId] ?? null;
        }
        unset($dItem);

        $slaCalc = $this->slaService ?? new OrderSlaProgressService();
        $order['disputes'] = $ordDisputes;
        $order['sla'] = $slaCalc->calculate($order, $ordDisputes);

        $customerHistory = ($email !== '')
            ? $this->orderRepo->findByCustomerEmail($email, 20)
            : [];

        $notificationLog = ($this->notificationService !== null && $ref !== '')
            ? $this->notificationService->getOrderNotificationStatus($ref)
            : [];

        $flash = $this->session->getFlash();
        $flashMsg = $flash['msg'] ?? null;
        $flashType = $flash['type'] ?? null;

        ob_start();
        include dirname(__DIR__) . '/views/admin/order_detail.php';
        $content = ob_get_clean();

        return new ViewResponse($content ?: '');
    }

    /**
     * Disparo manual forçado de e-mail transacional (Etapas 1 a 4) pelo painel do pedido.
     * POST /admin/dropship/orders/{id}/notify-email
     */
    public function sendOrderEmailManual(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isAjax = strtolower((string)$request->header('X-Requested-With', '')) === 'xmlhttprequest'
            || str_contains(strtolower((string)$request->header('Accept', '')), 'application/json');

        if (!$this->verifyCsrf($request)) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado. Recarregue a página.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship/orders/' . urlencode($id));
        }

        if ($this->orderRepo === null || $this->notificationService === null) {
            $msg = 'Serviço de notificações indisponível no momento.';
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => $msg], 503);
            }
            $this->session->setFlash('error', $msg);
            return Response::redirect($baseUrl . '/admin/dropship/orders/' . urlencode($id));
        }

        $order = ctype_digit($id) ? $this->orderRepo->findById((int)$id) : null;
        if ($order === null) {
            $orderRefInput = trim((string)$request->input('order_ref', $id));
            $order = $orderRefInput !== '' ? $this->orderRepo->findByOrderRef($orderRefInput) : null;
        }
        if (!is_array($order)) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Pedido não encontrado.'], 404);
            }
            $this->session->setFlash('error', 'Pedido não encontrado.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $stage = strtolower(trim((string)$request->input('stage', 'shipped')));
        $trackingCode = trim((string)$request->input('tracking_code', (string)($order['tracking_code'] ?? '')));

        $result = $this->notificationService->sendStageManual($order, $stage, $trackingCode);

        if ($result['ok']) {
            $notif = OperationalMessageTranslator::emailSent($stage, (string)$result['to'], $trackingCode);
            if ($isAjax) {
                return new JsonResponse([
                    'success'      => true,
                    'message'      => $notif['summary'],
                    'notification' => $notif,
                    'stage'        => $stage,
                    'sent_at'      => $result['sent_at'],
                    'to'           => $result['to'],
                ]);
            }
            $this->session->setFlash('success', $notif['summary']);
        } else {
            $errDetail = (string)($result['error'] ?? 'Erro desconhecido ao enviar SMTP.');
            $notif = OperationalMessageTranslator::emailFailed($stage, $errDetail, $baseUrl . '/admin/mail');
            if ($isAjax) {
                return new JsonResponse([
                    'success'      => false,
                    'message'      => $notif['summary'],
                    'notification' => $notif,
                    'error'        => $errDetail,
                    'stage'        => $stage,
                ], 422);
            }
            $this->session->setFlash('error', $notif['summary']);
        }

        return Response::redirect($baseUrl . '/admin/dropship/orders/' . (int)($order['id'] ?? 0));
    }

    public function updateFulfillment(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $orderRef = (string)$request->input('order_ref', '');
        $status = (string)$request->input('status', 'paid');
        $aeOrderId = trim((string)$request->input('aliexpress_order_id', ''));
        $tracking = trim((string)$request->input('tracking_code', ''));
        $sellerOrigin = strtoupper(trim((string)$request->input('seller_origin', '')));
        $expectedDays = (int)$request->input('expected_delivery_days', 0);
        $sellerEmail = trim((string)$request->input('seller_email', ''));

        if ($this->orderRepo !== null && $orderRef !== '') {
            $existingOrder = $this->orderRepo->findByOrderRef($orderRef);
            $this->orderRepo->updateFulfillment(
                $orderRef,
                $status,
                $aeOrderId !== '' ? $aeOrderId : null,
                $tracking !== '' ? $tracking : null
            );

            if ($sellerOrigin !== '') {
                $days = $expectedDays > 0
                    ? $expectedDays
                    : ($sellerOrigin === 'CN' ? 25 : ($sellerOrigin === 'BR' ? 7 : 0));
                $this->orderRepo->updateSellerAndSla(
                    $orderRef,
                    $sellerOrigin,
                    $days,
                    null,
                    $sellerEmail !== '' ? $sellerEmail : null
                );
            }

            // Sincroniza com o Container de Rastreios para evitar e-mail duplicado no próximo cron;
            // se o container anexar o código, ele próprio dispara o evento de notificação única.
            $notifiedByContainer = false;
            if ($tracking !== '' && is_array($existingOrder)) {
                $prevTracking = trim((string)($existingOrder['tracking_code'] ?? ''));
                if (strcasecmp($prevTracking, $tracking) !== 0) {
                    if ($this->trackingContainer !== null) {
                        try {
                            $attachRes = $this->trackingContainer->attachTrackingCode(
                                $orderRef,
                                $tracking,
                                '',
                                $aeOrderId !== '' ? $aeOrderId : null
                            );
                            $notifiedByContainer = !empty($attachRes['success']);
                        } catch (Throwable) {
                            $notifiedByContainer = false;
                        }
                    }
                    if (!$notifiedByContainer && $this->notificationService !== null) {
                        $existingOrder['order_ref'] = $orderRef;
                        $this->notificationService->notifyOrderShipped($existingOrder, $tracking);
                    }
                }
            }

            // Notificações transacionais para avanço manual de status (ex.: Estoque Próprio em casa)
            if ($this->notificationService !== null && is_array($existingOrder)) {
                $prevStatus = strtolower(trim((string)($existingOrder['status'] ?? '')));
                $newStatusLower = strtolower(trim($status));
                $existingOrder['order_ref'] = $orderRef;
                if (
                    $newStatusLower === 'processing'
                    && !in_array($prevStatus, ['processing', 'shipped', 'in_transit', 'delivered'], true)
                ) {
                    $this->notificationService->notifyOrderConfirmedBySupplier($existingOrder);
                } elseif ($newStatusLower === 'delivered' && $prevStatus !== 'delivered') {
                    $finalTrack = $tracking !== '' ? $tracking : trim((string)($existingOrder['tracking_code'] ?? ''));
                    $this->notificationService->notifyOrderDelivered($existingOrder, $finalTrack);
                }
            }

            $this->session->setFlash('success', 'Status de envio do pedido atualizado com sucesso!');
        }

        $returnUrl = ((string)$request->input('return_to', '') === 'detail' && ctype_digit($id))
            ? ($baseUrl . '/admin/dropship/orders/' . (int)$id)
            : ($baseUrl . '/admin/dropship/orders');
        return Response::redirect($returnUrl);
    }

    /**
     * Atualiza Nome Completo, CPF/CNPJ, Telefone e Endereço de Entrega de um pedido
     * para correção de validação alfandegária/Receita Federal antes do despacho ao AliExpress.
     */
    public function updateRecipient(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $orderRef = trim((string)$request->input('order_ref', ''));
        if ($this->orderRepo === null || $orderRef === '') {
            $this->session->setFlash('error', 'Pedido inválido para atualização de destinatário.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $existingOrder = $this->orderRepo->findByOrderRef($orderRef);
        if ($existingOrder === null) {
            $this->session->setFlash('error', "Pedido {$orderRef} não encontrado.");
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $customerName = trim((string)preg_replace('/\s+/', ' ', (string)$request->input('customer_name', '')));
        $customerDocRaw = trim((string)$request->input('customer_document', ''));
        $customerDocDigits = preg_replace('/\D/', '', $customerDocRaw) ?: '';
        $birthDateRaw = trim((string)$request->input('birth_date', ''));
        $birthDateIso = '';
        if ($birthDateRaw !== '') {
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $birthDateRaw, $bm) === 1 && checkdate((int)$bm[2], (int)$bm[3], (int)$bm[1])) {
                $birthDateIso = $birthDateRaw;
            } elseif (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $birthDateRaw, $bm) === 1 && checkdate((int)$bm[2], (int)$bm[1], (int)$bm[3])) {
                $birthDateIso = "{$bm[3]}-{$bm[2]}-{$bm[1]}";
            } else {
                $this->session->setFlash('error', 'Data de nascimento inválida. Informe uma data válida (DD/MM/AAAA).');
                return Response::redirect($baseUrl . '/admin/dropship/orders');
            }
        }
        $phone = trim((string)$request->input('phone', ''));
        $street = trim((string)$request->input('street', ''));
        $number = trim((string)$request->input('number', ''));
        $complement = trim((string)$request->input('complement', ''));
        $neighborhood = trim((string)$request->input('neighborhood', ''));
        $city = trim((string)$request->input('city', ''));
        $state = strtoupper(trim((string)$request->input('state', '')));
        $zip = trim((string)$request->input('zip', ''));

        if (mb_strlen($customerName) < 5 || !preg_match('/^\p{L}{2,}(?:\s+\p{L}+)+$/u', $customerName)) {
            $this->session->setFlash('error', 'Informe o Nome Completo do destinatário (nome e sobrenome, exatamente como consta no CPF).');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        if ($customerDocDigits !== '' && strlen($customerDocDigits) !== 11 && strlen($customerDocDigits) !== 14) {
            $this->session->setFlash('error', 'CPF (11 dígitos) ou CNPJ (14 dígitos) inválido.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $existingShipAddr = [];
        if (!empty($existingOrder['shipping_address'])) {
            if (is_array($existingOrder['shipping_address'])) {
                $existingShipAddr = $existingOrder['shipping_address'];
            } elseif (is_string($existingOrder['shipping_address'])) {
                $decoded = @json_decode($existingOrder['shipping_address'], true);
                if (is_array($decoded)) {
                    $existingShipAddr = $decoded;
                }
            }
        }

        $mergedShipAddr = array_merge($existingShipAddr, [
            'name'         => $customerName,
            'cpf'          => $customerDocDigits !== '' ? $customerDocDigits : ($existingShipAddr['cpf'] ?? ''),
            'birth_date'   => $birthDateIso !== '' ? $birthDateIso : ($existingShipAddr['birth_date'] ?? ''),
            'phone'        => $phone !== '' ? $phone : ($existingShipAddr['phone'] ?? ''),
            'street'       => $street !== '' ? $street : ($existingShipAddr['street'] ?? ''),
            'number'       => $number !== '' ? $number : ($existingShipAddr['number'] ?? ''),
            'complement'   => $complement,
            'neighborhood' => $neighborhood !== '' ? $neighborhood : ($existingShipAddr['neighborhood'] ?? ''),
            'city'         => $city !== '' ? $city : ($existingShipAddr['city'] ?? ''),
            'state'        => $state !== '' ? $state : ($existingShipAddr['state'] ?? ''),
            'zip'          => $zip !== '' ? $zip : ($existingShipAddr['zip'] ?? ''),
        ]);
        // Remove cache de dossiê formatado para regenerar com os novos dados
        unset($mergedShipAddr['formatted_clipboard']);
        if (isset($mergedShipAddr['dossier']['customer']) && is_array($mergedShipAddr['dossier']['customer'])) {
            $mergedShipAddr['dossier']['customer']['name'] = $customerName;
            if ($customerDocDigits !== '') {
                $mergedShipAddr['dossier']['customer']['cpf'] = $customerDocDigits;
            }
            if ($birthDateIso !== '') {
                $mergedShipAddr['dossier']['customer']['birth_date'] = $birthDateIso;
            }
            if ($phone !== '') {
                $mergedShipAddr['dossier']['customer']['phone'] = $phone;
            }
        }

        $saved = false;
        if (method_exists($this->orderRepo, 'updateRecipientData')) {
            $saved = (bool)$this->orderRepo->updateRecipientData(
                $orderRef,
                $customerName,
                $customerDocDigits !== '' ? $customerDocDigits : null,
                $mergedShipAddr
            );
        }

        // Sincroniza também o cadastro do cliente no DomainDrop (quando existente)
        $customerEmail = strtolower(trim((string)($existingOrder['customer_email'] ?? '')));
        if ($saved && $this->customerRepo !== null && $customerEmail !== '') {
            try {
                $cust = $this->customerRepo->findByEmail($customerEmail);
                if ($cust !== null && !empty($cust['id']) && method_exists($this->customerRepo, 'updateProfile')) {
                    $this->customerRepo->updateProfile((int)$cust['id'], [
                        'name'  => $customerName,
                        'cpf'   => $customerDocDigits !== '' ? $customerDocDigits : ($cust['cpf'] ?? null),
                        'phone' => $phone !== '' ? $phone : ($cust['phone'] ?? null),
                    ]);
                }
            } catch (Throwable) {
            }
        }

        if ($saved) {
            $this->session->setFlash('success', "✅ Dados do destinatário do pedido {$orderRef} atualizados! Você já pode reenviar para o AliExpress.");
        } else {
            $this->session->setFlash('error', "Não foi possível atualizar os dados do destinatário do pedido {$orderRef}.");
        }

        $returnUrl = ((string)$request->input('return_to', '') === 'detail' && ctype_digit($id))
            ? ($baseUrl . '/admin/dropship/orders/' . (int)$id)
            : ($baseUrl . '/admin/dropship/orders');
        return Response::redirect($returnUrl);
    }

    /**
     * Despacha um pedido pago para o AliExpress via API oficial (`aliexpress.ds.order.create` + Auto Pay).
     * Ação sempre controlada manualmente pelo administrador com CSRF + confirmação na UI.
     */
    public function dispatchToAliExpress(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isAjax = $this->isAjaxOrJson($request);

        if (!$this->verifyCsrf($request)) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $orderRef = trim((string)$request->input('order_ref', ''));
        $tryToPayRaw = $request->input('try_to_pay', '1');
        $tryToPay = ($tryToPayRaw === true || $tryToPayRaw === 1 || $tryToPayRaw === '1' || $tryToPayRaw === 'true');

        if ($this->orderDispatcher === null) {
            $msg = 'Serviço de despacho AliExpress não configurado.';
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => $msg], 500);
            }
            $this->session->setFlash('error', $msg);
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $res = $this->orderDispatcher->dispatchOrder($orderRef, $tryToPay);

        if ($isAjax) {
            return new JsonResponse($res, $res['success'] ? 200 : 422);
        }

        $this->session->setFlash($res['success'] ? 'success' : 'error', (string)$res['message']);
        return Response::redirect($baseUrl . '/admin/dropship/orders');
    }

    /**
     * Reconcilia um pedido travado em `dispatch_unknown` (vincula ID AliExpress via getDropshipOrder ou libera reenvio).
     * POST /admin/dropship/orders/{id}/reconcile-aliexpress
     */
    public function reconcileAliExpressDispatch(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isAjax = $this->isAjaxOrJson($request);

        if (!$this->verifyCsrf($request)) {
            $msg = 'Token de segurança inválido ou expirado.';
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => $msg], 403);
            }
            $this->session->setFlash('error', $msg);
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        if ($this->orderDispatcher === null || !method_exists($this->orderDispatcher, 'reconcileUnknownDispatch')) {
            $msg = 'Serviço de reconciliação AliExpress indisponível.';
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => $msg], 500);
            }
            $this->session->setFlash('error', $msg);
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $orderRef = trim((string)$request->input('order_ref', ''));
        $aeOrderId = trim((string)$request->input('aliexpress_order_id', ''));
        $confirmNotCreatedRaw = $request->input('confirm_not_created', false);
        $confirmNotCreated = ($confirmNotCreatedRaw === true || $confirmNotCreatedRaw === 1 || $confirmNotCreatedRaw === '1' || $confirmNotCreatedRaw === 'true');

        $res = $this->orderDispatcher->reconcileUnknownDispatch($orderRef, $aeOrderId !== '' ? $aeOrderId : null, $confirmNotCreated);

        if ($isAjax) {
            return new JsonResponse($res, $res['success'] ? 200 : 422);
        }

        $this->session->setFlash($res['success'] ? 'success' : 'error', (string)$res['message']);
        return Response::redirect($baseUrl . '/admin/dropship/orders');
    }

    /**
     * Consulta o SDK oficial do AliExpress para verificar se o item chegou ao destino.
     */
    public function checkOrderSdk(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isAjax = $this->isAjaxOrJson($request);

        if (!$this->verifyCsrf($request)) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $orderRef = trim((string)$request->input('order_ref', ''));
        $order = ($this->orderRepo !== null && $orderRef !== '') ? $this->orderRepo->findByOrderRef($orderRef) : null;
        if ($order === null) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Pedido não encontrado.'], 404);
            }
            $this->session->setFlash('error', 'Pedido não encontrado.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $trackingCode = trim((string)($order['tracking_code'] ?? ''));
        $aeOrderId = trim((string)($order['aliexpress_order_id'] ?? ''));
        $returnUrl = ((string)$request->input('return_to', '') === 'detail' && ctype_digit($id))
            ? ($baseUrl . '/admin/dropship/orders/' . (int)$id)
            : ($baseUrl . '/admin/dropship/orders');

        // Se ainda não há código de rastreio, mas já existe ID do pedido no AliExpress, sincroniza via TrackingContainer
        if ($trackingCode === '' && $aeOrderId !== '' && $this->trackingContainer !== null) {
            try {
                $synced = $this->trackingContainer->syncShipment($orderRef);
                $foundCode = trim((string)($synced['tracking_code'] ?? ''));
                $foundStatus = trim((string)($synced['status'] ?? 'awaiting_code'));
                $notif = $foundCode !== ''
                    ? OperationalMessageTranslator::trackingDiscovered($orderRef, $foundCode, $foundStatus)
                    : OperationalMessageTranslator::trackingAwaitingCode($orderRef, $aeOrderId, $foundStatus);
                if ($isAjax) {
                    return new JsonResponse([
                        'success'       => true,
                        'message'       => $notif['summary'],
                        'notification'  => $notif,
                        'tracking_code' => $foundCode,
                        'status'        => $foundStatus,
                    ]);
                }
                $this->session->setFlash($notif['level'], $notif['summary']);
                return Response::redirect($returnUrl);
            } catch (Throwable $e) {
                $notif = OperationalMessageTranslator::trackingLookupError($orderRef, $e->getMessage());
                if ($isAjax) {
                    return new JsonResponse([
                        'success'      => false,
                        'message'      => $notif['summary'],
                        'notification' => $notif,
                    ], 502);
                }
                $this->session->setFlash('error', $notif['summary']);
                return Response::redirect($returnUrl);
            }
        }

        if ($trackingCode === '' || $this->apiClient === null) {
            $notif = OperationalMessageTranslator::trackingLookupError($orderRef, 'Pedido sem código de rastreio ou ID AliExpress configurado.');
            if ($isAjax) {
                return new JsonResponse([
                    'success'      => false,
                    'message'      => $notif['summary'],
                    'notification' => $notif,
                ], 422);
            }
            $this->session->setFlash('error', $notif['summary']);
            return Response::redirect($returnUrl);
        }

        try {
            $sdkRes = $this->apiClient->queryTrackingInfo(
                logisticsNo: $trackingCode,
                origin: 'ESCROW',
                outRef: $aeOrderId,
                serviceName: preg_match('/BR$/i', $trackingCode) ? 'CORREIOS' : 'CAINIAO',
                toArea: \DomainSystem\Plugins\domain_drop\Helpers\StoreRegionResolver::resolveStoreCountry($this->apiClient)
            );

            $slaCalc = $this->slaService ?? new OrderSlaProgressService();
            $parsed = $slaCalc->parseSdkTracking($sdkRes);
            $summaryJson = json_encode($sdkRes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';

            if ($parsed['delivered']) {
                $this->orderRepo->updateSdkTracking(
                    $orderRef,
                    date('Y-m-d H:i:s'),
                    $summaryJson,
                    'delivered'
                );
                $notif = OperationalMessageTranslator::trackingDelivered($orderRef, $trackingCode);
            } else {
                $this->orderRepo->updateSdkTracking($orderRef, null, $summaryJson, null);
                $notif = OperationalMessageTranslator::trackingInTransit(
                    $orderRef,
                    $trackingCode,
                    (string)($parsed['last_event'] ?? ''),
                    (string)($parsed['status_code'] ?? '')
                );
            }

            if ($isAjax) {
                return new JsonResponse([
                    'success'      => true,
                    'delivered'    => $parsed['delivered'],
                    'message'      => $notif['summary'],
                    'notification' => $notif,
                    'tracking'     => $parsed,
                ]);
            }
            $this->session->setFlash($notif['level'], $notif['summary']);
        } catch (Throwable $e) {
            $notif = OperationalMessageTranslator::trackingLookupError($orderRef, $e->getMessage());
            if ($isAjax) {
                return new JsonResponse([
                    'success'      => false,
                    'message'      => $notif['summary'],
                    'notification' => $notif,
                ], 500);
            }
            $this->session->setFlash('error', $notif['summary']);
        }

        return Response::redirect($returnUrl);
    }

    /**
     * Botão único de intermediação com o fornecedor (PT-BR se Brasil, traduzido para Chinês se China).
     */
    public function mediateDispute(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isAjax = $this->isAjaxOrJson($request);

        if (!$this->verifyCsrf($request)) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $orderRef = trim((string)$request->input('order_ref', ''));
        $disputeId = (int)$request->input('dispute_id', 0);

        $order = ($this->orderRepo !== null && $orderRef !== '') ? $this->orderRepo->findByOrderRef($orderRef) : null;
        if ($order === null) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Pedido não encontrado.'], 404);
            }
            $this->session->setFlash('error', 'Pedido não encontrado.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $dispute = null;
        if ($this->disputeRepo !== null) {
            $dispute = $disputeId > 0 ? $this->disputeRepo->findById($disputeId) : null;
            if ($dispute === null) {
                $list = $this->disputeRepo->findByOrderRef($orderRef);
                $dispute = $list[0] ?? null;
            }
        }

        if ($dispute === null || $this->mediationService === null) {
            $msg = 'Nenhuma reclamação aberta encontrada para intermediar.';
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => $msg], 404);
            }
            $this->session->setFlash('error', $msg);
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $overrideOrigin = strtoupper(trim((string)$request->input('seller_origin', '')));
        if (in_array($overrideOrigin, ['BR', 'CN'], true)) {
            $dispute['seller_origin'] = $overrideOrigin;
        }

        $result = $this->mediationService->sendMediation($order, $dispute, $baseUrl);
        $langLabel = ($result['seller_language'] ?? '') === 'zh-CN'
            ? 'Chinês Simplificado (zh-CN)'
            : 'Português (pt-BR)';
        $deliveryStatus = (string)($result['delivery_status'] ?? SellerMediationService::STATUS_LOGGED_ONLY);

        if ($deliveryStatus === SellerMediationService::STATUS_EMAIL_SENT) {
            $msg = "✅ E-mail de intermediação enviado ao fornecedor em {$langLabel}!";
            $flashType = 'success';
        } elseif ($deliveryStatus === SellerMediationService::STATUS_FAILED) {
            $errDetail = trim((string)($result['error'] ?? 'erro SMTP'));
            $msg = "⚠️ Falha ao enviar e-mail ao fornecedor ({$errDetail}). A mensagem traduzida em {$langLabel} foi salva no painel para envio manual.";
            $flashType = 'error';
        } else {
            $msg = "📋 Mensagem em {$langLabel} gerada e registrada no painel (sem e-mail de fornecedor cadastrado — copie e cole na disputa oficial do AliExpress).";
            $flashType = 'info';
        }

        if ($isAjax) {
            return new JsonResponse([
                'success'            => $deliveryStatus !== SellerMediationService::STATUS_FAILED,
                'delivery_status'    => $deliveryStatus,
                'message'            => $msg,
                'seller_language'    => $result['seller_language'] ?? 'zh-CN',
                'channel'            => $result['channel'] ?? 'aliexpress_mediation_log',
                'translated_message' => $result['translated_message'] ?? '',
            ], $deliveryStatus === SellerMediationService::STATUS_FAILED ? 502 : 200);
        }

        $this->session->setFlash($flashType, $msg);
        return Response::redirect($baseUrl . '/admin/dropship/orders');
    }

    /**
     * Atualiza as 2 pernas financeiras/operacionais de uma disputa:
     * Perna 1 (Cliente <-> Loja) e Perna 2 (Loja <-> Fornecedor).
     */
    public function updateDisputeLegs(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isAjax = $this->isAjaxOrJson($request);

        if (!$this->verifyCsrf($request)) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $disputeId = (int)$id;
        if ($disputeId <= 0 || $this->disputeRepo === null || $this->disputeRepo->findById($disputeId) === null) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Disputa não encontrada.'], 404);
            }
            $this->session->setFlash('error', 'Disputa não encontrada.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $payload = [
            'customer_leg_status'   => trim((string)$request->input('customer_leg_status', 'pending')),
            'customer_refund_brl'   => $request->input('customer_refund_brl', ''),
            'supplier_leg_status'   => trim((string)$request->input('supplier_leg_status', 'pending')),
            'supplier_recovery_brl' => $request->input('supplier_recovery_brl', ''),
            'resolution_notes'      => trim((string)$request->input('resolution_notes', '')),
        ];

        $this->disputeRepo->updateResolutionLegs($disputeId, $payload);
        $msg = 'Tratativa em 2 Pernas (Cliente ↔ Loja & Loja ↔ Fornecedor) atualizada com sucesso!';

        if ($isAjax) {
            return new JsonResponse(['success' => true, 'message' => $msg]);
        }

        $this->session->setFlash('success', $msg);
        return Response::redirect($baseUrl . '/admin/dropship/orders');
    }

    /**
     * Estorno 1-Clique na API do Mercado Pago (Total ou Parcial) direto da disputa:
     * POST /admin/dropship/disputes/{id}/refund-mercadopago
     */
    public function refundDisputeViaGateway(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isAjax = $this->isAjaxOrJson($request);

        if (!$this->verifyCsrf($request)) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $disputeId = (int)$id;
        $dispute = ($disputeId > 0 && $this->disputeRepo !== null) ? $this->disputeRepo->findById($disputeId) : null;
        if ($dispute === null) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Disputa não encontrada.'], 404);
            }
            $this->session->setFlash('error', 'Disputa não encontrada.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        if ($this->refundExecutor === null) {
            $msg = 'Serviço de estorno automático do DomainCommerce não está ativo.';
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => $msg], 503);
            }
            $this->session->setFlash('error', $msg);
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $orderRef = trim((string)($dispute['order_ref'] ?? $request->input('order_ref', '')));
        $rawAmount = str_replace(',', '.', trim((string)$request->input('refund_amount_brl', '')));
        $amount = ($rawAmount !== '' && is_numeric($rawAmount) && (float)$rawAmount > 0.0)
            ? round((float)$rawAmount, 2)
            : null;
        $reason = trim((string)($dispute['reason'] ?? 'disputa_cliente'));

        $res = ($this->refundExecutor)($orderRef, $amount, $reason);
        if (empty($res['success'])) {
            $errMsg = (string)($res['message'] ?? 'Não foi possível concluir o estorno no Mercado Pago.');
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => $errMsg], 422);
            }
            $this->session->setFlash('error', $errMsg);
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $isPartial = !empty($res['is_partial']);
        $refundedAmt = round((float)($res['amount'] ?? ($amount ?? 0.0)), 2);
        $refundId = trim((string)($res['refund_id'] ?? ''));
        $refundStatus = strtolower(trim((string)($res['status'] ?? 'pending')));
        $isApproved = ($refundStatus === 'approved');

        $existingNotes = trim((string)($dispute['resolution_notes'] ?? ''));
        if ($isApproved) {
            $protocolLine = sprintf(
                'Estorno %s aprovado via Mercado Pago (Protocolo #%s — R$ %s).',
                $isPartial ? 'parcial' : 'integral',
                $refundId !== '' ? $refundId : 'OK',
                number_format($refundedAmt, 2, ',', '.')
            );
        } else {
            $protocolLine = sprintf(
                'Estorno %s solicitado ao Mercado Pago e PENDENTE de confirmação (Protocolo #%s — R$ %s).',
                $isPartial ? 'parcial' : 'integral',
                $refundId !== '' ? $refundId : 'PENDENTE',
                number_format($refundedAmt, 2, ',', '.')
            );
        }
        $newNotes = $existingNotes !== '' ? ($existingNotes . "\n" . $protocolLine) : $protocolLine;

        // Só marca Perna 1 como concluída (`refunded` / `partial_refunded`) se o gateway já confirmou `approved`.
        // Se `pending`, mantém Perna 1 como `pending` até a reconciliação confirmar a liquidação do estorno.
        $this->disputeRepo->updateResolutionLegs($disputeId, [
            'customer_leg_status'   => $isApproved ? ($isPartial ? 'partial_refunded' : 'refunded') : 'pending',
            'customer_refund_brl'   => $isApproved ? $refundedAmt : ($dispute['customer_refund_brl'] ?? null),
            'supplier_leg_status'   => (string)($dispute['supplier_leg_status'] ?? 'pending'),
            'supplier_recovery_brl' => $dispute['supplier_recovery_brl'] ?? null,
            'resolution_notes'      => $newNotes,
        ]);

        if ($isApproved && !$isPartial && $this->orderRepo !== null && $orderRef !== '') {
            try {
                $this->orderRepo->updateFulfillment($orderRef, 'refunded', null, null);
            } catch (Throwable $ignored) {
            }
        }

        $okMsg = ($isApproved ? '💸 ' : '⏳ ') . $protocolLine;
        if ($isAjax) {
            return new JsonResponse([
                'success'    => true,
                'status'     => $refundStatus,
                'refund_id'  => $refundId,
                'amount'     => $refundedAmt,
                'is_partial' => $isPartial,
                'message'    => $okMsg,
            ]);
        }

        $this->session->setFlash('success', $okMsg);
        return Response::redirect($baseUrl . '/admin/dropship/orders');
    }

    /**
     * Cria ou atualiza o fluxo de Logística Reversa / RMA de uma disputa:
     * POST /admin/dropship/disputes/{id}/rma
     */
    public function saveReturnRma(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isAjax = $this->isAjaxOrJson($request);

        if (!$this->verifyCsrf($request)) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $disputeId = (int)$id;
        $dispute = ($disputeId > 0 && $this->disputeRepo !== null) ? $this->disputeRepo->findById($disputeId) : null;
        if ($dispute === null || $this->returnRepo === null) {
            $msg = 'Disputa ou repositório de Logística Reversa (RMA) indisponível.';
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => $msg], 404);
            }
            $this->session->setFlash('error', $msg);
            return Response::redirect($baseUrl . '/admin/dropship/orders');
        }

        $rma = $this->returnRepo->upsertForDispute($disputeId, (string)($dispute['order_ref'] ?? ''), [
            'status'          => trim((string)$request->input('rma_status', 'authorized')),
            'return_address'  => trim((string)$request->input('return_address', '')),
            'return_carrier'  => trim((string)$request->input('return_carrier', '')),
            'return_tracking' => trim((string)$request->input('return_tracking', '')),
            'label_url'       => trim((string)$request->input('label_url', '')),
            'notes'           => trim((string)$request->input('rma_notes', '')),
        ]);

        $msg = '📦 Logística Reversa (' . ($rma['rma_code'] ?? 'RMA') . ') atualizada com sucesso!';
        if ($isAjax) {
            return new JsonResponse(['success' => true, 'rma' => $rma, 'message' => $msg]);
        }

        $this->session->setFlash('success', $msg);
        return Response::redirect($baseUrl . '/admin/dropship/orders');
    }

    public function customers(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $search = trim((string)$request->input('q', ''));
        $status = trim((string)$request->input('status', 'all'));
        $page = max(1, (int)$request->input('page', 1));
        $perPage = 15;

        $customers = [];
        $total = 0;
        $metrics = [
            'total_customers'     => 0,
            'active_customers'    => 0,
            'suspended_customers' => 0,
            'linked_orders'       => 0,
        ];

        if ($this->customerRepo !== null) {
            if (method_exists($this->customerRepo, 'listCustomers')) {
                $res = $this->customerRepo->listCustomers(
                    $page,
                    $perPage,
                    $search !== '' ? $search : null,
                    $status !== 'all' ? $status : null
                );
                $customers = $res['items'] ?? [];
                $total = (int)($res['total'] ?? count($customers));
            } else {
                $customers = $this->customerRepo->listAll($perPage, ($page - 1) * $perPage);
                $total = count($customers);
            }

            if (method_exists($this->customerRepo, 'getCustomerMetrics')) {
                $metrics = $this->customerRepo->getCustomerMetrics();
            }
        }

        $totalPages = max(1, (int)ceil($total / $perPage));
        $csrfToken = (string)$this->session->getCsrfToken();
        $flash = $this->session->getFlash();
        $currentSearch = $search;
        $currentStatus = $status;
        $recentDisputes = ($this->disputeRepo !== null && method_exists($this->disputeRepo, 'listRecent'))
            ? $this->disputeRepo->listRecent(30)
            : [];

        ob_start();
        include dirname(__DIR__) . '/views/admin/customers.php';
        $content = (string)ob_get_clean();

        return new ViewResponse($content, true);
    }

    /**
     * Ativa ou suspende a conta de um cliente cadastrado no DomainDrop.
     */
    public function updateCustomerStatus(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado. Tente novamente.');
            return Response::redirect($baseUrl . '/admin/dropship/customers');
        }

        $customerId = (int)$id;
        $newStatus = trim((string)$request->input('status', 'active'));
        if (!in_array($newStatus, ['active', 'suspended', 'blocked'], true)) {
            $newStatus = 'active';
        }

        if ($this->customerRepo !== null && method_exists($this->customerRepo, 'updateStatus')) {
            $this->customerRepo->updateStatus($customerId, $newStatus);
            $label = $newStatus === 'active' ? 'ativado' : 'suspenso';
            $this->session->setFlash('success', "Status do cliente #{$customerId} atualizado ({$label}).");
        } else {
            $this->session->setFlash('error', 'Repositório de clientes não disponível.');
        }

        return Response::redirect($baseUrl . '/admin/dropship/customers');
    }

    /**
     * Tela de Inteligência de Demanda e Livro de Presença: GET /admin/dropship/demand
     */
    public function demandLedger(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $selectedPeriod = trim((string)$request->input('period', date('Y-m')));
        if (!preg_match('/^\d{4}-\d{2}$/', $selectedPeriod)) {
            $selectedPeriod = date('Y-m');
        }
        $selectedDay = trim((string)$request->input('day', ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDay) || !str_starts_with($selectedDay, $selectedPeriod . '-')) {
            $selectedDay = '';
        }

        $livePulse = $this->metricsRepo ? $this->metricsRepo->getLivePulseMetrics() : [
            'period'                => date('Y-m'),
            'active_products_count' => 0,
            'total_detail_clicks'   => 0,
            'total_buy_clicks'      => 0,
            'total_conversions'     => 0,
            'total_demand_score'    => 0,
            'top_products'          => [],
        ];

        $rankings = $this->metricsRepo ? $this->metricsRepo->getMonthlyRankings($selectedPeriod, 30) : [];
        $categoryProfile = $this->metricsRepo ? $this->metricsRepo->getAudienceCategoryProfile($selectedPeriod) : [];

        // Prioriza leitura em JSON estruturado mensal (sem poluir o banco relacional), com suporte a filtro por dia
        $dailyCounts = [];
        if ($this->logStorage !== null) {
            try { $this->logStorage->purgeExpiredLogs(2); } catch (\Throwable $e) {}
            if (method_exists($this->logStorage, 'getDailyCounts')) {
                $dailyCounts = $this->logStorage->getDailyCounts($selectedPeriod);
            }
            if ($selectedDay !== '' && method_exists($this->logStorage, 'getInteractionsByDate')) {
                $recentActivities = $this->logStorage->getInteractionsByDate($selectedDay, $selectedPeriod, 300);
            } else {
                $recentActivities = $this->logStorage->getRecentInteractions($selectedPeriod, 50);
            }
        } else {
            if ($this->metricsRepo !== null && method_exists($this->metricsRepo, 'getDailyActivityCounts')) {
                $dailyCounts = $this->metricsRepo->getDailyActivityCounts($selectedPeriod);
            }
            if ($selectedDay !== '' && $this->metricsRepo !== null && method_exists($this->metricsRepo, 'getActivityLogsByDate')) {
                $recentActivities = $this->metricsRepo->getActivityLogsByDate($selectedDay, 300);
            } else {
                $recentActivities = $this->metricsRepo ? $this->metricsRepo->getRecentActivityLogs(50) : [];
            }
        }

        $csrfToken = (string)$this->session->getCsrfToken();
        $flash = $this->session->getFlash();
        $flashMsg = $flash['msg'] ?? null;
        $flashType = $flash['type'] ?? null;
        $periodStorageInfo = ($this->logStorage !== null && method_exists($this->logStorage, 'getPeriodStorageInfo'))
            ? $this->logStorage->getPeriodStorageInfo($selectedPeriod)
            : ['is_compressed' => false, 'has_plain' => false, 'size_bytes' => 0, 'folder' => ''];

        // Enriquecimento passivo de Cidade/País/Operadora por IP (com cache local de 30 dias, zero impacto no front-end)
        $ipGeoMap = [];
        try {
            $ipsToResolve = [];
            foreach ($recentActivities as $actRow) {
                if (is_array($actRow) && !empty($actRow['ip_address'])) {
                    $ipsToResolve[] = (string)$actRow['ip_address'];
                }
            }
            if ($ipsToResolve !== []) {
                $ipGeoMap = (new \DomainSystem\Plugins\domain_drop\Services\IpGeoLookupService())->resolveBatch($ipsToResolve);
            }
        } catch (\Throwable) {
            $ipGeoMap = [];
        }

        ob_start();
        include dirname(__DIR__) . '/views/admin/demand.php';
        $content = ob_get_clean();

        return new ViewResponse($content ?: '');
    }

    /**
     * Arquiva e compacta em .json.gz os logs do mês selecionado (mantendo consulta ativa no combobox).
     */
    public function archiveDemandMonth(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $period = trim((string)$request->input('period', date('Y-m')));
        if (!preg_match('/^\d{4}-\d{2}$/', $period)) {
            $period = date('Y-m');
        }

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship/demand?period=' . urlencode($period));
        }

        if ($this->logStorage !== null && method_exists($this->logStorage, 'archiveAndCompressPeriod')) {
            $snapshot = [
                'period'           => $period,
                'archived_at'      => date('Y-m-d H:i:s'),
                'rankings'         => $this->metricsRepo ? $this->metricsRepo->getMonthlyRankings($period, 50) : [],
                'category_profile' => $this->metricsRepo ? $this->metricsRepo->getAudienceCategoryProfile($period) : [],
            ];
            $res = $this->logStorage->archiveAndCompressPeriod($period, $snapshot);
            if (!empty($res['archived'])) {
                $origKb = round(((int)$res['original_bytes']) / 1024, 1);
                $compKb = round(((int)$res['compressed_bytes']) / 1024, 1);
                $this->session->setFlash('success', "📦 Mês {$period} arquivado e compactado com sucesso ({$origKb} KB → {$compKb} KB em .json.gz)! Continua disponível para consulta no combobox.");
            } else {
                $this->session->setFlash('info', "Nenhum log pendente para compactar no período {$period}.");
            }
        }

        return Response::redirect($baseUrl . '/admin/dropship/demand?period=' . urlencode($period));
    }

    /**
     * Botão de Emergência: zera todos os registros de demanda e livro de presença do mês selecionado.
     */
    public function clearDemandMonth(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $period = trim((string)$request->input('period', date('Y-m')));
        if (!preg_match('/^\d{4}-\d{2}$/', $period)) {
            $period = date('Y-m');
        }

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship/demand?period=' . urlencode($period));
        }

        $dbDeleted = 0;
        if ($this->metricsRepo !== null && method_exists($this->metricsRepo, 'clearPeriod')) {
            $dbDeleted = $this->metricsRepo->clearPeriod($period);
        }

        $fileCleared = false;
        if ($this->logStorage !== null && method_exists($this->logStorage, 'clearPeriod')) {
            $fileCleared = $this->logStorage->clearPeriod($period);
        }

        $this->session->setFlash(
            'success',
            "🧹 Limpeza de emergência concluída para {$period}: {$dbDeleted} registro(s) zerados no banco" . ($fileCleared ? ' e arquivos mensais removidos.' : '.')
        );

        return Response::redirect($baseUrl . '/admin/dropship/demand?period=' . urlencode($period));
    }

    private function verifyCsrf(Request $request): bool
    {
        $token = (string)$request->input('csrf_token', (string)$request->input('_csrf', (string)($request->server['HTTP_X_CSRF_TOKEN'] ?? '')));
        $expected = (string)$this->session->getCsrfToken();
        return $token !== '' && hash_equals($expected, $token);
    }

    private function isAjaxOrJson(Request $request): bool
    {
        $reqServer = is_array($request->server ?? null) ? $request->server : [];
        $xrw = (string)($reqServer['HTTP_X_REQUESTED_WITH'] ?? ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        $secFetch = (string)($reqServer['HTTP_SEC_FETCH_DEST'] ?? ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''));
        $accept = (string)($reqServer['HTTP_ACCEPT'] ?? ($_SERVER['HTTP_ACCEPT'] ?? ''));

        $serverAjax = $xrw !== '' && strtolower($xrw) === 'xmlhttprequest';
        $serverFetch = $secFetch === 'empty';
        $serverAccept = $accept !== '' && str_contains(strtolower($accept), 'application/json');
        $reqIsAjax = method_exists($request, 'isAjax') && $request->isAjax();
        return $serverAjax || $serverFetch || $serverAccept || $reqIsAjax;
    }
}
