<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\WordPress\Security\ShopCapabilities;
use OrillaCart\Reports\Domain\CollectedTax;
use OrillaCart\Reports\Domain\GivenRefund;
use OrillaCart\Reports\Domain\Interval;
use OrillaCart\Reports\Domain\OrderFacts;
use OrillaCart\Reports\Domain\Period;
use OrillaCart\Reports\Domain\SoldLine;
use OrillaCart\Reports\Domain\SoldOrder;
use OrillaCart\Reports\Domain\UsedCoupon;
use OrillaCart\Reports\Infrastructure\Doctrine\DbalReportQueries;
use OrillaCart\Reports\Infrastructure\Doctrine\DbalReportStore;
use OrillaCart\Reports\Infrastructure\Doctrine\ReportTables;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Infrastructure\WordPress\OptionSettingsRepository;
use OrillaCart\Shared\Domain\Money;

/**
 * The reports' SQL on MySQL: sales of paid orders in the shop's currency, refunds on their own day, products by
 * what they brought, categories from WordPress, and new customers told from returning ones.
 */
final class ReportQueriesTest extends RestTestCase
{
    /** Order ids no test site uses. */
    private const array ORDERS = [990001, 990002, 990003, 990004, 990005, 990006];

    private DbalReportStore $store;
    private DbalReportQueries $queries;
    private ReportTables $tables;
    private int $product;
    private int $category;

    protected function setUp(): void
    {
        parent::setUp();
        $entityManager = new EntityManagerFactory(DatabaseConfig::fromWordPress(), SiteContext::now())->create();
        $tables = new ReportTables($entityManager);
        $this->tables = $tables;
        $this->store = new DbalReportStore($tables, new DoctrineTransactions($entityManager, new AfterCommit()));
        $this->queries = new DbalReportQueries($tables);
        $this->store->replace(self::ORDERS, []);
        $this->product = (int) wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Report lamp', 'post_status' => 'publish']);
        $term = wp_insert_term('Report lights ' . uniqid(), ProductCategoryTaxonomy::NAME);
        self::assertIsArray($term);
        $this->category = (int) $term['term_id'];
        wp_set_object_terms($this->product, [$this->category], ProductCategoryTaxonomy::NAME);
    }

    protected function tearDown(): void
    {
        $this->store->replace(self::ORDERS, []);
        wp_delete_post($this->product, true);
        wp_delete_term($this->category, ProductCategoryTaxonomy::NAME);
        parent::tearDown();
    }

