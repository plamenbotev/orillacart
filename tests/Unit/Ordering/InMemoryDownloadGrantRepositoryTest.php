<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Ordering;

use OrillaCart\Ordering\Domain\DownloadGrantRepository;
use OrillaCart\Ordering\Domain\OrderRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Ordering\DownloadGrantRepositoryContract;
use OrillaCart\Tests\Fixtures\Ordering\InMemoryDownloadGrantRepository;
use OrillaCart\Tests\Fixtures\Ordering\InMemoryOrderRepository;

/** The tests' download grants, to the same contract as MySQL's (DoctrineDownloadGrantRepositoryTest). */
final class InMemoryDownloadGrantRepositoryTest extends DownloadGrantRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryOrderRepository $orders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orders = new InMemoryOrderRepository($this->transactions = new ImmediateTransactions());
    }

    protected function grants(): DownloadGrantRepository
    {
        $grants = new InMemoryDownloadGrantRepository($this->orders);
        $grants->transactions = $this->transactions;

        return $grants;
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
        // Nothing is kept apart from the orders.
    }
}
