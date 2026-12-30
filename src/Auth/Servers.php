<?php

declare(strict_types=1);

namespace AAuth\Auth;

final class Servers
{
    private static ?Server $server = null;
    public static function register(Server $server): void
    {
        if (self::$server !== null) {
            throw new \LogicException('An authentication server is already registered.');
        }
        self::$server = $server;
    }
    public static function current(): ?Server
    {
        return self::$server;
    }
    public static function ready(): bool
    {
        return self::$server !== null && self::$server->ready();
    }
    public static function authenticate(): array|\WP_Error
    {
        return self::$server !== null ? self::$server->authenticate() : new \WP_Error('aauth_server_unavailable', __('Authentication server unavailable.', 'aauth'), ['status' => 503]);
    }
}
