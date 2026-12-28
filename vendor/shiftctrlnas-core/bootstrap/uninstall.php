<?php

/**
 * Kernel-free uninstall helper, required by each plugin's uninstall.php.
 *
 * An uninstalled plugin's bundled kernel is never loaded, so uninstall cannot
 * use kernel classes. Each plugin declares what it owns; this removes it plus
 * the per-product records the kernel kept for it — and, when no other suite
 * plugin remains installed, the kernel's own shared data.
 *
 *   ShiftCtrlNas_Core_Uninstall::product([
 *       'plugin_slug'  => 'shiftctrlnas-nas-slider', // folder; settings option shiftctrlnas_<plugin_slug>
 *       'license_slug' => 'nas-slider',              // LicenseHub key
 *       // Always removed (settings, caches, schedules, bookkeeping):
 *       'options'            => ['nas_slider_defaults'],
 *       'option_prefixes'    => ['nas_slider_'],
 *       'tables'             => ['shiftctrlnas_nas_slider_migrations'], // without $wpdb->prefix
 *       'post_meta_keys'     => [],
 *       'term_meta_keys'     => [],
 *       'user_meta_prefixes' => [],
 *       'cron_hooks'         => ['nas_slider_cleanup'],
 *       // Removed only when the customer turned on "Delete all data when
 *       // uninstalling" (SectionConfig::DELETE_DATA_FIELD in shiftctrlnas_<plugin_slug>):
 *       'content' => [
 *           'post_types'     => ['nas_slider'],          // posts + their meta
 *           'tables'         => [],                      // e.g. form entries
 *           'post_meta_keys' => [],
 *           'taxonomies'     => [],                      // terms + term meta
 *           'term_meta_keys' => [],                      // meta on terms the plugin doesn't own
 *           'options'        => [],                      // content stored as options
 *           'upload_dirs'    => [],                      // relative to uploads/
 *       ],
 *   ]);
 *
 * Contract: like loader.php, whichever copy is included first defines the class
 * (a bulk delete uninstalls several plugins in one request), so its public
 * method signatures are frozen.
 */

defined('ABSPATH') || exit;
defined('WP_UNINSTALL_PLUGIN') || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- uninstall removes the plugin's own tables, options and meta; WordPress has no API for that

