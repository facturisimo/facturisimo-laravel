<?php

declare(strict_types=1);

namespace Facturisimo\Laravel\Events;

use Facturisimo\Model\Invoice;
use Facturisimo\Model\WebhookEvent;

/**
 * The eFactura status of an invoice changed: sent, validated, rejected, failed.
 */
final readonly class InvoiceEfacturaStatusChanged
{
    /**
     * @param  Invoice  $invoice  As it was at the moment of the event.
     * @param  string  $status  A Facturisimo\EfacturaStatus value.
     * @param  list<string>  $errors  Why the invoice was rejected or could not be sent.
     */
    public function __construct(
        public Invoice $invoice,
        public string $previousStatus,
        public string $status,
        public array $errors,
        public WebhookEvent $webhook,
    ) {}
}
