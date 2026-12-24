<?php

declare(strict_types=1);

namespace Facturisimo\Laravel\Events;

use Facturisimo\Model\Invoice;
use Facturisimo\Model\WebhookEvent;

/**
 * The payment status of an invoice changed.
 */
final readonly class InvoicePaymentStatusChanged
{
    /**
     * @param  Invoice  $invoice  As it was at the moment of the event.
     * @param  string  $status  A Facturisimo\PaymentStatus value.
     */
    public function __construct(
        public Invoice $invoice,
        public string $previousStatus,
        public string $status,
        public WebhookEvent $webhook,
    ) {}
}
