<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Persistence\ChangedMeanwhile;
use OrillaCart\Shared\Persistence\Contention;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shipping\Domain\ShippingClass;
use OrillaCart\Shipping\Domain\ShippingClassRepository;
use PHPUnit\Framework\TestCase;

/**
 * What the shop's transactions do, MySQL's and the tests' alike (PLAN 1160): the work is kept whole or not at all,
 * a failed savepoint undoes its own part only, what waits for the end runs once the outermost transaction ends
 * whatever its outcome, and a record changed meanwhile is tried once more. A store of shipping classes stands for
 * any of the shop's stores: what it holds is what the database would.
 */
abstract class TransactionsContract extends TestCase
{
    /** Names no shop gives, so a test on a site with classes of its own sees only its own. */
    protected const string PREFIX = 'Contract transaction ';

    abstract protected function shopTransactions(): Transactions;

    /** A store the work writes to, given these transactions. */
    abstract protected function classes(): ShippingClassRepository;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testTheWorkIsKeptAndItsAnswerGivenBack(): void
    {
        $transactions = $this->shopTransactions();
        $classes = $this->classes();

        $answer = $transactions->run(static function () use ($classes): string {
            $classes->save(new ShippingClass(self::PREFIX . 'kept'));

            return 'done';
        });
        $this->forget();

        self::assertSame('done', $answer);
        self::assertSame([self::PREFIX . 'kept'], $this->names());
    }

    public function testWorkThatFailsKeepsNothingAndItsFailureGoesOn(): void
    {
        $transactions = $this->shopTransactions();
        $classes = $this->classes();
        $failure = new \RuntimeException('refused');
        $caught = null;

        try {
            $transactions->run(static function () use ($transactions, $classes, $failure): never {
                $classes->save(new ShippingClass(self::PREFIX . 'outer'));
                $transactions->run(static fn() => $classes->save(new ShippingClass(self::PREFIX . 'inner')));

                throw $failure;
            });
        } catch (\RuntimeException $e) {
            $caught = $e;
        }
        self::assertSame($failure, $caught, 'the work\'s own failure goes on, not another in its place');
        $this->forget();

        self::assertSame([], $this->names(), 'nothing of it is kept, not even what a savepoint inside it kept');
        self::assertFalse($transactions->isOpen());
    }

    public function testASavepointThatFailsUndoesItsOwnPartOnlyAndTheWorkAroundItGoesOn(): void
    {
        $transactions = $this->shopTransactions();
        $classes = $this->classes();
        $first = new ShippingClass(self::PREFIX . 'first');
        $transactions->run(static fn() => $classes->save($first));
        $id = $first->id();

        $transactions->run(static function () use ($transactions, $classes, $id): void {
            $classes->save(new ShippingClass(self::PREFIX . 'before'));
            try {
                $transactions->run(static function () use ($classes, $id): never {
                    $classes->save(new ShippingClass(self::PREFIX . 'undone'));
                    $changed = $classes->find($id);
                    self::assertNotNull($changed);
                    $changed->rename(self::PREFIX . 'renamed');
                    $classes->save($changed);

                    throw new \RuntimeException('refused');
                });
            } catch (\RuntimeException) {
                // Refused: the work around it goes on.
            }
            self::assertTrue($transactions->isOpen(), 'still in the outer transaction');
            $classes->save(new ShippingClass(self::PREFIX . 'after'));
        });
        $this->forget();

        self::assertSame([self::PREFIX . 'after', self::PREFIX . 'before', self::PREFIX . 'first'], $this->names(), 'the savepoint\'s class is gone, its rename undone');
    }

    public function testItIsOpenOnlyWhileWorkRuns(): void
    {
        $transactions = $this->shopTransactions();
        self::assertFalse($transactions->isOpen());

        $seen = $transactions->run(static fn(): array => [$transactions->isOpen(), $transactions->run(static fn(): bool => $transactions->isOpen())]);
        self::assertSame([true, true], $seen);
        self::assertFalse($transactions->isOpen());

        try {
            $transactions->run(static fn() => throw new \RuntimeException('refused'));
        } catch (\RuntimeException) {
        }
        self::assertFalse($transactions->isOpen(), 'nor after work that failed');
    }

    public function testWhatWaitsForTheEndRunsOnceTheOutermostEndsWhateverItsOutcome(): void
    {
        $transactions = $this->shopTransactions();
        $classes = $this->classes();
        $ran = self::log();

        $transactions->afterwards(static function () use ($ran): void {
            $ran[] = 'outside: at once';
        });
        self::assertSame(['outside: at once'], $ran->getArrayCopy());

        $transactions->run(static function () use ($transactions, $ran): void {
            $transactions->run(static function () use ($transactions, $ran): void {
                $transactions->afterwards(static function () use ($ran, $transactions): void {
                    $ran[] = 'kept: ' . ($transactions->isOpen() ? 'open' : 'ended');
                });
            });
            self::assertSame(['outside: at once'], $ran->getArrayCopy(), 'not when the savepoint ends');
        });
        self::assertSame(['outside: at once', 'kept: ended'], $ran->getArrayCopy());

        try {
            $transactions->run(static function () use ($transactions, $classes, $ran): never {
                $classes->save(new ShippingClass(self::PREFIX . 'undone'));
                try {
                    $transactions->run(static function () use ($transactions, $classes, $ran): never {
                        $transactions->afterwards(static function () use ($transactions, $classes, $ran): void {
                            $ran[] = 'rolled back: ' . ($transactions->isOpen() ? 'open' : 'ended');
                            // What must be kept whatever the outcome writes in a transaction of its own.
                            $transactions->run(static fn() => $classes->save(new ShippingClass(self::PREFIX . 'counted')));
                        });

                        throw new \RuntimeException('the savepoint fails');
                    });
                } catch (\RuntimeException) {
                }

                throw new \RuntimeException('and the work around it');
            });
        } catch (\RuntimeException) {
        }
        $this->forget();

        self::assertSame(['outside: at once', 'kept: ended', 'rolled back: ended'], $ran->getArrayCopy(), 'once, after the rollback, though its savepoint failed too');
        self::assertSame([self::PREFIX . 'counted'], $this->names(), 'what it wrote is kept, the work it waited for is not');
    }

