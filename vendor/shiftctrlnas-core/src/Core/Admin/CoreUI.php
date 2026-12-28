<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\Engines\Features;

/**
 * CoreUI — Shared admin page rendering engine.
 *
 * Every Nas plugin gets the same settings and license pages by passing a
 * CoreUIConfig DTO to this engine: the Nas UI (WordPress-native admin plus
 * the shiftctrlnas.com brand layer, Light or Dark per user, see AdminTheme).
 * The engine owns layout, markup and structure. The plugin owns its data and
 * field definitions, and writes no admin markup or CSS of its own.
 *
 * Usage:
 *   $config = new CoreUIConfig(
 *       slug:        'my-plugin-license',
 *       name:        'My Plugin',
 *       version:     '1.0.0',
 *       licenseSlug: 'my-plugin',  // manifest key for REST
 *       tabs:        ['settings' => 'Settings', 'license' => 'License'],
 *       sections:    [...],  // SectionConfig[]
 *       license:     new LicenseCardConfig(...),
 *   );
 *   $ui = new CoreUI($config);
 *   $ui->render();
 */
class CoreUI implements SettingsRenderer
{
    private CoreUIConfig $config;
    private string $activeTab;
    private string $pageSlug;

    /** @var array<string, string> tabId => label: the config's tabs, without License when the Pro add-on is absent */
    private array $tabs;

    /**
     * Whether the plugin's Pro add-on is installed. Without it, Pro is not shown:
     * locked fields and options are left out, there is no "Pro" badge and no
     * License tab, and the settings end with one ProPanel instead.
     */
    private bool $addon;

    private const FIELD_TYPES = ['text', 'url', 'email', 'number', 'password',
        'select', 'choices', 'checkbox', 'toggle', 'color', 'textarea', 'code', 'custom'];

