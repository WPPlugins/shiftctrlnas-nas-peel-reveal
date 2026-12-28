<?php

namespace ShiftCtrlNas\Core\Engines;

defined('ABSPATH') || exit;

/**
 * Shared boot sequence for the Pro add-ons (`<free-slug>-pro`).
 *
 * The free plugin is public and holds no Pro code; its Pro features are
 * implemented by a separate add-on plugin sold to buyers only. The add-on
 * bundles no kernel: it runs on the kernel its free plugin loaded, so it boots
 * after it (plugins_loaded:30, the free plugin boots at :20):
 *
 *   ProAddon::boot([
 *       'slug'             => 'shiftctrlnas-nas-slider-pro',
 *       'name'             => 'Nas Slider Pro',
 *       'namespace'        => 'ShiftCtrlNas\\NasSliderPro',
 *       'version'          => SHIFTCTRLNAS_NAS_SLIDER_PRO_VERSION,
 *       'file'             => SHIFTCTRLNAS_NAS_SLIDER_PRO_FILE,
 *       'path'             => SHIFTCTRLNAS_NAS_SLIDER_PRO_PATH,
 *       'text_domain'      => 'shiftctrlnas-nas-slider-pro',
 *       'license_slug'     => 'nas-slider',              // manifest key of the licence
 *       'requires'         => 'shiftctrlnas-nas-slider', // free plugin folder slug
 *       'requires_name'    => 'Nas Slider',
 *       'requires_version' => '0.2.0',                   // first free version with the add-on's hooks
 *   ]);
 *
 * Boot: free plugin running at a compatible version → add-on autoloader →
 * Features::provide() (Pro features can now be allowed, with a Pro licence).
 * Then on init:1, after the free plugin's Plugin::init (init:0): textdomain →
 * announce the add-on (shiftctrlnas-pro-core gives it key-gated updates) →
 * {namespace}\Addon::init(), which adds the add-on's hooks.
 *
 * Licences and updates are shiftctrlnas-pro-core's (vendor/shiftctrlnas-pro-core in every add-on):
 * this kernel has no licence code, so without it Pro stays locked.
 *
 * The free plugin calls the add-on's hooks only behind Features::allowed().
 * Anything the add-on does on its own (enqueueing its assets, adding admin
 * UI) checks Features::allowed() itself, so an add-on without a licence does
 * nothing.
 */
final class ProAddon
{
    public static function boot(array $config): void
    {
        $name     = (string) ($config['name'] ?? $config['slug'] ?? '');
        $requires = (string) ($config['requires'] ?? '');
        $needName = (string) ($config['requires_name'] ?? $requires);
        $needMin  = (string) ($config['requires_version'] ?? '0.0.0');

        $free = PluginBootstrap::booted($requires);
        if ($free === null || version_compare($free, $needMin, '<')) {
            add_action('admin_notices', static function () use ($free, $name, $needName, $needMin) {
                // Translated here, inside admin_notices: this method runs before init.
                $message = $free === null
                    /* translators: 1: Pro add-on name, 2: free plugin name, 3: minimum version */
                    ? sprintf(__('%1$s needs %2$s %3$s or newer, installed and active.', 'shiftctrlnas-nas-peel-reveal'), $name, $needName, $needMin)
                    /* translators: 1: Pro add-on name, 2: free plugin name, 3: minimum version, 4: installed version */
                    : sprintf(__('%1$s needs %2$s %3$s or newer (this site has %4$s). Please update %2$s.', 'shiftctrlnas-nas-peel-reveal'), $name, $needName, $needMin, $free);
                printf('<div class="notice notice-error"><p>%s</p></div>', esc_html($message));
            });
            return;
        }

        $namespace = (string) ($config['namespace'] ?? '');
        $path      = rtrim((string) ($config['path'] ?? ''), '/\\');
        \ShiftCtrlNas\Core\Autoloader::register($namespace, $path . '/src');
        Features::provide((string) $config['license_slug']);

        add_action('init', static function () use ($config, $namespace) {
            self::start($config, $namespace);
        }, 1);
    }

    private static function start(array $config, string $namespace): void
    {
        $file = (string) ($config['file'] ?? '');
        if (!empty($config['text_domain'])) {
            load_plugin_textdomain($config['text_domain'], false, dirname(plugin_basename($file)) . '/languages');
        }

        // shiftctrlnas-pro-core's updater gives the add-on its updates, only with the site's licence key.
        do_action('shiftctrlnas_suite_plugin_started', $file, (string) $config['version'], (string) $config['license_slug']);

        $addonClass = $namespace . '\\Addon';
        if (class_exists($addonClass) && method_exists($addonClass, 'init')) {
            $addonClass::init();
        }
    }
}
