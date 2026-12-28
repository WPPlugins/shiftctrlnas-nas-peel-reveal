<?php

namespace ShiftCtrlNas\Core\Admin\NativeUI;

defined('ABSPATH') || exit;

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

abstract class ListTable extends \WP_List_Table
{
    protected string $per_page_option = '';
    protected int $default_per_page = 20;

    public function __construct(array $args = [])
    {
        parent::__construct(array_merge([
            'singular' => 'item',
            'plural'   => 'items',
            'ajax'     => false,
        ], $args));
    }

    abstract protected function query_items(int $per_page, int $page_number): array;

    abstract protected function query_total(): int;

    public function prepare_items(): void
    {
        $this->_column_headers = [
            $this->get_columns(),
            [],
            $this->get_sortable_columns(),
        ];

        $this->process_bulk_action();

        $per_page = $this->get_items_per_page(
            $this->per_page_option ?: 'shiftctrlnas_native_per_page',
            $this->default_per_page
        );
        $current_page = $this->get_pagenum();
        $total_items  = $this->query_total();

        $this->items = $this->query_items($per_page, $current_page);

        $this->set_pagination_args([
            'total_items' => $total_items,
            'per_page'    => $per_page,
            'total_pages' => ceil($total_items / $per_page),
        ]);
    }

    protected function get_orderby(): string
    {
        $sortable = array_keys($this->get_sortable_columns());
        $orderby  = isset($_REQUEST['orderby']) ? sanitize_sql_orderby(sanitize_text_field(wp_unslash($_REQUEST['orderby']))) : '';
        if ($orderby && in_array($orderby, $sortable, true)) {
            return $orderby;
        }
        return $sortable[0] ?? 'id';
    }

    protected function get_order(): string
    {
        $order = isset($_REQUEST['order']) ? strtoupper(sanitize_text_field(wp_unslash($_REQUEST['order']))) : 'DESC';
        return in_array($order, ['ASC', 'DESC'], true) ? $order : 'DESC';
    }

    protected function column_default($item, $column_name)
    {
        return isset($item[$column_name]) ? esc_html($item[$column_name]) : '—';
    }

    protected function column_cb($item)
    {
        $id = $item['id'] ?? $item['ID'] ?? 0;
        return sprintf(
            '<input type="checkbox" name="ids[]" value="%d" />',
            absint($id)
        );
    }

    public function get_bulk_actions(): array
    {
        return [];
    }

    protected function process_bulk_action(): void
    {
        // Subclasses override to handle bulk actions
    }

    protected function row_actions_for(array $item, array $actions): string
    {
        return $this->row_actions($actions, false);
    }
}
