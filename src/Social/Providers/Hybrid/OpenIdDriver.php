<?php

declare(strict_types=1);

namespace AAuth\Social\Providers\Hybrid;

use AAuth\Social\SocialAuthException;
use Hybridauth\User\Profile;

/**
 * Exposes the HybridAuth OpenID 2.0 adapter to the AAuth flow without
 * HybridAuth's redirect-and-exit authenticate() method.
 */
final class OpenIdDriver extends \Hybridauth\Provider\OpenID
{
    public function driverAuthorizationUrl(string $callbackUrl): string
    {
        $this->openIdClient->identity = $this->openidIdentifier;
        $this->openIdClient->returnUrl = $callbackUrl;
        $this->openIdClient->required = [
            'namePerson/first',
            'namePerson/last',
            'namePerson/friendly',
            'namePerson',
            'contact/email',
            'person/gender',
            'pref/language',
            'contact/postalCode/home',
            'contact/city/home',
            'contact/country/home',
            'media/image/default',
        ];

        try {
            return (string) $this->openIdClient->authUrl();
        } catch (\Throwable $exception) {
            throw new SocialAuthException('Unable to build the OpenID authorization URL.', 'aauth_social_provider_unavailable', 503);
        }
    }

    public function driverExchange(): Profile
    {
        if ($this->openIdClient->mode === 'cancel') {
            throw new SocialAuthException('OpenID authorization was cancelled.', 'aauth_social_cancelled', 400);
        }

        try {
            $valid = $this->openIdClient->validate();
        } catch (\Throwable $exception) {
            throw new SocialAuthException('OpenID validation failed.', 'aauth_social_provider_error', 400);
        }

        if (! $valid) {
            throw new SocialAuthException('OpenID returned an invalid response.', 'aauth_social_provider_error', 400);
        }

        if (! $this->openIdClient->identity) {
            throw new SocialAuthException('OpenID returned no stable identifier.', 'aauth_social_missing_subject', 400);
        }

        return $this->fetchUserProfile($this->openIdClient->getAttributes());
    }
}
