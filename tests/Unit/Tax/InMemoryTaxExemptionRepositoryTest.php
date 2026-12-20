<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tax;

use OrillaCart\Tax\Domain\TaxExemptionRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Tax\InMemoryTaxExemptionRepository;
use OrillaCart\Tests\Fixtures\Tax\TaxExemptionRepositoryContract;

/** The tests' tax exemptions, to the same contract as MySQL's (DoctrineTaxExemptionRepositoryTest). */
final class InMemoryTaxExemptionRepositoryTest extends TaxExemptionRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryTaxExemptionRepository $exemptions;

    protected function setUp(): void
    {
        $this->exemptions = new InMemoryTaxExemptionRepository();
        $this->exemptions->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function exemptions(): TaxExemptionRepository
    {
        return $this->exemptions;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
