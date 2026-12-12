<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\commerce\Contracts;

/**
 * Contrato público de contexto externo de pedidos, clientes e endereços (DIP / ISP).
 *
 * Permite que plugins de fulfillment (ex.: DomainDrop) forneçam consulta de pedidos
 * e gestão de endereços de clientes sem que o DomainCommerce dependa de classes
 * ou repositórios internos de outros plugins.
 */
interface ExternalOrderContextInterface
{
    /**
     * Localiza um pedido externo pela referência comercial (`order_ref`).
     *
     * @return array<string, mixed>|null
     */
    public function findOrder(string $orderRef): ?array;

    /**
     * Localiza o cadastro do cliente externo por ID ou e-mail.
     *
     * @return array<string, mixed>|null
     */
    public function findCustomer(int $customerId, string $email = ''): ?array;

    /**
     * Salva ou atualiza o endereço de entrega do cliente externo.
     *
     * @param array<string, mixed> $addressData
     */
    public function saveCustomerAddress(int $customerId, string $email, array $addressData): bool;
}
