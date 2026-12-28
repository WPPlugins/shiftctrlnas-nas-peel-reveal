<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

final class CoreUIConfig
{
    public string $optionGroup;
    public string $optionName;
    /** @var SectionConfig[] */
    public array  $sections;

    public function __construct(
        public string               $slug,            // admin page slug
        public string               $name,            // human-readable plugin name
        public string               $version = '',
        public string               $description = '',
        public string               $iconSvg = '',
        public string               $parentSlug = Dashboard::NAS_MENU_SLUG,
        public string               $capability = 'manage_options',
        public string               $licenseSlug = '', // manifest key for REST; falls back to slug
        /** @var array<string,string> tabId => Label */
        public array                $tabs = [],
        /** @var SectionConfig[] */
        array                       $sections = [],
        public ?LicenseCardConfig   $license = null,
        public string               $saveMode = 'none', // 'none' | 'rest' | 'native'
        public string               $saveAction = '',
        string                      $optionGroup = '',
        string                      $optionName = '',
        public string               $nonceName = 'shiftctrlnas_coreui_nonce',
        public string               $sidebarContent = '',
        public string               $beforeSettings = '',
        public string               $footerText = '',
        public string               $docsUrl = '',
        public string               $supportUrl = '',
        /** @var array<string,string> Label => URL: the plugin's working pages (e.g. "All cards"), shown in the header */
        public array                $links = [],
    ) {
        $this->optionGroup = $optionGroup;
        $this->optionName  = $optionName;
        if ('' === $slug) {
            throw new \InvalidArgumentException('CoreUIConfig: slug is required.');
        }
        if ('' === $name) {
            throw new \InvalidArgumentException('CoreUIConfig: name is required.');
        }
        foreach ($sections as $i => $section) {
            if (!$section instanceof SectionConfig) {
                throw new \InvalidArgumentException(esc_html(sprintf(
                    'CoreUIConfig: $sections[%d] must be SectionConfig, got %s.',
                    $i,
                    is_object($section) ? get_class($section) : gettype($section)
                )));
            }
        }
        if (null !== $license && !$license instanceof LicenseCardConfig) {
            throw new \InvalidArgumentException(esc_html(sprintf(
                'CoreUIConfig: license must be LicenseCardConfig or null, got %s.',
                is_object($license) ? get_class($license) : gettype($license)
            )));
        }
        $this->sections = ('native' === $saveMode && $sections && '' !== $optionName)
            ? [...$sections, SectionConfig::uninstall($optionName)]
            : $sections;
        if ('native' === $saveMode) {
            if ('' === $optionGroup) {
                throw new \InvalidArgumentException('CoreUIConfig: optionGroup is required when saveMode is native.');
            }
            if ('' === $optionName) {
                throw new \InvalidArgumentException('CoreUIConfig: optionName is required when saveMode is native.');
            }
        }
    }

    /**
     * Returns the slug to send in REST API license calls.
     * If licenseSlug is explicitly set, use it. Otherwise fall back to admin page slug.
     */
    public function licenseIdentifier(): string
    {
        return $this->licenseSlug ?: $this->slug;
    }
}
