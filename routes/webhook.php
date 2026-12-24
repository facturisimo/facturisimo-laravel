<?php

declare(strict_types=1);

use Facturisimo\Laravel\Http\WebhookController;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;

/** @var list<string> $middleware */
$middleware = Config::array('facturisimo.webhook.middleware');

Route::post(Config::string('facturisimo.webhook.path'), WebhookController::class)
    ->middleware($middleware)
    ->name('facturisimo.webhook');
