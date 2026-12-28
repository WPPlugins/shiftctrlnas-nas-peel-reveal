<?php

namespace ShiftCtrlNas\NasPeelReveal;

defined('ABSPATH') || exit;

use ShiftCtrlNas\NasPeelReveal\Engines\AdminEngine;
use ShiftCtrlNas\NasPeelReveal\Engines\BlockEngine;
use ShiftCtrlNas\NasPeelReveal\Engines\CoreEngine;
use ShiftCtrlNas\NasPeelReveal\Engines\MetaEngine;
use ShiftCtrlNas\NasPeelReveal\Engines\ShortcodeEngine;
use ShiftCtrlNas\Core\Admin\Dashboard;
use ShiftCtrlNas\Core\Engines\MigrationEngine;
use ShiftCtrlNas\Core\PluginLifecycle;

class Plugin implements PluginLifecycle
{
    public static function init(): void
    {
        self::boot();
    }

    public static function boot(): void
    {
        Dashboard::register_plugin([
            'slug'          => 'nas-peel-reveal',
            'name'          => 'Nas Peel Reveal',
            'version'       => SHIFTCTRLNAS_NAS_PEEL_REVEAL_VERSION,
            'settings_slug' => SHIFTCTRLNAS_NAS_PEEL_REVEAL_SLUG,
            'basename'      => 'shiftctrlnas-nas-peel-reveal/shiftctrlnas-nas-peel-reveal.php',
            'description'   => __('Images that peel away on hover to show a title and text.', 'shiftctrlnas-nas-peel-reveal'),
            'icon'          => 'peel-reveal',
            'category'      => 'Animation',
            'free'          => true,
            'site_url'      => SHIFTCTRLNAS_PRODUCT_SITE_URL . '/plugins/nas-peel-reveal',
        ]);

        MigrationEngine::register(
            'nas_peel_reveal',
            SHIFTCTRLNAS_NAS_PEEL_REVEAL_PATH . 'migrations/',
            'shiftctrlnas_nas_peel_reveal_migrations'
        );

        \ShiftCtrlNas\Core\Engines\Features::register('nas-peel-reveal', [
            'compare_mode'  => __('Before/after slider between two images', 'shiftctrlnas-nas-peel-reveal'),
            'click_trigger' => __('Reveal on click or tap instead of hover', 'shiftctrlnas-nas-peel-reveal'),
            'handle_color'  => __('Your own divider colour', 'shiftctrlnas-nas-peel-reveal'),
        ], SHIFTCTRLNAS_NAS_PEEL_REVEAL_SLUG, SHIFTCTRLNAS_PRODUCT_SITE_URL . '/plugins/nas-peel-reveal');

        CoreEngine::boot();
        ShortcodeEngine::boot();
        BlockEngine::boot();
        MetaEngine::boot();
        AdminEngine::boot();
    }

    public static function activate(): void
    {
        MigrationEngine::register(
            'nas_peel_reveal',
            SHIFTCTRLNAS_NAS_PEEL_REVEAL_PATH . 'migrations/',
            'shiftctrlnas_nas_peel_reveal_migrations'
        );
        MigrationEngine::run('nas_peel_reveal');
        CoreEngine::register_post_type();
        flush_rewrite_rules();
    }

    public static function deactivate(): void
    {
        flush_rewrite_rules();
    }

    public static function upgrade(string $oldVersion, string $newVersion): void
    {
        MigrationEngine::register(
            'nas_peel_reveal',
            SHIFTCTRLNAS_NAS_PEEL_REVEAL_PATH . 'migrations/',
            'shiftctrlnas_nas_peel_reveal_migrations'
        );
        MigrationEngine::run('nas_peel_reveal');
    }
}
