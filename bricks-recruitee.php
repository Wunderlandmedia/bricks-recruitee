<?php
/**
 * Plugin Name: Bricks Recruitee
 * Plugin URI: https://github.com/Wunderlandmedia/bricks-recruitee
 * Description: Integrates with Recruitee's API to create a job board website using Bricks Builder.
 * Version: 1.0.0
 * Author: Wunderlandmedia
 * Author URI: https://github.com/Wunderlandmedia
 * License: MIT
 * License URI: https://opensource.org/licenses/MIT
 * Text Domain: bricks-recruitee
 * Domain Path: /languages
 */

// Prevent direct access
if (!defined('WPINC')) {
    die('Direct access not allowed.');
}

// Define plugin constants
define('BRICKS_RECRUITEE_VERSION', '1.0.0');
define('BRICKS_RECRUITEE_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('BRICKS_RECRUITEE_PLUGIN_URL', plugin_dir_url(__FILE__));
define('BRICKS_RECRUITEE_MIN_PHP_VERSION', '7.4');
define('BRICKS_RECRUITEE_MIN_WP_VERSION', '5.6');

// Version and dependency checks
function bricks_recruitee_compatibility_check() {
    if (version_compare(PHP_VERSION, BRICKS_RECRUITEE_MIN_PHP_VERSION, '<')) {
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die(
            sprintf(
                'Bricks Recruitee requires PHP version %s or higher. Your current version is %s.',
                BRICKS_RECRUITEE_MIN_PHP_VERSION,
                PHP_VERSION
            )
        );
    }

    if (version_compare($GLOBALS['wp_version'], BRICKS_RECRUITEE_MIN_WP_VERSION, '<')) {
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die(
            sprintf(
                'Bricks Recruitee requires WordPress version %s or higher. Your current version is %s.',
                BRICKS_RECRUITEE_MIN_WP_VERSION,
                $GLOBALS['wp_version']
            )
        );
    }
}

// Composer autoloader — load early so classes are available for activation hooks
$bricks_recruitee_autoloader = BRICKS_RECRUITEE_PLUGIN_DIR . 'vendor/autoload.php';
if (file_exists($bricks_recruitee_autoloader)) {
    require_once $bricks_recruitee_autoloader;
}

// Initialize plugin
function bricks_recruitee_init() {
    bricks_recruitee_compatibility_check();

    if (!class_exists('BricksRecruitee\Core\BricksRecruitee')) {
        wp_die('Composer autoloader not found. Please run composer install in the plugin directory.');
    }

    try {
        $plugin = new BricksRecruitee\Core\BricksRecruitee();
        $plugin->run();
    } catch (\Exception $e) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Bricks Recruitee Plugin Error: ' . $e->getMessage());
        }
        add_action('admin_notices', function() use ($e) {
            printf(
                '<div class="notice notice-error"><p>%s</p></div>',
                esc_html('Bricks Recruitee plugin encountered an error. Please check error logs for details.')
            );
        });
    }
}

// Hook initialization after all plugins are loaded
add_action('plugins_loaded', 'bricks_recruitee_init');

// Register activation/deactivation hooks
register_activation_hook(__FILE__, [BricksRecruitee\Core\BricksRecruitee::class, 'activate']);
register_deactivation_hook(__FILE__, [BricksRecruitee\Core\BricksRecruitee::class, 'deactivate']);
