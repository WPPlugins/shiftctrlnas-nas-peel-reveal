<?php

namespace ShiftCtrlNas\NasPeelReveal\Engines;

defined('ABSPATH') || exit;

class BlockEngine
{
    public static function boot(): void
    {
        add_action('init', [self::class, 'register_block']);
    }

    /** The block, with its editor script (block.json "editorScript"), registered on init. */
    public static function register_block(): void
    {
        if (!function_exists('register_block_type')) {
            return;
        }

        wp_register_script(
            'shiftctrlnas-peel-block',
            SHIFTCTRLNAS_NAS_PEEL_REVEAL_URL . 'assets/js/block.js',
            ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-i18n', 'wp-hooks', 'wp-server-side-render'],
            SHIFTCTRLNAS_NAS_PEEL_REVEAL_VERSION,
            true
        );
        // Without the Pro add-on the sidebar ends with one "More with Pro" link.
        wp_localize_script('shiftctrlnas-peel-block', 'shiftctrlnasPeel', [
            'proUrl' => \ShiftCtrlNas\Core\Engines\Features::provided('nas-peel-reveal')
                ? ''
                : \ShiftCtrlNas\Core\Engines\Features::productUrl('nas-peel-reveal'),
        ]);
        wp_set_script_translations('shiftctrlnas-peel-block', 'shiftctrlnas-nas-peel-reveal', SHIFTCTRLNAS_NAS_PEEL_REVEAL_PATH . 'languages');

        register_block_type(SHIFTCTRLNAS_NAS_PEEL_REVEAL_PATH . 'blocks/peel/block.json', [
            'render_callback' => [self::class, 'render_callback'],
        ]);
    }

    public static function render_callback($attributes): string
    {
        $id = !empty($attributes['peelId']) ? (int) $attributes['peelId'] : 0;

        $args = [
            'id'           => $id,
            'layout'       => $attributes['layout']           ?? '',
            'image'        => $attributes['customImage']      ?? '',
            'image_after'  => $attributes['customImageAfter'] ?? '',
            'title'        => $attributes['customTitle']      ?? '',
            'body'         => $attributes['customBody']       ?? '',
            'width'        => $attributes['width']            ?? '',
            'custom_w'     => $attributes['customW']          ?? '',
            'custom_h'     => $attributes['customH']          ?? '',
            'ratio'        => $attributes['ratio']            ?? '',
            'direction'    => $attributes['direction']        ?? '',
            'trigger'      => $attributes['trigger']          ?? '',
            'speed'        => $attributes['speed']            ?? '',
            'handle_color' => $attributes['handleColor']      ?? '',
        ];

        if (empty($args['id']) && empty($args['image'])) {
            // A visitor sees nothing; people who can edit are told what is missing.
            if (!current_user_can('edit_posts')) {
                return '';
            }
            return '<div class="nas-peel-placeholder">'
                 . esc_html__('Select a Peel Reveal or configure custom content in the block sidebar.', 'shiftctrlnas-nas-peel-reveal')
                 . '</div>';
        }

        // The shortcode checks the saved peel and fills what the block leaves empty from it.
        return ShortcodeEngine::render_shortcode($args);
    }
}