    public function testSalesCountPaidOrdersInTheShopsCurrencyAndRefundsOnTheirOwnDay(): void
    {
        $this->store->replace(self::ORDERS, [
            $this->facts(990001, '2030-03-02', 'c7', '100', refund: ['2030-03-10', '30']),
            $this->facts(990002, '2030-03-03', 'c7', '50', coupon: ['SPRING', '5']),
            $this->facts(990003, '2030-03-09', 'eguest@example.com', '20', source: 'agent:assistant.example'),
            $this->facts(990004, '2030-03-09', 'c8', '999', counted: false, source: 'agent:assistant.example'),
            $this->facts(990005, '2030-03-09', 'c9', '70', currency: 'USD'),
        ]);
        $march = new Period(new \DateTimeImmutable('2030-03-01'), new \DateTimeImmutable('2030-03-31'));

        $totals = $this->queries->totals($march, 'EUR');
        self::assertSame([3, 6, '170', '5', '30', '135', 2, 2], [$totals->orders, $totals->items, $totals->gross, $totals->discounts, $totals->refunds, $totals->net, $totals->customers, $totals->newCustomers]);
        self::assertSame(['EUR', 'USD'], $this->queries->currencies($march));

        $weeks = $this->queries->series($march, Interval::Week, 'EUR');
        self::assertSame(['2030-02-25', '2030-03-04'], array_keys($weeks), 'weeks start on Monday; the third week had no sales');
        self::assertSame([[2, '150', '0'], [1, '20', '30']], array_map(static fn(array $week): array => [$week['orders'], $week['gross'], $week['refunds']], array_values($weeks)), 'the refund counts in the week it was made');

        $later = new Period(new \DateTimeImmutable('2030-03-03'), new \DateTimeImmutable('2030-03-31'));
        self::assertSame(['new' => 1, 'returning' => 1], array_intersect_key(array_reduce($this->queries->customerSeries($later, Interval::Month, 'EUR'), static fn(array $sum, array $month): array => ['new' => $sum['new'] + $month['new'], 'returning' => $sum['returning'] + $month['returning']], ['new' => 0, 'returning' => 0]), ['new' => 0, 'returning' => 0]), 'customer 7 ordered before');

        self::assertSame([['product_id' => $this->product, 'name' => 'Report lamp', 'quantity' => 6, 'given' => 0, 'net' => '165', 'orders' => 3]], $this->queries->products($march, 'EUR', 'net', 10));
        self::assertSame([['category_id' => $this->category, 'name' => get_term($this->category)->name ?? null, 'quantity' => 6, 'net' => '165', 'orders' => 3]], $this->queries->categories($march, 'EUR', 10));
        self::assertSame([['code' => 'SPRING', 'orders' => 1, 'amount' => '5']], $this->queries->coupons($march, 'EUR', 10));
        self::assertSame([['key' => 'BG', 'orders' => 3, 'total' => '170']], $this->queries->breakdowns($march, 'EUR', 5)['country']);
        // PLAN 696: paid orders by where they came from; "" is the shop's own checkout.
        self::assertSame([['key' => '', 'orders' => 2, 'total' => '150'], ['key' => 'agent:assistant.example', 'orders' => 1, 'total' => '20']], $this->queries->breakdowns($march, 'EUR', 5)['source']);
        self::assertSame(['Ada Lovelace', 2, '150'], [($top = $this->queries->topCustomers($march, 'EUR', 1)[0])['name'], $top['orders'], $top['total']]);

        $this->store->replace([990001], []);
        self::assertSame([2, '0'], [$this->queries->totals($march, 'EUR')->orders, $this->queries->totals($march, 'EUR')->refunds], 'a deleted order takes its refunds with it');
    }

    public function testTheBreakdownsComeLargestFirstAndStopAtTheLimit(): void
    {
        $this->store->replace(self::ORDERS, [
            $this->facts(990001, '2030-03-02', 'c7', '30', country: 'DE'),
            $this->facts(990002, '2030-03-03', 'c7', '20.5', country: 'DE'),
            $this->facts(990003, '2030-03-04', 'c8', '80', country: 'FR', source: 'agent:assistant.example'),
            $this->facts(990004, '2030-03-05', 'c8', '50.5', country: 'BG'),
            $this->facts(990005, '2030-03-06', 'c9', '10', country: 'AT'),
            $this->facts(990006, '2030-03-06', 'c9', '500', counted: false, country: 'AT'),
        ]);
        $march = new Period(new \DateTimeImmutable('2030-03-01'), new \DateTimeImmutable('2030-03-31'));

        $by = $this->queries->breakdowns($march, 'EUR', 3);

        self::assertSame(
            [['key' => 'FR', 'orders' => 1, 'total' => '80'], ['key' => 'BG', 'orders' => 1, 'total' => '50.5'], ['key' => 'DE', 'orders' => 2, 'total' => '50.5']],
            $by['country'],
            'the largest first, equal ones by their name, and no more than asked for',
        );
        self::assertSame([['key' => 'Bank transfer', 'orders' => 5, 'total' => '191']], $by['payment']);
        self::assertSame([['key' => '', 'orders' => 5, 'total' => '191']], $by['shipping']);
        self::assertSame([['key' => '', 'orders' => 4, 'total' => '111'], ['key' => 'agent:assistant.example', 'orders' => 1, 'total' => '80']], $by['source']);
    }

