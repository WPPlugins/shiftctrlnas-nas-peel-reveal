<?php

namespace ShiftCtrlNas\NasPeelReveal\Engines;

defined('ABSPATH') || exit;

class CoreEngine
{
    public static function boot(): void
    {
        add_action('init', [self::class, 'register_post_type']);
        // Registered on init (not only on the front end): the block declares the
        // style in block.json, so the block editor needs the handle too.
        add_action('init', [self::class, 'register_assets']);
    }

    public static function register_post_type(): void
    {
        $labels = [
            'name'                  => _x('Peel Reveals', 'post type general name', 'shiftctrlnas-nas-peel-reveal'),
            'singular_name'         => _x('Peel Reveal', 'post type singular name', 'shiftctrlnas-nas-peel-reveal'),
            'menu_name'             => _x('Nas Peel', 'admin menu', 'shiftctrlnas-nas-peel-reveal'),
            'add_new'               => _x('Add New', 'reveal', 'shiftctrlnas-nas-peel-reveal'),
            'add_new_item'          => __('Add New Peel Reveal', 'shiftctrlnas-nas-peel-reveal'),
            'edit_item'             => __('Edit Peel Reveal', 'shiftctrlnas-nas-peel-reveal'),
            'new_item'              => __('New Peel Reveal', 'shiftctrlnas-nas-peel-reveal'),
            'view_item'             => __('View Peel Reveal', 'shiftctrlnas-nas-peel-reveal'),
            'search_items'          => __('Search Peel Reveals', 'shiftctrlnas-nas-peel-reveal'),
            'not_found'             => __('No peel reveals found', 'shiftctrlnas-nas-peel-reveal'),
            'not_found_in_trash'    => __('No peel reveals found in Trash', 'shiftctrlnas-nas-peel-reveal'),
        ];

        $args = [
            'labels'              => $labels,
            'public'              => false,
            'show_ui'             => true,
            'show_in_menu'        => false,
            'query_var'           => false,
            'rewrite'             => false,
            'show_in_rest'        => true,
            // Only people who can edit peels read them over REST (the block's picker).
            'rest_controller_class' => \ShiftCtrlNas\Core\Engines\EmbeddedPostsController::class,
            'capability_type'     => 'post',
            'has_archive'         => false,
            'hierarchical'        => false,
            'supports'            => ['title'],
        ];

        register_post_type('shiftctrlnas_peel', $args);
    }

    public static function register_assets(): void
    {
        wp_register_style(
            'shiftctrlnas-peel-style',
            SHIFTCTRLNAS_NAS_PEEL_REVEAL_URL . 'assets/css/frontend.css',
            [],
            SHIFTCTRLNAS_NAS_PEEL_REVEAL_VERSION
        );
        wp_register_script(
            'shiftctrlnas-peel-script',
            SHIFTCTRLNAS_NAS_PEEL_REVEAL_URL . 'assets/js/frontend.js',
            [],
            SHIFTCTRLNAS_NAS_PEEL_REVEAL_VERSION,
            true
        );
    }

    public static function activate(): void
    {
        self::register_post_type();
        flush_rewrite_rules();
    }

    public static function deactivate(): void
    {
        flush_rewrite_rules();
    }
}
