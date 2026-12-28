<?php

/**
 * Kernel version — the single source of truth.
 *
 * Read by loader.php (to register this copy) and kernel.php (SHIFTCTRLNAS_CORE_VERSION).
 * Bump it on every kernel change that ships: the highest version present on a
 * site is the one that runs, so a bundled copy only wins if its number is higher.
 */

defined('ABSPATH') || exit;

return '1.2.1';
