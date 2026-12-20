<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Audit\Infrastructure\Doctrine\DoctrineLoggedProblemRepository;
use OrillaCart\Platform\Doctrine\DoctrineLoadedEntities;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\WordPress\Plugin;
use OrillaCart\Shared\Domain\ContractBroken;
use OrillaCart\Shared\Persistence\Transactions;
use PHPUnit\Framework\TestCase;

/**
 * Runs inside wp-env. PLAN 1159: a statement written by hand that changes the database runs in a transaction of the
 * shop's, or it is refused: outside one it was kept at once, whatever became of the work around it. WordPress's own
 * statements are not the shop's to check.
 */
final class WritesInTransactionTest extends TestCase
{
    private const string TABLE = 'oc_writes_test';

    protected function setUp(): void
    {
        // The test's own statements are its own, not the plugin's: they are let be.
        $this->connection()->executeStatement('CREATE TEMPORARY TABLE ' . self::TABLE . ' (n INT)');
    }

    protected function tearDown(): void
    {
        $this->connection()->executeStatement('DROP TEMPORARY TABLE IF EXISTS ' . self::TABLE);
    }

    public function testAWriteOfThePluginsOutsideTheShopsTransactionIsRefused(): void
    {
        $this->expectException(ContractBroken::class);
        $this->expectExceptionMessage('(DELETE FROM');
        $this->problems()->forgetBefore(new \DateTimeImmutable('2000-01-01'));
    }

    public function testATransactionBegunByHandIsNotTheShops(): void
    {
        $connection = $this->connection();
        $connection->beginTransaction();
        try {
            $this->expectException(ContractBroken::class);
            $this->problems()->forgetBefore(new \DateTimeImmutable('2000-01-01'));
        } finally {
            $connection->rollBack();
        }
    }

    public function testAWriteInTheShopsTransactionIsKept(): void
    {
        $this->transactions()->run(function (): void {
            $this->problems()->forgetBefore(new \DateTimeImmutable('2000-01-01'));
            $this->connection()->executeStatement('INSERT INTO ' . self::TABLE . ' VALUES (1)');
        });

        self::assertEquals(1, $this->connection()->fetchOne('SELECT n FROM ' . self::TABLE));
    }

    public function testWordPressWritesAsItAlwaysHas(): void
    {
        self::assertTrue(update_option('orillacart_writes_test', 'kept', false));
        self::assertTrue(delete_option('orillacart_writes_test'));
    }

    /** A repository of the plugin's, whose statement is the plugin's. */
    private function problems(): DoctrineLoggedProblemRepository
    {
        return new DoctrineLoggedProblemRepository($this->entities(), new DoctrineLoadedEntities($this->entities()));
    }

    private function connection(): Connection
    {
        return $this->entities()->getConnection();
    }

    /** The entity manager the shop's transactions are begun on: only services are public. */
    private function entities(): EntityManagerInterface
    {
        $entities = new \ReflectionProperty(DoctrineTransactions::class, 'entityManager')->getValue($this->transactions());
        self::assertInstanceOf(EntityManagerInterface::class, $entities);

        return $entities;
    }

    private function transactions(): Transactions
    {
        $transactions = Plugin::booted()?->container()->get(Transactions::class);
        self::assertInstanceOf(Transactions::class, $transactions);

        return $transactions;
    }
}
