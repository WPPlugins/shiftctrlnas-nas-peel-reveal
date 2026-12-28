<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

/**
 * AdminTheme — the one look of every Nas admin screen.
 *
 * WordPress-native admin plus a thin brand layer (assets/css/nas-ui.css, handle
 * shiftctrlnas-ui),
 * scoped under the `nas-ui` body class so nothing outside Nas screens changes.
 * Each user picks Light (default) or Dark with the switch in the page header;
 * the choice is stored in user meta and printed server-side as a body class,
 * so a dark page never loads light first. Dark covers the Nas content area
 * only: WordPress's menu and top bar keep the user's colour scheme.
 */
final class AdminTheme
{
    public const USER_META = 'shiftctrlnas_ui_theme';
    public const THEMES    = ['light', 'dark'];

    private const AJAX_ACTION = 'shiftctrlnas_ui_theme';
    public const STYLE        = 'shiftctrlnas-ui';
    public const SCRIPT       = 'shiftctrlnas-ui';

    public static function boot(): void
    {
        add_filter('admin_body_class', [self::class, 'body_class']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_action('wp_ajax_' . self::AJAX_ACTION, [self::class, 'ajax_save_theme']);
    }

    /** Whether the current admin screen uses the Nas UI. */
    public static function applies(): bool
    {
        return Dashboard::screen_style() === Dashboard::STYLE_NAS_UI;
    }

    /* ─── The user's choice ──────────────────────────── */

    public static function theme_for(int $userId): string
    {
        $theme = get_user_meta($userId, self::USER_META, true);
        return in_array($theme, self::THEMES, true) ? $theme : 'light';
    }

    public static function save_theme(int $userId, string $theme): bool
    {
        if ($userId <= 0 || !in_array($theme, self::THEMES, true)) {
            return false;
        }
        update_user_meta($userId, self::USER_META, $theme);
        return true;
    }

    public static function ajax_save_theme(): void
    {
        check_ajax_referer(self::AJAX_ACTION, 'nonce');
        if (!current_user_can('read')) {
            wp_send_json_error(null, 403);
        }
        $theme = isset($_POST['theme']) ? sanitize_key(wp_unslash($_POST['theme'])) : '';
        if (!self::save_theme(get_current_user_id(), $theme)) {
            wp_send_json_error(null, 400);
        }
        wp_send_json_success(['theme' => $theme]);
    }

    /* ─── Page wiring ────────────────────────────────── */

    public static function body_class(string $classes): string
    {
        if (!self::applies()) {
            return $classes;
        }
        $classes .= ' nas-ui';
        if (self::theme_for(get_current_user_id()) === 'dark') {
            $classes .= ' nas-ui--dark';
        }
        return $classes;
    }

    public static function enqueue(): void
    {
        if (!self::applies()) {
            return;
        }
        wp_enqueue_style(self::STYLE, SHIFTCTRLNAS_CORE_URL . 'assets/css/nas-ui.css', [], SHIFTCTRLNAS_CORE_VERSION);
        wp_add_inline_style(self::STYLE, self::font_faces() . Dashboard::plugin_icon_css() . NativeUI::brand_icon_css());
        wp_enqueue_script(self::SCRIPT, SHIFTCTRLNAS_CORE_URL . 'assets/js/nas-ui.js', [], SHIFTCTRLNAS_CORE_VERSION, true);
        wp_localize_script(self::SCRIPT, 'shiftctrlnasUi', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'action'  => self::AJAX_ACTION,
            'nonce'   => wp_create_nonce(self::AJAX_ACTION),
            'copied'  => __('Copied', 'shiftctrlnas-nas-peel-reveal'),
        ]);
    }

    /** Inter, bundled with the kernel (OFL): titles and labels only. */
    private static function font_faces(): string
    {
        $base = SHIFTCTRLNAS_CORE_URL . 'assets/fonts/inter/';
        $css  = '';
        foreach (['500' => 'inter-medium', '600' => 'inter-semibold'] as $weight => $file) {
            $css .= sprintf(
                "@font-face{font-family:'Nas Inter';font-style:normal;font-weight:%s;font-display:swap;src:url('%s') format('woff2');}",
                $weight,
                esc_url($base . $file . '.woff2')
            );
        }
        return $css;
    }

