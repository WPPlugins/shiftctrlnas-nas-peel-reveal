<?php

namespace ShiftCtrlNas\Core\Engines;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\PluginLifecycle;

/**
 * Shared boot sequence for all ShiftCtrlNas suite plugins.
 *
 * Replaces ~25 lines of duplicated guard + compatibility + autoloader + init
 * logic in each plugin entry point with a single declarative call, made from
 * the main file on plugins_loaded:20 once ShiftCtrlNas_Core_Versions::load() succeeds
 * (see the scaffold template / any plugin main file):
 *
 *   PluginBootstrap::boot([
 *       'slug'        => 'shiftctrlnas-my-plugin',
 *       'name'        => 'Nas My Plugin',
 *       'namespace'   => 'ShiftCtrlNas\\NasMyPlugin',
 *       'version'     => SHIFTCTRLNAS_NASMYPLUGIN_VERSION,
 *       'file'        => SHIFTCTRLNAS_NASMYPLUGIN_FILE,
 *       'path'        => SHIFTCTRLNAS_NASMYPLUGIN_PATH,
 *       'text_domain' => 'shiftctrlnas-my-plugin',
 *   ]);
 *
 * Guards run immediately; the plugin itself (textdomain, upgrade, Plugin::init)
 * starts on init:0 — WordPress requires translations to be loaded at init or
 * later, and plugins build translated settings/labels while they boot.
 */
class PluginBootstrap
{
    /** @var array<string, string> folder slug => version of every plugin that passed its guards */
    private static array $booted = [];

    /** Version of a suite plugin that booted on this request, or null (inactive, or a guard stopped it). */
    public static function booted(string $slug): ?string
    {
        return self::$booted[$slug] ?? null;
    }

    /**
     * Boot a child plugin.
     *
     * Handles, now: kernel guard → compatibility check → dependency check →
     * brand fallback → autoloader. Then on init:0: textdomain → upgrade → Plugin::init.
     *
     * Config keys:
     *   - slug, name, namespace, version, file, path, text_domain, api_version
     *   - requires_shiftctrlnas_plugins: string[]  (optional, dashboard slugs of required plugins)
     */
    public static function boot(array $config): void
    {
        $slug       = $config['slug'] ?? '';
        $name       = $config['name'] ?? $slug;
        $namespace  = $config['namespace'] ?? '';
        $version    = $config['version'] ?? '0.0.0';
        $file       = $config['file'] ?? '';
        $path       = $config['path'] ?? '';
        $textdomain = $config['text_domain'] ?? $slug;
        $api        = $config['api_version'] ?? '^1.0';
        $requires   = $config['requires_shiftctrlnas_plugins'] ?? [];

        // ── Kernel Guard ──────────────────────────────
        if (!defined('SHIFTCTRLNAS_CORE_VERSION') || version_compare(SHIFTCTRLNAS_CORE_VERSION, '1.0.0', '<')) {
            add_action('admin_notices', function () use ($name) {
                /* translators: %s: plugin name */
                $text = __('<strong>%s</strong> could not start because part of it is missing. Delete the plugin and install it again.', 'shiftctrlnas-nas-peel-reveal');
                printf('<div class="notice notice-error"><p>%s</p></div>', wp_kses(sprintf($text, esc_html($name)), ['strong' => []]));
            });
            return;
        }

        // ── Engine API Compatibility ──────────────────
        if (!class_exists('\\ShiftCtrlNas\\Core\\Compatibility') || !\ShiftCtrlNas\Core\Compatibility::verify($api)) {
            add_action('admin_notices', function () use ($name) {
                /* translators: %s: plugin name */
                $text = __('<strong>%s</strong> is paused because your other ShiftCtrlNas plugins are out of date. Update all of them in Dashboard → Updates.', 'shiftctrlnas-nas-peel-reveal');
                printf('<div class="notice notice-error"><p>%s</p></div>', wp_kses(sprintf($text, esc_html($name)), ['strong' => []]));
            });
            return;
        }

        // ── Inter-Plugin Dependency Check ─────────────
        if (!empty($requires) && is_array($requires)) {
            $missing = self::check_plugin_dependencies($requires);
            if (!empty($missing)) {
                add_action('admin_notices', function () use ($name, $missing) {
                    $list = implode(', ', array_map('esc_html', $missing));
                    /* translators: 1: plugin name, 2: comma-separated list of plugin names */
                    $text = __('<strong>%1$s</strong> needs these ShiftCtrlNas plugins: %2$s. Please install and activate them.', 'shiftctrlnas-nas-peel-reveal');
                    printf('<div class="notice notice-error"><p>%s</p></div>', wp_kses(sprintf($text, esc_html($name), $list), ['strong' => []]));
                });
                return;
            }
        }

        // ── Autoloader ────────────────────────────────
        if ($namespace && $path) {
            \ShiftCtrlNas\Core\Autoloader::register($namespace, $path . '/src');
        }

        self::$booted[$slug] = $version;

        add_action('init', static function () use ($slug, $name, $namespace, $version, $file, $textdomain) {
            self::start($slug, $name, $namespace, $version, $file, $textdomain);
        }, 0);
    }

