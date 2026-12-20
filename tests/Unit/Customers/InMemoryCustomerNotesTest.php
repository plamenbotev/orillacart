<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Customers;

use OrillaCart\Customers\Domain\CustomerNoteRepository;
use OrillaCart\Tests\Fixtures\Customers\CustomerNoteRepositoryContract;
use OrillaCart\Tests\Fixtures\Customers\InMemoryCustomerNotes;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' notes about customers, to the same contract as MySQL's (DoctrineCustomerNoteRepositoryTest). */
final class InMemoryCustomerNotesTest extends CustomerNoteRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryCustomerNotes $notes;

    protected function setUp(): void
    {
        $this->notes = new InMemoryCustomerNotes();
        $this->notes->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function notes(): CustomerNoteRepository
    {
        return $this->notes;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
