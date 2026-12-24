<?php

declare(strict_types=1);

namespace Facturisimo\Laravel\Events;

use Facturisimo\Model\Invoice;
use Facturisimo\Model\WebhookEvent;

/**
 * An invoice was edited in Facturisimo (not by this API client).
 */
final readonly class InvoiceUpdated
{
    /**
     * @param  list<string>  $changedFields
     */
    public function __construct(
        public Invoice $invoice,
        public array $changedFields,
        public WebhookEvent $webhook,
    ) {}
}
