<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\Engines\BrandEngine;
use ShiftCtrlNas\Core\Engines\Features;
use ShiftCtrlNas\Core\Engines\LicenseHub;

/**
 * The "Nas" admin menu and its dashboard: the suite's plugins (open them, their
 * settings), their licences when a Pro add-on is installed, and site facts.
 *
 * Simple plugins register pages under shiftctrlnas-suite but their submenu entries
 * are stripped in admin_head — they're reachable via dashboard card buttons.
 */
class Dashboard
{
    public const NAS_MENU_SLUG  = 'shiftctrlnas-suite';

    /**
     * Top-level menu title. WordPress derives submenu hook names / screen IDs
     * from it (sanitize_title of the title, not the slug), so it is a constant
     * and is never translated. Use page_hook() instead of typing hook names.
     */
    public const NAS_MENU_TITLE = 'Nas';

    /** screen_style() of a Nas screen: the Nas UI (AdminTheme), light by default, Dark per user. */
    public const STYLE_NAS_UI = 'nas-ui';

    /**
     * Hook suffix / screen ID of a page registered under the Nas menu, e.g.
     * page_hook('shiftctrlnas-nas-slider') === 'nas_page_shiftctrlnas-nas-slider'.
     * Same rule as get_plugin_page_hookname(), but usable before admin_menu.
     */
    public static function page_hook(string $page_slug): string
    {
        return sanitize_title(self::NAS_MENU_TITLE) . '_page_' . $page_slug;
    }

    private static bool $menu_created = false;
    private static array $registered_plugins = [];

    /**
     * The suite's content types: post type => catalog slug of the plugin that
     * registers it. Any post type named shiftctrlnas_* counts as a Nas content
     * type too; a plugin can name its list with register_plugin(['post_type' => …]).
     */
    private const POST_TYPES = [
        'shiftctrlnas_card'   => 'nas-card-creator',
        'shiftctrlnas_case'   => 'nas-filter-gallery', // case studies: the Pro add-on registers it
        'shiftctrlnas_slider' => 'nas-slider',
        'shiftctrlnas_anim'   => 'nas-svg-animator',
        'shiftctrlnas_peel'   => 'nas-peel-reveal',
    ];

    /** Prefix of every post type the suite registers. */
    private const POST_TYPE_PREFIX = 'shiftctrlnas_';

    /** Submenu slugs hidden from the Nas sidebar (opened from the dashboard's buttons). */
    private const HIDDEN_SUBMENU_SLUGS = [
        'shiftctrlnas-nas-lightform',
        'edit.php?post_type=shiftctrlnas_card',
        'edit.php?post_type=shiftctrlnas_case',
    ];

    public static function boot(): void
    {
        add_action('admin_menu', [self::class, 'register_menu'], 5);
        add_action('admin_menu', [self::class, 'drop_hub_entry_for_editors'], 998);
        add_action('load-toplevel_page_' . self::NAS_MENU_SLUG, [self::class, 'refuse_hub_to_editors']);
        add_action('admin_menu', [self::class, 'sort_submenu_items'], 999);
        add_action('rest_api_init', [self::class, 'register_routes']);
        add_action('admin_head', [self::class, 'hide_simple_plugin_submenus']);
        // Onboarding cards + meta boxes handled by OnboardingEngine.
        add_filter('parent_file', [self::class, 'fix_parent_menu_highlight']);
        add_filter('submenu_file', [self::class, 'fix_submenu_highlight'], 10, 2);
    }

    /** Catalog slug of the plugin that registers $postType, or ''. */
    public static function plugin_of_post_type(string $postType): string
    {
        foreach (self::$registered_plugins as $slug => $plugin) {
            if (($plugin['post_type'] ?? '') === $postType) {
                return (string) $slug;
            }
        }
        return self::POST_TYPES[$postType] ?? '';
    }

    /* ─── Menu Registration ─────────────────────────── */

    public static function register_menu(): void
    {
        if (self::$menu_created) {
            return;
        }

        // ── Nas top-level (dashboard is the landing page) ──
        // The hub and every settings page are for administrators. Someone who can only
        // write content gets the menu with their content lists and nothing else.
        $content = current_user_can('manage_options') ? [] : self::content_lists();
        add_menu_page(
            __('Nas Suite', 'shiftctrlnas-nas-peel-reveal'),
            self::NAS_MENU_TITLE,
            $content ? 'edit_posts' : 'manage_options',
            self::NAS_MENU_SLUG,
            [self::class, 'render_dashboard'],
            self::menu_icon_svg(),
            30
        );

        if (!$content) {
            add_submenu_page(
                self::NAS_MENU_SLUG,
                __('Nas Dashboard', 'shiftctrlnas-nas-peel-reveal'),
                __('Dashboard', 'shiftctrlnas-nas-peel-reveal'),
                'manage_options',
                self::NAS_MENU_SLUG,
                [self::class, 'render_dashboard']
            );

        }

        foreach ($content as $type) {
            if ($type->show_in_menu === false) { // the others WordPress adds under their show_in_menu parent
                add_submenu_page(self::NAS_MENU_SLUG, $type->labels->name, $type->labels->name, $type->cap->edit_posts, 'edit.php?post_type=' . $type->name);
            }
        }

        self::$menu_created = true;
    }

