<?php

declare(strict_types=1);

namespace AAuth\Tests\I18n;

use AAuth\MagicLink\MagicLinkMailer;
use PHPUnit\Framework\TestCase;

final class MagicLinkMailerTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['aauth_test_site_locale'] = 'ru_RU';
        $GLOBALS['aauth_test_locale_stack'] = [];
        $GLOBALS['aauth_test_available_locales'] = ['en_US', 'ru_RU', 'zh_CN'];
        $GLOBALS['aauth_test_mail'] = [];
        $GLOBALS['aauth_test_filters'] = [];
        $GLOBALS['aauth_test_translations'] = [
            'ru_RU' => [
                'aauth' => [
                    'Your sign-in link' => 'Ссылка для входа',
                ],
            ],
            'zh_CN' => [
                'aauth' => [
                    'Your sign-in link' => '您的登录链接',
                ],
            ],
        ];
        unset($GLOBALS['aauth_test_wp_mail_throws'], $GLOBALS['aauth_test_wp_mail_result']);
    }

    protected function tearDown(): void
    {
        $GLOBALS['aauth_test_site_locale'] = 'en_US';
        $GLOBALS['aauth_test_locale_stack'] = [];
        $GLOBALS['aauth_test_available_locales'] = ['en_US'];
        $GLOBALS['aauth_test_mail'] = [];
        $GLOBALS['aauth_test_filters'] = [];
        $GLOBALS['aauth_test_translations'] = [];
        unset($GLOBALS['aauth_test_wp_mail_throws'], $GLOBALS['aauth_test_wp_mail_result']);
    }

    public function testBuildsSubjectAndBodyInRecipientLocaleAndRunsFiltersThere(): void
    {
        $user = new \WP_User(['user_email' => 'user@example.test', 'locale' => 'zh_CN']);
        $seenLocales = [];

        $GLOBALS['aauth_test_filters']['aauth/magic_link/email_subject'][] = static function (string $subject) use (&$seenLocales): string {
            $seenLocales[] = determine_locale();

            return $subject . '!';
        };
        $GLOBALS['aauth_test_filters']['aauth/magic_link/email_body'][] = static function (string $body) use (&$seenLocales): string {
            $seenLocales[] = determine_locale();

            return $body . "\n--";
        };

        $result = (new MagicLinkMailer())->send($user, 'https://example.test/callback?token=abc');

        self::assertTrue($result);
        self::assertSame(['zh_CN', 'zh_CN'], $seenLocales);
        self::assertSame('ru_RU', determine_locale());
        self::assertCount(1, $GLOBALS['aauth_test_mail']);
        self::assertSame('您的登录链接!', $GLOBALS['aauth_test_mail'][0]['subject']);
        self::assertStringContainsString('https://example.test/callback?token=abc', $GLOBALS['aauth_test_mail'][0]['message']);
        self::assertStringEndsWith("\n--", $GLOBALS['aauth_test_mail'][0]['message']);
        self::assertSame('zh_CN', $GLOBALS['aauth_test_mail'][0]['locale']);
    }

    public function testRestoresLocaleWhenMailTransportThrows(): void
    {
        $user = new \WP_User(['user_email' => 'user@example.test', 'locale' => 'zh_CN']);
        $GLOBALS['aauth_test_wp_mail_throws'] = true;

        try {
            (new MagicLinkMailer())->send($user, 'https://example.test/callback?token=abc');
            self::fail('Expected exception was not thrown.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Mail transport failed.', $exception->getMessage());
        }

        self::assertSame('ru_RU', determine_locale());
    }

    public function testUnsupportedRecipientLocaleUsesEnglishFallback(): void
    {
        $user = new \WP_User(['user_email' => 'user@example.test', 'locale' => 'de_DE']);
        $GLOBALS['aauth_test_translations']['en_US'] = [
            'aauth' => ['Your sign-in link' => 'English baseline'],
        ];

        self::assertTrue((new MagicLinkMailer())->send($user, 'https://example.test/callback?token=abc'));
        self::assertSame('English baseline', $GLOBALS['aauth_test_mail'][0]['subject']);
        self::assertSame('ru_RU', determine_locale());
    }
}
