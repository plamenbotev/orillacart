<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Ordering\Domain\OrderRefund;
use OrillaCart\Ordering\Infrastructure\Doctrine\DoctrineOrderRepository;
use OrillaCart\Payment\Domain\Refund;
use OrillaCart\Payment\Domain\RefundMethod;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrineRefundRepository;
use OrillaCart\Platform\WordPress\Plugin;
use OrillaCart\Reports\Application\ProjectOrders;
use OrillaCart\Reports\Application\RebuildReports;
use OrillaCart\Reports\Application\ReportQueries;
use OrillaCart\Reports\Application\Reports;
use OrillaCart\Reports\Domain\Interval;
use OrillaCart\Reports\Domain\Period;
use OrillaCart\Reports\Infrastructure\Doctrine\ReportTables;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Infrastructure\WordPress\OptionSettingsRepository;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tests\Fixtures\Ordering\ContractOrders;
use PHPUnit\Framework\TestCase;

/** KeptDatabase restores the site's zone, orders, report rows and jobs after this class. */
final class ReportTimeZoneTest extends TestCase
{
    public function testChangingTheSiteZoneMovesTheSaleAndKeepsTheRefundOnItsOwnDay(): void
    {
        $reports = Plugin::booted()?->container()->get(Reports::class);
        self::assertInstanceOf(Reports::class, $reports);
        // The bootstrap normally pins the shop to Sofia. Let WordPress read its saved option for this test.
        $siteZone = static fn(): bool => false;
        $paid = static fn(): array => ['report_day' => 'paid'] + StoreSettings::defaults()->values();
        add_filter('pre_option_timezone_string', $siteZone, 11);
        add_filter('pre_option_' . OptionSettingsRepository::OPTION, $paid);
        try {
            update_option('timezone_string', 'UTC');
            self::assertSame('UTC', wp_timezone_string());
            $order = $this->sale();
            $reports->rebuild();
            $this->assertRebuilt($order, '2026-01-15');

            // Only the WordPress hook can start this rebuild.
            self::assertTrue(update_option('timezone_string', 'Europe/Sofia'));
            self::assertSame('Europe/Sofia', wp_timezone_string());
            $this->assertRebuilt($order, '2026-01-16');

            $reports->rebuild();
            $this->assertRebuilt($order, '2026-01-16');
        } finally {
            remove_filter('pre_option_' . OptionSettingsRepository::OPTION, $paid);
            remove_filter('pre_option_timezone_string', $siteZone, 11);
        }
    }

    private function sale(): int
    {
        return ShopDatabase::transactions()->run(static function (): int {
            // Placed a day earlier so counting by placement would fail in both zones.
            $order = ContractOrders::one('reports', 'midnight', '30', placedAt: new \DateTimeImmutable('2026-01-14 12:00 UTC'));
            $order->markPaid(null, new \DateTimeImmutable('2026-01-15 22:30 UTC'));
            $amount = Money::of('5');
            $order->refund(new OrderRefund($amount, 2));
            new DoctrineOrderRepository(ShopDatabase::entities())->save($order);
            $refund = new Refund($order->id(), null, 'cod', RefundMethod::Manual, $amount, 'EUR', [], false, false, 'Partial refund', null, new \DateTimeImmutable('2026-01-17 12:00 UTC'));
            new DoctrineRefundRepository(ShopDatabase::entities())->save($refund);

            return $order->id();
        });
    }

    private function assertRebuilt(int $order, string $saleDay): void
    {
        $runner = SiteWiring::get(JobRunner::class);
        $claimed = [];
        do {
            $run = $runner->work([RebuildReports::queue()], 100, 'test', static function (array $jobs) use (&$claimed): void {
                foreach ($jobs as $job) {
                    $claimed[] = [$job->type, $job->uniqueKey];
                }
            });
            self::assertSame(0, $run->failed + $run->retried);
        } while ($run->done > 0);
        self::assertContains([RebuildReports::TYPE, RebuildReports::KEY], $claimed);
        self::assertContains([ProjectOrders::TYPE, (string) $order], $claimed);

        $tables = new ReportTables(ShopDatabase::entities());
        $db = $tables->connection();
        self::assertSame([$saleDay], $db->fetchFirstColumn("SELECT day FROM {$tables->orders()} WHERE order_id = ? AND counted = 1 AND currency = 'EUR' AND total = 30", [$order]));
        self::assertSame(['2026-01-17'], $db->fetchFirstColumn("SELECT day FROM {$tables->refunds()} WHERE order_id = ? AND currency = 'EUR' AND amount = 5", [$order]));

        $queries = SiteWiring::get(ReportQueries::class);
        $period = Period::of('2026-01-15', '2026-01-17', wp_timezone());
        $series = $queries->series($period, Interval::Day, 'EUR');
        self::assertSame(
            [$saleDay => [1, '30', '0'], '2026-01-17' => [0, '0', '5']],
            array_map(static fn(array $day): array => [$day['orders'], $day['total'], $day['refunds']], $series),
        );
        $totals = $queries->totals($period, 'EUR');
        self::assertSame([1, '30', '5', '25'], [$totals->orders, $totals->total, $totals->refunds, $totals->totalSales]);
    }
}
