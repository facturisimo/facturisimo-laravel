<?php

declare(strict_types=1);

namespace Facturisimo\Laravel\Http;

use Facturisimo\Exception\InvalidWebhookException;
use Facturisimo\Laravel\Events\WebhookReceived;
use Facturisimo\Laravel\WebhookEvents;
use Facturisimo\Webhook;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;
use Throwable;

/**
 * Receives the webhooks: checks the signature and dispatches Laravel events, once per webhook event.
 */
final readonly class WebhookController
{
    /** An event being processed; after this time (the process died) a new attempt may process it. */
    private const int PROCESSING_SECONDS = 300;

    /** Longer than the retries of Facturisimo (about 15 hours). */
    private const int PROCESSED_SECONDS = 172_800;

    public function __construct(private Repository $cache, private Dispatcher $events) {}

    public function __invoke(Request $request): Response
    {
        try {
            $webhook = Webhook::verify(
                $request->getContent(),
                (string) $request->header(Webhook::SIGNATURE_HEADER),
                Config::string('facturisimo.webhook.secret'),
            );
        } catch (InvalidWebhookException) {
            return new Response('Invalid webhook.', 400);
        }

        $key = 'facturisimo:webhook:'.hash('sha256', $webhook->id);

        if (! $this->cache->add($key, 'processing', self::PROCESSING_SECONDS)) {
            // Still being processed: not a success yet, so Facturisimo tries again later.
            return $this->cache->get($key) === 'processed' ? new Response(status: 204) : new Response('In progress.', 409);
        }

        try {
            $this->events->dispatch(new WebhookReceived($webhook));

            if (($event = WebhookEvents::make($webhook)) !== null) {
                $this->events->dispatch($event);
            }
        } catch (Throwable $exception) {
            // A failed listener: the next attempt of Facturisimo runs them again.
            $this->cache->forget($key);

            throw $exception;
        }

        $this->cache->put($key, 'processed', self::PROCESSED_SECONDS);

        return new Response(status: 204);
    }
}
