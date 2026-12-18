<?php

declare(strict_types=1);

namespace OrillaCart\Reports\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Reports\Application\Dto\SalesTotals;
use OrillaCart\Reports\Application\ReportQueries;
use OrillaCart\Reports\Domain\Interval;
use OrillaCart\Reports\Domain\Period;
use OrillaCart\Shared\Domain\Money;

/**
 * The reports' SQL, on the facts tables alone: each query reads one table by its (counted, currency, day) index,
 * and names products and categories from WordPress last, for the rows it returns.
 */
final readonly class DbalReportQueries implements ReportQueries
{
    /** An amount of an order's currency, in the shop's where the order kept its exchange rate. */
    private const string RATED = 'CASE WHEN o.exchange_rate > 0 THEN (%1$s) / o.exchange_rate ELSE %1$s END';

    private const string DAY = 'Y-m-d';
    private const array DIMENSIONS = ['payment', 'country', 'shipping', 'source'];

    public function __construct(private ReportTables $tables) {}

    public function totals(Period $period, string $currency): SalesTotals
    {
        $orders = $this->tables->orders();
        $row = $this->tables->connection()->fetchAssociative(
            "SELECT COUNT(*) AS orders, COALESCE(SUM(o.items), 0) AS items, COALESCE(SUM(o.gross), 0) AS gross,
                    COALESCE(SUM(o.discount), 0) AS discounts, COALESCE(SUM(o.shipping_total), 0) AS shipping,
                    COALESCE(SUM(o.tax), 0) AS taxes, COALESCE(SUM(o.total), 0) AS total,
                    COUNT(DISTINCT o.customer_key) AS customers, COALESCE(SUM({$this->isFirst('o')}), 0) AS new_customers
             FROM {$orders} o
             WHERE o.counted = 1 AND o.currency = ? AND o.day BETWEEN ? AND ?",
            [$currency, ...$this->days($period)],
        );
        $row = $row === false ? [] : $row;
        [$refunds, $refundedItems] = $this->refunds($period, $currency);

        return new SalesTotals(
            self::int($row['orders'] ?? 0),
            self::int($row['items'] ?? 0),
            self::money($row['gross'] ?? 0),
            self::money($row['discounts'] ?? 0),
            $refunds,
            self::money($row['shipping'] ?? 0),
            self::money($row['taxes'] ?? 0),
            self::money($row['total'] ?? 0),
            self::int($row['customers'] ?? 0),
            self::int($row['new_customers'] ?? 0),
            $refundedItems,
        );
    }

    public function series(Period $period, Interval $interval, string $currency): array
    {
        $series = [];
        foreach ($this->tables->connection()->fetchAllAssociative(
            "SELECT {$this->bucket($interval, 'o.day')} AS bucket, COUNT(*) AS orders, SUM(o.gross) AS gross, SUM(o.discount) AS discounts, SUM(o.total) AS total
             FROM {$this->tables->orders()} o
             WHERE o.counted = 1 AND o.currency = ? AND o.day BETWEEN ? AND ?
             GROUP BY bucket",
            [$currency, ...$this->days($period)],
        ) as $row) {
            $series[self::string($row['bucket'])] = ['orders' => self::int($row['orders']), 'gross' => self::money($row['gross']), 'discounts' => self::money($row['discounts']), 'total' => self::money($row['total']), 'refunds' => '0', 'refunded_items' => '0'];
        }
        foreach ($this->tables->connection()->fetchAllAssociative(
            "SELECT {$this->bucket($interval, 'r.day')} AS bucket, SUM(r.amount) AS refunds, SUM(r.items) AS refunded_items
             FROM {$this->tables->refunds()} r
             WHERE r.currency = ? AND r.day BETWEEN ? AND ?
             GROUP BY bucket",
            [$currency, ...$this->days($period)],
        ) as $row) {
            $bucket = self::string($row['bucket']);
            $series[$bucket] = ['refunds' => self::money($row['refunds']), 'refunded_items' => self::money($row['refunded_items'])] + ($series[$bucket] ?? ['orders' => 0, 'gross' => '0', 'discounts' => '0', 'total' => '0']);
        }
        ksort($series);

        return $series;
    }

    public function breakdowns(Period $period, string $currency, int $limit): array
    {
        // One reading of the period's orders for the four: each asked alone read them all again.
        $rows = $this->tables->connection()->fetchAllAssociative(
            "SELECT o.payment, o.country, o.shipping, o.source, COUNT(*) AS orders, SUM(o.total) AS total
             FROM {$this->tables->orders()} o
             WHERE o.counted = 1 AND o.currency = ? AND o.day BETWEEN ? AND ?
             GROUP BY o.payment, o.country, o.shipping, o.source",
            [$currency, ...$this->days($period)],
        );
        $by = [];
        foreach (self::DIMENSIONS as $dimension) {
            $found = [];
            foreach ($rows as $row) {
                $key = self::string($row[$dimension]);
                $found[$key] = ['orders' => ($found[$key]['orders'] ?? 0) + self::int($row['orders']), 'total' => ($found[$key]['total'] ?? Money::zero())->add(Money::of(self::money($row['total'])))];
            }
            uksort($found, static fn(int|string $a, int|string $b): int => [$found[$b]['total']->compare($found[$a]['total']), (string) $a] <=> [0, (string) $b]);
            $by[$dimension] = array_map(
                static fn(string $key): array => ['key' => $key, 'orders' => $found[$key]['orders'], 'total' => (string) $found[$key]['total']],
                \array_slice(array_map(strval(...), array_keys($found)), 0, max(1, $limit)),
            );
        }

        return $by;
    }

    public function products(Period $period, string $currency, string $sort, int $limit, ?array $only = null): array
    {
        if ($only === []) {
            return [];
        }
        $order = $sort === 'quantity' ? 'quantity DESC, net DESC' : 'net DESC, quantity DESC';
        $filter = $only === null ? '' : ' AND l.product_id IN (' . implode(', ', array_fill(0, \count($only), '?')) . ')';
        $rows = $this->tables->connection()->fetchAllAssociative(
            "SELECT l.product_id, SUM(CASE WHEN l.given = 0 THEN l.quantity ELSE 0 END) AS quantity, SUM(CASE WHEN l.given = 1 THEN l.quantity ELSE 0 END) AS given, SUM(l.net - l.refunded) AS net, COUNT(DISTINCT l.order_id) AS orders
             FROM {$this->tables->lines()} l
             WHERE l.counted = 1 AND l.currency = ? AND l.day BETWEEN ? AND ?{$filter}
             GROUP BY l.product_id
             ORDER BY {$order}, l.product_id
             LIMIT " . max(1, $limit),
            [$currency, ...$this->days($period), ...($only ?? [])],
        );
        $ids = array_map(static fn(array $row): int => self::int($row['product_id']), $rows);
        $names = $this->postTitles($ids);
        // A product deleted since keeps the name its last line had; asked only of those, as a name of every line
        // read slowed the whole report.
        $names += $this->lineNames(array_values(array_diff($ids, array_keys($names))));

        return array_map(static fn(array $row): array => [
            'product_id' => self::int($row['product_id']),
            'name' => $names[self::int($row['product_id'])] ?? '',
            'quantity' => self::int($row['quantity']),
            'given' => self::int($row['given']),
            'net' => self::money($row['net']),
            'orders' => self::int($row['orders']),
        ], $rows);
    }

    public function categories(Period $period, string $currency, int $limit, ?array $only = null): array
    {
        if ($only === []) {
            return [];
        }
        $filter = $only === null ? '' : ' AND tt.term_id IN (' . implode(', ', array_fill(0, \count($only), '?')) . ')';
        // The lines are summed by product and order before their categories are looked up, and the ten categories
        // named last: joined line by line to WordPress's tables, a year of a large shop took twice as long.
        $rows = $this->tables->connection()->fetchAllAssociative(
            "SELECT tt.term_id AS category_id, SUM(x.quantity) AS quantity, SUM(x.net) AS net, COUNT(DISTINCT x.order_id) AS orders
             FROM (
                 SELECT l.product_id, l.order_id, SUM(CASE WHEN l.given = 0 THEN l.quantity ELSE 0 END) AS quantity, SUM(l.net - l.refunded) AS net
                 FROM {$this->tables->lines()} l
                 WHERE l.counted = 1 AND l.currency = ? AND l.day BETWEEN ? AND ?
                 GROUP BY l.product_id, l.order_id
             ) x
             JOIN {$this->tables->wordpress('term_relationships')} tr ON tr.object_id = x.product_id
             JOIN {$this->tables->wordpress('term_taxonomy')} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = ?{$filter}
             GROUP BY tt.term_id
             ORDER BY net DESC, tt.term_id
             LIMIT " . max(1, $limit),
            [$currency, ...$this->days($period), ProductCategoryTaxonomy::NAME, ...($only ?? [])],
        );
        $names = $this->termNames(array_map(static fn(array $row): int => self::int($row['category_id']), $rows));

        return array_map(static fn(array $row): array => [
            'category_id' => self::int($row['category_id']),
            'name' => $names[self::int($row['category_id'])] ?? '',
            'quantity' => self::int($row['quantity']),
            'net' => self::money($row['net']),
            'orders' => self::int($row['orders']),
        ], $rows);
    }

    public function coupons(Period $period, string $currency, int $limit, ?array $only = null): array
    {
        if ($only === []) {
            return [];
        }
        $filter = $only === null ? '' : ' AND c.code IN (' . implode(', ', array_fill(0, \count($only), '?')) . ')';

        return array_map(static fn(array $row): array => [
            'code' => self::string($row['code']),
            'orders' => self::int($row['orders']),
            'amount' => self::money($row['amount']),
        ], $this->tables->connection()->fetchAllAssociative(
            "SELECT c.code, COUNT(DISTINCT c.order_id) AS orders, SUM(c.amount) AS amount
             FROM {$this->tables->coupons()} c
             WHERE c.counted = 1 AND c.currency = ? AND c.day BETWEEN ? AND ?{$filter}
             GROUP BY c.code
             ORDER BY amount DESC, c.code
             LIMIT " . max(1, $limit),
            [$currency, ...$this->days($period), ...($only ?? [])],
        ));
    }

    public function customerSeries(Period $period, Interval $interval, string $currency): array
    {
        $series = [];
        // Grouped where an order is told new or returning, so each is told once: summed four ways over a query
        // within, the database asked it of every order four times.
        foreach ($this->tables->connection()->fetchAllAssociative(
            "SELECT {$this->bucket($interval, 'o.day')} AS bucket, {$this->isFirst('o')} AS first, COUNT(*) AS orders, SUM(o.total) AS total
             FROM {$this->tables->orders()} o
             WHERE o.counted = 1 AND o.currency = ? AND o.day BETWEEN ? AND ?
             GROUP BY bucket, first",
            [$currency, ...$this->days($period)],
        ) as $row) {
            $bucket = self::string($row['bucket']);
            $series[$bucket] ??= ['new' => 0, 'returning' => 0, 'new_total' => '0', 'returning_total' => '0'];
            if (self::int($row['first']) === 1) {
                $series[$bucket]['new'] = self::int($row['orders']);
                $series[$bucket]['new_total'] = self::money($row['total']);
            } else {
                $series[$bucket]['returning'] = self::int($row['orders']);
                $series[$bucket]['returning_total'] = self::money($row['total']);
            }
        }
        ksort($series);

        return $series;
    }

    public function topCustomers(Period $period, string $currency, int $limit): array
    {
        $connection = $this->tables->connection();
        $where = 'o.counted = 1 AND o.currency = ? AND o.day BETWEEN ? AND ?';
        $rows = $connection->fetchAllAssociative(
            "SELECT o.customer_key, COUNT(*) AS orders, SUM(o.total) AS total
             FROM {$this->tables->orders()} o
             WHERE {$where}
             GROUP BY o.customer_key
             ORDER BY total DESC, o.customer_key
             LIMIT " . max(1, $limit),
            [$currency, ...$this->days($period)],
        );
        // Who the few are is asked last, of their own orders: a name carried for every customer of the period
        // nearly doubled the time of a year in a large shop.
        $who = [];
        if ($rows !== []) {
            foreach ($connection->fetchAllAssociative(
                "SELECT o.customer_key, MAX(o.customer_id) AS customer_id, MAX(o.customer_name) AS name
                 FROM {$this->tables->orders()} o
                 WHERE o.customer_key IN (?) AND {$where}
                 GROUP BY o.customer_key",
                [array_map(static fn(array $row): string => self::string($row['customer_key']), $rows), $currency, ...$this->days($period)],
                [ArrayParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::STRING],
            ) as $row) {
                $who[self::string($row['customer_key'])] = $row;
            }
        }

        return array_map(static fn(array $row): array => [
            'customer_id' => ($id = $who[self::string($row['customer_key'])]['customer_id'] ?? null) === null ? null : self::int($id),
            'name' => self::string($who[self::string($row['customer_key'])]['name'] ?? ''),
            'orders' => self::int($row['orders']),
            'total' => self::money($row['total']),
        ], $rows);
    }

    public function currencies(Period $period): array
    {
        // Each currency is asked for alone: the index gives the next one, and whether it has a paid order in the
        // period, where DISTINCT read every paid order the shop ever had, for one day's as for a year's.
        $connection = $this->tables->connection();
        $found = [];
        $after = '';
        while (true) {
            $next = $connection->fetchOne("SELECT MIN(o.currency) FROM {$this->tables->orders()} o WHERE o.counted = 1 AND o.currency > ?", [$after]);
            if (!\is_string($next) || $next === '') {
                return $found;
            }
            if ($connection->fetchOne("SELECT 1 FROM {$this->tables->orders()} o WHERE o.counted = 1 AND o.currency = ? AND o.day BETWEEN ? AND ? LIMIT 1", [$next, ...$this->days($period)]) !== false) {
                $found[] = $next;
            }
            $after = $next;
        }
    }

    /** @return array{string, string} the money given back with its tax, and the items' share of it before tax */
    private function refunds(Period $period, string $currency): array
    {
        $row = $this->tables->connection()->fetchAssociative(
            "SELECT COALESCE(SUM(r.amount), 0) AS amount, COALESCE(SUM(r.items), 0) AS items FROM {$this->tables->refunds()} r WHERE r.currency = ? AND r.day BETWEEN ? AND ?",
            [$currency, ...$this->days($period)],
        );

        $row = $row === false ? [] : $row;

        return [self::money($row['amount'] ?? 0), self::money($row['items'] ?? 0)];
    }

    /**
     * 1 for an order that is its customer's first paid one, else 0. The first is the one the
     * (customer_key, counted, placed_at) index starts the customer's paid orders with: one entry of it is read for
     * an order, whichever of the customer's many it is, and no order's row. The ORDER BY names the index's columns
     * from the first: MySQL 8.4 otherwise read every entry of the customer for each order (3 000 for one with
     * 3 000 orders, review OC-007), where MariaDB read one.
     */
    private function isFirst(string $alias): string
    {
        return "(CASE WHEN {$alias}.order_id = (
                    SELECT earliest.order_id FROM {$this->tables->orders()} earliest
                    WHERE earliest.customer_key = {$alias}.customer_key AND earliest.counted = 1
                    ORDER BY earliest.customer_key, earliest.counted, earliest.placed_at, earliest.order_id LIMIT 1
                ) THEN 1 ELSE 0 END)";
    }

    /** The first day of the group a day is in, as Y-m-d; weeks start on Monday. */
    private function bucket(Interval $interval, string $column): string
    {
        return match ($interval) {
            Interval::Day => "DATE_FORMAT({$column}, '%Y-%m-%d')",
            Interval::Week => "DATE_FORMAT(DATE_SUB({$column}, INTERVAL WEEKDAY({$column}) DAY), '%Y-%m-%d')",
            Interval::Month => "DATE_FORMAT({$column}, '%Y-%m-01')",
        };
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, string>
     */
    private function postTitles(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $titles = [];
        foreach ($this->tables->connection()->fetchAllAssociative(
            "SELECT ID, post_title FROM {$this->tables->wordpress('posts')} WHERE ID IN (" . implode(', ', array_fill(0, \count($ids), '?')) . ')',
            $ids,
        ) as $row) {
            $titles[self::int($row['ID'])] = self::string($row['post_title']);
        }

        return $titles;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, string> the name a line of each product had
     */
    private function lineNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $names = [];
        foreach ($this->tables->connection()->fetchAllAssociative(
            "SELECT l.product_id, MAX(l.name) AS name FROM {$this->tables->lines()} l WHERE l.product_id IN (" . implode(', ', array_fill(0, \count($ids), '?')) . ') GROUP BY l.product_id',
            $ids,
        ) as $row) {
            $names[self::int($row['product_id'])] = self::string($row['name']);
        }

        return $names;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, string>
     */
    private function termNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $names = [];
        foreach ($this->tables->connection()->fetchAllAssociative(
            "SELECT term_id, name FROM {$this->tables->wordpress('terms')} WHERE term_id IN (" . implode(', ', array_fill(0, \count($ids), '?')) . ')',
            $ids,
        ) as $row) {
            $names[self::int($row['term_id'])] = self::string($row['name']);
        }

        return $names;
    }

    public function taxes(Period $period, string $currency): array
    {
        return array_map(static fn(array $row): array => [
            'country' => self::string($row['country']),
            'region' => $row['region'] === null ? null : self::string($row['region']),
            'level' => self::string($row['level']),
            'code' => self::string($row['code']),
            'jurisdiction' => self::string($row['jurisdiction']),
            'percent' => self::money($row['percent']),
            'orders' => self::int($row['orders']),
            'taxable' => self::money($row['taxable']),
            'exempt' => self::money($row['exempt']),
            'tax' => self::money($row['tax']),
            'refunded' => self::money($row['refunded']),
        ], $this->tables->connection()->fetchAllAssociative(
            // A refund's rows count on its own day, not as an order of that period: the tax it gave back, and the base
            // it lowered by what it refunded.
            "SELECT t.country, t.region, t.level, t.code, MAX(t.jurisdiction) AS jurisdiction, t.percent, COUNT(DISTINCT CASE WHEN t.taxable > 0 OR t.amount <> 0 THEN t.order_id END) AS orders,
                    SUM(CASE WHEN t.exempt = 1 THEN 0 ELSE t.taxable END) AS taxable, SUM(CASE WHEN t.exempt = 1 THEN t.taxable ELSE 0 END) AS exempt,
                    SUM(t.amount) AS tax, SUM(t.refunded) AS refunded
             FROM {$this->tables->taxes()} t
             WHERE t.counted = 1 AND t.currency = ? AND t.day BETWEEN ? AND ?
             GROUP BY t.country, t.region, t.level, t.code, t.percent
             ORDER BY t.country, t.region, FIELD(t.level, 'country', 'region', 'local'), t.code, t.percent",
            [$currency, ...$this->days($period)],
        ));
    }

    public function stateSales(Period $period, string $country): array
    {
        return array_map(static fn(array $row): array => [
            'currency' => self::string($row['currency']),
            'state' => self::string($row['region']),
            'sales' => self::money($row['sales']),
            'orders' => self::int($row['orders']),
            'rated' => self::int($row['rated']) === 1,
        ], $this->tables->connection()->fetchAllAssociative(
            "SELECT x.currency, x.region, SUM(x.orders) AS orders, ROUND(SUM(x.sales), 4) AS sales, x.rated
             FROM ({$this->salesAndRefunds('o.counted = 1 AND o.country = ? AND o.region IS NOT NULL', 'o.region')}) x
             GROUP BY x.currency, x.region, x.rated
             ORDER BY x.region, x.currency",
            [$country, ...$this->days($period), $country, ...$this->days($period)],
        ));
    }

    public function consumerSales(Period $period, array $countries): array
    {
        if ($countries === []) {
            return [];
        }

        return array_map(static fn(array $row): array => [
            'currency' => self::string($row['currency']),
            'country' => self::string($row['region']),
            'sales' => self::money($row['sales']),
            'orders' => self::int($row['orders']),
            'rated' => self::int($row['rated']) === 1,
        ], $this->tables->connection()->fetchAllAssociative(
            "SELECT x.currency, x.region, SUM(x.orders) AS orders, ROUND(SUM(x.sales), 4) AS sales, x.rated
             FROM ({$this->salesAndRefunds('o.counted = 1 AND o.reverse_charge = 0 AND o.country IN (?)', 'o.country')}) x
             GROUP BY x.currency, x.region, x.rated
             ORDER BY x.region, x.currency",
            [$countries, ...$this->days($period), $countries, ...$this->days($period)],
            [ArrayParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ArrayParameterType::STRING, ParameterType::STRING, ParameterType::STRING],
        ));
    }

    /**
     * The orders the condition picks that count in the period, before tax, and less what refunds of them gave back
     * before tax in the period, each on its own day: rows of currency, region (the place grouped by), orders, sales
     * and rated. Its parameters: the condition's, the period's two days, then both again.
     */
    private function salesAndRefunds(string $condition, string $place): string
    {
        $sales = \sprintf(self::RATED, 'o.total - o.tax');
        $refunded = \sprintf(self::RATED, 'r.amount - r.tax');

        return "SELECT o.currency, {$place} AS region, 1 AS orders, {$sales} AS sales, o.exchange_rate IS NOT NULL AS rated
                FROM {$this->tables->orders()} o
                WHERE {$condition} AND o.day BETWEEN ? AND ?
                UNION ALL
                SELECT o.currency, {$place} AS region, 0 AS orders, -({$refunded}) AS sales, o.exchange_rate IS NOT NULL AS rated
                FROM {$this->tables->refunds()} r
                JOIN {$this->tables->orders()} o ON o.order_id = r.order_id
                WHERE {$condition} AND r.day BETWEEN ? AND ?";
    }

    /** @return array{string, string} */
    private function days(Period $period): array
    {
        return [$period->from->format(self::DAY), $period->to->format(self::DAY)];
    }

    private static function money(mixed $value): string
    {
        return (string) Money::of(is_numeric($value) ? (string) $value : '0');
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
