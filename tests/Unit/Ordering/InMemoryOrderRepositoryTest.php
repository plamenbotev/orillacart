<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Ordering;

use OrillaCart\Ordering\Domain\OrderRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Ordering\InMemoryOrderRepository;
use OrillaCart\Tests\Fixtures\Ordering\OrderRepositoryContract;

/** The tests' orders, to the same contract as MySQL's (DoctrineOrderRepositoryTest). */
final class InMemoryOrderRepositoryTest extends OrderRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryOrderRepository $orders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orders = new InMemoryOrderRepository($this->transactions = new ImmediateTransactions());
    }

    protected function orders(): OrderRepository
    {
        return $this->orders;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void
    {
        // Nothing is kept apart from the store itself.
    }
}
