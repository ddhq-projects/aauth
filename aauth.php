<?php

/**
 * Plugin Name: AAuth
 * Description: A self-hosted authentication suite for WordPress. The initial release provides secure JWT authentication with rotating refresh tokens.
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Author: aauth contributors
 * License: GPL-2.0-or-later
 * Text Domain: aauth
 * Domain Path: /languages
 * Version: 0.3.2
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

define('AAUTH_VERSION', '0.3.2');
define('AAUTH_FILE', __FILE__);
define('AAUTH_PATH', plugin_dir_path(__FILE__));
define('AAUTH_URL', plugin_dir_url(__FILE__));

$autoload = AAUTH_PATH . 'vendor/autoload.php';

if (is_readable($autoload)) {
    $loader = require_once $autoload;

    if ($loader instanceof \Composer\Autoload\ClassLoader) {
        // Prefer this package's pinned libraries (HybridAuth 3.13, Saloon 4)
        // over any older HybridAuth autoloader registered by legacy plugins.
        $loader->register(true);
    }
}

spl_autoload_register(
    static function (string $class): void {
        $prefix = 'AAuth\\';

        if (! str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $file = AAUTH_PATH . 'src/' . str_replace('\\', '/', $relative) . '.php';

        if (is_readable($file)) {
            require $file;
        }
    }
);

register_activation_hook(AAUTH_FILE, [AAuth\Plugin::class, 'activate']);
register_deactivation_hook(AAUTH_FILE, [AAuth\Plugin::class, 'deactivate']);

add_action('plugins_loaded', [AAuth\Plugin::class, 'boot']);
