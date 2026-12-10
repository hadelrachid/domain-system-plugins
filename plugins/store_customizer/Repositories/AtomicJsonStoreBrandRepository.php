<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\store_customizer\Repositories;

use DomainSystem\Plugins\store_customizer\Contracts\StoreBrandRepositoryInterface;
use DomainSystem\Plugins\store_customizer\DTO\StoreBrandConfigDto;
use RuntimeException;

/**
 * Persistência atômica em JSON da configuração de identidade visual (SRP).
 */
final class AtomicJsonStoreBrandRepository implements StoreBrandRepositoryInterface
{
    public function __construct(
        private readonly string $configPath
    ) {
    }

    public function load(): StoreBrandConfigDto
    {
        if (!is_file($this->configPath)) {
            return StoreBrandConfigDto::defaults();
        }

        $raw = @file_get_contents($this->configPath);
        if (!is_string($raw) || trim($raw) === '') {
            return StoreBrandConfigDto::defaults();
        }

        $decoded = @json_decode($raw, true);
        if (!is_array($decoded)) {
            return StoreBrandConfigDto::defaults();
        }

        return StoreBrandConfigDto::fromArray($decoded);
    }

    public function save(StoreBrandConfigDto $config): void
    {
        $dir = dirname($this->configPath);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Não foi possível criar o diretório de configuração: {$dir}");
        }

        $json = json_encode($config->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new RuntimeException('Falha ao serializar configuração da loja em JSON.');
        }

        $tmpFile = $this->configPath . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmpFile, $json, LOCK_EX) === false) {
            throw new RuntimeException("Falha ao gravar arquivo temporário de configuração em {$tmpFile}.");
        }

        if (!@rename($tmpFile, $this->configPath)) {
            // Fallback seguro no Windows quando o arquivo destino está aberto momentaneamente
            if (@copy($tmpFile, $this->configPath)) {
                @unlink($tmpFile);
                return;
            }
            @unlink($tmpFile);
            throw new RuntimeException("Falha ao mover configuração atômica para {$this->configPath}.");
        }
    }
}
