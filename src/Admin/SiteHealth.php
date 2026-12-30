<?php

declare(strict_types=1);

namespace AAuth\Admin;

use AAuth\Config\Config;

/**
 * Registers core AAuth diagnostics with the WordPress Site Health debug panel.
 *
 * The JWT addon registers the same section with additional JWT fields and
 * status tests, replacing this fallback when it is active.
 */
final class SiteHealth
{
    public function __construct(private Config $config)
    {
    }

    public function register(): void
    {
        add_filter('debug_information', [$this, 'debugInformation']);
    }

    /**
     * @param array<string, mixed> $information
     * @return array<string, mixed>
     */
    public function debugInformation(array $information): array
    {
        $information['aauth'] = [
            'label' => __('AAuth', 'aauth'),
            'description' => __('Authentication suite status. Secrets and private keys are never included.', 'aauth'),
            'show_count' => false,
            'fields' => [
                'mode_client' => [
                    'label' => __('Auth Client mode', 'aauth'),
                    'value' => (bool) $this->config->get('AAUTH_ENABLED') ? __('Enabled', 'aauth') : __('Disabled', 'aauth'),
                ],
                'mode_idp' => [
                    'label' => __('IdP / Server Auth mode', 'aauth'),
                    'value' => (bool) $this->config->get('AAUTH_MODE_IDP') ? __('Enabled', 'aauth') : __('Disabled', 'aauth'),
                ],
                'magic_link' => [
                    'label' => __('Magic-link sign-in', 'aauth'),
                    'value' => (bool) $this->config->get('AAUTH_MAGIC_LINK_ENABLED') ? __('Enabled', 'aauth') : __('Disabled', 'aauth'),
                ],
                'https' => [
                    'label' => __('Effective HTTPS', 'aauth'),
                    'value' => is_ssl() || $this->config->isDevelopment() ? __('Enabled', 'aauth') : __('Disabled', 'aauth'),
                ],
            ],
        ];

        return $information;
    }
}
