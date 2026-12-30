<?php

declare(strict_types=1);

namespace AAuth\Social;

final class Profile
{
    public function __construct(
        public readonly string $provider,
        public readonly string $issuer,
        public readonly string $subject,
        public readonly string $displayName,
        public readonly ?string $email = null,
        public readonly bool $emailVerified = false,
        public readonly ?string $avatarUrl = null
    ) {
    }

    public function canonicalKey(): string
    {
        return hash('sha256', $this->provider . "\0" . $this->issuer . "\0" . $this->subject);
    }

    /**
     * @return array{provider: string, issuer: string, subject: string, display_name: string, email: string|null, email_verified: bool, avatar_url: string|null}
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'issuer' => $this->issuer,
            'subject' => $this->subject,
            'display_name' => $this->displayName,
            'email' => $this->email,
            'email_verified' => $this->emailVerified,
            'avatar_url' => $this->avatarUrl,
        ];
    }
}
