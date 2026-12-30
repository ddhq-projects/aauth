<?php

declare(strict_types=1);

namespace AAuth\Social\Http;

interface HttpClientInterface
{
    /**
     * @throws HttpException On transport failure.
     */
    public function send(HttpRequest $request): HttpResponse;
}