    public function testAProductIsNamedAsItIsNowAndADeletedOneAsItsLineWas(): void
    {
        $this->store->replace(self::ORDERS, [$this->facts(990001, '2030-03-02', 'c7', '100')]);
        $march = new Period(new \DateTimeImmutable('2030-03-01'), new \DateTimeImmutable('2030-03-31'));

        wp_update_post(['ID' => $this->product, 'post_title' => 'Renamed lamp']);
        self::assertSame(['Renamed lamp'], array_column($this->queries->products($march, 'EUR', 'net', 10), 'name'));

        wp_delete_post($this->product, true);
        self::assertSame(['Report lamp'], array_column($this->queries->products($march, 'EUR', 'net', 10), 'name'));
    }

    public function testACustomersFirstOrderIsToldWithoutReadingTheirOthers(): void
    {
        // A customer of 3 000 paid orders, a minute apart; the period holds the first of them alone.
        $connection = $this->tables->connection();
        $orders = $this->tables->orders();
        $ids = range(5000000, 5002999);
        try {
            $this->store->replace($ids, array_map(static function (int $id): OrderFacts {
                $placed = new \DateTimeImmutable('2031-01-01 23:59:00')->modify('+' . ($id - 5000000) . ' minutes');

                return new OrderFacts(new SoldOrder($id, new \DateTimeImmutable($id === 5000000 ? '2031-01-01' : '2031-01-02'), $placed, true, 'processing', 'EUR', 'eregular@example.com', null, 'Regular', 'BG', 'Bank transfer', '', 1, '10', '0', '0', '0', '10'));
            }, $ids));
            $connection->executeStatement("ANALYZE TABLE {$orders}");
            $first = new Period(new \DateTimeImmutable('2031-01-01'), new \DateTimeImmutable('2031-01-01'));
            $rest = new Period(new \DateTimeImmutable('2031-01-02'), new \DateTimeImmutable('2031-01-02'));

            $before = $this->rowsRead();
            $totals = $this->queries->totals($first, 'EUR');
            $read = $this->rowsRead() - $before;

            self::assertSame([1, 1, 1], [$totals->orders, $totals->customers, $totals->newCustomers]);
            self::assertLessThan(300, $read, 'the first of 3 000 orders was told by reading the others');
            self::assertSame([2999, 1, 0], [($later = $this->queries->totals($rest, 'EUR'))->orders, $later->customers, $later->newCustomers]);

            $before = $this->rowsRead();
            self::assertSame(['EUR'], $this->queries->currencies($first));
            self::assertLessThan(300, $this->rowsRead() - $before, 'the currencies of a day were told by reading every paid order');

            $before = $this->rowsRead();
            self::assertSame(['2031-01-01' => ['new' => 0, 'returning' => 2999, 'new_total' => '0', 'returning_total' => '29990']], $this->queries->customerSeries($rest, Interval::Month, 'EUR'));
            self::assertLessThan(300, $this->rowsRead() - $before, 'the customer chart read the 2 999 individual orders');
            $before = $this->rowsRead();
            self::assertSame(2999, $this->queries->series($rest, Interval::Day, 'EUR')['2031-01-02']['orders']);
            self::assertSame([['key' => 'BG', 'orders' => 2999, 'total' => '29990']], $this->queries->breakdowns($rest, 'EUR', 5)['country']);
            self::assertLessThan(300, $this->rowsRead() - $before, 'the sales chart and splits read the 2 999 individual orders');
            self::assertSame([['customer_id' => null, 'name' => 'Regular', 'orders' => 2999, 'total' => '29990']], $this->queries->topCustomers($rest, 'EUR', 3));
        } finally {
            $this->store->replace($ids, []);
        }
    }

    private function rowsRead(): int
    {
        $read = 0;
        foreach ($this->tables->connection()->fetchAllNumeric("SHOW SESSION STATUS WHERE Variable_name IN ('Handler_read_next', 'Handler_read_rnd_next', 'Handler_read_key')") as $row) {
            $read += is_numeric($row[1] ?? null) ? (int) $row[1] : 0;
        }

        return $read;
    }

