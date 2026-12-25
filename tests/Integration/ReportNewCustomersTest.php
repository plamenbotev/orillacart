<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Reports\Domain\Interval;
use OrillaCart\Reports\Domain\OrderFacts;
use OrillaCart\Reports\Domain\Period;
use OrillaCart\Reports\Domain\SoldOrder;
use OrillaCart\Reports\Infrastructure\Doctrine\DbalReportQueries;
use OrillaCart\Reports\Infrastructure\Doctrine\DbalReportStore;
use OrillaCart\Reports\Infrastructure\Doctrine\ReportTables;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * New customers told from returning ones by the mark the store keeps of each customer's first paid order
 * (PLAN 1034): the reports give what they gave when they compared every order with the customer's others, however
 * the orders change after they are written, and two workers writing one customer's orders at once leave one mark.
 */
final class ReportNewCustomersTest extends RestTestCase
{
    /** Order ids no test site uses. */
    private const int FIRST_ID = 7100000;
    private const int ORDERS = 400;

    private DbalReportStore $store;
    private DbalReportQueries $queries;
    private ReportTables $tables;

    protected function setUp(): void
    {
        parent::setUp();
        $entityManager = new EntityManagerFactory(DatabaseConfig::fromWordPress(), SiteContext::now())->create();
        $this->tables = new ReportTables($entityManager);
        $this->store = new DbalReportStore($this->tables, new DoctrineTransactions($entityManager, new AfterCommit()));
        $this->queries = new DbalReportQueries($this->tables);
        $this->forget();
    }

    protected function tearDown(): void
    {
        $this->forget();
        parent::tearDown();
    }

    public function testNewCustomersAreTheSameAsComparingEachOrderWithTheCustomersOthers(): void
    {
        // A year of orders of 30 customers and 20 guests by their email, some unpaid, some in another currency,
        // some of one customer placed on the same second; written in batches, as the projection writes them.
        mt_srand(1034);
        $orders = [];
        for ($n = 0; $n < self::ORDERS; ++$n) {
            $id = self::FIRST_ID + $n;
            $who = mt_rand(0, 49);
            $key = $who < 30 ? 'c' . (91000 + $who) : 'e' . substr(hash('sha256', "guest{$who}"), 0, 32);
            $placed = new \DateTimeImmutable('2033-01-01 00:00:00', new \DateTimeZone('UTC'))->modify('+' . mt_rand(0, 364 * 86400) . ' seconds');
            $orders[$id] = [$placed, $key, mt_rand(1, 100) > 15, mt_rand(1, 10) === 1 ? 'USD' : 'EUR'];
        }
        // Ties: the next orders of three customers placed on the second of one of theirs, with a higher number.
        foreach ([[self::FIRST_ID + 10, self::FIRST_ID + 300], [self::FIRST_ID + 20, self::FIRST_ID + 250], [self::FIRST_ID + 30, self::FIRST_ID + 399]] as [$one, $other]) {
            [$placed, $key, , $currency] = $orders[$one];
            $orders[$other] = [$placed, $key, true, 'EUR'];
            $orders[$one] = [$placed, $key, true, $currency];
        }
        foreach (array_chunk(array_keys($orders), 70) as $batch) {
            $this->write($batch, $orders);
        }
        $this->assertSameAsBefore('written');

        // Unpaid now (cancelled before it was paid) and paid now, the first ones of customers among them.
        $firsts = $this->firstOrders($orders);
        foreach (\array_slice($firsts, 0, 6) as $id) {
            $orders[$id] = [$orders[$id][0], $orders[$id][1], false, $orders[$id][3]];
        }
        foreach ($orders as $id => [$placed, $key, $paid, $currency]) {
            if (!$paid && $id % 3 === 0) {
                $orders[$id] = [$placed, $key, true, $currency];
            }
        }
        $this->write(array_merge(\array_slice($firsts, 0, 6), array_keys(array_filter($orders, static fn(array $order, int $id): bool => $id % 3 === 0, \ARRAY_FILTER_USE_BOTH))), $orders);
        $this->assertSameAsBefore('cancelled and paid');

        // A customer erased: each of their orders is a customer of its own.
        $erased = array_keys(array_filter($orders, static fn(array $order): bool => $order[1] === 'c91003'));
        self::assertNotSame([], $erased);
        foreach ($erased as $id) {
            $orders[$id] = [$orders[$id][0], 'o' . $id, $orders[$id][2], $orders[$id][3]];
        }
        $this->write($erased, $orders);
        $this->assertSameAsBefore('erased');

        // Marked a test order, or deleted: the reports keep nothing of it, the first orders of customers among them.
        $gone = array_merge(\array_slice($this->firstOrders($orders), 0, 5), [self::FIRST_ID + 5, self::FIRST_ID + 6]);
        $this->store->replace($gone, []);
        foreach ($gone as $id) {
            unset($orders[$id]);
        }
        $this->assertSameAsBefore('gone');

        // An order moved to another customer, written with others of both.
        $moved = self::FIRST_ID + 7;
        $orders[$moved] = [$orders[$moved][0], 'c91001', $orders[$moved][2], $orders[$moved][3]];
        $this->write(array_merge([$moved], \array_slice(array_keys(array_filter($orders, static fn(array $order): bool => \in_array($order[1], ['c91001', 'c91002'], true))), 0, 5)), $orders);
        $this->assertSameAsBefore('moved');
    }

