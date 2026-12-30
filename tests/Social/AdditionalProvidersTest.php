<?php

declare(strict_types=1);

namespace AAuth\Tests\Social;

use AAuth\Config\Config;
use AAuth\Social\FlowStorage;
use AAuth\Social\FlowStore;
use AAuth\Social\Providers\Hybrid\AppleDriver;
use AAuth\Social\Providers\Hybrid\WeChatDriver;
use AAuth\Social\Providers\HybridOAuthProvider;
use AAuth\Social\Providers\OpenIdProvider;
use PHPUnit\Framework\TestCase;

final class AdditionalProvidersTest extends TestCase
{
    private FakeSocialWpdb $wpdb;

    protected function setUp(): void
    {
        $this->wpdb = new FakeSocialWpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
    }

    protected function tearDown(): void
    {
        foreach (
            [
                'AAUTH_APPLE_ENABLED', 'AAUTH_APPLE_CLIENT_ID', 'AAUTH_APPLE_TEAM_ID',
                'AAUTH_APPLE_KEY_ID', 'AAUTH_APPLE_KEY_CONTENT', 'AAUTH_APPLE_SCOPE',
                'AAUTH_WECHAT_ENABLED', 'AAUTH_WECHAT_CLIENT_ID', 'AAUTH_WECHAT_CLIENT_SECRET',
                'AAUTH_WECHAT_SCOPE', 'AAUTH_OPENID_ENABLED', 'AAUTH_OPENID_IDENTIFIER',
            ] as $key
        ) {
            putenv($key);
        }
    }

    public function testAppleRequiresServicesIdTeamKeyIdAndPrivateKey(): void
    {
        $extra = [
            'TEAM_ID' => 'team_id',
            'KEY_ID' => 'key_id',
            'KEY_CONTENT' => 'key_content',
        ];
        $provider = new HybridOAuthProvider('apple', 'Apple', AppleDriver::class, new Config(), $extra, false);
        self::assertFalse($provider->isReady());

        putenv('AAUTH_APPLE_ENABLED=1');
        putenv('AAUTH_APPLE_CLIENT_ID=com.example.web');
        putenv('AAUTH_APPLE_TEAM_ID=TEAM123456');
        putenv('AAUTH_APPLE_KEY_ID=KEY1234567');
        putenv('AAUTH_APPLE_KEY_CONTENT=test-key');
        $provider = new HybridOAuthProvider('apple', 'Apple', AppleDriver::class, new Config(), $extra, false);
        self::assertTrue($provider->isReady());

        putenv('AAUTH_APPLE_KEY_CONTENT');
        self::assertFalse((new HybridOAuthProvider('apple', 'Apple', AppleDriver::class, new Config(), $extra, false))->isReady());
    }

    public function testWeChatAuthorizationUrlUsesAppIdAndCallback(): void
    {
        putenv('AAUTH_WECHAT_ENABLED=1');
        putenv('AAUTH_WECHAT_CLIENT_ID=wx-app-id');
        putenv('AAUTH_WECHAT_CLIENT_SECRET=wx-secret');

        $provider = new HybridOAuthProvider('wechat', 'WeChat', WeChatDriver::class, new Config());
        self::assertTrue($provider->isReady());
        $flows = new FlowStore();
        $flow = $flows->create(['provider' => 'wechat', 'intent' => 'login', 'delivery' => 'wp_cookie', 'redirect_to' => '']);
        $storage = new FlowStorage($flows, (string) $flow['flow_id'], $flow['storage']);
        $callback = 'https://example.test/wp-json/aauth/v1/wechat/callback';

        $url = $provider->authorizationUrl($flow, $callback, $storage);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        self::assertStringStartsWith('https://open.weixin.qq.com/connect/qrconnect?', $url);
        self::assertSame('wx-app-id', $query['appid']);
        self::assertSame($flow['state'], $query['state']);
        self::assertSame($callback, $query['redirect_uri']);
    }

    public function testOpenIdProviderUsesIdentifierAndReportsIssuer(): void
    {
        $provider = new OpenIdProvider(new Config());
        self::assertFalse($provider->isReady());

        putenv('AAUTH_OPENID_ENABLED=1');
        putenv('AAUTH_OPENID_IDENTIFIER=https://openid.stackexchange.com/');
        $provider = new OpenIdProvider(new Config());

        self::assertTrue($provider->isReady());
        self::assertSame('openid', $provider->id());
        self::assertSame('OpenID', $provider->label());
        self::assertStringStartsWith('openid:', $provider->issuer());
    }
}
