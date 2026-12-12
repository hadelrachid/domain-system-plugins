<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Adapters;

use DomainSystem\Plugins\commerce\Contracts\ExternalOrderContextInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCustomerRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipOrderRepositoryInterface;
use Throwable;

/**
 * Adaptador oficial que expõe os repositórios do DomainDrop para o DomainCommerce
 * através do contrato público `ExternalOrderContextInterface` (Adapter / DIP).
 */
final class DropshipExternalOrderContextAdapter implements ExternalOrderContextInterface
{
    public function __construct(
        private readonly ?DropshipOrderRepositoryInterface $orderRepo = null,
        private readonly ?DropshipCustomerRepositoryInterface $customerRepo = null
    ) {
    }

    public function findOrder(string $orderRef): ?array
    {
        if ($this->orderRepo === null || trim($orderRef) === '') {
            return null;
        }
        try {
            return $this->orderRepo->findByOrderRef($orderRef);
        } catch (Throwable) {
            return null;
        }
    }

    public function findCustomer(int $customerId, string $email = ''): ?array
    {
        if ($this->customerRepo === null) {
            return null;
        }
        try {
            if ($customerId > 0) {
                return $this->customerRepo->findById($customerId);
            }
            if ($email !== '') {
                return $this->customerRepo->findByEmail($email);
            }
        } catch (Throwable) {
            return null;
        }
        return null;
    }

    public function saveCustomerAddress(int $customerId, string $email, array $addressData): bool
    {
        if ($this->customerRepo === null) {
            return false;
        }
        try {
            if ($customerId > 0) {
                return $this->customerRepo->updateAddress($customerId, $addressData);
            }
            if ($email !== '') {
                return $this->customerRepo->saveAddressByEmail($email, $addressData);
            }
        } catch (Throwable) {
            return false;
        }
        return false;
    }
}
