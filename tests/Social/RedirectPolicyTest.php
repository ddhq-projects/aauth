<?php

declare(strict_types=1);

namespace AAuth\Tests\Social;

use AAuth\Social\RedirectPolicy;
use PHPUnit\Framework\TestCase;

final class RedirectPolicyTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['REQUEST_URI']);
    }

    public function testAllowsSameSiteAbsoluteAndRelativeUrls(): void
    {
        self::assertSame('http://example.test/my', RedirectPolicy::allow('http://example.test/my'));
        self::assertSame('http://example.test/my/edit-account', RedirectPolicy::allow('/my/edit-account'));
        self::assertSame('http://example.test/my?x=1', RedirectPolicy::allow('http://example.test/my?x=1'));
    }

    public function testRejectsExternalAndOtherSchemeUrls(): void
    {
        self::assertSame('', RedirectPolicy::allow('https://evil.example/my'));
        self::assertSame('', RedirectPolicy::allow('http://example.test.evil.example/my'));
        self::assertSame('', RedirectPolicy::allow('https://example.test/my'));
        self::assertSame('', RedirectPolicy::allow('//evil.example/my'));
        self::assertSame('', RedirectPolicy::allow('javascript:alert(1)'));
    }

    public function testCurrentUrlIsSameSiteWhenRequestUriIsPresent(): void
    {
        $_SERVER['REQUEST_URI'] = '/my/edit-account?tab=1';

        self::assertSame('http://example.test/my/edit-account?tab=1', RedirectPolicy::currentUrl());
    }
}
