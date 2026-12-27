<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mail\Contracts;

/**
 * Contrato de persistência segura da configuração SMTP global do DomainMail (ISP / DIP).
 */
interface MailConfigStoreInterface
{
    /**
     * Carrega a configuração atual para exibição na UI (sem expor a senha em texto puro).
     *
     * @return array{
     *   enabled: bool,
     *   provider: string,
     *   smtp_host: string,
     *   smtp_port: int,
     *   smtp_encryption: string,
     *   smtp_user: string,
     *   has_password: bool,
     *   mail_from_name: string,
     *   mail_from_address: string,
     *   updated_at: ?string
     * }
     */
    public function loadForView(): array;

    /**
     * Salva a configuração SMTP, criptografando a senha com AES-256-GCM (preserva senha anterior se em branco).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function save(array $input): array;

    /**
     * Verifica se há configuração SMTP mínima ativa.
     */
    public function isConfigured(): bool;
}
