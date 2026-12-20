<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Reports\Application\ReportStore;
use OrillaCart\Reports\Infrastructure\Doctrine\DbalReportStore;
use OrillaCart\Reports\Infrastructure\Doctrine\ReportTables;
use OrillaCart\Tests\Fixtures\Reports\ReportStoreContract;

/** The reports' facts in MySQL, to the same contract as the tests' (InMemoryReportStoreTest). */
final class DbalReportStoreTest extends ReportStoreContract
{
    use ContractInMySql;

    protected function tearDown(): void
    {
        foreach (['report_order_lines', 'report_order_coupons', 'report_refunds', 'report_order_taxes', 'report_orders'] as $table) {
            foreach ($this->contractOrders as $order) {
                $this->deleteOwn($table, 'order_id = %d', $order);
            }
        }
        $this->deleteOrders();
    }

    protected function store(): ReportStore
    {
        return new DbalReportStore(new ReportTables($this->entities()), $this->transactions());
    }

    protected function orderId(int $which): int
    {
        return $this->order($which);
    }

    protected function kept(int $orderId): ?array
    {
        $tables = new ReportTables($this->entities());
        $connection = $tables->connection();
        $order = $connection->fetchAssociative("SELECT order_id, day, placed_at, counted, status, currency, customer_key, customer_id, customer_name, country, payment, shipping, items, gross, discount, shipping_total, tax, total, region, reverse_charge, exchange_rate, source FROM {$tables->orders()} WHERE order_id = ?", [$orderId]);
        if ($order === false) {
            return null;
        }
        $int = static fn(mixed $value): ?int => is_numeric($value) ? (int) $value : null;
        $text = static fn(mixed $value): ?string => $value === null ? null : (\is_scalar($value) ? (string) $value : '');

        return [
            'order' => [$int($order['order_id']), $text($order['day']), $text($order['placed_at']), $int($order['counted']), $text($order['status']), $text($order['currency']), $text($order['customer_key']), $int($order['customer_id']), $text($order['customer_name']), $text($order['country']), $text($order['payment']), $text($order['shipping']), $int($order['items']), self::money($order['gross']), self::money($order['discount']), self::money($order['shipping_total']), self::money($order['tax']), self::money($order['total']), $text($order['region']), $int($order['reverse_charge']), $text($order['exchange_rate']), $text($order['source'])],
            'lines' => array_map(static fn(array $line): array => [$int($line['product_id']), $int($line['variation_id']), $text($line['name']), $int($line['quantity']), self::money($line['net']), self::money($line['refunded']), $int($line['given'])], $connection->fetchAllAssociative("SELECT product_id, variation_id, name, quantity, net, refunded, given FROM {$tables->lines()} WHERE order_id = ? ORDER BY product_id", [$orderId])),
            'coupons' => array_map(static fn(array $coupon): array => [(string) $text($coupon['code']), self::money($coupon['amount'])], $connection->fetchAllAssociative("SELECT code, amount FROM {$tables->coupons()} WHERE order_id = ?", [$orderId])),
            'refunds' => array_map(static fn(array $refund): array => [(int) $int($refund['refund_id']), self::money($refund['amount']), self::money($refund['tax']), self::money($refund['items'])], $connection->fetchAllAssociative("SELECT refund_id, amount, tax, items FROM {$tables->refunds()} WHERE order_id = ?", [$orderId])),
            'taxes' => array_map(static fn(array $tax): array => [(string) $text($tax['code']), self::money($tax['amount'])], $connection->fetchAllAssociative("SELECT code, amount FROM {$tables->taxes()} WHERE order_id = ?", [$orderId])),
        ];
    }
}
