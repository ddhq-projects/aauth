<?php

declare(strict_types=1);

namespace AAuth\Social;

/**
 * Applies the shared account policy:
 * - existing identity -> its user;
 * - link -> only from an authenticated user, never auto-merges on email;
 * - email collision -> user signs in to the existing account;
 * - new user -> only with registration allowed, verified provider email and consent.
 */
final class AccountResolver
{
    public function __construct(
        private IdentityStore $identities,
        private UserGateway $users
    ) {
    }

    /**
     * @return array{status: string, user_id?: int, reason?: string}
     */
    public function resolve(Profile $profile, string $intent, ?int $currentUserId, bool $consent = false): array
    {
        $existing = $this->identities->find($profile->provider, $profile->issuer, $profile->subject);

        if ($existing !== null) {
            $ownerId = (int) $existing['user_id'];

            if ($intent === 'link') {
                if ($currentUserId === null || $currentUserId !== $ownerId) {
                    return ['status' => 'conflict', 'reason' => 'identity_bound_to_other_user'];
                }

                return ['status' => 'linked', 'user_id' => $ownerId];
            }

            return ['status' => 'login', 'user_id' => $ownerId];
        }

        if ($intent === 'link') {
            if ($currentUserId === null) {
                return ['status' => 'unauthorized', 'reason' => 'link_requires_authentication'];
            }

            $result = $this->identities->link($currentUserId, $profile);

            if ($result['status'] === 'conflict') {
                return ['status' => 'conflict', 'reason' => 'identity_bound_to_other_user'];
            }

            return ['status' => 'linked', 'user_id' => $currentUserId];
        }

        if ($intent !== 'login') {
            return ['status' => 'invalid', 'reason' => 'unsupported_intent'];
        }

        $email = $profile->email !== null ? trim($profile->email) : '';

        if ($email !== '' && $this->users->findByEmail($email) !== null) {
            // Never merge on a matching email: the owner must sign in to that
            // WordPress account and link the provider explicitly.
            return ['status' => 'needs_login', 'reason' => 'email_belongs_to_existing_user'];
        }

        if ($email === '' || ! is_email($email) || ! $profile->emailVerified) {
            return ['status' => 'needs_login', 'reason' => 'email_unavailable_or_unverified'];
        }

        if (! $this->users->registrationAllowed()) {
            return ['status' => 'registration_disabled', 'reason' => 'registration_disabled'];
        }

        if (! $consent) {
            return ['status' => 'consent_required', 'reason' => 'registration_consent_required'];
        }

        $userId = $this->users->create($email, $profile->displayName, $profile->provider);

        if ($userId <= 0) {
            return ['status' => 'registration_failed', 'reason' => 'user_creation_failed'];
        }

        $result = $this->identities->link($userId, $profile);

        if ($result['status'] === 'conflict') {
            return ['status' => 'conflict', 'reason' => 'identity_bound_to_other_user'];
        }

        return ['status' => 'created', 'user_id' => $userId];
    }
}
