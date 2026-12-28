<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

/**
 * EditScreen — the one layout of every Nas edit screen (card, slider, form,
 * reveal, animation).
 *
 * A plugin registers its post type with its editor and preview callbacks; the
 * kernel adds the boxes and owns the layout:
 *   - the editor in WordPress's main column, the live preview in the side
 *     column right under Publish (sticky, so it stays visible);
 *   - both boxes always open: a collapsed state saved earlier is ignored;
 *   - a bar above the title: the embed shortcode (+ Copy) and the Light/Dark switch;
 * The screen gets the Nas UI look (AdminTheme). Fields inside the editor are
 * rendered with EditorFields.
 */
final class EditScreen
{
    /** @var array<string, array{editor_title:string, editor:callable, preview_title:string, preview:callable, shortcode:?callable, block:string, license_slug:string}> */
    private static array $screens = [];

    public static function boot(): void
    {
        add_action('add_meta_boxes', [self::class, 'add_boxes'], 10, 1);
        add_action('edit_form_top', [self::class, 'render_editbar']);
    }

    /**
     * @param array{
     *   editor_title: string,
     *   editor: callable,          fn(\WP_Post $post): void
     *   preview_title: string,
     *   preview: callable,         fn(\WP_Post $post): void
     *   shortcode?: callable|null  fn(int $postId): string, the embed shortcode
     *   block?: string             title of the block that shows it, e.g. 'Nas Card'
     *   license_slug?: string      the plugin's licence slug, e.g. 'nas-card-creator':
     *                              without its Pro add-on, EditorFields leaves Pro controls out
     * } $args
     */
    public static function register(string $postType, array $args): void
    {
        foreach (['editor_title', 'editor', 'preview_title', 'preview'] as $key) {
            if (empty($args[$key])) {
                throw new \InvalidArgumentException(esc_html("EditScreen::register('{$postType}'): '{$key}' is required."));
            }
        }
        self::$screens[$postType] = [
            'editor_title'  => (string) $args['editor_title'],
            'editor'        => $args['editor'],
            'preview_title' => (string) $args['preview_title'],
            'preview'       => $args['preview'],
            'shortcode'     => $args['shortcode'] ?? null,
            'block'         => (string) ($args['block'] ?? ''),
            'license_slug'  => (string) ($args['license_slug'] ?? ''),
        ];

        // Never collapsed, whatever was saved before; tagged for the Nas UI layout.
        add_filter("postbox_classes_{$postType}_" . self::editor_id($postType), static fn(array $c) => self::box_classes($c, 'nas-editor-box'));
        add_filter("postbox_classes_{$postType}_" . self::preview_id($postType), static fn(array $c) => self::box_classes($c, 'nas-preview-box'));
        // Default box order (a user's own drag-and-drop order still wins).
        add_filter("get_user_option_meta-box-order_{$postType}", static fn($order) => self::default_order($postType, $order));
    }

    public static function handles(string $postType): bool
    {
        return isset(self::$screens[$postType]);
    }

    /** Licence slug the post type's plugin registered ('' when not given). */
    public static function license_slug(string $postType): string
    {
        return self::$screens[$postType]['license_slug'] ?? '';
    }

    public static function editor_id(string $postType): string
    {
        return $postType . '_editor';
    }

    public static function preview_id(string $postType): string
    {
        return $postType . '_preview';
    }

    /* ─── Boxes ──────────────────────────────────────── */

    public static function add_boxes(string $postType): void
    {
        $screen = self::$screens[$postType] ?? null;
        if (!$screen) {
            return;
        }
        $editor = $screen['editor'];
        $slug   = $screen['license_slug'] !== '' ? $screen['license_slug'] : Dashboard::plugin_of_post_type($postType);
        add_meta_box(self::editor_id($postType), $screen['editor_title'], static function ($post, $box = []) use ($editor, $slug) {
            EditorFields::product($slug);
            call_user_func($editor, $post, $box);
        }, $postType, 'normal', 'high');
        add_meta_box(self::preview_id($postType), $screen['preview_title'], $screen['preview'], $postType, 'side', 'core');
    }

    /** @param string[] $classes */
    private static function box_classes(array $classes, string $role): array
    {
        $classes   = array_values(array_diff($classes, ['closed']));
        $classes[] = $role;
        return $classes;
    }

    private static function default_order(string $postType, mixed $order): mixed
    {
        if (!empty($order)) {
            return $order;
        }
        return [
            'side'   => 'submitdiv,' . self::preview_id($postType),
            'normal' => self::editor_id($postType),
        ];
    }

