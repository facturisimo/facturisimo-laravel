<?php

declare(strict_types=1);

namespace Facturisimo\Laravel\Tests;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Route;

final class WebhookWithoutSecretTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app->make(Repository::class)->set('facturisimo.webhook.secret', null);
    }

    public function test_there_is_no_route_without_a_secret(): void
    {
        self::assertFalse(Route::has('facturisimo.webhook'));
        $this->postJson('/facturisimo/webhook', [])->assertNotFound();
    }
}
