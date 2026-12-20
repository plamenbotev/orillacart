<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\FlushInTransaction;
use OrillaCart\Shared\Domain\ContractBroken;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1149: a repository that began a transaction of its own around its save satisfied the check, so the work
 * around it committed in pieces. Only the shop's transactions count.
 */
final class FlushInTransactionTest extends TestCase
{
    public function testATransactionARepositoryBeganItselfIsNotTheShops(): void
    {
        [$entityManager] = $this->entityManager();

        $this->expectException(ContractBroken::class);
        new FlushInTransaction()->onFlush(new OnFlushEventArgs($entityManager));
    }

    public function testAFlushInTheShopsTransactionIsKept(): void
    {
        [$entityManager] = $this->entityManager();
        $flushed = false;

        new DoctrineTransactions($entityManager, new AfterCommit())->run(static function () use ($entityManager, &$flushed): void {
            new FlushInTransaction()->onFlush(new OnFlushEventArgs($entityManager));
            $flushed = true;
        });

        self::assertTrue($flushed);
        // Ended with it: a flush after it is outside again.
        $this->expectException(ContractBroken::class);
        new FlushInTransaction()->onFlush(new OnFlushEventArgs($entityManager));
    }

    /** @return array{EntityManagerInterface} one with something to write, its connection in a transaction */
    private function entityManager(): array
    {
        $connection = self::createStub(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('getTransactionNestingLevel')->willReturn(1);
        $work = self::createStub(UnitOfWork::class);
        $work->method('getScheduledEntityInsertions')->willReturn([new \stdClass()]);
        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->method('getUnitOfWork')->willReturn($work);

        return [$entityManager];
    }
}