    public function testRecountContinuesPastTheFirstPageAndRemovesADayWithNoFacts(): void
    {
        $orders = [];
        $start = new \DateTimeImmutable('2034-01-01');
        for ($i = 0; $i < 32; ++$i) {
            $orders[self::FIRST_ID + $i] = [$start->modify("+{$i} days"), 'c91099', true, 'EUR'];
        }
        $this->write(array_keys($orders), $orders);
        $table = $this->tables->dailySales();
        $this->tables->connection()->executeStatement("UPDATE {$table} SET day = '2034-02-02' WHERE currency = 'EUR' AND day = '2034-02-01'");
        $cursor = $this->store->rebuildDays();
        self::assertNotNull($cursor);
        while ($cursor !== null) {
            $next = $this->store->rebuildDays($cursor['currency'], $cursor['through']);
            if ($next !== null) {
                self::assertGreaterThan([$cursor['currency'], $cursor['through']], [$next['currency'], $next['through']]);
            }
            $cursor = $next;
        }
        $period = new Period($start, new \DateTimeImmutable('2034-02-02'));
        $series = $this->queries->series($period, Interval::Day, 'EUR');
        self::assertCount(32, $series);
        self::assertSame('2034-02-01', array_key_last($series));
        self::assertSame(32, $this->queries->totals($period, 'EUR')->orders);
    }

    public function testWorkersMovingSalesInOppositeDirectionsTakeTheDaysInOneOrder(): void
    {
        // Disjoint orders and customers. Only the two daily groups are shared, each kept by another sale.
        $one = '2034-03-01 10:00:00';
        $two = '2034-03-02 10:00:00';
        $left = $right = $orders = [];
        for ($i = 0; $i < 42; ++$i) {
            $id = self::FIRST_ID + $i;
            $buyer = 'c' . $id;
            $placed = new \DateTimeImmutable($i < 21 ? $one : $two);
            $orders[$id] = [$placed, $buyer, true, 'EUR'];
            if ($i < 20) {
                $left[] = [$id, $two, $buyer, true];
            } elseif ($i > 21) {
                $right[] = [$id, $one, $buyer, $i !== 41];
            }
        }
        $this->write(array_keys($orders), $orders);
        $answers = AtOnce::together(AtOnce::facts($left), AtOnce::facts($right));
        self::assertSame([200, 200], array_column($answers, 'status'), (string) json_encode($answers));
        $period = new Period(new \DateTimeImmutable($one), new \DateTimeImmutable($two));
        $series = $this->queries->series($period, Interval::Day, 'EUR');
        self::assertSame([20, 21], array_column($series, 'orders'));
        self::assertSame(['200', '210'], array_column($series, 'gross'));
    }

