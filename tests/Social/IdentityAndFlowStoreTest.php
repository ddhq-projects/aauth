<?php

declare(strict_types=1);

namespace AAuth\Tests\Social;

use AAuth\Social\FlowStorage;
use AAuth\Social\FlowStore;
use AAuth\Social\IdentityStore;
use AAuth\Social\Profile;
use AAuth\Support\Id;
use PHPUnit\Framework\TestCase;

final class IdentityAndFlowStoreTest extends TestCase
{
    private FakeSocialWpdb $wpdb;

    protected function setUp(): void
    {
        $this->wpdb = new FakeSocialWpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
    }

    public function testIdentityIsUniquePerCanonicalKeyAndReportsConflict(): void
    {
        $store = new IdentityStore();
        $profile = new Profile('google', 'google:app1', 'sub-1', 'Alice', 'a@example.test', true);

        self::assertSame('linked', $store->link(7, $profile)['status']);
        self::assertSame('exists_same', $store->link(7, $profile)['status']);
        self::assertSame('conflict', $store->link(8, $profile)['status']);
        self::assertCount(1, $this->wpdb->tables['aauth_identities']);
        self::assertSame(7, $store->find('google', 'google:app1', 'sub-1')['user_id'] ?? null);
    }

    public function testSameSubjectUnderAnotherAppNamespaceIsAnotherIdentity(): void
    {
        $store = new IdentityStore();
        $store->link(7, new Profile('wechat', 'wechat:app1', 'openid-1', 'A'));
        $result = $store->link(8, new Profile('wechat', 'wechat:app2', 'openid-1', 'B'));

        self::assertSame('linked', $result['status']);
        self::assertCount(2, $this->wpdb->tables['aauth_identities']);
    }

    public function testFlowIsFoundByPlainStateStoredOnlyAsHashAndConsumedOnce(): void
    {
        $store = new FlowStore();
        $flow = $store->create([
            'provider' => 'google',
            'intent' => 'login',
            'delivery' => 'token',
            'redirect_to' => '',
            'code_challenge' => Id::base64UrlEncode(random_bytes(32)),
        ]);

        $row = $this->wpdb->tables['aauth_social_flows'][0];
        self::assertSame(hash('sha256', $flow['state']), $row['state_hash']);
        self::assertNotSame($flow['state'], $row['state_hash']);

        $found = $store->findOpenByState($flow['state']);
        self::assertNotNull($found);
        self::assertSame('google', $found['provider']);
        self::assertTrue($store->consume($flow['flow_id']));
        self::assertFalse($store->consume($flow['flow_id']));
        self::assertNull($store->findOpenByState($flow['state']));
    }

    public function testExpiredFlowIsNotReturnedOrConsumed(): void
    {
        $store = new FlowStore();
        $flow = $store->create([
            'provider' => 'google',
            'intent' => 'login',
            'delivery' => 'wp_cookie',
            'redirect_to' => '',
        ]);
        $this->wpdb->tables['aauth_social_flows'][0]['expires_at'] = gmdate('Y-m-d H:i:s', time() - 1);

        self::assertNull($store->findOpenByState($flow['state']));
        self::assertFalse($store->consume($flow['flow_id']));
    }

    public function testFlowStoragePersistsAttemptScopedData(): void
    {
        $store = new FlowStore();
        $flow = $store->create([
            'provider' => 'google',
            'intent' => 'login',
            'delivery' => 'wp_cookie',
            'redirect_to' => '',
        ]);
        $storage = new FlowStorage($store, $flow['flow_id'], $flow['storage']);
        $storage->set('Google.authorization_state', $flow['state']);

        $stored = json_decode((string) $this->wpdb->tables['aauth_social_flows'][0]['storage_json'], true);
        self::assertSame($flow['state'], $stored['Google.authorization_state']);
    }

    public function testHandoffRequiresMatchingVerifierAndIsSingleUse(): void
    {
        $store = new FlowStore();
        $verifier = Id::base64UrlEncode(random_bytes(48));
        $flow = $store->create([
            'provider' => 'google',
            'intent' => 'login',
            'delivery' => 'token',
            'redirect_to' => '',
            'code_challenge' => Id::base64UrlEncode(hash('sha256', $verifier, true)),
        ]);

        self::assertNull($store->attachHandoff($flow['flow_id'], 42));
        self::assertTrue($store->consume($flow['flow_id']));

        $handoff = $store->attachHandoff($flow['flow_id'], 42);
        self::assertNotNull($handoff);
        self::assertNull($store->redeemHandoff($handoff, 'wrong-verifier'));
        self::assertSame(42, $store->redeemHandoff($handoff, $verifier));
        self::assertNull($store->redeemHandoff($handoff, $verifier));
    }

    public function testExpiredHandoffIsRejected(): void
    {
        $store = new FlowStore();
        $verifier = Id::base64UrlEncode(random_bytes(48));
        $flow = $store->create([
            'provider' => 'google',
            'intent' => 'login',
            'delivery' => 'token',
            'redirect_to' => '',
            'code_challenge' => Id::base64UrlEncode(hash('sha256', $verifier, true)),
        ]);
        $store->consume($flow['flow_id']);
        $handoff = $store->attachHandoff($flow['flow_id'], 42);
        $this->wpdb->tables['aauth_social_flows'][0]['handoff_expires_at'] = gmdate('Y-m-d H:i:s', time() - 1);

        self::assertNull($store->redeemHandoff((string) $handoff, $verifier));
    }

    public function testCleanupRemovesExpiredFlows(): void
    {
        $store = new FlowStore();
        $store->create(['provider' => 'google', 'intent' => 'login', 'delivery' => 'wp_cookie', 'redirect_to' => '']);
        $this->wpdb->tables['aauth_social_flows'][0]['expires_at'] = gmdate('Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS);

        $store->cleanup();

        self::assertCount(0, $this->wpdb->tables['aauth_social_flows']);
    }
}
