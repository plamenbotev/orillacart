<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Invoicing\Domain\InvoiceRepository;
use OrillaCart\Invoicing\Infrastructure\Doctrine\DoctrineInvoiceRepository;
use OrillaCart\Tests\Fixtures\Invoicing\InvoiceRepositoryContract;

/** The invoices in MySQL, to the same contract as the tests' (InMemoryInvoicesTest). */
final class DoctrineInvoiceRepositoryTest extends InvoiceRepositoryContract
{
    use ContractInMySql;

    protected function tearDown(): void
    {
        // The run's invoices go with its orders; its series by their names.
        $this->deleteOrders();
        $this->deleteOwn('invoice_counters', 'series LIKE %s', $this->tag() . '%');
    }

    protected function invoices(): InvoiceRepository
    {
        return new DoctrineInvoiceRepository($this->entities());
    }
}
