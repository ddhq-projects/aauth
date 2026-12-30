<?php

declare(strict_types=1);

namespace AAuth\Social;

use AAuth\Config\Config;

final class WordPressUserGateway implements UserGateway
{
    public function __construct(private Config $config = new Config())
    {
    }

    public function findById(int $id): ?\WP_User
    {
        $user = get_user_by('id', $id);

        return $user instanceof \WP_User ? $user : null;
    }

    public function findByEmail(string $email): ?\WP_User
    {
        if ($email === '' || ! is_email($email)) {
            return null;
        }

        $user = get_user_by('email', $email);

        return $user instanceof \WP_User ? $user : null;
    }

    public function registrationAllowed(): bool
    {
        return (bool) get_option('users_can_register')
            || (bool) $this->config->get('AAUTH_SOCIAL_REGISTER_ALLOW');
    }

    public function defaultRole(): string
    {
        $configured = trim((string) $this->config->get('AAUTH_SOCIAL_REGISTER_ROLE'));
        $role = $configured !== '' ? $configured : (string) get_option('default_role', 'subscriber');
        $role = (string) apply_filters('aauth/social/register_role', $role);

        if (function_exists('wp_roles') && ! wp_roles()->is_role($role)) {
            $role = (string) get_option('default_role', 'subscriber');
        }

        return $role !== '' ? $role : 'subscriber';
    }

    public function create(string $email, string $displayName, string $provider): int
    {
        $base = sanitize_user(strtok($email, '@') ?: 'user', true);
        $base = $base !== '' ? $base : 'user';
        $username = $base . '-' . sanitize_key($provider);
        $suffix = 1;

        while (username_exists($username)) {
            $username = $base . '-' . sanitize_key($provider) . '-' . $suffix;
            $suffix++;
        }

        $userId = wp_insert_user([
            'user_login' => $username,
            'user_email' => $email,
            'display_name' => $displayName !== '' ? $displayName : $username,
            'nickname' => $displayName !== '' ? $displayName : $username,
            'user_pass' => wp_generate_password(48, true, true),
            'role' => $this->defaultRole(),
        ]);

        if (is_wp_error($userId)) {
            return 0;
        }

        $userId = (int) $userId;
        update_user_meta($userId, 'aauth_social_only', '1');

        return $userId;
    }

    public function hasPasswordLogin(int $userId): bool
    {
        // Users created from a social profile receive a random throwaway
        // password; they must link another method before unlinking the only one.
        return (string) get_user_meta($userId, 'aauth_social_only', true) !== '1';
    }

    public function verifyPassword(int $userId, string $password): bool
    {
        $user = $this->findById($userId);

        if (! $user instanceof \WP_User || $password === '') {
            return false;
        }

        return wp_check_password($password, (string) $user->user_pass, $userId);
    }
}
