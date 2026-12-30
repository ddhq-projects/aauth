<?php

declare(strict_types=1);

namespace AAuth\Auth;

interface Server
{
    public const CONTRACT = 1;
    public function ready(): bool;
    public function completeLogin(\WP_User $user, string $method): \WP_REST_Response|\WP_Error;
    public function authenticate(): array|\WP_Error;
}