    #[TestWith(['c91099', 1])]
    #[TestWith(['c91100', 2])]
    public function testTwoWorkersWritingTheSameDayKeepBothOrdersAndOneFirstPerCustomer(string $other, int $customers): void
    {
        $orders = [
            [self::FIRST_ID, '2034-03-01 10:00:00', 'c91099', true],
            [self::FIRST_ID + 1, '2034-03-01 10:00:01', $other, true],
        ];

        $answers = AtOnce::together(AtOnce::facts([$orders[1]]), AtOnce::facts([$orders[0]]));

        // Two writers of one customer wait for each other: the database may stop one, refused as busy (Contention,
        // PLAN 1227), whose job is run again.
        foreach ($answers as $index => $answer) {
            if ($answer['status'] !== 200) {
                self::assertStringContainsString('Contention: ', (string) json_encode($answer['data']), $answer['log']);
                self::assertSame([200], array_column(AtOnce::together(AtOnce::facts([$orders[1 - $index]])), 'status'));
            }
        }
        self::assertSame(
            [[self::FIRST_ID, 1], [self::FIRST_ID + 1, $customers - 1]],
            array_map(static fn(array $row): array => [self::int($row['order_id']), self::int($row['first_paid'])], $this->tables->connection()->fetchAllAssociative(
                "SELECT order_id, first_paid FROM {$this->tables->orders()} WHERE order_id IN (?, ?) ORDER BY order_id",
                [self::FIRST_ID, self::FIRST_ID + 1],
            )),
        );
        $day = new \DateTimeImmutable('2034-03-01');
        $totals = $this->queries->totals(new Period($day, $day), 'EUR');
        self::assertSame([2, '20', $customers, $customers], [$totals->orders, $totals->total, $totals->customers, $totals->newCustomers]);
    }

    /**
     * @param list<int>                                                                  $ids
     * @param array<int, array{\DateTimeImmutable, string, bool, string}> $orders
     */
    private function write(array $ids, array $orders): void
    {
        $ids = array_values(array_unique($ids));
        $this->store->replace($ids, array_values(array_map(
            static fn(int $id): OrderFacts => new OrderFacts(new SoldOrder($id, $orders[$id][0]->setTime(0, 0), $orders[$id][0], $orders[$id][2], $orders[$id][2] ? 'processing' : 'cancelled', $orders[$id][3], $orders[$id][1], str_starts_with($orders[$id][1], 'c') ? (int) substr($orders[$id][1], 1) : null, 'Ada Lovelace', 'BG', 'Bank transfer', '', 1, '10', '0', '0', '0', (string) (10 + $id % 7))),
            array_filter($ids, static fn(int $id): bool => isset($orders[$id])),
        )));
    }

    /**
     * The first paid order of each customer, as the orders say.
     *
     * @param array<int, array{\DateTimeImmutable, string, bool, string}> $orders
     *
     * @return list<int>
     */
    private function firstOrders(array $orders): array
    {
        $first = [];
        foreach ($orders as $id => [$placed, $key, $counted]) {
            if ($counted && (!isset($first[$key]) || [$placed, $id] < [$orders[$first[$key]][0], $first[$key]])) {
                $first[$key] = $id;
            }
        }

        return array_values($first);
    }

