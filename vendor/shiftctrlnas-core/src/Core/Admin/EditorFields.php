<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\Engines\Features;

/**
 * EditorFields — the field markup of Nas edit screens (inside EditScreen's
 * editor box), so plugins write no admin markup or CSS of their own.
 *
 * Every control gets a label tied to it. Plugins keep their own field names and
 * save path; the CSS hooks are the nas-* classes styled by nas-ui.css.
 *
 * Pro: the screen's licence slug comes from EditScreen::register(['license_slug' => …])
 * or product(). Without that plugin's Pro add-on, a locked (Pro) control or
 * option is not printed at all, and pro_note() prints the screen's one ProPanel.
 * With the add-on, a locked control is disabled with the "Pro" label, and
 * pro_note() points to the License tab when anything was locked.
 *
 * Field arguments (all optional except id and name):
 *   id, name, label, value, desc, placeholder, locked (bool), wide (bool, full row),
 *   attrs (array of extra HTML attributes, e.g. ['min' => 0, 'max' => 60]),
 *   class (extra classes on the field, e.g. for a plugin script to show/hide it),
 *   hidden (bool, starts hidden).
 */
final class EditorFields
{
    private static bool $lockedSeen = false;

    /** Licence slug of the plugin whose screen is being printed ('' = not known). */
    private static string $product = '';

    /**
     * Name the plugin whose fields follow (its licence slug, e.g. 'nas-slider').
     * EditScreen sets it for the editor box of a post type registered with
     * 'license_slug'; call it yourself on any other screen built with EditorFields.
     */
    public static function product(string $licenseSlug): void
    {
        self::$product = $licenseSlug;
    }

    /**
     * Whether Pro controls are printed: only with the plugin's Pro add-on. When the
     * screen's plugin is not known, only when no Pro add-on at all is on the site.
     */
    private static function pro_shown(): bool
    {
        return self::$product !== ''
            ? Features::provided(self::$product)
            : Features::providedSlugs() !== [];
    }

    /** A locked control that is not printed (no add-on): it still counts for pro_note(). */
    private static function hidden(array $f): bool
    {
        if (empty($f['locked'])) {
            return false;
        }
        self::$lockedSeen = true;
        return !self::pro_shown();
    }

    /* ─── Structure ──────────────────────────────────── */

    /** A titled part of the editor (Template, Content, Style…). */
    public static function section_start(string $title, string $desc = '', string $id = '', bool $hidden = false, string $class = ''): void
    {
        printf(
            '<div class="%s"%s%s><h3 class="nas-editor-section__title">%s</h3>%s',
            esc_attr(trim('nas-editor-section ' . $class)),
            $id !== '' ? ' id="' . esc_attr($id) . '"' : '',
            $hidden ? ' hidden' : '',
            esc_html($title),
            $desc !== '' ? '<p class="description">' . esc_html($desc) . '</p>' : ''
        );
    }

    public static function section_end(): void
    {
        echo '</div>';
    }

    /** Two-column field grid; fields with 'wide' => true take the full row. */
    public static function grid_start(): void
    {
        echo '<div class="nas-editor-grid">';
    }

    public static function grid_end(): void
    {
        echo '</div>';
    }

    /* ─── Fields ─────────────────────────────────────── */

    /**
     * @param array<string, mixed> $f  plus 'type' => text|url|number|email|link.
     *   'link' is any link a visitor can follow: a full URL, a path (/shop) or
     *   an anchor (#). The browser's url type would refuse the last two and
     *   silently block the whole form from saving.
     */
    public static function input(array $f): void
    {
        if (self::hidden($f)) {
            return;
        }
        $type  = in_array($f['type'] ?? 'text', ['text', 'url', 'number', 'email', 'link'], true) ? ($f['type'] ?? 'text') : 'text';
        $extra = '';
        if ($type === 'link') {
            $type  = 'text';
            $extra = ' inputmode="url" autocomplete="url" spellcheck="false"';
        }
        self::open($f);
        printf(
            '<input type="%s" id="%s" name="%s" value="%s"%s%s>',
            esc_attr($type),
            esc_attr($f['id']),
            esc_attr($f['name']),
            esc_attr((string) ($f['value'] ?? '')),
            $extra, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute string written in this method
            self::attrs($f) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs() escapes every attribute it builds
        );
        self::close($f);
    }

