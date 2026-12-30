<?php

declare(strict_types=1);

namespace AAuth\Social\Providers\Hybrid;

use AAuth\Social\SocialAuthException;

/**
 * Exposes only the pieces the core orchestrator needs from a HybridAuth
 * OAuth2 provider — no redirect-and-exit authenticate() call and no PHP
 * session storage.
 */
trait HybridDriverTrait
{
    public function driverAuthorizationUrl(): string
    {
        return $this->getAuthorizeUrl([]);
    }

    public function driverExchangeCode(string $code, string $state): \Hybridauth\User\Profile
    {
        $storedState = $this->getStoredData('authorization_state');

        if ($this->supportRequestState && (! is_string($storedState) || $storedState === '' || ! hash_equals($storedState, $state))) {
            throw new SocialAuthException('Invalid or already consumed authorization state.', 'aauth_social_invalid_state', 400);
        }

        try {
            $response = $this->exchangeCodeForAccessToken($code);
            $this->validateAccessTokenExchange($response);

            return $this->getUserProfile();
        } catch (\Hybridauth\Exception\Exception $exception) {
            throw new SocialAuthException('Provider authorization failed.', 'aauth_social_provider_error', 400);
        }
    }
}
