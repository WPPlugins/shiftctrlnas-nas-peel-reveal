<?php

namespace ShiftCtrlNas\Core\Admin\NativeUI;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\Engines\Assets;

/**
 * SidebarMetaBox — Reusable inspector sidebar meta box for any admin screen.
 *
 * A Core foundry component for registering dismissible (or persistent) meta boxes
 * in the Gutenberg/classic editor sidebar, the nav-menus screen, or any screen
 * that supports meta boxes.
 *
 * Plugins register once. The component handles screen matching, rendering,
 * dismiss persistence, and CSS dedup.
 *
 * Usage (any plugin AdminEngine::boot()):
 *
 *   SidebarMetaBox::register('nas-card-creator-onboarding', [
 *       'title'       => 'Getting Started',
 *       'post_type'   => 'shiftctrlnas_card',           // Show on this post type's editor
 *       'position'    => 'side',               // 'side', 'normal', 'advanced'
 *       'priority'    => 'high',               // 'high', 'core', 'default', 'low'
 *       'dismissible' => true,                 // Adds dismiss button + user meta
 *       'description' => 'Optional intro text',
 *       'steps'       => [                     // Numbered step cards
 *           ['title' => 'Step 1', 'text' => 'Do this first.'],
 *           ['title' => 'Step 2', 'text' => 'Then do this.'],
 *       ],
 *   ]);
 *
 *   // Or with raw HTML content:
 *   SidebarMetaBox::register('my-help-box', [
 *       'title'     => 'Quick Help',
 *       'post_type' => 'shiftctrlnas_card',
 *       'content'   => '<p>Some helpful HTML content.</p>',
 *   ]);
 *
 *   // Or with a render callback:
 *   SidebarMetaBox::register('my-dynamic-box', [
 *       'title'     => 'Dynamic Panel',
 *       'screen'    => 'nav-menus',            // Target any WP screen ID
 *       'callback'  => [MyClass::class, 'render_panel'],
 *   ]);
 *
 * Screen targeting (checked in order):
 *   - 'post_type' => 'shiftctrlnas_card'     — matches the post editor for that CPT
 *   - 'screen'    => 'nav-menus'    — matches an exact WP screen ID
 *   - 'base'      => 'post'        — matches any screen with that base
 */
class SidebarMetaBox
{
    /** @var array<string, array> slug => config */
    private static array $boxes = [];

    private static bool $booted = false;

    /**
     * Register a sidebar meta box.
     *
     * @param string $slug   Unique identifier for this box.
     * @param array  $config Box configuration.
     */
    public static function register(string $slug, array $config): void
    {
        self::$boxes[$slug] = wp_parse_args($config, [
            'title'       => '',
            'post_type'   => '',        // Target: post editor for this CPT
            'screen'      => '',        // Target: exact WP screen ID (e.g. 'nav-menus')
            'base'        => '',        // Target: screen base (e.g. 'post')
            'position'    => 'side',    // 'side', 'normal', 'advanced'
            'priority'    => 'high',    // 'high', 'core', 'default', 'low'
            'dismissible' => false,     // Show dismiss button, persist in user meta
            'dismiss_key' => '',        // Custom dismiss meta key (auto-generated if empty)
            'description' => '',        // Intro text above steps/content
            'steps'       => [],        // Numbered steps: [['title' => ..., 'text' => ...], ...]
            'content'     => '',        // Raw HTML content (used if no steps and no callback)
            'callback'    => null,      // callable($post, $box) — full control rendering
        ]);
    }

    /**
     * Boot the component — call once from Core.
     */
    public static function boot(): void
    {
        if (self::$booted) return;
        self::$booted = true;

        add_action('add_meta_boxes', [self::class, 'register_meta_boxes']);
        add_action('wp_ajax_shiftctrlnas_dismiss_sidebar_metabox', [self::class, 'ajax_dismiss']);
    }

    /**
     * Get all registered boxes (read-only).
     */
    public static function get_boxes(): array
    {
        return self::$boxes;
    }

    /* ══════════════════════════════════════════════════════
       REGISTRATION
       ══════════════════════════════════════════════════════ */