    /**
     * WordPress adds an entry for the top-level page itself as the first submenu item,
     * and the top-level link follows the first item. For someone without the hub that
     * entry opens a 403 page: remove it, so the menu opens their first content list.
     */
    public static function drop_hub_entry_for_editors(): void
    {
        global $submenu;
        if (current_user_can('manage_options') || !isset($submenu[self::NAS_MENU_SLUG])) {
            return;
        }
        foreach ($submenu[self::NAS_MENU_SLUG] as $i => $item) {
            if ($item[2] === self::NAS_MENU_SLUG) {
                unset($submenu[self::NAS_MENU_SLUG][$i]);
            }
        }
        $submenu[self::NAS_MENU_SLUG] = array_values($submenu[self::NAS_MENU_SLUG]);
    }

    /**
     * The top-level page is open to content editors only so that their menu shows;
     * the hub itself is for administrators (refused before any page output).
     */
    public static function refuse_hub_to_editors(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to open this page.', 'shiftctrlnas-nas-peel-reveal'), '', ['response' => 403]);
        }
    }

    /** @return string[] every content type of the suite registered on this site */
    public static function nas_post_types(): array
    {
        $types = array_keys(self::POST_TYPES);
        foreach (self::$registered_plugins as $plugin) {
            if (!empty($plugin['post_type'])) {
                $types[] = (string) $plugin['post_type'];
            }
        }
        foreach (get_post_types() as $name) {
            if (str_starts_with((string) $name, self::POST_TYPE_PREFIX)) {
                $types[] = (string) $name;
            }
        }
        return array_values(array_unique(array_filter($types, 'post_type_exists')));
    }

    /** Whether $postType is one of the suite's content types. */
    public static function is_nas_post_type(string $postType): bool
    {
        if ($postType === '') {
            return false;
        }
        if (str_starts_with($postType, self::POST_TYPE_PREFIX) || isset(self::POST_TYPES[$postType])) {
            return true;
        }
        $pt = get_post_type_object($postType);
        return $pt && $pt->show_in_menu === self::NAS_MENU_SLUG;
    }

    /** True on the add/edit screen of a category-like list (taxonomy) that belongs to a Nas content type. */
    public static function is_nas_taxonomy_screen(): bool
    {
        $screen   = get_current_screen();
        $taxonomy = $screen && in_array($screen->base, ['term', 'edit-tags'], true) ? get_taxonomy((string) $screen->taxonomy) : false;
        return $taxonomy && array_intersect((array) $taxonomy->object_type, self::nas_post_types()) !== [];
    }

    /** @return \WP_Post_Type[] the suite's content types this user can list */
    private static function content_lists(): array
    {
        $types = [];
        foreach (self::nas_post_types() as $name) {
            $type = get_post_type_object($name);
            if ($type && current_user_can($type->cap->edit_posts)) {
                $types[] = $type;
            }
        }
        return $types;
    }

    /**
     * Menu icon of the Nas top-level menu: the brand's admin-bar logo
     * (brand.json "logo.admin_bar") as an SVG data URI. WordPress recolours an
     * SVG data URI to the admin colour scheme, so the shape is drawn in black.
     * Plugins are submenus of this menu, and a submenu has no icon.
     */
    private static function menu_icon_svg(): string
    {
        $file = SHIFTCTRLNAS_CORE_PATH . ltrim((string) BrandEngine::get('logo.admin_bar', ''), '/\\');
        $svg  = is_file($file) ? file_get_contents($file) : false;
        if (!is_string($svg) || stripos($svg, '<svg') === false) {
            return 'dashicons-admin-generic';
        }
        return 'data:image/svg+xml;base64,' . base64_encode(str_replace('currentColor', 'black', $svg));
    }

    /* ─── Submenu Cleanup ──────────────────────────── */

    /**
     * Strip simple-plugin submenu entries from the Nas sidebar.
     * Pages remain accessible by direct URL — dashboard card buttons link to them.
     */
    public static function hide_simple_plugin_submenus(): void
    {
        global $submenu;
        $slug = self::NAS_MENU_SLUG;
        // Only administrators have the dashboard buttons; the sidebar is an Editor's way in.
        if (!isset($submenu[$slug]) || !current_user_can('manage_options')) {
            return;
        }
        foreach ($submenu[$slug] as $i => $item) {
            if (in_array($item[2], self::HIDDEN_SUBMENU_SLUGS, true)) {
                unset($submenu[$slug][$i]);
            }
        }
        // Re-index after unsetting.
        $submenu[$slug] = array_values($submenu[$slug]);
    }

    /* ─── Submenu Sorting ─────────────────────────────── */

    /**
     * Reorder Nas submenu: Dashboard first, then plugins alphabetically by
     * display name. Runs at priority 999 after all plugins have registered
     * their submenu pages.
     */
    public static function sort_submenu_items(): void
    {
        global $submenu;
        $slug = self::NAS_MENU_SLUG;
        if (!isset($submenu[$slug])) {
            return;
        }

        // Desired slug order: Dashboard, then plugins alpha by name.
        // Name → slug mapping (alpha order):
        //   Article Builder  → shiftctrlnas-article-builder
        //   Card Creator     → shiftctrlnas-card-creator
        //   Filter Gallery   → shiftctrlnas-nas-filter-gallery
        //   Lightform        → shiftctrlnas-nas-lightform-settings (settings page slug)
        //   Menu Sleek       → shiftctrlnas-nas-menu-sleek
        //   Peel Reveal      → shiftctrlnas-nas-peel-reveal
        //   Nas Slider       → shiftctrlnas-nas-slider
        //   SVG Animator     → shiftctrlnas-nas-svg-animator
        $order = [
            self::NAS_MENU_SLUG,
            'shiftctrlnas-article-builder',
            'shiftctrlnas-card-creator',
            'shiftctrlnas-nas-filter-gallery',
            'shiftctrlnas-nas-lightform-settings',
            'shiftctrlnas-nas-menu-sleek',
            'shiftctrlnas-nas-peel-reveal',
            'shiftctrlnas-nas-slider',
            'shiftctrlnas-nas-svg-animator',
        ];

        $indexed = [];
        foreach ($submenu[$slug] as $item) {
            $indexed[$item[2]] = $item;
        }

        $sorted = [];
        foreach ($order as $s) {
            if (isset($indexed[$s])) {
                $sorted[] = $indexed[$s];
                unset($indexed[$s]);
            }
        }
        // Append any remaining items (CPT entries, extras)
        foreach ($indexed as $item) {
            $sorted[] = $item;
        }

        $submenu[$slug] = array_values($sorted);
    }

    /* ─── Plugin icon beside the title ──────────────── */

    /**
     * CSS that draws the plugin's key icon beside the title of a Nas content type
     * screen (list and edit), added to the Nas UI style (AdminTheme::enqueue()).
     * '' when the screen is not one of them.
     */
    public static function plugin_icon_css(): string
    {
        $screen = get_current_screen();
        if (!$screen || !self::is_nas_cpt_screen()) {
            return '';
        }
        $url = AdminTheme::plugin_icon_url(self::plugin_of_post_type((string) $screen->post_type));
        return $url !== '' ? sprintf('body.nas-ui{--nas-plugin-icon:url("%s")}', esc_url($url)) : '';
    }

    /* ─── Plugin Registry ───────────────────────────── */

    public static function register_plugin(array $config): void
    {
        $slug = $config['slug'] ?? '';
        if (empty($slug)) {
            return;
        }

        self::$registered_plugins[$slug] = array_merge([
            'name'          => '',
            'slug'          => $slug,
            'settings_slug' => '',
            'version'       => '0.1.0',
            'entry_file'    => '',
            'description'   => '',
            'icon'          => '',
            'category'      => 'Tools',
            'free'          => true,
            'site_url'      => SHIFTCTRLNAS_PRODUCT_SITE_URL . '/',
            'basename'      => '',
            'post_type'     => '',         // the content type the dashboard's "Open" button lists
            'layout'        => 'standard', // 'fullscreen' removes WP wrapper padding for builder-style pages
        ], $config);
    }

    public static function get_registered_plugins(): array
    {
        return self::$registered_plugins;
    }

    /* ─── Dashboard Render ───────────────────────────── */

    public static function render_dashboard(): void
    {
        $data = self::dashboard_data();
        // Licences exist only with a Pro add-on: without one there is no Licenses tab.
        $withPro = Features::providedSlugs() !== [];
        $tabs = array_filter([
            'plugins'  => __('Plugins', 'shiftctrlnas-nas-peel-reveal'),
            'licenses' => $withPro ? __('Licenses', 'shiftctrlnas-nas-peel-reveal') : '',
            'system'   => __('System', 'shiftctrlnas-nas-peel-reveal'),
        ]);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which tab to show; nothing is changed
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'plugins';
        $tab = isset($tabs[$tab]) ? $tab : 'plugins';
        $base = admin_url('admin.php?page=' . self::NAS_MENU_SLUG);

        echo '<div class="wrap nas-page nas-dashboard">';
        AdminTheme::page_header([
            'icon'        => self::nas_logo_svg(),
            'name'        => __('Nas Suite', 'shiftctrlnas-nas-peel-reveal'),
            'description' => $withPro
                ? __('Your ShiftCtrlNas plugins: open them, change their settings and manage their licenses.', 'shiftctrlnas-nas-peel-reveal')
                : __('Your ShiftCtrlNas plugins: open them and change their settings.', 'shiftctrlnas-nas-peel-reveal'),
            'links'       => [__('shiftctrlnas.com', 'shiftctrlnas-nas-peel-reveal') => SHIFTCTRLNAS_PRODUCT_SITE_URL . '/'],
        ]);

        echo '<nav class="nav-tab-wrapper nas-tabs">';
        foreach ($tabs as $id => $label) {
            printf(
                '<a href="%s" class="nav-tab%s"%s>%s</a>',
                esc_url($id === 'plugins' ? $base : add_query_arg('tab', $id, $base)),
                $id === $tab ? ' nav-tab-active' : '',
                $id === $tab ? ' aria-current="page"' : '',
                esc_html($label)
            );
        }
        echo '</nav><hr class="wp-header-end">';

        if ($tab === 'licenses') {
            self::render_dashboard_licenses($data['plugins']);
        } elseif ($tab === 'system') {
            self::render_dashboard_system($data);
        } else {
            self::render_dashboard_plugins($data['plugins']);
        }
        echo '</div>';
    }

    /** @param array<string, array<string, mixed>> $plugins */
    private static function render_dashboard_plugins(array $plugins): void
    {
        // A plugin that is not installed shows only once it is on wordpress.org
        // (its install link is WordPress's own screen then).
        $plugins = array_filter($plugins, static fn(array $p): bool => $p['installed'] || $p['wporg'] !== '');
        uasort($plugins, static function (array $a, array $b): int {
            $wa = $a['active'] ? 0 : ($a['installed'] ? 1 : 2);
            $wb = $b['active'] ? 0 : ($b['installed'] ? 1 : 2);
            return $wa <=> $wb ?: strcmp($a['name'], $b['name']);
        });

        echo '<div class="nas-plugin-grid">';
        foreach ($plugins as $slug => $p) {
            echo '<section class="nas-card nas-plugin-card' . ($p['installed'] ? '' : ' is-missing') . '">';
            echo '<div class="nas-plugin-card__head"><span class="nas-plugin-card__icon" aria-hidden="true">' . $p['icon_svg'] . '</span><div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static brand SVG from the kernel's own icon files
            printf('<h2>%s</h2><p class="nas-plugin-card__meta">', esc_html($p['name']));
            if ($p['active']) {
                echo '<span class="nas-status nas-status--ok">' . esc_html__('Active', 'shiftctrlnas-nas-peel-reveal') . '</span>';
            } elseif ($p['installed']) {
                echo '<span class="nas-status">' . esc_html__('Not active', 'shiftctrlnas-nas-peel-reveal') . '</span>';
            } else {
                echo '<span class="nas-status">' . esc_html__('Not installed', 'shiftctrlnas-nas-peel-reveal') . '</span>';
            }
            if (($p['license']['status'] ?? '') === 'active') {
                echo ' ' . CoreUI::proBadge(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- proBadge() is fixed, escaped markup
            }
            if ($p['version']) {
                echo ' <span class="nas-version">v' . esc_html($p['version']) . '</span>';
            }
            echo '</p></div></div>';
            printf('<p class="nas-plugin-card__desc">%s</p>', esc_html($p['description']));

            echo '<div class="nas-plugin-card__actions">';
            if ($p['active']) {
                if ($p['open_url'] && $p['open_url'] !== $p['settings_url']) {
                    printf('<a class="button button-primary" href="%s">%s</a>', esc_url(admin_url($p['open_url'])), esc_html__('Open', 'shiftctrlnas-nas-peel-reveal'));
                }
                if ($p['settings_url']) {
                    printf('<a class="button" href="%s">%s</a>', esc_url(admin_url($p['settings_url'])), esc_html__('Settings', 'shiftctrlnas-nas-peel-reveal'));
                }
            } elseif ($p['installed']) {
                printf('<a class="button" href="%s">%s</a>', esc_url(admin_url('plugins.php')), esc_html__('Activate it on the Plugins page', 'shiftctrlnas-nas-peel-reveal'));
            } elseif (current_user_can('install_plugins')) {
                // Listed on wordpress.org: WordPress's own install screen, never an install from elsewhere.
                printf('<a class="button button-primary" href="%s">%s</a>', esc_url(admin_url('plugin-install.php?tab=plugin-information&plugin=' . rawurlencode($p['wporg']))), esc_html__('Get it', 'shiftctrlnas-nas-peel-reveal'));
            }
            printf('<a class="nas-plugin-card__more" href="%s" target="_blank" rel="noopener">%s</a>', esc_url($p['site_url']), esc_html__('Details', 'shiftctrlnas-nas-peel-reveal'));
            echo '</div></section>';
        }
        echo '</div>';
    }

    /**
     * One row per plugin whose Pro add-on is installed; the license itself is managed on the
     * plugin's License tab (the same panel in every plugin).
     *
     * @param array<string, array<string, mixed>> $plugins
     */
    private static function render_dashboard_licenses(array $plugins): void
    {
        // Only plugins whose Pro add-on is installed have a licence (and a License tab).
        $installed = array_filter($plugins, static fn(array $p): bool => $p['installed'] && $p['pro_active']);
        echo '<section class="nas-card nas-license-list"><div class="nas-card__body">';
        if (!$installed) {
            echo '<p>' . esc_html__('No Pro add-on is installed yet.', 'shiftctrlnas-nas-peel-reveal') . '</p></div></section>';
            return;
        }
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Plugin', 'shiftctrlnas-nas-peel-reveal') . '</th><th>'
            . esc_html__('License', 'shiftctrlnas-nas-peel-reveal') . '</th><th><span class="screen-reader-text">' . esc_html__('Manage', 'shiftctrlnas-nas-peel-reveal') . '</span></th></tr></thead><tbody>';
        foreach ($installed as $p) {
            $active = ($p['license']['status'] ?? '') === 'active';
            echo '<tr><td><span class="nas-license-list__icon" aria-hidden="true">' . $p['icon_svg'] . '</span>' . esc_html($p['name']) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static brand SVG from the kernel's own icon files
            echo $active
                ? '<span class="nas-status nas-status--ok">' . esc_html(ucfirst((string) $p['license']['tier'])) . '</span>'
                : '<span class="nas-status">' . esc_html__('Free', 'shiftctrlnas-nas-peel-reveal') . '</span>';
            echo '</td><td class="nas-license-list__action">';
            if ($p['active'] && $p['settings_url']) {
                printf('<a class="button" href="%s">%s</a>', esc_url(add_query_arg('tab', 'license', admin_url($p['settings_url']))), $active ? esc_html__('Manage', 'shiftctrlnas-nas-peel-reveal') : esc_html__('Enter a key', 'shiftctrlnas-nas-peel-reveal'));
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div></section>';
    }

    private static function render_dashboard_system(array $data): void
    {
        $rows = [
            __('Site', 'shiftctrlnas-nas-peel-reveal')              => $data['site_url'],
            __('WordPress', 'shiftctrlnas-nas-peel-reveal')         => $data['wp_ver'],
            __('PHP', 'shiftctrlnas-nas-peel-reveal')               => $data['php_ver'],
            __('Nas Suite engine', 'shiftctrlnas-nas-peel-reveal')  => $data['kernel'],
        ];
        echo '<section class="nas-card nas-license"><div class="nas-card__body"><dl class="nas-license__info">';
        foreach ($rows as $label => $value) {
            printf('<dt>%s</dt><dd><code>%s</code></dd>', esc_html($label), esc_html((string) $value));
        }
        echo '</dl></div></section>';
    }

    /** The Nas mark: a blue rounded square with an N. */
    private static function nas_logo_svg(): string
    {
        return '<svg viewBox="0 0 40 40" width="48" height="48" xmlns="http://www.w3.org/2000/svg"><rect width="40" height="40" rx="9" fill="#2563eb"/>'
            . '<path d="M13 28V12h3.2l7.6 10.6V12H27v16h-3.2L16.2 17.4V28z" fill="#fff"/></svg>';
    }

    /* ─── REST Routes ────────────────────────────────── */

    public static function register_routes(): void
    {
        register_rest_route('shiftctrlnas/v1', '/dashboard', [
            'methods'             => 'GET',
            'callback'            => [self::class, 'get_dashboard'],
            'permission_callback' => function (\WP_REST_Request $request): bool {
                return self::can_manage();
            },
        ]);
    }

    public static function get_dashboard(\WP_REST_Request $request): \WP_REST_Response
    {
        return new \WP_REST_Response(self::dashboard_data(), 200);
    }

    /** Every catalog plugin with its state, URLs and license, plus site facts. */
    private static function dashboard_data(): array
    {
        $catalog = self::plugin_catalog();
        $licenses = self::all_licenses_summary();
        $plugins = [];

        foreach ($catalog as $slug => $info) {
            $installed = self::is_plugin_installed($info['basename']);
            $active    = $installed && (is_plugin_active($info['basename']) || (is_multisite() && is_plugin_active_for_network($info['basename'])));
            $version   = $installed ? self::get_plugin_version($info['basename']) : null;
            $icon_svg  = AdminTheme::plugin_icon($slug);

            $urls = self::plugin_admin_urls($slug);

            $plugins[$slug] = [
                'name'        => $info['name'],
                'description' => $info['description'],
                'icon'        => $info['icon'],
                'icon_svg'    => $icon_svg,
                'category'    => $info['category'],
                'has_free'    => $info['free'],
                'site_url'    => $info['site_url'],
                'wporg'       => (string) ($info['wporg'] ?? ''),
                'pro_active'  => \ShiftCtrlNas\Core\Engines\Features::provided($slug),
                'installed'   => $installed,
                'active'      => $active,
                'version'     => $version,
                'license'     => $licenses[$slug] ?? ['status' => 'none', 'tier' => 'free'],
                'migrations'  => self::migration_summary($slug),
                'settings_url' => $urls['settings'],
                'open_url'     => $urls['open'],
            ];
        }

        return [
            'plugins'  => $plugins,
            'site_url' => home_url(),
            'wp_ver'   => get_bloginfo('version'),
            'php_ver'  => phpversion(),
            'kernel'   => SHIFTCTRLNAS_CORE_VERSION,
        ];
    }

    /* ─── Plugin Catalog ─────────────────────────────── */

    /**
     * The suite's plugins, written here (never fetched): licence slug => name,
     * description, basename, icon, category, store page (site_url) and its
     * wordpress.org slug ('wporg', '' while it is not listed there).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function catalog(): array
    {
        return self::plugin_catalog();
    }

    private static function plugin_catalog(): array
    {
        $catalog = [
            'nas-slider' => [
                'name'        => 'Nas Slider',
                'description' => __('Image sliders you build from your media library and show on any page.', 'shiftctrlnas-nas-peel-reveal'),
                'basename'    => 'shiftctrlnas-nas-slider/shiftctrlnas-nas-slider.php',
                'icon'        => 'slider',
                'category'    => 'Media',
                'free'        => true,
                'site_url'    => SHIFTCTRLNAS_PRODUCT_SITE_URL . '/plugins/nas-slider',
                'wporg'       => '', // wordpress.org slug once listed there (turns on its install link and review request)
            ],
            'nas-svg-animator' => [
                'name'        => 'Nas SVG Animator',
                'description' => __('Make SVGs and images float, glow and draw themselves on your pages.', 'shiftctrlnas-nas-peel-reveal'),
                'basename'    => 'shiftctrlnas-nas-svg-animator/shiftctrlnas-nas-svg-animator.php',
                'icon'        => 'svg-animator',
                'category'    => 'Animation',
                'free'        => true,
                'site_url'    => SHIFTCTRLNAS_PRODUCT_SITE_URL . '/plugins/nas-svg-animator',
                'wporg'       => '', // wordpress.org slug once listed there (turns on its install link and review request)
            ],
            'nas-card-creator' => [
                'name'        => 'Nas Card Creator',
                'description' => __('Design content cards and show them in a grid on any page.', 'shiftctrlnas-nas-peel-reveal'),
                'basename'    => 'shiftctrlnas-card-creator/shiftctrlnas-card-creator.php',
                'icon'        => 'card-creator',
                'category'    => 'Layout',
                'free'        => false,
                'site_url'    => SHIFTCTRLNAS_PRODUCT_SITE_URL . '/plugins/nas-card-creator',
                'wporg'       => '', // wordpress.org slug once listed there (turns on its install link and review request)
            ],
            'nas-lightform' => [
                'name'        => 'Nas Lightform',
                'description' => __('Build forms by dragging fields, then read every answer in WordPress.', 'shiftctrlnas-nas-peel-reveal'),
                'basename'    => 'shiftctrlnas-nas-lightform/shiftctrlnas-nas-lightform.php',
                'icon'        => 'lightform',
                'category'    => 'Forms',
                'free'        => false,
                'site_url'    => SHIFTCTRLNAS_PRODUCT_SITE_URL . '/plugins/nas-lightform',
                'wporg'       => '', // wordpress.org slug once listed there (turns on its install link and review request)
            ],
            'nas-filter-gallery' => [
                'name'        => 'Nas Filter Gallery',
                'description' => __('A filterable project grid: visitors pick a tag and the grid shows only those projects.', 'shiftctrlnas-nas-peel-reveal'),
                'basename'    => 'shiftctrlnas-nas-filter-gallery/shiftctrlnas-nas-filter-gallery.php',
                'icon'        => 'filter-gallery',
                'category'    => 'Media',
                'free'        => false,
                'site_url'    => SHIFTCTRLNAS_PRODUCT_SITE_URL . '/plugins/nas-filter-gallery',
                'wporg'       => '', // wordpress.org slug once listed there (turns on its install link and review request)
            ],
            'nas-peel-reveal' => [
                'name'        => 'Nas Peel Reveal',
                'description' => __('Images that peel away to show text, or slide between before and after.', 'shiftctrlnas-nas-peel-reveal'),
                'basename'    => 'shiftctrlnas-nas-peel-reveal/shiftctrlnas-nas-peel-reveal.php',
                'icon'        => 'peel-reveal',
                'category'    => 'Animation',
                'free'        => false,
                'site_url'    => SHIFTCTRLNAS_PRODUCT_SITE_URL . '/plugins/nas-peel-reveal',
                'wporg'       => '', // wordpress.org slug once listed there (turns on its install link and review request)
            ],
            'nas-menu-sleek' => [
                'name'        => 'Nas Menu Sleek',
                'description' => __('A styled navigation menu, or a new look for your theme\'s menu.', 'shiftctrlnas-nas-peel-reveal'),
                'basename'    => 'shiftctrlnas-nas-menu-sleek/shiftctrlnas-nas-menu-sleek.php',
                'icon'        => 'menu-sleek',
                'category'    => 'Navigation',
                'free'        => false,
                'site_url'    => SHIFTCTRLNAS_PRODUCT_SITE_URL . '/plugins/nas-menu-sleek',
                'wporg'       => '', // wordpress.org slug once listed there (turns on its install link and review request)
            ],
            'nas-article-builder' => [
                'name'        => 'Nas Article Builder',
                'description' => __('Blocks for well-structured articles: callouts, steps, quotes and more.', 'shiftctrlnas-nas-peel-reveal'),
                'basename'    => 'shiftctrlnas-article-builder/shiftctrlnas-article-builder.php',
                'icon'        => 'article-builder',
                'category'    => 'Content',
                'free'        => true,
                'site_url'    => SHIFTCTRLNAS_PRODUCT_SITE_URL . '/plugins/nas-article-builder',
                'wporg'       => '', // wordpress.org slug once listed there (turns on its install link and review request)
            ],
        ];

        return apply_filters('shiftctrlnas_plugin_catalog', $catalog);
    }

    /* ─── License Summary ────────────────────────────── */

    private static function all_licenses_summary(): array
    {
        $summary = [];
        foreach (array_keys(self::plugin_catalog()) as $slug) {
            $license        = LicenseHub::get($slug);
            $summary[$slug] = ['status' => $license->status, 'tier' => $license->tier];
        }
        return $summary;
    }

    /* ─── Menu Highlighting ──────────────────────────── */

    public static function fix_parent_menu_highlight(string $parent_file): string
    {
        $screen = get_current_screen();
        if (!$screen) {
            return $parent_file;
        }

        // Dashboard / license pages
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is; nothing is changed
        if (isset($_GET['page'])) {
            $page = sanitize_key(wp_unslash($_GET['page']));
            if ($page === self::NAS_MENU_SLUG) {
                return self::NAS_MENU_SLUG;
            }

            foreach (self::$registered_plugins as $plugin) {
                if ($page === ($plugin['settings_slug'] ?? '')) {
                    return self::NAS_MENU_SLUG;
                }
            }
        }

        // The suite's content types (under shiftctrlnas-suite, or with show_in_menu => false)
        if (!empty($screen->post_type) && self::is_nas_post_type((string) $screen->post_type)) {
            return self::NAS_MENU_SLUG;
        }

        return $parent_file;
    }

    public static function fix_submenu_highlight($submenu_file, string $parent_file)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is; nothing is changed
        if (isset($_GET['page'])) {
            $page = sanitize_key(wp_unslash($_GET['page']));

            if ($page === self::NAS_MENU_SLUG) {
                return self::NAS_MENU_SLUG;
            }

            foreach (self::$registered_plugins as $plugin) {
                if ($page === ($plugin['settings_slug'] ?? '')) {
                    return $plugin['settings_slug'];
                }
            }
        }

        return $submenu_file;
    }

    /* ─── Screen Style ───────────────────────────────── */

    /**
     * Which look the current admin screen gets: STYLE_NAS_UI on Nas screens
     * (the dashboard, plugin settings and working pages, Nas post type lists and
     * edit screens), '' elsewhere. Block editor screens and
     * WordPress's own screens are left to WordPress.
     */
    public static function screen_style(): string
    {
        if (!self::is_shiftctrlnas_page()) {
            return '';
        }

        $screen = get_current_screen();
        if ($screen && in_array($screen->base, ['edit', 'post'], true) && !empty($screen->post_type)) {
            // The block editor is WordPress's own app: never restyled.
            if ($screen->base === 'post' && use_block_editor_for_post_type($screen->post_type)) {
                return '';
            }
            if (EditScreen::handles($screen->post_type) || self::is_nas_cpt_screen()) {
                return self::STYLE_NAS_UI;
            }
            return '';
        }

        // Standard WP screens (upload, terms) that aren't Nas pages — leave alone
        if (self::is_native_wp_screen()) {
            return '';
        }

        return self::STYLE_NAS_UI;
    }

    /** Native WP screens (edit.php, post.php, etc.) should not get CoreUI dark theme. */
    private static function is_native_wp_screen(): bool
    {
        $screen = get_current_screen();
        if (!$screen) {
            return false;
        }
        return in_array($screen->base, ['edit', 'post', 'upload', 'edit-tags', 'term'], true);
    }

    /** Check if current screen is a CPT list/edit screen belonging to a Nas plugin. */
    private static function is_nas_cpt_screen(): bool
    {
        $screen = get_current_screen();
        if (!$screen || empty($screen->post_type)) {
            return false;
        }
        if (!in_array($screen->base, ['edit', 'post'], true)) {
            return false;
        }
        return self::is_nas_post_type((string) $screen->post_type);
    }

    /* ─── Helpers ────────────────────────────────────── */

    public static function is_shiftctrlnas_page(): bool
    {
        if (!is_admin()) {
            return false;
        }

        $screen = get_current_screen();
        if (!$screen) {
            return false;
        }

        // Pages of the Nas menu only: its hub (toplevel_page_shiftctrlnas-suite) and the pages
        // registered under it (nas_page_<slug>), plus the suite's NativeUI pages and
        // the settings pages its plugins registered. Another plugin's page is never one.
        $top = 'toplevel_page_' . self::NAS_MENU_SLUG;
        if ($screen->id === $top || str_starts_with((string) $screen->id, sanitize_title(self::NAS_MENU_TITLE) . '_page_')) {
            return true;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is; nothing is changed
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if ($page !== '') {
            if ($page === self::NAS_MENU_SLUG || isset(NativeUI::get_registered_pages()[$page])) {
                return true;
            }
            foreach (self::$registered_plugins as $plugin) {
                if ($page === ($plugin['settings_slug'] ?? '')) {
                    return true;
                }
            }
            return false;
        }

        return !empty($screen->post_type) && self::is_nas_post_type((string) $screen->post_type);
    }

    private static function is_plugin_installed(string $basename): bool
    {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        return isset(get_plugins()[$basename]);
    }

    private static function get_plugin_version(string $basename): string
    {
        if (!function_exists('get_plugin_data')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $file = WP_PLUGIN_DIR . '/' . $basename;
        if (!file_exists($file)) {
            return '';
        }
        $data = get_plugin_data($file, false, false);
        return $data['Version'] ?? '';
    }

    public static function can_manage(): bool
    {
        return current_user_can('manage_options');
    }

    private static function migration_summary(string $slug): array
    {
        try {
            $status = \ShiftCtrlNas\Core\Engines\MigrationEngine::status($slug);
            return [
                'applied_count' => count($status['applied']),
                'pending_count' => count($status['pending']),
                'last_applied'  => !empty($status['applied']) ? end($status['applied']) : null,
            ];
        } catch (\Throwable $e) {
            return ['applied_count' => 0, 'pending_count' => 0, 'last_applied' => null];
        }
    }

    /** Map plugin slug → [settings_url, open_url]. */
    private static function plugin_admin_urls(string $slug): array
    {
        $map = [
            'nas-card-creator'    => ['settings' => 'admin.php?page=shiftctrlnas-card-creator'],
            'nas-lightform'       => ['settings' => 'admin.php?page=shiftctrlnas-nas-lightform-settings', 'open' => 'admin.php?page=shiftctrlnas-nas-lightform'],
            'nas-filter-gallery'  => ['settings' => 'admin.php?page=shiftctrlnas-nas-filter-gallery'],
            'nas-slider'          => ['settings' => 'admin.php?page=shiftctrlnas-nas-slider'],
            'nas-svg-animator'    => ['settings' => 'admin.php?page=shiftctrlnas-nas-svg-animator'],
            'nas-peel-reveal'     => ['settings' => 'admin.php?page=shiftctrlnas-nas-peel-reveal'],
            'nas-menu-sleek'      => ['settings' => 'admin.php?page=shiftctrlnas-nas-menu-sleek', 'open' => 'nav-menus.php'],
            'nas-article-builder' => ['settings' => 'admin.php?page=shiftctrlnas-article-builder', 'open' => 'post-new.php'],
        ];

        $urls = ($map[$slug] ?? []) + ['settings' => '', 'open' => ''];
        if ($urls['open'] === '') {
            // The plugin's content list, when its post type exists on this site (Filter
            // Gallery's case studies come with its Pro add-on); otherwise its settings.
            $postType = (string) (self::$registered_plugins[$slug]['post_type'] ?? '');
            if ($postType === '') {
                $postType = (string) (array_search($slug, self::POST_TYPES, true) ?: '');
            }
            $urls['open'] = $postType !== '' && post_type_exists($postType) ? 'edit.php?post_type=' . $postType : $urls['settings'];
        }
        return $urls;
    }
}
