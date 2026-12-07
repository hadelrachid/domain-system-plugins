<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Contracts;

/**
 * Contrato de persistência do histórico comportamental do Carrinho (DIP / SOLID).
 *
 * Registra cada ação do cliente (adição, alteração de quantidade, remoção, cancelamento,
 * limpeza, mesclagem e conversão) para transparência no painel e consumo futuro por
 * plugins de E-mail Marketing / Recuperação de Carrinho / CRM.
 */
interface CartEventRepositoryInterface
{
    public function ensureTable(): void;

    /**
     * Registra um evento comportamental imutável do carrinho e retorna o ID criado.
     *
     * @param array<string, mixed> $event
     */
    public function recordEvent(array $event): int;

    /**
     * Retorna o histórico de atividades de um carrinho específico (mais recentes primeiro).
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByCartId(string $cartId, int $limit = 50): array;

    /**
     * Retorna o histórico comportamental consolidado de um cliente (base para E-mail Marketing).
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByUserId(int $userId, int $limit = 100): array;

    /**
     * Retorna o histórico comportamental recente de uma sessão anônima.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findRecentBySession(string $sessionKey, int $limit = 50): array;
}
