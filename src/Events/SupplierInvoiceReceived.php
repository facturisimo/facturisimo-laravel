<?php

declare(strict_types=1);

namespace Facturisimo\Laravel\Events;

use Facturisimo\Model\SupplierInvoice;
use Facturisimo\Model\WebhookEvent;

/**
 * The company received a new invoice from a supplier.
 */
final readonly class SupplierInvoiceReceived
{
    public function __construct(
        public SupplierInvoice $supplierInvoice,
        public WebhookEvent $webhook,
    ) {}
}
