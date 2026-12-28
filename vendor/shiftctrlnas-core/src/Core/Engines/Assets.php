<?php

namespace ShiftCtrlNas\Core\Engines;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\Admin\Dashboard;

/**
 * Centralized wp_enqueue_* manager with deduplication.
 * Every asset is enqueued ONCE by the kernel. Child products declare their
 * dependency but do not ship their own copy.
 */
class Assets
{
    /**
     * Handle of the kernel's shared admin script and style (assets/js/shiftctrlnas-admin.js,
     * assets/css/shiftctrlnas-admin.css): the dismiss buttons of the Getting Started
     * cards, the sidebar boxes and the Pro panel, and the look of the first two on
     * screens without the Nas UI. Loaded on Nas screens, and on any other screen
     * only while one of those pieces is shown there (use_admin()).
     */
    public const ADMIN_HANDLE = 'shiftctrlnas-admin';

    private static array $enqueued = [];

    /**
     * Register admin assets. Called from Core::boot().
     */
    public static function register_admin(): void
    {
        add_action('admin_enqueue_scripts', [self::class, 'register_shared'], 1);
        add_action('admin_enqueue_scripts', static function () {
            // No other admin page is restyled, and none but these loads the shared files.
            if (Dashboard::is_shiftctrlnas_page() || Dashboard::is_nas_taxonomy_screen()) {
                self::use_admin();
            }
        });
    }

    /** Register (not enqueue) the shared admin script and style. */
    public static function register_shared(): void
    {
        wp_register_style(self::ADMIN_HANDLE, SHIFTCTRLNAS_CORE_URL . 'assets/css/shiftctrlnas-admin.css', [], SHIFTCTRLNAS_CORE_VERSION);
        wp_register_script(self::ADMIN_HANDLE, SHIFTCTRLNAS_CORE_URL . 'assets/js/shiftctrlnas-admin.js', [], SHIFTCTRLNAS_CORE_VERSION, true);
        wp_localize_script(self::ADMIN_HANDLE, 'shiftctrlnasAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonces'  => [
                'onboarding' => wp_create_nonce('shiftctrlnas_dismiss_onboarding'),
                'sidebar'    => wp_create_nonce('shiftctrlnas_dismiss_sidebar_metabox'),
                'proPanel'   => wp_create_nonce('shiftctrlnas_dismiss_pro_panel'),
            ],
        ]);
    }

    /**
     * Enqueue the shared admin script and style on this screen. Safe to call
     * more than once, and from admin_notices or a meta box (then they print in
     * the footer).
     */
    public static function use_admin(): void
    {
        if (!wp_script_is(self::ADMIN_HANDLE, 'registered')) {
            self::register_shared();
        }
        wp_enqueue_style(self::ADMIN_HANDLE);
        wp_enqueue_script(self::ADMIN_HANDLE);
    }

    /**
     * Enqueue an asset with deduplication. Safe to call multiple times for the same handle.
     *
     * $context names where the asset is used: 'frontend', 'admin' or 'editor'
     * (see CONTEXT_HOOKS). Called while that WordPress hook is running, the asset
     * is enqueued immediately; called earlier, it is enqueued when the hook fires.
     *
     * @throws \InvalidArgumentException on an unknown context (a silent no-op hid
     *         this mistake before: assets were hooked to a hook that never fires).
     */
    public static function enqueue(string $context, string $handle, string $src, array $deps = [], ?string $version = null): void
    {
        $hook = self::CONTEXT_HOOKS[$context] ?? null;
        if ($hook === null) {
            throw new \InvalidArgumentException(
                esc_html("Unknown asset context '{$context}'. Use one of: " . implode(', ', array_keys(self::CONTEXT_HOOKS)) . '.')
            );
        }
        if (isset(self::$enqueued[$handle])) {
            return;
        }
        self::$enqueued[$handle] = true;

        $version = $version ?? SHIFTCTRLNAS_CORE_VERSION;
        $load = static function () use ($handle, $src, $deps, $version): void {
            if (str_ends_with($src, '.js')) {
                wp_enqueue_script($handle, $src, $deps, $version, true);
            } else {
                wp_enqueue_style($handle, $src, $deps, $version);
            }
        };

        if (doing_action($hook)) {
            $load();
        } else {
            add_action($hook, $load);
        }
    }

    /** Asset context => the WordPress hook where its assets must be enqueued. */
    private const CONTEXT_HOOKS = [
        'frontend' => 'wp_enqueue_scripts',
        'admin'    => 'admin_enqueue_scripts',
        'editor'   => 'enqueue_block_editor_assets',
    ];
}
