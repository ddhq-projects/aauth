<?php

declare(strict_types=1);

namespace AAuth\Social;

use AAuth\Support\AuditLog;

final class LoginCompletion
{
    public function __construct(private AuditLog $audit)
    {
    }
    public function completeWpCookieLogin(\WP_User $user, string $provider): void
    {
        wp_set_current_user((int) $user->ID);
        wp_set_auth_cookie((int) $user->ID, true);
        do_action('wp_login', (string) $user->user_login, $user);
        $this->audit->record('login_succeeded', (int) $user->ID, ['method' => 'social', 'provider' => $provider, 'delivery' => 'wp_cookie']);
    }
}
