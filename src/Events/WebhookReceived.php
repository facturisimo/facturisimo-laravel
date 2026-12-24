<?php

declare(strict_types=1);

namespace Facturisimo\Laravel\Events;

use Facturisimo\Model\WebhookEvent;

/**
 * Every verified webhook, whatever its type (also the test one and the types newer than this package).
 */
final readonly class WebhookReceived
{
    public function __construct(
        public WebhookEvent $webhook,
    ) {}
}
