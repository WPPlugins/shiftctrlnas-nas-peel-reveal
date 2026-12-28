<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

final class LicenseCardConfig
{
    public function __construct(
        public string $status,         // 'active' | 'inactive' | 'expired' | 'grace'
        public string $tier,           // 'free' | 'personal' | 'agency' | 'enterprise'
        public string $keyMasked = '',
        public string $expiresLabel = '',
        public string $customerName = '',
        public string $customerEmail = '',
    ) {}
}
