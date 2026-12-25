<?php

/*
 * Times what the admin lists and the reports ask of a large shop (PLAN 738), each the median of five calls made
 * in this process as the administrator. Run by bin/load-test.
 */

$admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
wp_set_current_user((int) ($admins[0] ?? 1));

$from = gmdate('Y-m-d', time() - 29 * 86400);
$year = gmdate('Y-m-d', time() - 364 * 86400);
$to = gmdate('Y-m-d');
$routes = [
    'Orders, first page' => '/orders',
    'Orders, page 200' => '/orders?page=200',
    'Orders, page 2500' => '/orders?page=2500',
    'Orders, page 2500 by total' => '/orders?page=2500&order_by=total',
    'Orders, last page' => '/orders?page=5000',
    'Orders, searched by email' => '/orders?search=buyer17%40load.example',
    'Orders, searched by a name' => '/orders?search=lamp',
    'Orders, one status' => '/orders?status=processing',
    'Orders, of a month' => "/orders?placed_from={$from}T00:00:00Z",
    'Orders, by total' => '/orders?order_by=total',
    'Orders, to look at' => '/orders?attention=1',
    'Orders, counts of filters' => '/orders/facets',
    'An order' => '/orders/' . (int) $GLOBALS['wpdb']->get_var("SELECT MAX(id) FROM {$GLOBALS['wpdb']->prefix}orillacart_orders"),
    'Stock sheet, first page' => '/stock-sheet',
    'Customers, first page' => '/customers',
    'Customers, searched' => '/customers?search=buyer17',
    'Sales report, 30 days' => "/reports/sales?from={$from}&to={$to}",
    'Sales report, a year' => "/reports/sales?from={$year}&to={$to}",
    'Products report, 30 days' => "/reports/products?from={$from}&to={$to}",
    'Products report, a year' => "/reports/products?from={$year}&to={$to}",
    'Categories report, a year' => "/reports/categories?from={$year}&to={$to}",
    'Customers report, a year' => "/reports/customers?from={$year}&to={$to}",
    'Taxes report, a year' => "/reports/taxes?from={$year}&to={$to}",
    'Coupons report, a year' => "/reports/coupons?from={$year}&to={$to}",
    'Home' => '/home',
];
foreach ($routes as $label => $route) {
    $times = [];
    $status = 0;
    for ($run = 0; $run < 5; ++$run) {
        [$path, $query] = explode('?', $route, 2) + [1 => ''];
        $request = new WP_REST_Request('GET', '/orillacart/v1' . $path);
        parse_str($query, $arguments);
        $request->set_query_params($arguments);
        // Each call as a request of its own would find things: nothing remembered by the process before it.
        wp_cache_flush();
        $started = microtime(true);
        $status = rest_do_request($request)->get_status();
        $times[] = (microtime(true) - $started) * 1000;
    }
    sort($times);
    WP_CLI::log(sprintf('%-28s %7.0f ms  (%d)', $label, $times[2], $status));
}