    /* ─── Live preview frame ─────────────────────────── */

    /**
     * The live preview box content: a frame showing $url (a preview document,
     * see send_preview_document()), sized to its content. nas-ui.js reloads it
     * on Refresh and whenever the page dispatches a `nas:preview-refresh` event.
     */
    public static function preview_frame(string $url, string $title): void
    {
        printf(
            '<div class="nas-preview"><div class="nas-preview__stage"><iframe class="nas-preview__frame" data-nas-preview src="%s" title="%s"></iframe></div>'
            . '<div class="nas-preview__bar"><span class="nas-preview__status" aria-live="polite"></span>'
            . '<button type="button" class="button button-small" data-nas-preview-refresh><span class="dashicons dashicons-update" aria-hidden="true"></span> %s</button></div></div>',
            esc_url($url),
            esc_attr($title),
            esc_html__('Refresh', 'shiftctrlnas-nas-peel-reveal')
        );
    }

    /**
     * The live preview box content for a preview drawn in the page itself
     * (no frame): $stage is the previewed markup, centred on the preview
     * background; $bar holds its controls. Both are trusted plugin markup.
     */
    public static function preview_stage(string $stage, string $bar = ''): void
    {
        printf(
            '<div class="nas-preview"><div class="nas-preview__stage nas-preview__stage--centered">%s</div>%s</div>',
            $stage, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- preview markup escaped by its renderer
            $bar !== '' ? '<div class="nas-preview__bar">' . $bar . '</div>' : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- toolbar markup escaped by its renderer
        );
    }

    /**
     * Before rendering a preview_frame() endpoint's markup: register every
     * front-end asset (plugins and add-ons register theirs on
     * wp_enqueue_scripts), then empty the queue, so the preview page loads
     * exactly what the rendered markup enqueues and nothing else.
     */
    public static function prepare_preview(): void
    {
        do_action('wp_enqueue_scripts'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook, fired for the preview document
        wp_styles()->queue  = [];
        wp_scripts()->queue = [];
    }

    /**
     * Print a standalone preview page and stop: $body (front-end markup, as the
     * visitor gets it) with the styles and scripts it enqueued while rendering.
     * For a preview_frame() endpoint, after the caller checked nonce and rights.
     * Never returns (exit).
     */
    public static function send_preview_document(string $body): void
    {
        nocache_headers();
        header('Content-Type: text/html; charset=' . get_option('blog_charset'));
        remove_action('wp_print_styles', 'print_emoji_styles'); // front-end emoji CSS: not part of the preview
        // The frame's own page look, printed by wp_print_styles() below with everything else.
        wp_register_style('shiftctrlnas-preview', false, [], SHIFTCTRLNAS_CORE_VERSION);
        wp_add_inline_style('shiftctrlnas-preview', 'html,body{margin:0;background:transparent}body{padding:12px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}');
        wp_enqueue_style('shiftctrlnas-preview');
        ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_print_styles(); ?>
</head>
<body>
<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- front-end markup escaped by its renderer ?>
<?php wp_print_scripts(); ?>
</body>
</html>
        <?php
        exit;
    }

    /* ─── Embed line + header icon ───────────────────── */

    /** The bar above the title: the embed line (saved posts only) and the Light/Dark switch. */
    public static function render_editbar(\WP_Post $post): void
    {
        $screen = self::$screens[$post->post_type] ?? null;
        if (!$screen) {
            return;
        }
        $code = ($screen['shortcode'] && $post->post_status !== 'auto-draft')
            ? (string) call_user_func($screen['shortcode'], (int) $post->ID)
            : '';

        echo '<div class="nas-editbar">';
        if ($code !== '') {
            $intro = $screen['block'] !== ''
                /* translators: %s: block title, e.g. "Nas Card" */
                ? sprintf(__('Show it on a page with the “%s” block or', 'shiftctrlnas-nas-peel-reveal'), $screen['block'])
                : __('Show it on a page with', 'shiftctrlnas-nas-peel-reveal');
            printf(
                '<div class="nas-embed"><span class="dashicons dashicons-shortcode" aria-hidden="true"></span><span>%s</span><code>%s</code><button type="button" class="button-link nas-embed__copy" data-nas-copy="%s">%s</button></div>',
                esc_html($intro),
                esc_html($code),
                esc_attr($code),
                esc_html__('Copy', 'shiftctrlnas-nas-peel-reveal')
            );
        }
        echo AdminTheme::switch_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- switch_html() escapes every part it builds
        echo '</div>';
    }
}
