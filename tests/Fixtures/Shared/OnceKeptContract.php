<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Persistence\OnceKept;
use OrillaCart\Shared\Persistence\Transactions;
use PHPUnit\Framework\TestCase;

/**
 * What waits for the database to keep a transaction's work, MySQL's and the tests' alike (PLAN 1160): it runs once
 * the outermost transaction commits, never for work rolled back (the transaction's or a savepoint's), at once
 * outside any, and one that fails keeps neither the rest from running nor the work from being kept.
 */
abstract class OnceKeptContract extends TestCase
{
    abstract protected function onceKept(): OnceKept;

    /** The transactions it waits for. */
    abstract protected function shopTransactions(): Transactions;

    public function testItRunsAtOnceOutsideATransactionAndElseOnceTheOutermostIsKept(): void
    {
        $kept = $this->onceKept();
        $transactions = $this->shopTransactions();
        $ran = self::log();

        $kept->defer(static function () use ($ran): void {
            $ran[] = 'outside';
        });
        self::assertSame(['outside'], $ran->getArrayCopy(), 'at once');

        $transactions->run(static function () use ($kept, $transactions, $ran): void {
            $transactions->run(static function () use ($kept, $transactions, $ran): void {
                $kept->defer(static function () use ($ran, $transactions): void {
                    $ran[] = 'kept: ' . ($transactions->isOpen() ? 'open' : 'ended');
                });
            });
            self::assertSame(['outside'], $ran->getArrayCopy(), 'not when the savepoint ends');
        });

        self::assertSame(['outside', 'kept: ended'], $ran->getArrayCopy());
    }

    public function testWorkRolledBackRunsNothingThatWaitedForIt(): void
    {
        $kept = $this->onceKept();
        $transactions = $this->shopTransactions();
        $ran = self::log();

        try {
            $transactions->run(static function () use ($kept, $transactions, $ran): never {
                // Kept by its savepoint, then rolled back with the transaction around it.
                $transactions->run(static function () use ($kept, $ran): void {
                    $kept->defer(static function () use ($ran): void {
                        $ran[] = 'savepoint kept';
                    });
                });

                throw new \RuntimeException('refused');
            });
        } catch (\RuntimeException) {
        }

        $transactions->run(static function () use ($kept, $transactions, $ran): void {
            try {
                $transactions->run(static function () use ($kept, $ran): never {
                    $kept->defer(static function () use ($ran): void {
                        $ran[] = 'savepoint rolled back';
                    });

                    throw new \RuntimeException('refused');
                });
            } catch (\RuntimeException) {
            }
            $kept->defer(static function () use ($ran): void {
                $ran[] = 'outer kept';
            });
        });

        self::assertSame(['outer kept'], $ran->getArrayCopy());
    }

    public function testOneThatFailsKeepsNeitherTheRestFromRunningNorTheWorkFromBeingKept(): void
    {
        $kept = $this->onceKept();
        $transactions = $this->shopTransactions();
        $ran = self::log();

        try {
            $transactions->run(static function () use ($kept, $ran): void {
                $kept->defer(static fn() => throw new \LogicException('a listener fails'));
                $kept->defer(static function () use ($ran): void {
                    $ran[] = 'the next listener';
                });
            });
            self::fail('the failure is told once the rest ran');
        } catch (\LogicException $e) {
            self::assertSame('a listener fails', $e->getMessage());
        }

        self::assertSame(['the next listener'], $ran->getArrayCopy());
        self::assertFalse($transactions->isOpen());
    }

    /** @return \ArrayObject<int, string> what ran, in order */
    private static function log(): \ArrayObject
    {
        /** @var \ArrayObject<int, string> */
        return new \ArrayObject();
    }
}
