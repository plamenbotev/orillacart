<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shipping;

use OrillaCart\Shipping\Domain\ConsignmentRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Shipping\ConsignmentRepositoryContract;
use OrillaCart\Tests\Fixtures\Shipping\InMemoryConsignmentRepository;

/** The tests' shipments, to the same contract as MySQL's (DoctrineConsignmentRepositoryTest). */
final class InMemoryConsignmentRepositoryTest extends ConsignmentRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryConsignmentRepository $consignments;

    protected function setUp(): void
    {
        $this->consignments = new InMemoryConsignmentRepository();
        $this->consignments->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function consignments(): ConsignmentRepository
    {
        return $this->consignments;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
