<?php

declare(strict_types=1);

namespace AAuth\Tests\Social;

use AAuth\Social\Http\GenericRequest;
use PHPUnit\Framework\TestCase;

final class GenericRequestTest extends TestCase
{
    public function testConstructsSaloonRequestWithPrivatePayloadProperties(): void
    {
        $request = new GenericRequest(
            'POST',
            '/token',
            ['Authorization' => 'Bearer token'],
            ['state' => 'abc'],
            ['code' => 'one'],
            'form'
        );

        $resolvedHeaders = $request->headers()->all();
        self::assertSame('Bearer token', $resolvedHeaders['Authorization']);
        self::assertSame('application/x-www-form-urlencoded', $resolvedHeaders['Content-Type']);
        self::assertSame(['state' => 'abc'], $request->query()->all());
        self::assertSame('/token', $request->resolveEndpoint());
        self::assertSame(['code' => 'one'], $request->body()->all());
    }
}
