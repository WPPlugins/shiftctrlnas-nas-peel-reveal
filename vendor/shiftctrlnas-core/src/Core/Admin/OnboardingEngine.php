<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\Admin\NativeUI\SidebarMetaBox;
use ShiftCtrlNas\Core\Engines\Assets;

/**
 * Centralized Onboarding Engine — three rendering modes from one registration.
 *
 * Modes:
 *   1. Help tab            — the panels, in WordPress's own Help tab (top right)
 *   2. Inline step cards   — a dismissible Getting Started card via admin_notices
 *   3. Editor meta box     — sidebar meta box for Gutenberg/classic editor
 *
 * Plugins register once. The engine picks the right renderer for each screen.
 *
 * Usage in any plugin's AdminEngine::boot():
 *
 *   OnboardingEngine::register('nas-slider', [
 *       [
 *           'title'   => 'Getting Started',
 *           'content' => '<p>Sidebar help text.</p>',
 *           'icon'    => 'dashicons-images-alt2',
 *           'screen'  => 'edit-shiftctrlnas_slider',
 *           'steps'   => [
 *               ['title' => 'Create a Slider',  'text' => 'Click <strong>Add New</strong>...'],
 *               ['title' => 'Configure',         'text' => 'Set transitions...'],
 *               ['title' => 'Embed',              'text' => 'Paste <code>[nas_slider]</code>...'],
 *           ],
 *       ],
 *   ]);
 *
 * The 'steps' key is optional. When present, inline cards or meta box render
 * automatically on the matching screen. Without 'steps', only the Help tab shows.
 */
class OnboardingEngine
{
    private static array $panels = [];
    private static bool $booted = false;
    private static bool $inline_cards_rendered = false;

    /**
     * Register onboarding panels for a plugin.
     *
     * @param string $slug   Plugin slug.
     * @param array  $panels Array of [title, content, icon, screen, ?steps, ?description].
     */
    public static function register(string $slug, array $panels): void
    {
        self::$panels[$slug] = $panels;
    }

    /**
     * Boot the engine — call once from Core.
     */
    public static function boot(): void
    {
        if (self::$booted) return;
        self::$booted = true;

        // Guides in WordPress's Help tab
        add_action('admin_head', [self::class, 'add_help_tabs']);

        // Inline step cards (admin_notices), their style and dismiss script
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_action('admin_notices', [self::class, 'render_inline_cards']);

        // Editor meta box — delegates to NativeUI\SidebarMetaBox
        add_action('add_meta_boxes', [self::class, 'register_editor_metaboxes'], 5);

        // AJAX dismiss
        add_action('wp_ajax_shiftctrlnas_dismiss_onboarding', [self::class, 'ajax_dismiss']);
    }

    /** The shared admin style and script, on a screen that shows Getting Started cards. */
    public static function enqueue(): void
    {
        $screen = get_current_screen();
        if ($screen && $screen->base !== 'post' && self::steps_panel_for($screen->id)
            && !get_user_meta(get_current_user_id(), self::dismiss_key($screen->id), true)) {
            Assets::use_admin();
        }
    }

    /**
     * Get all registered panels (read-only).
     */
    public static function get_panels(): array
    {
        return self::$panels;
    }

    /* ══════════════════════════════════════════════════════
       1. HELP TAB
       ══════════════════════════════════════════════════════ */

    /** The guides go in WordPress's own Help tab (top right) of their screen. */
    public static function add_help_tabs(): void
    {
        $screen = get_current_screen();
        if (!$screen) return;

        foreach (self::panels_for($screen->id) as $i => $panel) {
            $screen->add_help_tab([
                'id'      => 'nas-guide-' . $i,
                'title'   => $panel['title'] ?? __('Guide', 'shiftctrlnas-nas-peel-reveal'),
                'content' => wp_kses_post($panel['content'] ?? ''),
            ]);
        }
    }

    /* ══════════════════════════════════════════════════════
       2. INLINE STEP CARDS (admin_notices)
       ══════════════════════════════════════════════════════ */

    /**
     * Render inline onboarding step cards on matching screens.
     * Only fires for panels that have a 'steps' array.
     */
    public static function render_inline_cards(bool $force = false): void
    {
        if (self::$inline_cards_rendered) return;

        $screen = get_current_screen();
        if (!$screen) return;

        // Don't render on Gutenberg editor screens — meta box handles those.
        if ($screen->base === 'post') return;

        // On NativeUI submenu pages, skip the admin_notices call —
        // NativeUI::page_header() calls this directly inside .wrap.
        if (!$force && NativeUI::is_native_page()) return;

        $panel = self::steps_panel_for($screen->id);
        if (!$panel) return;

        $dismiss_key = self::dismiss_key($screen->id);
        if (get_user_meta(get_current_user_id(), $dismiss_key, true)) return;

        $steps       = $panel['steps'];
        $nas_ui      = AdminTheme::applies();
        $title       = $panel['title'] ?? '';
        $description = $panel['description'] ?? '';
        ?>
        <div class="nas-onboarding-cards<?php echo $nas_ui ? ' notice nas-getting-started' : ''; ?>" id="nas-onboarding-cards">
            <button type="button" class="nas-onboarding-cards-dismiss" aria-label="<?php esc_attr_e('Dismiss', 'shiftctrlnas-nas-peel-reveal'); ?>"
                    data-nas-dismiss="onboarding" data-dismiss-key="<?php echo esc_attr($dismiss_key); ?>">&times;</button>
            <?php if ($title): ?>
                <h2 class="nas-onboarding-cards-title"><?php echo esc_html($title); ?></h2>
            <?php endif; ?>
            <?php if ($description): ?>
                <p class="nas-onboarding-cards-desc"><?php echo esc_html($description); ?></p>
            <?php endif; ?>
            <div class="nas-onboarding-cards-grid">
                <?php foreach ($steps as $i => $step): ?>
                <div class="nas-onboarding-cards-step">
                    <div class="nas-onboarding-cards-num"><?php echo absint($i + 1); ?></div>
                    <h3><?php echo esc_html($step['title']); ?></h3>
                    <p><?php echo wp_kses_post($step['text']); ?></p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        self::$inline_cards_rendered = true;
        Assets::use_admin(); // style (screens without the Nas UI) and the dismiss script
    }

