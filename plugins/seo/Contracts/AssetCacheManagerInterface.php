<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Contracts;

/**
 * Contrato para gerenciamento seguro do cache de assets minificados (CSS/JS).
 */
interface AssetCacheManagerInterface
{
    /**
     * Retorna métricas atuais do diretório de cache de assets.
     *
     * @return array{
     *   directory: string,
     *   exists: bool,
     *   file_count: int,
     *   total_bytes: int,
     *   formatted_size: string
     * }
     */
    public function getStats(): array;

    /**
     * Remove com segurança os arquivos de cache de assets (CSS/JS/map/gz/br)
     * dentro do diretório autorizado, sem risco de Path Traversal.
     *
     * @return int Quantidade de arquivos removidos.
     */
    public function clearAll(): int;
}
