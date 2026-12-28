<?php

namespace ShiftCtrlNas\Core\Engines;

defined('ABSPATH') || exit;

/**
 * Content a plugin shows inside other pages by ID (a card, a slider, a peel
 * reveal, an animation): its post type is not public, a shortcode or a block
 * embeds it.
 *
 * renderable() is the one rule for showing such a post: published and not
 * password-protected. A draft, private or trashed one is shown only in the block
 * editor's preview (a REST request) to someone who can edit it — never on a
 * front-end page, where a page cache could keep it and serve it to visitors.
 *
 * Register the post type with 'rest_controller_class' => EmbeddedPostsController::class
 * (and its taxonomies with EmbeddedTermsController::class) so only people who
 * can edit it read it over REST.
 */
class EmbeddedContent
{
    public static function renderable(int $post_id, string $post_type): ?\WP_Post
    {
        $post = $post_id > 0 ? get_post($post_id) : null;
        if (!$post || $post->post_type !== $post_type) {
            return null;
        }
        if ($post->post_status === 'publish' && !post_password_required($post)) {
            return $post;
        }
        return wp_is_serving_rest_request() && current_user_can('edit_post', $post->ID) ? $post : null;
    }
}
