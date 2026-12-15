<?php

/*
 * Times what the admin lists and the reports ask of a large shop (PLAN 738), each the median of five calls made
 * in this process as the administrator. Run by bin/load-test.
 */

$admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
wp_set_current_user((int) ($admins[0] ?? 1));

$from = gmdate('Y-m-d', time() - 29 * 86400);
$to = gmdate('Y-m-d');
$routes = [
    'Orders, first page' => '/orders',
    'Orders, page 200' => '/orders?page=200',
    'Orders, searched by email' => '/orders?search=buyer17%40load.example',
    'Stock sheet, first page' => '/stock-sheet',
    'Orders, counts of filters' => '/orders/facets',
    'Customers, first page' => '/customers',
    'Sales report, 30 days' => "/reports/sales?from={$from}&to={$to}",
    'Products report, 30 days' => "/reports/products?from={$from}&to={$to}",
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
        $started = microtime(true);
        $status = rest_do_request($request)->get_status();
        $times[] = (microtime(true) - $started) * 1000;
    }
    sort($times);
    WP_CLI::log(sprintf('%-28s %7.0f ms  (%d)', $label, $times[2], $status));
}
