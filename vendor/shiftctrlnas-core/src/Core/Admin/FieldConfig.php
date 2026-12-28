<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

final class FieldConfig
{
    public const TYPES = ['text', 'url', 'email', 'number', 'password', 'select', 'choices', 'toggle', 'color', 'textarea', 'code', 'custom'];

    public function __construct(
        public string $type,
        public string $id,
        public string $label = '',
        public string $desc = '',
        public mixed  $value = '',
        public mixed  $default = '',
        /** options (select, choices: value => label), locked_options (select, choices: value => true, Pro options),
         *  hints (choices: value => one short line), icons (choices: value => static SVG/HTML), html (custom),
         *  placeholder, min, max, step, required, readonly, disabled, pattern, autocomplete */
        public array  $extra = [],
        /** A Pro feature not allowed on this site: shown disabled with a "Pro" label. */
        public bool   $locked = false,
    ) {
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException(
                esc_html(sprintf('FieldConfig: unknown type "%s". Valid: %s', $type, implode(', ', self::TYPES)))
            );
        }
        if ('' === $id) {
            throw new \InvalidArgumentException('FieldConfig: id is required.');
        }
    }
}
