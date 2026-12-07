<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\dropship_sandbox\Services;

/**
 * Persistência leve do estado do Disjuntor de Teste (ON/OFF) e etapas simuladas de rastreio.
 */
final class SandboxGateStorage
{
    private string $storagePath;

    public function __construct(string $baseRoot)
    {
        $this->storagePath = rtrim($baseRoot, '/\\') . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'dropship_sandbox.json';
    }

    /**
     * @return array{breaker_on: bool, updated_at: string, tracking_steps: array<string, int>}
     */
    public function read(): array
    {
        if (!is_file($this->storagePath)) {
            return [
                'breaker_on'     => false,
                'updated_at'     => '',
                'tracking_steps' => [],
            ];
        }
        $decoded = json_decode((string)@file_get_contents($this->storagePath), true);
        if (!is_array($decoded)) {
            return [
                'breaker_on'     => false,
                'updated_at'     => '',
                'tracking_steps' => [],
            ];
        }
        return [
            'breaker_on'     => !empty($decoded['breaker_on']),
            'updated_at'     => (string)($decoded['updated_at'] ?? ''),
            'tracking_steps' => is_array($decoded['tracking_steps'] ?? null) ? $decoded['tracking_steps'] : [],
        ];
    }

    public function isBreakerOn(): bool
    {
        return $this->read()['breaker_on'];
    }

    public function setBreakerOn(bool $on): array
    {
        $state = $this->read();
        $state['breaker_on'] = $on;
        $state['updated_at'] = date('Y-m-d H:i:s');
        $this->write($state);
        return $state;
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
        $state = $this->read();
        $current = isset($state['tracking_steps'][$code]) ? (int)$state['tracking_steps'][$code] : 0;
        $next = min(4, $current + 1);
        $state['tracking_steps'][$code] = $next;
        $state['updated_at'] = date('Y-m-d H:i:s');
        $this->write($state);
        return $next;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function write(array $state): void
    {
        $dir = dirname($this->storagePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents(
            $this->storagePath,
            json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
    }
}
