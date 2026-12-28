<?php

namespace ShiftCtrlNas\Core\Admin\NativeUI;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\Admin\NativeUI;

class BuilderLayout
{
    private array $config;

    public function __construct(array $config = [])
    {
        $this->config = wp_parse_args($config, [
            'title'      => '',
            'back_url'   => '',
            'back_text'  => __('Back', 'shiftctrlnas-nas-peel-reveal'),
            'save_id'    => 'nas-builder-save',
            'save_text'  => __('Save', 'shiftctrlnas-nas-peel-reveal'),
            'preview_id' => 'nas-builder-preview',
            'screen_id'  => '',
        ]);
    }

    public function render(callable $palette_cb, callable $canvas_cb, callable $sidebar_cb): void
    {
        $c = $this->config;

        echo '<div class="wrap nas-native-wrap nas-builder-wrap">';

        echo '<div class="nas-builder-header">';
        if ($c['back_url']) {
            printf(
                '<a href="%s" class="nas-native-back">&larr; %s</a>',
                esc_url($c['back_url']),
                esc_html($c['back_text'])
            );
        }
        if ($c['title']) {
            printf('<h1 class="wp-heading-inline">%s</h1>', esc_html($c['title']));
        }
        echo '<div class="nas-builder-header-actions">';
        printf(
            '<button type="button" id="%s" class="button"><span class="dashicons dashicons-visibility"></span> %s</button>',
            esc_attr($c['preview_id']),
            esc_html__('Preview', 'shiftctrlnas-nas-peel-reveal')
        );
        printf(
            '<button type="button" id="%s" class="button button-primary"><span class="dashicons dashicons-saved"></span> %s</button>',
            esc_attr($c['save_id']),
            esc_html($c['save_text'])
        );
        echo '<span class="nas-builder-status" aria-live="polite"></span>';
        echo \ShiftCtrlNas\Core\Admin\AdminTheme::switch_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- switch_html() escapes every part it builds
        echo '</div>';
        echo '</div>';

        echo '<hr class="wp-header-end">';

        echo '<div class="nas-builder-layout">';

        echo '<aside class="nas-builder-palette" role="complementary">';
        call_user_func($palette_cb);
        echo '</aside>';

        echo '<main class="nas-builder-canvas">';
        echo '<div class="meta-box-sortables">';
        call_user_func($canvas_cb);
        echo '</div>';
        echo '</main>';

        echo '<aside class="nas-builder-sidebar" role="complementary">';
        call_user_func($sidebar_cb);
        echo '</aside>';

        echo '</div>'; // .nas-builder-layout
        echo '</div>'; // .wrap
    }
}
