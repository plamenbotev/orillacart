<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Application;

/**
 * The tools a key's assistant is listed from the start, unless its owner chose otherwise: what most days ask of it.
 * Every other is found by words, as each listed one takes room in what the assistant can hold before any work is done.
 */
final class EverydayTools
{
    public const array NAMES = [
        // Orders.
        'list_orders', 'show_order', 'change_order_status', 'add_order_note', 'show_order_shipments', 'send_shipment', 'refund_worth', 'refund_order',
        // Products and their stock.
        'find_products', 'show_product', 'create_product', 'change_product_content', 'publish_product', 'save_product', 'list_categories', 'upload_image', 'show_stock', 'update_stock',
        // Customers and offers.
        'list_customers', 'show_customer', 'list_coupons', 'create_coupon',
        // The shop as a whole.
        'show_home', 'show_sales_report', 'show_products_report', 'show_readiness', 'show_settings', 'list_pages', 'show_page',
    ];
}
