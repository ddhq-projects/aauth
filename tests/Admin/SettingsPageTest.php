<?php

declare(strict_types=1);

namespace AAuth\Tests\Admin;

use AAuth\Admin\SettingsPage;
use AAuth\Config\Config;
use AAuth\Social\ProviderRegistry;
use AAuth\Social\Providers\Hybrid\AppleDriver;
use AAuth\Social\Providers\Hybrid\GoogleDriver;
use AAuth\Social\Providers\Hybrid\WeChatDriver;
use AAuth\Social\Providers\HybridOAuthProvider;
use AAuth\Social\Providers\OpenIdProvider;
use AAuth\Social\Providers\YandexProvider;
use AAuth\Support\AuditLog;
use PHPUnit\Framework\TestCase;

final class SettingsPageTest extends TestCase
{
    /** @var list<string> */
    private const ENV_KEYS = [
        'AAUTH_ENABLED',
        'AAUTH_GOOGLE_ENABLED',
        'AAUTH_GOOGLE_CLIENT_ID',
        'AAUTH_GOOGLE_CLIENT_SECRET',
        'AAUTH_YANDEX_ENABLED',
        'AAUTH_YANDEX_CLIENT_ID',
        'AAUTH_YANDEX_CLIENT_SECRET',
    ];

    protected function setUp(): void
    {
        $GLOBALS['aauth_test_options'] = [];
        $_POST = [];
        $_GET = [];
        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';

            /**
             * @param array<string, mixed> $data
             * @param list<string>|null $formats
             */
            public function insert(string $table, array $data, ?array $formats = null): int|false
            {
                return 1;
            }
        };
    }

    protected function tearDown(): void
    {
        $GLOBALS['aauth_test_options'] = [];
        $_POST = [];
        $_GET = [];

        foreach (self::ENV_KEYS as $key) {
            putenv($key);
        }
    }

    public function testSavingOneProviderSectionPreservesOtherProvidersAndTabs(): void
    {
        update_option('aauth_settings', [
            'AAUTH_ACCESS_TTL' => 3600,
            'AAUTH_MAGIC_LINK_ENABLED' => true,
            'AAUTH_GOOGLE_ENABLED' => true,
            'AAUTH_GOOGLE_CLIENT_ID' => 'google-id',
            'AAUTH_GOOGLE_CLIENT_SECRET' => 'google-secret',
            'AAUTH_YANDEX_ENABLED' => false,
        ]);
        $_POST = ['aauth_settings_form' => 'provider_yandex'];

        $page = $this->page();
        $result = $page->sanitizeSettings([
            'AAUTH_YANDEX_ENABLED' => '1',
            'AAUTH_YANDEX_CLIENT_ID' => 'yandex-id',
            'AAUTH_YANDEX_CLIENT_SECRET' => 'yandex-secret',
            'AAUTH_YANDEX_SCOPE' => 'login:email login:info',
        ]);

        self::assertTrue($result['AAUTH_MAGIC_LINK_ENABLED']);
        self::assertSame(3600, $result['AAUTH_ACCESS_TTL']);
        self::assertTrue($result['AAUTH_GOOGLE_ENABLED']);
        self::assertSame('google-id', $result['AAUTH_GOOGLE_CLIENT_ID']);
        self::assertSame('google-secret', $result['AAUTH_GOOGLE_CLIENT_SECRET']);
        self::assertTrue($result['AAUTH_YANDEX_ENABLED']);
        self::assertSame('yandex-id', $result['AAUTH_YANDEX_CLIENT_ID']);
        self::assertSame('yandex-secret', $result['AAUTH_YANDEX_CLIENT_SECRET']);
        self::assertSame('login:email login:info', $result['AAUTH_YANDEX_SCOPE']);
    }


    public function testSecretIsKeptWhenFieldIsEmptyAndReplacedWhenNewValueIsSubmitted(): void
    {
        update_option('aauth_settings', [
            'AAUTH_GOOGLE_ENABLED' => true,
            'AAUTH_GOOGLE_CLIENT_ID' => 'google-id',
            'AAUTH_GOOGLE_CLIENT_SECRET' => 'old-secret',
        ]);
        $_POST = ['aauth_settings_form' => 'provider_google'];

        $page = $this->page();
        $kept = $page->sanitizeSettings([
            'AAUTH_GOOGLE_ENABLED' => '1',
            'AAUTH_GOOGLE_CLIENT_ID' => 'google-id',
            'AAUTH_GOOGLE_CLIENT_SECRET' => '',
        ]);
        self::assertSame('old-secret', $kept['AAUTH_GOOGLE_CLIENT_SECRET']);

        $replaced = $page->sanitizeSettings([
            'AAUTH_GOOGLE_ENABLED' => '1',
            'AAUTH_GOOGLE_CLIENT_ID' => 'google-id',
            'AAUTH_GOOGLE_CLIENT_SECRET' => 'new-secret',
        ]);
        self::assertSame('new-secret', $replaced['AAUTH_GOOGLE_CLIENT_SECRET']);
    }

    public function testSecretIsDeletedOnlyByExplicitAction(): void
    {
        update_option('aauth_settings', [
            'AAUTH_YANDEX_ENABLED' => true,
            'AAUTH_YANDEX_CLIENT_ID' => 'yandex-id',
            'AAUTH_YANDEX_CLIENT_SECRET' => 'stored-secret',
        ]);
        $_POST = [
            'aauth_settings_form' => 'provider_yandex',
            'aauth_clear_secret' => ['AAUTH_YANDEX_CLIENT_SECRET' => '1'],
        ];

        $result = $this->page()->sanitizeSettings([
            'AAUTH_YANDEX_ENABLED' => '1',
            'AAUTH_YANDEX_CLIENT_ID' => 'yandex-id',
            'AAUTH_YANDEX_CLIENT_SECRET' => '',
        ]);

        self::assertArrayNotHasKey('AAUTH_YANDEX_CLIENT_SECRET', $result);
        self::assertSame('yandex-id', $result['AAUTH_YANDEX_CLIENT_ID']);
    }

    public function testExternalConfigurationLocksFieldsAndBlocksSecretChanges(): void
    {
        putenv('AAUTH_GOOGLE_CLIENT_ID=env-client-id');
        putenv('AAUTH_GOOGLE_CLIENT_SECRET=env-secret');
        update_option('aauth_settings', [
            'AAUTH_GOOGLE_ENABLED' => true,
            'AAUTH_GOOGLE_CLIENT_ID' => 'admin-client-id',
            'AAUTH_GOOGLE_CLIENT_SECRET' => 'admin-secret',
        ]);
        $_POST = [
            'aauth_settings_form' => 'provider_google',
            'aauth_clear_secret' => ['AAUTH_GOOGLE_CLIENT_SECRET' => '1'],
        ];

        $result = $this->page()->sanitizeSettings([
            'AAUTH_GOOGLE_ENABLED' => '1',
            'AAUTH_GOOGLE_CLIENT_ID' => 'changed-id',
            'AAUTH_GOOGLE_CLIENT_SECRET' => 'changed-secret',
        ]);

        self::assertSame('admin-client-id', $result['AAUTH_GOOGLE_CLIENT_ID']);
        self::assertSame('admin-secret', $result['AAUTH_GOOGLE_CLIENT_SECRET']);
    }

    public function testOverviewTabRendersModesAndIdpTabIsHiddenUntilEnabled(): void
    {
        $_GET = ['tab' => 'overview'];
        $html = $this->renderPage();

        self::assertStringContainsString('name="aauth_settings[AAUTH_ENABLED]"', $html);
        self::assertStringContainsString('name="aauth_settings[AAUTH_MODE_IDP]"', $html);
        self::assertStringContainsString('Enable server authentication (IdP) mode and show the IdP tab.', $html);
        self::assertStringNotContainsString('not implemented yet', $html);
        self::assertStringNotContainsString('planned for a future version', $html);
        self::assertStringNotContainsString('tab=idp', $html);
        self::assertStringNotContainsString('wordpress.org/plugins/openid-connect-server/', $html);
        self::assertStringContainsString('Quick actions', $html);
        self::assertStringNotContainsString('Quick start', $html);
        self::assertStringNotContainsString('/wp-json/aauth/v1/token', $html);
        self::assertStringContainsString('What it is and what to do next', $html);
        self::assertStringContainsString('Open Site Health', $html);
        self::assertStringContainsString('site-health.php?tab=debug#health-check-section-aauth', $html);
        self::assertStringContainsString('tab=connections', $html);
        self::assertStringContainsString('tab=magic', $html);
        self::assertStringNotContainsString('Health check', $html);
        self::assertStringNotContainsString('Key material is ready.', $html);
        self::assertStringContainsString('id="aauth-addons"', $html);
        self::assertStringContainsString('AAuth JWT', $html);
        self::assertStringContainsString('AAuth VK', $html);
        self::assertStringContainsString('AAuth Sber', $html);
        self::assertStringNotContainsString('wpcraft.ru/aauth/addons/', $html);
        self::assertStringContainsString('Not available for installation', $html);
        self::assertStringContainsString('https://github.com/ddhq-projects/aauth/releases', $html);
        self::assertStringContainsString('The official AAuth DID is not configured', $html);
        self::assertStringContainsString('<th scope="col">Addon</th>', $html);
        self::assertStringContainsString('<th scope="col">Description</th>', $html);
        self::assertGreaterThan(strpos($html, 'id="aauth-modes"'), strpos($html, 'id="aauth-addons"'));
        self::assertGreaterThan(strpos($html, 'id="aauth-quick-start"'), strpos($html, 'id="aauth-addons"'));
        self::assertLessThan(strpos($html, 'id="aauth-hero-title"'), strpos($html, 'id="aauth-modes"'));
    }

    public function testIdpTabAppearsOnlyWhenModeEnabledAndShowsRecommendations(): void
    {
        update_option('aauth_settings', ['AAUTH_MODE_IDP' => true]);

        $_GET = ['tab' => 'overview'];
        $overview = $this->renderPage();
        self::assertStringContainsString('tab=idp', $overview);
        self::assertStringContainsString('>IdP<', $overview);
        self::assertStringContainsString('Open the IdP tab', $overview);

        $_GET = ['tab' => 'idp'];
        $html = $this->renderPage();
        self::assertStringContainsString('nav-tab nav-tab-active', $html);
        self::assertStringContainsString('tab=idp', $html);
        self::assertStringContainsString('OpenID Connect Server', $html);
        self::assertStringContainsString('wordpress.org/plugins/openid-connect-server/', $html);
        self::assertStringContainsString('wp plugin install openid-connect-server --activate', $html);
        self::assertStringContainsString('OAuth 1.0a Server', $html);
        self::assertStringContainsString('wordpress.org/plugins/rest-api-oauth1/', $html);
        self::assertStringContainsString('wp plugin install rest-api-oauth1 --activate', $html);
        self::assertStringContainsString('JSON Web Tokens', $html);
        self::assertStringContainsString('jwt-authentication-for-wp-rest-api', $html);
        self::assertStringContainsString('Basic Authentication', $html);
        self::assertStringContainsString('https://github.com/WP-API/Basic-Auth', $html);
        self::assertStringContainsString('rest-api/using-the-rest-api/authentication/#authentication-plugins', $html);
        self::assertStringContainsString('Ready-made plugins that add server authentication', $html);
        self::assertStringContainsString('AAuth JWT — in development', $html);
        self::assertStringContainsString('https://wpcraft.ru/aauth/server-auth/', $html);
    }

    public function testConnectionsTabRendersProviderSectionsCallbacksAndNoSecretValues(): void
    {
        update_option('aauth_settings', [
            'AAUTH_ENABLED' => true,
            'AAUTH_GOOGLE_ENABLED' => true,
            'AAUTH_GOOGLE_CLIENT_ID' => 'google-id',
            'AAUTH_GOOGLE_CLIENT_SECRET' => 'very-private-secret',
            'AAUTH_YANDEX_ENABLED' => true,
        ]);
        $_GET = ['tab' => 'connections'];

        $html = $this->renderPage();

        self::assertStringContainsString('Connections', $html);
        self::assertStringNotContainsString('name="aauth_settings[AAUTH_ENABLED]"', $html);
        self::assertStringNotContainsString('name="aauth_settings[AAUTH_MODE_IDP]"', $html);
        self::assertStringNotContainsString('wordpress.org/plugins/openid-connect-server/', $html);
        self::assertStringNotContainsString('rest-api/using-the-rest-api/authentication/#authentication-plugins', $html);
        self::assertStringNotContainsString('https://wpcraft.ru/aauth/server-auth/', $html);
        self::assertStringContainsString('name="aauth_settings[AAUTH_AUTO_WP_LOGIN]"', $html);
        self::assertStringContainsString('name="aauth_settings[AAUTH_REGISTER_ALLOW]"', $html);
        self::assertStringContainsString('name="aauth_settings[AAUTH_REGISTER_ROLE]"', $html);
        self::assertStringContainsString('http://example.test/wp-admin/options-general.php', $html);
        self::assertStringNotContainsString('name="aauth_settings[AAUTH_RATE_LIMIT]"', $html);
        self::assertStringContainsString('name="aauth_settings[AAUTH_AUTO_WC_LOGIN]"', $html);
        self::assertStringContainsString('name="aauth_settings[AAUTH_AUTO_WC_ACCOUNT]"', $html);
        self::assertStringNotContainsString('name="aauth_settings[AAUTH_ALLOWED_REDIRECTS]"', $html);
        self::assertStringContainsString('id="aauth-provider-google" class="aauth-provider-section" data-aauth-provider="google"', $html);
        self::assertStringContainsString('id="aauth-provider-yandex" class="aauth-provider-section" data-aauth-provider="yandex"', $html);
        self::assertStringContainsString('<summary class="aauth-provider-summary">', $html);
        self::assertStringContainsString('aauth-provider-instructions', $html);
        self::assertStringContainsString('https://console.cloud.google.com/apis/credentials', $html);
        self::assertStringContainsString('https://oauth.yandex.ru/', $html);
        self::assertStringContainsString('value="provider_google"', $html);
        self::assertStringContainsString('http://example.test/wp-json/aauth/v1/google/callback', $html);
        self::assertStringContainsString('aauth-status-configured', $html);
        self::assertStringContainsString('aauth-status-not-configured', $html);
        self::assertStringContainsString('Delete the stored secret on save', $html);
        self::assertStringNotContainsString('very-private-secret', $html);
        self::assertStringContainsString('placeholder="Stored (not shown)"', $html);
        self::assertStringContainsString('name="aauth_settings[AAUTH_APPLE_TEAM_ID]"', $html);
        self::assertStringContainsString('name="aauth_settings[AAUTH_OPENID_IDENTIFIER]"', $html);
        self::assertStringContainsString('name="aauth_settings[AAUTH_WECHAT_CLIENT_ID]"', $html);
        self::assertStringContainsString('<textarea id="AAUTH_APPLE_KEY_CONTENT"', $html);
        $yandex = substr($html, strpos($html, 'data-aauth-provider="yandex"'));
        self::assertLessThan(
            strpos($yandex, 'Callback URI'),
            strpos($yandex, 'Enable provider'),
            'Enable provider must be above the other provider fields.'
        );
        preg_match_all('/data-aauth-provider="([^"]+)"/', $html, $matches);
        self::assertSame(['openid', 'google', 'apple', 'wechat', 'yandex'], $matches[1]);
    }


    public function testAuthClientModeIsEnabledByDefaultAndInverseCheckboxIsUnchecked(): void
    {
        $_GET = ['tab' => 'overview'];
        $html = $this->renderPage();

        self::assertTrue((bool) (new Config())->get('AAUTH_ENABLED'));
        self::assertMatchesRegularExpression(
            '/name="aauth_settings\[AAUTH_ENABLED\]" type="checkbox" value="0"\s*>/',
            $html
        );

        $page = $this->page();
        $_POST = ['aauth_settings_form' => 'modes'];
        $enabled = $page->sanitizeSettings([
            'AAUTH_ENABLED' => '1',
        ]);
        self::assertTrue($enabled['AAUTH_ENABLED']);

        $disabled = $page->sanitizeSettings([
            'AAUTH_ENABLED' => '0',
        ]);
        self::assertFalse($disabled['AAUTH_ENABLED']);
    }

    public function testInverseCheckboxesSaveDisabledStateAndModesSectionIsIsolated(): void
    {
        update_option('aauth_settings', ['AAUTH_ENABLED' => true]);
        $page = $this->page();
        $_POST = ['aauth_settings_form' => 'connections'];
        $connections = $page->sanitizeSettings([
            'AAUTH_AUTO_WP_LOGIN' => '1',
            'AAUTH_AUTO_WC_LOGIN' => '1',
            'AAUTH_AUTO_WC_ACCOUNT' => '1',
        ]);
        self::assertTrue($connections['AAUTH_ENABLED']);
        self::assertTrue($connections['AAUTH_AUTO_WP_LOGIN']);

        $_POST = ['aauth_settings_form' => 'modes'];
        $modes = $page->sanitizeSettings([
            'AAUTH_ENABLED' => '0',
            'AAUTH_MODE_IDP' => '1',
        ]);
        self::assertFalse($modes['AAUTH_ENABLED']);
        self::assertTrue($modes['AAUTH_MODE_IDP']);
    }

    public function testAdditionalTabRendersSocialRateLimitWithExplanation(): void
    {
        $_GET = ['tab' => 'additional'];

        $html = $this->renderPage();

        self::assertStringContainsString('tab=additional', $html);
        self::assertStringContainsString('name="aauth_settings[AAUTH_RATE_LIMIT]"', $html);
        self::assertStringContainsString('value="additional"', $html);
        self::assertStringContainsString('Social login rate limit', $html);
        self::assertStringContainsString('Format: attempts/window-seconds, for example 30/60 = 30 requests per 60 seconds.', $html);
        self::assertStringContainsString('Limits social login REST requests (start, callback, exchange) per IP address', $html);
        self::assertStringContainsString('temporarily blocked with HTTP 429 until retry_after', $html);
        self::assertStringNotContainsString('name="aauth_settings[AAUTH_JWT_ALGORITHM]"', $html);
    }

    public function testSavingAdditionalSectionUpdatesRateLimitAndPreservesOtherSettings(): void
    {
        update_option('aauth_settings', [
            'AAUTH_ENABLED' => true,
            'AAUTH_GOOGLE_ENABLED' => true,
            'AAUTH_RATE_LIMIT' => '30/60',
        ]);
        $_POST = ['aauth_settings_form' => 'additional'];

        $result = $this->page()->sanitizeSettings([
            'AAUTH_RATE_LIMIT' => '10/30',
        ]);

        self::assertSame('10/30', $result['AAUTH_RATE_LIMIT']);
        self::assertTrue($result['AAUTH_ENABLED']);
        self::assertTrue($result['AAUTH_GOOGLE_ENABLED']);
    }

    public function testLegacyTokensTabFallsBackToOverview(): void
    {
        $_GET = ['tab' => 'tokens'];

        $html = $this->renderPage();

        self::assertStringContainsString('Basic settings', $html);
        self::assertStringContainsString('nav-tab nav-tab-active" href="http://example.test/wp-admin/options-general.php?page=aauth&amp;tab=overview"', $html);
    }

    public function testMagicLinkTabContainsMagicLinkSettings(): void
    {
        $_GET = ['tab' => 'magic'];

        $html = $this->renderPage();

        self::assertStringContainsString('name="aauth_settings[AAUTH_MAGIC_LINK_ENABLED]"', $html);
        self::assertStringContainsString('name="aauth_settings[AAUTH_MAGIC_LINK_TTL]"', $html);
        self::assertStringContainsString('Magic link', $html);
    }

    public function testConnectionsTabDisablesFieldsFromEnvironmentAndHidesExternalSecret(): void
    {
        putenv('AAUTH_GOOGLE_CLIENT_ID=env-client-id');
        putenv('AAUTH_GOOGLE_CLIENT_SECRET=env-secret');
        update_option('aauth_settings', [
            'AAUTH_GOOGLE_ENABLED' => true,
        ]);
        $_GET = ['tab' => 'connections'];

        $html = $this->renderPage();

        self::assertStringContainsString('Set in .env', $html);
        self::assertStringContainsString('value="env-client-id"', $html);
        self::assertStringNotContainsString('env-secret', $html);
        self::assertStringNotContainsString('name="aauth_clear_secret[AAUTH_GOOGLE_CLIENT_SECRET]"', $html);
        self::assertMatchesRegularExpression('/id="AAUTH_GOOGLE_CLIENT_ID"[^>]*disabled=/', $html);
        self::assertMatchesRegularExpression('/id="AAUTH_GOOGLE_CLIENT_SECRET"[^>]*disabled=/', $html);
    }

    public function testPluginActionLinksIncludeSettingsLinkFirst(): void
    {
        $links = $this->page()->addPluginActionLinks(['deactivate' => '<a href="deactivate">Deactivate</a>']);

        self::assertSame(['settings', 'deactivate'], array_keys($links));
        self::assertStringContainsString('options-general.php?page=aauth', $links['settings']);
        self::assertStringContainsString('>Settings</a>', $links['settings']);
    }

    private function page(): SettingsPage
    {
        $config = new Config();

        return new SettingsPage($config, new AuditLog(), null);
    }

    private function renderPage(): string
    {
        $config = new Config();
        $providers = new ProviderRegistry();
        $providers->register(new HybridOAuthProvider('google', 'Google', GoogleDriver::class, $config));
        $providers->register(new YandexProvider($config));
        $providers->register(new HybridOAuthProvider('apple', 'Apple', AppleDriver::class, $config, [
            'TEAM_ID' => 'team_id',
            'KEY_ID' => 'key_id',
            'KEY_CONTENT' => 'key_content',
        ], false));
        $providers->register(new OpenIdProvider($config));
        $providers->register(new HybridOAuthProvider('wechat', 'WeChat', WeChatDriver::class, $config));
        $page = new SettingsPage($config, new AuditLog(), $providers);

        ob_start();
        $page->render();

        return (string) ob_get_clean();
    }
}
