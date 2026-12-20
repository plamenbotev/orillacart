<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Persistence;

use OrillaCart\Shared\Persistence\OnceKept;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Shared\OnceKeptContract;

/** What waits in the tests' transactions, to the same contract as MySQL's (AfterCommitContractTest). */
final class ImmediateOnceKeptTest extends OnceKeptContract
{
    private ImmediateTransactions $transactions;

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
    }

    protected function onceKept(): OnceKept
    {
        return $this->transactions;
    }

    protected function shopTransactions(): Transactions
    {
        return $this->transactions;
    }
}
