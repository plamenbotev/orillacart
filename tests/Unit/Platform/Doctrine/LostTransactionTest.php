<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Doctrine;

use Doctrine\DBAL\Driver\Exception as DriverException;
use OrillaCart\Platform\Doctrine\StrictMysqli\LostTransaction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** PLAN 1013: a transaction the database gave up is known as lost until the code rolls it back. */
final class LostTransactionTest extends TestCase
{
    /** @return iterable<string, array{int}> */
    public static function givenUp(): iterable
    {
        yield 'a deadlock' => [1213];
        yield 'MariaDB: the record changed since it was read' => [1020];
    }

    #[DataProvider('givenUp')]
    public function testNothingMoreRunsInATransactionTheDatabaseGaveUp(int $code): void
    {
        $transaction = new LostTransaction();
        $transaction->began();
        $lost = self::error($code);
        self::assertSame($lost, self::refusal($transaction, static fn() => throw $lost), 'the error is the caller\'s to hear');
        self::assertTrue($transaction->isLost());

        $ran = false;
        $refusal = self::refusal($transaction, static function () use (&$ran): void {
            $ran = true;
        });
        self::assertSame($lost, $refusal, 'refused with the error that lost it, which is tried again');
        self::assertFalse($ran, 'a statement after it would be kept on its own, outside any transaction');

        $transaction->ended();
        self::assertFalse($transaction->isLost());
        self::assertSame('ran', $transaction->during(static fn(): string => 'ran'), 'rolled back, the connection works on');
    }

    public function testAnotherErrorLeavesTheTransactionToGoOn(): void
    {
        $transaction = new LostTransaction();
        $transaction->began();
        // A duplicate key: the statement failed, its transaction stands.
        self::assertNotNull(self::refusal($transaction, static fn() => throw self::error(1062)));

        self::assertFalse($transaction->isLost());
        self::assertSame('ran', $transaction->during(static fn(): string => 'ran'));
    }

    public function testOutsideATransactionADeadlockLosesTheStatementAlone(): void
    {
        $transaction = new LostTransaction();
        self::assertNotNull(self::refusal($transaction, static fn() => throw self::error(1213)));

        self::assertFalse($transaction->isLost());
    }

    public function testANewTransactionStartsWhole(): void
    {
        $transaction = new LostTransaction();
        $transaction->began();
        self::assertNotNull(self::refusal($transaction, static fn() => throw self::error(1213)));
        // The commit refused with the error ends the transaction as well.
        $transaction->ended();

        $transaction->began();

        self::assertFalse($transaction->isLost());
    }

    /**
     * PLAN 1150: a second connection on the handle works inside the first one's transaction; what the database gave
     * up, it gave up for both, until the first one rolls back.
     */
    public function testTheHandlesTransactionIsLostForEveryConnectionOnIt(): void
    {
        $handle = new \stdClass();
        $first = LostTransaction::on($handle);
        $first->began();
        $second = LostTransaction::on($handle);
        self::assertSame($first, $second, 'one transaction a handle');
        $second->began();
        self::assertSame(2, $second->depth());

        self::assertNotNull(self::refusal($second, static fn() => throw self::error(1213)));
        $second->ended();

        self::assertTrue($first->isLost(), 'the first one\'s work is refused too: the database rolled it back');
        self::assertNotSame($first, LostTransaction::on(new \stdClass()), 'another handle has its own');
        $first->ended();
        self::assertFalse($first->isLost());
        self::assertSame(0, $first->depth());
    }

    /**
     * The error the call was refused with, or null when it ran.
     *
     * @param \Closure(): mixed $call
     */
    private static function refusal(LostTransaction $transaction, \Closure $call): ?DriverException
    {
        try {
            $transaction->during($call);
        } catch (DriverException $e) {
            return $e;
        }

        return null;
    }

    private static function error(int $code): DriverException
    {
        return new class ('The database said no.', $code) extends \RuntimeException implements DriverException {
            public function getSQLState(): string
            {
                return '40001';
            }
        };
    }
}
