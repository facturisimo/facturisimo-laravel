<?php

declare(strict_types=1);

namespace Facturisimo\Laravel;

use Facturisimo\Exception\InvalidArgumentException;
use Facturisimo\Facturisimo;
use Facturisimo\Laravel\Http\LaravelHttpClient;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;

class FacturisimoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/facturisimo.php', 'facturisimo');

        $this->app->singleton(LaravelHttpClient::class, static fn (Application $app): LaravelHttpClient => new LaravelHttpClient(
            $app->make(Factory::class),
            Config::integer('facturisimo.timeout'),
            Config::integer('facturisimo.connect_timeout'),
        ));

        $this->app->singleton(Facturisimo::class, static function (Application $app): Facturisimo {
            $token = Config::get('facturisimo.token');

            if (! is_string($token) || $token === '') {
                throw new InvalidArgumentException('The Facturisimo API token is missing: set FACTURISIMO_TOKEN in .env.');
            }

            return new Facturisimo(
                token: $token,
                baseUrl: Config::string('facturisimo.base_url'),
                maxRetries: Config::integer('facturisimo.max_retries'),
                maxRetryDelay: Config::integer('facturisimo.max_retry_delay'),
                httpClient: $app->make(LaravelHttpClient::class),
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/facturisimo.php' => $this->app->configPath('facturisimo.php')], 'facturisimo-config');
        }

        if (filled(Config::get('facturisimo.webhook.secret'))) {
            $this->loadRoutesFrom(__DIR__.'/../routes/webhook.php');
        }
    }
}