    /**
     * Start the plugin on init:0: translations, version upgrade, Plugin::init.
     */
    private static function start(string $slug, string $name, string $namespace, string $version, string $file, string $textdomain): void
    {
        // ── Textdomain ────────────────────────────────
        if ($textdomain && $file) {
            load_plugin_textdomain($textdomain, false, dirname(plugin_basename($file)) . '/languages');
        }

        $pluginClass = $namespace . '\\Plugin';

        // ── Activation that did not finish (see activate()) ─
        if (get_transient(self::activationFailedKey($slug)) !== false) {
            add_action('admin_notices', function () use ($name) {
                if (current_user_can('activate_plugins')) {
                    /* translators: %s: plugin name */
                    $text = __('<strong>%s</strong> could not finish setting itself up. Turn it off and on again in Plugins. If this message stays, contact support.', 'shiftctrlnas-nas-peel-reveal');
                    printf('<div class="notice notice-error"><p>%s</p></div>', wp_kses(sprintf($text, esc_html($name)), ['strong' => []]));
                }
            });
        }

        // ── Version Tracking (before init so migrations run first) ─
        if (class_exists($pluginClass) && is_subclass_of($pluginClass, PluginLifecycle::class)) {
            $versionKey    = self::versionKey($slug);
            $storedVersion = get_option($versionKey, '0.0.0');

            if ($storedVersion === '0.0.0') {
                // This site never ran the activation routine: WordPress runs it on one site
                // only when a network activates a plugin, and never for a site added later.
                // Set it up once, on wp_loaded: every plugin's post types are registered by
                // then, so the rewrite rules it flushes are complete. Not while a failed
                // activation waits for its retry (the notice above says so).
                if (get_transient(self::activationFailedKey($slug)) === false) {
                    add_action('wp_loaded', static function () use ($pluginClass, $slug, $version) {
                        self::setUp($pluginClass, $slug, $version);
                    });
                }
            } elseif ($storedVersion !== $version) {
                $upgraded = !method_exists($pluginClass, 'upgrade')
                    || self::upgrade($pluginClass, $slug, $name, $storedVersion, $version);
                if ($upgraded) {
                    update_option($versionKey, $version);
                }
            }
        }

        if (class_exists($pluginClass) && method_exists($pluginClass, 'init')) {
            $pluginClass::init();
        }
    }

    /**
     * Run a plugin's upgrade. A failed upgrade must not take the site down: this
     * runs on every request, visitors' too. The version stays unmarked, so it is
     * tried again, at most hourly, and the admin is told.
     */
    private static function upgrade(string $pluginClass, string $slug, string $name, string $from, string $to): bool
    {
        $retryKey = 'shiftctrlnas_' . $slug . '_upgrade_retry';
        // The wait is for this target version only: a newer release (the fix) tries at once.
        if (get_transient($retryKey) !== $to) {
            try {
                $pluginClass::upgrade($from, $to);
                return true;
            } catch (\Throwable $e) {
                Logger::error('upgrade', "'{$slug}' {$from} to {$to} failed: {$e->getMessage()}");
                set_transient($retryKey, $to, HOUR_IN_SECONDS);
            }
        }

        add_action('admin_notices', function () use ($name) {
            if (current_user_can('update_plugins')) {
                /* translators: %s: plugin name */
                $text = __('<strong>%s</strong> could not finish updating and will try again within the hour. If this stays here, contact support.', 'shiftctrlnas-nas-peel-reveal');
                printf('<div class="notice notice-error"><p>%s</p></div>', wp_kses(sprintf($text, esc_html($name)), ['strong' => []]));
            }
        });
        return false;
    }

