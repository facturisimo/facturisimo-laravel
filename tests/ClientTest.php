<?php

declare(strict_types=1);

namespace Facturisimo\Laravel\Tests;

use Facturisimo\DownloadRequester;
use Facturisimo\Exception\ApiException;
use Facturisimo\Exception\InvalidArgumentException;
use Facturisimo\Exception\TransportException;
use Facturisimo\Exception\ValidationException;
use Facturisimo\Facturisimo;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\Attributes\WithConfig;

final class ClientTest extends TestCase
{
    public function test_the_client_sends_its_requests_through_laravel(): void
    {
        Http::fake(['www.facturisimo.ro/api/v1/invoices/*/storno' => Http::response(self::example('invoice-storno'), 201)]);

        $storno = $this->client()->invoices->storno(self::INVOICE_ID, 'storno-1', ['notes' => 'Anulată']);

        self::assertSame('storno', $storno->type);
        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://www.facturisimo.ro/api/v1/invoices/'.self::INVOICE_ID.'/storno'
            && $request->header('Authorization') === ['Bearer fct_test']
            && $request->header('Idempotency-Key') === ['storno-1']
            && $request->header('Content-Type') === ['application/json']
            && $request->body() === '{"notes":"Anulată"}');
    }

    public function test_it_reads_lists_and_files(): void
    {
        Http::fake([
            '*/pdf*' => Http::response('%PDF-1.7', 200, ['Content-Disposition' => 'attachment; filename="Factura ACO-0001.pdf"']),
            '*/invoices?*' => Http::response(['data' => self::example('invoices-basic')['data'], 'meta' => ['path' => null, 'per_page' => 500, 'next_cursor' => null, 'prev_cursor' => null]]),
        ]);

        self::assertCount(1, iterator_to_array($this->client()->invoices->all(['external_user_id' => '4821'])));

        $pdf = $this->client()->invoices->pdf(self::INVOICE_ID, DownloadRequester::ISSUER);
        self::assertSame(['%PDF-1.7', 'Factura ACO-0001.pdf'], [$pdf->contents, $pdf->filename]);
    }

    public function test_the_api_errors_are_the_exceptions_of_the_client(): void
    {
        Http::fake(['*' => Http::response(['message' => 'M', 'code' => 'validation_failed', 'errors' => ['to' => ['Lipsă']]], 422)]);

        $this->expectException(ValidationException::class);

        $this->client()->invoices->email(self::INVOICE_ID, ['to' => []], 'email-1');
    }

    #[WithConfig('facturisimo.max_retries', 1)]
    public function test_a_connection_error_is_retried_then_reported(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        try {
            $this->client()->invoices->get(self::INVOICE_ID);
            self::fail('No exception.');
        } catch (TransportException) {
            Http::assertSentCount(2);
        }
    }

    #[WithConfig('facturisimo.max_retries', 0)]
    public function test_the_token_is_not_in_the_exception_of_a_connection_error(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        try {
            $this->client()->invoices->get(self::INVOICE_ID);
            self::fail('No exception.');
        } catch (TransportException $exception) {
            // The previous exception would hold the request, with the token.
            self::assertNull($exception->getPrevious());
            self::assertStringNotContainsString('fct_test', (string) $exception);
        }
    }

    public function test_the_token_does_not_follow_a_redirect(): void
    {
        Http::fake(['www.facturisimo.ro/*' => Http::response('', 302, ['Location' => 'https://example.com'])]);

        try {
            $this->client()->invoices->get(self::INVOICE_ID);
            self::fail('No exception.');
        } catch (ApiException $exception) {
            self::assertSame(302, $exception->statusCode);
        }
    }

    public function test_the_configuration_is_used_and_the_client_is_shared(): void
    {
        Config::set('facturisimo.base_url', 'https://facturisimo.test/api/v1');
        Http::fake(['facturisimo.test/*' => Http::response(self::example('invoice'))]);

        $this->client()->invoices->get(self::INVOICE_ID);

        Http::assertSentCount(1);
        self::assertSame($this->client(), $this->client());
    }

    public function test_a_missing_token_is_explained(): void
    {
        Config::set('facturisimo.token', null);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('FACTURISIMO_TOKEN');

        $this->client();
    }

    private function client(): Facturisimo
    {
        return $this->app?->make(Facturisimo::class) ?? self::fail('No application.');
    }
}
