<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

/**
 * One request for a wordpress.org review, the polite way:
 *
 * - only for a plugin listed on wordpress.org (its catalog entry names its slug there);
 * - only on that plugin's own settings screen, never across the admin;
 * - only after real use: the plugin has been running on this site for USE_DAYS days;
 * - one click hides it forever for that user ("Leave a review" or "No thanks");
 * - only for users who can manage options.
 *
 * Nothing is sent anywhere: the review link opens wordpress.org in a new tab.
 */
final class ReviewRequest
{
    private const USE_DAYS = 14;

    /** Option: when this site first ran each suite plugin (catalog slug => timestamp). */
    private const SINCE_OPTION = 'shiftctrlnas_review_since';

    /** User meta: catalog slugs whose request this user dismissed. */
    private const DISMISSED_META = 'shiftctrlnas_review_dismissed';

    private const ACTION = 'shiftctrlnas_review_dismiss';

    public static function boot(): void
    {
        add_action('admin_init', [self::class, 'remember_first_use']);
        add_action('admin_notices', [self::class, 'render']);
        add_action('admin_post_' . self::ACTION, [self::class, 'dismiss']);
    }

    /** Record the first day each installed suite plugin was seen running (one small option). */
    public static function remember_first_use(): void
    {
        $since = get_option(self::SINCE_OPTION, []);
        $since = is_array($since) ? $since : [];
        $changed = false;
        foreach (Dashboard::get_registered_plugins() as $slug => $plugin) {
            if (!isset($since[$slug])) {
                $since[$slug] = time();
                $changed = true;
            }
        }
        if ($changed) {
            update_option(self::SINCE_OPTION, $since, false);
        }
    }

    public static function render(): void
    {
        $slug = self::due_here();
        if ($slug === null) {
            return;
        }
        $info   = Dashboard::catalog()[$slug];
        $review = 'https://wordpress.org/support/plugin/' . rawurlencode($info['wporg']) . '/reviews/#new-post';
        $done   = static fn(string $then) => wp_nonce_url(admin_url('admin-post.php?action=' . self::ACTION . '&plugin=' . rawurlencode($slug) . '&then=' . $then), self::ACTION);
        printf(
            '<div class="notice notice-info"><p>%s</p><p><a class="button button-primary" href="%s" target="_blank" rel="noopener">%s</a> <a class="button" href="%s">%s</a></p></div>',
            /* translators: %s: plugin name */
            esc_html(sprintf(__('Is %s useful to you? A short review on wordpress.org helps other people find it.', 'shiftctrlnas-nas-peel-reveal'), $info['name'])),
            esc_url($done('review')),
            esc_html__('Leave a review', 'shiftctrlnas-nas-peel-reveal'),
            esc_url($done('stay')),
            esc_html__('No thanks', 'shiftctrlnas-nas-peel-reveal')
        );
    }

    /** Hide the request for good, then open the review form or come back. */
    public static function dismiss(): void
    {
        check_admin_referer(self::ACTION);
        $slug = isset($_GET['plugin']) ? sanitize_key(wp_unslash($_GET['plugin'])) : '';
        $then = isset($_GET['then']) ? sanitize_key(wp_unslash($_GET['then'])) : '';
        $catalog = Dashboard::catalog();
        if (!current_user_can('manage_options') || !isset($catalog[$slug])) {
            wp_die(esc_html__('Sorry, you are not allowed to do that.', 'shiftctrlnas-nas-peel-reveal'));
        }
        $dismissed = get_user_meta(get_current_user_id(), self::DISMISSED_META, true);
        $dismissed = is_array($dismissed) ? $dismissed : [];
        $dismissed[$slug] = time();
        update_user_meta(get_current_user_id(), self::DISMISSED_META, $dismissed);

        if ($then === 'review' && $catalog[$slug]['wporg'] !== '') {
            wp_redirect('https://wordpress.org/support/plugin/' . rawurlencode($catalog[$slug]['wporg']) . '/reviews/#new-post'); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the fixed wordpress.org review page
            exit;
        }
        wp_safe_redirect(wp_get_referer() ?: admin_url());
        exit;
    }

    /** The catalog slug whose request belongs on this screen now, or null. */
    private static function due_here(): ?string
    {
        if (!current_user_can('manage_options')) {
            return null;
        }
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is; nothing is changed
        if ($page === '') {
            return null;
        }
        $since     = get_option(self::SINCE_OPTION, []);
        $dismissed = get_user_meta(get_current_user_id(), self::DISMISSED_META, true);
        $catalog   = Dashboard::catalog();
        foreach (Dashboard::get_registered_plugins() as $slug => $plugin) {
            if (($plugin['settings_slug'] ?? '') !== $page || ($catalog[$slug]['wporg'] ?? '') === '') {
                continue;
            }
            $first = is_array($since) ? (int) ($since[$slug] ?? 0) : 0;
            if ($first === 0 || time() - $first < self::USE_DAYS * DAY_IN_SECONDS || isset(((array) $dismissed)[$slug])) {
                return null;
            }
            return (string) $slug;
        }
        return null;
    }
}
