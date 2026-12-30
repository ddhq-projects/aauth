<?php

declare(strict_types=1);

namespace AAuth\Social;

use AAuth\Config\Config;
use AAuth\Config\Schema;
use AAuth\Plugin;
use AAuth\Social\Http\HttpClientInterface;
use AAuth\Social\Http\SaloonHttpClient;

/**
 * Stable public surface for social provider addons. Versioned by
 * {@see self::VERSION}; addons must check compatibility before bootstrapping
 * their runtime code.
 */
final class CoreApi
{
    public const VERSION = '1';
    public const MIN_CORE_VERSION = '0.2.0';

    public static function isCompatible(string $expectedContract = self::VERSION): bool
    {
        return defined('AAUTH_VERSION')
            && version_compare((string) AAUTH_VERSION, self::MIN_CORE_VERSION, '>=')
            && self::VERSION === $expectedContract;
    }

    public static function http(): HttpClientInterface
    {
        return new SaloonHttpClient();
    }

    public static function config(): Config
    {
        return Plugin::instance()->config();
    }

    public static function providers(): ProviderRegistry
    {
        return Plugin::instance()->providers();
    }

    /**
     * Register addon config definitions; they use the same
     * constant -> env -> admin -> default cascade as core settings.
     *
     * @param array<string, array<string, mixed>> $definitions
     */
    public static function registerSchema(array $definitions): void
    {
        Schema::register($definitions);
    }
}
