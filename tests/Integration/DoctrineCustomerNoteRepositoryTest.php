<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Customers\Domain\CustomerNoteRepository;
use OrillaCart\Customers\Infrastructure\Doctrine\DoctrineCustomerNoteRepository;
use OrillaCart\Tests\Fixtures\Customers\CustomerNoteRepositoryContract;

/** The notes about customers in MySQL, to the same contract as the tests' (InMemoryCustomerNotesTest). */
final class DoctrineCustomerNoteRepositoryTest extends CustomerNoteRepositoryContract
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

    protected function notes(): CustomerNoteRepository
    {
        return new DoctrineCustomerNoteRepository($this->entities(), $this->loaded());
    }

    private function clean(): void
    {
        $this->deleteOwn('customer_notes', 'customer_id BETWEEN %d AND %d', self::CUSTOMER, self::CUSTOMER + 2);
    }
}