    public function testRebuildingRepairsWrongMissingAndObsoleteDaysFromTheFacts(): void
    {
        $facts = [
            $this->facts(990001, '2030-03-02', 'c7', '15.1234'),
            $this->facts(990002, '2030-03-02', 'c8', '21.8766'),
            $this->facts(990003, '2030-03-09', 'c7', '30', currency: 'USD'),
        ];
        $this->store->replace(self::ORDERS, $facts);
        $daily = $this->tables->dailySales();
        $connection = $this->tables->connection();
        // A writer still on the old version updated the facts alone. One group is short and one on the wrong day.
        $connection->executeStatement("UPDATE {$daily} SET orders = 1, total = 15.1234 WHERE currency = 'EUR' AND day = '2030-03-02'");
        $connection->executeStatement("UPDATE {$daily} SET day = '2030-03-10' WHERE currency = 'USD' AND day = '2030-03-09'");

        $this->actAs('administrator');
        $runner = self::kernel()->container()->get(JobRunner::class);
        self::assertInstanceOf(JobRunner::class, $runner);
        $march = new Period(new \DateTimeImmutable('2030-03-01'), new \DateTimeImmutable('2030-03-31'));
        foreach (['repair', 'repeat'] as $pass) {
            self::assertSame(202, $this->request('POST', '/reports/rebuild', nonce: true)->get_status());
            do {
                $run = $runner->work(['reports'], 100, 'test');
                self::assertSame(0, $run->failed + $run->retried);
            } while ($run->done > 0);
            $totals = $this->queries->totals($march, 'EUR');
            self::assertSame([2, '37'], [$totals->orders, $totals->total], $pass);
            self::assertSame(['2030-03-09'], array_keys($this->queries->series($march, Interval::Day, 'USD')), $pass);
        }
        $this->store->replace(self::ORDERS, []);
        self::assertSame([], $this->queries->series($march, Interval::Day, 'EUR'));
    }

    public function testARepeatedBatchAndAnEditMoveOnlyTheirShareOfADay(): void
    {
        $march = new Period(new \DateTimeImmutable('2030-03-01'), new \DateTimeImmutable('2030-03-31'));
        $facts = [
            $this->facts(990001, '2030-03-02', 'c7', '15.1234'),
            $this->facts(990002, '2030-03-02', 'c8', '21.8766'),
            $this->facts(990003, '2030-03-09', 'c7', '30'),
        ];
        $this->store->replace(self::ORDERS, $facts);
        $this->store->replace(self::ORDERS, $facts);

        $totals = $this->queries->totals($march, 'EUR');
        self::assertSame([3, '67', 2, 2], [$totals->orders, $totals->total, $totals->customers, $totals->newCustomers]);
        self::assertCount(1, $this->tables->connection()->fetchFirstColumn(
            "SELECT day FROM {$this->tables->dailySales()} WHERE day = '2030-03-02' AND currency = 'EUR' AND orders = 2",
        ));

        // Moving the first order past the third makes the third a first, outside the batch and in another currency.
        $this->store->replace([990001], [$this->facts(990001, '2030-03-11', 'c7', '12', currency: 'USD')]);
        self::assertSame([['key' => 'BG', 'orders' => 2, 'total' => '51.8766']], $this->queries->breakdowns($march, 'EUR', 5)['country']);
        self::assertSame(2, $this->queries->totals($march, 'EUR')->newCustomers);
        self::assertSame(0, $this->queries->totals($march, 'USD')->newCustomers);

        $this->store->replace([990002], [$this->facts(990002, '2030-03-02', 'c8', '21.8766', counted: false)]);
        self::assertSame(['2030-03-09'], array_keys($this->queries->series($march, Interval::Day, 'EUR')));
        $this->store->replace([990003], []);
        self::assertSame([], $this->queries->series($march, Interval::Day, 'EUR'));
        self::assertSame(1, $this->queries->totals($march, 'USD')->newCustomers);
    }

