<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Data\Transactions;
use PHPUnit\Framework\TestCase;

/** Transactions as a plugin has them, the shop's and the tests' alike: all of the work or none, and what waits for it. */
abstract class AddOnTransactionsContract extends TestCase
{
    abstract protected function addOnTransactions(): Transactions;

    public function testTheWorksAnswerIsGivenAndWhatWaitedRunsOnceItIsKept(): void
    {
        $transactions = $this->addOnTransactions();
        /** @var \ArrayObject<int, string> $ran */
        $ran = new \ArrayObject();

        $answer = $transactions->run(static function () use ($transactions, $ran): string {
            $transactions->onceSaved(static fn() => $ran->append('saved'));
            $transactions->afterwards(static fn() => $ran->append('afterwards'));
            $ran->append('work');

            return 'done';
        });

        self::assertSame('done', $answer);
        self::assertSame(['work', 'saved', 'afterwards'], $ran->getArrayCopy());
    }

    public function testRolledBackOnlyWhatRunsWhateverHappensRunsAndTheFailureIsTold(): void
    {
        $transactions = $this->addOnTransactions();
        /** @var \ArrayObject<int, string> $ran */
        $ran = new \ArrayObject();
        try {
            $transactions->run(static function () use ($transactions, $ran): never {
                $transactions->onceSaved(static fn() => $ran->append('saved'));
                $transactions->afterwards(static fn() => $ran->append('afterwards'));

                throw new \DomainException('refused');
            });
        } catch (\DomainException $e) {
            $ran->append($e->getMessage());
        }

        self::assertSame(['afterwards', 'refused'], $ran->getArrayCopy());
    }

    public function testOutsideATransactionNothingWaits(): void
    {
        $transactions = $this->addOnTransactions();
        /** @var \ArrayObject<int, string> $ran */
        $ran = new \ArrayObject();
        $transactions->onceSaved(static fn() => $ran->append('saved'));
        $transactions->afterwards(static fn() => $ran->append('afterwards'));

        self::assertSame(['saved', 'afterwards'], $ran->getArrayCopy());
    }
}
