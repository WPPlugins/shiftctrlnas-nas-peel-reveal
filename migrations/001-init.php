<?php

/**
 * Migration 001: Initialize Nas Peel Reveal.
 */
defined('ABSPATH') || exit;

return [
    'title' => 'Initialize Nas Peel Reveal',
    'up'    => '',
    'down'  => "
        DELETE FROM {\$wpdb->prefix}options WHERE option_name = 'shiftctrlnas_nas_peel_reveal_installed';
    ",
];
