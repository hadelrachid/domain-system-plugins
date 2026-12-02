<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Contracts;

/**
 * Contrato de resolução e validação de segurança para redirecionamentos 301/302 (SRP).
 */
interface RedirectResolverInterface
{
    /**
     * Resolve se um caminho de requisição possui redirecionamento cadastrado.
     *
     * @return array{id: int, source_path: string, target_url: string, status_code: int}|null
     */
    public function resolve(string $requestPath): ?array;

    /**
     * Valida que a regra não cria loop direto (A -> A) ou circular (A -> B -> A).
     */
    public function validateNoLoop(string $sourcePath, string $targetUrl): bool;

    /**
     * Valida que o destino é seguro (caminho relativo `/...` ou URL `http://` / `https://`,
     * bloqueando `javascript:`, `data:`, `vbscript:` e protocol-relative `//evil.com`).
     */
    public function isSafeTarget(string $targetUrl): bool;

    /**
     * Normaliza um caminho de origem (prefixo `/`, sem barra final exceto `/`, sem query string).
     */
    public function normalizePath(string $path): string;
}