    /* ══════════════════════════════════════════════════════
       3. EDITOR META BOX — delegates to NativeUI\SidebarMetaBox
       ══════════════════════════════════════════════════════ */

    /**
     * Scan registered panels and push editor-targeted ones into SidebarMetaBox.
     * Runs on add_meta_boxes priority 5 (SidebarMetaBox listens at 10).
     */
    public static function register_editor_metaboxes(): void
    {
        $screen = get_current_screen();
        if (!$screen) return;

        foreach (self::$panels as $slug => $panels) {
            foreach ($panels as $i => $panel) {
                if (empty($panel['steps'])) continue;

                $target = $panel['screen'] ?? '';
                $post_type = '';

                // Resolve post_type from screen target
                if (str_starts_with($target, 'edit-')) {
                    $post_type = substr($target, 5);
                } elseif (str_starts_with($target, 'post-')) {
                    $post_type = substr($target, 5);
                }

                // Skip if no post_type resolved — not an editor target
                if (empty($post_type)) continue;

                // Nas UI edit screens keep their side column for the live preview;
                // their Getting Started steps show as the dismissible card on the list screen.
                if (EditScreen::handles($post_type)) continue;

                // Also check for explicit editor_metabox key
                $box_slug = 'onboarding-' . $slug . ($i > 0 ? '-' . $i : '');

                SidebarMetaBox::register($box_slug, [
                    'title'       => $panel['title'] ?? __('Getting Started', 'shiftctrlnas-nas-peel-reveal'),
                    'post_type'   => $post_type,
                    'position'    => 'side',
                    'priority'    => 'high',
                    'dismissible' => true,
                    'dismiss_key' => 'shiftctrlnas_sidebar_onboarding_' . sanitize_key($slug),
                    'description' => $panel['description'] ?? '',
                    'steps'       => $panel['steps'],
                ]);
            }
        }
        // SidebarMetaBox::register_meta_boxes() fires at add_meta_boxes priority 10
    }

    /* ══════════════════════════════════════════════════════
       AJAX DISMISS
       ══════════════════════════════════════════════════════ */

    public static function ajax_dismiss(): void
    {
        check_ajax_referer('shiftctrlnas_dismiss_onboarding', '_wpnonce');
        if (!current_user_can('read')) {
            wp_send_json_error(null, 403);
        }

        $key = isset($_POST['dismiss_key']) ? sanitize_key(wp_unslash($_POST['dismiss_key'])) : '';
        if (empty($key) || !str_starts_with($key, 'shiftctrlnas_onboarding_')) {
            wp_send_json_error(null, 400);
        }

        update_user_meta(get_current_user_id(), $key, 1);
        wp_send_json_success();
    }

    /* ══════════════════════════════════════════════════════
       INTERNAL HELPERS
       ══════════════════════════════════════════════════════ */

    private static function panels_for(string $screen_id): array
    {
        $matches = [];
        foreach (self::$panels as $slug => $panels) {
            foreach ($panels as $panel) {
                $target = $panel['screen'] ?? '';
                if (self::screen_matches($target, $screen_id)) {
                    $matches[] = $panel;
                }
            }
        }
        return $matches;
    }

    /**
     * Find the first panel with steps for a given screen ID.
     */
    private static function steps_panel_for(string $screen_id): ?array
    {
        foreach (self::$panels as $slug => $panels) {
            foreach ($panels as $panel) {
                if (empty($panel['steps'])) continue;
                $target = $panel['screen'] ?? '';
                if (self::screen_matches($target, $screen_id)) {
                    return $panel;
                }
            }
        }
        return null;
    }

    /**
     * Match a registered screen target against the current WP screen ID.
     * Targets for Nas-menu pages come from Dashboard::page_hook(), which uses
     * WordPress's own naming rule, so an exact match is enough.
     */
    private static function screen_matches(string $target, string $screen_id): bool
    {
        return $target === $screen_id;
    }

    /**
     * Generate a user-meta dismiss key from screen ID.
     */
    private static function dismiss_key(string $screen_id): string
    {
        return 'shiftctrlnas_onboarding_' . sanitize_key($screen_id);
    }
}
