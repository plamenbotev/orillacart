<?php

declare(strict_types=1);

namespace OrillaCart\Reports\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;

/**
 * Collect both sides of a batch before touching the days. Writers take the same primary keys in the same
 * order, even when two orders swap days, or when changing a buyer's first order moves another order too.
 */
final class ReportDays
{
    // The full labels together exceed an 8 KB page's index limit. Hex keeps the separator out of each label
    // and gives the same bytes on MySQL and MariaDB. Keep the labels themselves for display and grouping.
    private const string SPLIT = "SHA2(CONCAT_WS(':', HEX(o.payment), HEX(o.country), HEX(o.shipping), HEX(o.source)), 256)";
    private const string KEY = 'currency, day, first_paid, split_key';
    private const string LABELS = 'payment, country, shipping, source';
    private const array SUMS = ['orders', 'items', 'gross', 'discount', 'shipping_total', 'tax', 'total'];
    private const int CHUNK = 500;
    private const int PAGE = 31;
    private const string RANGE = 'currency = ? AND day BETWEEN ? AND ?';

    /** @var array<int, true> Orders to include at the end, once each. */
    private array $pending = [];

    /** @var array<string, list<list<string>>> Signed contributions by the complete daily key. */
    private array $changes = [];

    public function __construct(private readonly ReportTables $tables) {}

    /**
     * Visit both indexes: a day can be missing on either side. Rebuild at most one currency and a page
     * of occupied days in a transaction, including all groups of the last day.
     *
     * @return array{currency: string, through: string}|null
     */
    public function rebuild(string $currency, string $through): ?array
    {
        $orders = $this->tables->orders();
        $daily = $this->tables->dailySales();
        $connection = $this->tables->connection();
        $limit = self::PAGE + 1;
        $rest = 'currency > ? OR (currency = ? AND day > ?)';
        $after = [$currency, $currency, $through === '' ? '1000-01-01' : $through];
        $days = $connection->fetchAllAssociative(
            "(SELECT DISTINCT currency, day FROM {$orders} WHERE counted = 1 AND ({$rest}) ORDER BY currency, day LIMIT {$limit})
             UNION
             (SELECT DISTINCT currency, day FROM {$daily} WHERE {$rest} ORDER BY currency, day LIMIT {$limit})
             ORDER BY currency, day LIMIT {$limit}",
            [...$after, ...$after],
        );
        if ($days === []) {
            return null;
        }
        $currency = $days[0]['currency'];
        $first = $last = $days[0]['day'];
        $more = false;
        foreach ($days as $index => $row) {
            if ($index === self::PAGE || $row['currency'] !== $currency) {
                $more = true;
                break;
            }
            $last = $row['day'];
        }
        if (!\is_string($currency) || !\is_string($first) || !\is_string($last)) {
            throw new \UnexpectedValueException('Missing report day.');
        }
        // Take the locks in the same order as replace(): facts before days. A concurrent projection either
        // contributes to this recount or applies its change to the corrected totals afterwards.
        $range = self::RANGE;
        $params = [$currency, $first, $last];
        $connection->fetchOne("SELECT COUNT(*) FROM {$orders} WHERE counted = 1 AND {$range} FOR UPDATE", $params);
        $connection->executeStatement("DELETE FROM {$daily} WHERE {$range}", $params);
        $connection->executeStatement(self::insert($orders, $daily, range: true), $params);

        return $more ? ['currency' => $currency, 'through' => $last] : null;
    }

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
        $this->collect($ids, true);
    }

    /** @param list<int> $ids */
    private function collect(array $ids, bool $remove): void
    {
        $totals = self::totals($this->tables->orders(), ' AND order_id IN (?)', $remove);
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            // A locking read sees the current facts, even inside a transaction with an older snapshot.
            foreach ($this->tables->connection()->fetchAllNumeric("{$totals} FOR UPDATE", [$chunk], [ArrayParameterType::INTEGER]) as $row) {
                $values = array_map(static fn(mixed $value): string => \is_scalar($value) ? (string) $value : throw new \UnexpectedValueException('Missing report total.'), $row);
                $this->changes[implode(':', \array_slice($values, 0, 4))][] = $values;
            }
        }
    }

    public function finish(): void
    {
        $this->collect(array_keys($this->pending), false);
        if ($this->changes === []) {
            return;
        }
        ksort($this->changes, \SORT_STRING);
        $daily = $this->tables->dailySales();
        $connection = $this->tables->connection();
        $columns = self::columns();
        $add = implode(', ', array_map(static fn(string $sum): string => "{$sum} = {$sum} + VALUES({$sum})", self::SUMS));
        foreach (array_chunk(array_merge(...array_values($this->changes)), self::CHUNK) as $part) {
            $row = '(' . implode(', ', array_fill(0, \count($part[0]), '?')) . ')';
            $values = implode(', ', array_fill(0, \count($part), $row));
            $connection->executeStatement(
                "INSERT INTO {$daily} ({$columns}) VALUES {$values} ON DUPLICATE KEY UPDATE {$add}",
                array_merge(...$part),
            );
        }
        // Drive the delete from the exact keys we hold. A tuple IN can scan the whole table, locking
        // unrelated groups in a different order. A group losing its last sale may have gained another.
        $key = self::KEY;
        foreach (array_chunk(array_keys($this->changes), self::CHUNK) as $keys) {
            $touched = implode(' UNION ALL ', array_fill(0, \count($keys), 'SELECT ? AS currency, ? AS day, ? AS first_paid, ? AS split_key'));
            $connection->executeStatement(
                "DELETE d FROM ({$touched}) changed STRAIGHT_JOIN {$daily} d FORCE INDEX (PRIMARY) USING ({$key}) WHERE d.orders = 0",
                array_merge(...array_map(static fn(string $group): array => explode(':', $group), $keys)),
            );
        }
    }

    private static function columns(): string
    {
        return self::KEY . ', ' . self::LABELS . ', ' . implode(', ', self::SUMS);
    }

    /** A rebuild fills a range. The load test writes its history in SQL and fills all days at once. */
    public static function insert(string $orders, string $daily, bool $range = false): string
    {
        $columns = self::columns();
        $where = $range ? ' AND ' . self::RANGE : '';

        return "INSERT INTO {$daily} ({$columns}) " . self::totals($orders, $where, false);
    }

    private static function totals(string $orders, string $where, bool $remove): string
    {
        $key = self::KEY;
        $split = self::SPLIT;
        $labels = self::LABELS;
        $sign = $remove ? '-' : '';

        return "SELECT currency, day, first_paid, {$split} AS split_key, {$labels},
                       {$sign}SUM(1) AS orders, {$sign}SUM(items) AS items, {$sign}SUM(gross) AS gross, {$sign}SUM(discount) AS discount,
                       {$sign}SUM(shipping_total) AS shipping_total, {$sign}SUM(tax) AS tax, {$sign}SUM(total) AS total
                FROM {$orders} o WHERE counted = 1{$where} GROUP BY {$key}, {$labels}";
    }
}
