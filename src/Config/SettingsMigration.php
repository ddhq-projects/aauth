<?php

declare(strict_types=1);

namespace AAuth\Config;

final class SettingsMigration
{
    private const LEGACY_PREFIX = 'AAUTH_SOCIAL_';
    private const PREFIX = 'AAUTH_';
    /** @var list<string> */
    private const DROPPED_KEYS = ['AAUTH_ALLOWED_REDIRECTS'];

    public static function migrate(): bool
    {
        $settings = get_option('aauth_settings', []);

        if (! is_array($settings)) {
            return false;
        }

        $migrated = self::migrateArray($settings);

        if ($migrated === $settings) {
            return false;
        }

        update_option('aauth_settings', $migrated);

        return true;
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function migrateArray(array $settings): array
    {
        $migrated = [];

        foreach ($settings as $key => $value) {
            if (! is_string($key)) {
                $migrated[$key] = $value;
                continue;
            }

            if (in_array($key, self::DROPPED_KEYS, true)) {
                continue;
            }

            if (! str_starts_with($key, self::LEGACY_PREFIX)) {
                $migrated[$key] = $value;
                continue;
            }

            $newKey = self::PREFIX . substr($key, strlen(self::LEGACY_PREFIX));

            if (in_array($newKey, self::DROPPED_KEYS, true)) {
                continue;
            }

            if (array_key_exists($newKey, $settings)) {
                continue;
            }

            $migrated[$newKey] = $value;
        }

        return $migrated;
    }
}
