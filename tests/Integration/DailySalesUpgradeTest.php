<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Version;
use OrillaCart\Migrations\Version20261231090000;
use OrillaCart\Migrations\Version20261231120000;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DatabaseMigrator;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\Doctrine\MigrationsFactory;
use OrillaCart\Reports\Domain\Interval;
use OrillaCart\Reports\Domain\Period;
use OrillaCart\Reports\Infrastructure\Doctrine\DbalReportQueries;
use OrillaCart\Reports\Infrastructure\Doctrine\ReportTables;
use PHPUnit\Framework\TestCase;

final class DailySalesUpgradeTest extends TestCase
{
    public function testTheFirstReportAfterAnUpgradeCountsExistingSalesEvenAfterACut(): void
    {
        // A shop of our own, so neither the earlier schema nor its orders touch the site's reports.
        $site = DatabaseConfig::fromWordPress();
        $database = new DatabaseConfig(
            $site->host,
            $site->port,
            $site->socket,
            $site->user,
            $site->password,
            $site->name,
            $site->charset,
            $site->collation,
            uniqid('oc_') . '_',
            $site->serverVersion,
        );
        $context = SiteContext::now();
        $manager = new EntityManagerFactory($database, $context)->create();
        $tables = new ReportTables($manager);
        $connection = $tables->connection();
        $factory = new MigrationsFactory($manager, $database, $context);
        self::assertSame([], $connection->createSchemaManager()->listTableNames());

        try {
            $this->migrateTo($factory, Version20261231090000::class);
            self::assertFalse($connection->createSchemaManager()->tablesExist([$tables->dailySales()]));
            // Write the old facts directly. The current store would fill the daily table itself.
            $connection->executeStatement(
                "INSERT INTO {$tables->orders()}
                    (order_id, day, placed_at, counted, first_paid, currency, customer_key, status, customer_name, country, payment, shipping, items, gross, discount, shipping_total, tax, total)
                 VALUES
                    (1, '2030-03-02', '2030-03-02 09:00:00', 1, 1, 'EUR', 'c7', 'processing', '', 'BG', 'Card', '', 1, 15.1234, 0, 0, 0, 15.1234),
                    (2, '2030-03-02', '2030-03-02 10:00:00', 1, 0, 'EUR', 'c7', 'processing', '', 'BG', 'Card', '', 1, 21.8766, 0, 0, 0, 21.8766),
                    (3, '2030-03-02', '2030-03-02 11:00:00', 0, 0, 'EUR', 'c8', 'pending',    '', 'BG', 'Card', '', 1, 50.0000, 0, 0, 0, 50.0000),
                    (4, '2030-03-02', '2030-03-02 12:00:00', 1, 1, 'USD', 'c9', 'processing', '', 'BG', 'Card', '', 1,  7.5000, 0, 0, 0,  7.5000)",
            );

            $this->migrateTo($factory, Version20261231120000::class);
            $queries = new DbalReportQueries($tables);
            $this->assertReports($queries);
            $sales = "SELECT * FROM {$tables->dailySales()} ORDER BY currency, first_paid DESC, split_key";
            $rows = $connection->fetchAllAssociative($sales);
            self::assertSame(['15.1234', '21.8766', '7.5000'], array_column($rows, 'total'));

            // The table was committed. The cut came just before or just after the single insert,
            // in both cases before Doctrine recorded the version.
            foreach (['after CREATE', 'after INSERT'] as $cut) {
                if ($cut === 'after CREATE') {
                    self::assertSame(3, $connection->executeStatement("DELETE FROM {$tables->dailySales()}"));
                }
                self::assertSame(1, $connection->delete($database->tablePrefix . 'migrations', ['version' => Version20261231120000::class]));
                $this->migrateTo($factory, Version20261231120000::class);
                self::assertSame($rows, $connection->fetchAllAssociative($sales), $cut);
                $this->assertReports($queries);
            }
        } finally {
            new DatabaseMigrator($factory->create(), $manager)->uninstall();
        }
    }

    private function migrateTo(MigrationsFactory $factory, string $version): void
    {
        // Each attempt is a new request. A reused migration would still have its earlier SQL queued.
        $migrations = $factory->create();
        $migrations->getMetadataStorage()->ensureInitialized();
        $plan = $migrations->getMigrationPlanCalculator()->getPlanUntilVersion(new Version($version));
        self::assertNotEmpty($plan->getItems(), $version . ' must actually run');
        $migrations->getMigrator()->migrate($plan, new MigratorConfiguration()->setAllOrNothing(false));
    }

    private function assertReports(DbalReportQueries $queries): void
    {
        $day = new \DateTimeImmutable('2030-03-02');
        $period = new Period($day, $day);
        foreach (['EUR' => [2, '37'], 'USD' => [1, '7.5']] as $currency => [$orders, $total]) {
            $overview = $queries->totals($period, $currency);
            self::assertSame([$orders, $total], [$overview->orders, $overview->total], $currency);
            $chart = $queries->series($period, Interval::Day, $currency);
            self::assertSame(['2030-03-02'], array_keys($chart));
            self::assertSame([$orders, $total], [$chart['2030-03-02']['orders'], $chart['2030-03-02']['total']], $currency);
        }
        self::assertSame(
            ['2030-03-02' => ['new' => 1, 'returning' => 1, 'new_total' => '15.1234', 'returning_total' => '21.8766']],
            $queries->customerSeries($period, Interval::Day, 'EUR'),
        );
        self::assertSame(
            ['2030-03-02' => ['new' => 1, 'returning' => 0, 'new_total' => '7.5', 'returning_total' => '0']],
            $queries->customerSeries($period, Interval::Day, 'USD'),
        );
    }
}