    public function __construct(CoreUIConfig $config)
    {
        $this->config   = $config;
        $this->pageSlug = $config->slug;
        $this->addon    = Features::provided($config->licenseIdentifier());
        $this->tabs     = $config->tabs;
        if (!$this->addon) {
            unset($this->tabs['license']);
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which tab to show; nothing is changed
        $requestedTab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
        $tabKeys       = array_keys($this->tabs);
        $this->activeTab = ($requestedTab && isset($this->tabs[$requestedTab]))
            ? $requestedTab
            : ($tabKeys[0] ?? 'settings');
    }

    /* ─── Main Render ──────────────────────────────────── */

    public function render(): void
    {
        ?>
        <div class="wrap nas-page">
            <?php $this->renderHeader(); ?>
            <?php $this->renderTabBar(); ?>
            <hr class="wp-header-end">
            <?php $this->renderSettingsErrors(); ?>
            <?php $this->renderContent(); ?>
            <?php $this->renderFooter(); ?>
        </div>
        <?php
    }

    /* ─── Header ────────────────────────────────────────── */

    private function renderHeader(): void
    {
        AdminTheme::page_header([
            'icon'        => $this->config->iconSvg,
            'name'        => $this->config->name,
            'version'     => $this->config->version,
            'description' => $this->config->description,
            'links'       => $this->config->links,
            'docs_url'    => $this->config->docsUrl ?: AdminTheme::product_page_url($this->config->licenseIdentifier()),
            'support_url' => $this->config->supportUrl ?: AdminTheme::support_url(),
        ]);
    }

    /**
     * WordPress settings messages (validation errors, warnings), except its
     * "Settings saved." notice: the save bar says "Saved" instead.
     */
    private function renderSettingsErrors(): void
    {
        foreach (get_settings_errors() as $error) {
            if ($error['code'] === 'settings_updated') {
                continue;
            }
            $type = $error['type'] === 'updated' ? 'success' : $error['type'];
            printf(
                '<div id="setting-error-%s" class="notice notice-%s settings-error is-dismissible"><p><strong>%s</strong></p></div>',
                esc_attr($error['code']),
                esc_attr($type),
                wp_kses_post($error['message'])
            );
        }
    }

    /* ─── Tab Bar ───────────────────────────────────────── */

    private function renderTabBar(): void
    {
        $tabs = $this->tabs;
        if (count($tabs) < 2) {
            return;
        }

        $baseUrl = admin_url('admin.php?page=' . $this->pageSlug);

        echo '<nav class="nav-tab-wrapper nas-tabs">';
        foreach ($tabs as $tabId => $label) {
            $active = ($tabId === $this->activeTab);
            $url    = ($tabId === array_key_first($tabs))
                ? $baseUrl
                : add_query_arg('tab', $tabId, $baseUrl);
            printf(
                '<a href="%s" class="nav-tab%s"%s>%s</a>',
                esc_url($url),
                $active ? ' nav-tab-active' : '',
                $active ? ' aria-current="page"' : '',
                esc_html($label)
            );
        }
        echo '</nav>';
    }

    /* ─── Content Router ───────────────────────────────── */

    private function renderContent(): void
    {
        if ($this->activeTab === 'license') {
            $this->renderLicenseTab();
            return;
        }

        if ($this->activeTab === 'settings' || empty($this->config->sections)) {
            $this->renderSettings();
            return;
        }

        $customMethod = 'renderTab' . ucfirst($this->activeTab);
        if (method_exists($this, $customMethod)) {
            $this->{$customMethod}();
            return;
        }

        do_action("shiftctrlnas_coreui_tab_{$this->activeTab}", $this);
    }

    /* ─── Settings Tab ─────────────────────────────────── */

    private function renderSettings(): void
    {
        $sections   = $this->config->sections;
        $hasSidebar = !empty($this->config->sidebarContent);
        $mode       = $this->config->saveMode;

        if (!empty($this->config->beforeSettings)) {
            echo $this->config->beforeSettings; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped by the plugin's own screen code
        }

        echo '<div class="nas-settings' . ($hasSidebar ? ' nas-settings--aside' : '') . '">';
        echo '<div class="nas-settings__main">';

        if ($mode === 'native') {
            echo '<form method="post" action="options.php" class="nas-settings__form">';
            settings_fields($this->config->optionGroup);
        } elseif ($mode === 'rest') {
            echo '<form method="post" action="' . esc_url($this->config->saveAction) . '" class="nas-settings__form">';
            wp_nonce_field($this->config->nonceName, '_shiftctrlnas_nonce');
        }

        foreach ($sections as $section) {
            $this->renderSection($section);
        }
        $this->renderProNote();

        if ($mode === 'native' || $mode === 'rest') {
            $this->renderSaveBar();
            echo '</form>';
        }

        if (!$this->addon) {
            ProPanel::render($this->config->licenseIdentifier());
        }

        echo '</div>';

        if ($hasSidebar) {
            echo '<aside class="nas-settings__aside">';
            echo $this->config->sidebarContent; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped by the plugin's own screen code
            echo '</aside>';
        }

        echo '</div>';
    }

    /* ─── Single Section Card ──────────────────────────── */

    public function renderSection(SectionConfig $section): void
    {
        $fields = array_filter($section->fields, fn(FieldConfig $field): bool => $this->shows($field));
        if (empty($fields) && empty($section->html)) {
            return;
        }

        $class = trim('nas-card ' . $section->class);
        $tag   = $section->collapsible ? 'details' : 'section';
        $open  = $section->collapsible && !$section->collapsed ? ' open' : '';

        printf('<%s class="%s"%s>', tag_escape($tag), esc_attr($class), $open ? ' open' : '');

        if ($section->title) {
            echo $section->collapsible ? '<summary class="nas-card__header">' : '<header class="nas-card__header">';
            printf('<h2>%s</h2>', esc_html($section->title));
            if ($section->desc) {
                printf('<p>%s</p>', esc_html($section->desc));
            }
            echo $section->collapsible ? '</summary>' : '</header>';
        }

        echo '<div class="nas-card__body">';
        if (!empty($section->html)) {
            echo $section->html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped by the plugin's own screen code
        }
        foreach ($fields as $field) {
            $this->renderField($field);
        }
        echo '</div>';

        printf('</%s>', tag_escape($tag));
    }

    /** A locked (Pro) field is shown only when the Pro add-on is installed. */
    private function shows(FieldConfig $field): bool
    {
        return !$field->locked || $this->addon;
    }

    /**
     * The field's options, without the locked (Pro) ones when the Pro add-on is
     * absent, and the locked ones that remain.
     *
     * @return array{0: array<string|int, mixed>, 1: array<string|int, mixed>}
     */
    private function options(FieldConfig $field): array
    {
        $options = (array) ($field->extra['options'] ?? []);
        $locked  = array_filter((array) ($field->extra['locked_options'] ?? []));
        if (!$this->addon) {
            return [array_diff_key($options, $locked), []];
        }
        return [$options, $locked];
    }

    /* ─── Single Field Row ─────────────────────────────── */

    public function renderField(FieldConfig $field): void
    {
        if (!$this->shows($field)) {
            return;
        }
        $type = in_array($field->type, self::FIELD_TYPES, true) ? $field->type : 'text';
        $id   = $this->fieldId($field);
        $desc = $field->desc !== '' ? $id . '-desc' : '';

        printf('<div class="nas-field-row%s">', $field->locked ? ' is-locked' : '');

        echo '<div class="nas-field-row__label">';
        if ($field->label !== '') {
            printf(
                $type === 'choices' ? '<span class="nas-field-row__legend" id="%s-label">%s%s</span>' : '<label for="%s">%s%s</label>',
                esc_attr($id),
                esc_html($field->label),
                $field->locked ? ' ' . self::proBadge() : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- proBadge() is fixed, escaped markup
            );
        }
        echo '</div>';

        echo '<div class="nas-field-row__control">';

        $attrs = $this->buildFieldAttrs($field, $desc);
        $name  = $this->fieldName($field);
        $value = $field->value;

        switch ($type) {
            case 'select':
                $this->renderSelect($id, $name, $field, (string) $value, $attrs);
                break;
            case 'choices':
                $this->renderChoices($id, $name, $field, (string) $value);
                break;
            case 'toggle':
            case 'checkbox':
                $this->renderToggle($id, $name, (string) $value, $attrs);
                break;
            case 'color':
                $this->renderColor($id, $name, (string) $value, $attrs);
                break;
            case 'textarea':
                $this->renderTextarea($id, $name, (string) $value, $attrs);
                break;
            case 'code':
                $this->renderCode($id, $name, (string) $value, $attrs);
                break;
            case 'custom':
                echo $field->extra['html'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped by the plugin's own screen code
                break;
            default:
                $this->renderInput($id, $type, $name, (string) $value, $attrs);
                break;
        }

        if ($desc) {
            printf('<p class="description" id="%s">%s</p>', esc_attr($desc), esc_html($field->desc));
        }

        echo '</div>';
        echo '</div>';
    }

    /** The small "Pro" label used on every locked control. */
    public static function proBadge(): string
    {
        return '<span class="nas-pro">' . esc_html__('Pro', 'shiftctrlnas-nas-peel-reveal') . '</span>';
    }

    /* ─── Input Helpers ─────────────────────────────────── */

    private function renderInput(string $id, string $type, string $name, string $value, string $attrs): void
    {
        $size = $type === 'number' ? 'small-text' : 'regular-text';
        // A link may be relative ("/work") or an anchor ("#"); the browser's url
        // type would refuse those and silently block the whole form from saving.
        if ($type === 'url') {
            $type   = 'text';
            $attrs .= ' inputmode="url" autocomplete="url" spellcheck="false"';
        }
        printf(
            '<input type="%s" id="%s" name="%s" value="%s" class="%s"%s>',
            esc_attr($type),
            esc_attr($id),
            esc_attr($name),
            esc_attr($value),
            esc_attr($size),
            $attrs // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attribute string built from escaped parts (fieldAttrs)
        );
    }

    private function renderSelect(string $id, string $name, FieldConfig $field, string $value, string $attrs): void
    {
        [$options, $locked] = $this->options($field);
        printf('<select id="%s" name="%s"%s>', esc_attr($id), esc_attr($name), $attrs); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attribute string built from escaped parts (fieldAttrs)
        foreach ($options as $optValue => $optLabel) {
            $isLocked = !empty($locked[$optValue]);
            printf(
                '<option value="%s"%s%s>%s</option>',
                esc_attr((string) $optValue),
                selected($value, (string) $optValue, false),
                disabled($isLocked, true, false),
                /* translators: %s: name of an option that needs Pro */
                esc_html($isLocked ? sprintf(__('%s (Pro)', 'shiftctrlnas-nas-peel-reveal'), $optLabel) : $optLabel)
            );
        }
        echo '</select>';
    }

    /** Radio tiles (e.g. a style preset); Pro options locked like select options. */
    private function renderChoices(string $id, string $name, FieldConfig $field, string $value): void
    {
        [$options, $locked] = $this->options($field);
        printf('<div class="nas-choices" role="radiogroup" aria-labelledby="%s-label">', esc_attr($id));
        foreach ($options as $optValue => $optLabel) {
            $optValue = (string) $optValue;
            $optId    = $id . '-' . sanitize_html_class($optValue);
            $isLocked = $field->locked || !empty($locked[$optValue]);
            $hint     = (string) ($field->extra['hints'][$optValue] ?? '');
            printf(
                '<input type="radio" class="nas-choices__input" id="%s" name="%s" value="%s"%s%s>'
                . '<label class="nas-choices__tile%s" for="%s"><span class="nas-choices__icon" aria-hidden="true">%s</span><span>%s</span>%s%s</label>',
                esc_attr($optId),
                esc_attr($name),
                esc_attr($optValue),
                checked($value, $optValue, false),
                disabled($isLocked, true, false),
                $isLocked ? ' is-locked' : '',
                esc_attr($optId),
                $field->extra['icons'][$optValue] ?? '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static icon markup from the plugin's own code
                esc_html($optLabel),
                $hint !== '' ? '<small class="nas-choices__hint">' . esc_html($hint) . '</small>' : '',
                $isLocked ? self::proBadge() : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- proBadge() is fixed, escaped markup
            );
        }
        echo '</div>';
    }

    private function renderToggle(string $id, string $name, string $value, string $attrs): void
    {
        // An unticked box posts nothing, so its default would come back. A locked toggle
        // posts nothing on purpose: its saved value is kept.
        if (!str_contains($attrs, ' disabled')) {
            printf('<input type="hidden" name="%s" value="0">', esc_attr($name));
        }
        printf(
            '<span class="nas-toggle"><input type="checkbox" role="switch" id="%s" name="%s" value="1"%s%s><span class="nas-toggle__track" aria-hidden="true"></span></span>',
            esc_attr($id),
            esc_attr($name),
            checked($value, '1', false),
            $attrs // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attribute string built from escaped parts (fieldAttrs)
        );
    }

    private function renderColor(string $id, string $name, string $value, string $attrs): void
    {
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');
        printf(
            '<input type="text" id="%s" name="%s" value="%s" class="nas-color" data-nas-color%s>',
            esc_attr($id),
            esc_attr($name),
            esc_attr($value),
            $attrs // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attribute string built from escaped parts (fieldAttrs)
        );
    }

    private function renderTextarea(string $id, string $name, string $value, string $attrs): void
    {
        printf(
            '<textarea id="%s" name="%s" rows="4" class="large-text"%s>%s</textarea>',
            esc_attr($id),
            esc_attr($name),
            $attrs, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attribute string built from escaped parts (fieldAttrs)
            esc_textarea($value)
        );
    }

    private function renderCode(string $id, string $name, string $value, string $attrs): void
    {
        printf(
            '<input type="text" id="%s" name="%s" value="%s" class="regular-text code" readonly%s>',
            esc_attr($id),
            esc_attr($name),
            esc_attr($value),
            $attrs // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attribute string built from escaped parts (fieldAttrs)
        );
    }

    private function fieldName(FieldConfig $field): string
    {
        if ($this->config->saveMode === 'native') {
            return $this->config->optionName . '[' . $field->id . ']';
        }
        return $field->id;
    }

    /** Unique on the page: field ids repeat across plugins (e.g. "accent"). */
    private function fieldId(FieldConfig $field): string
    {
        return sanitize_html_class($this->pageSlug . '-' . $field->id);
    }

    private function buildFieldAttrs(FieldConfig $field, string $describedBy): string
    {
        $attrs = '';
        $map = [
            'placeholder', 'min', 'max', 'step',
            'required', 'readonly', 'disabled', 'pattern', 'autocomplete',
        ];

        foreach ($map as $key) {
            if (!isset($field->extra[$key])) {
                continue;
            }
            if (in_array($key, ['required', 'readonly', 'disabled'], true)) {
                if ($field->extra[$key] && !($key === 'disabled' && $field->locked)) {
                    $attrs .= " $key";
                }
            } else {
                $attrs .= sprintf(' %s="%s"', $key, esc_attr((string) $field->extra[$key]));
            }
        }

        if ($field->locked) {
            $attrs .= ' disabled';
        }
        if ($describedBy) {
            $attrs .= sprintf(' aria-describedby="%s"', esc_attr($describedBy));
        }

        return $attrs;
    }

    /* ─── Pro Note (one per page) ──────────────────────── */

    private function hasLockedFields(): bool
    {
        if (!$this->addon) {
            return false; // nothing locked is shown: the ProPanel speaks for Pro
        }
        foreach ($this->config->sections as $section) {
            foreach ($section->fields as $field) {
                if ($field->locked || array_filter((array) ($field->extra['locked_options'] ?? []))) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Printed once, under the settings, when at least one field is locked. */
    private function renderProNote(): void
    {
        if (!$this->hasLockedFields()) {
            return;
        }
        $licenseUrl = isset($this->tabs['license'])
            ? add_query_arg('tab', 'license', admin_url('admin.php?page=' . $this->pageSlug))
            : '';
        echo self::proNote($this->config->licenseIdentifier(), $licenseUrl); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- proNote() escapes every part it builds
    }

    /**
     * With the Pro add-on installed but no active license: the page's one line
     * under the locked options, pointing to the License tab ($licenseUrl).
     * Without the add-on: '' (the screen's ProPanel is the only mention of Pro).
     * Safe to echo.
     */
    public static function proNote(string $licenseSlug, string $licenseUrl): string
    {
        if (!Features::provided($licenseSlug)) {
            return '';
        }
        return sprintf(
            '<p class="nas-pro-note">%s %s%s</p>',
            self::proBadge(),
            esc_html__('The options marked Pro need an active license.', 'shiftctrlnas-nas-peel-reveal'),
            $licenseUrl ? sprintf(' <a href="%s">%s</a>', esc_url($licenseUrl), esc_html__('Activate your license', 'shiftctrlnas-nas-peel-reveal')) : ''
        );
    }

    /* ─── Save Bar ──────────────────────────────────────── */

    private function renderSaveBar(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress's own "saved" flag; nothing is changed
        $saved = isset($_GET['settings-updated']) && sanitize_key(wp_unslash($_GET['settings-updated'])) === 'true'
            && !in_array('error', array_column(get_settings_errors(), 'type'), true);
        ?>
        <div class="nas-savebar">
            <button type="submit" class="button button-primary"><?php esc_html_e('Save changes', 'shiftctrlnas-nas-peel-reveal'); ?></button>
            <span class="nas-savebar__msg" role="status" aria-live="polite" data-nas-save-msg><?php
                if ($saved) {
                    echo '<span class="dashicons dashicons-yes" aria-hidden="true"></span>' . esc_html__('Saved', 'shiftctrlnas-nas-peel-reveal');
                }
            ?></span>
        </div>
        <?php
    }

    /* ─── License Tab ───────────────────────────────────── */

    /**
     * The License tab, shown only when the plugin's Pro add-on is installed.
     * The free kernel has no licence code: the tab is shiftctrlnas-pro-core's
     * licence panel (action shiftctrlnas_license_tab). An add-on running without
     * it is older than the plugin and paused: the tab says so.
     */
    private function renderLicenseTab(): void
    {
        $slug = $this->config->licenseIdentifier();
        if (has_action('shiftctrlnas_license_tab')) {
            do_action('shiftctrlnas_license_tab', $slug, $this->pageSlug);
            return;
        }
        ?>
        <section class="nas-card nas-license nas-license--free">
            <header class="nas-card__header">
                <h2><?php esc_html_e('Pro add-on', 'shiftctrlnas-nas-peel-reveal'); ?></h2>
            </header>
            <div class="nas-card__body">
                <p class="nas-license__addon"><?php esc_html_e('Your Pro add-on is older than this plugin and is paused. Download its latest version from your Gumroad library and install it over the old one: your license key is kept.', 'shiftctrlnas-nas-peel-reveal'); ?></p>
            </div>
        </section>
        <?php
    }

    /* ─── Footer ────────────────────────────────────────── */

    private function renderFooter(): void
    {
        if ($this->config->footerText === '') {
            return;
        }
        printf('<p class="nas-page-footer">%s</p>', wp_kses_post($this->config->footerText));
    }

}
