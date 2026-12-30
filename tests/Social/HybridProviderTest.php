<?php

declare(strict_types=1);

namespace AAuth\Tests\Social;

use AAuth\Config\Config;
use AAuth\Social\FlowStorage;
use AAuth\Social\FlowStore;
use AAuth\Social\ProviderRegistry;
use AAuth\Social\Providers\Hybrid\GoogleDriver;
use AAuth\Social\Providers\HybridOAuthProvider;
use PHPUnit\Framework\TestCase;

final class HybridProviderTest extends TestCase
{
    private FakeSocialWpdb $wpdb;

    protected function setUp(): void
    {
        $this->wpdb = new FakeSocialWpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
    }

    protected function tearDown(): void
    {
        putenv('AAUTH_GOOGLE_ENABLED');
        putenv('AAUTH_GOOGLE_CLIENT_ID');
        putenv('AAUTH_GOOGLE_CLIENT_SECRET');
    }

    public function testNotReadyUntilEnabledAndConfigured(): void
    {
        $provider = new HybridOAuthProvider('google', 'Google', GoogleDriver::class, new Config());
        self::assertFalse($provider->isReady());

        putenv('AAUTH_GOOGLE_ENABLED=1');
        putenv('AAUTH_GOOGLE_CLIENT_ID=client-id');
        putenv('AAUTH_GOOGLE_CLIENT_SECRET=client-secret');
        $provider = new HybridOAuthProvider('google', 'Google', GoogleDriver::class, new Config());

        self::assertTrue($provider->isReady());
        $registry = new ProviderRegistry();
        $registry->register($provider);
        self::assertStringNotContainsString('client-secret', (string) wp_json_encode($registry->publicList()));
    }

    public function testAuthorizationUrlUsesFlowStateCallbackAndClientId(): void
    {
        putenv('AAUTH_GOOGLE_ENABLED=1');
        putenv('AAUTH_GOOGLE_CLIENT_ID=client-id');
        putenv('AAUTH_GOOGLE_CLIENT_SECRET=client-secret');

        $config = new Config();
        $provider = new HybridOAuthProvider('google', 'Google', GoogleDriver::class, $config);
        $flows = new FlowStore();
        $flow = $flows->create(['provider' => 'google', 'intent' => 'login', 'delivery' => 'wp_cookie', 'redirect_to' => '']);
        $storage = new FlowStorage($flows, (string) $flow['flow_id'], $flow['storage']);
        $callback = 'https://example.test/wp-json/aauth/v1/google/callback';

        $url = $provider->authorizationUrl($flow, $callback, $storage);

        self::assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        $query = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame('client-id', $query['client_id']);
        self::assertSame($flow['state'], $query['state']);
        self::assertSame($callback, $query['redirect_uri']);
        $stored = json_decode((string) $this->wpdb->tables['aauth_social_flows'][0]['storage_json'], true);
        self::assertSame($flow['state'], $stored['GoogleDriver.authorization_state']);
    }
}
