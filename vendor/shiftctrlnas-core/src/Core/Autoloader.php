<?php

namespace ShiftCtrlNas\Core;

defined('ABSPATH') || exit;

class Autoloader
{
    private static array $prefixes = [];

    /**
     * Register a namespace prefix for autoloading.
     * Called by child products to map their namespace to a source directory.
     *
     *   ShiftCtrlNas\Core\Autoloader::register('ShiftCtrlNas\MyTool', __DIR__ . '/src');
     */
    public static function register(string $prefix, string $base_dir): void
    {
        self::$prefixes[$prefix] = trailingslashit($base_dir);
        // Prefixes sorted longest-first so ShiftCtrlNas\MyTool\Admin matches before ShiftCtrlNas\MyTool
        uksort(self::$prefixes, fn($a, $b) => strlen($b) <=> strlen($a));
    }

    /**
     * Load every class whose file lives under $dir, now.
     *
     * Called on `delete_plugin`: WordPress deletes a plugin's files and keeps
     * running the same request (it refreshes the update transient, whose filters
     * still include the plugin's and the kernel's). Any class first needed after
     * the deletion would no longer be loadable — including the kernel itself
     * when the running copy is the one bundled in the deleted plugin.
     */
    public static function preload_under(string $dir): void
    {
        $dir = wp_normalize_path(trailingslashit($dir));
        foreach (self::$prefixes as $prefix => $base_dir) {
            $base = wp_normalize_path($base_dir);
            if (!str_starts_with($base, $dir) || !is_dir($base)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($base, \RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $relative = substr(wp_normalize_path($file->getPathname()), strlen($base), -4);
                // class_exists() autoloads the file; interfaces/traits/enums load the same way.
                class_exists($prefix . '\\' . str_replace('/', '\\', $relative));
            }
        }
    }

    /**
     * spl_autoload_register callback.
     * Resolves a fully-qualified class name to a file path across all registered prefixes.
     */
    public static function load(string $class): void
    {
        foreach (self::$prefixes as $prefix => $base_dir) {
            if (str_starts_with($class, $prefix)) {
                $relative = str_replace($prefix . '\\', '', $class);
                $file = $base_dir . str_replace('\\', '/', $relative) . '.php';
                if (file_exists($file)) {
                    require $file;
                    return;
                }
            }
        }
    }
}
