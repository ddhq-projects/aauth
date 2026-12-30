<?php

declare(strict_types=1);

namespace AAuth\Tests\Admin;

use AAuth\Admin\SiteHealth;
use AAuth\Config\Config;
use PHPUnit\Framework\TestCase;

final class SiteHealthTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['aauth_test_options'] = [];
    }

    protected function tearDown(): void
    {
        $GLOBALS['aauth_test_options'] = [];
    }

    public function testDebugInformationRegistersAAuthSectionWithoutAddon(): void
    {
        update_option('aauth_settings', [
            'AAUTH_ENABLED' => true,
            'AAUTH_MODE_IDP' => true,
            'AAUTH_MAGIC_LINK_ENABLED' => true,
        ]);

        $info = (new SiteHealth(new Config()))->debugInformation([]);

        self::assertArrayHasKey('aauth', $info);
        self::assertSame('AAuth', $info['aauth']['label']);
        self::assertSame('Enabled', $info['aauth']['fields']['mode_client']['value']);
        self::assertSame('Enabled', $info['aauth']['fields']['mode_idp']['value']);
        self::assertSame('Enabled', $info['aauth']['fields']['magic_link']['value']);
        self::assertArrayHasKey('https', $info['aauth']['fields']);
    }

    public function testDebugInformationPreservesOtherSections(): void
    {
        $info = (new SiteHealth(new Config()))->debugInformation([
            'wp-core' => ['label' => 'WordPress'],
        ]);

        self::assertArrayHasKey('wp-core', $info);
        self::assertArrayHasKey('aauth', $info);
    }
}
