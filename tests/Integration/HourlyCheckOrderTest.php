<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Payment\Domain\Refund;
use OrillaCart\Payment\Domain\RefundMethod;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrinePaymentRepository;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrineRefundRepository;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DatabaseMigrator;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\Doctrine\ReopenedEntityManager;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tests\Fixtures\Payment\InMemoryPaymentRepository;
use OrillaCart\Tests\Fixtures\Payment\InMemoryRefundRepository;
use PHPUnit\Framework\TestCase;

/**
 * Runs inside wp-env. The hourly check takes the payments and refunds the database sorts first: never checked, then
 * the longest ago (PLAN 1081). The in-memory stores the unit tests use sort them the same way: both are asked here.
 */
final class HourlyCheckOrderTest extends TestCase
{
    private const int ORDER = 999_999_081;

    private ReopenedEntityManager $entities;
    private DoctrineTransactions $transactions;
    private DatabaseConfig $database;

    protected function setUp(): void
    {
        $context = new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION);
        $migrator = new Kernel($context)->container()->get(DatabaseMigrator::class);
        self::assertInstanceOf(DatabaseMigrator::class, $migrator);
        $migrator->migrate();
        $this->database = DatabaseConfig::fromWordPress();
        $this->entities = new EntityManagerFactory($this->database, $context)->create();
        $this->transactions = new DoctrineTransactions($this->entities, new AfterCommit());
        // The rows name no order: the sorting is under test, not the order's foreign key.
        $this->entities->getConnection()->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
    }

    protected function tearDown(): void
    {
        $connection = $this->entities->getConnection();
        foreach (['refunds', 'payments'] as $table) {
            $connection->executeStatement("DELETE FROM {$this->database->tablePrefix}{$table} WHERE order_id = " . self::ORDER);
        }
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
    }

    public function testRefundsNeverCheckedComeFirstThenTheLongestAgo(): void
    {
        $now = new \DateTimeImmutable('2026-12-20 12:00:00');
        $stores = ['database' => new DoctrineRefundRepository($this->entities), 'memory' => new InMemoryRefundRepository()];
        foreach ($stores as $name => $refunds) {
            $made = [];
            $this->transactions->run(static function () use ($refunds, $now, &$made): void {
                $refund = static fn(string $sent): Refund => new Refund(self::ORDER, null, 'gone', RefundMethod::Provider, Money::of('1'), 'EUR', [], false, false, '', null, $now->modify($sent));
                $made['checked an hour ago'] = $refund('-2 hours');
                $made['checked an hour ago']->accept('R-' . bin2hex(random_bytes(6)));
                $made['checked an hour ago']->checked($now->modify('-1 hour'));
                $made['waiting, never checked'] = $refund('-1 hour');
                $made['accepted, never checked'] = $refund('-1 hour');
                $made['accepted, never checked']->accept('R-' . bin2hex(random_bytes(6)));
                $made['sent just now'] = $refund('-1 minute');
                foreach ($made as $one) {
                    $refunds->save($one);
                }
            });
            $ids = array_map(static fn(Refund $refund): int => $refund->id(), $made);

            $taken = array_values(array_filter(array_map(static fn(Refund $refund): int => $refund->id(), $refunds->unsettled($now->modify('-15 minutes'), 1000)), static fn(int $id): bool => \in_array($id, $ids, true)));

            self::assertSame([$ids['waiting, never checked'], $ids['accepted, never checked'], $ids['checked an hour ago']], $taken, $name);
        }
    }

    public function testPaymentsNeverCheckedComeFirstThenTheLongestAgo(): void
    {
        $now = new \DateTimeImmutable('2026-12-20 12:00:00');
        $stores = ['database' => new DoctrinePaymentRepository($this->entities), 'memory' => new InMemoryPaymentRepository()];
        foreach ($stores as $name => $payments) {
            $made = [];
            $this->transactions->run(static function () use ($payments, $now, &$made): void {
                foreach (['checked an hour ago', 'never checked', 'checked two hours ago'] as $what) {
                    $made[$what] = new Payment(self::ORDER, 'gone', Money::of('1'), 'EUR', $now->modify('-3 hours'));
                    $made[$what]->refer('P-' . bin2hex(random_bytes(6)));
                }
                $made['checked an hour ago']->checked($now->modify('-1 hour'));
                $made['checked two hours ago']->checked($now->modify('-2 hours'));
                foreach ($made as $one) {
                    $payments->save($one);
                }
            });
            $ids = array_map(static fn(Payment $payment): int => $payment->id(), $made);

            $taken = array_values(array_filter(array_map(static fn(Payment $payment): int => $payment->id(), $payments->openBetween($now->modify('-1 day'), $now->modify('-15 minutes'), 1000)), static fn(int $id): bool => \in_array($id, $ids, true)));

            self::assertSame([$ids['never checked'], $ids['checked two hours ago'], $ids['checked an hour ago']], $taken, $name);
        }
    }
}
