<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shipping;

use OrillaCart\Shipping\Domain\CarrierRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Shipping\CarrierRepositoryContract;
use OrillaCart\Tests\Fixtures\Shipping\InMemoryCarrierRepository;

/** The tests' carriers, to the same contract as MySQL's (DoctrineCarrierRepositoryTest). */
final class InMemoryCarrierRepositoryTest extends CarrierRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryCarrierRepository $carriers;

    protected function setUp(): void
    {
        $this->carriers = new InMemoryCarrierRepository();
        $this->carriers->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function carriers(): CarrierRepository
    {
        return $this->carriers;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
