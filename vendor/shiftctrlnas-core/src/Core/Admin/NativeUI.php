<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

/**
 * NativeUI — WP-native page framework for plugin operational pages.
 *
 * Provides page shell, screen options, help tabs, and flash notices
 * using WordPress's own admin components, in the Nas UI look (AdminTheme).
 * Settings/License pages use CoreUI — this is only for plugin content
 * pages (lists, builders, entries).
 */
class NativeUI
{
    private static array $pages = [];

    public static function register_page(string $slug, array $config = []): void
    {
        self::$pages[$slug] = array_merge([
            'title'          => '',
            'plugin'         => '', // brand slug, e.g. 'nas-lightform': its key icon in the page header
            'screen_options' => [],
            'help_tabs'      => [],
        ], $config);
    }

    public static function is_native_page(): bool
    {
        return isset(self::$pages[self::current_page()]);
    }

    public static function get_registered_pages(): array
    {
        return self::$pages;
    }

    /**
     * Kept for plugins built on an older kernel: NativeUI pages are Nas UI
     * screens now, styled by AdminTheme.
     */
    public static function enqueue(): void
    {
        wp_enqueue_script('postbox');
    }

    public static function page_header(array $args = []): void
    {
        $defaults = [
            'title'       => '',
            'add_new_url' => '',
            'add_new_text' => __('Add New', 'shiftctrlnas-nas-peel-reveal'),
            'links'       => [], // label => URL, more buttons beside the title (e.g. Settings)
            'back_url'    => '',
            'back_text'   => '',
            'icon'        => '',
        ];
        $args = wp_parse_args($args, $defaults);

        echo '<div class="wrap nas-native-wrap">';
        echo AdminTheme::switch_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- switch_html() escapes every part it builds

        if ($args['back_url']) {
            printf(
                '<a href="%s" class="nas-native-back">&larr; %s</a>',
                esc_url($args['back_url']),
                esc_html($args['back_text'] ?: __('Back', 'shiftctrlnas-nas-peel-reveal'))
            );
        }

        echo '<h1 class="wp-heading-inline">';
        if ($args['icon']) {
            printf('<span class="dashicons %s"></span> ', esc_attr($args['icon']));
        }
        echo esc_html($args['title']);
        echo '</h1>';

        if ($args['add_new_url']) {
            printf(
                ' <a href="%s" class="page-title-action">%s</a>',
                esc_url($args['add_new_url']),
                esc_html($args['add_new_text'])
            );
        }
        foreach ((array) $args['links'] as $label => $url) {
            printf(' <a href="%s" class="page-title-action">%s</a>', esc_url($url), esc_html($label));
        }

        echo '<hr class="wp-header-end">';

        settings_errors();

        OnboardingEngine::render_inline_cards(force: true);
    }

    /**
     * CSS for the registered plugin's key icon beside the page title (drawn by
     * nas-ui.css from --nas-plugin-icon), added to the Nas UI style
     * (AdminTheme::enqueue()); '' when none is known.
     */
    public static function brand_icon_css(): string
    {
        $plugin = self::$pages[self::current_page()]['plugin'] ?? '';
        $url    = $plugin !== '' ? AdminTheme::plugin_icon_url($plugin) : '';
        return $url !== '' ? sprintf('body.nas-ui{--nas-plugin-icon:url("%s")}', esc_url($url)) : '';
    }

    /** The admin page slug of this request (?page=), or ''. */
    private static function current_page(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is; nothing is changed
        return isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    }

    public static function page_footer(): void
    {
        echo '</div>';
    }

    public static function flash(string $message, string $type = 'success', bool $dismissible = true): void
    {
        $class = 'notice notice-' . sanitize_html_class($type);
        if ($dismissible) {
            $class .= ' is-dismissible';
        }
        printf(
            '<div class="%s"><p>%s</p></div>',
            esc_attr($class),
            esc_html($message)
        );
    }

    public static function register_screen_options(string $hook, array $options): void
    {
        add_action('load-' . $hook, function () use ($options) {
            if (isset($options['per_page'])) {
                add_screen_option('per_page', [
                    'label'   => $options['per_page']['label'] ?? __('Items per page', 'shiftctrlnas-nas-peel-reveal'),
                    'default' => $options['per_page']['default'] ?? 20,
                    'option'  => $options['per_page']['option'] ?? '',
                ]);
            }
        });
    }

    public static function register_help_tabs(string $hook, array $tabs): void
    {
        add_action('load-' . $hook, function () use ($tabs) {
            $screen = get_current_screen();
            if (!$screen) {
                return;
            }
            foreach ($tabs as $tab) {
                $screen->add_help_tab([
                    'id'      => $tab['id'],
                    'title'   => $tab['title'],
                    'content' => $tab['content'],
                ]);
            }
        });
    }
}
