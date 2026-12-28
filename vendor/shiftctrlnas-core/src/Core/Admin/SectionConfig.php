<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

final class SectionConfig
{
    /**
     * Settings key of the "delete all data on uninstall" opt-in, stored in each
     * plugin's settings option (shiftctrlnas_<plugin slug>). Read by bootstrap/uninstall.php.
     */
    public const DELETE_DATA_FIELD = 'delete_data_on_uninstall';

    /**
     * The standard Uninstall section appended to every plugin settings page
     * (CoreUIConfig / SettingsRegistryConfig with native saving): settings are
     * always removed on uninstall, content only when the customer opts in.
     */
    public static function uninstall(string $optionName): self
    {
        $saved = get_option($optionName);
        // Plugins build their settings config while booting, before init, when translating would
        // raise a WordPress notice. That early config only registers field types; the screen
        // builds its own copy at render time, so the English text is enough until init has run.
        $ready = did_action('init') > 0 || doing_action('init');
        return new self(
            title:  $ready ? __('Uninstall', 'shiftctrlnas-nas-peel-reveal') : 'Uninstall',
            fields: [new FieldConfig(
                type:    'toggle',
                id:      self::DELETE_DATA_FIELD,
                label:   $ready ? __('Delete all data when uninstalling', 'shiftctrlnas-nas-peel-reveal') : 'Delete all data when uninstalling',
                desc:    $ready ? __('When the plugin is deleted, also delete everything created with it. Settings are always removed; leave this off to keep your content.', 'shiftctrlnas-nas-peel-reveal') : 'When the plugin is deleted, also delete everything created with it. Settings are always removed; leave this off to keep your content.',
                value:   !empty($saved[self::DELETE_DATA_FIELD]) ? '1' : '',
                default: false,
            )],
        );
    }

    public function __construct(
        public string $title = '',
        public string $desc = '',
        public bool   $collapsible = false,
        public bool   $collapsed = false,
        public string $class = '',
        public string $html = '',
        public array  $fields = [],  // FieldConfig[]
    ) {
        foreach ($fields as $i => $field) {
            if (!$field instanceof FieldConfig) {
                throw new \InvalidArgumentException(esc_html(sprintf(
                    'SectionConfig: $fields[%d] must be FieldConfig, got %s.',
                    $i,
                    is_object($field) ? get_class($field) : gettype($field)
                )));
            }
        }
    }
}
