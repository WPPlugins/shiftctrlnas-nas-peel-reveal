<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

/**
 * Extra links under each suite plugin on the Plugins screen: Docs and More
 * plugins (the Nas dashboard). No upsell there: the Plugins screen is
 * WordPress's own. Links only: nothing is fetched, nothing is installed from
 * outside wordpress.org.
 */
final class PluginLinks
{
    public static function boot(): void
    {
        add_filter('plugin_row_meta', [self::class, 'row_meta'], 10, 2);
    }

    /**
     * @param string[] $links
     * @return string[]
     */
    public static function row_meta($links, $file)
    {
        if (!is_array($links)) {
            return $links;
        }
        foreach (Dashboard::catalog() as $slug => $info) {
            if (($info['basename'] ?? '') !== $file) {
                continue;
            }
            $links[] = sprintf('<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url($info['site_url']), esc_html__('Docs', 'shiftctrlnas-nas-peel-reveal'));
            $links[] = sprintf('<a href="%s">%s</a>', esc_url(admin_url('admin.php?page=' . Dashboard::NAS_MENU_SLUG)), esc_html__('More plugins', 'shiftctrlnas-nas-peel-reveal'));
            break;
        }
        return $links;
    }
}
