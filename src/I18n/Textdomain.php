<?php

declare(strict_types=1);

namespace AAuth\I18n;

final class Textdomain
{
    public const DOMAIN = 'aauth';

    public static function register(): void
    {
        add_action('init', [self::class, 'load'], 0);
        add_filter('lang_dir_for_domain', [self::class, 'languageDirectory'], 10, 3);
    }

    public static function load(): void
    {
        load_plugin_textdomain(self::DOMAIN, false, dirname(plugin_basename(AAUTH_FILE)) . '/languages');
    }

    public static function languageDirectory(
        mixed $path,
        mixed $domain,
        mixed $locale,
        ?string $externalDir = null,
        ?string $bundledDir = null
    ): mixed {
        if ($domain !== self::DOMAIN || ! is_string($locale) || $locale === '') {
            return $path;
        }

        $external = $externalDir ?? (defined('WP_LANG_DIR') ? (string) WP_LANG_DIR : '');
        $bundled = $bundledDir ?? (defined('AAUTH_PATH') ? (string) AAUTH_PATH . 'languages' : '');

        if ($external !== '') {
            $pluginsDir = rtrim($external, '/\\') . '/plugins/';
            $filename = self::DOMAIN . '-' . $locale;

            if (is_readable($pluginsDir . $filename . '.mo') || is_readable($pluginsDir . $filename . '.l10n.php')) {
                return $pluginsDir;
            }
        }

        return $bundled !== '' ? rtrim($bundled, '/\\') . '/' : $path;
    }
}
