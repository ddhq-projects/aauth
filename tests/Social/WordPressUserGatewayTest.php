<?php

declare(strict_types=1);

namespace AAuth\Tests\Social;

use AAuth\Config\Config;
use AAuth\Social\WordPressUserGateway;
use PHPUnit\Framework\TestCase;

final class WordPressUserGatewayTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['aauth_test_options'] = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['aauth_test_options'] = [];
    }

    public function testRegistrationCanBeEnabledByPluginWhenWordPressRegistrationIsDisabled(): void
    {
        $gateway = new WordPressUserGateway(new Config());
        self::assertFalse($gateway->registrationAllowed());

        update_option('aauth_settings', ['AAUTH_SOCIAL_REGISTER_ALLOW' => true]);
        $gateway = new WordPressUserGateway(new Config());
        self::assertTrue($gateway->registrationAllowed());
    }

    public function testRegistrationRoleUsesConfiguredRoleOrWordPressDefault(): void
    {
        update_option('default_role', 'customer');
        $gateway = new WordPressUserGateway(new Config());
        self::assertSame('customer', $gateway->defaultRole());

        update_option('aauth_settings', ['AAUTH_SOCIAL_REGISTER_ROLE' => 'editor']);
        $gateway = new WordPressUserGateway(new Config());
        self::assertSame('editor', $gateway->defaultRole());
    }
}
