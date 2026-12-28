<?php

namespace ShiftCtrlNas\Core\Engines;

defined('ABSPATH') || exit;

/**
 * Single source of truth for all visual tokens.
 * Parses the loaded kernel copy's brand.json once, then serves it from a static
 * cache backed by a transient (write-through). The transient key carries the kernel
 * version, so a newer bundled kernel never serves an older copy's tokens.
 */
class BrandEngine
{
    private static ?array $cache = null;
    private const TRANSIENT_PREFIX = 'shiftctrlnas_brand_tokens_';

    /**
     * Load brand tokens. Called once from Core::boot().
     */
    public static function load(): void
    {
        // Already loaded this request
        if (self::$cache !== null) {
            return;
        }

        // Try transient first (cross-request cache)
        $transient = get_transient(self::transientKey());
        if (is_array($transient)) {
            self::$cache = $transient;
            return;
        }

        // Parse brand.json
        $brand = self::parseBrandJson();
        if ($brand) {
            self::$cache = $brand;
            set_transient(self::transientKey(), $brand, DAY_IN_SECONDS);
        }
    }

    /**
     * Return full token array.
     *   ['colors' => [...], 'typography' => [...], 'logo' => [...]]
     */
    public static function tokens(): array
    {
        if (self::$cache === null) {
            self::load();
        }
        return self::$cache ?? [];
    }

    /**
     * Get a single token by dot-notation key.
     *   BrandEngine::get('colors.accent_primary') → '#3B82F6'
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $tokens = self::tokens();
        $keys = explode('.', $key);
        foreach ($keys as $segment) {
            if (!is_array($tokens) || !array_key_exists($segment, $tokens)) {
                return $default;
            }
            $tokens = $tokens[$segment];
        }
        return $tokens;
    }

    /**
     * Flush the brand cache (static + transient).
     * Called when brand.json is updated via admin.
     */
    public static function flush(): void
    {
        self::$cache = null;
        delete_transient(self::transientKey());
    }

    // ── Internal ──────────────────────────────────────

    private static function transientKey(): string
    {
        return self::TRANSIENT_PREFIX . SHIFTCTRLNAS_CORE_VERSION;
    }

    private static function parseBrandJson(): ?array
    {
        $path = SHIFTCTRLNAS_CORE_PATH . 'brand.json';
        if (!file_exists($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        return is_array($data) ? $data : null;
    }
}