    public function testAFailureOfWhatWaitedNeitherHidesTheWorksFailureNorStopsTheRest(): void
    {
        $transactions = $this->shopTransactions();
        $classes = $this->classes();
        $ran = self::log();
        $failure = new \RuntimeException('the work fails');

        try {
            $transactions->run(static function () use ($transactions, $ran, $failure): never {
                $transactions->afterwards(static fn() => throw new \LogicException('what waited fails'));
                $transactions->afterwards(static function () use ($ran): void {
                    $ran[] = 'after a rollback';
                });

                throw $failure;
            });
        } catch (\Throwable $e) {
            self::assertSame($failure, $e, 'the work\'s failure is what the caller hears of');
        }
        self::assertSame(['after a rollback'], $ran->getArrayCopy());

        try {
            $transactions->run(static function () use ($transactions, $classes, $ran): void {
                $classes->save(new ShippingClass(self::PREFIX . 'kept'));
                $transactions->afterwards(static fn() => throw new \LogicException('what waited fails'));
                $transactions->afterwards(static function () use ($ran): void {
                    $ran[] = 'after a commit';
                });
            });
            self::fail('the failure of what waited is told once the rest ran');
        } catch (\LogicException $e) {
            self::assertSame('what waited fails', $e->getMessage());
        }
        $this->forget();

        self::assertSame(['after a rollback', 'after a commit'], $ran->getArrayCopy(), 'the rest still ran');
        self::assertSame([self::PREFIX . 'kept'], $this->names(), 'the work stays kept');
        self::assertFalse($transactions->isOpen());
    }

    public function testWorkRefusedForARecordChangedMeanwhileIsTriedOnceMore(): void
    {
        $transactions = $this->shopTransactions();
        $classes = $this->classes();
        $tries = self::log();

        $answer = $transactions->runRetrying(static function () use ($classes, $tries): int {
            $tries[] = 'a try';
            $classes->save(new ShippingClass(self::PREFIX . 'try ' . \count($tries)));
            if (\count($tries) === 1) {
                throw new ChangedMeanwhile();
            }

            return \count($tries);
        });
        $this->forget();

        self::assertSame(2, $answer);
        self::assertSame([self::PREFIX . 'try 2'], $this->names(), 'the first try\'s writes are undone before the second');
    }

    public function testAConflictAfterCommitCannotRepeatTheWorkOrRefuseItsAnswer(): void
    {
        $transactions = $this->shopTransactions();
        $classes = $this->classes();
        $tries = self::log();

        $answer = $transactions->runRetrying(static function () use ($transactions, $classes, $tries): int {
            $tries[] = 'a try';
            $classes->save(new ShippingClass(self::PREFIX . 'kept ' . \count($tries)));
            $transactions->afterwards(static fn() => throw new ChangedMeanwhile());

            return \count($tries);
        });
        $this->forget();

        self::assertSame(1, $answer);
        self::assertSame([self::PREFIX . 'kept 1'], $this->names());
        self::assertFalse($transactions->isOpen());
    }

    public function testALaterTransactionThatExhaustsItsRetriesCannotRefuseTheFirstOne(): void
    {
        $transactions = $this->shopTransactions();
        $answer = $transactions->runRetrying(static function () use ($transactions): string {
            $transactions->afterwards(static fn() => throw new Contention());

            return 'kept';
        });

        self::assertSame('kept', $answer);
    }

    public function testATryThatFailsTwiceOrForAnotherReasonIsNotTriedAgain(): void
    {
        $transactions = $this->shopTransactions();
        $tries = self::log();

        try {
            $transactions->runRetrying(static function () use ($tries): never {
                $tries[] = 'a try';

                throw new ChangedMeanwhile();
            });
        } catch (ChangedMeanwhile) {
            $tries[] = 'refused';
        }
        self::assertCount(3, $tries, 'once more, then the refusal to look again');

        $tries = self::log();
        try {
            $transactions->runRetrying(static function () use ($tries): never {
                $tries[] = 'a try';

                throw new \RuntimeException('refused');
            });
        } catch (\RuntimeException) {
            $tries[] = 'refused';
        }
        self::assertCount(2, $tries, 'a refusal is not tried again');

        $tries = self::log();
        try {
            $transactions->run(static function () use ($transactions, $tries): void {
                $transactions->runRetrying(static function () use ($tries): never {
                    $tries[] = 'a try';

                    throw new ChangedMeanwhile();
                });
            });
        } catch (ChangedMeanwhile) {
            $tries[] = 'refused';
        }
        self::assertCount(2, $tries, 'inside other work only the outermost transaction can be tried again');
    }

    /** @return list<string> the names of the test's own classes, in the store's order */
    private function names(): array
    {
        return array_values(array_filter(array_map(static fn(ShippingClass $class): string => $class->name(), $this->classes()->all()), static fn(string $name): bool => str_starts_with($name, self::PREFIX)));
    }

    /** @return \ArrayObject<int, string> what ran, in order */
    private static function log(): \ArrayObject
    {
        /** @var \ArrayObject<int, string> */
        return new \ArrayObject();
    }
}
