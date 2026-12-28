<?php
/**
 * Nas Peel Reveal — uninstall.
 *
 * Settings, caches and bookkeeping are always removed. Content made with the
 * plugin is removed only if the customer turned on "Delete all data when
 * uninstalling" in the plugin settings. The work is done by the kernel's
 * kernel-free helper (bootstrap/uninstall.php).
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

require_once __DIR__ . '/vendor/shiftctrlnas-core/bootstrap/uninstall.php';

ShiftCtrlNas_Core_Uninstall::product([
    'plugin_slug' => 'shiftctrlnas-nas-peel-reveal',
    'license_slug' => 'nas-peel-reveal',
    'tables' => ['shiftctrlnas_nas_peel_reveal_migrations'],
    'content' => [
        'post_types' => ['shiftctrlnas_peel'],
    ],
]);
