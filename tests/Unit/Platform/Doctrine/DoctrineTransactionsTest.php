<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\DriverException as DbalDriverException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Shared\Persistence\ChangedMeanwhile;
use OrillaCart\Shared\Persistence\Contention;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class DoctrineTransactionsTest extends TestCase
{
    /** PLAN 1227: the work runs once; the person asks again on what the database holds then. */
    public function testAnOutermostTransactionTheDatabaseGaveUpIsABusyRefusalNotTriedAgain(): void
    {
        $transactions = new DoctrineTransactions($this->entityManager(false), new AfterCommit());
        $tries = 0;
        $heard = null;

        try {
            $transactions->run(static function () use (&$tries): never {
                ++$tries;

                throw self::deadlock();
            });
        } catch (Contention $e) {
            $heard = $e;
        }
        self::assertInstanceOf(DeadlockException::class, $heard->getPrevious(), 'refused as busy');
        self::assertSame(1, $tries);
    }

    /** PLAN 1013: MariaDB's refusal of a row that changed since it was read, which Doctrine has no name for. */
    public function testWorkMariaDbGaveUpForARowThatChangedIsABusyRefusal(): void
    {
        $transactions = new DoctrineTransactions($this->entityManager(false), new AfterCommit());

        $this->expectException(Contention::class);
        $transactions->run(static fn() => throw self::changedSinceRead());
    }

    /** PLAN 1070: a save of a record someone else changed meanwhile (its version moved) is a refusal to look again (409). */
    public function testARecordChangedMeanwhileIsARefusalToLookAgainNotABusyDatabase(): void
    {
        $transactions = new DoctrineTransactions($this->entityManager(false), new AfterCommit());

        $this->expectExceptionObject(new ChangedMeanwhile());
        $transactions->run(static fn() => throw OptimisticLockException::lockFailed(new \stdClass()));
    }

    public function testAnotherFailureGoesOnAsItIs(): void
    {
        $transactions = new DoctrineTransactions($this->entityManager(false), new AfterCommit());

        $this->expectExceptionObject(new \DomainException('Out of stock.'));
        $transactions->run(static fn() => throw new \DomainException('Out of stock.'));
    }

    /** A commit that failed has ended the transaction: rolling back then would throw in the failure's place. */
    public function testAFailedCommitIsHeardOfAsItIs(): void
    {
        $connection = self::createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(false);
        $connection->method('commit')->willThrowException(self::deadlock());
        $connection->expects(self::never())->method('rollBack');
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);

        try {
            new DoctrineTransactions($entityManager, new AfterCommit())->run(static fn(): string => 'placed');
            self::fail('the commit failed');
        } catch (Contention $e) {
            self::assertInstanceOf(DeadlockException::class, $e->getPrevious());
        }
    }

    /** Inside other work the database's refusal goes on as it is, so the work around it rolls back too. */
    public function testInsideOtherWorkTheDatabasesRefusalGoesOnAsItIs(): void
    {
        $transactions = new DoctrineTransactions($this->entityManager(true), new AfterCommit());

        $this->expectException(DeadlockException::class);
        $transactions->run(static fn() => throw self::deadlock());
    }

    /**
     * PLAN 1224, 1227: an add-on told of an order fails, of a conflict or of anything else. The order is kept, so
     * the caller is given it: told of a failure, they would place it again.
     */
    public function testAFailureAfterTheCommitIsLoggedAndTheSavedAnswerStands(): void
    {
        foreach ([self::deadlock(), new ChangedMeanwhile(), new Contention(), new \RuntimeException('An add-on failed.')] as $failure) {
            $after = new AfterCommit();
            $logger = self::createMock(LoggerInterface::class);
            $logger->expects(self::once())->method('error')->with(self::stringContains('commit'), self::callback(static fn(array $context): bool => $context['exception'] === $failure));
            $transactions = new DoctrineTransactions($this->entityManager(false), $after, $logger);
            $tries = 0;

            $result = $transactions->run(static function () use ($after, $failure, &$tries): string {
                ++$tries;
                $after->defer(static fn() => throw $failure);

                return 'placed';
            });

            self::assertSame(['placed', 1], [$result, $tries], $failure::class);
        }
    }

    private function entityManager(bool $inTransaction): EntityManagerInterface
    {
        $connection = self::createStub(Connection::class);
        $connection->method('isTransactionActive')->willReturn($inTransaction);
        $connection->method('getTransactionNestingLevel')->willReturn($inTransaction ? 1 : 0);
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);

        return $entityManager;
    }

    private static function changedSinceRead(): DbalDriverException
    {
        return new DbalDriverException(new class ('Record has changed since last read in table', 1020) extends \RuntimeException implements DriverException {
            public function getSQLState(): string
            {
                return 'HY000';
            }
        }, null);
    }

    private static function deadlock(): DeadlockException
    {
        return new DeadlockException(new class ('Deadlock found when trying to get lock') extends \RuntimeException implements DriverException {
            public function getSQLState(): string
            {
                return '40001';
            }
        }, null);
    }
}
