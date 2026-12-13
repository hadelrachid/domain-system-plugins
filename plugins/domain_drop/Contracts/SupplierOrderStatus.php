<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Contracts;

/**
 * Estados independentes do ciclo de vida do pedido no fornecedor (AliExpress / CJ / etc.).
 * Separa explicitamente: pagamento na loja != criação no fornecedor != pagamento ao fornecedor.
 */
enum SupplierOrderStatus: string
{
    case PENDING           = 'supplier_order_pending';
    case CREATED           = 'supplier_order_created';
    case PAYMENT_PENDING   = 'supplier_payment_pending';
    case PAYMENT_CONFIRMED = 'supplier_payment_confirmed';
    case REJECTED          = 'supplier_order_rejected';
    case DISPATCH_UNKNOWN  = 'supplier_dispatch_unknown';
    case SHIPPED           = 'supplier_shipped';
    case DELIVERED         = 'supplier_delivered';
}
