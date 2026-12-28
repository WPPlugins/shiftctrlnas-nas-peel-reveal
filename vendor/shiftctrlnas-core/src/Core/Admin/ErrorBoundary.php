<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\Engines\Logger;

/**
 * Runs a plugin screen's render callback so that an error shows a notice
 * instead of a broken page.
 */
final class ErrorBoundary
{
    /**
     * Execute a render callback inside try/catch.
     * On failure, renders an admin notice instead of a whitescreen.
     */
    public static function capture(callable $render): void
    {
        try {
            $render();
        } catch (\Throwable $e) {
            self::render($e);
        }
    }

    /**
     * Render a WordPress admin error notice instead of the page. The details go
     * to the plugin log (and debug.log when debug logging is on); an
     * administrator sees the error message itself only while WP_DEBUG is on.
     */
    public static function render(\Throwable $e): void
    {
        Logger::error('coreui', sprintf(
            '%s in %s:%d — %s',
            get_class($e),
            $e->getFile(),
            $e->getLine(),
            $e->getMessage()
        ));

        $details = defined('WP_DEBUG') && WP_DEBUG && current_user_can('manage_options')
            ? '<p><code>' . esc_html(get_class($e) . ': ' . $e->getMessage()) . '</code></p>'
            : '';
        printf(
            '<div class="notice notice-error"><p><strong>%s</strong></p>%s</div>',
            esc_html__('An unexpected error occurred rendering this page.', 'shiftctrlnas-nas-peel-reveal'),
            $details // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped just above
        );
    }
}
