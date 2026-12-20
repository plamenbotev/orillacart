<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Persistence;

use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shipping\Domain\ShippingClassRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Shared\TransactionsContract;
use OrillaCart\Tests\Fixtures\Shipping\InMemoryShippingClassRepository;

/** The tests' transactions, to the same contract as MySQL's (DoctrineTransactionsContractTest). */
final class ImmediateTransactionsTest extends TransactionsContract
{
    private ImmediateTransactions $transactions;
    private InMemoryShippingClassRepository $classes;

    protected function setUp(): void
    {
        $this->classes = new InMemoryShippingClassRepository();
        $this->classes->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function shopTransactions(): Transactions
    {
        return $this->transactions;
    }

    protected function classes(): ShippingClassRepository
    {
        return $this->classes;
    }

    protected function forget(): void {}
}
