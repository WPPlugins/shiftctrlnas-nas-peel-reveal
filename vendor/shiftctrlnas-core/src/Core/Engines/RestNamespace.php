<?php

namespace ShiftCtrlNas\Core\Engines;

defined('ABSPATH') || exit;

/**
 * Register REST routes under the shared shiftctrlnas/v1 namespace
 * with unified permission callbacks.
 */
class RestNamespace
{
    private const NAMESPACE = 'shiftctrlnas/v1';

    /**
     * Boot method for engine consistency (no-op — routes self-register).
     */
    public static function boot(): void
    {
        // Utility class — routes self-register via register_route().
    }

    /**
     * Register a REST route under shiftctrlnas/v1.
     *
     *   RestNamespace::register_route('GET', '/my-tool/items', [$this, 'get_items'], [
     *       'permission_callback' => fn() => current_user_can('manage_options'),
     *   ]);
     */
    public static function register_route(
        string $method,
        string $route,
        callable $callback,
        array $args = []
    ): void {
        add_action('rest_api_init', function () use ($method, $route, $callback, $args) {
            register_rest_route(self::NAMESPACE, $route, [
                'methods'             => $method,
                'callback'            => $callback,
                'permission_callback' => $args['permission_callback'] ?? fn() => current_user_can('manage_options'),
                'args'                => $args['args'] ?? [],
            ]);
        });
    }

    /**
     * Get the shared REST namespace.
     */
    public static function namespace(): string
    {
        return self::NAMESPACE;
    }
}
