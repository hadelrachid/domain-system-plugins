<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mail\Contracts;

/**
 * Contrato de leitura e limpeza do histórico global de envios SMTP (ISP / DIP).
 */
interface MailLogRepositoryInterface
{
    /**
     * Retorna os registros recentes de envio (mais novos primeiro).
     *
     * @return array<int, array{sent_at: string, to: string, subject: string, status: string, error: ?string}>
     */
    public function recent(int $limit = 50): array;

    /**
     * Limpa o histórico de envios.
     */
    public function clear(): void;
}
