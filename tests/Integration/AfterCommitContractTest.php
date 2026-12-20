<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Shared\Persistence\OnceKept;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Tests\Fixtures\Shared\OnceKeptContract;

/** What waits for MySQL to keep a transaction's work, to the same contract as the tests' (ImmediateOnceKeptTest). */
final class AfterCommitContractTest extends OnceKeptContract
{
    use ContractInMySql;

    private ?AfterCommit $after = null;
    private ?DoctrineTransactions $shop = null;

    protected function onceKept(): OnceKept
    {
        // As the container makes it: what waits is the database handle's.
        return $this->after ??= new AfterCommit($this->entities());
    }

    protected function shopTransactions(): Transactions
    {
        $after = $this->onceKept();
        \assert($after instanceof AfterCommit);

        return $this->shop ??= new DoctrineTransactions($this->entities(), $after);
    }
}
