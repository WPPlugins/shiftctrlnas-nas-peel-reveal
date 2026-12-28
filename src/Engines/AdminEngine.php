<?php

namespace ShiftCtrlNas\NasPeelReveal\Engines;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\Admin\AdminTheme;
use ShiftCtrlNas\Core\Admin\CoreUI;
use ShiftCtrlNas\Core\Admin\CoreUIConfig;
use ShiftCtrlNas\Core\Admin\ErrorBoundary;
use ShiftCtrlNas\Core\Admin\FieldConfig;
use ShiftCtrlNas\Core\Admin\OnboardingEngine;
use ShiftCtrlNas\Core\Admin\SectionConfig;
use ShiftCtrlNas\Core\Admin\SettingsRegistry;
use ShiftCtrlNas\Core\Admin\SettingsRegistryConfig;
use ShiftCtrlNas\Core\Engines\Features;
use ShiftCtrlNas\NasPeelReveal\Settings;

class AdminEngine
{
    private const OPTION_GROUP = 'shiftctrlnas_peel_settings';
    private const OPTION_NAME  = 'shiftctrlnas_' . SHIFTCTRLNAS_NAS_PEEL_REVEAL_SLUG;

    public static function boot(): void
    {
        add_action('admin_menu', [self::class, 'add_menu_page']);
        add_filter('pre_update_option_' . self::OPTION_NAME, [self::class, 'keep_locked_settings'], 10, 2);

        SettingsRegistry::registerSetting(new SettingsRegistryConfig(
            slug:        SHIFTCTRLNAS_NAS_PEEL_REVEAL_SLUG,
            optionGroup: self::OPTION_GROUP,
            optionName:  self::OPTION_NAME,
            sections:    self::buildSections(Settings::DEFAULTS, true),
        ));

        OnboardingEngine::register('nas-peel-reveal', [
            [
                'title'       => __('Getting Started', 'shiftctrlnas-nas-peel-reveal'),
                'description' => __('Images that peel away to show text, or before/after comparisons.', 'shiftctrlnas-nas-peel-reveal'),
                'content'     => '<p>' . __('Create a <strong>Peel Reveal</strong>, choose its image and text, then show it with the <strong>Nas Reveal & Compare</strong> block or <code>[shiftctrlnas_peel id="X"]</code>.', 'shiftctrlnas-nas-peel-reveal') . '</p>',
                'icon'        => 'dashicons-format-image',
                'screen'      => 'edit-shiftctrlnas_peel',
                'steps'       => [
                    ['title' => __('Create a Peel', 'shiftctrlnas-nas-peel-reveal'),     'text' => __('Click <strong>Add New</strong> at the top of this list to create your first peel effect. This list is always one click away: the <strong>All reveals</strong> link on the Peel Reveal settings page.', 'shiftctrlnas-nas-peel-reveal')],
                    ['title' => __('Choose the image and text', 'shiftctrlnas-nas-peel-reveal'), 'text' => __('The image peels away on hover to show the title and text under it; the preview shows it live.', 'shiftctrlnas-nas-peel-reveal')],
                    ['title' => __('Show it on a page', 'shiftctrlnas-nas-peel-reveal'),         'text' => __('Use the <strong>Nas Reveal & Compare</strong> block, or paste <code>[shiftctrlnas_peel id="X"]</code> into any page.', 'shiftctrlnas-nas-peel-reveal')],
                ],
            ],
            [
                'title'   => __('Settings Guide', 'shiftctrlnas-nas-peel-reveal'),
                'content' => '<p>' . __('<strong>Defaults</strong>: the speed, trigger and direction used by new reveals, and by any reveal, shortcode or block that does not set its own.', 'shiftctrlnas-nas-peel-reveal') . '</p>',
                'icon'    => 'dashicons-admin-generic',
                'screen'  => \ShiftCtrlNas\Core\Admin\Dashboard::page_hook(SHIFTCTRLNAS_NAS_PEEL_REVEAL_SLUG),
            ],
        ]);
    }

    /**
     * Pro is gated when showing, never when saving: a Pro setting the form cannot
     * send (a locked control is disabled, so it is not submitted) keeps its stored
     * value and comes back with Pro. Saving the page with Pro off loses nothing.
     *
     * @param mixed $value Sanitized form input.
     * @param mixed $old   The stored settings.
     */
    public static function keep_locked_settings($value, $old)
    {
        if (!is_array($value)) {
            return $value;
        }
        $old = is_array($old) ? $old : [];
        if (!Features::allowed('nas-peel-reveal', 'handle_color') && isset($old['handle_color'])) {
            $value['handle_color'] = $old['handle_color'];
        }
        if (!Features::allowed('nas-peel-reveal', 'click_trigger')
            && ($old['trigger'] ?? '') === 'click'
            && (($value['trigger'] ?? '') === '' || $value['trigger'] === 'click')) {
            $value['trigger'] = 'click';
        }
        return $value;
    }

    public static function add_menu_page(): void
    {
        add_submenu_page(
            \ShiftCtrlNas\Core\Admin\Dashboard::NAS_MENU_SLUG,
            __('Nas Peel Reveal', 'shiftctrlnas-nas-peel-reveal'),
            __('Peel Reveal', 'shiftctrlnas-nas-peel-reveal'),
            'manage_options',
            SHIFTCTRLNAS_NAS_PEEL_REVEAL_SLUG,
            [self::class, 'render_page']
        );
    }