    /**
     * The reports' new customers over several periods, those that start or end within the orders among them, are
     * those the comparison with each customer's other orders gave.
     */
    private function assertSameAsBefore(string $after): void
    {
        $periods = [
            ['2033-01-01', '2033-12-31'],
            ['2033-04-01', '2033-06-30'],
            ['2033-07-15', '2033-08-14'],
            ['2033-11-20', '2034-01-10'],
            ['2033-03-03', '2033-03-03'],
        ];
        foreach ($periods as [$from, $to]) {
            $period = new Period(new \DateTimeImmutable($from), new \DateTimeImmutable($to));
            foreach (['EUR', 'USD'] as $currency) {
                $before = $this->before($from, $to, $currency);
                self::assertSame($before['new_customers'], $this->queries->totals($period, $currency)->newCustomers, "{$after}: {$from} to {$to} in {$currency}");
                foreach ([Interval::Week, Interval::Month] as $interval) {
                    self::assertSame($before[$interval->value], $this->queries->customerSeries($period, $interval, $currency), "{$after}: {$from} to {$to} in {$currency} by {$interval->value}");
                }
            }
        }
        self::assertSame([], $this->tables->connection()->fetchFirstColumn(
            "SELECT customer_key FROM {$this->tables->orders()} WHERE order_id BETWEEN ? AND ? AND counted = 1 GROUP BY customer_key HAVING SUM(first_paid) <> 1",
            [self::FIRST_ID, self::FIRST_ID + self::ORDERS],
        ), "{$after}: a customer with paid orders has one first one");
        self::assertSame(0, self::int($this->tables->connection()->fetchOne("SELECT COUNT(*) FROM {$this->tables->orders()} WHERE order_id BETWEEN ? AND ? AND counted = 0 AND first_paid = 1", [self::FIRST_ID, self::FIRST_ID + self::ORDERS])), "{$after}: an unpaid order is nobody's first");
    }

    /**
     * What the reports gave before PLAN 1034: each order compared with the customer's other paid orders.
     *
     * @return array{new_customers: int, week: array<string, array{new: int, returning: int, new_total: string, returning_total: string}>, month: array<string, array{new: int, returning: int, new_total: string, returning_total: string}>}
     */
    private function before(string $from, string $to, string $currency): array
    {
        $orders = $this->tables->orders();
        $first = "(CASE WHEN o.order_id = (
                    SELECT earliest.order_id FROM {$orders} earliest
                    WHERE earliest.customer_key = o.customer_key AND earliest.counted = 1
                    ORDER BY earliest.customer_key, earliest.counted, earliest.placed_at, earliest.order_id LIMIT 1
                ) THEN 1 ELSE 0 END)";
        $connection = $this->tables->connection();
        $answer = ['new_customers' => self::int($connection->fetchOne("SELECT COALESCE(SUM({$first}), 0) FROM {$orders} o WHERE o.counted = 1 AND o.currency = ? AND o.day BETWEEN ? AND ?", [$currency, $from, $to])), 'week' => [], 'month' => []];
        foreach (['week' => "DATE_FORMAT(DATE_SUB(o.day, INTERVAL WEEKDAY(o.day) DAY), '%Y-%m-%d')", 'month' => "DATE_FORMAT(o.day, '%Y-%m-01')"] as $interval => $bucket) {
            foreach ($connection->fetchAllAssociative(
                "SELECT {$bucket} AS bucket, {$first} AS first, COUNT(*) AS orders, SUM(o.total) AS total FROM {$orders} o
                 WHERE o.counted = 1 AND o.currency = ? AND o.day BETWEEN ? AND ? GROUP BY bucket, first ORDER BY bucket",
                [$currency, $from, $to],
            ) as $row) {
                $at = \is_string($row['bucket']) ? $row['bucket'] : '';
                $answer[$interval][$at] ??= ['new' => 0, 'returning' => 0, 'new_total' => '0', 'returning_total' => '0'];
                $total = (string) Money::of(is_numeric($row['total']) ? (string) $row['total'] : '0');
                if (self::int($row['first']) === 1) {
                    $answer[$interval][$at] = ['new' => self::int($row['orders']), 'new_total' => $total] + $answer[$interval][$at];
                } else {
                    $answer[$interval][$at] = ['returning' => self::int($row['orders']), 'returning_total' => $total] + $answer[$interval][$at];
                }
            }
            foreach ($answer[$interval] as $at => $row) {
                $answer[$interval][$at] = ['new' => $row['new'], 'returning' => $row['returning'], 'new_total' => $row['new_total'], 'returning_total' => $row['returning_total']];
            }
        }

        return $answer;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : -1;
    }

    private function forget(): void
    {
        $this->store->replace(range(self::FIRST_ID, self::FIRST_ID + self::ORDERS), []);
    }
}
