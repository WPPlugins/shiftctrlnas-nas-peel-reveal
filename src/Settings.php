<?php

namespace ShiftCtrlNas\NasPeelReveal;

defined('ABSPATH') || exit;

class Settings
{
    public const DEFAULTS = [
        'layout'       => 'peel',
        'width'        => 'full',
        'ratio'        => '16/9',
        'direction'    => 'left',
        'trigger'      => 'hover',
        'speed'        => 'normal',
        'handle_color' => '#ffffff',
    ];

    public const SPEED_PRESETS = [
        'slow'    => '1s',
        'normal'  => '0.65s',
        'fast'    => '0.35s',
        'instant' => '0.15s',
    ];

    public const VALID_RATIOS = ['16/9', '9/16', '1/1', '2/3', '3/2', '4/3', '3/4'];

    public const VALID_DIRECTIONS = ['left', 'right', 'top', 'bottom', 'corner'];

    public const VALID_LAYOUTS = ['peel', 'compare'];

    public const VALID_TRIGGERS = ['hover', 'click'];

    /** 'full', 'custom' or a pixel width; anything else (e.g. '50%') is not a width. */
    public static function valid_width(string $width): bool
    {
        return in_array($width, ['full', 'custom'], true) || ctype_digit($width);
    }

    /**
     * An image address a reveal may show, or ''. A Media Library image (this
     * site's uploads, or an address WordPress knows as an attachment) always;
     * an image on another website only when the person who placed it may post
     * raw HTML (unfiltered_html: administrators and editors). An author or
     * contributor could otherwise place a tracking image that reports every
     * visitor of the page to their own server.
     */
    public static function image_url(string $url, int $user_id): string
    {
        $url = esc_url_raw(trim($url), ['http', 'https']);
        if ($url === '') {
            return '';
        }
        return self::is_library_url($url) || ($user_id > 0 && user_can($user_id, 'unfiltered_html')) ? $url : '';
    }

    /**
     * The picture of a Media Library image as an <img> with the sizes WordPress
     * made for it (srcset), its width and height, and lazy loading; '' for any
     * other address (the caller then uses the address as it is).
     *
     * @param string $sizes The sizes attribute: how wide the picture is shown.
     * @param string $class Class of the <img>.
     */
    public static function library_image(string $url, string $sizes, string $class): string
    {
        $id = $url === '' ? 0 : attachment_url_to_postid($url);
        if ($id <= 0) {
            return '';
        }
        return wp_get_attachment_image($id, 'full', false, [
            'class'   => $class,
            'alt'     => '',
            'loading' => 'lazy',
            'sizes'   => $sizes,
        ]);
    }

    private static function is_library_url(string $url): bool
    {
        $base = trailingslashit((string) (wp_get_upload_dir()['baseurl'] ?? ''));
        if ($base !== '/' && !str_contains($url, '..')
            && str_starts_with(set_url_scheme($url, 'https'), set_url_scheme($base, 'https'))) {
            return true;
        }
        return attachment_url_to_postid($url) > 0; // media served from elsewhere (CDN / offload plugins)
    }

    public static function get_config(): array
    {
        return wp_parse_args(
            get_option('shiftctrlnas_' . SHIFTCTRLNAS_NAS_PEEL_REVEAL_SLUG, []),
            self::DEFAULTS
        );
    }

    /**
     * What a reveal uses where neither the shortcode / block nor the saved
     * reveal sets a value: DEFAULTS, with the speed, trigger, direction and
     * handle colour chosen on the settings page.
     */
    public static function site_defaults(): array
    {
        $c = self::get_config();
        $d = self::DEFAULTS;
        if (isset(self::SPEED_PRESETS[$c['speed']])) {
            $d['speed'] = $c['speed'];
        }
        if (in_array($c['trigger'], self::VALID_TRIGGERS, true)) {
            $d['trigger'] = $c['trigger'];
        }
        if (in_array($c['direction'], self::VALID_DIRECTIONS, true)) {
            $d['direction'] = $c['direction'];
        }
        $d['handle_color'] = sanitize_hex_color((string) $c['handle_color']) ?: self::DEFAULTS['handle_color'];
        return $d;
    }
}
