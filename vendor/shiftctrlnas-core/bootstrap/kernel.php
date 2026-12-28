<?php

/**
 * Kernel runtime bootstrap — required once, by ShiftCtrlNas_Core_Versions::load(), from
 * the copy that won the version election (vendor/shiftctrlnas-core/ in each plugin).
 */

defined('ABSPATH') || exit;

// ── SemVer Bootloader ──────────────────────────────
define('SHIFTCTRLNAS_CORE_VERSION', require __DIR__ . '/version.php');
define('SHIFTCTRLNAS_CORE_ENGINE_API_VERSION', '1.2.0');
define('SHIFTCTRLNAS_CORE_SCHEMA_VERSION', 1);
// Since 1.2.0 the kernel holds no updater and no licence code: they live in
// shiftctrlnas-pro-core, bundled in the Pro add-ons, which boots only when this is defined.
define('SHIFTCTRLNAS_CORE_SPLIT', true);

define('SHIFTCTRLNAS_CORE_PATH', trailingslashit(dirname(__DIR__)));
// plugins_url() resolves the folder that contains its second argument; __DIR__ is
// bootstrap/, so this is the URL of the kernel root.
define('SHIFTCTRLNAS_CORE_URL', trailingslashit(plugins_url('', __DIR__)));

// Store site (update manifests, product links). Overridable from wp-config.php.
if (!defined('SHIFTCTRLNAS_PRODUCT_SITE_URL')) {
    define('SHIFTCTRLNAS_PRODUCT_SITE_URL', 'https://www.shiftctrlnas.com');
}

// ── Error Codes (Appendix B) ────────────────────────
define('SHIFTCTRLNAS_ERR_CORE_MISSING', 'SHIFTCTRLNAS_ERR_CORE_MISSING');
define('SHIFTCTRLNAS_ERR_MIGRATION_FAILED', 'SHIFTCTRLNAS_ERR_MIGRATION_FAILED');
define('SHIFTCTRLNAS_ERR_ROLLBACK_NO_DOWN', 'SHIFTCTRLNAS_ERR_ROLLBACK_NO_DOWN');
define('SHIFTCTRLNAS_ERR_BRAND_INVALID', 'SHIFTCTRLNAS_ERR_BRAND_INVALID');
define('SHIFTCTRLNAS_ERR_ENGINE_API_MISMATCH', 'SHIFTCTRLNAS_ERR_ENGINE_API_MISMATCH');
define('SHIFTCTRLNAS_ERR_PACKAGE_VERIFICATION_FAILED', 'SHIFTCTRLNAS_ERR_PACKAGE_VERIFICATION_FAILED');
define('SHIFTCTRLNAS_ERR_LOCK_STALE', 'SHIFTCTRLNAS_ERR_LOCK_STALE');
define('SHIFTCTRLNAS_ERR_REST_PERMISSION', 'SHIFTCTRLNAS_ERR_REST_PERMISSION');

// ── PSR-4 Autoloader (kernel owns ShiftCtrlNas\Core\*) ───────
require_once SHIFTCTRLNAS_CORE_PATH . 'src/Core/Autoloader.php';
\ShiftCtrlNas\Core\Autoloader::register('ShiftCtrlNas\Core', SHIFTCTRLNAS_CORE_PATH . 'src/Core/');
spl_autoload_register([\ShiftCtrlNas\Core\Autoloader::class, 'load']);

// ── Boot Kernel Engines ────────────────────────────
// Normally loaded during plugins_loaded:1, so priority 5 is still ahead. When
// loaded from an activation callback, plugins_loaded is over: boot now.
if (did_action('plugins_loaded') && !doing_action('plugins_loaded')) {
    \ShiftCtrlNas\Core\Core::boot();
} else {
    add_action('plugins_loaded', [\ShiftCtrlNas\Core\Core::class, 'boot'], 5);
}
