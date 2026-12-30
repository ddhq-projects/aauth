<?php

declare(strict_types=1);

namespace AAuth\Tests\I18n;

use AAuth\I18n\LocaleContext;
use PHPUnit\Framework\TestCase;

final class LocaleContextTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['aauth_test_site_locale'] = 'ru_RU';
        $GLOBALS['aauth_test_locale_stack'] = [];
        $GLOBALS['aauth_test_available_locales'] = ['en_US', 'ru_RU', 'zh_CN'];
    }

    protected function tearDown(): void
    {
        $GLOBALS['aauth_test_site_locale'] = 'en_US';
        $GLOBALS['aauth_test_locale_stack'] = [];
        $GLOBALS['aauth_test_available_locales'] = ['en_US'];
    }

    public function testRunsCallbackInUserLocaleAndRestoresRequestLocale(): void
    {
        $user = new \WP_User(['locale' => 'zh_CN']);

        $seen = LocaleContext::forUser($user, static fn (): string => determine_locale());

        self::assertSame('zh_CN', $seen);
        self::assertSame('ru_RU', determine_locale());
    }

    public function testRestoresLocaleWhenCallbackThrows(): void
    {
        $user = new \WP_User(['locale' => 'zh_CN']);

        try {
            LocaleContext::forUser($user, static function (): never {
                self::assertSame('zh_CN', determine_locale());

                throw new \RuntimeException('mail filter failed');
            });
            self::fail('Expected exception was not thrown.');
        } catch (\RuntimeException $exception) {
            self::assertSame('mail filter failed', $exception->getMessage());
        }

        self::assertSame('ru_RU', determine_locale());
    }

    public function testUnsupportedUserLocaleFallsBackToEnglishAndRestores(): void
    {
        $user = new \WP_User(['locale' => 'de_DE']);

        $seen = LocaleContext::forUser($user, static fn (): string => determine_locale());

        self::assertSame('en_US', $seen);
        self::assertSame('ru_RU', determine_locale());
    }

    public function testEmptyUserLocaleUsesSiteLocaleWithoutSwitching(): void
    {
        $user = new \WP_User(['locale' => '']);

        $seen = LocaleContext::forUser($user, static fn (): string => determine_locale());

        self::assertSame('ru_RU', $seen);
        self::assertSame('ru_RU', determine_locale());
    }
}
