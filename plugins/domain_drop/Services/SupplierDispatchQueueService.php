<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\Plugins\domain_drop\Contracts\AliExpressOrderDispatchServiceInterface;
use DomainSystem\Plugins\domain_drop\Contracts\SupplierOrderStatus;
use Throwable;

/**
 * Fila persistente leve (Outbox em disco com flock + escrita atômica) para desacoplar
 * o despacho automático na AliExpress do ciclo HTTP de confirmação de pagamento (`payment.approved`).
 * Compatível com hospedagem compartilhada Hostinger (drenada via `/dropship/cron-tick`).
 */
final class SupplierDispatchQueueService
{
    public const MAX_ATTEMPTS = 3;
    private string $queuePath;

    public function __construct(?string $queuePath = null)
    {
        if ($queuePath !== null && trim($queuePath) !== '') {
            $this->queuePath = $queuePath;
        } else {
            $root = defined('DOMAIN_SYSTEM_ROOT') ? rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') : dirname(__DIR__, 4);
            $this->queuePath = $root . '/storage/cache/dropship_dispatch_queue.json';
        }
    }

    /**
     * Enfileira um pedido para despacho automático de forma idempotente (nunca duplica o mesmo order_ref).
     */
    public function enqueue(string $orderRef, bool $tryToPay = true): bool
    {
        $cleanRef = trim($orderRef);
        if ($cleanRef === '') {
            return false;
        }

        return $this->withLock(function () use ($cleanRef, $tryToPay): bool {
            $items = $this->readItems();
            foreach ($items as $item) {
                if ((string)($item['order_ref'] ?? '') === $cleanRef) {
                    return true; // Idempotente: já enfileirado
                }
            }

            $items[] = [
                'order_ref'     => $cleanRef,
                'try_to_pay'    => $tryToPay,
                'attempts'      => 0,
                'enqueued_at'   => time(),
                'next_retry_at' => time(),
                'last_error'    => '',
            ];

            $this->writeItemsAtomic($items);
            return true;
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listPending(): array
    {
        return $this->withLock(fn (): array => $this->readItems());
    }

    /**
     * Processa até $maxBatch pedidos prontos da fila persistente.
     *
     * @param ?callable(string, array<string, mixed>): void $onAlert
     * @return array{processed: int, dispatched: int, deferred: int, failed: int, remaining: int}
     */
    public function processPending(
        AliExpressOrderDispatchServiceInterface $dispatcher,
        int $maxBatch = 5,
        ?callable $onAlert = null
    ): array {
        $batch = max(1, min(20, $maxBatch));
        $now = time();

        // Retira da fila os itens elegíveis sob lock curto para não segurar flock durante chamadas HTTP
        $due = $this->withLock(function () use ($batch, $now): array {
            $items = $this->readItems();
            $picked = [];
            $kept = [];

            foreach ($items as $item) {
                $nextRetry = (int)($item['next_retry_at'] ?? 0);
                if (count($picked) < $batch && $nextRetry <= $now) {
                    $picked[] = $item;
                } else {
                    $kept[] = $item;
                }
            }

            if ($picked !== []) {
                $this->writeItemsAtomic($kept);
            }
            return $picked;
        });

        $processed = 0;
        $dispatched = 0;
        $deferred = 0;
        $failed = 0;
        $requeue = [];

        foreach ($due as $item) {
            $orderRef = trim((string)($item['order_ref'] ?? ''));
            if ($orderRef === '') {
                continue;
            }
            $tryToPay = (bool)($item['try_to_pay'] ?? true);
            $attempts = (int)($item['attempts'] ?? 0) + 1;
            $processed++;

            try {
                $res = $dispatcher->dispatchOrder($orderRef, $tryToPay);
            } catch (Throwable $e) {
                $res = [
                    'success'         => false,
                    'supplier_status' => SupplierOrderStatus::DISPATCH_UNKNOWN->value,
                    'message'         => 'Exceção inesperada no despacho: ' . $e->getMessage(),
                ];
            }

            $status = (string)($res['supplier_status'] ?? '');
            if (!empty($res['success'])) {
                $dispatched++;
                if ($status === SupplierOrderStatus::PAYMENT_PENDING->value && $onAlert !== null) {
                    $onAlert($orderRef, $res);
                }
                continue;
            }

            // dispatch_unknown e stock_conflict NUNCA devem ser reenfileirados automaticamente (risco de compra dupla ou estoque zerado)
            if (in_array($status, [SupplierOrderStatus::DISPATCH_UNKNOWN->value, 'dispatch_unknown', 'stock_conflict'], true)) {
                $failed++;
                $this->recordTerminalCooldown($orderRef);
                if ($onAlert !== null) {
                    $onAlert($orderRef, $res);
                }
                continue;
            }

            // Recusa formal antes de criar pedido: tenta novamente com backoff até MAX_ATTEMPTS
            if ($attempts < self::MAX_ATTEMPTS) {
                $deferred++;
                $item['attempts'] = $attempts;
                $item['next_retry_at'] = time() + ($attempts * 60);
                $item['last_error'] = (string)($res['message'] ?? '');
                $requeue[] = $item;
            } else {
                $failed++;
                $this->recordTerminalCooldown($orderRef);
                if ($onAlert !== null) {
                    $onAlert($orderRef, $res);
                }
            }
        }

        if ($requeue !== []) {
            $this->withLock(function () use ($requeue): void {
                $items = $this->readItems();
                $existingRefs = array_column($items, 'order_ref');
                foreach ($requeue as $rq) {
                    if (!in_array($rq['order_ref'], $existingRefs, true)) {
                        $items[] = $rq;
                    }
                }
                $this->writeItemsAtomic($items);
            });
        }

        return [
            'processed'  => $processed,
            'dispatched' => $dispatched,
            'deferred'   => $deferred,
            'failed'     => $failed,
            'remaining'  => count($this->listPending()),
        ];
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function withLock(callable $callback): mixed
    {
        $dir = dirname($this->queuePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $fp = @fopen($this->queuePath . '.lock', 'c+');
        if ($fp === false) {
            return $callback();
        }
        try {
            @flock($fp, LOCK_EX);
            return $callback();
        } finally {
            @flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function readItems(): array
    {
        if (!is_file($this->queuePath)) {
            return [];
        }
        $raw = @file_get_contents($this->queuePath);
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !is_array($decoded['items'] ?? null)) {
            return [];
        }
        return array_values(array_filter($decoded['items'], 'is_array'));
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    /**
     * Registra cooldown (6h) após falha terminal (ex.: 3 tentativas esgotadas ou stock_conflict)
     * para impedir re-enfileiramento infinito pelo reconciliador do cron-tick.
     */
    public function recordTerminalCooldown(string $orderRef, int $ttlSeconds = 21600): void
    {
        $cleanRef = trim($orderRef);
        if ($cleanRef === '') {
            return;
        }
        $cooldownFile = $this->queuePath . '.cooldown.json';
        $this->withLock(static function () use ($cooldownFile, $cleanRef, $ttlSeconds): void {
            $now = time();
            $map = [];
            if (is_file($cooldownFile)) {
                $decoded = json_decode((string)@file_get_contents($cooldownFile), true);
                if (is_array($decoded)) {
                    foreach ($decoded as $k => $exp) {
                        if ((int)$exp > $now) {
                            $map[(string)$k] = (int)$exp;
                        }
                    }
                }
            }
            $map[$cleanRef] = $now + max(60, $ttlSeconds);
            @file_put_contents($cooldownFile, json_encode($map, JSON_UNESCAPED_SLASHES), LOCK_EX);
        });
    }

    public function isInTerminalCooldown(string $orderRef): bool
    {
        $cleanRef = trim($orderRef);
        if ($cleanRef === '') {
            return false;
        }
        $cooldownFile = $this->queuePath . '.cooldown.json';
        if (!is_file($cooldownFile)) {
            return false;
        }
        $decoded = json_decode((string)@file_get_contents($cooldownFile), true);
        if (!is_array($decoded)) {
            return false;
        }
        return isset($decoded[$cleanRef]) && (int)$decoded[$cleanRef] > time();
    }

    private function writeItemsAtomic(array $items): void
    {
        $payload = json_encode(
            ['schema' => 'domain_drop.dispatch_queue.v1', 'items' => array_values($items)],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        if (!is_string($payload)) {
            return;
        }
        $tmp = $this->queuePath . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $payload, LOCK_EX) !== false) {
            if (!@rename($tmp, $this->queuePath)) {
                @unlink($tmp);
                @file_put_contents($this->queuePath, $payload, LOCK_EX);
            }
        }
    }
}
