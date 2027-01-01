<?php

/**
 * Plugin Name: AAuth
 * Description: Social login and magic-link sign-in using your existing WordPress users. Server authentication is available through addons.
 * Plugin ID: did:plc:za2truzcfsikfjstwighghky
 * Plugin URI: https://github.com/ddhq-projects/aauth
 * Update URI: https://github.com/ddhq-projects/aauth
 * GitHub Plugin URI: https://github.com/ddhq-projects/aauth
 * Primary Branch: main
 * Release Asset: true
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Author: Delta Development
 * Author URI: https://ddhq.site
 * License: GPL-2.0-or-later
 * Text Domain: aauth
 * Domain Path: /languages
 * Version: 0.3.6
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

define('AAUTH_VERSION', '0.3.6');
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

/**
 * Return the shared plugin instance and its typed service API.
 *
 * Prefer calling on init or plugins_loaded after priority 10; an earlier call
 * boots the plugin immediately through Plugin::instance().
 */
function aauth(): \AAuth\Plugin
{
    return \AAuth\Plugin::instance();
}

register_activation_hook(AAUTH_FILE, [AAuth\Plugin::class, 'activate']);
register_deactivation_hook(AAUTH_FILE, [AAuth\Plugin::class, 'deactivate']);

add_action('plugins_loaded', [AAuth\Plugin::class, 'boot']);
