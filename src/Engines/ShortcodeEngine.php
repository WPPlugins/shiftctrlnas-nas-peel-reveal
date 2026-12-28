<?php

namespace ShiftCtrlNas\NasPeelReveal\Engines;

defined('ABSPATH') || exit;

use ShiftCtrlNas\NasPeelReveal\Settings;

class ShortcodeEngine
{
    public static function boot(): void
    {
        if (!shortcode_exists('shiftctrlnas_peel')) {
            add_shortcode('shiftctrlnas_peel', [self::class, 'render_shortcode']);
        }
    }

    /** The [shiftctrlnas_peel] shortcode (and the block): images are checked against the writer of the post it is in. */
    public static function render_shortcode($atts): string
    {
        // No post (e.g. a widget): Media Library images only.
        return self::render((array) $atts, (int) (get_post()->post_author ?? 0));
    }

    /**
     * A reveal.
     *
     * @param array $atts   Shortcode attributes.
     * @param int   $writer The user who placed the reveal: images given in $atts
     *                      are checked against them (0: Media Library only).
     */
    public static function render(array $atts, int $writer): string
    {
        $atts = shortcode_atts([
            'id'           => 0,
            'layout'       => '', // '': the saved reveal's layout, else the settings page's
            'image'        => '',
            'image_after'  => '',
            'title'        => '',
            'body'         => '',
            'height'       => '',
            'width'        => '',
            'custom_w'     => '',
            'custom_h'     => '',
            'ratio'        => '',
            'direction'    => '',
            'trigger'      => '',
            'speed'        => '',
            'handle_color' => '',
            'label_before' => '',
            'label_after'  => '',
        ], $atts, 'shiftctrlnas_peel');

        // Images given in the shortcode or block are checked against $writer. A
        // saved peel's images were checked when it was saved (MetaEngine).
        foreach (['image', 'image_after'] as $key) {
            if ($atts[$key] !== '') {
                $atts[$key] = Settings::image_url((string) $atts[$key], $writer);
            }
        }

        // A saved peel: only a published one (EmbeddedContent), its meta fills what the attributes leave empty.
        if (!empty($atts['id'])) {
            $id = (int) $atts['id'];
            if (!\ShiftCtrlNas\Core\Engines\EmbeddedContent::renderable($id, 'shiftctrlnas_peel')) {
                return '';
            }
            $pull = [
                'image'        => '_shiftctrlnas_peel_image',
                'image_after'  => '_shiftctrlnas_peel_image_after',
                'title'        => '_shiftctrlnas_peel_title',
                'body'         => '_shiftctrlnas_peel_body',
                'width'        => '_shiftctrlnas_peel_width',
                'custom_w'     => '_shiftctrlnas_peel_custom_w',
                'custom_h'     => '_shiftctrlnas_peel_custom_h',
                'ratio'        => '_shiftctrlnas_peel_ratio',
                'direction'    => '_shiftctrlnas_peel_direction',
                'trigger'      => '_shiftctrlnas_peel_trigger',
                'speed'        => '_shiftctrlnas_peel_speed',
                'handle_color' => '_shiftctrlnas_peel_handle_color',
            ];
            foreach ($pull as $att => $key) {
                if (empty($atts[$att])) {
                    $atts[$att] = get_post_meta($id, $key, true);
                }
            }
            $stored_layout = get_post_meta($id, '_shiftctrlnas_peel_layout', true);
            if (!empty($stored_layout) && $atts['layout'] === '') {
                $atts['layout'] = $stored_layout;
            }
        }

        // What is still unset: the settings page's defaults (speed, trigger,
        // direction, handle colour), then the built-in ones (layout, width, ratio).
        foreach (Settings::site_defaults() as $key => $value) {
            if (array_key_exists($key, $atts) && ($atts[$key] === '' || $atts[$key] === null)) {
                $atts[$key] = $value;
            }
        }

        // Pro features (rendered by the Pro add-on) fall back to the free behaviour.
        if ($atts['layout'] === 'compare' && !\ShiftCtrlNas\Core\Engines\Features::allowed('nas-peel-reveal', 'compare_mode')) {
            $atts['layout'] = 'peel';
        }
        if ($atts['trigger'] === 'click' && !\ShiftCtrlNas\Core\Engines\Features::allowed('nas-peel-reveal', 'click_trigger')) {
            $atts['trigger'] = 'hover';
        }
        if (!\ShiftCtrlNas\Core\Engines\Features::allowed('nas-peel-reveal', 'handle_color')) {
            $atts['handle_color'] = '';
        }

        wp_enqueue_style('shiftctrlnas-peel-style');
        wp_enqueue_script('shiftctrlnas-peel-script');
        if ($atts['layout'] === 'compare' || $atts['trigger'] === 'click') {
            // Only reached with the Pro feature allowed (gated above): the add-on loads its assets.
            do_action('shiftctrlnas_peel_enqueue_assets', $atts['layout'], $atts['trigger']);
        }

        // Build container inline style
        $style       = [];
        $has_fixed_h = false;

        // Width
        if (!empty($atts['width']) && $atts['width'] !== 'full' && Settings::valid_width((string) $atts['width'])) {
            if ($atts['width'] === 'custom') {
                if (!empty($atts['custom_w'])) {
                    $style[] = 'max-width:' . (int) $atts['custom_w'] . 'px';
                }
                if (!empty($atts['custom_h'])) {
                    $style[]     = 'height:' . (int) $atts['custom_h'] . 'px';
                    $style[]     = 'aspect-ratio:unset';
                    $has_fixed_h = true;
                }
            } else {
                $style[] = 'max-width:' . (int) $atts['width'] . 'px';
            }
        }

        // Legacy height
        if (!empty($atts['height']) && !$has_fixed_h) {
            $height = $atts['height'];
            if (preg_match('/^\d+(px|em|rem|vh|vw|%)$/', $height)) {
                $style[]     = 'height:' . $height;
                $style[]     = 'aspect-ratio:unset';
                $has_fixed_h = true;
            }
        }

        // Aspect ratio
        if (!$has_fixed_h && !empty($atts['ratio']) && in_array($atts['ratio'], Settings::VALID_RATIOS, true)) {
            $style[] = 'aspect-ratio:' . $atts['ratio'];
        }

        // Animation speed (CSS variable)
        $speed_val = Settings::SPEED_PRESETS[$atts['speed']] ?? '0.65s';
        if ($speed_val !== '0.65s') {
            $style[] = '--npr-speed:' . $speed_val;
        }

        // Comparison slider: rendered by the Pro add-on (only reached with the feature allowed).
        if ($atts['layout'] === 'compare') {
            $compare = (string) apply_filters('shiftctrlnas_peel_compare_markup', '', $atts, $style);
            if ($compare !== '') {
                // kses keeps CSS custom properties but drops rgb()/hsl() values: the
                // divider colour may be one, so those two functions pass while it runs.
                add_filter('safecss_filter_attr_allow_css', [self::class, 'allow_colour_functions'], 10, 2);
                $compare = wp_kses($compare, self::compare_allowed_html());
                remove_filter('safecss_filter_attr_allow_css', [self::class, 'allow_colour_functions'], 10);
                return $compare;
            }
            // The add-on rendered nothing: show the free peel reveal.
        }

        $container_style = !empty($style) ? ' style="' . esc_attr(implode(';', $style)) . '"' : '';

        // Peel: data attributes
        $direction = in_array($atts['direction'], Settings::VALID_DIRECTIONS, true)
            ? $atts['direction'] : 'left';
        $trigger = in_array($atts['trigger'], Settings::VALID_TRIGGERS, true)
            ? $atts['trigger'] : 'hover';

        // A Media Library image is an <img> with its smaller sizes (srcset); any other address stays a background.
        $top_img  = Settings::library_image((string) $atts['image'], self::sizes_attr($atts), 'nas-peel-img');
        $bg_style = !empty($atts['image']) && $top_img === ''
            ? ' style="' . esc_attr('background-image:' . self::css_url((string) $atts['image'])) . '"'
            : '';

        ob_start();

        ?>
            <div class="nas-peel-container"
                 data-direction="<?php echo esc_attr($direction); ?>"
                 data-trigger="<?php echo esc_attr($trigger); ?>"
                 <?php echo $container_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from esc_attr() ?>>
                <button type="button" class="nas-peel-toggle" aria-expanded="false"
                        aria-label="<?php echo esc_attr($atts['title'] !== '' ? $atts['title'] : __('Reveal content', 'shiftctrlnas-nas-peel-reveal')); ?>"></button>
                <div class="nas-peel-revealed">
                    <?php if ($atts['title']): ?>
                        <h2><?php echo esc_html($atts['title']); ?></h2>
                    <?php endif; ?>
                    <?php if ($atts['body']): ?>
                        <p><?php echo wp_kses_post($atts['body']); ?></p>
                    <?php endif; ?>
                </div>
                <div class="nas-peel-top"<?php echo $bg_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from esc_url() ?>><?php echo $top_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() output ?></div>
            </div>
        <?php
        return ob_get_clean();
    }

