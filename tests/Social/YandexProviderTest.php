<?php

declare(strict_types=1);

namespace AAuth\Tests\Social;

use AAuth\Config\Config;
use AAuth\Social\FlowStorage;
use AAuth\Social\FlowStore;
use AAuth\Social\Providers\YandexProvider;
use PHPUnit\Framework\TestCase;

final class YandexProviderTest extends TestCase
{
    private FakeSocialWpdb $wpdb;

    protected function setUp(): void
    {
        $this->wpdb = new FakeSocialWpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
    }

    protected function tearDown(): void
    {
        putenv('AAUTH_YANDEX_ENABLED');
        putenv('AAUTH_YANDEX_CLIENT_ID');
        putenv('AAUTH_YANDEX_CLIENT_SECRET');
    }

    public function testAuthorizationUrlCarriesStateAndRedirect(): void
    {
        putenv('AAUTH_YANDEX_ENABLED=1');
        putenv('AAUTH_YANDEX_CLIENT_ID=yandex-client');
        putenv('AAUTH_YANDEX_CLIENT_SECRET=yandex-secret');
        $provider = new YandexProvider(new Config());
        self::assertTrue($provider->isReady());

        $flows = new FlowStore();
        $flow = $flows->create(['provider' => 'yandex', 'intent' => 'login', 'delivery' => 'wp_cookie', 'redirect_to' => '']);
        $storage = new FlowStorage($flows, (string) $flow['flow_id'], $flow['storage']);
        $callback = 'https://example.test/wp-json/aauth/v1/yandex/callback';

        $url = $provider->authorizationUrl($flow, $callback, $storage);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        self::assertStringStartsWith('https://oauth.yandex.ru/authorize?', $url);
        self::assertSame('yandex-client', $query['client_id']);
        self::assertSame($flow['state'], $query['state']);
        self::assertSame($callback, $query['redirect_uri']);
    }

    public function testExchangeNormalizesYandexProfileThroughPublicHttpContract(): void
    {
        putenv('AAUTH_YANDEX_ENABLED=1');
        putenv('AAUTH_YANDEX_CLIENT_ID=yandex-client');
        putenv('AAUTH_YANDEX_CLIENT_SECRET=yandex-secret');

        $requests = [];
        $transport = new class ($requests) implements \AAuth\Social\Http\HttpClientInterface {
            /** @param list<\AAuth\Social\Http\HttpRequest> $requests */
            public function __construct(private array &$requests)
            {
            }

            public function send(\AAuth\Social\Http\HttpRequest $request): \AAuth\Social\Http\HttpResponse
            {
                $this->requests[] = $request;

                if (str_ends_with($request->url, '/token')) {
                    return new \AAuth\Social\Http\HttpResponse(200, [], (string) json_encode(['access_token' => 'ya-token']));
                }

                return new \AAuth\Social\Http\HttpResponse(200, [], (string) json_encode([
                    'id' => '123456',
                    'login' => 'alice',
                    'display_name' => 'Alice Yandex',
                    'default_email' => 'alice@example.test',
                    'default_avatar_id' => 'avatar-id',
                    'is_avatar_empty' => false,
                ]));
            }
        };

        $provider = new YandexProvider(new Config(), $transport);
        $flows = new FlowStore();
        $created = $flows->create(['provider' => 'yandex', 'intent' => 'login', 'delivery' => 'wp_cookie', 'redirect_to' => '']);
        $flow = $flows->findOpenByState($created['state']) ?? [];
        $flow['state_value'] = $created['state'];
        $flow['callback_url'] = 'https://example.test/callback';
        $storage = new FlowStorage($flows, (string) $flow['flow_id'], $flow['storage']);

        $profile = $provider->exchange(['code' => 'auth-code', 'state' => $created['state']], $flow, $storage);

        self::assertCount(2, $requests);
        self::assertSame('POST', $requests[0]->method);
        self::assertSame('auth-code', $requests[0]->body['code'] ?? null);
        self::assertSame('Bearer ya-token', $requests[1]->headers['Authorization'] ?? null);
        self::assertSame('yandex', $profile->provider);
        self::assertSame('123456', $profile->subject);
        self::assertSame('alice@example.test', $profile->email);
        self::assertFalse($profile->emailVerified);
        self::assertStringStartsWith('yandex:', $profile->issuer);
        self::assertSame('yandex:' . substr(hash('sha256', 'yandex-client'), 0, 16), $profile->issuer);
    }

    public function testExchangeRejectsMismatchedState(): void
    {
        putenv('AAUTH_YANDEX_ENABLED=1');
        putenv('AAUTH_YANDEX_CLIENT_ID=yandex-client');
        putenv('AAUTH_YANDEX_CLIENT_SECRET=yandex-secret');
        $provider = new YandexProvider(new Config());
        $flows = new FlowStore();
        $created = $flows->create(['provider' => 'yandex', 'intent' => 'login', 'delivery' => 'wp_cookie', 'redirect_to' => '']);
        $flow = $flows->findOpenByState($created['state']) ?? [];
        $flow['state_value'] = 'wrong';
        $flow['callback_url'] = 'https://example.test/callback';
        $storage = new FlowStorage($flows, (string) $flow['flow_id'], $flow['storage']);

        $this->expectException(\AAuth\Social\SocialAuthException::class);
        $provider->exchange(['code' => 'auth-code', 'state' => 'wrong'], $flow, $storage);
    }
}
