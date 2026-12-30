<?php

declare(strict_types=1);

namespace AAuth\Social;

interface UserGateway
{
    public function findById(int $id): ?\WP_User;

    public function findByEmail(string $email): ?\WP_User;

    public function registrationAllowed(): bool;

    public function defaultRole(): string;

    public function create(string $email, string $displayName, string $provider): int;

    public function hasPasswordLogin(int $userId): bool;

    public function verifyPassword(int $userId, string $password): bool;
}