    public function testLongShippingNamesThatDifferAtTheEndKeepSeparateTotals(): void
    {
        $day = new \DateTimeImmutable('2030-03-02');
        $period = new Period($day, $day);
        $name = str_repeat('Д', 253) . ':';
        $this->store->replace(self::ORDERS, [
            $this->facts(990001, '2030-03-02', 'c7', '15', shipping: $name . '1'),
            $this->facts(990002, '2030-03-02', 'c8', '21', shipping: $name . '2'),
        ]);
        $second = ['key' => $name . '2', 'orders' => 1, 'total' => '21'];
        self::assertSame([$second, ['key' => $name . '1', 'orders' => 1, 'total' => '15']], $this->queries->breakdowns($period, 'EUR', 5)['shipping']);
        $this->store->replace([990001], []);
        self::assertSame([$second], $this->queries->breakdowns($period, 'EUR', 5)['shipping']);
    }

    public function testTotalSalesLoseRefundsWithTheirTaxAndNetOnlyTheItemsShare(): void
    {
        // 100 of items, 22 of tax: 122 paid; 44 given back, 4 of it tax and 10 of it shipping, so 30 of items.
        $this->store->replace(self::ORDERS, [$this->facts(990001, '2030-03-02', 'c7', '100', tax: '22', refund: ['2030-03-10', '44', '4', '30'])]);
        $march = new Period(new \DateTimeImmutable('2030-03-01'), new \DateTimeImmutable('2030-03-31'));

        $totals = $this->queries->totals($march, 'EUR');
        self::assertSame(['44', '70', '78'], [$totals->refunds, $totals->net, $totals->totalSales], 'net loses the items\' 30 only; total sales the 44 that went back');
        $week = $this->queries->series($march, Interval::Month, 'EUR')['2030-03-01'];
        self::assertSame(['44', '30'], [$week['refunds'], $week['refunded_items']]);
    }

    public function testRefundsLowerTheTaxBaseAndTheSalesForOssAndNexusOnTheirOwnDay(): void
    {
        $tax = static fn(int $order, string $day, string $taxable, string $amount, string $refunded = '0'): CollectedTax => new CollectedTax($order, new \DateTimeImmutable($day), true, 'EUR', 'DE', null, 'country', 'DE', 'Germany', '19', 'item', $taxable, $amount, $refunded);
        $this->store->replace(self::ORDERS, [
            $this->facts(990001, '2030-03-02', 'c7', '100', country: 'DE', tax: '19', refund: ['2030-04-03', '59.5', '9.5', '50'], taxes: [$tax(990001, '2030-03-02', '100', '19'), $tax(990001, '2030-04-03', '0', '0', '9.5'), $tax(990001, '2030-04-03', '-50', '0')]),
            $this->facts(990002, '2030-04-05', 'c8', '40', currency: 'USD', country: 'US', region: 'TX', refund: ['2030-04-06', '10']),
        ]);
        $april = new Period(new \DateTimeImmutable('2030-04-01'), new \DateTimeImmutable('2030-04-30'));

        self::assertSame([['DE', 0, '-50', '-9.5', '50', '9.5']], array_map(static fn(array $row): array => [$row['code'], $row['orders'], $row['taxable'], $row['tax'], $row['refunded_taxable'], $row['refunded_tax']], $this->queries->taxes($april, 'EUR')), 'April gives back the tax and the base of what it refunded; the order counts in March');
        self::assertSame([['currency' => 'EUR', 'country' => 'DE', 'sales' => '-50', 'orders' => 0, 'rated' => false]], $this->queries->consumerSales($april, ['DE']), 'distance sales less what was given back before tax');
        self::assertSame([['currency' => 'EUR', 'country' => 'DE', 'sales' => '100', 'orders' => 1, 'rated' => false]], $this->queries->consumerSales(new Period(new \DateTimeImmutable('2030-03-01'), new \DateTimeImmutable('2030-03-31')), ['DE']));
        self::assertSame([['currency' => 'USD', 'state' => 'TX', 'sales' => '30', 'orders' => 1, 'rated' => false]], $this->queries->stateSales($april, 'US'), 'nexus sales less refunds');
    }