    /** @param array<string, mixed> $f  plus 'rows' => int, 'code' => bool (monospace) */
    public static function textarea(array $f): void
    {
        if (self::hidden($f)) {
            return;
        }
        self::open($f);
        printf(
            '<textarea id="%s" name="%s" rows="%d"%s%s>%s</textarea>',
            esc_attr($f['id']),
            esc_attr($f['name']),
            (int) ($f['rows'] ?? 3),
            !empty($f['code']) ? ' class="code"' : '',
            self::attrs($f), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs() escapes every attribute it builds
            esc_textarea((string) ($f['value'] ?? ''))
        );
        self::close($f);
    }

    /**
     * @param array<string, mixed> $f  plus 'options' => [value => label], or
     *                                 [group label => [value => label]] for option groups,
     *                                 'locked_options' => [value => true] (Pro options)
     */
    public static function select(array $f): void
    {
        if (self::hidden($f)) {
            return;
        }
        $lockedOptions = array_filter((array) ($f['locked_options'] ?? []));
        if ($lockedOptions) {
            self::$lockedSeen = true;
        }
        $showPro = self::pro_shown();
        self::open($f);
        printf('<select id="%s" name="%s"%s>', esc_attr($f['id']), esc_attr($f['name']), self::attrs($f)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs() escapes every attribute it builds
        foreach ((array) ($f['options'] ?? []) as $value => $label) {
            if (is_array($label)) {
                if (!$showPro) {
                    $label = array_diff_key($label, $lockedOptions);
                    if (!$label) {
                        continue;
                    }
                }
                printf('<optgroup label="%s">', esc_attr((string) $value));
                foreach ($label as $groupValue => $groupLabel) {
                    echo self::option((string) $groupValue, (string) $groupLabel, (string) ($f['value'] ?? ''), !empty($lockedOptions[$groupValue])); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- option() escapes every part it builds
                }
                echo '</optgroup>';
                continue;
            }
            if (!$showPro && !empty($lockedOptions[$value])) {
                continue;
            }
            echo self::option((string) $value, (string) $label, (string) ($f['value'] ?? ''), !empty($lockedOptions[$value])); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- option() escapes every part it builds
        }
        echo '</select>';
        self::close($f);
    }

    private static function option(string $value, string $label, string $current, bool $locked): string
    {
        return sprintf(
            '<option value="%s"%s%s>%s</option>',
            esc_attr($value),
            selected($current, $value, false),
            disabled($locked, true, false),
            /* translators: %s: name of an option that needs Pro */
            esc_html($locked ? sprintf(__('%s (Pro)', 'shiftctrlnas-nas-peel-reveal'), $label) : $label)
        );
    }

    /**
     * A slider with its value shown next to it (kept up to date by nas-ui.js).
     *
     * @param array<string, mixed> $f  plus 'unit' => text after the value ('s', 'px', '%', 'x'),
     *                                 'attrs' => ['min' => …, 'max' => …, 'step' => …]
     */
    public static function range(array $f): void
    {
        if (self::hidden($f)) {
            return;
        }
        self::open($f);
        printf(
            '<span class="nas-range"><input type="range" id="%s" name="%s" value="%s" data-nas-range data-unit="%s"%s><output for="%s">%s</output></span>',
            esc_attr($f['id']),
            esc_attr($f['name']),
            esc_attr((string) ($f['value'] ?? '')),
            esc_attr((string) ($f['unit'] ?? '')),
            self::attrs($f), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs() escapes every attribute it builds
            esc_attr($f['id']),
            esc_html((string) ($f['value'] ?? '') . ($f['unit'] ?? ''))
        );
        self::close($f);
    }

    /** A colour field (WordPress colour picker; empty means "use the default"). */
    public static function color(array $f): void
    {
        if (self::hidden($f)) {
            return;
        }
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');
        self::open($f);
        printf(
            '<input type="text" id="%s" name="%s" value="%s" class="nas-color" data-nas-color%s>',
            esc_attr($f['id']),
            esc_attr($f['name']),
            esc_attr((string) ($f['value'] ?? '')),
            self::attrs($f) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs() escapes every attribute it builds
        );
        self::close($f);
    }

    /** A single checkbox with its label to the right. */
    public static function checkbox(array $f): void
    {
        if (self::hidden($f)) {
            return;
        }
        printf('<div class="%s"%s>', esc_attr(self::field_classes($f, 'nas-editor-field nas-editor-field--check')), !empty($f['hidden']) ? ' hidden' : '');
        printf(
            '<input type="checkbox" id="%s" name="%s" value="1"%s%s> <label for="%s">%s%s</label>',
            esc_attr($f['id']),
            esc_attr($f['name']),
            checked(!empty($f['value']), true, false),
            self::attrs($f), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs() escapes every attribute it builds
            esc_attr($f['id']),
            esc_html((string) ($f['label'] ?? '')),
            !empty($f['locked']) ? ' ' . CoreUI::proBadge() : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- proBadge() is fixed, escaped markup
        );
        self::desc($f);
        echo '</div>';
    }

    /**
     * Visual choice between options shown as tiles (e.g. card templates).
     *
     * @param array<string, mixed> $f  id (prefix), name, value, label,
     *   'options' => [value => ['label' => string, 'icon' => static SVG string, 'locked' => bool]]
     */
    public static function choices(array $f): void
    {
        $showPro = self::pro_shown();
        printf('<fieldset class="nas-choices"><legend class="screen-reader-text">%s</legend>', esc_html((string) ($f['label'] ?? '')));
        foreach ((array) $f['options'] as $value => $opt) {
            $locked = !empty($opt['locked']);
            if ($locked) {
                self::$lockedSeen = true;
                if (!$showPro) {
                    continue;
                }
            }
            $id = $f['id'] . '-' . sanitize_html_class((string) $value);
            printf(
                '<input type="radio" class="nas-choices__input" id="%s" name="%s" value="%s"%s%s>'
                . '<label class="nas-choices__tile%s" for="%s"><span class="nas-choices__icon" aria-hidden="true">%s</span><span>%s</span>%s</label>',
                esc_attr($id),
                esc_attr($f['name']),
                esc_attr((string) $value),
                checked((string) ($f['value'] ?? ''), (string) $value, false),
                disabled($locked, true, false),
                $locked ? ' is-locked' : '',
                esc_attr($id),
                $opt['icon'] ?? '', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG from the plugin's own code
                esc_html((string) $opt['label']),
                $locked ? CoreUI::proBadge() : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- proBadge() is fixed, escaped markup
            );
        }
        echo '</fieldset>';
    }

    /**
     * Image picker: hidden attachment id (+ optional URL) inputs, a thumbnail
     * and Choose / Remove buttons. The plugin's script opens the media library
     * on .nas-media__choose and empties the inputs on .nas-media__remove.
     *
     * @param array<string, mixed> $f  id_name, id_value, id (optional, of the attachment input),
     *                                 url_name (optional), url_value, image (thumbnail URL)
     */
    public static function media(array $f): void
    {
        $image = (string) ($f['image'] ?? '');
        echo '<div class="nas-media">';
        printf(
            '<input type="hidden"%s name="%s" value="%s">',
            !empty($f['id']) ? ' id="' . esc_attr($f['id']) . '"' : '',
            esc_attr($f['id_name']),
            esc_attr((string) ($f['id_value'] ?? ''))
        );
        if (!empty($f['url_name'])) {
            printf('<input type="hidden" name="%s" value="%s">', esc_attr($f['url_name']), esc_url((string) ($f['url_value'] ?? '')));
        }
        printf('<img class="nas-media__thumb" src="%s" alt=""%s>', esc_url($image), $image ? '' : ' hidden');
        printf('<button type="button" class="button nas-media__choose">%s</button>', $image ? esc_html__('Change image', 'shiftctrlnas-nas-peel-reveal') : esc_html__('Choose image', 'shiftctrlnas-nas-peel-reveal'));
        printf('<button type="button" class="button-link nas-media__remove"%s>%s</button>', $image ? '' : ' hidden', esc_html__('Remove', 'shiftctrlnas-nas-peel-reveal'));
        echo '</div>';
    }

    /**
     * An image given by its address: a link field plus a button that fills it
     * from the media library (nas-ui.js). For plugins that store image URLs.
     *
     * @param array<string, mixed> $f  plus 'button' => button text
     */
    public static function image_url(array $f): void
    {
        if (self::hidden($f)) {
            return;
        }
        self::open($f);
        printf(
            '<span class="nas-image-url"><input type="text" inputmode="url" autocomplete="url" spellcheck="false" id="%s" name="%s" value="%s"%s>'
            . '<button type="button" class="button" data-nas-media-url="%s">%s</button></span>',
            esc_attr($f['id']),
            esc_attr($f['name']),
            esc_attr((string) ($f['value'] ?? '')),
            self::attrs($f), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attrs() escapes every attribute it builds
            esc_attr($f['id']),
            esc_html((string) ($f['button'] ?? __('Choose image', 'shiftctrlnas-nas-peel-reveal')))
        );
        self::close($f);
    }

    /**
     * A sortable grid of media thumbnails (e.g. slides) with an Add button, a
     * count and a save status. The plugin's script handles adding, removing
     * and saving; its hooks are the nas-thumbs__* classes and data-id.
     *
     * @param array<int, array{id:int, thumb:string, label:string, badge?:string}> $items
     * @param array{add:string, empty:string, count:string, remove:string} $text
     *   'count' is already formatted ("3 slides").
     */
    public static function thumbs(array $items, array $text): void
    {
        echo '<div class="nas-thumbs" data-nas-thumbs>';
        printf(
            '<div class="nas-thumbs__bar"><button type="button" class="button nas-thumbs__add">%s</button><span class="nas-thumbs__count">%s</span><span class="nas-thumbs__status" role="status" aria-live="polite"></span></div>',
            esc_html($text['add']),
            esc_html($text['count'])
        );
        printf('<p class="nas-thumbs__empty"%s>%s</p>', $items ? ' hidden' : '', esc_html($text['empty']));
        echo '<ul class="nas-thumbs__grid">';
        foreach ($items as $item) {
            echo self::thumb_item($item, $text['remove']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- thumb_item() escapes every part it builds
        }
        echo '</ul></div>';
    }

    /** One thumbnail of thumbs(); also the template the plugin's script clones. */
    public static function thumb_item(array $item, string $removeLabel): string
    {
        return sprintf(
            '<li class="nas-thumbs__item" draggable="true" data-id="%d"><span class="nas-thumbs__img">%s%s</span><span class="nas-thumbs__label">%s</span>'
            . '<button type="button" class="nas-thumbs__remove" aria-label="%s"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button></li>',
            (int) $item['id'],
            $item['thumb'] !== '' ? '<img src="' . esc_url($item['thumb']) . '" alt="">' : '',
            !empty($item['badge']) ? '<span class="nas-thumbs__badge">' . esc_html($item['badge']) . '</span>' : '',
            esc_html($item['label']),
            esc_attr(sprintf('%s: %s', $removeLabel, $item['label']))
        );
    }

    /**
     * Count a locked Pro feature that has no field of its own on the screen
     * (e.g. video slides, offered in the media library), so pro_note() shows.
     */
    public static function mark_locked(): void
    {
        self::$lockedSeen = true;
    }

    /**
     * The edit screen's one mention of Pro, at the end of its fields. Without the
     * plugin's Pro add-on: the ProPanel (its Pro features and a "Get Pro" link).
     * With it: a line pointing to the License tab ($licenseUrl), only if a field
     * above was locked.
     */
    public static function pro_note(string $licenseSlug, string $licenseUrl): void
    {
        $locked = self::$lockedSeen;
        self::$lockedSeen = false;
        if (!Features::provided($licenseSlug)) {
            ProPanel::render($licenseSlug);
            return;
        }
        if ($locked) {
            echo CoreUI::proNote($licenseSlug, $licenseUrl); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- proNote() escapes every part it builds
        }
    }

    /* ─── Internals ──────────────────────────────────── */

    private static function open(array $f): void
    {
        $locked = !empty($f['locked']);
        printf(
            '<div class="%s"%s><label for="%s">%s%s</label>',
            esc_attr(self::field_classes($f, 'nas-editor-field')),
            !empty($f['hidden']) ? ' hidden' : '',
            esc_attr($f['id']),
            esc_html((string) ($f['label'] ?? '')),
            $locked ? ' ' . CoreUI::proBadge() : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- proBadge() is fixed, escaped markup
        );
    }

    private static function field_classes(array $f, string $base): string
    {
        return trim(implode(' ', [
            $base,
            !empty($f['wide']) ? 'nas-editor-field--wide' : '',
            !empty($f['locked']) ? 'is-locked' : '',
            (string) ($f['class'] ?? ''),
        ]));
    }

    private static function close(array $f): void
    {
        self::desc($f);
        echo '</div>';
    }

    private static function desc(array $f): void
    {
        if (!empty($f['desc'])) {
            printf('<p class="description" id="%s-desc">%s</p>', esc_attr($f['id']), esc_html($f['desc']));
        }
    }

    private static function attrs(array $f): string
    {
        $out = '';
        foreach ((array) ($f['attrs'] ?? []) as $key => $value) {
            $out .= sprintf(' %s="%s"', esc_attr((string) $key), esc_attr((string) $value));
        }
        if (isset($f['placeholder'])) {
            $out .= sprintf(' placeholder="%s"', esc_attr((string) $f['placeholder']));
        }
        if (!empty($f['desc'])) {
            $out .= sprintf(' aria-describedby="%s-desc"', esc_attr($f['id']));
        }
        if (!empty($f['locked'])) {
            $out .= ' disabled';
        }
        return $out;
    }
}
