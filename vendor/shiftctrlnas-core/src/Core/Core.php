<?php

namespace ShiftCtrlNas\Core;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\Engines\Assets;
use ShiftCtrlNas\Core\Engines\BrandEngine;
use ShiftCtrlNas\Core\Engines\Logger;
use ShiftCtrlNas\Core\Engines\MigrationEngine;
use ShiftCtrlNas\Core\Admin\AdminTheme;
use ShiftCtrlNas\Core\Admin\Dashboard;
use ShiftCtrlNas\Core\Admin\EditScreen;
use ShiftCtrlNas\Core\Admin\NativeUI\SidebarMetaBox;
use ShiftCtrlNas\Core\Admin\OnboardingEngine;
use ShiftCtrlNas\Core\Admin\PluginLinks;
use ShiftCtrlNas\Core\Admin\ProPanel;
use ShiftCtrlNas\Core\Admin\ReviewRequest;

class Core
{
    private static bool $booted = false;

    /**
     * Boot the kernel (WordPress plugins_loaded, priority 5):
     *
     *   BrandEngine::load()      brand.json → static cache + transient (menu icon)
     *   Assets::register_admin() the shared admin script and style
     *   MigrationEngine::boot()  admin_init + upgrader hooks
     *   Logger::boot()           the log table and its daily clean-up
     *   admin pages              Nas menu and dashboard, Nas UI look, edit screens,
     *                            onboarding, sidebar boxes, plugin row links,
     *                            review request, Pro panel
     *
     * No updater and no licence hub: a site with free plugins only makes no
     * request to the store or a seller. With a Pro add-on, shiftctrlnas-pro-core
     * boots on shiftctrlnas_core_loaded (end of this method) and adds both.
     */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }

        self::$booted = true;

        // Translations: a built kernel copy uses its plugin's text domain (written in by
        // the Bundler), which the plugin loads; the kernel loads no domain of its own.

        // ── Brand — must load first (all downstream engines need tokens) ──
        BrandEngine::load();

        // ── Assets — register shared CSS/JS enqueue hooks ──
        Assets::register_admin();

        // ── Plugin deletion — keep this request working once the files are gone ──
        add_action('delete_plugin', static function (string $pluginFile): void {
            Autoloader::preload_under(WP_PLUGIN_DIR . '/' . dirname($pluginFile));
        });

        // ── Engines — register hooks only (boot methods are lightweight) ──
        MigrationEngine::boot();       // admin_init + upgrader_process_complete listeners
        Logger::boot();                // Ensure log table exists

        // ── Admin pages — register admin_menu hooks ──
        Dashboard::boot();             // Nas menu and dashboard (priority 5)
        AdminTheme::boot();            // Nas UI look + per-user Light/Dark on Nas screens
        EditScreen::boot();            // Shared edit-screen layout for registered Nas post types
        OnboardingEngine::boot();      // Getting Started cards and Help tabs on matching screens
        SidebarMetaBox::boot();        // Reusable inspector sidebar meta boxes
        ProPanel::boot();              // the one Pro panel of a plugin screen (dismiss handler)
        if (is_admin()) {
            PluginLinks::boot();       // Docs / More plugins under each suite plugin
            ReviewRequest::boot();     // one wordpress.org review request, own screen, after real use
        }

        /**
         * Fires when the kernel is fully loaded — all engines booted, brand loaded.
         *
         * Child plugins can hook here instead of plugins_loaded for a guaranteed
         * kernel-ready state. Most plugins use PluginBootstrap::boot() at
         * plugins_loaded:20 which checks kernel availability internally.
         */
        do_action('shiftctrlnas_core_loaded');
    }
}
