<?php

declare(strict_types=1);

namespace AAuth;

use AAuth\Admin\SettingsPage;
use AAuth\Admin\SiteHealth;
use AAuth\Config\Config;
use AAuth\Config\SettingsMigration;
use AAuth\Database\Installer;
use AAuth\MagicLink\MagicLinkStore;
use AAuth\Social\AccountResolver;
use AAuth\Social\FlowStore;
use AAuth\Social\IdentityStore;
use AAuth\Social\LoginCompletion;
use AAuth\Social\ProviderRegistry;
use AAuth\Social\SocialModule;
use AAuth\Social\WordPressUserGateway;
use AAuth\Support\AuditLog;

final class Plugin
{
    private static ?self $instance = null;

    private Config $config;
    private Installer $installer;
    private AuditLog $audit;
    private MagicLinkStore $magicLinks;
    private LoginCompletion $completion;
    private SocialModule $social;
    private IdentityStore $identities;
    private FlowStore $flows;
    private ProviderRegistry $providers;

    private function __construct()
    {
        $this->config = new Config();
        $this->installer = new Installer();
        $this->audit = new AuditLog();
        $this->magicLinks = new MagicLinkStore($this->config);
        $this->completion = new LoginCompletion($this->audit);
        $this->identities = new IdentityStore();
        $this->flows = new FlowStore();
        $this->providers = new ProviderRegistry();
        $users = new WordPressUserGateway($this->config);
        $this->social = new SocialModule(
            $this->config,
            $this->providers,
            $this->flows,
            $this->identities,
            new AccountResolver($this->identities, $users),
            $this->completion,
            $users,
            $this->audit
        );
    }

    public static function boot(): void
    {
        if (self::$instance instanceof self) {
            return;
        }

        self::$instance = new self();
        self::$instance->register();
    }

    public static function activate(): void
    {
        self::assertRequirements();

        $plugin = new self();
        $plugin->installer->install();

        if (! wp_next_scheduled('aauth_cleanup_expired_records')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'aauth_cleanup_expired_records');
        }
    }

    public static function deactivate(): void
    {
        $timestamp = wp_next_scheduled('aauth_cleanup_expired_records');

        if ($timestamp) {
            wp_unschedule_event($timestamp, 'aauth_cleanup_expired_records');
        }
    }

    public static function instance(): self
    {
        self::boot();

        return self::$instance;
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function audit(): AuditLog
    {
        return $this->audit;
    }

    public function magicLinks(): MagicLinkStore
    {
        return $this->magicLinks;
    }

    public function completion(): LoginCompletion
    {
        return $this->completion;
    }

    public function identities(): IdentityStore
    {
        return $this->identities;
    }

    public function flows(): FlowStore
    {
        return $this->flows;
    }

    public function providers(): ProviderRegistry
    {
        return $this->providers;
    }

    private function register(): void
    {
        \AAuth\I18n\Textdomain::register();
        $this->installer->maybeUpgrade();
        if (! wp_next_scheduled('aauth_cleanup_expired_records')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'aauth_cleanup_expired_records');
        }
        SettingsMigration::migrate();

        add_action('aauth_cleanup_expired_records', [$this->magicLinks, 'cleanup']);
        add_action('aauth_cleanup_expired_records', [$this->audit, 'cleanup']);
        $this->social->register();
        (new SiteHealth($this->config))->register();
        if (is_admin()) {
            (new SettingsPage($this->config, $this->audit, $this->providers))->register();
        }
        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('aauth social', new Cli\SocialCommands($this));
            if ($this->config->get('AAUTH_MAGIC_LINK_ENABLED')) {
                \WP_CLI::add_command('aauth magic-link', new Cli\MagicLinkCommands($this));
            }
        }
    }

    private static function assertRequirements(): void
    {
        global $wp_version;

        $errors = [];

        if (version_compare(PHP_VERSION, '8.2', '<')) {
            $errors[] = esc_html__('aauth requires PHP 8.2 or newer.', 'aauth');
        }

        if (version_compare((string) $wp_version, '6.4', '<')) {
            $errors[] = esc_html__('aauth requires WordPress 6.4 or newer.', 'aauth');
        }

        if (! extension_loaded('openssl')) {
            $errors[] = esc_html__('aauth requires the OpenSSL PHP extension.', 'aauth');
        }

        if ($errors === []) {
            return;
        }

        deactivate_plugins(plugin_basename(AAUTH_FILE));

        wp_die(
            wp_kses_post(implode('<br>', $errors)),
            esc_html__('Plugin activation failed', 'aauth'),
            ['back_link' => true]
        );
    }
}
