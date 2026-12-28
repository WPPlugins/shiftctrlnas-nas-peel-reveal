<?php

namespace ShiftCtrlNas\Core\Engines;

defined('ABSPATH') || exit;

/**
 * REST controller of an EmbeddedContent post type. WordPress lets anyone list
 * the published posts of every post type shown in REST; these are building
 * blocks, so reading them is for people who can edit them (the block editor's
 * pickers), not for visitors. Writing keeps WordPress's own checks.
 */
class EmbeddedPostsController extends \WP_REST_Posts_Controller
{
    public function get_items_permissions_check($request)
    {
        return $this->editors_only() ?? parent::get_items_permissions_check($request);
    }

    public function get_item_permissions_check($request)
    {
        return $this->editors_only() ?? parent::get_item_permissions_check($request);
    }

    private function editors_only(): ?\WP_Error
    {
        $type = get_post_type_object($this->post_type);
        if ($type && current_user_can($type->cap->edit_posts)) {
            return null;
        }
        return new \WP_Error(
            'rest_forbidden',
            __('Sorry, you are not allowed to do that.', 'shiftctrlnas-nas-peel-reveal'),
            ['status' => rest_authorization_required_code()]
        );
    }
}