    /* ─── Shared pieces ──────────────────────────────── */

    /**
     * The header of every Nas page: key icon, name, version, one plain line,
     * links (buttons to working pages, then Docs / Support) and the Light/Dark
     * switch.
     *
     * @param array{icon?:string, name:string, version?:string, description?:string,
     *              links?:array<string,string>, docs_url?:string, support_url?:string} $h
     *   icon: trusted static SVG markup.
     */
    public static function page_header(array $h): void
    {
        echo '<header class="nas-page-header">';
        if (!empty($h['icon'])) {
            echo '<span class="nas-page-header__icon" aria-hidden="true">' . $h['icon'] . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG from the kernel's own icon files
        }
        echo '<div class="nas-page-header__text"><h1>' . esc_html($h['name']);
        if (!empty($h['version'])) {
            echo ' <span class="nas-version">v' . esc_html($h['version']) . '</span>';
        }
        echo '</h1>';
        if (!empty($h['description'])) {
            echo '<p>' . esc_html($h['description']) . '</p>';
        }
        echo '</div><div class="nas-page-header__links">';
        foreach ((array) ($h['links'] ?? []) as $label => $url) {
            printf('<a class="button" href="%s">%s</a>', esc_url($url), esc_html($label));
        }
        if (!empty($h['docs_url'])) {
            printf('<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url($h['docs_url']), esc_html__('Docs', 'shiftctrlnas-nas-peel-reveal'));
        }
        if (!empty($h['support_url'])) {
            printf('<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url($h['support_url']), esc_html__('Support', 'shiftctrlnas-nas-peel-reveal'));
        }
        echo self::switch_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- switch_html() escapes every part it builds
        echo '</div></header>';
    }

    /** The Light/Dark switch shown in every Nas page header. */
    public static function switch_html(): string
    {
        $dark = self::theme_for(get_current_user_id()) === 'dark';
        $btn  = '<button type="button" class="nas-theme-switch__btn" data-nas-theme="%s" aria-pressed="%s">%s</button>';
        return sprintf(
            '<div class="nas-theme-switch" role="group" aria-label="%s">%s%s</div>',
            esc_attr__('Colour theme', 'shiftctrlnas-nas-peel-reveal'),
            sprintf($btn, 'light', $dark ? 'false' : 'true', esc_html__('Light', 'shiftctrlnas-nas-peel-reveal')),
            sprintf($btn, 'dark', $dark ? 'true' : 'false', esc_html__('Dark', 'shiftctrlnas-nas-peel-reveal'))
        );
    }

    /** The plugin's page on the store (its documentation), e.g. …/plugins/nas-slider/. */
    public static function product_page_url(string $slug): string
    {
        return trailingslashit(SHIFTCTRLNAS_PRODUCT_SITE_URL) . 'plugins/' . sanitize_key($slug) . '/';
    }

    /** The store's support page. */
    public static function support_url(): string
    {
        return trailingslashit(SHIFTCTRLNAS_PRODUCT_SITE_URL) . 'support/';
    }

    /**
     * The brand key icon of a Nas plugin (assets/icons/plugins/<slug>.svg),
     * or '' for an unknown slug. The files ship with the kernel.
     */
    public static function plugin_icon(string $slug): string
    {
        static $cache = [];
        if (!isset($cache[$slug])) {
            $file = SHIFTCTRLNAS_CORE_PATH . 'assets/icons/plugins/' . sanitize_key($slug) . '.svg';
            $cache[$slug] = is_readable($file) ? (string) file_get_contents($file) : '';
        }
        return $cache[$slug];
    }

    /** URL of a Nas plugin's brand key icon, or '' for an unknown slug. */
    public static function plugin_icon_url(string $slug): string
    {
        $slug = sanitize_key($slug);
        return is_readable(SHIFTCTRLNAS_CORE_PATH . "assets/icons/plugins/{$slug}.svg")
            ? SHIFTCTRLNAS_CORE_URL . "assets/icons/plugins/{$slug}.svg"
            : '';
    }
}
