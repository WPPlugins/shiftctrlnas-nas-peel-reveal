<?php
/**
 * Plugin Name:       Nas Peel Reveal by ShiftCtrlNas
 * Plugin URI:        https://www.shiftctrlnas.com/plugins/nas-peel-reveal
 * Description:       A WordPress image reveal plugin: the top image peels away on hover to show a title and text, placed with a block or a shortcode.
 * Version:           1.0.0
 * Author:            ShiftCtrlNas
 * Author URI:        https://www.shiftctrlnas.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Text Domain:       shiftctrlnas-nas-peel-reveal
 * Domain Path:       /languages
 */

defined('ABSPATH') || exit;

define('SHIFTCTRLNAS_NAS_PEEL_REVEAL_VERSION', '1.0.0');
define('SHIFTCTRLNAS_NAS_PEEL_REVEAL_PATH', plugin_dir_path(__FILE__));
define('SHIFTCTRLNAS_NAS_PEEL_REVEAL_URL', plugin_dir_url(__FILE__));
define('SHIFTCTRLNAS_NAS_PEEL_REVEAL_SLUG', 'shiftctrlnas-nas-peel-reveal');
define('SHIFTCTRLNAS_NAS_PEEL_REVEAL_FILE', __FILE__);

// The bundled ShiftCtrlNas kernel.
if (is_file(__DIR__ . '/vendor/shiftctrlnas-core/bootstrap/loader.php')) {
    require_once __DIR__ . '/vendor/shiftctrlnas-core/bootstrap/loader.php';
}

(static function (array $config): void {
    add_action('plugins_loaded', static function () use ($config) {
        if (class_exists('ShiftCtrlNas_Core_Versions', false) && ShiftCtrlNas_Core_Versions::load()) {
            \ShiftCtrlNas\Core\Engines\PluginBootstrap::boot($config);
        }
    }, 20);

    // On activation plugins_loaded has already run, so load the kernel first.
    register_activation_hook($config['file'], static function () use ($config) {
        if (class_exists('ShiftCtrlNas_Core_Versions', false) && ShiftCtrlNas_Core_Versions::load()) {
            \ShiftCtrlNas\Core\Engines\PluginBootstrap::activate($config);
        }
    });

    register_deactivation_hook($config['file'], static function () use ($config) {
        if (class_exists('ShiftCtrlNas_Core_Versions', false) && ShiftCtrlNas_Core_Versions::load()) {
            \ShiftCtrlNas\Core\Engines\PluginBootstrap::deactivate($config);
        }
    });
})([
    'slug'        => 'shiftctrlnas-nas-peel-reveal',
    'name'        => 'ShiftCtrlNas Nas Peel Reveal',
    'namespace'   => 'ShiftCtrlNas\\NasPeelReveal',
    'version'     => SHIFTCTRLNAS_NAS_PEEL_REVEAL_VERSION,
    'file'        => SHIFTCTRLNAS_NAS_PEEL_REVEAL_FILE,
    'path'        => SHIFTCTRLNAS_NAS_PEEL_REVEAL_PATH,
    'text_domain' => 'shiftctrlnas-nas-peel-reveal',
]);
