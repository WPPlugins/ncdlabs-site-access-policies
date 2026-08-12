<?php

declare(strict_types=1);

/**
 * Plugin Name:       ncdLabs Site Access Policies
 * Plugin URI:        https://ncdlabs.com/ncdlabs-site-access-policies/
 * Description:       Modern Identity and Access Management for WordPress — policy-based site, hostname, and path protection with passwords, WordPress users, and Pro passkeys.
 * Version:           1.0.7
 * Requires at least: 6.8
 * Requires PHP:      8.3
 * Author:            Lou Grossi
 * Author URI:        https://ncdlabs.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ncdlabs-site-access-policies
 * Domain Path:       /languages
 *
 * @package WPAccessPolicyManager
 */

namespace WPAccessPolicyManager;

if (! defined('ABSPATH')) {
    exit;
}

/*
 * Legacy identifiers (WPAPM_*, wpapm_*, WPAccessPolicyManager\, REST wpapm/v1)
 * are retained intentionally so upgrades from beta/dev installs keep options,
 * tables, cron hooks, cookies, and capabilities. Do not rename persisted keys.
 */
define('WPAPM_VERSION', '1.0.7');
define('WPAPM_PLUGIN_FILE', __FILE__);
define('WPAPM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WPAPM_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WPAPM_PLUGIN_BASENAME', plugin_basename(__FILE__));

$wpapm_autoload = WPAPM_PLUGIN_DIR . 'vendor/autoload.php';

if (file_exists($wpapm_autoload)) {
    require_once $wpapm_autoload;
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'WPAccessPolicyManager\\';
        if (! str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $file = WPAPM_PLUGIN_DIR . 'src/' . str_replace('\\', '/', $relative) . '.php';

        if (file_exists($file)) {
            require_once $file;
        }
    });
}

require_once WPAPM_PLUGIN_DIR . 'src/Bootstrap/container.php';
require_once WPAPM_PLUGIN_DIR . 'src/Bootstrap/Activator.php';
require_once WPAPM_PLUGIN_DIR . 'src/Bootstrap/Hooks.php';

register_activation_hook(__FILE__, [Bootstrap\Activator::class, 'activate']);
register_deactivation_hook(__FILE__, [Bootstrap\Activator::class, 'deactivate']);

Bootstrap\Hooks::register(wpapm_container());
