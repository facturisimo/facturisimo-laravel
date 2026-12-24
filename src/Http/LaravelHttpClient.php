<?php

declare(strict_types=1);

namespace Facturisimo\Laravel\Http;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\HttpClientException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Sends the requests of the Facturisimo client through the HTTP client of Laravel, so that Http::fake() works in tests and
 * the tools that listen to its events see them.
 */
final readonly class LaravelHttpClient implements ClientInterface
{
    public function __construct(private Factory $http, private int $timeout, private int $connectTimeout) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $pending = $this->http->createPendingRequest()
            ->timeout($this->timeout)
            ->connectTimeout($this->connectTimeout)
            // PSR-18: a redirect is an answer; the token must not follow it.
            ->withoutRedirecting();

        $body = (string) $request->getBody();

        if ($body !== '') {
            $pending->withBody($body, $request->getHeaderLine('Content-Type'));
        }

        foreach (array_keys($request->getHeaders()) as $name) {
            $pending->replaceHeaders([$name => $request->getHeaderLine((string) $name)]);
        }

        try {
            return $pending->send($request->getMethod(), (string) $request->getUri())->toPsrResponse();
        } catch (HttpClientException $exception) {
            throw new RequestFailed($exception->getMessage(), 0, $exception);
        }
    }
}
