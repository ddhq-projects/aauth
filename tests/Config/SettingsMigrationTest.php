<?php

declare(strict_types=1);

namespace AAuth\Tests\Config;

use AAuth\Config\SettingsMigration;
use PHPUnit\Framework\TestCase;

final class SettingsMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['aauth_test_options'] = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['aauth_test_options'] = [];
    }

    public function testMigrateArrayRenamesLegacyKeysWithoutDroppingValues(): void
    {
        $migrated = SettingsMigration::migrateArray([
            'AAUTH_JWT_ALGORITHM' => 'RS256',
            'AAUTH_SOCIAL_ENABLED' => true,
            'AAUTH_SOCIAL_ALLOWED_REDIRECTS' => ['http://example.test/'],
            'AAUTH_SOCIAL_GOOGLE_CLIENT_ID' => 'google-id',
            'AAUTH_ALLOWED_REDIRECTS' => ['http://legacy.example/'],
            'AAUTH_SOCIAL_VK_ENABLED' => true,
            'AAUTH_ENABLED' => false,
        ]);

        self::assertSame([
            'AAUTH_JWT_ALGORITHM' => 'RS256',
            'AAUTH_GOOGLE_CLIENT_ID' => 'google-id',
            'AAUTH_VK_ENABLED' => true,
            'AAUTH_ENABLED' => false,
        ], $migrated);
    }

    public function testMigrateUpdatesStoredOptionOnce(): void
    {
        update_option('aauth_settings', [
            'AAUTH_SOCIAL_YANDEX_CLIENT_SECRET' => 'stored-secret',
            'AAUTH_ACCESS_TTL' => 3600,
        ]);

        self::assertTrue(SettingsMigration::migrate());
        self::assertSame([
            'AAUTH_YANDEX_CLIENT_SECRET' => 'stored-secret',
            'AAUTH_ACCESS_TTL' => 3600,
        ], get_option('aauth_settings'));
        self::assertFalse(SettingsMigration::migrate());
    }
}