    public function testTheReportTellsABookkeeperWhichDayCountsWithoutGivingAccessToSettings(): void
    {
        $this->actAs(ShopCapabilities::BOOKKEEPER);
        self::assertSame(403, $this->request('GET', '/settings')->get_status());

        foreach (['paid', 'placed'] as $day) {
            $settings = static fn(): array => ['report_day' => $day] + StoreSettings::defaults()->values();
            add_filter('pre_option_' . OptionSettingsRepository::OPTION, $settings);
            try {
                $report = $this->data($this->request('GET', '/reports/sales'));
                self::assertIsArray($report['frame']);
                self::assertSame($day, $report['frame']['report_day'] ?? null);
            } finally {
                remove_filter('pre_option_' . OptionSettingsRepository::OPTION, $settings);
            }
        }
    }

    public function testAYearBeforeComparesEachDayWithTheSameDayOverALeapDay(): void
    {
        $this->store->replace(self::ORDERS, [
            $this->facts(990001, '2027-02-28', 'c7', '40'),
            $this->facts(990002, '2027-03-01', 'c7', '100'),
            $this->facts(990003, '2028-03-01', 'c7', '50'),
        ]);
        $this->actAs('administrator');

        $report = $this->data($this->request('GET', '/reports/sales?from=2028-02-28&to=2028-03-01&interval=day&compare=year'));

        $series = $report['series'];
        self::assertIsArray($series);
        self::assertSame(
            [['2028-02-28', '0', '40'], ['2028-02-29', '0', null], ['2028-03-01', '50', '100']],
            array_map(static fn(mixed $day): array => \is_array($day) ? [$day['date'] ?? null, $day['net'] ?? null, $day['previous_net'] ?? null] : [], $series),
            'no 29 February a year before, and 1 March against 1 March',
        );
    }

    public function testTaxesAddUpByJurisdictionAndRateWithExemptSalesApart(): void
    {
        $tax = static fn(int $order, string $code, string $level, string $percent, string $kind, string $taxable, string $amount, string $refunded = '0', bool $exempt = false, bool $counted = true): CollectedTax => new CollectedTax(
            $order,
            new \DateTimeImmutable('2030-04-02'),
            $counted,
            'USD',
            'US',
            'CA',
            $level,
            $code,
            $code === 'US-CA' ? 'California' : 'Los Angeles',
            $percent,
            $kind,
            $taxable,
            $amount,
            $refunded,
            $exempt,
        );
        $this->store->replace(self::ORDERS, [
            $this->facts(990001, '2030-04-02', 'c7', '100', currency: 'USD', taxes: [$tax(990001, 'US-CA', 'region', '6', 'item', '100', '6'), $tax(990001, 'US-CA', 'region', '6', 'item', '0', '0', '1.2'), $tax(990001, 'US-CA', 'region', '6', 'item', '-20', '0'), $tax(990001, 'CA-LA', 'local', '2.5', 'item', '100', '2.5'), $tax(990001, 'US-CA', 'region', '6', 'shipping', '10', '0.6')]),
            $this->facts(990002, '2030-04-02', 'c8', '40', currency: 'USD', taxes: [$tax(990002, 'US-CA', 'region', '6', 'item', '40', '0', exempt: true)]),
            $this->facts(990003, '2030-04-02', 'c9', '50', currency: 'USD', counted: false, taxes: [$tax(990003, 'US-CA', 'region', '6', 'item', '50', '3', counted: false)]),
        ]);

        $rows = $this->queries->taxes(new Period(new \DateTimeImmutable('2030-04-01'), new \DateTimeImmutable('2030-04-30')), 'USD');

        self::assertSame([
            ['US-CA', 'region', '6', 2, '90', '40', '5.4', '20', '1.2'],
            ['CA-LA', 'local', '2.5', 1, '100', '0', '2.5', '0', '0'],
        ], array_map(static fn(array $row): array => [$row['code'], $row['level'], $row['percent'], $row['orders'], $row['taxable'], $row['exempt'], $row['tax'], $row['refunded_taxable'], $row['refunded_tax']], $rows), 'the state first, then its places; sales and tax both after the refund, 6 % of 90; unpaid orders do not count');
    }

