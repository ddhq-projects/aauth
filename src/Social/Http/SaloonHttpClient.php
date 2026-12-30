<?php

declare(strict_types=1);

namespace AAuth\Social\Http;

/**
 * Default public HTTP contract implementation backed by Saloon.
 */
final class SaloonHttpClient implements HttpClientInterface
{
    public function send(HttpRequest $request): HttpResponse
    {
        $parts = parse_url($request->url);
        $scheme = isset($parts['scheme']) ? strtolower((string) $parts['scheme']) : '';
        $host = isset($parts['host']) ? (string) $parts['host'] : '';

        if ($scheme === '' || $host === '') {
            throw new HttpException('Invalid HTTP request URL.');
        }

        $origin = $scheme . '://' . $host;

        if (isset($parts['port'])) {
            $origin .= ':' . (int) $parts['port'];
        }

        $endpoint = isset($parts['path']) && $parts['path'] !== '' ? (string) $parts['path'] : '/';
        $query = $request->query;

        if (isset($parts['query']) && $parts['query'] !== '') {
            $urlQuery = [];
            parse_str((string) $parts['query'], $urlQuery);
            /** @var array<string, scalar> $urlQuery */
            $query = array_merge($urlQuery, $query);
        }

        $saloonRequest = new GenericRequest(
            $request->method,
            $endpoint,
            $request->headers,
            $query,
            $request->body,
            $request->bodyType
        );

        try {
            $response = (new GenericConnector($origin))->send($saloonRequest);
        } catch (\Throwable $exception) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Transport failure message for callers, never rendered.
            throw new HttpException('HTTP transport failed: ' . $exception->getMessage(), 0, $exception);
        }

        $headers = [];

        foreach ($response->headers()->all() as $name => $value) {
            $headers[(string) $name] = is_array($value)
                ? implode(', ', array_map('strval', $value))
                : (string) $value;
        }

        return new HttpResponse($response->status(), $headers, $response->body());
    }
}
