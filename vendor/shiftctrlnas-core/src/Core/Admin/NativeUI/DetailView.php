<?php

namespace ShiftCtrlNas\Core\Admin\NativeUI;

defined('ABSPATH') || exit;

use ShiftCtrlNas\Core\Admin\NativeUI;

class DetailView
{
    private array $config;

    public function __construct(array $config = [])
    {
        $this->config = wp_parse_args($config, [
            'title'     => '',
            'back_url'  => '',
            'back_text' => __('Back', 'shiftctrlnas-nas-peel-reveal'),
            'badge'     => '',
            'actions'   => [],
            'hidden'    => [], // query arguments the page needs back when its table form is sent
            'notice'    => '',
        ]);
    }

    public function render(ListTable $table): void
    {
        $c = $this->config;
        $table->prepare_items();

        NativeUI::page_header([
            'title'    => $c['title'],
            'back_url' => $c['back_url'],
            'back_text' => $c['back_text'],
        ]);

        if ($c['badge']) {
            printf('<span class="nas-detail-badge">%s</span>', esc_html($c['badge']));
        }

        if (!empty($c['actions'])) {
            echo '<div class="nas-detail-actions">';
            foreach ($c['actions'] as $action) {
                printf(
                    '<a href="%s" class="button%s">%s</a>',
                    esc_url($action['url']),
                    !empty($action['primary']) ? ' button-primary' : '',
                    esc_html($action['label'])
                );
            }
            echo '</div>';
        }

        if ($c['notice'] !== '') {
            printf('<div class="notice notice-success"><p>%s</p></div>', esc_html($c['notice']));
        }

        echo '<form method="get">';
        if (isset($_GET['page'])) {
            printf('<input type="hidden" name="page" value="%s" />', esc_attr(sanitize_key(wp_unslash($_GET['page'])))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the current screen, echoed back into its search form
        }
        foreach ($c['hidden'] as $name => $value) {
            printf('<input type="hidden" name="%s" value="%s" />', esc_attr($name), esc_attr((string) $value));
        }
        $table->search_box(
            $c['search_label'] ?? __('Search', 'shiftctrlnas-nas-peel-reveal'),
            $c['search_id'] ?? 'nas-detail-search'
        );
        $table->display();
        echo '</form>';

        NativeUI::page_footer();
    }

    public function render_custom(callable $content_cb): void
    {
        $c = $this->config;

        NativeUI::page_header([
            'title'     => $c['title'],
            'back_url'  => $c['back_url'],
            'back_text' => $c['back_text'],
        ]);

        call_user_func($content_cb);

        NativeUI::page_footer();
    }
}
