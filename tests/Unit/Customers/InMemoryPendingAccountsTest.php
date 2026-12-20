<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Customers;

use OrillaCart\Customers\Domain\PendingAccountRepository;
use OrillaCart\Tests\Fixtures\Customers\InMemoryPendingAccounts;
use OrillaCart\Tests\Fixtures\Customers\PendingAccountRepositoryContract;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' accounts waiting for their link, to the same contract as MySQL's (DoctrinePendingAccountRepositoryTest). */
final class InMemoryPendingAccountsTest extends PendingAccountRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryPendingAccounts $accounts;

    protected function setUp(): void
    {
        $this->accounts = new InMemoryPendingAccounts();
        $this->accounts->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function pendingAccounts(): PendingAccountRepository
    {
        return $this->accounts;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
