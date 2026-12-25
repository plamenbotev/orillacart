<?php

declare(strict_types=1);

namespace OrillaCart\Reports\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;

/**
 * One batch's changes to the days. Take the old facts out before they go and put the new ones in once their
 * first-order marks are final, all in the transaction that replaces the facts. Even a batch spread over a year
 * reads only the orders it changes. Writers of the same day add to its locked row in the database.
 */
final class ReportDays
{
    // The full labels together exceed an 8 KB page's index limit. Hex keeps the separator out of each label
    // and gives the same bytes on MySQL and MariaDB. Keep the labels themselves for display and grouping.
    private const string SPLIT = "SHA2(CONCAT_WS(':', HEX(o.payment), HEX(o.country), HEX(o.shipping), HEX(o.source)), 256)";
    private const string KEY = 'currency, day, first_paid, split_key';
    private const string LABELS = 'payment, country, shipping, source';
    private const array SUMS = ['orders', 'items', 'gross', 'discount', 'shipping_total', 'tax', 'total'];

    /** @var array<int, true> Orders to include at the end, once each. */
    private array $pending = [];

    public function __construct(private readonly ReportTables $tables) {}

    public function include(int $id): void
    {
        $this->pending[$id] = true;
    }

    /**
     * A first order can move outside the batch. Only a row already counted in the days has to come out.
     *
     * @param list<int> $ids
     */
    public function remarking(array $ids): void
    {
        $before = [];
        foreach ($ids as $id) {
            if (!isset($this->pending[$id])) {
                $before[] = $id;
                $this->include($id);
            }
        }
        $this->remove($before);
    }

    /** @param list<int> $ids */
    public function remove(array $ids): void
    {
        $key = self::KEY;
        $split = self::SPLIT;
        $daily = $this->tables->dailySales();
        $before = self::totals($this->tables->orders(), true);
        $subtract = implode(', ', array_map(static fn(string $sum): string => "d.{$sum} = d.{$sum} - old_rows.{$sum}", self::SUMS));
        foreach (array_chunk($ids, 500) as $chunk) {
            $this->tables->connection()->executeStatement(
                "UPDATE {$daily} d JOIN ({$before}) old_rows USING ({$key}) SET {$subtract}",
                [$chunk],
                [ArrayParameterType::INTEGER],
            );
            // No empty groups in the charts, and no label left behind when the last sale is erased.
            $this->tables->connection()->executeStatement(
                "DELETE d FROM {$this->tables->orders()} o JOIN {$daily} d USING (currency, day, first_paid)
                 WHERE o.order_id IN (?) AND o.counted = 1 AND d.split_key = {$split} AND d.orders = 0",
                [$chunk],
                [ArrayParameterType::INTEGER],
            );
        }
    }

    public function finish(): void
    {
        $daily = $this->tables->dailySales();
        $insert = self::insert($this->tables->orders(), $daily, true);
        $add = implode(', ', array_map(static fn(string $sum): string => "{$sum} = {$daily}.{$sum} + incoming.{$sum}", self::SUMS));
        foreach (array_chunk(array_keys($this->pending), 500) as $ids) {
            $this->tables->connection()->executeStatement(
                "{$insert} ON DUPLICATE KEY UPDATE {$add}",
                [$ids],
                [ArrayParameterType::INTEGER],
            );
        }
    }

    /** The load test writes its history in SQL and fills all days at once. */
    public static function insert(string $orders, string $daily, bool $batch): string
    {
        $sums = implode(', ', self::SUMS);
        $key = self::KEY;
        $labels = self::LABELS;
        $totals = self::totals($orders, $batch);

        return "INSERT INTO {$daily} ({$key}, {$labels}, {$sums}) SELECT * FROM ({$totals}) incoming ORDER BY {$key}";
    }

    private static function totals(string $orders, bool $batch): string
    {
        $key = self::KEY;
        $split = self::SPLIT;
        $labels = self::LABELS;
        $only = $batch ? ' AND order_id IN (?)' : '';

        return "SELECT currency, day, first_paid, {$split} AS split_key, {$labels},
                       COUNT(*) AS orders, SUM(items) AS items, SUM(gross) AS gross, SUM(discount) AS discount,
                       SUM(shipping_total) AS shipping_total, SUM(tax) AS tax, SUM(total) AS total
                FROM {$orders} o WHERE counted = 1{$only} GROUP BY {$key}, {$labels}";
    }
}
