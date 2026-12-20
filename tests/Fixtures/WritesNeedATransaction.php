<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures;

/**
 * For a contract of a store whose table the shop changes only in its transactions (design 79, PLAN 1194): each write
 * made outside one is refused, the table's by the write check (WritesInTransaction, FlushInTransaction), the test
 * version's by WrittenInTransactions, so no test passes on a write production would refuse.
 */
trait WritesNeedATransaction
{
    /** @param array<string, \Closure(): mixed> $writes by what they write */
    private static function assertRefusedOutsideATransaction(array $writes): void
    {
        $kept = [];
        foreach ($writes as $what => $write) {
            try {
                $write();
                $kept[] = $what;
            } catch (\LogicException) {
            }
        }

        self::assertSame([], $kept, 'every write outside a transaction is refused');
    }
}
