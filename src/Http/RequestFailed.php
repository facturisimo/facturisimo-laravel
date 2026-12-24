<?php

declare(strict_types=1);

namespace Facturisimo\Laravel\Http;

use Psr\Http\Client\ClientExceptionInterface;
use RuntimeException;

/**
 * No answer. The Facturisimo client turns it into a TransportException.
 *
 * @internal
 */
final class RequestFailed extends RuntimeException implements ClientExceptionInterface {}
