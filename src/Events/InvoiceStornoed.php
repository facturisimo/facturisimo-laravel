<?php

declare(strict_types=1);

namespace Facturisimo\Laravel\Events;

use Facturisimo\Model\Invoice;
use Facturisimo\Model\WebhookEvent;

/**
 * An invoice was reversed.
 */
final readonly class InvoiceStornoed
{
    /**
     * @param  Invoice  $invoice  The reversed invoice.
     * @param  Invoice  $stornoInvoice  The new storno invoice.
     */
    public function __construct(
        public Invoice $invoice,
        public Invoice $stornoInvoice,
        public bool $partial,
        public WebhookEvent $webhook,
    ) {}
}