if (!class_exists('ShiftCtrlNas_Core_Uninstall', false)) {
    final class ShiftCtrlNas_Core_Uninstall
    {
        /** Kernel-owned data, removed with the last suite plugin. */
        private const KERNEL_OPTIONS          = ['shiftctrlnas_native_per_page', 'shiftctrlnas_review_since'];
        private const KERNEL_OPTION_PREFIXES  = ['_transient_shiftctrlnas_brand_tokens_', '_transient_timeout_shiftctrlnas_brand_tokens_',
                                                 '_transient_shiftctrlnas_updater_', '_transient_timeout_shiftctrlnas_updater_',
                                                 '_transient_shiftctrlnas_license_valid_', '_transient_timeout_shiftctrlnas_license_valid_',
                                                 '_transient_shiftctrlnas_gumroad_pending_', '_transient_timeout_shiftctrlnas_gumroad_pending_'];
        private const KERNEL_TABLES           = ['shiftctrlnas_logs', 'shiftctrlnas_schema_migrations'];
        private const KERNEL_USER_META_PREFIX = ['shiftctrlnas_onboarding_', 'shiftctrlnas_sidebar_', 'shiftctrlnas_ui_theme', 'shiftctrlnas_pro_panel_dismissed', 'shiftctrlnas_license_notice_dismissed', 'shiftctrlnas_review_dismissed'];
        private const LOG_PRUNE_HOOK          = 'shiftctrlnas_logs_prune';

        /** Runs once for a whole network: each site has its own data. */
        public static function product(array $spec): void
        {
            if (!is_multisite()) {
                self::forCurrentSite($spec);
                return;
            }
            foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $siteId) {
                switch_to_blog($siteId);
                self::forCurrentSite($spec);
                restore_current_blog();
            }
        }

        private static function forCurrentSite(array $spec): void
        {
            $pluginSlug  = (string) ($spec['plugin_slug'] ?? '');
            $licenseSlug = (string) ($spec['license_slug'] ?? '');

            // Read the opt-in before the settings option is deleted below.
            $settings   = $pluginSlug !== '' ? get_option("shiftctrlnas_{$pluginSlug}") : false;
            $deleteData = is_array($settings) && !empty($settings['delete_data_on_uninstall']);
            if ($deleteData) {
                self::deleteContent($spec['content'] ?? []);
            }

            // Per-product records written by the kernel.
            $options = array_merge($spec['options'] ?? [], array_filter([
                $pluginSlug !== '' ? "shiftctrlnas_{$pluginSlug}" : '',            // SettingsRegistry option
                $pluginSlug !== '' ? "shiftctrlnas_{$pluginSlug}_version" : '',    // PluginBootstrap version marker
                $licenseSlug !== '' ? "shiftctrlnas_{$licenseSlug}_license" : '',  // legacy licence option
            ]));
            foreach (array_unique($options) as $option) {
                delete_option($option);
            }
            if ($pluginSlug !== '') {
                delete_transient("shiftctrlnas_update_{$pluginSlug}"); // ProCore\Updater release cache
                delete_transient("shiftctrlnas_{$pluginSlug}_upgrade_retry"); // PluginBootstrap
                delete_transient("shiftctrlnas_{$pluginSlug}_activation_failed"); // PluginBootstrap
            }
            if ($licenseSlug !== '') {
                delete_transient("shiftctrlnas_license_valid_{$licenseSlug}");
                wp_clear_scheduled_hook('shiftctrlnas_license_revalidate', [$licenseSlug]);
                // The key stays unless the customer opted in: reinstalling must not cost a site.
                $registry = get_option('shiftctrlnas_central_registry');
                if ($deleteData && is_array($registry) && isset($registry[$licenseSlug])) {
                    unset($registry[$licenseSlug]);
                    update_option('shiftctrlnas_central_registry', $registry, false);
                }
            }

            self::deleteOptionPrefixes($spec['option_prefixes'] ?? []);
            self::dropTables($spec['tables'] ?? []);
            self::deletePostMetaKeys($spec['post_meta_keys'] ?? []);
            self::deleteMetaKeys('term', $spec['term_meta_keys'] ?? []);
            self::deleteUserMetaPrefixes($spec['user_meta_prefixes'] ?? []);
            foreach ($spec['cron_hooks'] ?? [] as $hook) {
                wp_clear_scheduled_hook($hook);
            }

            if (!self::otherSuitePluginInstalled($pluginSlug)) {
                self::deleteOptionPrefixes(self::KERNEL_OPTION_PREFIXES);
                foreach (self::KERNEL_OPTIONS as $option) {
                    delete_option($option);
                }
                if (empty(get_option('shiftctrlnas_central_registry'))) {
                    delete_option('shiftctrlnas_central_registry');
                }
                self::dropTables(self::KERNEL_TABLES);
                self::deleteUserMetaPrefixes(self::KERNEL_USER_META_PREFIX);
                wp_clear_scheduled_hook(self::LOG_PRUNE_HOOK);
            }
        }

        /** What the customer created with the plugin (only on opt-in). */
        private static function deleteContent(array $content): void
        {
            foreach ($content['post_types'] ?? [] as $postType) {
                $ids = get_posts(['post_type' => $postType, 'post_status' => array_keys(get_post_stati()), 'numberposts' => -1, 'fields' => 'ids']);
                foreach ($ids as $id) {
                    wp_delete_post($id, true);
                }
            }
            foreach ($content['taxonomies'] ?? [] as $taxonomy) {
                self::deleteTerms($taxonomy);
            }
            self::deletePostMetaKeys($content['post_meta_keys'] ?? []);
            self::deleteMetaKeys('term', $content['term_meta_keys'] ?? []);
            self::dropTables($content['tables'] ?? []);
            foreach ($content['options'] ?? [] as $option) {
                delete_option($option);
            }

            $uploads = wp_upload_dir(null, false);
            foreach ($content['upload_dirs'] ?? [] as $dir) {
                $dir = trim(str_replace('..', '', (string) $dir), '/\\');
                if ($dir !== '') {
                    self::rmTree(trailingslashit($uploads['basedir']) . $dir);
                }
            }
        }

        /**
         * Terms of a taxonomy whose plugin is gone. The taxonomy is no longer
         * registered, so wp_delete_term() cannot be used.
         */
        private static function deleteTerms(string $taxonomy): void
        {
            global $wpdb;
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT term_taxonomy_id, term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s",
                $taxonomy
            ));
            delete_option("{$taxonomy}_children"); // WordPress's cache of the term tree
            foreach ($rows as $row) {
                $wpdb->delete($wpdb->term_relationships, ['term_taxonomy_id' => $row->term_taxonomy_id]);
                $wpdb->delete($wpdb->term_taxonomy, ['term_taxonomy_id' => $row->term_taxonomy_id]);
                $shared = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE term_id = %d",
                    $row->term_id
                ));
                if ($shared === 0) {
                    $wpdb->delete($wpdb->termmeta, ['term_id' => $row->term_id]);
                    $wpdb->delete($wpdb->terms, ['term_id' => $row->term_id]);
                }
            }
        }

        private static function deletePostMetaKeys(array $keys): void
        {
            self::deleteMetaKeys('post', $keys);
        }

        private static function deleteMetaKeys(string $type, array $keys): void
        {
            foreach ($keys as $key) {
                delete_metadata($type, 0, $key, '', true);
            }
        }

        private static function rmTree(string $dir): void
        {
            if (!is_dir($dir)) {
                return;
            }
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($items as $item) {
                $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($dir);
        }

        /** Another plugin on this site still carries a kernel copy. */
        private static function otherSuitePluginInstalled(string $pluginSlug): bool
        {
            // Not WP_UNINSTALL_PLUGIN: in a bulk delete it stays on the first plugin of the request.
            $self = wp_normalize_path(WP_PLUGIN_DIR . '/' . ($pluginSlug !== '' ? $pluginSlug : dirname(WP_UNINSTALL_PLUGIN)));
            $candidates = glob(WP_PLUGIN_DIR . '/*/vendor/shiftctrlnas-core/bootstrap/version.php') ?: [];
            foreach ($candidates as $file) {
                if (!str_starts_with(wp_normalize_path($file), $self . '/')) {
                    return true;
                }
            }
            return false;
        }

        private static function deleteOptionPrefixes(array $prefixes): void
        {
            global $wpdb;
            foreach ($prefixes as $prefix) {
                $names = $wpdb->get_col($wpdb->prepare(
                    "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
                    $wpdb->esc_like($prefix) . '%'
                ));
                foreach ($names as $name) {
                    delete_option($name); // keeps the object cache right, and leaves other plugins' entries alone
                }
            }
        }

        /** Tables, and the "<table>_seen" / "<table>_lock" options MigrationEngine keeps per tracking table. */
        private static function dropTables(array $tables): void
        {
            global $wpdb;
            foreach ($tables as $table) {
                $name = preg_replace('/[^A-Za-z0-9_]/', '', $wpdb->prefix . $table);
                $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $name));
                delete_option("{$table}_seen");
                delete_option("{$table}_lock");
                delete_transient("{$table}_retry");
            }
        }

        private static function deleteUserMetaPrefixes(array $prefixes): void
        {
            global $wpdb;
            foreach ($prefixes as $prefix) {
                $wpdb->query($wpdb->prepare(
                    "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
                    $wpdb->esc_like($prefix) . '%'
                ));
            }
        }
    }
}
