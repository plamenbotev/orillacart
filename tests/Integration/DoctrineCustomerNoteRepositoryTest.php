<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Customers\Domain\CustomerNoteRepository;
use OrillaCart\Customers\Infrastructure\Doctrine\DoctrineCustomerNoteRepository;
use OrillaCart\Tests\Fixtures\Customers\CustomerNoteRepositoryContract;

/** The notes about customers in MySQL, to the same contract as the tests' (InMemoryCustomerNotesTest). */
final class DoctrineCustomerNoteRepositoryTest extends CustomerNoteRepositoryContract
{
    use RereadEntities;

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
        return new DoctrineCustomerNoteRepository($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('customer_notes', 'customer_id BETWEEN ' . self::CUSTOMER . ' AND ' . (self::CUSTOMER + 2));
    }
}