    /**
     * Run the plugin's activation routine.
     *
     * Called from the activation hook in the plugin main file, right after
     * ShiftCtrlNas_Core_Versions::load(): on activation, plugins_loaded has already fired
     * without this plugin, so its namespace is not registered yet.
     *
     * Uninstall is owned by each plugin's uninstall.php, which is kernel-free:
     * an uninstalled plugin's bundled kernel is never loaded.
     */
    public static function activate(array $config): void
    {
        $pluginClass = self::lifecycleClass($config);
        if ($pluginClass === null) {
            return;
        }

        self::setUp($pluginClass, $config['slug'] ?? '', $config['version'] ?? '');
    }

    /**
     * The plugin's activation routine on the current site, then the version marker
     * if the site has none, so start() knows this site is set up and runs only
     * upgrades from then on.
     */
    private static function setUp(string $pluginClass, string $slug, string $version): void
    {
        $failedKey = self::activationFailedKey($slug);
        try {
            $pluginClass::activate();
            delete_transient($failedKey);
            if ($version !== '') {
                // add_option: marks a site never set up. A site with an older marker keeps
                // it, so start() still runs upgrade() (an update made while switched off).
                add_option(self::versionKey($slug), $version);
            }
        } catch (\Throwable $e) {
            // A fatal here leaves the plugin switched off with no explanation. Activate it
            // anyway: the migration stays unmarked and is retried (MigrationEngine::maybe_run);
            // the admin is told in plain words (see start()).
            Logger::error('activate', "'{$slug}' activation failed: {$e->getMessage()}");
            set_transient($failedKey, 1, DAY_IN_SECONDS);
        }
    }

    private static function versionKey(string $slug): string
    {
        return 'shiftctrlnas_' . $slug . '_version';
    }

    private static function activationFailedKey(string $slug): string
    {
        return 'shiftctrlnas_' . $slug . '_activation_failed';
    }

    /**
     * Run the plugin's deactivation routine (see activate()).
     */
    public static function deactivate(array $config): void
    {
        $pluginClass = self::lifecycleClass($config);
        if ($pluginClass !== null) {
            $pluginClass::deactivate();
        }
    }

    /**
     * Register the plugin namespace; return its Plugin class if it implements
     * PluginLifecycle, else null.
     */
    private static function lifecycleClass(array $config): ?string
    {
        $namespace = $config['namespace'] ?? '';
        $path      = $config['path'] ?? '';
        if ($namespace === '' || $path === '') {
            return null;
        }

        \ShiftCtrlNas\Core\Autoloader::register($namespace, $path . '/src');

        $pluginClass = $namespace . '\\Plugin';
        if (!class_exists($pluginClass) || !is_subclass_of($pluginClass, PluginLifecycle::class)) {
            return null;
        }

        return $pluginClass;
    }

    /**
     * Check that all required suite plugins are installed and active.
     *
     * @param string[] $requiredSlugs Dashboard slugs (e.g., 'nas-svg-animator').
     * @return string[] Missing plugin names.
     */
    private static function check_plugin_dependencies(array $requiredSlugs): array
    {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $registered = \ShiftCtrlNas\Core\Admin\Dashboard::get_registered_plugins();
        $missing = [];

        foreach ($requiredSlugs as $depSlug) {
            $basename = $registered[$depSlug]['basename'] ?? '';
            if (empty($basename) || !is_plugin_active($basename)) {
                $missing[] = $registered[$depSlug]['name'] ?? $depSlug;
            }
        }

        return $missing;
    }
}