    /**
     * The HTML a comparison slider (Pro add-on) may print: two pictures
     * (with srcset), their labels, a range input and the handle's arrow icons.
     */
    private static function compare_allowed_html(): array
    {
        $common = ['class' => true, 'style' => true, 'aria-hidden' => true, 'aria-label' => true];
        return [
            'div'      => $common,
            'span'     => $common,
            'img'      => $common + [
                'src' => true, 'srcset' => true, 'sizes' => true, 'alt' => true,
                'width' => true, 'height' => true, 'loading' => true, 'decoding' => true,
            ],
            'input'    => $common + ['type' => true, 'min' => true, 'max' => true, 'step' => true, 'value' => true],
            'svg'      => $common + [
                'width' => true, 'height' => true, 'viewbox' => true, 'fill' => true, 'stroke' => true,
                'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'focusable' => true,
            ],
            'polyline' => ['points' => true],
        ];
    }

    /**
     * safecss_filter_attr_allow_css: a declaration whose only function is
     * rgb()/rgba()/hsl()/hsla() with plain numbers is safe.
     *
     * @param bool   $allow Whether WordPress found the declaration safe.
     * @param string $css   The declaration, without var()/calc() parts.
     */
    public static function allow_colour_functions($allow, $css): bool
    {
        if ($allow) {
            return true;
        }
        $rest = (string) preg_replace('/\b(?:rgba?|hsla?)\(\s*[\d\s.,%\/deg]+\)/i', '', (string) $css);
        return !preg_match('%[\x5c(&=}]|/\*%', $rest); // the test WordPress makes (safecss_filter_attr); \x5c is a backslash
    }

    /** The sizes attribute for a reveal: its fixed width when it has one, else the page width up to 1280px. */
    private static function sizes_attr(array $atts): string
    {
        $width = $atts['width'] === 'custom' ? (int) $atts['custom_w'] : (ctype_digit((string) $atts['width']) ? (int) $atts['width'] : 0);
        $max   = $width > 0 ? $width : 1280;
        return '(max-width: ' . $max . 'px) 100vw, ' . $max . 'px';
    }

    /**
     * CSS url() for an image URL. Quotes, parentheses and spaces are percent-
     * encoded so a URL can never end the url() early.
     */
    private static function css_url(string $url): string
    {
        $safe = str_replace(['"', "'", '(', ')', ' '], ['%22', '%27', '%28', '%29', '%20'], esc_url_raw($url));
        return 'url("' . $safe . '")';
    }
}
