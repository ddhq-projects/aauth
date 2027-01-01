<?php

declare(strict_types=1);

namespace AAuth\Tests\Admin;

use AAuth\Admin\AddonCatalog;
use PHPUnit\Framework\TestCase;

final class AddonCatalogTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['aauth_test_filters']['aauth/settings/addons']);
    }

    public function testUnpublishedProductsHaveNoInstallOrPurchaseLinks(): void
    {
        foreach (AddonCatalog::entries() as $entry) {
            self::assertSame('', $entry['url']);
            self::assertSame('', $entry['did']);
            self::assertSame('', $entry['type']);
        }
    }

    public function testInstalledAddonKeepsItsExistingSettingsLink(): void
    {
        $this->filter([
            'id' => 'jwt', 'active' => true, 'external' => false,
            'url' => admin_url('options-general.php?page=aauth-jwt'),
            'link_label' => 'Open JWT settings',
        ]);
        $entry = AddonCatalog::entries()[0];
        self::assertSame(admin_url('options-general.php?page=aauth-jwt'), $entry['url']);
        self::assertSame('Open JWT settings', $entry['link_label']);
        self::assertFalse($entry['external']);
    }

    public function testAvailableProductsUseTheirOwnDistributionSource(): void
    {
        foreach (['free', 'paid'] as $type) {
            $this->filter([
                'id' => 'pilot', 'type' => $type, 'availability' => 'available',
                'did' => 'did:plc:abcdefghijklmnopqrstuvwx',
                'releases_url' => 'https://github.com/example/pilot/releases',
                'product_url' => 'https://store.example/pilot/',
            ]);
            $entry = AddonCatalog::entries()[0];
            self::assertSame($type === 'free' ? $entry['releases_url'] : $entry['product_url'], $entry['url']);
            self::assertSame('did:plc:abcdefghijklmnopqrstuvwx', $entry['did']);
        }
    }

    public function testIncompleteOrUnsafeEntriesDoNotAdvertiseInstallation(): void
    {
        foreach (['javascript:alert(1)', 'http://store.example/pilot', 'https://secret@store.example/pilot', ['bad']] as $url) {
            $this->filter([
                'id' => 'pilot', 'type' => 'paid', 'availability' => 'available',
                'product_url' => $url, 'did' => 'did:plc:abcdefghijklmnopqrstuvwx',
            ]);
            $entry = AddonCatalog::entries()[0];
            self::assertSame('', $entry['url']);
            self::assertSame('', $entry['did']);
        }
    }

    public function testBadFilterResultsAndDuplicateEntriesAreTolerated(): void
    {
        $GLOBALS['aauth_test_filters']['aauth/settings/addons'] = [static fn () => null];
        self::assertCount(4, AddonCatalog::entries());
        $GLOBALS['aauth_test_filters']['aauth/settings/addons'] = [static fn () => [
            null, ['id' => []], ['id' => 'pilot'], ['id' => 'pilot'],
        ]];
        self::assertCount(1, AddonCatalog::entries());
    }

    /** @param array<string, mixed> $entry */
    private function filter(array $entry): void
    {
        $GLOBALS['aauth_test_filters']['aauth/settings/addons'] = [static fn () => [$entry]];
    }
}