    public static function register_meta_boxes(): void
    {
        $screen = get_current_screen();
        if (!$screen) return;

        foreach (self::$boxes as $slug => $box) {
            if (!self::matches_screen($box, $screen)) continue;

            // Check dismiss
            $dismiss_key = self::resolve_dismiss_key($slug, $box);
            if ($box['dismissible'] && get_user_meta(get_current_user_id(), $dismiss_key, true)) {
                continue;
            }

            // Style and dismiss script (add_meta_boxes runs before the page head is printed).
            Assets::use_admin();

            $captured_box = $box;
            $captured_key = $dismiss_key;

            // Determine the screen target for add_meta_box
            $target = $box['post_type'] ?: $screen->id;

            add_meta_box(
                'nas-sidebar-' . sanitize_key($slug),
                $box['title'] ?: __('Info', 'shiftctrlnas-nas-peel-reveal'),
                function ($post) use ($captured_box, $captured_key) {
                    self::render($captured_box, $captured_key, $post);
                },
                $target,
                $box['position'],
                $box['priority']
            );
        }
    }

    /* ══════════════════════════════════════════════════════
       SCREEN MATCHING
       ══════════════════════════════════════════════════════ */

    private static function matches_screen(array $box, \WP_Screen $screen): bool
    {
        // post_type targeting: match post editor for that CPT
        if (!empty($box['post_type'])) {
            return $screen->base === 'post' && $screen->post_type === $box['post_type'];
        }

        // Exact screen ID
        if (!empty($box['screen'])) {
            return $screen->id === $box['screen'];
        }

        // Screen base
        if (!empty($box['base'])) {
            return $screen->base === $box['base'];
        }

        return false;
    }

    /* ══════════════════════════════════════════════════════
       RENDERING
       ══════════════════════════════════════════════════════ */

    private static function render(array $box, string $dismiss_key, $post): void
    {
        // Custom callback takes full control
        if (is_callable($box['callback'])) {
            call_user_func($box['callback'], $post, $box);
            if ($box['dismissible']) {
                self::render_dismiss_button($dismiss_key);
            }
            return;
        }

        echo '<div class="nas-sidebar-metabox">';

        // Description
        if (!empty($box['description'])) {
            printf(
                '<p class="nas-sidebar-metabox-desc">%s</p>',
                esc_html($box['description'])
            );
        }

        // Numbered steps
        if (!empty($box['steps'])) {
            foreach ($box['steps'] as $i => $step) {
                echo '<div class="nas-sidebar-metabox-step">';
                printf(
                    '<strong><span class="nas-sidebar-step-num">%d</span> %s</strong>',
                    absint($i + 1),
                    esc_html($step['title'] ?? '')
                );
                printf('<p>%s</p>', wp_kses_post($step['text'] ?? ''));
                echo '</div>';
            }
        }

        // Raw HTML content
        if (empty($box['steps']) && !empty($box['content'])) {
            echo '<div class="nas-sidebar-metabox-content">';
            echo wp_kses_post($box['content']);
            echo '</div>';
        }

        // Dismiss button
        if ($box['dismissible']) {
            self::render_dismiss_button($dismiss_key);
        }

        echo '</div>';
    }

    private static function render_dismiss_button(string $dismiss_key): void
    {
        printf(
            '<button type="button" class="button nas-sidebar-metabox-dismiss" data-nas-dismiss="sidebar" data-dismiss-key="%s">%s</button>',
            esc_attr($dismiss_key),
            esc_html__('Got it, dismiss', 'shiftctrlnas-nas-peel-reveal')
        );
    }

    /* ══════════════════════════════════════════════════════
       AJAX DISMISS
       ══════════════════════════════════════════════════════ */

    public static function ajax_dismiss(): void
    {
        check_ajax_referer('shiftctrlnas_dismiss_sidebar_metabox', '_wpnonce');
        if (!current_user_can('read')) {
            wp_send_json_error(null, 403);
        }

        $key = isset($_POST['dismiss_key']) ? sanitize_key(wp_unslash($_POST['dismiss_key'])) : '';
        if (empty($key) || !str_starts_with($key, 'shiftctrlnas_sidebar_')) {
            wp_send_json_error(__('Invalid key.', 'shiftctrlnas-nas-peel-reveal'), 400);
        }

        update_user_meta(get_current_user_id(), $key, 1);
        wp_send_json_success();
    }

    /* ══════════════════════════════════════════════════════
       HELPERS
       ══════════════════════════════════════════════════════ */

    private static function resolve_dismiss_key(string $slug, array $box): string
    {
        if (!empty($box['dismiss_key'])) {
            return $box['dismiss_key'];
        }
        return 'shiftctrlnas_sidebar_' . sanitize_key($slug);
    }
}
