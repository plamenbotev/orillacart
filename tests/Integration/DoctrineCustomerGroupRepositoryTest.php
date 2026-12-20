<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Customers\Domain\CustomerGroupRepository;
use OrillaCart\Customers\Infrastructure\Doctrine\DoctrineCustomerGroupRepository;
use OrillaCart\Tests\Fixtures\Customers\CustomerGroupRepositoryContract;

/** The customer groups in MySQL, to the same contract as the tests' (InMemoryCustomerGroupRepositoryTest). */
final class DoctrineCustomerGroupRepositoryTest extends CustomerGroupRepositoryContract
{
    use ContractInMySql;

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function customerGroups(): CustomerGroupRepository
    {
        return new DoctrineCustomerGroupRepository($this->entities());
    }

    private function clean(): void
    {
        // Their members go with them (the key's ON DELETE CASCADE).
        $this->deleteOwn('customer_groups', 'name LIKE %s', 'Contract group %');
    }
}
