<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\dropship_sandbox\Services;

use RuntimeException;

/**
 * Persistência atômica e segura do estado do Disjuntor de Teste (ON/OFF),
 * modo de pagamento (`sandbox_full` vs `live_payment_test`) e etapas simuladas de rastreio.
 */
final class SandboxGateStorage
{
    public const MODE_SANDBOX_FULL      = 'sandbox_full';
    public const MODE_LIVE_PAYMENT_TEST = 'live_payment_test';

    private string $storagePath;
    private string $lockPath;

    public function __construct(string $baseRoot)
    {
        $storageDir = rtrim($baseRoot, '/\\') . DIRECTORY_SEPARATOR . 'storage';
        $this->storagePath = $storageDir . DIRECTORY_SEPARATOR . 'dropship_sandbox.json';
        $this->lockPath = $storageDir . DIRECTORY_SEPARATOR . 'dropship_sandbox.lock';
    }

    /**
     * @return array{breaker_on: bool, sandbox_mode: string, updated_at: string, tracking_steps: array<string, int>}
     */
    public function read(): array
    {
        $defaults = [
            'breaker_on'     => false,
            'sandbox_mode'   => self::MODE_SANDBOX_FULL,
            'updated_at'     => '',
            'tracking_steps' => [],
        ];

        if (!is_file($this->storagePath)) {
            return $defaults;
        }
        $raw = @file_get_contents($this->storagePath);
        if (!is_string($raw) || $raw === '') {
            return $defaults;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        $mode = (string)($decoded['sandbox_mode'] ?? self::MODE_SANDBOX_FULL);
        if (!in_array($mode, [self::MODE_SANDBOX_FULL, self::MODE_LIVE_PAYMENT_TEST], true)) {
            $mode = self::MODE_SANDBOX_FULL;
        }

        return [
            'breaker_on'     => !empty($decoded['breaker_on']),
            'sandbox_mode'   => $mode,
            'updated_at'     => (string)($decoded['updated_at'] ?? ''),
            'tracking_steps' => is_array($decoded['tracking_steps'] ?? null) ? $decoded['tracking_steps'] : [],
        ];
    }

    public function isBreakerOn(): bool
    {
        return $this->read()['breaker_on'];
    }

    public function getSandboxMode(): string
    {
        return $this->read()['sandbox_mode'];
    }

    /**
     * @return array{breaker_on: bool, sandbox_mode: string, updated_at: string, tracking_steps: array<string, int>}
     */
    public function setBreakerOn(bool $on, ?string $mode = null): array
    {
        return $this->mutateAtomic(static function (array $state) use ($on, $mode): array {
            $state['breaker_on'] = $on;
            if ($mode !== null && in_array($mode, [self::MODE_SANDBOX_FULL, self::MODE_LIVE_PAYMENT_TEST], true)) {
                $state['sandbox_mode'] = $mode;
            }
            $state['updated_at'] = date('Y-m-d H:i:s');
            return $state;
        });
    }

    /**
     * @return array{breaker_on: bool, sandbox_mode: string, updated_at: string, tracking_steps: array<string, int>}
     */
    public function setSandboxMode(string $mode): array
    {
        if (!in_array($mode, [self::MODE_SANDBOX_FULL, self::MODE_LIVE_PAYMENT_TEST], true)) {
            throw new RuntimeException("Modo sandbox inválido: '{$mode}'.");
        }

        return $this->mutateAtomic(static function (array $state) use ($mode): array {
            $state['sandbox_mode'] = $mode;
            $state['updated_at'] = date('Y-m-d H:i:s');
            return $state;
        });
    }

    public function getTrackingStep(string $trackingCode): int
    {
        $code = strtoupper(trim($trackingCode));
        $steps = $this->read()['tracking_steps'];
        return isset($steps[$code]) ? max(0, min(4, (int)$steps[$code])) : 0;
    }

    public function advanceTrackingStep(string $trackingCode): int
    {
        $code = strtoupper(trim($trackingCode));
        $nextStep = 0;

        $this->mutateAtomic(static function (array $state) use ($code, &$nextStep): array {
            $current = isset($state['tracking_steps'][$code]) ? (int)$state['tracking_steps'][$code] : 0;
            $nextStep = min(4, $current + 1);
            $state['tracking_steps'][$code] = $nextStep;
            $state['updated_at'] = date('Y-m-d H:i:s');
            return $state;
        });

        return $nextStep;
    }

    /**
     * Executa leitura-modificação-escrita sob lock exclusivo (`flock`) + gravação atômica (arquivo temporário + rename).
     * Lança RuntimeException em qualquer falha de disco/permissão (nunca finge sucesso).
     *
     * @param callable(array{breaker_on: bool, sandbox_mode: string, updated_at: string, tracking_steps: array<string, int>}): array{breaker_on: bool, sandbox_mode: string, updated_at: string, tracking_steps: array<string, int>} $mutator
     * @return array{breaker_on: bool, sandbox_mode: string, updated_at: string, tracking_steps: array<string, int>}
     */
    private function mutateAtomic(callable $mutator): array
    {
        $dir = dirname($this->storagePath);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Não foi possível criar o diretório de storage do Sandbox: {$dir}");
        }

        $lockHandle = @fopen($this->lockPath, 'c+');
        if ($lockHandle === false) {
            throw new RuntimeException("Não foi possível abrir o arquivo de lock do Sandbox: {$this->lockPath}");
        }

        try {
            if (!flock($lockHandle, LOCK_EX)) {
                throw new RuntimeException('Não foi possível obter lock exclusivo para persistir o estado do Sandbox.');
            }

            $current = $this->read();
            $updated = $mutator($current);

            $encoded = json_encode($updated, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($encoded)) {
                throw new RuntimeException('Falha ao serializar estado do Sandbox para JSON.');
            }

            $tmpFile = $this->storagePath . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmpFile, $encoded, LOCK_EX) === false) {
                throw new RuntimeException("Falha ao gravar arquivo temporário do Sandbox: {$tmpFile}");
            }

            if (!@rename($tmpFile, $this->storagePath)) {
                // Fallback seguro no Windows quando o arquivo de destino está aberto momentaneamente
                $copied = @copy($tmpFile, $this->storagePath);
                @unlink($tmpFile);
                if (!$copied) {
                    throw new RuntimeException("Falha ao consolidar estado atômico do Sandbox em: {$this->storagePath}");
                }
            }

            return $updated;
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }
}
