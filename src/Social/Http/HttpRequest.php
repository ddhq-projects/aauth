<?php

declare(strict_types=1);

namespace AAuth\Social\Http;

use InvalidArgumentException;

/**
 * Public HTTP request value object for social providers (including addons).
 * Does not expose any underlying HTTP vendor types.
 */
final class HttpRequest
{
    /**
     * @param array<string, string> $headers
     * @param array<string, scalar> $query
     * @param array<string, mixed>|string|null $body
     * @param 'none'|'form'|'json'|'raw' $bodyType
     */
    private function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly array $headers,
        public readonly array $query,
        public readonly array|string|null $body,
        public readonly string $bodyType
    ) {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true) || (string) parse_url($url, PHP_URL_HOST) === '') {
            throw new InvalidArgumentException('HTTP URL must be an absolute http(s) URL.');
        }

        if (! preg_match('/^[A-Z]+$/', $method)) {
            throw new InvalidArgumentException('HTTP method must be uppercase.');
        }
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, scalar> $query
     */
    public static function get(string $url, array $headers = [], array $query = []): self
    {
        return new self('GET', $url, $headers, $query, null, 'none');
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     * @param array<string, scalar> $query
     */
    public static function postForm(string $url, array $body, array $headers = [], array $query = []): self
    {
        return new self('POST', $url, $headers, $query, $body, 'form');
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     * @param array<string, scalar> $query
     */
    public static function postJson(string $url, array $body, array $headers = [], array $query = []): self
    {
        return new self('POST', $url, $headers, $query, $body, 'json');
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, scalar> $query
     */
    public static function withBody(string $method, string $url, array|string|null $body, string $bodyType = 'raw', array $headers = [], array $query = []): self
    {
        if (! in_array($bodyType, ['none', 'form', 'json', 'raw'], true)) {
            throw new InvalidArgumentException('Unsupported HTTP body type.');
        }

        return new self(strtoupper($method), $url, $headers, $query, $body, $bodyType);
    }
}
