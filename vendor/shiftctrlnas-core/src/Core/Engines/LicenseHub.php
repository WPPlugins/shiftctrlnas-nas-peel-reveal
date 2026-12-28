<?php

namespace ShiftCtrlNas\Core\Engines;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\License\LicenseStatus;

/**
 * LicenseHub — the offline face of licensing in the free kernel.
 *
 * The free kernel has no licence code: it makes no request to a seller or to
 * the store. Licences are handled by shiftctrlnas-pro-core, which ships only inside the
 * Pro add-ons (ShiftCtrlNas\ProCore\LicenseHub). These names stay here because free
 * plugins call them, released 1.0.0 builds included:
 *
 *   LicenseHub::get('nas-slider') → LicenseStatus
 *
 * When shiftctrlnas-pro-core runs, every call is answered by it. Without it (a site with
 * free plugins only) there is no licence: get() is always "free, inactive" and
 * the other methods answer empty. Nothing is read from or written to storage.
 */
class LicenseHub
{
    /** Option that holds the licences (written by shiftctrlnas-pro-core only). */
    public const REGISTRY_KEY = 'shiftctrlnas_central_registry';

    /** The running shiftctrlnas-pro-core licence hub, or null. */
    private static function pro(): ?string
    {
        return defined('SHIFTCTRLNAS_PRO_CORE_VERSION') && class_exists('\ShiftCtrlNas\ProCore\LicenseHub')
            ? '\ShiftCtrlNas\ProCore\LicenseHub'
            : null;
    }

    /** Licence status for a licence slug: always inactive without shiftctrlnas-pro-core. */
    public static function get(string $slug): LicenseStatus
    {
        $pro = self::pro();
        return $pro !== null ? $pro::get($slug) : LicenseStatus::inactive();
    }

    /** Stored licence data (shiftctrlnas-pro-core only), or null. */
    public static function getStoredRaw(string $slug): ?array
    {
        $pro = self::pro();
        return $pro !== null ? $pro::getStoredRaw($slug) : null;
    }

    /** Licence slug of a Pro add-on's folder, or '' (always '' without shiftctrlnas-pro-core). */
    public static function licenseOfAddon(string $folder): string
    {
        $pro = self::pro();
        return $pro !== null ? $pro::licenseOfAddon($folder) : '';
    }

    /**
     * Licence slugs of the products shiftctrlnas-pro-core knows (none without it).
     *
     * @return string[]
     */
    public static function products(): array
    {
        $pro = self::pro();
        return $pro !== null ? $pro::products() : [];
    }

    /** Forget this request's answers (tests). */
    public static function flush(): void
    {
        $pro = self::pro();
        if ($pro !== null) {
            $pro::flush();
        }
    }
}
