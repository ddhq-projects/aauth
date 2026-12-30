<?php

declare(strict_types=1);

namespace AAuth\Social\Providers;

use AAuth\Config\Config;
use AAuth\Social\FlowStorage;
use AAuth\Social\Profile;
use AAuth\Social\ProviderInterface;
use AAuth\Social\Providers\Hybrid\OpenIdDriver;
use AAuth\Social\SocialAuthException;

/**
 * Generic OpenID 2.0 provider backed by the HybridAuth OpenID adapter.
 */
final class OpenIdProvider implements ProviderInterface
{
    public function __construct(private Config $config)
    {
    }

    public function id(): string
    {
        return 'openid';
    }

    public function label(): string
    {
        return 'OpenID';
    }

    public function isReady(): bool
    {
        return (bool) $this->config->get('AAUTH_OPENID_ENABLED')
            && $this->identifier() !== '';
    }

    public function callbackMethods(): array
    {
        return ['GET', 'POST'];
    }

    public function issuer(): string
    {
        return 'openid:' . substr(hash('sha256', $this->identifier()), 0, 16);
    }

    public function authorizationUrl(array $flow, string $callbackUrl, FlowStorage $storage): string
    {
        $returnUrl = (string) add_query_arg('state', (string) $flow['state'], $callbackUrl);
        $driver = $this->driver($returnUrl);

        return $driver->driverAuthorizationUrl($returnUrl);
    }

    public function exchange(array $params, array $flow, FlowStorage $storage): Profile
    {
        if (! hash_equals((string) ($flow['state_hash'] ?? ''), hash('sha256', (string) ($flow['state_value'] ?? '')))) {
            throw new SocialAuthException('Invalid authorization state.', 'aauth_social_invalid_state', 400);
        }

        $driver = $this->driver((string) ($flow['callback_url'] ?? ''));
        $profile = $driver->driverExchange();
        $identifier = trim((string) $profile->identifier);

        if ($identifier === '') {
            throw new SocialAuthException('OpenID returned no stable identifier.', 'aauth_social_missing_subject', 400);
        }

        $email = $profile->email !== null && $profile->email !== '' ? (string) $profile->email : null;

        return new Profile(
            provider: 'openid',
            issuer: $this->issuer(),
            subject: $identifier,
            displayName: (string) ($profile->displayName ?: $profile->firstName ?: ''),
            email: $email,
            emailVerified: false,
            avatarUrl: $profile->photoURL !== null && $profile->photoURL !== '' ? (string) $profile->photoURL : null
        );
    }

    private function driver(string $callbackUrl): OpenIdDriver
    {
        $config = [
            'callback' => $callbackUrl,
            'openid_identifier' => $this->identifier(),
        ];

        return new OpenIdDriver($config);
    }

    private function identifier(): string
    {
        return trim((string) $this->config->get('AAUTH_OPENID_IDENTIFIER'));
    }
}
