<?php

namespace ShiftCtrlNas\NasPeelReveal\Engines;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\Admin\EditorFields;
use ShiftCtrlNas\Core\Admin\EditScreen;
use ShiftCtrlNas\Core\Engines\Features;
use ShiftCtrlNas\NasPeelReveal\Settings;

/**
 * The shiftctrlnas_peel edit screen: the editor and the live preview (laid out by the
 * kernel's EditScreen, fields drawn with EditorFields; the preview renders
 * the unsaved form through the shortcode, as visitors will see it), and the
 * save path. The Pro add-on adds its fields through the shiftctrlnas_peel_meta_* hooks.
 */
class MetaEngine
{
    /** Editor fields sent to the preview, with the shortcode attribute each one sets. */
    private const PREVIEW_FIELDS = [
        'shiftctrlnas_peel_layout'       => 'layout',
        'shiftctrlnas_peel_image'        => 'image',
        'shiftctrlnas_peel_image_after'  => 'image_after',
        'shiftctrlnas_peel_title'        => 'title',
        'shiftctrlnas_peel_body'         => 'body',
        'shiftctrlnas_peel_width'        => 'width',
        'shiftctrlnas_peel_custom_w'     => 'custom_w',
        'shiftctrlnas_peel_custom_h'     => 'custom_h',
        'shiftctrlnas_peel_ratio'        => 'ratio',
        'shiftctrlnas_peel_direction'    => 'direction',
        'shiftctrlnas_peel_trigger'      => 'trigger',
        'shiftctrlnas_peel_speed'        => 'speed',
        'shiftctrlnas_peel_handle_color' => 'handle_color',
    ];