    /**
     * @param bool $all Every field, Pro ones included: what the settings are
     *                  registered with at boot, before the Pro add-on has said it is there.
     */
    private static function buildSections(array $saved, bool $all = false): array
    {
        // Without the Pro add-on its options are not shown at all; with it they
        // show, locked until the licence is active.
        $pro      = $all || Features::provided('nas-peel-reveal');
        $triggers = ['hover' => __('Hover', 'shiftctrlnas-nas-peel-reveal')];
        if ($pro) {
            $triggers['click'] = __('Click', 'shiftctrlnas-nas-peel-reveal');
        }
        $fields = [
            new FieldConfig(
                type:    'select',
                id:      'speed',
                label:   __('Speed', 'shiftctrlnas-nas-peel-reveal'),
                desc:    __('How fast the image peels away.', 'shiftctrlnas-nas-peel-reveal'),
                value:   $saved['speed'],
                default: Settings::DEFAULTS['speed'],
                extra:   ['options' => [
                    'slow'    => __('Slow (1s)', 'shiftctrlnas-nas-peel-reveal'),
                    'normal'  => __('Normal (0.65s)', 'shiftctrlnas-nas-peel-reveal'),
                    'fast'    => __('Fast (0.35s)', 'shiftctrlnas-nas-peel-reveal'),
                    'instant' => __('Instant (0.15s)', 'shiftctrlnas-nas-peel-reveal'),
                ]],
            ),
            new FieldConfig(
                type:    'select',
                id:      'trigger',
                label:   __('Starts on', 'shiftctrlnas-nas-peel-reveal'),
                desc:    __('What makes the image peel away.', 'shiftctrlnas-nas-peel-reveal'),
                value:   $saved['trigger'],
                default: Settings::DEFAULTS['trigger'],
                extra:   ['options' => $triggers, 'locked_options' => ['click' => $pro && !Features::allowed('nas-peel-reveal', 'click_trigger')]],
            ),
            new FieldConfig(
                type:    'select',
                id:      'direction',
                label:   __('Peels towards', 'shiftctrlnas-nas-peel-reveal'),
                value:   $saved['direction'],
                default: Settings::DEFAULTS['direction'],
                extra:   ['options' => [
                    'left'   => __('Left', 'shiftctrlnas-nas-peel-reveal'),
                    'right'  => __('Right', 'shiftctrlnas-nas-peel-reveal'),
                    'top'    => __('Top', 'shiftctrlnas-nas-peel-reveal'),
                    'bottom' => __('Bottom', 'shiftctrlnas-nas-peel-reveal'),
                    'corner' => __('Corner', 'shiftctrlnas-nas-peel-reveal'),
                ]],
            ),
        ];
        if ($pro) {
            $fields[] = new FieldConfig(
                type:    'color',
                id:      'handle_color',
                label:   __('Comparison handle colour', 'shiftctrlnas-nas-peel-reveal'),
                desc:    __('The divider and handle of before/after comparisons.', 'shiftctrlnas-nas-peel-reveal'),
                value:   $saved['handle_color'],
                default: Settings::DEFAULTS['handle_color'],
                locked:  !Features::allowed('nas-peel-reveal', 'handle_color'),
            );
        }

        return [
            new SectionConfig(
                title:  __('Defaults', 'shiftctrlnas-nas-peel-reveal'),
                desc:   __('Used by new reveals, and by any reveal, shortcode or block that does not set its own', 'shiftctrlnas-nas-peel-reveal'),
                fields: $fields,
            ),
        ];
    }

    /** The License tab is there only with the Pro add-on (the free plugin has no licence). */
    private static function tabs(): array
    {
        $tabs = ['settings' => __('Settings', 'shiftctrlnas-nas-peel-reveal')];
        if (Features::provided('nas-peel-reveal')) {
            $tabs['license'] = __('License', 'shiftctrlnas-nas-peel-reveal');
        }
        return $tabs;
    }

    public static function render_page(): void
    {
        $saved    = Settings::get_config();
        $sections = self::buildSections($saved);

        $coreuiConfig = new CoreUIConfig(
            slug:        SHIFTCTRLNAS_NAS_PEEL_REVEAL_SLUG,
            licenseSlug: 'nas-peel-reveal',
            name:        'Nas Peel Reveal',
            version:     SHIFTCTRLNAS_NAS_PEEL_REVEAL_VERSION,
            description: __('Images that peel away to show text, or slide between before and after.', 'shiftctrlnas-nas-peel-reveal'),
            iconSvg:     AdminTheme::plugin_icon('nas-peel-reveal'),
            links:       [__('All reveals', 'shiftctrlnas-nas-peel-reveal') => admin_url('edit.php?post_type=shiftctrlnas_peel')],
            tabs:        self::tabs(),
            saveMode:    'native',
            optionGroup: self::OPTION_GROUP,
            optionName:  self::OPTION_NAME,
            sections:    $sections,
        );

        $ui = new CoreUI($coreuiConfig);

        $settingsConfig = new SettingsRegistryConfig(
            slug:        SHIFTCTRLNAS_NAS_PEEL_REVEAL_SLUG,
            optionGroup: self::OPTION_GROUP,
            optionName:  self::OPTION_NAME,
            sections:    $sections,
        );
        SettingsRegistry::register($settingsConfig, $ui);

        ErrorBoundary::capture(fn() => $ui->render());
    }
}
