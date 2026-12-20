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
    private int $tries = 0;

    public function testAnOutermostTransactionTheDatabaseGaveUpOnRunsOnceMore(): void
    {
        $transactions = new DoctrineTransactions($this->entityManager(false), new AfterCommit());
        $tries = 0;

        $result = $transactions->runRetrying(function () use (&$tries): string {
            if (++$tries === 1) {
                throw self::deadlock();
            }

            return 'placed';
        });

        self::assertSame(['placed', 2], [$result, $tries]);
    }

    public function testADeadlockInAListenerAfterTheRetryIsLoggedAndTheSavedAnswerStands(): void
    {
        $after = new AfterCommit();
        $failure = self::deadlock();
        $logger = self::createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(self::stringContains('commit'), self::callback(static fn(array $context): bool => $context['exception'] === $failure));
        $transactions = new DoctrineTransactions($this->entityManager(false), $after, $logger);
        $tries = 0;

        $result = $transactions->runRetrying(static function () use ($after, $failure, &$tries): string {
            if (++$tries === 1) {
                throw new ChangedMeanwhile();
            }
            $after->defer(static fn() => throw $failure);

            return 'placed';
        });

        self::assertSame(['placed', 2], [$result, $tries]);
    }

    public function testTwiceIsAReadableRefusal(): void
    {
        $transactions = new DoctrineTransactions($this->entityManager(false), new AfterCommit());

        $this->expectException(Contention::class);
        $transactions->runRetrying(static fn() => throw self::deadlock());
    }

    /** PLAN 1013: MariaDB's refusal of a row that changed since it was read, which Doctrine has no name for. */
    public function testWorkMariaDbGaveUpForARowThatChangedRunsOnceMore(): void
    {
        $transactions = new DoctrineTransactions($this->entityManager(false), new AfterCommit());
        $tries = 0;

        $result = $transactions->runRetrying(function () use (&$tries): string {
            if (++$tries === 1) {
                throw self::changedSinceRead();
            }

            return 'placed';
        });

        self::assertSame(['placed', 2], [$result, $tries]);

        $this->expectException(Contention::class);
        $transactions->runRetrying(static fn() => throw self::changedSinceRead());
    }

    /**
     * PLAN 1070: a save of a record someone else changed meanwhile (its version moved) is the database giving way:
     * run again, the work reads the record as it is now. Outside runRetrying(), it is a refusal to look again (409).
     */
    public function testASaveOfARecordChangedMeanwhileRunsOnceMore(): void
    {
        $transactions = new DoctrineTransactions($this->entityManager(false), new AfterCommit());
        $tries = 0;

        $result = $transactions->runRetrying(function () use (&$tries): string {
            if (++$tries === 1) {
                throw OptimisticLockException::lockFailed(new \stdClass());
            }

            return 'saved';
        });
        self::assertSame(['saved', 2], [$result, $tries]);
    }

    public function testARecordChangedUnderEveryTryIsARefusalToLookAgainNotABusyDatabase(): void
    {
        $transactions = new DoctrineTransactions($this->entityManager(false), new AfterCommit());

        $this->expectExceptionObject(new ChangedMeanwhile());
        $transactions->runRetrying(static fn() => throw OptimisticLockException::lockFailed(new \stdClass()));
    }

    public function testOutsideRunRetryingARecordChangedMeanwhileIsARefusal(): void
    {
        $transactions = new DoctrineTransactions($this->entityManager(false), new AfterCommit());

        $this->expectExceptionObject(new ChangedMeanwhile());
        $transactions->run(static fn() => throw OptimisticLockException::lockFailed(new \stdClass()));
    }

    public function testAnotherFailureIsNotTriedAgain(): void
    {
        $transactions = new DoctrineTransactions($this->entityManager(false), new AfterCommit());
        $tries = 0;

        try {
            $transactions->runRetrying(function () use (&$tries): never {
                ++$tries;

                throw new \DomainException('Out of stock.');
            });
        } catch (\DomainException) {
        }

        self::assertSame(1, $tries);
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

        $this->expectException(DeadlockException::class);
        new DoctrineTransactions($entityManager, new AfterCommit())->run(static fn(): string => 'placed');
    }

    public function testInsideOtherWorkNothingIsTriedAgain(): void
    {
        $transactions = new DoctrineTransactions($this->entityManager(true), new AfterCommit());

        try {
            $transactions->runRetrying(function (): never {
                ++$this->tries;

                throw self::deadlock();
            });
        } catch (DeadlockException) {
        }

        self::assertSame(1, $this->tries, 'the outermost transaction decides');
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
