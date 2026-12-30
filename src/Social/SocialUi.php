<?php

declare(strict_types=1);

namespace AAuth\Social;

use AAuth\Config\Config;

final class SocialUi
{
    public function __construct(
        private Config $config,
        private ProviderRegistry $providers,
        private IdentityStore $identities,
        private UserGateway $users
    ) {
    }

    public function register(): void
    {
        add_shortcode('aauth_social_login', [$this, 'loginShortcode']);
        add_shortcode('aauth_social_connections', [$this, 'connectionsShortcode']);
        add_action('init', [$this, 'registerIcons']);
        add_action('wp_enqueue_scripts', [$this, 'enqueueStyles'], 999);
        add_action('admin_enqueue_scripts', [$this, 'enqueueStyles'], 999);
        add_action('login_enqueue_scripts', [$this, 'enqueueStyles'], 999);
        add_action('login_form', [$this, 'loginFormButtons']);
        add_action('woocommerce_login_form_start', [$this, 'woocommerceLoginFormButtons']);
        add_action('woocommerce_account_dashboard', [$this, 'accountDashboardConnections'], 33);
        add_action('woocommerce_after_edit_account_form', [$this, 'accountEditFormConnections']);
        add_action('show_user_profile', [$this, 'profileConnections']);
        add_action('edit_user_profile', [$this, 'profileConnections']);
        add_action('admin_post_aauth_social_unlink', [$this, 'handleUnlink']);
        add_action('admin_post_nopriv_aauth_social_unlink', [$this, 'handleUnlink']);
    }

    public function registerIcons(): void
    {
        if (! function_exists('wp_register_icon_collection') || ! function_exists('wp_register_icon')) {
            return;
        }

        wp_register_icon_collection('aauth', [
            'label' => __('AAuth provider icons', 'aauth'),
            'description' => __('Provider icons for AAuth social login.', 'aauth'),
        ]);

        $basePath = $this->pluginPath();
        $icons = [];

        foreach ($this->providers->all() as $id => $provider) {
            $providerId = (string) $id;

            if (! preg_match('/^[a-z0-9-]+$/', $providerId)) {
                continue;
            }

            $file = $basePath . 'assets/icons/' . $providerId . '.svg';

            if (is_readable($file)) {
                $icons[$providerId] = [
                    'label' => $provider->label(),
                    'file_path' => $file,
                ];
            }
        }

        /**
         * Register additional provider icons from addons.
         *
         * Map of provider/icon id => ['label' => string, 'file_path' => string]
         * or ['label' => string, 'content' => inline SVG string].
         *
         * @param array<string, array<string, mixed>> $icons
         */
        $filtered = apply_filters('aauth/social/provider_icons', $icons);

        if (! is_array($filtered)) {
            $filtered = $icons;
        }

        foreach ($filtered as $id => $definition) {
            if (! is_string($id) || ! preg_match('/^[a-z0-9-]+$/', $id) || ! is_array($definition)) {
                continue;
            }

            $label = isset($definition['label']) && is_string($definition['label']) ? $definition['label'] : '';
            $args = ['label' => $label !== '' ? $label : ucfirst($id)];

            if (isset($definition['file_path']) && is_string($definition['file_path']) && is_readable($definition['file_path'])) {
                $args['file_path'] = $definition['file_path'];
            } elseif (isset($definition['content']) && is_string($definition['content']) && $definition['content'] !== '') {
                $args['content'] = $definition['content'];
            } else {
                continue;
            }

            wp_register_icon('aauth/' . $id, $args);
        }
    }

    public function enqueueStyles(): void
    {
        $path = $this->pluginPath() . 'assets/social.css';

        if (! is_readable($path)) {
            return;
        }

        $url = defined('AAUTH_URL') ? (string) AAUTH_URL : '';
        $version = (string) filemtime($path);
        wp_enqueue_style('aauth-social', $url . 'assets/social.css', [], $version);
    }

    /**
     * @param array<string, mixed> $atts
     */
    public function loginShortcode(array $atts): string
    {
        if (! $this->socialEnabled()) {
            return '';
        }

        $atts = shortcode_atts(['redirect_to' => '', 'delivery' => 'wp_cookie'], $atts, 'aauth_social_login');
        $providers = $this->providers->publicList();

        if ($providers === []) {
            return '';
        }

        $html = '<div class="aauth-social-login">';

        foreach ($providers as $id => $provider) {
            $html .= $this->startForm((string) $id, (string) $provider['label'], (string) $atts['redirect_to'], (string) $atts['delivery']);
        }

        foreach ($this->extraButtons('login') as $button) {
            $html .= $this->providerLink(
                $button['id'],
                $button['url'],
                $button['label'],
                $button['class'],
                $button['icon']
            );
        }

        return $html . '</div>';
    }

