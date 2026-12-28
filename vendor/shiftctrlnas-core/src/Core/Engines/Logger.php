<?php

namespace ShiftCtrlNas\Core\Engines;

defined('ABSPATH') || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the kernel's own tables (logs, migration tracking); WordPress has no API for them

/**
 * PSR-3-style structured logger writing to a custom DB table (and debug.log when
 * WP_DEBUG and WP_DEBUG_LOG are on). Kept 30 days.
 *
 *   Logger::log('my_tool', 'info', 'User saved settings', ['user_id' => 1]);
 *   Logger::error('my_tool', 'API fetch failed', ['endpoint' => '/items']);
 */
class Logger
{
    private const TABLE = 'shiftctrlnas_logs';

    /**
     * Log a message at any level.
     */
    public static function log(string $channel, string $level, string $message, array $context = []): void
    {
        self::write($channel, $level, $message, $context);
    }

    /**
     * Log a message at 'info' level.
     */
    public static function info(string $channel, string $message, array $context = []): void
    {
        self::write($channel, 'info', $message, $context);
    }

    /**
     * Log a message at 'error' level.
     */
    public static function error(string $channel, string $message, array $context = []): void
    {
        self::write($channel, 'error', $message, $context);
    }

    /**
     * Log a message at 'warning' level.
     */
    public static function warning(string $channel, string $message, array $context = []): void
    {
        self::write($channel, 'warning', $message, $context);
    }

    /**
     * Option recording the table's schema version once created ("<table>_seen",
     * removed with the table by bootstrap/uninstall.php). Bump SCHEMA when the
     * CREATE TABLE below changes: dbDelta then updates the table once.
     */
    private const CREATED_OPTION = self::TABLE . '_seen';
    private const SCHEMA = 1;

    /** Daily job that keeps the table small: it must not grow on a customer's site forever. */
    private const PRUNE_HOOK = 'shiftctrlnas_logs_prune';
    private const KEEP_DAYS  = 30;

    /**
     * Boot the logger — ensures the log table exists. Runs on every request,
     * so the usual case is one autoloaded option read and no query (works the
     * same on MySQL and SQLite).
     */
    public static function boot(): void
    {
        add_action(self::PRUNE_HOOK, [self::class, 'prune']);
        add_action('update_option_active_plugins', [self::class, 'stop_when_last_plugin_leaves'], 10, 2);
        if (!wp_next_scheduled(self::PRUNE_HOOK)) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', self::PRUNE_HOOK);
        }

        if ((int) get_option(self::CREATED_OPTION) === self::SCHEMA) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset_collate = $wpdb->get_charset_collate();

        dbDelta("CREATE TABLE {$table} (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            channel VARCHAR(100) NOT NULL,
            level VARCHAR(20) NOT NULL DEFAULT 'info',
            message TEXT NOT NULL,
            context TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_channel (channel),
            KEY idx_level (level),
            KEY idx_created (created_at)
        ) {$charset_collate};");

        update_option(self::CREATED_OPTION, self::SCHEMA, true);
    }

    /**
     * The last free plugin (only those carry the kernel) was deactivated: nothing is
     * left to answer the schedule. WordPress saves the list once, after a whole bulk
     * deactivation, so this is where that is known.
     */
    public static function stop_when_last_plugin_leaves($old, $active): void
    {
        foreach ((array) $active as $plugin) {
            if (str_starts_with((string) $plugin, 'shiftctrlnas-') && !str_ends_with(dirname((string) $plugin), '-pro')) {
                return;
            }
        }
        wp_clear_scheduled_hook(self::PRUNE_HOOK);
    }

    public static function prune(): void
    {
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE created_at < %s",
            gmdate('Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS)
        ));
    }

    private static function write(string $channel, string $level, string $message, array $context): void
    {
        // Also to debug.log, only when the site owner turned debug logging on.
        if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with WP_DEBUG and WP_DEBUG_LOG on
            error_log("[ShiftCtrlNas][{$channel}][{$level}] {$message} " . wp_json_encode($context));
        }

        // Write to DB table
        global $wpdb;
        $table = $wpdb->prefix . self::TABLE;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->insert(
            $table,
            [
                'channel' => $channel,
                'level'   => $level,
                'message' => $message,
                'context' => $context ? wp_json_encode($context) : null,
            ],
            ['%s', '%s', '%s', '%s']
        );
    }
}
