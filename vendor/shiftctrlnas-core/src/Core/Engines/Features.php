<?php

namespace ShiftCtrlNas\Core\Engines;

defined('ABSPATH') || exit;

/**
 * Free / Pro feature gating — the single place every plugin asks "may this
 * site use this feature?".
 *
 * Pro code is not in the free plugin: it ships in a separate Pro add-on
 * (`<free-slug>-pro`, sold to buyers only), which declares itself with
 * provide() when it boots (see ProAddon). A Pro feature is allowed only when
 * its add-on is active AND the site has a Pro licence.
 *
 * Each free plugin registers its Pro features once at boot:
 *
 *   Features::register('nas-slider', [
 *       'video_slides' => 'Video slides',
 *       'custom_ratio' => 'Custom aspect ratio',
 *   ], 'shiftctrlnas-nas-slider',                 // admin page that holds the License tab
 *      SHIFTCTRLNAS_PRODUCT_SITE_URL . '/plugins/nas-slider'); // where the add-on is sold
 *
 * then gates on save AND on render, handing the Pro work to the add-on's hooks:
 *
 *   if (Features::allowed('nas-slider', 'video_slides')) { … apply_filters(…) … }
 *
 * and shows the editor a visible notice instead of silently changing a setting:
 *
 *   echo Features::lockedNotice('nas-slider', 'video_slides');
 *
 * Without the Pro add-on on the site, a Pro feature is not shown at all: no
 * locked field, no "(Pro)" label, no notice (visible(), label() and
 * lockedNotice() say so); the plugin screen gets one ProPanel instead. With the
 * add-on, a Pro feature shows locked until the licence is active.
 *
 * A feature is Pro only if registered; anything else is free. Asking about a
 * feature that was never registered is reported (doing_it_wrong → debug.log,
 * so the release gate fails) because a typo would otherwise make a Pro feature
 * free without anyone noticing.
 */
final class Features
{
    /** @var array<string, array<string, string>> licence slug => [feature => label] */
    private static array $pro = [];

    /** @var array<string, string> licence slug => admin page slug of its License tab */
    private static array $licensePages = [];

    /** @var array<string, string> licence slug => product page where the Pro add-on is sold */
    private static array $productUrls = [];

    /** @var array<string, true> licence slugs whose Pro add-on is active on this site */
    private static array $providers = [];

    /**
     * @param array<string, string> $proFeatures feature key => human label
     */
    public static function register(string $slug, array $proFeatures, string $licensePage = '', string $productUrl = ''): void
    {
        self::$pro[$slug] = $proFeatures;
        if ($licensePage !== '') {
            self::$licensePages[$slug] = $licensePage;
        }
        if ($productUrl !== '') {
            self::$productUrls[$slug] = $productUrl;
        }
    }

    /** Called by a Pro add-on when it boots (ProAddon::boot): the Pro code of $slug is on this site. */
    public static function provide(string $slug): void
    {
        self::$providers[$slug] = true;
    }

    /** Whether the Pro add-on of $slug is active on this site. */
    public static function provided(string $slug): bool
    {
        return isset(self::$providers[$slug]);
    }

    /** Product page where the Pro add-on of $slug is sold ('' when not registered). */
    public static function productUrl(string $slug): string
    {
        return self::$productUrls[$slug] ?? '';
    }

    /** @return string[] licence slugs whose Pro add-on is active on this site */
    public static function providedSlugs(): array
    {
        return array_keys(self::$providers);
    }

    /** Admin URL of the License tab of $slug ('' when not registered). */
    public static function licenseUrl(string $slug): string
    {
        return isset(self::$licensePages[$slug])
            ? admin_url('admin.php?page=' . self::$licensePages[$slug] . '&tab=license')
            : '';
    }

    /**
     * Whether the site may use $feature: free features always, Pro ones with
     * the Pro add-on active and a Pro licence.
     *
     * The `shiftctrlnas_feature_allowed` filter can only lock a licensed feature,
     * never unlock one: the licence is the one way in.
     */
    public static function allowed(string $slug, string $feature): bool
    {
        if (!isset(self::$pro[$slug][$feature])) {
            if (!isset(self::$pro[$slug])) {
                _doing_it_wrong(__METHOD__, esc_html("No Pro features registered for {$slug}."), '1.0.3');
            } else {
                _doing_it_wrong(__METHOD__, esc_html("{$feature} is not a registered Pro feature of {$slug}."), '1.0.3');
            }
            return true;
        }
        if (!self::provided($slug)) {
            return false; // the Pro code is not on this site: no licence can turn it on
        }
        $premium = LicenseHub::get($slug)->isPremium();
        return $premium && (bool) apply_filters('shiftctrlnas_feature_allowed', $premium, $slug, $feature);
    }

    /** Whether $feature is a Pro feature (for labelling options in the editor). */
    public static function isPro(string $slug, string $feature): bool
    {
        return isset(self::$pro[$slug][$feature]);
    }

    /** @return array<string, string> feature => label */
    public static function proFeatures(string $slug): array
    {
        return self::$pro[$slug] ?? [];
    }

    /**
     * Whether a control for $feature belongs on screen: always for a free
     * feature, and for a Pro one only when its add-on is installed (then shown
     * locked until the licence is active). Use it to leave Pro options out of
     * lists a plugin builds itself (selects, block editor data).
     */
    public static function visible(string $slug, string $feature): bool
    {
        return !self::isPro($slug, $feature) || self::provided($slug);
    }

    /**
     * Admin notice HTML for a Pro feature that is locked on this site, or ''
     * when the feature is allowed or its add-on is not installed (no upsell
     * then: the screen's ProPanel is the only mention of Pro). Safe to echo.
     * With the add-on but no active licence, it points to the License tab.
     */
    public static function lockedNotice(string $slug, string $feature): string
    {
        if (self::allowed($slug, $feature) || !self::provided($slug)) {
            return '';
        }
        $label = self::$pro[$slug][$feature] ?? $feature;
        /* translators: %s: feature name */
        $text = sprintf(__('%s is a Pro feature. Without an active Pro license the free behaviour is used.', 'shiftctrlnas-nas-peel-reveal'), $label);
        $link = isset(self::$licensePages[$slug])
            ? sprintf(
                ' <a href="%s">%s</a>',
                esc_url(self::licenseUrl($slug)),
                esc_html__('Activate your license', 'shiftctrlnas-nas-peel-reveal')
            )
            : '';
        return sprintf(
            '<div class="notice notice-info inline nas-pro-notice"><p><strong>%s</strong> %s%s</p></div>',
            esc_html__('Pro', 'shiftctrlnas-nas-peel-reveal'),
            esc_html($text),
            $link
        );
    }

    /**
     * Label suffix for editor options, e.g. "Aurora" → "Aurora (Pro)" when locked.
     * Without the add-on the text comes back as it is (the option should not be
     * shown at all then: see visible()).
     */
    public static function label(string $slug, string $feature, string $text): string
    {
        return self::isPro($slug, $feature) && self::provided($slug) && !self::allowed($slug, $feature) ? "{$text} (Pro)" : $text;
    }
}