    public function loginFormButtons(): void
    {
        if (! (bool) $this->config->get('AAUTH_AUTO_WP_LOGIN')) {
            return;
        }

        echo $this->renderLoginButtons(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped inside the renderer.
    }

    public function woocommerceLoginFormButtons(): void
    {
        if (! (bool) $this->config->get('AAUTH_AUTO_WC_LOGIN')) {
            return;
        }

        echo $this->renderLoginButtons(RedirectPolicy::currentUrl()); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped inside the renderer.
    }

    private function renderLoginButtons(string $redirectTo = ''): string
    {
        if (! $this->socialEnabled()) {
            return '';
        }

        $links = '';

        foreach ($this->providers->publicList() as $id => $provider) {
            $links .= $this->startForm((string) $id, (string) $provider['label'], $redirectTo, 'wp_cookie');
        }

        foreach ($this->extraButtons('login') as $button) {
            $links .= $this->providerLink($button['id'], $button['url'], $button['label'], $button['class'], $button['icon']);
        }

        if ($links === '') {
            return '';
        }

        return '<div class="aauth-social-login aauth-social-login--form">' . $links . '</div>';
    }

    /**
     * @param array<string, mixed> $atts
     */
    public function connectionsShortcode(array $atts): string
    {
        return $this->connectionsMarkup('full');
    }

    public function accountDashboardConnections(): void
    {
        if (! (bool) $this->config->get('AAUTH_AUTO_WC_ACCOUNT')) {
            return;
        }

        echo $this->connectionsMarkup('dashboard'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped inside the renderer.
    }

    public function accountEditFormConnections(): void
    {
        if (! (bool) $this->config->get('AAUTH_AUTO_WC_ACCOUNT')) {
            return;
        }

        echo $this->connectionsMarkup('full'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped inside the renderer.
    }

    /**
     * @param mixed $user
     */
    public function profileConnections(mixed $user): void
    {
        if (! is_object($user) || ! isset($user->ID) || (int) $user->ID !== get_current_user_id()) {
            return;
        }

        echo $this->connectionsMarkup('inline'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is escaped inside the renderer.
    }

    private function connectionsMarkup(string $context): string
    {
        if (! is_user_logged_in() || ! $this->socialEnabled()) {
            return '';
        }

        $user = wp_get_current_user();
        $connections = $this->identities->listForUser((int) $user->ID);
        $redirectTo = $this->allowedCurrentUrl();
        $connectedProviders = [];

        foreach ($connections as $identity) {
            $connectedProviders[(string) $identity['provider']] = true;
        }

        $links = '';

        foreach ($this->providers->publicList() as $id => $provider) {
            if (isset($connectedProviders[(string) $id])) {
                continue;
            }

            $links .= $this->linkButton((string) $id, (string) $provider['label'], $redirectTo);
        }

        foreach ($this->extraButtons('connections') as $button) {
            $links .= $this->providerLink($button['id'], $button['url'], $button['label'], $button['class'], $button['icon']);
        }

        if ($context === 'dashboard') {
            if ($connections === [] && $links === '') {
                return '';
            }

            return $this->dashboardConnectionsMarkup($connections, $links);
        }

        $showUnlink = in_array($context, ['full', 'manage'], true);
        $html = '<div class="aauth-social-connections' . ($context === 'inline' ? ' aauth-social-connections-inline' : '') . '">';

        if ($connections === []) {
            $html .= '<p>' . esc_html__('No connected social accounts.', 'aauth') . '</p>';
        } else {
            $html .= '<ul>';

            foreach ($connections as $identity) {
                $providerId = (string) $identity['provider'];
                $provider = $this->providers->get($providerId);
                $label = $provider !== null ? $provider->label() : $providerId;
                $html .= '<li>' . esc_html($label . ': ' . (string) ($identity['display_name'] ?? ''));

                if ($showUnlink) {
                    $html .= $this->unlinkForm($identity);
                }

                $html .= '</li>';
            }

            $html .= '</ul>';
        }

        if ($links !== '') {
            $html .= '<div class="aauth-social-connections__actions">' . $links . '</div>';
        }

        return $html . '</div>';
    }

    /**
     * @param list<array<string, mixed>> $connections
     */
    private function dashboardConnectionsMarkup(array $connections, string $links): string
    {
        $html = '<div class="aauth-social-connections-dashboard">';
        $html .= '<h2>' . esc_html__('Social sign-in', 'aauth') . '</h2>';

        if ($connections === []) {
            $html .= '<p>' . esc_html__('No social accounts are connected yet.', 'aauth') . '</p>';
        } else {
            $items = [];

            foreach ($connections as $identity) {
                $providerId = (string) $identity['provider'];
                $provider = $this->providers->get($providerId);
                $label = $provider !== null ? $provider->label() : $providerId;
                $displayName = (string) ($identity['display_name'] ?? '');
                $item = '<strong>' . esc_html($label) . '</strong>';

                if ($displayName !== '') {
                    $item .= ' — ' . esc_html($displayName);
                }

                $items[] = $item;
            }

            $html .= '<p>' . esc_html__('Connected:', 'aauth') . ' ' . implode(', ', $items) . '</p>';
            $html .= '<p>'
                . sprintf(
                    /* translators: %s: link to the WooCommerce Account details page. */
                    esc_html__('You can manage or disconnect your provider on the %s page.', 'aauth'),
                    '<a href="' . esc_url($this->editAccountUrl()) . '">' . esc_html__('Account details', 'aauth') . '</a>'
                )
                . '</p>';
        }

        if ($links !== '') {
            $label = $connections !== [] ? __('Connect another provider:', 'aauth') : __('Connect a provider:', 'aauth');
            $html .= '<p><strong>' . esc_html($label) . '</strong></p>';
            $html .= '<div class="aauth-social-connections__actions">' . $links . '</div>';
        }

        return $html . '</div>';
    }

    public function handleUnlink(): void
    {
        if (! is_user_logged_in()) {
            wp_die(esc_html__('Authentication is required.', 'aauth'), '', ['response' => 401]);
        }

        $id = isset($_POST['identity_id']) ? (int) $_POST['identity_id'] : 0;
        check_admin_referer('aauth_social_unlink_' . $id);

        $user = wp_get_current_user();
        $identity = $this->identities->findForUser((int) $user->ID, $id);
        $redirect = wp_get_referer() ?: home_url('/');

        if ($identity === null) {
            wp_safe_redirect($redirect);
            exit;
        }

        $password = isset($_POST['password']) ? (string) wp_unslash($_POST['password']) : '';

        if (! $this->users->verifyPassword((int) $user->ID, $password)) {
            wp_die(esc_html__('Confirm your sign-in again before disconnecting this provider.', 'aauth'), '', ['response' => 403]);
        }

        $connections = $this->identities->listForUser((int) $user->ID);

        if (count($connections) <= 1 && ! $this->users->hasPasswordLogin((int) $user->ID)) {
            wp_die(esc_html__('Add another sign-in method before disconnecting the last one.', 'aauth'), '', ['response' => 409]);
        }

        $this->identities->deleteForUser((int) $user->ID, $id);
        wp_safe_redirect($redirect);
        exit;
    }

    private function startForm(string $providerId, string $label, string $redirectTo, string $delivery): string
    {
        $args = [
            'intent' => 'login',
            'delivery' => $delivery === 'token' ? 'token' : 'wp_cookie',
            'mode' => 'redirect',
            'consent' => '1',
            '_wpnonce' => wp_create_nonce('wp_rest'),
        ];

        if ($redirectTo !== '') {
            $args['redirect_to'] = $redirectTo;
        }

        return $this->providerLink(
            $providerId,
            $this->startUrl($providerId, $args),
            sprintf(/* translators: %s: provider name. */ __('Continue with %s', 'aauth'), $label)
        );
    }

    /**
     * @param array<string, mixed> $identity
     */
    private function unlinkForm(array $identity): string
    {
        $id = (int) $identity['id'];
        $html = '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="aauth-social-unlink">';
        $html .= '<input type="hidden" name="action" value="aauth_social_unlink">';
        $html .= '<input type="hidden" name="identity_id" value="' . esc_attr((string) $id) . '">';
        $html .= wp_nonce_field('aauth_social_unlink_' . $id, '_wpnonce', false, false);
        $html .= '<input type="password" name="password" autocomplete="current-password" placeholder="' . esc_attr__('Current password', 'aauth') . '" required>';
        $html .= '<button type="submit" class="' . esc_attr($this->buttonClasses('', 'aauth-social-button-secondary')) . '">' . esc_html__('Disconnect', 'aauth') . '</button>';
        $html .= '</form>';

        return $html;
    }

    private function linkButton(string $providerId, string $label, string $redirectTo): string
    {
        $args = [
            'intent' => 'link',
            'delivery' => 'wp_cookie',
            'mode' => 'redirect',
            '_wpnonce' => wp_create_nonce('wp_rest'),
        ];

        if ($redirectTo !== '') {
            $args['redirect_to'] = $redirectTo;
        }

        return $this->providerLink(
            $providerId,
            $this->startUrl($providerId, $args),
            sprintf(/* translators: %s: provider name. */ __('Connect %s', 'aauth'), $label),
            'aauth-social-link'
        );
    }

    private function buttonClasses(string $providerId, string $extraClass = ''): string
    {
        $classes = ['wp-block-button__link', 'wp-element-button', 'aauth-social-button'];

        if ($providerId !== '') {
            $slug = strtolower((string) preg_replace('/[^a-z0-9_-]+/i', '-', $providerId));
            $classes[] = 'aauth-provider-' . $slug;
        }

        if ($extraClass !== '') {
            $classes[] = $extraClass;
        }

        return implode(' ', $classes);
    }

    private function providerIcon(string $providerId): string
    {
        if (! function_exists('wp_get_icon')) {
            return '';
        }

        $svg = wp_get_icon('aauth/' . $providerId, [
            'size' => 20,
            'class' => 'aauth-provider-icon',
        ]);

        if ($svg === '') {
            return '';
        }

        return '<span class="aauth-social-button__icon" aria-hidden="true">' . $svg . '</span>';
    }

    private function providerLink(string $providerId, string $url, string $label, string $extraClass = '', ?string $iconId = null): string
    {
        $html = '<a href="' . esc_url($url) . '" class="' . esc_attr($this->buttonClasses($providerId, $extraClass)) . '">';
        $html .= $this->providerIcon($iconId ?? $providerId);
        $html .= '<span class="aauth-social-button__label">' . esc_html($label) . '</span>';
        $html .= '</a>';

        return $html;
    }

    /**
     * Additional buttons registered by addons for a UI context.
     *
     * @return list<array{id: string, label: string, url: string, icon: string, class: string}>
     */
    private function extraButtons(string $context): array
    {
        /**
         * Register extra social buttons for login or connections UI.
         *
         * Each button: ['id' => string, 'label' => string, 'url' => string,
         * 'icon' => optional icon id in the aauth collection, 'class' => optional].
         *
         * @param array<int, array<string, mixed>> $buttons
         * @param string $context login|connections
         */
        $buttons = apply_filters('aauth/social/extra_buttons', [], $context);

        if (! is_array($buttons)) {
            return [];
        }

        $normalized = [];

        foreach ($buttons as $button) {
            if (! is_array($button)) {
                continue;
            }

            $id = isset($button['id']) ? strtolower((string) preg_replace('/[^a-z0-9_-]+/i', '-', (string) $button['id'])) : '';
            $label = isset($button['label']) ? (string) $button['label'] : '';
            $url = isset($button['url']) ? (string) $button['url'] : '';

            if ($id === '' || $label === '' || $url === '') {
                continue;
            }

            $normalized[] = [
                'id' => $id,
                'label' => $label,
                'url' => $url,
                'icon' => isset($button['icon']) && (string) $button['icon'] !== '' ? (string) $button['icon'] : $id,
                'class' => isset($button['class']) ? (string) $button['class'] : '',
            ];
        }

        return $normalized;
    }

    private function socialEnabled(): bool
    {
        return (bool) $this->config->get('AAUTH_ENABLED');
    }

    private function editAccountUrl(): string
    {
        if (function_exists('wc_get_endpoint_url') && function_exists('wc_get_page_permalink')) {
            $url = (string) wc_get_endpoint_url('edit-account', '', (string) wc_get_page_permalink('myaccount'));

            if ($url !== '') {
                return $url;
            }
        }

        return home_url('/my/edit-account');
    }

    private function allowedCurrentUrl(): string
    {
        return RedirectPolicy::currentUrl();
    }

    /**
     * @param array<string, string> $args
     */
    private function startUrl(string $providerId, array $args = []): string
    {
        $url = rest_url('aauth/v1/' . $providerId . '/start');

        return $args === [] ? $url : (string) add_query_arg($args, $url);
    }

    private function pluginPath(): string
    {
        if (defined('AAUTH_PATH')) {
            return (string) AAUTH_PATH;
        }

        return dirname(__DIR__, 2) . '/';
    }
}
