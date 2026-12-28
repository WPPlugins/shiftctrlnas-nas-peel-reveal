<?php

/**
 * Kernel copy registry — "newest copy wins".
 *
 * Every suite plugin bundles the kernel in vendor/shiftctrlnas-core/ and requires this
 * file from its main file. Each copy registers its version and folder. On plugins_loaded:1 the highest
 * version is loaded exactly once, so a site running several suite plugins gets
 * one kernel, one "Nas" menu and one set of REST routes.
 *
 * This file must stay kernel-free: it runs before any copy is chosen, and many
 * copies of it may be included in the same request.
 *
 * Contract:
 * - The kernel stays backward compatible within a major version. A plugin that
 *   needs a newer major than the loaded one gets the Compatibility notice from
 *   PluginBootstrap instead of a fatal.
 * - This class is defined by whichever plugin file loads first — possibly the
 *   oldest copy on the site. Its public methods are therefore frozen; a change
 *   to them needs a new class name.
 * - Activation runs against whatever kernel the request already loaded, which
 *   may be older than the plugin's own copy: activation code uses only APIs
 *   present since the major version's first release.
 */

defined('ABSPATH') || exit;

if (!class_exists('ShiftCtrlNas_Core_Versions', false)) {
    final class ShiftCtrlNas_Core_Versions
    {
        /** Oldest PHP the kernel runs on; every plugin's "Requires PHP" must meet it (release gate). */
        public const MIN_PHP = '8.0';

        /** @var array<string, string> version => kernel root dir */
        private static array $copies = [];

        private static ?string $loaded = null;

        public static function register(string $version, string $kernelDir): void
        {
            // First registrant of a version wins; identical versions are identical code.
            if (!isset(self::$copies[$version])) {
                self::$copies[$version] = $kernelDir;
            }
        }

        /**
         * Load the newest registered copy if none is loaded yet.
         *
         * Called on plugins_loaded:1, and directly from activation callbacks: when a
         * plugin is activated, plugins_loaded has already fired without it.
         *
         * @return bool True when a kernel is available.
         */
        public static function load(): bool
        {
            if (self::$loaded !== null) {
                return true;
            }
            if (empty(self::$copies)) {
                return false;
            }
            // WordPress checks "Requires PHP" on activation only. A site that later moves
            // to an older PHP must get a notice, not the parse error of a kernel class.
            if (!self::phpSupported(PHP_VERSION)) {
                add_action('admin_notices', [self::class, 'phpNotice']);
                return false;
            }

            uksort(self::$copies, 'version_compare');
            $version = array_key_last(self::$copies);

            self::$loaded = $version;
            require self::$copies[$version] . '/bootstrap/kernel.php';

            return true;
        }

        public static function phpSupported(string $phpVersion): bool
        {
            return version_compare($phpVersion, self::MIN_PHP, '>=');
        }

        public static function phpNotice(): void
        {
            if (!current_user_can('activate_plugins')) {
                return;
            }
            printf(
                '<div class="notice notice-error"><p>%s</p></div>',
                esc_html(sprintf(
                    'ShiftCtrlNas plugins need PHP %1$s or newer and are paused: this site runs PHP %2$s. Update PHP in your hosting panel.',
                    self::MIN_PHP,
                    PHP_VERSION
                ))
            );
        }

        /** Version of the loaded copy, or null before load(). */
        public static function loaded(): ?string
        {
            return self::$loaded;
        }

        /** Folder of the loaded copy, or null before load(). */
        public static function loadedDir(): ?string
        {
            return self::$loaded === null ? null : self::$copies[self::$loaded];
        }

        /** @return array<string, string> All registered copies (diagnostics). */
        public static function copies(): array
        {
            return self::$copies;
        }
    }

    add_action('plugins_loaded', [ShiftCtrlNas_Core_Versions::class, 'load'], 1);
}

ShiftCtrlNas_Core_Versions::register(require __DIR__ . '/version.php', dirname(__DIR__));
