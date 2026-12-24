<?php

declare(strict_types=1);

namespace Facturisimo\Laravel\Tests;

use Facturisimo\EfacturaStatus;
use Facturisimo\Laravel\Events\InvoiceEfacturaStatusChanged;
use Facturisimo\Laravel\Events\InvoicePaymentStatusChanged;
use Facturisimo\Laravel\Events\InvoiceStornoed;
use Facturisimo\Laravel\Events\InvoiceUpdated;
use Facturisimo\Laravel\Events\SupplierInvoiceReceived;
use Facturisimo\Laravel\Events\WebhookReceived;
use Facturisimo\WebhookEventType;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class WebhookTest extends TestCase
{
    /**
     * @param  class-string|null  $class
     */
    #[DataProvider('types')]
    public function test_every_webhook_type_has_its_event(string $type, ?string $class): void
    {
        Event::fake();

        $this->deliver($type)->assertNoContent();

        Event::assertDispatched(WebhookReceived::class, static fn (WebhookReceived $event): bool => $event->webhook->type === $type);
        $class === null ? Event::assertDispatchedTimes(WebhookReceived::class, 1) : Event::assertDispatchedTimes($class, 1);
    }

    /**
     * @return iterable<string, array{string, class-string|null}>
     */
    public static function types(): iterable
    {
        yield 'eFactura status' => [WebhookEventType::EFACTURA_STATUS_CHANGED, InvoiceEfacturaStatusChanged::class];
        yield 'payment status' => [WebhookEventType::PAYMENT_STATUS_CHANGED, InvoicePaymentStatusChanged::class];
        yield 'storno' => [WebhookEventType::STORNOED, InvoiceStornoed::class];
        yield 'updated' => [WebhookEventType::UPDATED, InvoiceUpdated::class];
        yield 'supplier invoice' => [WebhookEventType::SUPPLIER_INVOICE_RECEIVED, SupplierInvoiceReceived::class];
        yield 'test' => [WebhookEventType::TEST, null];
        yield 'newer than this package' => ['something.new', null];
    }

    /**
     * Fails when the API gets a webhook type without a Laravel event here.
     */
    public function test_the_types_of_the_client_are_all_covered(): void
    {
        $covered = array_column(iterator_to_array(self::types()), 0);

        self::assertSame([], array_values(array_diff(array_filter((new ReflectionClass(WebhookEventType::class))->getConstants(), is_string(...)), $covered)));
    }

    public function test_the_event_carries_the_invoice_and_can_be_queued(): void
    {
        $received = null;
        Event::listen(static function (InvoiceEfacturaStatusChanged $event) use (&$received): void {
            $received = $event;
        });

        $this->deliver(WebhookEventType::EFACTURA_STATUS_CHANGED);

        self::assertInstanceOf(InvoiceEfacturaStatusChanged::class, $received);
        self::assertSame(EfacturaStatus::REJECTED, $received->status);
        self::assertSame(['E: [BR-RO-110]'], $received->errors);
        self::assertEquals($received, unserialize(serialize($received)));
    }

    public function test_an_event_delivered_twice_is_processed_once(): void
    {
        Event::fake();

        $this->deliver(WebhookEventType::TEST)->assertNoContent();
        $this->deliver(WebhookEventType::TEST)->assertNoContent();

        Event::assertDispatchedTimes(WebhookReceived::class, 1);
    }

    public function test_an_event_still_in_progress_is_asked_again_later(): void
    {
        Event::fake();
        Cache::put('facturisimo:webhook:'.hash('sha256', 'event-1'), 'processing', 60);

        $this->deliver(WebhookEventType::TEST)->assertConflict();

        Event::assertNotDispatched(WebhookReceived::class);
    }

    public function test_a_failed_listener_runs_again_at_the_next_attempt(): void
    {
        $calls = 0;
        Event::listen(static function (WebhookReceived $event) use (&$calls): void {
            if (++$calls === 1) {
                throw new RuntimeException('Failed.');
            }
        });

        $this->deliver(WebhookEventType::TEST)->assertServerError();
        $this->deliver(WebhookEventType::TEST)->assertNoContent();

        self::assertSame(2, $calls);
    }

    public function test_a_wrong_signature_is_refused(): void
    {
        Event::fake();

        $this->deliver(WebhookEventType::TEST, 'whsec_other')->assertBadRequest();
        $this->postJson('/facturisimo/webhook', [])->assertBadRequest();

        Event::assertNotDispatched(WebhookReceived::class);
    }

    /**
     * @return TestResponse<Response>
     */
    private function deliver(string $type, string $secret = self::SECRET): TestResponse
    {
        $invoice = self::example('invoice')['data'];

        $data = match ($type) {
            WebhookEventType::EFACTURA_STATUS_CHANGED => ['invoice' => $invoice, 'previous_status' => 'uploaded', 'status' => 'rejected', 'errors' => ['E: [BR-RO-110]']],
            WebhookEventType::PAYMENT_STATUS_CHANGED => ['invoice' => $invoice, 'previous_status' => 'unpaid', 'status' => 'paid'],
            WebhookEventType::STORNOED => ['invoice' => $invoice, 'partial' => false, 'storno_invoice' => self::example('invoice-storno')['data']],
            WebhookEventType::UPDATED => ['invoice' => $invoice, 'changed_fields' => ['notes']],
            WebhookEventType::SUPPLIER_INVOICE_RECEIVED => ['supplier_invoice' => self::example('supplier-invoice')['data']],
            default => ['api_client' => ['id' => 'x', 'name' => 'Magazin']],
        };

        $payload = json_encode(['id' => 'event-1', 'type' => $type, 'created_at' => '2026-12-03T10:00:00+02:00', 'data' => $data], JSON_THROW_ON_ERROR);
        $timestamp = time();

        return $this->call('POST', '/facturisimo/webhook', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_FACTURISIMO_SIGNATURE' => 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret),
        ], content: $payload);
    }
}
