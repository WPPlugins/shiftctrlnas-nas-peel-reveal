<?php

namespace ShiftCtrlNas\Core\Engines;

defined('ABSPATH') || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the kernel's own tables (logs, migration tracking); WordPress has no API for them

/**
 * Versioned DB migration runner via dbDelta().
 * Runs after a plugin update (upgrader_process_complete) and on an administrator's
 * admin page load (admin_init, catches updates made by copying files) — never for
 * visitors (admin_init also fires on their admin-ajax.php calls) and never twice
 * at once (one lock per product).
 *
 * Migration files return an array with 'up' and optionally 'down' keys.
 * Each value is a string of semicolon-delimited SQL statements.
 *
 *   return [
 *       'up'   => "CREATE TABLE {$wpdb->prefix}foo (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY) {$charset_collate};",
 *       'down' => "DROP TABLE IF EXISTS {$wpdb->prefix}foo;",
 *   ];
 *
 * register_activation_hook MUST call MigrationEngine::register() + MigrationEngine::run() directly
 * so tables exist immediately on activation.
 */
class MigrationEngine
{
    /** Registered product migration directories: [product_slug => ['dir' => path, 'table' => tracking_table_name]] */
    private static array $products = [];

    /** Tracking table name for kernel's own migrations */
    private const KERNEL_TRACKING_TABLE = 'shiftctrlnas_schema_migrations';

    /**
     * Companion options of a product's tracking table, named "<table>_seen"
     * (migration file names of the last complete run: skips the DB check) and
     * "<table>_lock". bootstrap/uninstall.php removes them with the table.
     */
    private const SEEN_SUFFIX = '_seen';
    private const LOCK_SUFFIX = '_lock';

    /** A run lock older than this is from a crashed request and is taken over. */
    private const LOCK_TTL = 5 * MINUTE_IN_SECONDS;

    /** After a failed run, wait this long: admin pages must not retry it on every load. */
    private const RETRY_SUFFIX = '_retry';
    private const RETRY_AFTER  = HOUR_IN_SECONDS;

    /**
     * Register a product's migration directory.
     * Called once during child Plugin::init().
     *
     *   MigrationEngine::register('my_tool', SHIFTCTRLNAS_MYTOOL_PATH . 'migrations/', 'my_tool_migrations');
     */
    public static function register(string $product, string $dir, string $tracking_table): void
    {
        self::$products[$product] = [
            'dir'   => trailingslashit($dir),
            'table' => $tracking_table,
        ];
    }

    /**
     * Boot hook. Registers admin_init and upgrader_process_complete listeners.
     * Called from Core::boot() once.
     */
    public static function boot(): void
    {
        add_action('admin_init', [self::class, 'run_for_admin']);
        add_action('upgrader_process_complete', [self::class, 'maybe_run']);
    }

    /** admin_init: administrators only (visitors' admin-ajax.php calls fire it too). */
    public static function run_for_admin(): void
    {
        if (current_user_can('manage_options')) {
            self::maybe_run();
        }
    }

    /**
     * Run pending migrations for a specific registered product.
     * Returns array of migration filenames that were applied.
     */
    public static function run(string $product): array
    {
        $info = self::$products[$product] ?? null;
        if (!$info || !is_dir($info['dir'])) {
            return [];
        }

        $lock = $info['table'] . self::LOCK_SUFFIX;
        if (!self::lock($lock)) {
            return []; // another request is running this product's migrations
        }
        try {
            return self::run_unlocked($product, $info);
        } finally {
            delete_option($lock);
        }
    }

    /** Take the lock option (add_option fails when it exists: one winner). */
    private static function lock(string $name): bool
    {
        if (add_option($name, time(), '', false)) {
            return true;
        }
        if (time() - (int) get_option($name, 0) < self::LOCK_TTL) {
            return false;
        }
        delete_option($name); // stale: its request died
        return add_option($name, time(), '', false);
    }

