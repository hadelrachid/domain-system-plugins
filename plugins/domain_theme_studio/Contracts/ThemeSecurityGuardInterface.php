<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_theme_studio\Contracts;

/**
 * Contrato (SRP/DIP) para validação estática de segurança de arquivos de tema gerados por IA.
 */
interface ThemeSecurityGuardInterface
{
    /**
     * Valida se o slug do tema é seguro e não colide com nomes reservados.
     */
    public function assertValidSlug(string $slug): void;

    /**
     * Valida o caminho relativo, extensão permitida, tamanho e conteúdo do arquivo antes da escrita.
     * Lança \InvalidArgumentException em caso de violação de segurança.
     */
    public function validateFile(string $relativePath, string $content): void;

    /**
     * Sanitiza HTML controlado para seções customizadas (sem PHP, <script>, event handlers ou javascript:).
     */
    public function sanitizeCustomHtml(string $html): string;
}