    public static function boot(): void
    {
        EditScreen::register('shiftctrlnas_peel', [
            'license_slug'  => 'nas-peel-reveal',
            'editor_title'  => __('Reveal', 'shiftctrlnas-nas-peel-reveal'),
            'editor'        => [self::class, 'render_meta_box'],
            'preview_title' => __('Live preview', 'shiftctrlnas-nas-peel-reveal'),
            'preview'       => [self::class, 'render_preview'],
            'shortcode'     => static fn(int $id): string => sprintf('[shiftctrlnas_peel id="%d"]', $id),
            'block'         => __('Nas Reveal & Compare', 'shiftctrlnas-nas-peel-reveal'),
        ]);
        add_action('save_post', [self::class, 'save_peel_meta']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_meta_assets']);
        add_action('wp_ajax_shiftctrlnas_peel_preview', [self::class, 'ajax_preview']);
    }

    public static function enqueue_meta_assets(string $hook): void
    {
        if (!in_array($hook, ['post.php', 'post-new.php'], true)) {
            return;
        }

        $screen = get_current_screen();
        if (!$screen || $screen->post_type !== 'shiftctrlnas_peel') {
            return;
        }

        wp_enqueue_media();
        wp_enqueue_script(
            'shiftctrlnas-peel-meta',
            SHIFTCTRLNAS_NAS_PEEL_REVEAL_URL . 'assets/js/admin.js',
            [],
            SHIFTCTRLNAS_NAS_PEEL_REVEAL_VERSION,
            true
        );
        wp_localize_script('shiftctrlnas-peel-meta', 'shiftctrlnasPeelMeta', [
            'fields' => array_keys(self::PREVIEW_FIELDS),
        ]);
    }

    public static function render_meta_box($post): void
    {
        wp_nonce_field('shiftctrlnas_peel_meta_nonce', 'shiftctrlnas_peel_meta_nonce_field');

        $layout       = get_post_meta($post->ID, '_shiftctrlnas_peel_layout', true) ?: 'peel';
        $image        = get_post_meta($post->ID, '_shiftctrlnas_peel_image', true);
        $title        = get_post_meta($post->ID, '_shiftctrlnas_peel_title', true);
        $body         = get_post_meta($post->ID, '_shiftctrlnas_peel_body', true);
        $width        = get_post_meta($post->ID, '_shiftctrlnas_peel_width', true) ?: 'full';
        $custom_w     = get_post_meta($post->ID, '_shiftctrlnas_peel_custom_w', true);
        $custom_h     = get_post_meta($post->ID, '_shiftctrlnas_peel_custom_h', true);
        $ratio        = get_post_meta($post->ID, '_shiftctrlnas_peel_ratio', true) ?: '16/9';
        $site         = Settings::site_defaults(); // a new reveal starts from the settings page
        $direction    = get_post_meta($post->ID, '_shiftctrlnas_peel_direction', true) ?: $site['direction'];
        $trigger      = get_post_meta($post->ID, '_shiftctrlnas_peel_trigger', true) ?: $site['trigger'];
        $speed        = get_post_meta($post->ID, '_shiftctrlnas_peel_speed', true) ?: $site['speed'];
        // Without the Pro add-on its options are not shown at all (a stored Pro
        // choice is kept when saving, see save_peel_meta); with it they show,
        // locked until the licence is active.
        $pro          = Features::provided('nas-peel-reveal');
        $is_compare   = $pro && $layout === 'compare';

        echo '<div class="nas-peel-editor">';

        if ($pro) {
            EditorFields::section_start(__('Style', 'shiftctrlnas-nas-peel-reveal'));
            EditorFields::select([
                'id' => 'shiftctrlnas_peel_layout', 'name' => 'shiftctrlnas_peel_layout', 'value' => $layout, 'wide' => true,
                'label' => __('Effect', 'shiftctrlnas-nas-peel-reveal'),
                'desc'  => __('Peel: the first image lifts away to show the text under it. Comparison: a handle slides between two images.', 'shiftctrlnas-nas-peel-reveal'),
                'options' => [
                    'peel'    => __('Peel reveal', 'shiftctrlnas-nas-peel-reveal'),
                    'compare' => __('Before / after comparison', 'shiftctrlnas-nas-peel-reveal'),
                ],
                'locked_options' => ['compare' => !Features::allowed('nas-peel-reveal', 'compare_mode')],
            ]);
            EditorFields::section_end();
        }

        EditorFields::section_start(
            __('Images', 'shiftctrlnas-nas-peel-reveal'),
            __('Pick from the media library; administrators and editors can also paste the address of an image on another website. The featured image is only used for theme thumbnails.', 'shiftctrlnas-nas-peel-reveal')
        );
        EditorFields::image_url([
            'id' => 'shiftctrlnas_peel_image', 'name' => 'shiftctrlnas_peel_image', 'value' => $image, 'wide' => true,
            'label' => __('First image (shown at the start)', 'shiftctrlnas-nas-peel-reveal'),
            'placeholder' => 'https://',
        ]);
        if (Features::allowed('nas-peel-reveal', 'compare_mode')) {
            // The Pro add-on adds the second image field (hidden unless the effect is Comparison).
            do_action('shiftctrlnas_peel_meta_compare_image', (int) $post->ID, $layout);
        }
        EditorFields::section_end();

        EditorFields::section_start(__('Text under the image', 'shiftctrlnas-nas-peel-reveal'), '', '', $is_compare, 'nas-peel-only');
        EditorFields::input([
            'id' => 'shiftctrlnas_peel_title', 'name' => 'shiftctrlnas_peel_title', 'value' => $title, 'wide' => true,
            'label' => __('Title', 'shiftctrlnas-nas-peel-reveal'),
        ]);
        EditorFields::textarea([
            'id' => 'shiftctrlnas_peel_body', 'name' => 'shiftctrlnas_peel_body', 'value' => $body, 'rows' => 3, 'wide' => true,
            'label' => __('Text', 'shiftctrlnas-nas-peel-reveal'),
            'desc'  => __('Links, bold and italic are allowed.', 'shiftctrlnas-nas-peel-reveal'),
        ]);
        EditorFields::section_end();

        EditorFields::section_start(__('Size', 'shiftctrlnas-nas-peel-reveal'));
        EditorFields::grid_start();
        EditorFields::select([
            'id' => 'shiftctrlnas_peel_width', 'name' => 'shiftctrlnas_peel_width', 'value' => $width,
            'label' => __('Width', 'shiftctrlnas-nas-peel-reveal'),
            'options' => [
                'full'   => __('Full width', 'shiftctrlnas-nas-peel-reveal'),
                '400'    => '400 px',
                '600'    => '600 px',
                '800'    => '800 px',
                '1200'   => '1200 px',
                'custom' => __('Custom', 'shiftctrlnas-nas-peel-reveal'),
            ],
        ]);
        EditorFields::select([
            'id' => 'shiftctrlnas_peel_ratio', 'name' => 'shiftctrlnas_peel_ratio', 'value' => $ratio,
            'label' => __('Shape', 'shiftctrlnas-nas-peel-reveal'),
            'desc'  => __('Not used when a custom height is set.', 'shiftctrlnas-nas-peel-reveal'),
            'options' => [
                '16/9' => __('16:9 wide', 'shiftctrlnas-nas-peel-reveal'),
                '9/16' => __('9:16 tall (story)', 'shiftctrlnas-nas-peel-reveal'),
                '1/1'  => __('1:1 square', 'shiftctrlnas-nas-peel-reveal'),
                '4/3'  => __('4:3 classic', 'shiftctrlnas-nas-peel-reveal'),
                '3/4'  => '3:4',
                '3/2'  => __('3:2 photo', 'shiftctrlnas-nas-peel-reveal'),
                '2/3'  => '2:3',
            ],
        ]);
        EditorFields::input([
            'type' => 'number', 'id' => 'shiftctrlnas_peel_custom_w', 'name' => 'shiftctrlnas_peel_custom_w', 'value' => $custom_w,
            'attrs' => ['min' => 100, 'max' => 3000], 'class' => 'nas-custom-dims', 'hidden' => $width !== 'custom',
            'label' => __('Custom width (px)', 'shiftctrlnas-nas-peel-reveal'),
        ]);
        EditorFields::input([
            'type' => 'number', 'id' => 'shiftctrlnas_peel_custom_h', 'name' => 'shiftctrlnas_peel_custom_h', 'value' => $custom_h,
            'attrs' => ['min' => 50, 'max' => 3000], 'class' => 'nas-custom-dims', 'hidden' => $width !== 'custom',
            'label' => __('Custom height (px, optional)', 'shiftctrlnas-nas-peel-reveal'),
        ]);
        EditorFields::grid_end();
        EditorFields::section_end();

        EditorFields::section_start(__('Peel', 'shiftctrlnas-nas-peel-reveal'), '', '', $is_compare, 'nas-peel-only');
        EditorFields::grid_start();
        EditorFields::select([
            'id' => 'shiftctrlnas_peel_direction', 'name' => 'shiftctrlnas_peel_direction', 'value' => $direction,
            'label' => __('Peels towards', 'shiftctrlnas-nas-peel-reveal'),
            'options' => [
                'left'   => __('Left', 'shiftctrlnas-nas-peel-reveal'),
                'right'  => __('Right', 'shiftctrlnas-nas-peel-reveal'),
                'top'    => __('Top', 'shiftctrlnas-nas-peel-reveal'),
                'bottom' => __('Bottom', 'shiftctrlnas-nas-peel-reveal'),
                'corner' => __('Corner (diagonal)', 'shiftctrlnas-nas-peel-reveal'),
            ],
        ]);
        EditorFields::select([
            'id' => 'shiftctrlnas_peel_trigger', 'name' => 'shiftctrlnas_peel_trigger', 'value' => $trigger,
            'label' => __('Starts on', 'shiftctrlnas-nas-peel-reveal'),
            'options' => $pro ? [
                'hover' => __('Hover', 'shiftctrlnas-nas-peel-reveal'),
                'click' => __('Click (click again to close)', 'shiftctrlnas-nas-peel-reveal'),
            ] : [
                'hover' => __('Hover', 'shiftctrlnas-nas-peel-reveal'),
            ],
            'locked_options' => ['click' => $pro && !Features::allowed('nas-peel-reveal', 'click_trigger')],
        ]);
        EditorFields::select([
            'id' => 'shiftctrlnas_peel_speed', 'name' => 'shiftctrlnas_peel_speed', 'value' => $speed,
            'label' => __('Speed', 'shiftctrlnas-nas-peel-reveal'),
            'options' => [
                'slow'    => __('Slow (1 s)', 'shiftctrlnas-nas-peel-reveal'),
                'normal'  => __('Normal (0.65 s)', 'shiftctrlnas-nas-peel-reveal'),
                'fast'    => __('Fast (0.35 s)', 'shiftctrlnas-nas-peel-reveal'),
                'instant' => __('Instant (0.15 s)', 'shiftctrlnas-nas-peel-reveal'),
            ],
        ]);
        EditorFields::grid_end();
        EditorFields::section_end();

        if (Features::allowed('nas-peel-reveal', 'compare_mode')) {
            // The Pro add-on adds the slider options (divider colour).
            do_action('shiftctrlnas_peel_meta_compare_options', (int) $post->ID, $layout);
        }

        EditorFields::pro_note('nas-peel-reveal', add_query_arg('tab', 'license', admin_url('admin.php?page=' . SHIFTCTRLNAS_NAS_PEEL_REVEAL_SLUG)));

        echo '</div>';
    }

    /* ── Live preview ──────────────────────────────────── */

    public static function render_preview($post): void
    {
        $url = add_query_arg([
            'action'  => 'shiftctrlnas_peel_preview',
            'post_id' => (int) $post->ID,
            'nonce'   => wp_create_nonce('shiftctrlnas_peel_preview_' . $post->ID),
        ], admin_url('admin-ajax.php'));
        EditScreen::preview_frame($url, __('Reveal preview', 'shiftctrlnas-nas-peel-reveal'));
    }

    /**
     * The reveal as visitors will see it: the editor's current (unsaved) values
     * when the editor sends them, the saved ones otherwise. Rendered by the
     * shortcode, which applies the same checks as on a page.
     */
    public static function ajax_preview(): void
    {
        $post_id = absint($_GET['post_id'] ?? 0);
        if (!$post_id || !check_ajax_referer('shiftctrlnas_peel_preview_' . $post_id, 'nonce', false) || !current_user_can('edit_post', $post_id)) {
            wp_die(esc_html__('Preview not available.', 'shiftctrlnas-nas-peel-reveal'), '', ['response' => 403]);
        }

        $in   = wp_unslash($_GET);
        $atts = [];
        foreach (self::PREVIEW_FIELDS as $field => $att) {
            $value = isset($in[$field]) && is_string($in[$field])
                ? $in[$field]
                : (string) get_post_meta($post_id, '_' . $field, true);
            $atts[$att] = $att === 'body' ? wp_kses_post($value) : sanitize_text_field($value);
        }

        EditScreen::prepare_preview();
        // Images are checked against the peel's author, as on a page.
        $writer = (int) (get_post($post_id)->post_author ?? 0);
        EditScreen::send_preview_document(ShortcodeEngine::render($atts, $writer));
    }

    public static function save_peel_meta($post_id): void
    {
        $nonce = isset($_POST['shiftctrlnas_peel_meta_nonce_field']) ? sanitize_text_field(wp_unslash($_POST['shiftctrlnas_peel_meta_nonce_field'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'shiftctrlnas_peel_meta_nonce')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) { return; }
        if (!current_user_can('edit_post', $post_id)) { return; }

        $in  = wp_unslash($_POST);
        $get = static fn(string $key): string => isset($in[$key]) && is_string($in[$key]) ? $in[$key] : '';
        $pick = static fn(string $value, array $allowed, string $default): string => in_array($value, $allowed, true) ? $value : $default;

        // Pro is gated when showing (ShortcodeEngine), never when saving: a locked
        // option is not sent by the form (a disabled option is not submitted), so a
        // stored Pro choice stays as it is and comes back with Pro.
        $stored_layout  = (string) get_post_meta($post_id, '_shiftctrlnas_peel_layout', true);
        $stored_trigger = (string) get_post_meta($post_id, '_shiftctrlnas_peel_trigger', true);

        $layout = $pick($get('shiftctrlnas_peel_layout'), Settings::VALID_LAYOUTS, 'peel');
        if (!Features::allowed('nas-peel-reveal', 'compare_mode')
            && ($layout === 'compare' || ($stored_layout === 'compare' && $get('shiftctrlnas_peel_layout') === ''))) {
            $layout = $stored_layout === 'compare' ? 'compare' : 'peel';
        }
        $trigger = $pick($get('shiftctrlnas_peel_trigger'), Settings::VALID_TRIGGERS, 'hover');
        if (!Features::allowed('nas-peel-reveal', 'click_trigger')
            && ($trigger === 'click' || ($stored_trigger === 'click' && $get('shiftctrlnas_peel_trigger') === ''))) {
            $trigger = $stored_trigger === 'click' ? 'click' : 'hover';
        }
        $width = $get('shiftctrlnas_peel_width');

        $meta = [
            '_shiftctrlnas_peel_image'        => Settings::image_url($get('shiftctrlnas_peel_image'), get_current_user_id()),
            '_shiftctrlnas_peel_layout'       => $layout,
            '_shiftctrlnas_peel_title'        => sanitize_text_field($get('shiftctrlnas_peel_title')),
            '_shiftctrlnas_peel_body'         => wp_kses_post($get('shiftctrlnas_peel_body')),
            '_shiftctrlnas_peel_width'        => Settings::valid_width($width) ? $width : 'full',
            '_shiftctrlnas_peel_custom_w'     => absint($get('shiftctrlnas_peel_custom_w')) ?: '',
            '_shiftctrlnas_peel_custom_h'     => absint($get('shiftctrlnas_peel_custom_h')) ?: '',
            '_shiftctrlnas_peel_ratio'        => $pick($get('shiftctrlnas_peel_ratio'), Settings::VALID_RATIOS, '16/9'),
            '_shiftctrlnas_peel_direction'    => $pick($get('shiftctrlnas_peel_direction'), Settings::VALID_DIRECTIONS, 'left'),
            '_shiftctrlnas_peel_trigger'      => $trigger,
            '_shiftctrlnas_peel_speed'        => $pick($get('shiftctrlnas_peel_speed'), array_keys(Settings::SPEED_PRESETS), 'normal'),
        ];
        // The divider colour is a Pro field: without Pro the stored one is left alone.
        if (Features::allowed('nas-peel-reveal', 'handle_color')) {
            $meta['_shiftctrlnas_peel_handle_color'] = sanitize_hex_color($get('shiftctrlnas_peel_handle_color')) ?: ''; // empty: the settings page's colour
        }
        // The second image is edited by the Pro add-on: keep the saved one when its field is absent.
        if (isset($in['shiftctrlnas_peel_image_after']) && is_string($in['shiftctrlnas_peel_image_after'])) {
            $meta['_shiftctrlnas_peel_image_after'] = Settings::image_url($in['shiftctrlnas_peel_image_after'], get_current_user_id());
        }
        foreach ($meta as $key => $value) {
            update_post_meta($post_id, $key, $value);
        }
    }
}
