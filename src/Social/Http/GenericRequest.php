<?php

declare(strict_types=1);

namespace AAuth\Social\Http;

use Saloon\Contracts\Body\BodyRepository;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Repositories\Body\FormBodyRepository;
use Saloon\Repositories\Body\JsonBodyRepository;
use Saloon\Repositories\Body\StringBodyRepository;

/**
 * @internal Saloon request used by SaloonHttpClient; never part of the
 * public addon contract.
 */
final class GenericRequest extends Request implements HasBody
{
    protected Method $method;

    /**
     * @param array<string, string> $headers
     * @param array<string, scalar> $query
     * @param array<string, mixed>|string|null $body
     */
    public function __construct(
        string $method,
        private string $endpoint,
        private array $requestHeaders,
        private array $requestQuery,
        private array|string|null $requestBody,
        private string $requestBodyType
    ) {
        $resolved = Method::tryFrom(strtoupper($method));

        if ($resolved === null) {
            throw new HttpException('Unsupported HTTP method.');
        }

        $this->method = $resolved;
    }

    public function resolveEndpoint(): string
    {
        return $this->endpoint;
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        $headers = $this->requestHeaders;
        $hasContentType = false;

        foreach (array_keys($headers) as $name) {
            if (strcasecmp((string) $name, 'Content-Type') === 0) {
                $hasContentType = true;
                break;
            }
        }

        if (! $hasContentType && $this->requestBodyType === 'form') {
            $headers['Content-Type'] = 'application/x-www-form-urlencoded';
        }

        if (! $hasContentType && $this->requestBodyType === 'json') {
            $headers['Content-Type'] = 'application/json';
        }

        return $headers;
    }

    /**
     * @return array<string, scalar>
     */
    protected function defaultQuery(): array
    {
        return $this->requestQuery;
    }

    public function body(): BodyRepository
    {
        if ($this->requestBodyType === 'json') {
            return new JsonBodyRepository(is_array($this->requestBody) ? $this->requestBody : []);
        }

        if ($this->requestBodyType === 'form') {
            return new FormBodyRepository(is_array($this->requestBody) ? $this->requestBody : []);
        }

        return new StringBodyRepository(is_string($this->requestBody) ? $this->requestBody : '');
    }
}
