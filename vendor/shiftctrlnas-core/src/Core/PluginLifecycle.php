<?php

namespace ShiftCtrlNas\Core;

defined('ABSPATH') || exit;

/**
 * Contract for plugin lifecycle hooks, implemented by each plugin's Plugin class.
 * PluginBootstrap wires activate/deactivate (from the main file) and upgrade
 * (on a version change).
 *
 * Uninstall is deliberately not here: it is owned by the plugin's uninstall.php,
 * which runs without the kernel (see bootstrap/uninstall.php).
 */
interface PluginLifecycle
{
    /** Run on activation. Create tables, set defaults, flush rewrites. */
    public static function activate(): void;

    /** Run on deactivation. Flush rewrites, clear scheduled hooks. */
    public static function deactivate(): void;

    /** Run on version bump. Migrate data, update schema. */
    public static function upgrade(string $oldVersion, string $newVersion): void;
}
