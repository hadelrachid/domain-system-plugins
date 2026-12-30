<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DemandMetricsRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DemandTrackerInterface;
use DomainSystem\Plugins\domain_drop\DTO\DemandEvent;

/**
 * Rastreia cliques com proteção anti-ruído baseada na sessão (SRP).
 */
final class SessionGuardedDemandTracker implements DemandTrackerInterface
{
    /**
     * Debounce mínimo (em segundos) apenas para prevenir duplo-clique acidental de mouse.
     * Permite auditoria imediata no exato tempo de cada interação do visitante.
     */
    private const DEFAULT_DEBOUNCE_SECONDS = 2;

    public function __construct(
        private readonly DemandMetricsRepositoryInterface $repository,
        private readonly ?SessionManagerInterface $session = null,
        private readonly int $debounceSeconds = self::DEFAULT_DEBOUNCE_SECONDS,
        private readonly ?\DomainSystem\Plugins\domain_drop\Contracts\DemandLogStorageInterface $logStorage = null
    ) {
    }

    public function recordInteraction(DemandEvent $event): bool
    {
        $productId = trim($event->productId);
        if ($productId === '') {
            return false;
        }

        // Ignora navegações internas de administradores/gestores logados para não inflar leads humanos
        if ($event->actionType !== 'conversion' && $this->isAdminSession()) {
            return false;
        }

        // Separa bots/crawlers (Googlebot IPv4/IPv6, Bingbot, scrapers e rajadas distribuídas de proxy)
        // dos visitantes humanos: grava com user_type='bot_crawler' sem inflar métricas humanas.
        if (
            $event->actionType !== 'conversion'
            && ($event->userType === 'bot_crawler' || BotUserAgentDetector::isBot(null, $event->ipAddress) || $this->isDistributedBotBurst($event))
        ) {
            if ($this->logStorage !== null) {
                $botEvent = new DemandEvent(
                    productId: $event->productId,
                    productTitle: $event->productTitle,
                    categorySlug: $event->categorySlug,
                    actionType: $event->actionType,
                    userType: 'bot_crawler',
                    customerId: null,
                    customerName: null,
                    customerEmail: null,
                    sessionId: $event->sessionId,
                    ipAddress: $event->ipAddress
                );
                $this->logStorage->appendInteraction($botEvent);
            }
            return false;
        }

        // Valida duplicação na sessão (evita F5 e cliques repetidos inflarem o placar)
        if ($this->isDuplicate($productId, $event->actionType)) {
            return false;
        }

        // 1. Registra no arquivo JSON mensal (sem poluir o banco de dados)
        if ($this->logStorage !== null) {
            $this->logStorage->appendInteraction($event);
        }

        // 2. Incrementa a métrica consolidada agregada no banco de dados
        $this->repository->incrementMetric(
            $productId,
            $event->productTitle,
            $event->categorySlug,
            $event->actionType,
            $event
        );

        return true;
    }

    public function promoteSession(
        string $sessionId,
        int $customerId,
        string $customerName,
        string $customerEmail,
        ?string $ipAddress = null
    ): int {
        $ip = $ipAddress ?: DemandEvent::resolveClientIp();
        $promoted = 0;

        if ($this->logStorage !== null) {
            $promoted += $this->logStorage->promoteInteractions(
                $sessionId,
                $customerId,
                $customerName,
                $customerEmail,
                $ip
            );
        }

        if ($this->repository instanceof DemandMetricsRepositoryInterface) {
            $promoted += $this->repository->promoteInteractions(
                $sessionId,
                $customerId,
                $customerName,
                $customerEmail,
                $ip
            );
        }

        return $promoted;
    }

    private function isDuplicate(string $productId, string $actionType): bool
    {
        if ($this->session === null) {
            return false;
        }

        // Conversões de venda real nunca são barradas por trava de clique
        if ($actionType === 'conversion') {
            return false;
        }

        $sessionKey = 'tracked_drop_' . $actionType . '_' . md5($productId);
        $lastRecorded = (int)$this->session->get($sessionKey, 0);
        $now = time();

        if ($lastRecorded > 0 && ($now - $lastRecorded) < $this->debounceSeconds) {
            return true;
        }

        $this->session->set($sessionKey, $now);
        return false;
    }

    private function isAdminSession(): bool
    {
        if ($this->session === null || !$this->session->has('user_id')) {
            return false;
        }
        $role = strtolower((string)$this->session->get('user_role', ''));
        return in_array($role, ['admin', 'manager', 'editor', 'support'], true);
    }

    /**
     * Detecta rajadas distribuídas de scrapers/proxies residenciais (>= 3 IPs distintos em 5s).
     */
    private function isDistributedBotBurst(DemandEvent $event): bool
    {
        if ($this->logStorage === null || $event->userType === 'cliente_logado') {
            return false;
        }

        try {
            $recent = $this->logStorage->getRecentInteractions(null, 8);
        } catch (\Throwable) {
            return false;
        }

        if (count($recent) < 3) {
            return false;
        }

        $now = time();
        $distinctIps = [];
        $currentIp = trim((string)($event->ipAddress ?? ''));
        if ($currentIp !== '') {
            $distinctIps[$currentIp] = true;
        }

        foreach ($recent as $row) {
            if (!is_array($row)) {
                continue;
            }
            $tsStr = (string)($row['timestamp'] ?? ($row['created_at'] ?? ''));
            $ts = $tsStr !== '' ? strtotime($tsStr) : false;
            if ($ts === false || abs($now - $ts) > 5) {
                continue;
            }
            $rowIp = trim((string)($row['ip_address'] ?? ''));
            if ($rowIp !== '') {
                $distinctIps[$rowIp] = true;
            }
        }

        return count($distinctIps) >= 4;
    }
}
