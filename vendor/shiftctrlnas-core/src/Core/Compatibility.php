<?php

namespace ShiftCtrlNas\Core;

defined('ABSPATH') || exit;

class Compatibility
{
    /**
     * Verify a required version against the installed kernel engine API version.
     * Supports caret constraint (^) — blocks execution on major version mismatch.
     *
     *   Compatibility::verify('^1.0')  // true on any 1.x kernel, false on 2.x
     */
    public static function verify(string $requiredVersion): bool
    {
        $kernelVersion = defined('SHIFTCTRLNAS_CORE_ENGINE_API_VERSION')
            ? SHIFTCTRLNAS_CORE_ENGINE_API_VERSION
            : '0.0.0';

        if (str_starts_with($requiredVersion, '^')) {
            return self::verifyCaret($requiredVersion, $kernelVersion);
        }

        return version_compare($kernelVersion, $requiredVersion, '>=');
    }

    /**
     * Extract the major version from a SemVer string.
     */
    public static function semverMajor(string $version): int
    {
        $parts = explode('.', ltrim($version, '^vV'));
        return (int) ($parts[0] ?? 0);
    }

    /**
     * Check if a compatibility shim is active for a given major version.
     * Override this in child implementations that provide backwards-compatible aliases.
     */
    public static function hasCompatibilityShim(int $majorVersion): bool
    {
        return apply_filters('shiftctrlnas_has_compatibility_shim', false, $majorVersion);
    }

    // ── Internals ───────────────────────────────────

    private static function verifyCaret(string $constraint, string $actual): bool
    {
        $min = substr($constraint, 1);
        $parts = explode('.', $min);
        $major = (int) $parts[0];
        $max = ($major + 1) . '.0.0';

        return version_compare($actual, $min, '>=')
            && version_compare($actual, $max, '<');
    }
}
