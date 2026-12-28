<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\Engines\Assets;
use ShiftCtrlNas\Core\Engines\Features;

/**
 * ProPanel — the one place a plugin screen mentions Pro while its Pro add-on is
 * not installed.
 *
 * Without the add-on the free plugin shows no locked field, no locked option and
 * no "(Pro)" label (CoreUI, EditorFields, Features::label()). Instead its screen
 * gets this panel once: the labels the plugin gave Features::register(), as they
 * are, and a "Get Pro" link to where the add-on is sold. Each user can dismiss
 * it for good (user meta USER_META, removed by the uninstall helper).
 *
 * It prints nothing when the add-on is installed, when the plugin registered no
 * Pro features, when this user dismissed it, or a second time on the same page.
 * CoreUI settings pages and EditorFields::pro_note() print it; another plugin
 * screen calls ProPanel::render($licenceSlug) itself. Never on WordPress's own
 * screens.
 */
final class ProPanel
{
    /** User meta: licence slug => time the user dismissed that plugin's panel. */
    public const USER_META = 'shiftctrlnas_pro_panel_dismissed';

    private const ACTION = 'shiftctrlnas_dismiss_pro_panel';

    /** @var array<string, true> licence slugs whose panel this request already printed */
    private static array $shown = [];

    public static function boot(): void
    {
        add_action('wp_ajax_' . self::ACTION, [self::class, 'ajax_dismiss']);
    }

    public static function render(string $licenseSlug): void
    {
        echo self::html($licenseSlug); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html() escapes every part it builds
    }

    /** The panel's markup, or '' when it has nothing to show here. */
    public static function html(string $licenseSlug): string
    {
        $features = Features::proFeatures($licenseSlug);
        if ($licenseSlug === '' || isset(self::$shown[$licenseSlug]) || Features::provided($licenseSlug)
            || !$features || self::dismissed(get_current_user_id(), $licenseSlug)) {
            return '';
        }
        self::$shown[$licenseSlug] = true;
        Assets::use_admin(); // the dismiss button's script

        $url = Features::productUrl($licenseSlug) !== '' ? Features::productUrl($licenseSlug) : AdminTheme::product_page_url($licenseSlug);
        $items = '';
        foreach ($features as $label) {
            $items .= '<li>' . esc_html((string) $label) . '</li>';
        }
        return sprintf(
            '<section class="nas-card nas-pro-panel" aria-labelledby="nas-pro-panel-%1$s">'
            . '<header class="nas-card__header"><h2 id="nas-pro-panel-%1$s">%2$s</h2>'
            . '<button type="button" class="nas-pro-panel__dismiss" data-nas-dismiss="pro-panel" data-dismiss-key="%1$s" aria-label="%3$s">&times;</button></header>'
            . '<div class="nas-card__body"><ul class="nas-pro-panel__list">%4$s</ul>'
            . '<p><a class="button" href="%5$s" target="_blank" rel="noopener">%6$s</a></p></div></section>',
            esc_attr($licenseSlug),
            esc_html__('More with Pro', 'shiftctrlnas-nas-peel-reveal'),
            esc_attr__('Dismiss', 'shiftctrlnas-nas-peel-reveal'),
            $items,
            esc_url($url),
            esc_html__('Get Pro', 'shiftctrlnas-nas-peel-reveal')
        );
    }

    public static function dismissed(int $userId, string $licenseSlug): bool
    {
        $dismissed = get_user_meta($userId, self::USER_META, true);
        return is_array($dismissed) && isset($dismissed[$licenseSlug]);
    }

    public static function ajax_dismiss(): void
    {
        check_ajax_referer(self::ACTION, '_wpnonce');
        if (!current_user_can('read')) {
            wp_send_json_error(null, 403);
        }
        $slug = isset($_POST['dismiss_key']) ? sanitize_key(wp_unslash($_POST['dismiss_key'])) : '';
        if ($slug === '' || strlen($slug) > 64) {
            wp_send_json_error(null, 400);
        }
        $userId    = get_current_user_id();
        $dismissed = get_user_meta($userId, self::USER_META, true);
        $dismissed = is_array($dismissed) ? $dismissed : [];
        $dismissed[$slug] = time();
        update_user_meta($userId, self::USER_META, $dismissed);
        wp_send_json_success();
    }
}
