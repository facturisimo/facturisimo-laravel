<?php

declare(strict_types=1);

namespace Facturisimo\Laravel;

use Facturisimo\Exception\InvalidWebhookException;
use Facturisimo\Laravel\Events\InvoiceEfacturaStatusChanged;
use Facturisimo\Laravel\Events\InvoicePaymentStatusChanged;
use Facturisimo\Laravel\Events\InvoiceStornoed;
use Facturisimo\Laravel\Events\InvoiceUpdated;
use Facturisimo\Laravel\Events\SupplierInvoiceReceived;
use Facturisimo\Model\WebhookEvent;
use Facturisimo\WebhookEventType;

/**
 * The Laravel event of each webhook type.
 *
 * @internal
 */
final class WebhookEvents
{
    /**
     * Null for the test event and for the types newer than this version: only WebhookReceived is dispatched.
     */
    public static function make(WebhookEvent $webhook): ?object
    {
        return match ($webhook->type) {
            WebhookEventType::EFACTURA_STATUS_CHANGED => new InvoiceEfacturaStatusChanged(
                self::required($webhook->invoice), self::required($webhook->previousStatus), self::required($webhook->status), $webhook->errors, $webhook,
            ),
            WebhookEventType::PAYMENT_STATUS_CHANGED => new InvoicePaymentStatusChanged(
                self::required($webhook->invoice), self::required($webhook->previousStatus), self::required($webhook->status), $webhook,
            ),
            WebhookEventType::STORNOED => new InvoiceStornoed(
                self::required($webhook->invoice), self::required($webhook->stornoInvoice), self::required($webhook->partial), $webhook,
            ),
            WebhookEventType::UPDATED => new InvoiceUpdated(self::required($webhook->invoice), $webhook->changedFields, $webhook),
            WebhookEventType::SUPPLIER_INVOICE_RECEIVED => new SupplierInvoiceReceived(self::required($webhook->supplierInvoice), $webhook),
            default => null,
        };
    }

    /**
     * @template T
     *
     * @param  T|null  $value
     * @return T
     */
    private static function required(mixed $value): mixed
    {
        return $value ?? throw new InvalidWebhookException('The webhook event lacks a field of its type.');
    }
}
