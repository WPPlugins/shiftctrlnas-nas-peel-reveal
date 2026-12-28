<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

/**
 * Typed wrapper around the WordPress Settings API.
 *
 * Takes SettingsRegistryConfig + SettingsRenderer, registers
 * setting/group/section/fields, and delegates ALL markup to
 * the renderer via the SettingsRenderer contract.
 *
 * register_setting() is replayed on every admin_init so that
 * options.php POST requests see the registered option even
 * though the admin page callback doesn't fire on those requests.
 *
 * Does NOT depend on CoreUI — depends only on SettingsRenderer.
 */
class SettingsRegistry
{
    /** @var array<string, SettingsRegistryConfig> */
    private static array $configs = [];

    /** @var array<string, array<string, string>> optionName => [fieldId => type] */
    private static array $fieldTypes = [];

    /** @var array<string, array<string, mixed>> optionName => [fieldId => default] */
    private static array $fieldDefaults = [];

    /** @var array<string, SettingsRenderer> */
    private static array $renderers = [];

    private static bool $adminInitHooked = false;

    /**
     * Register just the setting + sanitization (no renderer).
     * Call this at plugin bootstrap so options.php POST requests see the registered option.
     */
    public static function registerSetting(SettingsRegistryConfig $config): void
    {
        $slug = $config->slug;
        if (isset(self::$configs[$slug])) {
            return;
        }
        self::$configs[$slug] = $config;

        $types    = [];
        $defaults = [];
        foreach ($config->sections as $section) {
            foreach ($section->fields as $field) {
                $types[$field->id]    = $field->type;
                $defaults[$field->id] = $field->default;
            }
        }
        self::$fieldTypes[$config->optionName]    = $types;
        self::$fieldDefaults[$config->optionName] = $defaults;

        if (!self::$adminInitHooked) {
            self::$adminInitHooked = true;
            add_action('admin_init', [self::class, 'registerAllSettings']);
        }
    }

    /**
     * Register setting + sections + fields with renderer.
     * Call this at render time (after registerSetting at bootstrap).
     */
    public static function register(SettingsRegistryConfig $config, SettingsRenderer $renderer): void
    {
        $slug = $config->slug;

        // Ensure setting is stored (may already be registered via registerSetting at bootstrap)
        if (!isset(self::$configs[$slug])) {
            self::registerSetting($config);
        }

        // Update renderer and register sections/fields for the current page
        self::$renderers[$slug] = $renderer;
        self::registerSectionsAndFields($config, $renderer);
    }

    /**
     * Replay register_setting() for every stored config.
     * Hooked to admin_init — fires on every admin request, including options.php POST.
     */
    public static function registerAllSettings(): void
    {
        foreach (self::$configs as $config) {
            $defaults = self::$fieldDefaults[$config->optionName] ?? [];
            $option   = $config->optionName;

            register_setting($config->optionGroup, $option, [
                'type'              => 'array',
                'sanitize_callback' => static fn($input): array => self::sanitize(is_array($input) ? $input : [], $option),
                'default'           => $defaults,
                'show_in_rest'      => false,
            ]);

        }
    }

    /**
     * Register sections + fields for the current page render.
     * Runs immediately so do_settings_sections() picks them up.
     */
    private static function registerSectionsAndFields(SettingsRegistryConfig $config, SettingsRenderer $renderer): void
    {
        foreach ($config->sections as $sectionId => $section) {
            $sid = is_string($sectionId)
                ? $sectionId
                : ($section->title ? sanitize_key($section->title) : 'section_' . $sectionId);

            add_settings_section(
                $sid,
                $section->title,
                fn() => $renderer->renderSection($section),
                $config->slug
            );

            foreach ($section->fields as $field) {
                add_settings_field(
                    $field->id,
                    $field->label,
                    fn() => $renderer->renderField($field),
                    $config->slug,
                    $sid
                );
            }
        }
    }

    /**
     * Sanitize settings array using the FieldConfig types of its own option
     * (two plugins can use the same field id for different types). Only the
     * option's registered fields are kept: an unknown key is dropped, never stored.
     */
    public static function sanitize(array $input, string $option): array
    {
        $types = self::$fieldTypes[$option] ?? [];
        $clean = [];

        foreach ($types as $key => $type) {
            if (array_key_exists($key, $input)) {
                $clean[$key] = self::sanitizeByType($input[$key], $type);
            }
        }

        return $clean;
    }

    private static function sanitizeByType($value, string $type)
    {
        if (is_array($value) || is_object($value)) {
            // Only a plugin's own 'custom' field may hold a list; every leaf is plain text.
            return $type === 'custom' ? map_deep((array) $value, static fn($v) => is_scalar($v) ? sanitize_text_field((string) $v) : '') : '';
        }
        switch ($type) {
            case 'color':
                return self::sanitizeColor($value);
            case 'url':
                return esc_url_raw((string) $value);
            case 'email':
                return sanitize_email((string) $value);
            case 'number':
                return is_numeric($value) ? (float) $value + 0 : 0;
            case 'toggle':
            case 'checkbox':
                return (bool) $value;
            case 'textarea':
            case 'code':
                return sanitize_textarea_field((string) $value);
            default:
                return is_scalar($value) || $value === null ? sanitize_text_field((string) $value) : '';
        }
    }

    private static function sanitizeColor($value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $value = trim($value);
        if (preg_match('/^#[a-fA-F0-9]{3,8}$/', $value)) {
            return $value;
        }
        return '';
    }

    /**
     * Returns all registered configs for introspection.
     * @return array<string, SettingsRegistryConfig>
     */
    public static function getRegistered(): array
    {
        return self::$configs;
    }
}
