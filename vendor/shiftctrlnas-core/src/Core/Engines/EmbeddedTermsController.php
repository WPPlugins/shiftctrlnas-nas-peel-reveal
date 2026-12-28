<?php

namespace ShiftCtrlNas\Core\Engines;

defined('ABSPATH') || exit;

/**
 * REST controller of a taxonomy that groups EmbeddedContent posts: its terms
 * are read by people who can assign them (the block editor), not by visitors.
 * Writing keeps WordPress's own checks.
 */
class EmbeddedTermsController extends \WP_REST_Terms_Controller
{
    public function get_items_permissions_check($request)
    {
        return $this->assigners_only() ?? parent::get_items_permissions_check($request);
    }

    public function get_item_permissions_check($request)
    {
        return $this->assigners_only() ?? parent::get_item_permissions_check($request);
    }

    private function assigners_only(): ?\WP_Error
    {
        $taxonomy = get_taxonomy($this->taxonomy);
        if ($taxonomy && current_user_can($taxonomy->cap->assign_terms)) {
            return null;
        }
        return new \WP_Error(
            'rest_forbidden',
            __('Sorry, you are not allowed to do that.', 'shiftctrlnas-nas-peel-reveal'),
            ['status' => rest_authorization_required_code()]
        );
    }
}
