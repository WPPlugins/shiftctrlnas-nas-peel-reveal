<?php

namespace ShiftCtrlNas\Core\Admin;

defined('ABSPATH') || exit;

final class SettingsRegistryConfig
{
    public string $optionGroup;
    public string $optionName;
    /** @var SectionConfig[] */
    public array  $sections;

    public function __construct(
        public string              $slug,
        string                     $optionGroup = '',
        string                     $optionName = '',
        public bool                $autoload = false,
        /** @var SectionConfig[] */
        array                      $sections = [],
        public ?CoreUIConfig       $coreuiConfig = null,
    ) {
        $this->optionGroup = $optionGroup ?: 'shiftctrlnas_' . $slug;
        $this->optionName  = $optionName ?: 'shiftctrlnas_' . $slug;
        $this->sections    = $sections ? [...$sections, SectionConfig::uninstall($this->optionName)] : [];
    }
}