    public function testSalesAddUpByStateBeforeTaxForEconomicNexus(): void
    {
        $this->store->replace(self::ORDERS, [
            $this->facts(990001, '2030-04-02', 'c7', '100', currency: 'USD', country: 'US', region: 'TX', tax: '8.25'),
            $this->facts(990002, '2030-05-02', 'c8', '40', currency: 'USD', country: 'US', region: 'TX'),
            $this->facts(990003, '2030-04-02', 'c9', '50', currency: 'USD', country: 'US', region: 'CA'),
            $this->facts(990004, '2030-04-02', 'c9', '70', counted: false, currency: 'USD', country: 'US', region: 'CA'),
            $this->facts(990005, '2031-01-02', 'c9', '70', currency: 'USD', country: 'US', region: 'CA'),
        ]);

        self::assertSame(
            [['currency' => 'USD', 'state' => 'CA', 'sales' => '50', 'orders' => 1, 'rated' => false], ['currency' => 'USD', 'state' => 'TX', 'sales' => '140', 'orders' => 2, 'rated' => false]],
            $this->queries->stateSales(new Period(new \DateTimeImmutable('2030-01-01'), new \DateTimeImmutable('2030-12-31')), 'US'),
            'before tax; unpaid orders and other years do not count',
        );
        self::assertSame([], $this->queries->stateSales(new Period(new \DateTimeImmutable('2030-01-01'), new \DateTimeImmutable('2030-12-31')), 'CA'));

        // An order in yen at the rate it was priced at: in the shop's currency already.
        $this->store->replace([990006], [$this->facts(990006, '2030-06-02', 'c10', '15000', currency: 'JPY', country: 'US', region: 'NY', rate: '150')]);
        self::assertContains(['currency' => 'JPY', 'state' => 'NY', 'sales' => '100', 'orders' => 1, 'rated' => true], $this->queries->stateSales(new Period(new \DateTimeImmutable('2030-01-01'), new \DateTimeImmutable('2030-12-31')), 'US'));
    }

    /**
     * @param array{0: string, 1: string, 2?: string, 3?: string}|null $refund the day, the money given back, its tax, the items' share before tax
     * @param array{string, string}|null $coupon
     * @param list<CollectedTax>         $taxes
     */
    private function facts(int $id, string $day, string $customer, string $gross, bool $counted = true, string $currency = 'EUR', ?array $refund = null, ?array $coupon = null, array $taxes = [], string $country = 'BG', ?string $region = null, string $tax = '0', ?string $rate = null, string $source = '', string $shipping = ''): OrderFacts
    {
        $date = new \DateTimeImmutable($day);
        $discount = $coupon[1] ?? '0';

        return new OrderFacts(
            new SoldOrder($id, $date, $date->setTime(10, 0), $counted, $counted ? 'processing' : 'pending_payment', $currency, $customer, str_starts_with($customer, 'c') ? (int) substr($customer, 1) : null, 'Ada Lovelace', $country, 'Bank transfer', $shipping, 2, $gross, $discount, '0', $tax, (string) Money::of($gross)->add(Money::of($tax)), $region, false, $rate, $source),
            [new SoldLine($id, $date, $counted, $currency, $this->product, null, 'Report lamp', 2, (string) ((float) $gross - (float) $discount))],
            $coupon === null ? [] : [new UsedCoupon($id, $date, $counted, $currency, $coupon[0], $coupon[1])],
            $refund === null ? [] : [new GivenRefund($id, $id, new \DateTimeImmutable($refund[0]), $currency, $refund[1], $refund[2] ?? '0', $refund[3] ?? $refund[1])],
            $taxes,
        );
    }
}
