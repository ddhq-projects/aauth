<?php

declare(strict_types=1);

namespace AAuth\Social\Http;

use Saloon\Http\Connector;

/**
 * @internal Saloon connector used by SaloonHttpClient; never part of the
 * public addon contract.
 */
final class GenericConnector extends Connector
{
    public function __construct(private string $baseUrl)
    {
    }

    public function resolveBaseUrl(): string
    {
        return $this->baseUrl;
    }
}
