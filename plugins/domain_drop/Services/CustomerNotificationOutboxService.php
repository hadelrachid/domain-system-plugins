<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services;

use DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface;
use Throwable;

/**
 * Outbox persistente e idempotente para notificações por e-mail de clientes (SRP / SOLID).
 *
 * - Chave idempotente por pedido + evento (`{order_ref}:paid`, `{order_ref}:shipped`, `{order_ref}:delivered`),
 *   impedindo envio duplicado mesmo após retries ou reprocessamento de webhooks.
 * - Armazenamento atômico em disco com `flock(LOCK_EX)` (compatível com Hostinger).
 * - Retry automático com backoff progressivo via `/dropship/cron-tick`.
 */
final class CustomerNotificationOutboxService
{
    public const DEFAULT_LEASE_SECONDS = 120;

    private string $storagePath;

    public function __construct(?string $storagePath = null)
    {
        if ($storagePath !== null && trim($storagePath) !== '') {
            $this->storagePath = $storagePath;
        } else {
            $root = defined('DOMAIN_SYSTEM_ROOT') ? rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') : dirname(__DIR__, 4);
            $this->storagePath = $root . '/storage/cache/domain_drop_notification_outbox.json';
        }
    }

    /**
     * Envia imediatamente com idempotência; se SMTP falhar ou mailer estiver ausente, enfileira para retry.
     */
    public function sendOrQueue(
        string $idempotencyKey,
        string $to,
        string $subject,
        string $html,
        ?EmailSenderInterface $mailer,
        ?int $nowTs = null
    ): bool {
        $key = strtolower(trim($idempotencyKey));
        $cleanTo = trim($to);
        if ($key === '' || $cleanTo === '' || filter_var($cleanTo, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        $now = $nowTs ?? time();

        // 1. Claim atômico sob flock: impede envio duplicado tanto se já enviado quanto se outro worker detém lease ativo
        $claimState = $this->withLockedState(static function (array &$state) use ($key, $cleanTo, $subject, $html, $now): string {
            $existing = $state[$key] ?? null;
            if (is_array($existing)) {
                $st = (string)($existing['status'] ?? '');
                if ($st === 'sent') {
                    return 'already_sent';
                }
                if ($st === 'processing' && (int)($existing['lease_until'] ?? 0) > $now) {
                    return 'in_flight';
                }
            }

            $state[$key] = [
                'key'           => $key,
                'to'            => $cleanTo,
                'subject'       => $subject,
                'html'          => $html,
                'status'        => 'processing',
                'attempts'      => (int)($state[$key]['attempts'] ?? 0),
                'last_error'    => $state[$key]['last_error'] ?? null,
                'next_retry_at' => 0,
                'lease_until'   => $now + self::DEFAULT_LEASE_SECONDS,
                'sent_at'       => null,
                'updated_at'    => gmdate('c', $now),
            ];
            return 'claimed';
        });
        if ($claimState === 'already_sent' || $claimState === 'in_flight') {
            return true;
        }

        // 2. Tenta envio imediato quando o mailer estiver disponível
        $error = null;
        if ($mailer !== null) {
            try {
                $mailer->send($cleanTo, $subject, $html);
                $this->withLockedState(static function (array &$state) use ($key, $cleanTo, $subject, $now): bool {
                    $state[$key] = [
                        'key'           => $key,
                        'to'            => $cleanTo,
                        'subject'       => $subject,
                        'html'          => '', // Não retém corpo HTML após envio confirmado
                        'status'        => 'sent',
                        'attempts'      => (int)($state[$key]['attempts'] ?? 0) + 1,
                        'last_error'    => null,
                        'next_retry_at' => 0,
                        'lease_until'   => 0,
                        'sent_at'       => gmdate('c', $now),
                        'updated_at'    => gmdate('c', $now),
                    ];
                    return true;
                });
                return true;
            } catch (Throwable $e) {
                $error = mb_substr($e->getMessage(), 0, 300, 'UTF-8');
            }
        } else {
            $error = 'Mailer (core.mailer) indisponível no momento.';
        }

        // 3. Falha SMTP ou mailer ausente: libera lease e persiste na fila para retry automático sem perder o evento
        $this->withLockedState(static function (array &$state) use ($key, $cleanTo, $subject, $html, $error, $now): bool {
            $prevAttempts = (int)($state[$key]['attempts'] ?? 0);
            $attempts = $prevAttempts + 1;
            $state[$key] = [
                'key'           => $key,
                'to'            => $cleanTo,
                'subject'       => $subject,
                'html'          => $html,
                'status'        => 'pending',
                'attempts'      => $attempts,
                'last_error'    => $error,
                'next_retry_at' => $now + min(1800, 60 * $attempts),
                'lease_until'   => 0,
                'sent_at'       => null,
                'updated_at'    => gmdate('c', $now),
            ];
            return true;
        });

        return false;
    }

    /**
     * Processa até `$limit` notificações pendentes cujo `next_retry_at <= now`.
     *
     * @return array{processed: int, sent: int, failed: int, remaining: int}
     */
    public function processPending(?EmailSenderInterface $mailer, int $limit = 10, int $maxAttempts = 5, ?int $nowTs = null): array
    {
        $now = $nowTs ?? time();
        $safeLimit = max(1, min(50, $limit));
        $safeMax = max(1, $maxAttempts);

        $candidates = $this->withLockedState(static function (array &$state) use ($now, $safeLimit): array {
            $picked = [];
            foreach ($state as $key => $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $st = (string)($entry['status'] ?? '');
                $isDuePending = ($st === 'pending' && (int)($entry['next_retry_at'] ?? 0) <= $now);
                $isExpiredProcessing = ($st === 'processing' && (int)($entry['lease_until'] ?? 0) <= $now);
                if (!$isDuePending && !$isExpiredProcessing) {
                    continue;
                }
                $state[$key]['status'] = 'processing';
                $state[$key]['lease_until'] = $now + self::DEFAULT_LEASE_SECONDS;
                $state[$key]['updated_at'] = gmdate('c', $now);
                $picked[] = $entry;
                if (count($picked) >= $safeLimit) {
                    break;
                }
            }
            return $picked;
        });

        $processed = 0;
        $sent = 0;
        $failed = 0;

        foreach ($candidates as $job) {
            $processed++;
            $key = (string)($job['key'] ?? '');
            $to = (string)($job['to'] ?? '');
            $subject = (string)($job['subject'] ?? '');
            $html = (string)($job['html'] ?? '');

            $err = null;
            $ok = false;
            if ($mailer !== null && $to !== '' && $html !== '') {
                try {
                    $mailer->send($to, $subject, $html);
                    $ok = true;
                } catch (Throwable $e) {
                    $err = mb_substr($e->getMessage(), 0, 300, 'UTF-8');
                }
            } else {
                $err = 'Mailer indisponível durante retry.';
            }

            if ($ok) {
                $sent++;
                $this->withLockedState(static function (array &$state) use ($key, $now): bool {
                    if (isset($state[$key])) {
                        $state[$key]['status'] = 'sent';
                        $state[$key]['html'] = '';
                        $state[$key]['last_error'] = null;
                        $state[$key]['next_retry_at'] = 0;
                        $state[$key]['lease_until'] = 0;
                        $state[$key]['sent_at'] = gmdate('c', $now);
                        $state[$key]['updated_at'] = gmdate('c', $now);
                    }
                    return true;
                });
            } else {
                $failed++;
                $this->withLockedState(static function (array &$state) use ($key, $err, $safeMax, $now): bool {
                    if (isset($state[$key])) {
                        $attempts = (int)($state[$key]['attempts'] ?? 0) + 1;
                        $state[$key]['attempts'] = $attempts;
                        $state[$key]['last_error'] = $err;
                        $state[$key]['lease_until'] = 0;
                        $state[$key]['updated_at'] = gmdate('c', $now);
                        if ($attempts >= $safeMax) {
                            $state[$key]['status'] = 'failed';
                            $state[$key]['next_retry_at'] = 0;
                        } else {
                            $state[$key]['status'] = 'pending';
                            $state[$key]['next_retry_at'] = $now + min(3600, 60 * $attempts);
                        }
                    }
                    return true;
                });
            }
        }

        $remaining = $this->withLockedState(static function (array &$state): int {
            $cnt = 0;
            foreach ($state as $entry) {
                if (is_array($entry) && ($entry['status'] ?? '') === 'pending') {
                    $cnt++;
                }
            }
            return $cnt;
        });

        return [
            'processed' => $processed,
            'sent'      => $sent,
            'failed'    => $failed,
            'remaining' => $remaining,
        ];
    }

    /**
     * Disparo manual forçado pelo administrador: ignora idempotência anterior, tenta envio SMTP imediato,
     * registra o resultado real (`sent` ou `failed` com `last_error`) e retorna o diagnóstico completo.
     *
     * @return array{ok: bool, error: ?string, sent_at: ?string}
     */
    public function forceSend(
        string $idempotencyKey,
        string $to,
        string $subject,
        string $html,
        ?EmailSenderInterface $mailer,
        ?int $nowTs = null
    ): array {
        $key = strtolower(trim($idempotencyKey));
        $cleanTo = trim($to);
        if ($key === '' || $cleanTo === '' || filter_var($cleanTo, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'error' => 'E-mail do destinatário inválido ou ausente.', 'sent_at' => null];
        }

        $now = $nowTs ?? time();
        $error = null;

        if ($mailer !== null) {
            try {
                $mailer->send($cleanTo, $subject, $html);
                $sentAt = gmdate('c', $now);
                $this->withLockedState(static function (array &$state) use ($key, $cleanTo, $subject, $sentAt): bool {
                    $state[$key] = [
                        'key'           => $key,
                        'to'            => $cleanTo,
                        'subject'       => $subject,
                        'html'          => '',
                        'status'        => 'sent',
                        'attempts'      => (int)($state[$key]['attempts'] ?? 0) + 1,
                        'last_error'    => null,
                        'next_retry_at' => 0,
                        'lease_until'   => 0,
                        'sent_at'       => $sentAt,
                        'updated_at'    => $sentAt,
                    ];
                    return true;
                });
                return ['ok' => true, 'error' => null, 'sent_at' => $sentAt];
            } catch (Throwable $e) {
                $error = mb_substr($e->getMessage(), 0, 300, 'UTF-8');
            }
        } else {
            $error = 'Mailer (core.mailer) não configurado ou indisponível.';
        }

        $updatedAt = gmdate('c', $now);
        $this->withLockedState(static function (array &$state) use ($key, $cleanTo, $subject, $html, $error, $updatedAt): bool {
            $state[$key] = [
                'key'           => $key,
                'to'            => $cleanTo,
                'subject'       => $subject,
                'html'          => $html,
                'status'        => 'failed',
                'attempts'      => (int)($state[$key]['attempts'] ?? 0) + 1,
                'last_error'    => $error,
                'next_retry_at' => 0,
                'lease_until'   => 0,
                'sent_at'       => null,
                'updated_at'    => $updatedAt,
            ];
            return true;
        });

        return ['ok' => false, 'error' => $error, 'sent_at' => null];
    }

    /**
     * Retorna o resumo de status de envio das 4 etapas transacionais para um pedido específico.
     *
     * @return array<string, array{status: string, attempts: int, sent_at: ?string, updated_at: ?string, last_error: ?string, to: string, subject: string}>
     */
    public function getOrderNotificationLog(string $orderRef): array
    {
        $prefix = strtolower(trim($orderRef));
        $empty = static fn (): array => [
            'status'     => 'not_sent',
            'attempts'   => 0,
            'sent_at'    => null,
            'updated_at' => null,
            'last_error' => null,
            'to'         => '',
            'subject'    => '',
        ];

        $result = [
            'paid'               => $empty(),
            'supplier_confirmed' => $empty(),
            'shipped'            => $empty(),
            'delivered'          => $empty(),
        ];

        if ($prefix === '') {
            return $result;
        }

        $snapshot = $this->getSnapshot();
        foreach ($snapshot as $key => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $k = strtolower((string)$key);
            if (!str_starts_with($k, $prefix . ':')) {
                continue;
            }
            $suffix = substr($k, strlen($prefix) + 1);
            $stage = match (true) {
                $suffix === 'paid' => 'paid',
                $suffix === 'supplier_confirmed' => 'supplier_confirmed',
                $suffix === 'shipped' || str_starts_with($suffix, 'shipped:') => 'shipped',
                $suffix === 'delivered' => 'delivered',
                default => null,
            };
            if ($stage === null) {
                continue;
            }

            $existingUpdated = (string)($result[$stage]['updated_at'] ?? '');
            $candidateUpdated = (string)($entry['updated_at'] ?? '');
            if ($result[$stage]['status'] === 'not_sent' || $candidateUpdated >= $existingUpdated) {
                $result[$stage] = [
                    'status'     => (string)($entry['status'] ?? 'pending'),
                    'attempts'   => (int)($entry['attempts'] ?? 0),
                    'sent_at'    => is_string($entry['sent_at'] ?? null) ? $entry['sent_at'] : null,
                    'updated_at' => $candidateUpdated !== '' ? $candidateUpdated : null,
                    'last_error' => is_string($entry['last_error'] ?? null) ? $entry['last_error'] : null,
                    'to'         => (string)($entry['to'] ?? ''),
                    'subject'    => (string)($entry['subject'] ?? ''),
                ];
            }
        }

        return $result;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getSnapshot(): array
    {
        return $this->withLockedState(static fn (array &$state): array => $state);
    }

    /**
     * @template T
     * @param callable(array<string, array<string, mixed>>&): T $callback
     * @return T
     */
    private function withLockedState(callable $callback): mixed
    {
        $dir = dirname($this->storagePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $lockFile = $this->storagePath . '.lock';
        $fp = @fopen($lockFile, 'c+');
        if ($fp !== false) {
            @flock($fp, LOCK_EX);
        }

        try {
            $state = [];
            if (is_file($this->storagePath)) {
                $raw = @file_get_contents($this->storagePath);
                if (is_string($raw) && trim($raw) !== '') {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        $state = $decoded;
                    }
                }
            }

            $result = $callback($state);

            // Mantém no máximo 500 registros recentes (evita crescimento infinito em disco)
            if (count($state) > 500) {
                $state = array_slice($state, -500, null, true);
            }

            $encoded = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (is_string($encoded)) {
                $tmp = $this->storagePath . '.tmp.' . bin2hex(random_bytes(4));
                if (@file_put_contents($tmp, $encoded, LOCK_EX) !== false) {
                    if (!@rename($tmp, $this->storagePath)) {
                        @unlink($tmp);
                        @file_put_contents($this->storagePath, $encoded, LOCK_EX);
                    }
                }
            }

            return $result;
        } finally {
            if ($fp !== false) {
                @flock($fp, LOCK_UN);
                fclose($fp);
            }
        }
    }
}
