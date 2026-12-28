<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

/**
 * Contract between SettingsRegistry (plumbing) and any renderer (UI).
 *
 * SettingsRegistry depends ONLY on this interface — never on CoreUI directly.
 * Swap the renderer, improve the registry, neither breaks the other.
 */
interface SettingsRenderer
{
    /** Render a single section card and all its fields. */
    public function renderSection(SectionConfig $section): void;

    /** Render a single field row (label + input). */
    public function renderField(FieldConfig $field): void;
}
