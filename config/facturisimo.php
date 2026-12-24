<?php

declare(strict_types=1);

use Facturisimo\Facturisimo;

return [

    /*
     * The API token (`fct_…`), created in Facturisimo: Integrări → Clienți API.
     */
    'token' => env('FACTURISIMO_TOKEN'),

    'base_url' => env('FACTURISIMO_BASE_URL', Facturisimo::BASE_URL),

    /*
     * Seconds.
     */
    'timeout' => 30,
    'connect_timeout' => 10,

    /*
     * Automatic retries of the requests that are safe to repeat, and the longest pause before one (seconds). A web request
     * waits during these pauses; in a queued job the attempts of the job come on top.
     */
    'max_retries' => 2,
    'max_retry_delay' => 10,

    'webhook' => [

        /*
         * The secret of the webhook (`whsec_…`). The route exists only when it is set.
         */
        'secret' => env('FACTURISIMO_WEBHOOK_SECRET'),

        /*
         * The URL to enter in Facturisimo is https://your-domain/{path}.
         */
        'path' => 'facturisimo/webhook',

        /*
         * Middleware of the route. Not "web": Facturisimo sends no session and no CSRF token.
         */
        'middleware' => [],

    ],

];
