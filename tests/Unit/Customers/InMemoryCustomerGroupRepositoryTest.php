<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Customers;

use OrillaCart\Customers\Domain\CustomerGroupRepository;
use OrillaCart\Tests\Fixtures\Customers\CustomerGroupRepositoryContract;
use OrillaCart\Tests\Fixtures\Customers\InMemoryCustomerGroupRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' customer groups, to the same contract as MySQL's (DoctrineCustomerGroupRepositoryTest). */
final class InMemoryCustomerGroupRepositoryTest extends CustomerGroupRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryCustomerGroupRepository $groups;

    protected function setUp(): void
    {
        $this->groups = new InMemoryCustomerGroupRepository();
        $this->groups->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function customerGroups(): CustomerGroupRepository
    {
        return $this->groups;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
