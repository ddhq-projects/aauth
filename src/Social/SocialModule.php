<?php

declare(strict_types=1);

namespace AAuth\Social;

use AAuth\Config\Config;
use AAuth\Http\RateLimiter;
use AAuth\Support\AuditLog;
use AAuth\Social\Providers\Hybrid\AppleDriver;
use AAuth\Social\Providers\Hybrid\GoogleDriver;
use AAuth\Social\Providers\Hybrid\WeChatDriver;
use AAuth\Social\Providers\HybridOAuthProvider;
use AAuth\Social\Providers\OpenIdProvider;
use AAuth\Social\Providers\YandexProvider;

final class SocialModule
{
    public const CONTRACT_VERSION = '1';

    public function __construct(
        private Config $config,
        private ProviderRegistry $providers,
        private FlowStore $flows,
        private IdentityStore $identities,
        private AccountResolver $resolver,
        private LoginCompletion $completion,
        private UserGateway $users,
        private AuditLog $audit
    ) {
    }

    public function register(): void
    {
        $this->registerCoreProviders();
        do_action('aauth/social/register_providers', $this->providers, self::CONTRACT_VERSION);

        add_action('aauth_cleanup_expired_records', [$this->flows, 'cleanup']);

        if ((bool) $this->config->get('AAUTH_ENABLED')) {
            $controller = new SocialController(
                $this->config,
                $this->providers,
                $this->flows,
                $this->identities,
                $this->resolver,
                $this->completion,
                $this->users,
                new RateLimiter($this->config, 'AAUTH_RATE_LIMIT'),
                $this->audit
            );

            add_action('rest_api_init', [$controller, 'registerRoutes']);
        }

        (new SocialUi($this->config, $this->providers, $this->identities, $this->users))->register();
    }

    private function registerCoreProviders(): void
    {
        $this->providers->register(new HybridOAuthProvider('google', 'Google', GoogleDriver::class, $this->config));
        $this->providers->register(new YandexProvider($this->config));
        $this->providers->register(new HybridOAuthProvider('apple', 'Apple', AppleDriver::class, $this->config, [
            'TEAM_ID' => 'team_id',
            'KEY_ID' => 'key_id',
            'KEY_CONTENT' => 'key_content',
        ], false));
        $this->providers->register(new OpenIdProvider($this->config));
        $this->providers->register(new HybridOAuthProvider('wechat', 'WeChat', WeChatDriver::class, $this->config));
    }
}
