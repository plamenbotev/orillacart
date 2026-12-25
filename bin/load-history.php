<?php

/*
 * Gives the load test's shop a long history (PLAN 738): the orders placed there are copied LOAD_COPIES times, each
 * copy a week apart from the next and every five weeks of other buyers, with their lines, notes, payments and the
 * reports' rows. Placing so many one by one would take hours, and what a long history slows is reading it. Run by
 * bin/load-test with HISTORY set; only for a site made to be thrown away.
 *
 *   LOAD_COPIES=49 wp eval-file bin/load-history.php
 */

global $wpdb;

if (!str_ends_with((string) wp_parse_url(home_url(), PHP_URL_HOST), 'localhost')) {
    WP_CLI::error('The load test fills only a local site.');
}

$prefix = $wpdb->prefix . 'orillacart_';
$copies = max(1, (int) (getenv('LOAD_COPIES') ?: 49));
$placed = (int) $wpdb->get_var("SELECT MAX(id) FROM {$prefix}orders");
// A copy's orders keep their order among themselves, their ids moved past every one placed.
$step = (int) (10 ** strlen((string) $placed));
if ($placed === 0) {
    WP_CLI::error('There are no orders to copy.');
}

$started = microtime(true);
foreach (['orders', 'order_lines', 'order_notes', 'payments', 'report_orders', 'report_order_lines'] as $table) {
    $columns = $wpdb->get_results("SHOW COLUMNS FROM {$prefix}{$table}");
    $names = implode(', ', array_map(static fn(object $column): string => "`{$column->Field}`", $columns));
    $order = $table === 'orders' || $table === 'report_orders';
    $id = $table === 'orders' ? 'id' : 'order_id';
    for ($copy = 1; $copy <= $copies; ++$copy) {
        // The oldest copy first, so a later order has a later number, as in a shop; five weeks share their buyers.
        $buyers = intdiv($copy, 5);
        $values = implode(', ', array_map(static fn(object $column): string => match (true) {
            $column->Field === $id => "`{$id}` + " . $copy * $step,
            $column->Field === 'id' => 'NULL',
            $column->Field === 'reference' => "CONCAT(`reference`, '-{$copy}')",
            in_array($column->Field, ['email', 'email_key', 'words'], true) => "REPLACE(`{$column->Field}`, '@', '.{$buyers}@')",
            $column->Field === 'customer_key' => "CONCAT(`customer_key`, '.{$buyers}')",
            in_array($column->Type, ['datetime', 'date'], true) => "`{$column->Field}` - INTERVAL " . ($copies - $copy + 1) * 7 . ' DAY',
            default => "`{$column->Field}`",
        }, $columns));
        $wpdb->query("INSERT INTO {$prefix}{$table} ({$names}) SELECT {$values} FROM {$prefix}{$table} WHERE `{$id}` <= {$placed}");
        if ($wpdb->last_error !== '') {
            WP_CLI::error($wpdb->last_error);
        }
    }
}

// The copies are a shop's past: of ten, seven completed, one shipped and one in work, all paid an hour after they
// were placed, and one cancelled. The orders placed stay as they are, waiting.
$status = static fn(string $id): string => "ELT({$id} MOD 10 + 1, 'cancelled', 'processing', 'shipped', 'completed', 'completed', 'completed', 'completed', 'completed', 'completed', 'completed')";
$paid = static fn(string $id): string => "{$id} MOD 10 > 0";
$wpdb->query("UPDATE {$prefix}orders SET status = {$status('id')}, paid_at = IF({$paid('id')}, placed_at + INTERVAL 1 HOUR, NULL), paid_amount = IF({$paid('id')}, total, NULL), fulfilled_at = IF(id MOD 10 > 1, placed_at + INTERVAL 2 DAY, NULL) WHERE id > {$placed}");
$wpdb->query("UPDATE {$prefix}payments SET status = IF({$paid('order_id')}, 'completed', 'cancelled'), settled_at = IF({$paid('order_id')}, created_at + INTERVAL 1 HOUR, NULL) WHERE order_id > {$placed}");
$wpdb->query("UPDATE {$prefix}report_orders SET status = {$status('order_id')}, counted = {$paid('order_id')} WHERE order_id > {$placed}");
$wpdb->query("UPDATE {$prefix}report_order_lines SET counted = {$paid('order_id')} WHERE order_id > {$placed}");

// The copies went straight to the facts, past the store that marks first orders and keeps the days.
$orders = $prefix . 'report_orders';
$days = $prefix . 'report_daily_sales';
foreach ([
    "UPDATE {$orders} o JOIN (
        SELECT order_id, ROW_NUMBER() OVER (PARTITION BY customer_key ORDER BY placed_at, order_id) AS position_in_history
        FROM {$orders} WHERE counted = 1
    ) ranked USING (order_id) SET o.first_paid = (ranked.position_in_history = 1)",
    "DELETE FROM {$days}",
    \OrillaCart\Reports\Infrastructure\Doctrine\ReportDays::insert($orders, $days, false),
] as $statement) {
    if ($wpdb->query($statement) === false) {
        WP_CLI::error($wpdb->last_error);
    }
}
foreach (['orders', 'order_lines', 'order_notes', 'payments', 'report_orders', 'report_order_lines', 'report_daily_sales'] as $table) {
    $wpdb->get_results("ANALYZE TABLE {$prefix}{$table}");
}

WP_CLI::success(sprintf(
    '%d orders over %d weeks, in %d s.',
    (int) $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}orders"),
    $copies + 1,
    (int) (microtime(true) - $started),
));
