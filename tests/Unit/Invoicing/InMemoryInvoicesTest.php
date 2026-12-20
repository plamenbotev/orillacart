<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Invoicing;

use OrillaCart\Invoicing\Domain\InvoiceRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Invoicing\InMemoryInvoices;
use OrillaCart\Tests\Fixtures\Invoicing\InvoiceRepositoryContract;

/** The tests' invoices, to the same contract as MySQL's (DoctrineInvoiceRepositoryTest). */
final class InMemoryInvoicesTest extends InvoiceRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryInvoices $invoices;

    protected function setUp(): void
    {
        parent::setUp();
        $this->invoices = new InMemoryInvoices($this->transactions = new ImmediateTransactions());
    }

    protected function invoices(): InvoiceRepository
    {
        return $this->invoices;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
