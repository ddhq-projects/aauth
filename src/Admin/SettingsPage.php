<?php

declare(strict_types=1);

namespace AAuth\Admin;

use AAuth\Config\Config;
use AAuth\Config\Schema;
use AAuth\Social\ProviderRegistry;
use AAuth\Support\AuditLog;
use RuntimeException;

final class SettingsPage
{
    /** @var array<string, list<string>> */
    private const SETTING_GROUPS = [
        'magic' => [
            'AAUTH_MAGIC_LINK_ENABLED', 'AAUTH_MAGIC_LINK_TTL', 'AAUTH_MAGIC_LINK_COOLDOWN',
            'AAUTH_MAGIC_LINK_RATE_LIMIT', 'AAUTH_MAGIC_LINK_REDIRECT_URL',
            'AAUTH_MAGIC_LINK_ALLOWED_REDIRECTS', 'AAUTH_MAGIC_LINK_REGISTER',
        ],
        'modes' => [
            'AAUTH_ENABLED', 'AAUTH_MODE_IDP',
        ],
        'connections' => [
            'AAUTH_AUTO_WP_LOGIN',
            'AAUTH_AUTO_WC_LOGIN',
            'AAUTH_AUTO_WC_ACCOUNT',
            'AAUTH_SOCIAL_REGISTER_ALLOW',
            'AAUTH_SOCIAL_REGISTER_ROLE',
        ],
        'additional' => [
            'AAUTH_RATE_LIMIT',
        ],
    ];

    public function __construct(
        private Config $config,
        private AuditLog $audit,
        private ?ProviderRegistry $providers = null
    ) {
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addPage']);
        add_action('admin_init', [$this, 'registerSettings']);
        add_filter('plugin_action_links_' . plugin_basename(AAUTH_FILE), [$this, 'addPluginActionLinks']);
    }

    /**
     * @param array<string, string> $links
     * @return array<string, string>
     */
    public function addPluginActionLinks(array $links): array
    {
        $settings = sprintf(
            '<a href="%s">%s</a>',
            esc_url(admin_url('options-general.php?page=aauth')),
            esc_html__('Settings', 'aauth')
        );

        return ['settings' => $settings] + $links;
    }

    public function addPage(): void
    {
        add_options_page(
            __('AAuth', 'aauth'),
            __('AAuth', 'aauth'),
            'manage_options',
            'aauth',
            [$this, 'render']
        );
    }

    public function registerSettings(): void
    {
        register_setting('aauth_settings', 'aauth_settings', [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitizeSettings'],
            'default' => [],
        ]);
    }

    /**
     * @param mixed $settings
     * @return array<string, mixed>
     */
    public function sanitizeSettings(mixed $settings): array
    {
        $settings = is_array($settings) ? $settings : [];
        $previous = get_option('aauth_settings', []);
        $previous = is_array($previous) ? $previous : [];
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- options.php verifies the settings form nonce; values are matched against schema keys.
        $group = isset($_POST['aauth_settings_form']) ? sanitize_key(wp_unslash($_POST['aauth_settings_form'])) : '';
        $clearSecrets = isset($_POST['aauth_clear_secret']) && is_array($_POST['aauth_clear_secret'])
            ? wp_unslash($_POST['aauth_clear_secret'])
            : [];
        // phpcs:enable
        $keys = $this->groupKeys($group);
        $sanitized = $previous;
        $changed = [];

        foreach ($keys as $key) {
            if (Schema::definition($key) === []) {
                continue;
            }

            if ($this->locked($key)) {
                continue;
            }

            if (Schema::definition($key)['type'] === 'bool') {
                $sanitized[$key] = array_key_exists($key, $settings)
                    ? (bool) Schema::cast($key, wp_unslash($settings[$key]))
                    : false;
                $changed[] = $key;
                continue;
            }

            if (! empty(Schema::definition($key)['secret'])) {
                if (array_key_exists($key, $clearSecrets) && (string) $clearSecrets[$key] === '1') {
                    unset($sanitized[$key]);
                    $changed[] = $key;
                    continue;
                }

                $submitted = array_key_exists($key, $settings) ? trim((string) wp_unslash($settings[$key])) : '';

                if ($submitted !== '' && $submitted !== '********') {
                    $sanitized[$key] = Schema::cast($key, $submitted);
                    $changed[] = $key;
                }

                continue;
            }

            if (array_key_exists($key, $settings)) {
                $sanitized[$key] = Schema::cast($key, wp_unslash($settings[$key]));
                $changed[] = $key;
            }
        }

        $this->config->forget();
        $this->audit->record('settings_changed', get_current_user_id(), [
            'keys' => array_values(array_unique($changed)),
            'form' => $group,
        ]);

        return $sanitized;
    }

    public function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'overview';
        $tab = $tab === 'magic-link' ? 'magic' : $tab;
        $tabs = [
            'overview' => __('Overview', 'aauth'),
        ];

        if ((bool) $this->config->get('AAUTH_MODE_IDP')) {
            $tabs['idp'] = __('IdP', 'aauth');
        }

        $tabs['connections'] = __('Connections', 'aauth');
        $tabs['magic'] = __('Magic link', 'aauth');
        $tabs['additional'] = __('Additional', 'aauth');

        if (! array_key_exists($tab, $tabs)) {
            $tab = 'overview';
        }

