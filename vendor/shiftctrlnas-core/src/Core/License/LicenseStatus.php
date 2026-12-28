<?php

namespace ShiftCtrlNas\Core\License;

defined('ABSPATH') || exit;

/**
 * Immutable DTO — the single contract for every license check.
 *
 * Returns this, never a loose array. IDE autocompletes. No guessing keys.
 */
final class LicenseStatus
{
    /** @var string[] */
    public array $errors;

    public function __construct(
        public bool   $active,
        public string $tier,           // 'free' | 'personal' | 'agency' | 'enterprise'
        public string $status,         // 'active' | 'inactive' | 'expired' | 'grace' | 'deactivated'
        public bool   $isGracePeriod = false,
        public string $expiresAt = '',
        public string $keyMasked = '',
        public string $customerName = '',
        public string $customerEmail = '',
        array         $errors = [],
    ) {
        $this->errors = $errors;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function isPremium(): bool
    {
        return $this->active && $this->tier !== 'free';
    }

    /**
     * Build a default inactive/free status.
     */
    public static function inactive(): self
    {
        return new self(
            active: false,
            tier:   'free',
            status: 'inactive',
        );
    }

    /**
     * Build from central registry stored data.
     */
    public static function fromStored(array $data): self
    {
        $status = $data['status'] ?? 'inactive';
        $active = $status === 'active';
        $key    = $data['key'] ?? '';

        return new self(
            active:         $active,
            tier:           $data['tier'] ?? 'free',
            status:         $status,
            expiresAt:      $data['expires_at'] ?? '',
            keyMasked:      self::mask($key),
            customerName:   $data['customer_name'] ?? '',
            customerEmail:  $data['customer_email'] ?? '',
            errors:         empty($data['last_error']) ? [] : [(string) $data['last_error']],
        );
    }

    /**
     * Build a grace-period status — license active but adapter unreachable.
     */
    public static function grace(array $data): self
    {
        $key = $data['key'] ?? '';

        return new self(
            active:         true,
            tier:           $data['tier'] ?? 'free',
            status:         'grace',
            isGracePeriod:  true,
            expiresAt:      $data['expires_at'] ?? '',
            keyMasked:      self::mask($key),
            customerName:   $data['customer_name'] ?? '',
            customerEmail:  $data['customer_email'] ?? '',
        );
    }

    public static function mask(string $key): string
    {
        $len = strlen($key);
        if ($len <= 4) {
            return $key;
        }
        return str_repeat("\xE2\x80\xA2", $len - 4) . substr($key, -4);
    }
}