    private static function run_unlocked(string $product, array $info): array
    {
        self::ensure_tracking_table($info['table']);

        $files = self::files($info['dir']);
        self::recheck_applied($info['table'], $files);

        $applied = self::get_applied($info['table']);
        $run     = [];

        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $applied, true)) {
                continue;
            }

            $migration = require $file;
            if (!is_array($migration) || !isset($migration['up'])) {
                continue;
            }

            $sql = is_string($migration['up']) ? trim($migration['up']) : null;
            if ($sql !== '' && $sql !== null) {
                try {
                    self::execute_sql($sql);
                    // dbDelta reports no failure: a migration may say how to prove it worked.
                    if (isset($migration['check']) && is_callable($migration['check']) && !($migration['check'])()) {
                        throw new \RuntimeException('its check failed after running');
                    }
                } catch (\Throwable $e) {
                    Logger::error('migrations', "Migration '{$name}' failed for '{$product}': " . $e->getMessage());
                    throw $e; // left unmarked, so it runs again; nothing destructive runs by itself on a customer's site
                }
            }

            self::mark_applied($info['table'], $name);
            $run[] = $name;
        }

        update_option($info['table'] . self::SEEN_SUFFIX, array_map('basename', $files), true);
        return $run;
    }

    /**
     * Un-mark an applied migration whose check fails now, so it runs again. During a
     * plugin update the site's old kernel is still in memory: it runs the new files,
     * knows no check, and marks them applied whatever happened.
     *
     * @param string[] $files
     */
    private static function recheck_applied(string $table, array $files): void
    {
        $applied = self::get_applied($table);
        foreach ($files as $file) {
            $name = basename($file);
            if (!in_array($name, $applied, true)) {
                continue;
            }
            $migration = require $file;
            if (is_array($migration) && isset($migration['check']) && is_callable($migration['check']) && !($migration['check'])()) {
                self::remove_applied($table, $name);
            }
        }
    }

    /** @return string[] the product's migration files, in run order */
    private static function files(string $dir): array
    {
        $files = glob($dir . '*.php') ?: [];
        sort($files);
        return $files;
    }


    /**
     * Run pending migrations for ALL registered products.
     * Called on admin_init and upgrader_process_complete.
     */
    public static function maybe_run(): void
    {
        foreach (self::$products as $product => $info) {
            // Same migration files as the last complete run: nothing to do, no DB query.
            if (get_option($info['table'] . self::SEEN_SUFFIX) === array_map('basename', self::files($info['dir']))) {
                continue;
            }
            $retry = $info['table'] . self::RETRY_SUFFIX;
            if (get_transient($retry) !== false) {
                continue;
            }
            try {
                self::run($product);
            } catch (\Throwable $e) {
                // run() logged it; PluginBootstrap::upgrade() tells the admin in plain words.
                set_transient($retry, 1, self::RETRY_AFTER);
            }
        }
    }

    /**
     * Rollback the last N applied migrations for a product. Pass 0 for all.
     */
    public static function rollback(string $product, int $steps = 1): array
    {
        $info = self::$products[$product] ?? null;
        if (!$info || !is_dir($info['dir'])) {
            return [];
        }

        $applied = self::get_applied($info['table']);
        if (empty($applied)) {
            return [];
        }

        $toRollback = ($steps === 0) ? $applied : array_slice($applied, -$steps);
        $rolled = [];

        foreach (array_reverse($toRollback) as $name) {
            $file = $info['dir'] . $name;
            if (!file_exists($file)) {
                continue;
            }

            $migration = require $file;
            if (isset($migration['down']) && is_string($migration['down'])) {
                self::execute_down($migration['down']);
            }

            self::remove_applied($info['table'], $name);
            $rolled[] = $name;
        }

        delete_option($info['table'] . self::SEEN_SUFFIX); // the next maybe_run() re-applies
        return $rolled;
    }

    /**
     * Migration status for a product.
     */
    public static function status(string $product): array
    {
        $info = self::$products[$product] ?? null;
        if (!$info || !is_dir($info['dir'])) {
            return ['applied' => [], 'pending' => []];
        }

        $applied = self::get_applied($info['table']);
        $files = glob($info['dir'] . '*.php');
        sort($files);
        $all = array_map('basename', $files);
        $pending = array_values(array_diff($all, $applied));

        return [
            'applied' => $applied,
            'pending' => $pending,
        ];
    }

    // ── Internal ──────────────────────────────────────

    /**
     * Execute a semicolon-delimited SQL string via dbDelta().
     */
    /** dbDelta only creates and alters tables, so a rollback runs its statements directly. */
    private static function execute_down(string $sql): void
    {
        global $wpdb;
        $sql = str_replace('{$wpdb->prefix}', $wpdb->prefix, $sql);
        foreach (array_filter(array_map('trim', self::splitSql($sql))) as $stmt) {
            $wpdb->query($stmt); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- schema SQL from the plugin's own migration files, no user input
        }
    }

    private static function execute_sql(string $sql): void
    {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $sql = str_replace(
            ['{$wpdb->prefix}', '{$charset_collate}'],
            [$wpdb->prefix, $charset_collate],
            $sql
        );

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $statements = array_filter(array_map('trim', self::splitSql($sql)));
        foreach ($statements as $stmt) {
            dbDelta($stmt);
        }
    }

    /**
     * Ensure the tracking table exists for a product.
     */
    private static function ensure_tracking_table(string $table): void
    {
        global $wpdb;
        $full_table = $wpdb->prefix . $table;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
        $exists = $wpdb->get_var(
            $wpdb->prepare("SHOW TABLES LIKE %s", $full_table)
        );

        if ($exists) {
            return;
        }

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset_collate = $wpdb->get_charset_collate();

        // version is 191 characters: a utf8mb4 unique key then fits the 767-byte
        // index limit of older MySQL and MariaDB (WordPress core uses the same).
        dbDelta("CREATE TABLE {$full_table} (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            version VARCHAR(191) NOT NULL,
            filename VARCHAR(255) NOT NULL,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_version (version)
        ) {$charset_collate};");
    }

    /**
     * Get list of already-applied migration filenames.
     */
    private static function get_applied(string $table): array
    {
        global $wpdb;
        $full_table = $wpdb->prefix . $table;

        $rows = $wpdb->get_col($wpdb->prepare('SELECT filename FROM %i ORDER BY id ASC', $full_table));
        return $rows ?: [];
    }

    /**
     * Record a migration as applied.
     */
    private static function mark_applied(string $table, string $filename): void
    {
        global $wpdb;
        $wpdb->insert(
            $wpdb->prefix . $table,
            [
                'version'  => pathinfo($filename, PATHINFO_FILENAME),
                'filename' => $filename,
            ],
            ['%s', '%s']
        );
    }

    /**
     * Split SQL into individual statements, respecting single-quoted strings.
     */
    private static function splitSql(string $sql): array
    {
        $statements = [];
        $current    = '';
        $inString   = false;
        $len        = strlen($sql);
        $i          = 0;

        while ($i < $len) {
            $ch = $sql[$i];

            if ($ch === "'" && !$inString) {
                $inString = true;
                $current .= $ch;
            } elseif ($ch === "'" && $inString) {
                // Check for escaped quote ''
                if ($i + 1 < $len && $sql[$i + 1] === "'") {
                    $current .= "''";
                    $i += 2;
                    continue;
                }
                $inString = false;
                $current .= $ch;
            } elseif ($ch === ';' && !$inString) {
                $stmt = trim($current);
                if ($stmt !== '') {
                    $statements[] = $stmt;
                }
                $current = '';
            } else {
                $current .= $ch;
            }

            $i++;
        }

        $stmt = trim($current);
        if ($stmt !== '') {
            $statements[] = $stmt;
        }

        return $statements;
    }

    /**
     * Remove a migration record (used during rollback).
     */
    private static function remove_applied(string $table, string $filename): void
    {
        global $wpdb;
        $wpdb->delete(
            $wpdb->prefix . $table,
            ['filename' => $filename],
            ['%s']
        );
    }

    /**
     * One-click option key rename — migrates a setting from an old key to a new one.
     * Useful when a plugin changes its option prefix or consolidates settings pages.
     *
     *   MigrationEngine::migrateOption('my_plugin', 'old_key', 'new_key');
     *
     * @param string $product   Product slug (for logging).
     * @param string $oldKey    Old option name to migrate from.
     * @param string $newKey    New option name to migrate to.
     * @param bool   $deleteOld Delete the old option after successful migration.
     * @return bool True if data was migrated, false if old key didn't exist or new key already occupied.
     */
    public static function migrateOption(string $product, string $oldKey, string $newKey, bool $deleteOld = true): bool
    {
        $oldValue = get_option($oldKey, null);
        if ($oldValue === null) {
            return false;
        }

        $existing = get_option($newKey, null);
        if ($existing !== null) {
            Logger::log('migrations', 'warning', "[{$product}] New key '{$newKey}' already exists — skipping migrate from '{$oldKey}'.");
            return false;
        }

        update_option($newKey, $oldValue);
        Logger::log('migrations', 'info', "[{$product}] Migrated option '{$oldKey}' → '{$newKey}'.");

        if ($deleteOld) {
            delete_option($oldKey);
        }

        return true;
    }
}