        ?>
        <div class="wrap">
            <h1><?php esc_html_e('AAuth', 'aauth'); ?></h1>
            <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('aauth settings', 'aauth'); ?>">
                <?php foreach ($tabs as $slug => $label) : ?>
                    <a class="nav-tab <?php echo $slug === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('tab', $slug, menu_page_url('aauth', false))); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php $this->notice(); ?>
            <?php if ($tab === 'overview') : ?>
                <?php $this->overview(); ?>
            <?php elseif ($tab === 'idp') : ?>
                <?php $this->idp(); ?>
            <?php elseif ($tab === 'connections') : ?>
                <?php $this->connections(); ?>
            <?php elseif ($tab === 'magic') : ?>
                <?php $this->magic(); ?>
            <?php else : ?>
                <?php $this->additional(); ?>
            <?php endif; ?>
        </div>
        <?php
    }

    private function overview(): void
    {
        $enabled = (bool) $this->config->get('AAUTH_ENABLED');
        $idpMode = (bool) $this->config->get('AAUTH_MODE_IDP');
        $magicEnabled = (bool) $this->config->get('AAUTH_MAGIC_LINK_ENABLED');
        $providers = $this->socialProviders();
        $providersTotal = count($providers);
        $providersConfigured = 0;

        foreach ($providers as $socialProvider) {
            $prefix = $this->providerPrefix((string) $socialProvider['id']);
            [$providerStatus] = $this->providerStatus($socialProvider, $prefix);

            if ($providerStatus === 'configured') {
                $providersConfigured++;
            }
        }

        $connectionsUrl = add_query_arg('tab', 'connections', menu_page_url('aauth', false));
        $magicUrl = add_query_arg('tab', 'magic', menu_page_url('aauth', false));
        $idpUrl = add_query_arg('tab', 'idp', menu_page_url('aauth', false));
        ?>
        <style>
            .aauth-overview { max-width: 1120px; }
            .aauth-hero-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin: 12px 0 24px; }
            .aauth-hero-grid .card { margin: 0; max-width: none; }
            .aauth-addons-scroll { max-width: 100%; overflow-x: auto; }
        </style>
        <div class="aauth-overview">
            <?php $this->modes(); ?>
            <div class="postbox">
                <div class="inside">
                    <h2 id="aauth-hero-title"><?php esc_html_e('Authentication built on your WordPress users', 'aauth'); ?></h2>
                    <p class="description"><?php esc_html_e('JWT tokens for the REST API, social login and magic-link sign-in — without a separate identity provider. Everything uses your existing WordPress accounts.', 'aauth'); ?></p>
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th scope="col"><?php esc_html_e('Status', 'aauth'); ?></th>
                                <th scope="col"><?php esc_html_e('Current state', 'aauth'); ?></th>
                                <th scope="col"><?php esc_html_e('Details', 'aauth'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><strong><?php esc_html_e('Auth Client mode', 'aauth'); ?></strong></td>
                                <td><?php echo $enabled ? esc_html__('Enabled', 'aauth') : esc_html__('Disabled', 'aauth'); ?></td>
                                <td><?php echo $enabled ? esc_html__('Social login is active.', 'aauth') : esc_html__('Social login is temporarily off.', 'aauth'); ?></td>
                            </tr>
                            <tr>
                                <td><strong><?php esc_html_e('Providers', 'aauth'); ?></strong></td>
                                <td><?php echo esc_html(sprintf(__('%1$d of %2$d configured', 'aauth'), $providersConfigured, $providersTotal)); ?></td>
                                <td><?php echo $providersConfigured > 0 ? esc_html__('At least one connection is ready.', 'aauth') : esc_html__('Connect a provider to offer social login.', 'aauth'); ?></td>
                            </tr>
                            <tr>
                                <td><strong><?php esc_html_e('Magic link', 'aauth'); ?></strong></td>
                                <td><?php echo $magicEnabled ? esc_html__('Enabled', 'aauth') : esc_html__('Disabled', 'aauth'); ?></td>
                                <td><?php echo $magicEnabled ? esc_html__('Passwordless email links are available.', 'aauth') : esc_html__('Enable it on the Magic link tab.', 'aauth'); ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <h2><?php esc_html_e('Quick actions', 'aauth'); ?></h2>
            <div class="aauth-hero-grid">
                <div class="card">
                    <h2><?php esc_html_e('Connections', 'aauth'); ?></h2>
                    <p><?php esc_html_e('Connect Google, Yandex, Apple, WeChat, OpenID and addon providers for social login.', 'aauth'); ?></p>
                    <p><strong><?php echo esc_html(sprintf(__('%1$d of %2$d configured', 'aauth'), $providersConfigured, $providersTotal)); ?></strong></p>
                    <p><a class="button button-primary" href="<?php echo esc_url($connectionsUrl); ?>"><?php esc_html_e('Manage connections', 'aauth'); ?></a></p>
                </div>
                <div class="card">
                    <h2><?php esc_html_e('Magic link', 'aauth'); ?></h2>
                    <p><?php esc_html_e('Let users sign in with a one-time link delivered by email.', 'aauth'); ?></p>
                    <p><strong><?php echo $magicEnabled ? esc_html__('Enabled', 'aauth') : esc_html__('Disabled', 'aauth'); ?></strong></p>
                    <p><a class="button" href="<?php echo esc_url($magicUrl); ?>"><?php esc_html_e('Configure magic link', 'aauth'); ?></a></p>
                </div>
                <div class="card">
                    <h2><?php esc_html_e('IdP / Server Auth', 'aauth'); ?></h2>
                    <p><?php esc_html_e('Recommended OIDC and JWT server plugins and the planned AAuth IdP mode.', 'aauth'); ?></p>
                    <p><strong><?php echo $idpMode ? esc_html__('Mode enabled', 'aauth') : esc_html__('Mode disabled', 'aauth'); ?></strong></p>
                    <p>
                        <?php if ($idpMode) : ?>
                            <a class="button" href="<?php echo esc_url($idpUrl); ?>"><?php esc_html_e('Open IdP tab', 'aauth'); ?></a>
                        <?php else : ?>
                            <a class="button" href="#aauth-modes"><?php esc_html_e('Enable in Basic settings', 'aauth'); ?></a>
                        <?php endif; ?>
                    </p>
                </div>
                <div class="card">
                    <h2><?php esc_html_e('Site Health', 'aauth'); ?></h2>
                    <p><?php esc_html_e('Key material, HTTPS, Authorization header and refresh-token rotation checks.', 'aauth'); ?></p>
                    <p><strong><?php esc_html_e('WordPress Site Health', 'aauth'); ?></strong></p>
                    <p><a class="button" href="<?php echo esc_url(admin_url('site-health.php?tab=debug#health-check-section-aauth')); ?>"><?php esc_html_e('Open Site Health', 'aauth'); ?></a></p>
                </div>
            </div>

            <?php $this->overviewGuide(); ?>
            <?php $this->addons(); ?>
        </div>
        <?php
    }

    private function modes(): void
    {
        $settings = get_option('aauth_settings', []);
        $settings = is_array($settings) ? $settings : [];
        ?>
        <h2 id="aauth-modes"><?php esc_html_e('Basic settings', 'aauth'); ?></h2>
        <p class="description"><?php esc_html_e('Basic switches for this site. Provider details are on the Connections tab, magic-link options are on the Magic link tab, and diagnostics live in WordPress Site Health.', 'aauth'); ?></p>
        <form action="options.php" method="post">
            <?php settings_fields('aauth_settings'); ?>
            <input type="hidden" name="aauth_settings_form" value="modes">
            <table class="form-table" role="presentation">
                <tbody>
                    <?php $this->inverseCheckboxField('AAUTH_ENABLED', __('Auth Client (default mode)', 'aauth'), $settings); ?>
                    <tr>
                        <th scope="row"></th>
                        <td>
                            <p class="description"><?php esc_html_e('Social login and provider connections are available in this mode. Check the box for a temporary disable without deactivating the plugin.', 'aauth'); ?></p>
                        </td>
                    </tr>
                    <?php $this->checkboxField('AAUTH_MODE_IDP', __('IdP / Server Auth', 'aauth'), $settings); ?>
                    <tr>
                        <th scope="row"></th>
                        <td>
                            <p class="description"><?php esc_html_e('Enable server authentication (IdP) mode and show the IdP tab.', 'aauth'); ?></p>
                            <?php if ((bool) $this->config->get('AAUTH_MODE_IDP')) : ?>
                                <p><a class="button" href="<?php echo esc_url(add_query_arg('tab', 'idp', menu_page_url('aauth', false))); ?>"><?php esc_html_e('Open the IdP tab', 'aauth'); ?></a></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                </tbody>
            </table>
            <?php submit_button(); ?>
        </form>
        <?php
    }

    private function overviewGuide(): void
    {
        ?>
        <h2 id="aauth-quick-start"><?php esc_html_e('What it is and what to do next', 'aauth'); ?></h2>
        <div class="postbox">
            <div class="inside">
                <p><?php esc_html_e('AAuth adds social OAuth login and magic-link sign-in on top of your existing WordPress users. JWT server settings — token lifetimes, CORS origins and RSA key rotation — are provided by the AAuth JWT addon or a dedicated JWT plugin.', 'aauth'); ?></p>
                <ol>
                    <li><?php esc_html_e('Keep Auth Client mode enabled under Basic settings when you use social login or magic links.', 'aauth'); ?></li>
                    <li><?php esc_html_e('Open Connections, add a provider Client ID and secret, copy its callback URI and register it in the provider console. The provider badge turns Configured when ready.', 'aauth'); ?></li>
                    <li><?php esc_html_e('Use the Magic link tab to turn on passwordless email sign-in and set its link lifetime and redirect options.', 'aauth'); ?></li>
                    <li><?php esc_html_e('Open WordPress Site Health (Tools → Site Health) to verify JWT key material, HTTPS, Authorization header handling and refresh-token rotation.', 'aauth'); ?></li>
                    <li><?php esc_html_e('Install addons below for extra providers (VK ID, Sber ID, GitHub) or JWT server settings (AAuth JWT).', 'aauth'); ?></li>
                </ol>
            </div>
        </div>

        <?php
    }

    private function addons(): void
    {
        $addons = $this->registeredAddons();

        if ($addons === []) {
            return;
        }
        ?>
        <h2 id="aauth-addons"><?php esc_html_e('Addons', 'aauth'); ?></h2>
        <p class="description"><?php esc_html_e('Optional AAuth plugins that add authentication providers or server features. Activate an addon plugin to use its settings here.', 'aauth'); ?></p>
        <div class="aauth-addons-scroll">
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e('Addon', 'aauth'); ?></th>
                        <th scope="col"><?php esc_html_e('Description', 'aauth'); ?></th>
                        <th scope="col"><?php esc_html_e('Status', 'aauth'); ?></th>
                        <th scope="col"><?php esc_html_e('Link', 'aauth'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($addons as $addon) : ?>
                        <tr>
                            <td><strong><?php echo esc_html($addon['label']); ?></strong></td>
                            <td><?php echo esc_html($addon['description']); ?></td>
                            <td><?php echo $addon['active'] ? esc_html__('Active', 'aauth') : esc_html__('Addon', 'aauth'); ?></td>
                            <td>
                                <a href="<?php echo esc_url($addon['url']); ?>" <?php echo $addon['external'] ? 'target="_blank" rel="noopener noreferrer"' : ''; ?>><?php echo esc_html($addon['link_label']); ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    /**
     * @return list<array{id: string, label: string, description: string, url: string, link_label: string, active: bool, external: bool}>
     */
    private function registeredAddons(): array
    {
        $addons = [
            'jwt' => [
            'AAUTH_JWT_ENABLED', 'AAUTH_RATE_LIMIT_REFRESH',
                'id' => 'jwt',
                'label' => __('AAuth JWT', 'aauth'),
                'description' => __('JWT lifetimes, CORS origins and RSA key rotation.', 'aauth'),
                'url' => 'https://wpcraft.ru/aauth/addons/jwt/',
                'link_label' => __('View addon', 'aauth'),
                'active' => false,
                'external' => true,
            ],
            'github' => [
                'id' => 'github',
                'label' => __('AAuth GitHub', 'aauth'),
                'description' => __('GitHub social login provider addon.', 'aauth'),
                'url' => 'https://wpcraft.ru/aauth/addons/github/',
                'link_label' => __('View addon', 'aauth'),
                'active' => false,
                'external' => true,
            ],
            'vk' => [
                'id' => 'vk',
                'label' => __('AAuth VK', 'aauth'),
                'description' => __('VK ID social login provider addon.', 'aauth'),
                'url' => 'https://wpcraft.ru/aauth/addons/vk/',
                'link_label' => __('View addon', 'aauth'),
                'active' => false,
                'external' => true,
            ],
            'sber' => [
                'id' => 'sber',
                'label' => __('AAuth Sber', 'aauth'),
                'description' => __('Sber ID social login provider addon.', 'aauth'),
                'url' => 'https://wpcraft.ru/aauth/addons/sber/',
                'link_label' => __('View addon', 'aauth'),
                'active' => false,
                'external' => true,
            ],
        ];

        /** @var mixed $filtered */
        $filtered = apply_filters('aauth/settings/addons', $addons);

        if (! is_array($filtered)) {
            $filtered = $addons;
        }

        $result = [];

        foreach ($filtered as $entry) {
            if (! is_array($entry) || ! isset($entry['id'], $entry['label'], $entry['description'], $entry['url'])) {
                continue;
            }

            $id = (string) $entry['id'];

            if ($id === '' || isset($result[$id])) {
                continue;
            }

            $result[$id] = [
                'id' => $id,
                'label' => (string) $entry['label'],
                'description' => (string) $entry['description'],
                'url' => (string) $entry['url'],
                'link_label' => isset($entry['link_label']) ? (string) $entry['link_label'] : __('View addon', 'aauth'),
                'active' => ! empty($entry['active']),
                'external' => ! isset($entry['external']) || (bool) $entry['external'],
            ];
        }

        return array_values($result);
    }

    private function connections(): void
    {
        $settings = get_option('aauth_settings', []);
        $settings = is_array($settings) ? $settings : [];
        ?>
        <style>
            .aauth-provider-status { display: inline-block; margin-left: 8px; padding: 2px 8px; border-radius: 10px; background: #f0f0f1; color: #50575e; font-size: 12px; font-weight: 600; vertical-align: middle; }
            .aauth-status-configured { background: #edfaef; color: #007017; }
            .aauth-status-not-configured { background: #fcf9e8; color: #996800; }
            .aauth-provider-instructions { max-width: 780px; margin: 8px 0 16px; }
            .aauth-provider-instructions ol { margin: 0; padding-left: 20px; list-style: decimal; }
            .aauth-provider-instructions li { margin: 4px 0; }
            .aauth-provider-section > summary { cursor: pointer; font-size: 16px; font-weight: 600; padding: 8px 0; }
            .aauth-provider-section[open] > summary { margin-bottom: 8px; }
        </style>
        <h2><?php esc_html_e('Social login', 'aauth'); ?></h2>
        <form action="options.php" method="post">
            <?php settings_fields('aauth_settings'); ?>
            <input type="hidden" name="aauth_settings_form" value="connections">
            <table class="form-table" role="presentation">
                <tbody>
                    <?php $this->checkboxField('AAUTH_AUTO_WP_LOGIN', __('Auto-add buttons to the WordPress login form', 'aauth'), $settings); ?>
                    <?php $this->checkboxField('AAUTH_AUTO_WC_LOGIN', __('Auto-add buttons to the WooCommerce login form', 'aauth'), $settings); ?>
                    <?php $this->checkboxField('AAUTH_AUTO_WC_ACCOUNT', __('Auto-add provider connections to the WooCommerce account', 'aauth'), $settings); ?>
                    <?php $this->checkboxField('AAUTH_SOCIAL_REGISTER_ALLOW', __('Allow social registration even when WordPress registration is disabled', 'aauth'), $settings); ?>
                    <tr>
                        <th scope="row"><label for="AAUTH_SOCIAL_REGISTER_ROLE"><?php esc_html_e('Role for new social accounts', 'aauth'); ?></label></th>
                        <td>
                            <?php $roleValue = (string) $this->config->get('AAUTH_SOCIAL_REGISTER_ROLE'); ?>
                            <select id="AAUTH_SOCIAL_REGISTER_ROLE" name="aauth_settings[AAUTH_SOCIAL_REGISTER_ROLE]" <?php disabled($this->locked('AAUTH_SOCIAL_REGISTER_ROLE')); ?>>
                                <?php foreach ($this->roleChoices() as $roleKey => $roleLabel) : ?>
                                    <option value="<?php echo esc_attr($roleKey); ?>" <?php selected($roleValue, $roleKey); ?>><?php echo esc_html($roleLabel); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e('Applied to users created by social login. Leave on the WordPress default role unless you need a separate role.', 'aauth'); ?></p>
                            <?php $this->source('AAUTH_SOCIAL_REGISTER_ROLE'); ?>
                        </td>
                    </tr>
                    <?php if (! (bool) get_option('users_can_register') && ! (bool) $this->config->get('AAUTH_SOCIAL_REGISTER_ALLOW')) : ?>
                        <tr>
                            <th scope="row"></th>
                            <td>
                                <div class="notice notice-warning inline">
                                    <p>
                                        <?php
                                        printf(
                                            /* translators: %s: link to WordPress General settings. */
                                            esc_html__('WordPress registration is disabled, so social login cannot create new accounts. %s or enable the plugin override above.', 'aauth'),
                                            '<a href="' . esc_url(admin_url('options-general.php')) . '">' . esc_html__('Open WordPress General settings', 'aauth') . '</a>'
                                        );
                                        ?>
                                    </p>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
            <?php submit_button(); ?>
        </form>
        <?php foreach ($this->socialProviders() as $socialProvider) : ?>
            <?php
            $providerId = (string) $socialProvider['id'];
            $providerLabel = (string) $socialProvider['label'];
            $prefix = $this->providerPrefix($providerId);
            [$statusClass, $statusLabel] = $this->providerStatus($socialProvider, $prefix);
            ?>
            <hr>
            <details id="aauth-provider-<?php echo esc_attr($providerId); ?>" class="aauth-provider-section" data-aauth-provider="<?php echo esc_attr($providerId); ?>">
                <summary class="aauth-provider-summary">
                    <span class="aauth-provider-name"><?php echo esc_html($providerLabel); ?></span>
                    <span class="aauth-provider-status aauth-status-<?php echo esc_attr($statusClass); ?>"><?php echo esc_html($statusLabel); ?></span>
                </summary>
                <?php $instructions = $this->providerInstructions($socialProvider); ?>
                <?php if ($instructions !== []) : ?>
                    <div class="aauth-provider-instructions">
                        <ol>
                            <?php foreach ($instructions as $instruction) : ?>
                                <li><?php echo wp_kses_post($instruction); ?></li>
                            <?php endforeach; ?>
                        </ol>
                    </div>
                <?php endif; ?>
                <form action="options.php" method="post">
                    <?php settings_fields('aauth_settings'); ?>
                    <input type="hidden" name="aauth_settings_form" value="<?php echo esc_attr('provider_' . $providerId); ?>">
                    <?php
                    $providerFields = $this->providerFields($socialProvider);
                    $enabledLabel = $providerFields['ENABLED'] ?? null;
                    unset($providerFields['ENABLED']);
                    ?>
                    <table class="form-table" role="presentation">
                        <tbody>
                            <?php if (is_string($enabledLabel)) : ?>
                                <?php $enabledKey = $prefix . 'ENABLED'; ?>
                                <?php $enabledDefinition = Schema::definition($enabledKey); ?>
                                <?php if (($enabledDefinition['type'] ?? '') === 'bool') : ?>
                                    <?php $this->checkboxField($enabledKey, $enabledLabel, $settings); ?>
                                <?php endif; ?>
                            <?php endif; ?>
                            <tr>
                                <th scope="row"><label for="aauth-callback-<?php echo esc_attr($providerId); ?>"><?php esc_html_e('Callback URI', 'aauth'); ?></label></th>
                                <td>
                                    <input id="aauth-callback-<?php echo esc_attr($providerId); ?>" type="text" class="code" style="width: 100%; max-width: 640px;" readonly value="<?php echo esc_attr($this->callbackUrl($providerId)); ?>">
                                    <p class="description"><?php esc_html_e('Register this exact address as the allowed callback in the provider console.', 'aauth'); ?></p>
                                </td>
                            </tr>
                            <?php foreach ($providerFields as $suffix => $fieldLabel) : ?>
                                <?php $key = $prefix . $suffix; ?>
                                <?php if (Schema::definition($key) === []) : ?>
                                    <?php continue; ?>
                                <?php endif; ?>
                                <?php $definition = Schema::definition($key); ?>
                                <?php if (($definition['type'] ?? '') === 'bool') : ?>
                                    <?php $this->checkboxField($key, $fieldLabel, $settings); ?>
                                <?php elseif (! empty($definition['secret'])) : ?>
                                    <?php $this->secretField($key, $fieldLabel, $settings); ?>
                                <?php else : ?>
                                    <?php $this->textField($key, $fieldLabel, $settings); ?>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php submit_button(sprintf(/* translators: %s: provider name. */ __('Save %s settings', 'aauth'), $providerLabel)); ?>
                </form>
            </details>
        <?php endforeach; ?>
        <?php
    }

    private function idp(): void
    {
        ?>
        <h2><?php esc_html_e('IdP / Server Auth', 'aauth'); ?></h2>
        <p class="description"><?php esc_html_e('Ready-made plugins that add server authentication — install the one you need below.', 'aauth'); ?></p>

        <h2><?php esc_html_e('Recommended plugins', 'aauth'); ?></h2>

        <div class="card" style="max-width: 820px; padding: 16px;">
            <h3><?php esc_html_e('OpenID Connect Server', 'aauth'); ?></h3>
            <p><?php esc_html_e('OpenID Connect / OAuth 2.0 server for WordPress — use it to turn WordPress into an identity provider.', 'aauth'); ?></p>
            <p>
                <a class="button button-primary" href="<?php echo esc_url('https://wordpress.org/plugins/openid-connect-server/'); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Download from WordPress.org', 'aauth'); ?></a>
            </p>
            <p><strong><?php esc_html_e('Install from admin:', 'aauth'); ?></strong> <?php esc_html_e('Plugins → Add New → search “OpenID Connect Server” → Install Now → Activate.', 'aauth'); ?></p>
            <p><strong><?php esc_html_e('WP-CLI:', 'aauth'); ?></strong> <code>wp plugin install openid-connect-server --activate</code></p>
        </div>

        <div class="card" style="max-width: 820px; padding: 16px;">
            <h3><?php esc_html_e('OAuth 1.0a Server', 'aauth'); ?></h3>
            <p><?php esc_html_e('Adds an OAuth 1.0a authentication endpoint to the WordPress REST API for remote applications.', 'aauth'); ?></p>
            <p>
                <a class="button" href="<?php echo esc_url('https://wordpress.org/plugins/rest-api-oauth1/'); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Download from WordPress.org', 'aauth'); ?></a>
            </p>
            <p><strong><?php esc_html_e('Install from admin:', 'aauth'); ?></strong> <?php esc_html_e('Plugins → Add New → search “OAuth 1.0a Server” → Install Now → Activate.', 'aauth'); ?></p>
            <p><strong><?php esc_html_e('WP-CLI:', 'aauth'); ?></strong> <code>wp plugin install rest-api-oauth1 --activate</code></p>
        </div>

        <div class="card" style="max-width: 820px; padding: 16px;">
            <h3><?php esc_html_e('JSON Web Tokens', 'aauth'); ?></h3>
            <p><?php esc_html_e('JWT Authentication for WP REST API — adds JWT authentication to the WordPress REST API endpoints.', 'aauth'); ?></p>
            <p>
                <a class="button" href="<?php echo esc_url('https://wordpress.org/plugins/jwt-authentication-for-wp-rest-api/'); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Download from WordPress.org', 'aauth'); ?></a>
            </p>
            <p><strong><?php esc_html_e('Install from admin:', 'aauth'); ?></strong> <?php esc_html_e('Plugins → Add New → search “JWT Authentication for WP REST API” → Install Now → Activate.', 'aauth'); ?></p>
            <p><strong><?php esc_html_e('WP-CLI:', 'aauth'); ?></strong> <code>wp plugin install jwt-authentication-for-wp-rest-api --activate</code></p>
        </div>

        <div class="card" style="max-width: 820px; padding: 16px;">
            <h3><?php esc_html_e('Basic Authentication', 'aauth'); ?></h3>
            <p><?php esc_html_e('Basic Authentication plugin for the WordPress REST API. It requires sending your username and password with every request, so use it only for development and testing — never in production. Application Passwords are preferred.', 'aauth'); ?></p>
            <p>
                <a class="button" href="<?php echo esc_url('https://github.com/WP-API/Basic-Auth'); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Download from GitHub', 'aauth'); ?></a>
            </p>
            <p><?php esc_html_e('Install it from the GitHub repository archive via Plugins → Add New → Upload Plugin, then activate it.', 'aauth'); ?></p>
        </div>

        <div class="card" style="max-width: 820px; padding: 16px;">
            <h3><?php esc_html_e('WordPress REST API authentication plugins', 'aauth'); ?></h3>
            <p><?php esc_html_e('Other authentication options from the WordPress REST API handbook (Application Passwords, Basic Authentication, OAuth, JWT and more).', 'aauth'); ?></p>
            <p>
                <a class="button" href="<?php echo esc_url('https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/#authentication-plugins'); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Open the REST API authentication guide', 'aauth'); ?></a>
            </p>
            <p><?php esc_html_e('Application Passwords are built into WordPress core (Users → Profile → Application Passwords); no plugin download is needed.', 'aauth'); ?></p>
        </div>

        <div class="notice notice-info inline" style="max-width: 820px; margin-top: 20px;">
            <p><strong><?php esc_html_e('AAuth JWT — in development', 'aauth'); ?></strong></p>
            <p><?php esc_html_e('Our own JWT plugin for AAuth is currently in development and will be available in a future version.', 'aauth'); ?></p>
            <p>
                <a class="button" href="<?php echo esc_url('https://wpcraft.ru/aauth/server-auth/'); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Request details', 'aauth'); ?></a>
            </p>
        </div>
        <?php
    }

    private function magic(): void
    {
        $settings = get_option('aauth_settings', []);
        $settings = is_array($settings) ? $settings : [];
        ?>
        <h2><?php esc_html_e('Magic link', 'aauth'); ?></h2>
        <form action="options.php" method="post">
            <?php settings_fields('aauth_settings'); ?>
            <input type="hidden" name="aauth_settings_form" value="magic">
            <table class="form-table" role="presentation">
                <tbody>
                    <?php $this->checkboxField('AAUTH_MAGIC_LINK_ENABLED', __('Enable magic-link sign-in', 'aauth'), $settings); ?>
                    <?php $this->numberField('AAUTH_MAGIC_LINK_TTL', __('Link lifetime (seconds)', 'aauth'), $settings); ?>
                    <?php $this->numberField('AAUTH_MAGIC_LINK_COOLDOWN', __('Cooldown between requests (seconds)', 'aauth'), $settings); ?>
                    <?php $this->textField('AAUTH_MAGIC_LINK_RATE_LIMIT', __('Request rate limit', 'aauth'), $settings); ?>
                    <?php $this->textField('AAUTH_MAGIC_LINK_REDIRECT_URL', __('Frontend callback URL', 'aauth'), $settings); ?>
                    <?php $this->listField('AAUTH_MAGIC_LINK_ALLOWED_REDIRECTS', __('Allowed redirect_to values', 'aauth'), $settings); ?>
                    <?php $this->checkboxField('AAUTH_MAGIC_LINK_REGISTER', __('Auto-create users from unknown emails', 'aauth'), $settings); ?>
                </tbody>
            </table>
            <?php submit_button(); ?>
        </form>
        <?php
    }

    private function additional(): void
    {
        $settings = get_option('aauth_settings', []);
        $settings = is_array($settings) ? $settings : [];
        ?>
        <h2><?php esc_html_e('Additional', 'aauth'); ?></h2>
        <form action="options.php" method="post">
            <?php settings_fields('aauth_settings'); ?>
            <input type="hidden" name="aauth_settings_form" value="additional">
            <table class="form-table" role="presentation">
                <tbody>
                    <?php $this->textField('AAUTH_RATE_LIMIT', __('Social login rate limit', 'aauth'), $settings, __('Format: attempts/window-seconds, for example 30/60 = 30 requests per 60 seconds. Limits social login REST requests (start, callback, exchange) per IP address; each step is counted separately. When the limit is exceeded, further requests are temporarily blocked with HTTP 429 until retry_after.', 'aauth')); ?>
                </tbody>
            </table>
            <?php submit_button(); ?>
        </form>
        <?php
    }

    /**
     * @return list<array{id: string, label: string, fields?: array<string, string>}>
     */
    private function socialProviders(): array
    {
        $providers = [];

        if ($this->providers !== null) {
            foreach ($this->providers->all() as $id => $provider) {
                $providers[] = ['id' => (string) $id, 'label' => $provider->label()];
            }
        }

        if ($providers === []) {
            $providers = [
                ['id' => 'openid', 'label' => 'OpenID'],
                ['id' => 'google', 'label' => 'Google'],
                ['id' => 'apple', 'label' => 'Apple'],
                ['id' => 'wechat', 'label' => 'WeChat'],
                ['id' => 'yandex', 'label' => 'Yandex'],
            ];
        }

        $coreMeta = $this->coreProviderMeta();

        foreach ($providers as &$provider) {
            $id = (string) ($provider['id'] ?? '');

            if (isset($coreMeta[$id])) {
                if (isset($coreMeta[$id]['instructions'])) {
                    $provider['instructions'] = $coreMeta[$id]['instructions'];
                }

                if (isset($coreMeta[$id]['fields'])) {
                    $provider['fields'] = $coreMeta[$id]['fields'];
                }

                if (isset($coreMeta[$id]['order'])) {
                    $provider['order'] = $coreMeta[$id]['order'];
                }
            }
        }
        unset($provider);

        /** @var mixed $filtered */
        $filtered = apply_filters('aauth/settings/providers', $providers);

        if (! is_array($filtered)) {
            return $providers;
        }

        $merged = [];

        foreach ($filtered as $entry) {
            if (! is_array($entry) || ! isset($entry['id'], $entry['label'])) {
                continue;
            }

            $id = (string) $entry['id'];

            if (isset($merged[$id])) {
                $merged[$id] = array_merge($merged[$id], $entry);
            } else {
                $merged[$id] = $entry;
            }
        }

        $positions = array_flip(array_keys($merged));
        $entries = array_values($merged);

        usort($entries, static function (array $a, array $b) use ($positions): int {
            $orderA = isset($a['order']) ? (int) $a['order'] : 100;
            $orderB = isset($b['order']) ? (int) $b['order'] : 100;

            if ($orderA !== $orderB) {
                return $orderA <=> $orderB;
            }

            return ($positions[(string) $a['id']] ?? 0) <=> ($positions[(string) $b['id']] ?? 0);
        });

        return $entries;
    }

    /**
     * @param array<string, mixed> $provider
     * @return list<string>
     */
    private function providerInstructions(array $provider): array
    {
        if (! isset($provider['instructions']) || ! is_array($provider['instructions'])) {
            return [];
        }

        $steps = [];

        foreach ($provider['instructions'] as $step) {
            if (is_string($step) && trim($step) !== '') {
                $steps[] = trim($step);
            }
        }

        return $steps;
    }

    /**
     * @return array<string, array{fields?: array<string, string>, instructions?: list<string>}>
     */
    private function coreProviderMeta(): array
    {
        return [
            'google' => [
                'order' => 20,
                'instructions' => [
                    sprintf(
                        /* translators: %s: link to Google Cloud credentials console. */
                        __('Open %s and create an OAuth client ID of type Web application.', 'aauth'),
                        $this->externalLink('https://console.cloud.google.com/apis/credentials', __('Google Cloud credentials', 'aauth'))
                    ),
                    __('Add the callback URI below to Authorized redirect URIs.', 'aauth'),
                    __('Copy the Client ID and Client secret into the fields below, enable the provider and save.', 'aauth'),
                ],
            ],
            'yandex' => [
                'order' => 50,
                'instructions' => [
                    sprintf(
                        /* translators: %s: link to Yandex OAuth console. */
                        __('Open %s and create a new application.', 'aauth'),
                        $this->externalLink('https://oauth.yandex.ru/', __('Yandex OAuth console', 'aauth'))
                    ),
                    __('Add the callback URI below to Redirect URI and enable the scopes login:email login:info.', 'aauth'),
                    __('Copy the Client ID and Client secret into the fields below, enable the provider and save.', 'aauth'),
                ],
            ],
            'apple' => [
                'order' => 30,
                'fields' => [
                    'ENABLED' => __('Enable provider', 'aauth'),
                    'CLIENT_ID' => __('Services ID', 'aauth'),
                    'TEAM_ID' => __('Team ID', 'aauth'),
                    'KEY_ID' => __('Key ID', 'aauth'),
                    'KEY_CONTENT' => __('Private key (.p8 content)', 'aauth'),
                    'SCOPE' => __('Scope', 'aauth'),
                ],
                'instructions' => [
                    sprintf(
                        /* translators: %s: link to Apple Developer identifiers. */
                        __('Open %s and create a Services ID for Sign in with Apple plus a .p8 key.', 'aauth'),
                        $this->externalLink('https://developer.apple.com/account/resources/identifiers/list', __('Apple Developer identifiers', 'aauth'))
                    ),
                    __('Add the callback URI below to the Services ID Return URLs.', 'aauth'),
                    __('Copy Services ID, Team ID, Key ID and the private key content into the fields below, enable the provider and save.', 'aauth'),
                ],
            ],
            'openid' => [
                'order' => 10,
                'fields' => [
                    'ENABLED' => __('Enable provider', 'aauth'),
                    'IDENTIFIER' => __('OpenID identifier', 'aauth'),
                ],
                'instructions' => [
                    sprintf(
                        /* translators: %s: link to HybridAuth OpenID documentation. */
                        __('Open %s and find your provider OpenID identifier URL, for example https://openid.stackexchange.com/.', 'aauth'),
                        $this->externalLink('https://hybridauth.github.io/providers/openid.html', __('HybridAuth OpenID docs', 'aauth'))
                    ),
                    __('Use the callback URI below as the OpenID return URL when the provider requires registration.', 'aauth'),
                    __('Paste the OpenID identifier into the field below, enable the provider and save.', 'aauth'),
                ],
            ],
            'wechat' => [
                'order' => 40,
                'fields' => [
                    'ENABLED' => __('Enable provider', 'aauth'),
                    'CLIENT_ID' => __('App ID', 'aauth'),
                    'CLIENT_SECRET' => __('App secret', 'aauth'),
                    'SCOPE' => __('Scope', 'aauth'),
                ],
                'instructions' => [
                    sprintf(
                        /* translators: %s: link to WeChat Open Platform. */
                        __('Open %s and create a Website Application to get an App ID and App secret.', 'aauth'),
                        $this->externalLink('https://open.weixin.qq.com/', __('WeChat Open Platform', 'aauth'))
                    ),
                    __('Add the callback URI below to the authorized callback domain and redirect URI.', 'aauth'),
                    __('Copy the App ID and App secret into the fields below, enable the provider and save.', 'aauth'),
                ],
            ],
        ];
    }

    private function externalLink(string $url, string $label): string
    {
        return '<a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($label) . '</a>';
    }

    /**
     * @param array<string, mixed> $provider
     * @return array<string, string>
     */
    private function providerFields(array $provider): array
    {
        if (isset($provider['fields']) && is_array($provider['fields'])) {
            return $provider['fields'];
        }

        return [
            'ENABLED' => __('Enable provider', 'aauth'),
            'CLIENT_ID' => __('Client ID', 'aauth'),
            'CLIENT_SECRET' => __('Client secret', 'aauth'),
            'SCOPE' => __('Scope', 'aauth'),
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function providerStatus(array $provider, string $prefix): array
    {
        if (! (bool) $this->config->get($prefix . 'ENABLED')) {
            return ['disabled', __('Disabled', 'aauth')];
        }

        $id = (string) $provider['id'];
        $registered = $this->providers?->get($id);

        if ($registered !== null) {
            $ready = $registered->isReady();
        } else {
            $ready = true;

            foreach ($this->providerKeys($provider) as $key) {
                if (str_ends_with($key, '_ENABLED') || str_ends_with($key, '_SCOPE')) {
                    continue;
                }

                if ((string) $this->config->get($key) === '') {
                    $ready = false;
                    break;
                }
            }
        }

        if (! $ready) {
            return ['not-configured', __('Not configured', 'aauth')];
        }

        return ['configured', __('Configured', 'aauth')];
    }

    /**
     * @param array<string, mixed> $provider
     * @return list<string>
     */
    private function providerKeys(array $provider): array
    {
        $prefix = $this->providerPrefix((string) $provider['id']);
        $keys = [];

        foreach (array_keys($this->providerFields($provider)) as $suffix) {
            $key = $prefix . $suffix;

            if (Schema::definition($key) !== []) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    private function providerPrefix(string $providerId): string
    {
        return 'AAUTH_' . strtoupper(str_replace('-', '_', $providerId)) . '_';
    }

    private function callbackUrl(string $providerId): string
    {
        return (string) apply_filters(
            'aauth/social/callback_url',
            rest_url('aauth/v1/' . $providerId . '/callback'),
            $providerId
        );
    }

    /**
     * @return list<string>
     */
    private function groupKeys(string $group): array
    {
        $groups = apply_filters('aauth/settings/groups', self::SETTING_GROUPS);
        if (isset($groups[$group])) {
            return $groups[$group];
        }

        if ($group === 'social') {
            $keys = self::SETTING_GROUPS['connections'];

            foreach ($this->socialProviders() as $provider) {
                $keys = array_merge($keys, $this->providerKeys($provider));
            }

            return $keys;
        }

        if (str_starts_with($group, 'provider_')) {
            $id = substr($group, strlen('provider_'));

            foreach ($this->socialProviders() as $provider) {
                if ((string) $provider['id'] === $id) {
                    return $this->providerKeys($provider);
                }
            }
        }

        return [];
    }

    /**
     * @return array<string, string>
     */
    private function roleChoices(): array
    {
        $choices = ['' => __('WordPress default role', 'aauth')];

        if (function_exists('wp_roles')) {
            $roles = wp_roles();

            if (is_object($roles) && method_exists($roles, 'get_names')) {
                foreach ((array) $roles->get_names() as $role => $label) {
                    $choices[(string) $role] = (string) $label;
                }
            }
        }

        return $choices;
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, string> $choices
     */
    private function selectField(string $key, string $label, array $choices, array $settings): void
    {
        $value = (string) $this->config->get($key);
        $locked = $this->locked($key);
        ?>
        <tr>
            <th scope="row"><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
            <td>
                <select id="<?php echo esc_attr($key); ?>" name="aauth_settings[<?php echo esc_attr($key); ?>]" <?php disabled($locked); ?>>
                    <?php foreach ($choices as $option => $optionLabel) : ?>
                        <option value="<?php echo esc_attr($option); ?>" <?php selected($value, $option); ?>><?php echo esc_html($optionLabel); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php $this->source($key); ?>
            </td>
        </tr>
        <?php
    }

    /** @param array<string, mixed> $settings */
    private function numberField(string $key, string $label, array $settings): void
    {
        ?>
        <tr>
            <th scope="row"><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
            <td>
                <input id="<?php echo esc_attr($key); ?>" name="aauth_settings[<?php echo esc_attr($key); ?>]" type="number" min="1" value="<?php echo esc_attr((string) $this->config->get($key)); ?>" <?php disabled($this->locked($key)); ?>>
                <?php $this->source($key); ?>
            </td>
        </tr>
        <?php
    }

    /** @param array<string, mixed> $settings */
    private function checkboxField(string $key, string $label, array $settings): void
    {
        ?>
        <tr>
            <th scope="row"><?php echo esc_html($label); ?></th>
            <td>
                <label>
                    <input name="aauth_settings[<?php echo esc_attr($key); ?>]" type="checkbox" value="1" <?php checked((bool) $this->config->get($key)); ?> <?php disabled($this->locked($key)); ?>>
                    <?php esc_html_e('Enabled', 'aauth'); ?>
                </label>
                <?php $this->source($key); ?>
            </td>
        </tr>
        <?php
    }

    /** @param array<string, mixed> $settings */
    private function inverseCheckboxField(string $key, string $label, array $settings): void
    {
        $disabled = ! (bool) $this->config->get($key);
        $locked = $this->locked($key);
        ?>
        <tr>
            <th scope="row"><?php echo esc_html($label); ?></th>
            <td>
                <input type="hidden" name="aauth_settings[<?php echo esc_attr($key); ?>]" value="1" <?php disabled($locked); ?>>
                <label>
                    <input name="aauth_settings[<?php echo esc_attr($key); ?>]" type="checkbox" value="0" <?php checked($disabled); ?> <?php disabled($locked); ?>>
                    <?php esc_html_e('Disabled', 'aauth'); ?>
                </label>
                <?php $this->source($key); ?>
            </td>
        </tr>
        <?php
    }

    /** @param array<string, mixed> $settings */
    private function secretField(string $key, string $label, array $settings): void
    {
        $hasValue = (string) $this->config->get($key) !== '';
        $locked = $this->locked($key);
        $multiline = ! empty(Schema::definition($key)['multiline']);
        ?>
        <tr>
            <th scope="row"><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
            <td>
                <?php if ($multiline) : ?>
                    <textarea id="<?php echo esc_attr($key); ?>" name="aauth_settings[<?php echo esc_attr($key); ?>]" rows="4" class="large-text code" placeholder="<?php echo $hasValue ? esc_attr__('Stored (not shown)', 'aauth') : ''; ?>" autocomplete="off" <?php disabled($locked); ?>></textarea>
                <?php else : ?>
                    <input id="<?php echo esc_attr($key); ?>" name="aauth_settings[<?php echo esc_attr($key); ?>]" type="password" class="regular-text" value="" placeholder="<?php echo $hasValue ? esc_attr__('Stored (not shown)', 'aauth') : ''; ?>" autocomplete="new-password" <?php disabled($locked); ?>>
                <?php endif; ?>
                <p class="description">
                    <?php
                    if ($hasValue) {
                        esc_html_e('A secret is stored and cannot be read back. Leave the field empty to keep it, or enter a new value to replace it.', 'aauth');
                    } else {
                        esc_html_e('No secret is stored. Enter a value to configure it.', 'aauth');
                    }
                    ?>
                </p>
                <?php if ($hasValue && ! $locked) : ?>
                    <p>
                        <label>
                            <input type="checkbox" name="aauth_clear_secret[<?php echo esc_attr($key); ?>]" value="1">
                            <?php esc_html_e('Delete the stored secret on save', 'aauth'); ?>
                        </label>
                    </p>
                <?php endif; ?>
                <?php $this->source($key); ?>
            </td>
        </tr>
        <?php
    }

    /** @param array<string, mixed> $settings */
    private function textField(string $key, string $label, array $settings, ?string $description = null): void
    {
        if ($description === null && (Schema::definition($key)['type'] ?? '') === 'rate') {
            $description = __('Format: attempts/window-seconds, for example 5/60 = 5 requests per 60 seconds.', 'aauth');
        }
        ?>
        <tr>
            <th scope="row"><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
            <td>
                <input id="<?php echo esc_attr($key); ?>" name="aauth_settings[<?php echo esc_attr($key); ?>]" type="text" class="regular-text" value="<?php echo esc_attr((string) $this->config->get($key)); ?>" <?php disabled($this->locked($key)); ?>>
                <?php if ($description !== null) : ?>
                    <p class="description"><?php echo esc_html($description); ?></p>
                <?php endif; ?>
                <?php $this->source($key); ?>
            </td>
        </tr>
        <?php
    }

    /** @param array<string, mixed> $settings */
    private function listField(string $key, string $label, array $settings): void
    {
        $value = (array) $this->config->get($key);
        ?>
        <tr>
            <th scope="row"><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
            <td>
                <input id="<?php echo esc_attr($key); ?>" name="aauth_settings[<?php echo esc_attr($key); ?>]" type="text" class="regular-text" value="<?php echo esc_attr(implode(', ', $value)); ?>" <?php disabled($this->locked($key)); ?>>
                <p class="description"><?php esc_html_e('Comma-separated, matched exactly.', 'aauth'); ?></p>
                <?php $this->source($key); ?>
            </td>
        </tr>
        <?php
    }

    private function source(string $key): void
    {
        $source = $this->config->source($key);
        $label = match ($source) {
            'wp-config.php' => __('Set in wp-config.php', 'aauth'),
            '.env' => __('Set in .env', 'aauth'),
            default => null,
        };

        if ($label === null) {
            return;
        }

        printf(' <span class="description">%s</span>', esc_html($label));
    }

    private function locked(string $key): bool
    {
        return in_array($this->config->source($key), ['wp-config.php', '.env'], true);
    }

    private function notice(): void
    {
        $notice = isset($_GET['aauth_notice']) ? sanitize_key(wp_unslash($_GET['aauth_notice'])) : '';

        if ($notice === 'keys-rotated') {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Keys rotated. Existing access tokens remain valid until they expire.', 'aauth') . '</p></div>';
        }

        if ($notice === 'keys-not-rotated') {
            echo '<div class="notice notice-error"><p>' . esc_html__('Keys could not be rotated. File-configured and HS256 keys are intentionally read-only.', 'aauth') . '</p></div>';
        }
    }
}
