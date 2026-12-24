<?php

declare(strict_types=1);

namespace Facturisimo\Laravel\Tests;

use Facturisimo\Laravel\FacturisimoServiceProvider;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends \Orchestra\Testbench\TestCase
{
    protected const string INVOICE_ID = '0193f2a0-5c1e-7b3d-8a42-000000000001';

    protected const string SECRET = 'whsec_test';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [FacturisimoServiceProvider::class];
    }

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $app->make(Repository::class)->set([
            'facturisimo.token' => 'fct_test',
            'facturisimo.webhook.secret' => self::SECRET,
        ]);
    }

    /**
     * An example answer of the API documentation.
     *
     * @return array<string, mixed>
     */
    protected static function example(string $name): array
    {
        /** @var array<string, mixed> */
        return json_decode((string) file_get_contents(__DIR__.'/Fixtures/contract/responses/'.$name.'.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
