<?php

declare(strict_types=1);

namespace AAuth\Tests\MagicLink;

use AAuth\Config\Config;
use AAuth\MagicLink\MagicLinkStore;
use PHPUnit\Framework\TestCase;

final class MagicLinkStoreTest extends TestCase
{
    private FakeWpdb $wpdb;
    private MagicLinkStore $store;

    protected function setUp(): void
    {
        $this->wpdb = new FakeWpdb();
        $GLOBALS['wpdb'] = $this->wpdb;
        $this->store = new MagicLinkStore(new Config());
    }

    public function testIssueStoresOnlyTheHashOfTheToken(): void
    {
        $issued = $this->store->issue(7, null);

        self::assertCount(1, $this->wpdb->rows);
        self::assertSame(hash('sha256', $issued['token']), $this->wpdb->rows[0]['token_hash']);
        self::assertNotSame($issued['token'], $this->wpdb->rows[0]['token_hash']);
    }

    public function testTokenCanBeConsumedExactlyOnce(): void
    {
        $issued = $this->store->issue(7, null);

        $first = $this->store->consume($issued['token']);
        $second = $this->store->consume($issued['token']);

        self::assertSame('ok', $first['status']);
        self::assertSame(7, $first['user_id']);
        self::assertSame('invalid', $second['status']);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $issued = $this->store->issue(7, null);
        $this->wpdb->rows[0]['expires_at'] = gmdate('Y-m-d H:i:s', time() - 60);

        $result = $this->store->consume($issued['token']);

        self::assertSame('invalid', $result['status']);
    }

    public function testUnknownTokenIsRejected(): void
    {
        $result = $this->store->consume('does-not-exist');

        self::assertSame('invalid', $result['status']);
    }

    public function testSuccessfulConsumeInvalidatesOtherPendingLinksForTheSameUser(): void
    {
        $first = $this->store->issue(7, null);
        $second = $this->store->issue(7, null);

        $this->store->consume($first['token']);
        $result = $this->store->consume($second['token']);

        self::assertSame('invalid', $result['status']);
    }

    public function testPruneNowRemovesExpiredAndConsumedRows(): void
    {
        $stale = $this->store->issue(1, null);
        $this->wpdb->rows[0]['expires_at'] = gmdate('Y-m-d H:i:s', time() - 60);

        $consumed = $this->store->issue(2, null);
        $this->store->consume($consumed['token']);

        $fresh = $this->store->issue(3, null);

        $deleted = $this->store->pruneNow();

        self::assertSame(2, $deleted);
        self::assertCount(1, $this->wpdb->rows);
        self::assertSame(hash('sha256', $fresh['token']), $this->wpdb->rows[0]['token_hash']);
    }
}
