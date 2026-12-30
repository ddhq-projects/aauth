<?php

declare(strict_types=1);

namespace AAuth\Tests\I18n;

use AAuth\I18n\LocaleContext;
use AAuth\Auth\Servers;
use PHPUnit\Framework\TestCase;

final class ApiMessageTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['aauth_test_site_locale'] = 'ru_RU';
        $GLOBALS['aauth_test_locale_stack'] = [];
        $GLOBALS['aauth_test_available_locales'] = ['en_US', 'ru_RU', 'zh_CN'];
        $GLOBALS['aauth_test_translations'] = [
            'en_US' => ['aauth' => ['Authentication server unavailable.' => 'Authentication server unavailable.']],
            'ru_RU' => ['aauth' => ['Authentication server unavailable.' => 'Сервер аутентификации недоступен.']],
            'zh_CN' => ['aauth' => ['Authentication server unavailable.' => '认证服务器不可用。']],
        ];
    }

    protected function tearDown(): void
    {
        $GLOBALS['aauth_test_site_locale'] = 'en_US';
        $GLOBALS['aauth_test_locale_stack'] = [];
        $GLOBALS['aauth_test_available_locales'] = ['en_US'];
        $GLOBALS['aauth_test_translations'] = [];
    }

    public function testErrorCodeAndDataStayStableAcrossLocalesWhileMessageIsLocalized(): void
    {
        $ru = Servers::authenticate();
        $seen = '';
        $zh = LocaleContext::forUser(new \WP_User(['locale' => 'zh_CN']), static function () use (&$seen) {
            $seen = determine_locale();

            return Servers::authenticate();
        });

        self::assertSame('aauth_server_unavailable', $ru->get_error_code());
        self::assertSame(['status' => 503], $ru->get_error_data());
        self::assertSame('Сервер аутентификации недоступен.', $ru->get_error_message());
        self::assertSame('zh_CN', $seen);
        self::assertSame('认证服务器不可用。', $zh->get_error_message());
        self::assertSame('aauth_server_unavailable', $zh->get_error_code());
        self::assertSame(['status' => 503], $zh->get_error_data());
        self::assertSame('ru_RU', determine_locale());
    }
}
