<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tax;

use OrillaCart\Tax\Domain\TaxGroupRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Tax\InMemoryTaxGroupRepository;
use OrillaCart\Tests\Fixtures\Tax\TaxGroupRepositoryContract;

/** The tests' tax groups, to the same contract as MySQL's (DoctrineTaxGroupRepositoryTest). */
final class InMemoryTaxGroupRepositoryTest extends TaxGroupRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryTaxGroupRepository $groups;

    protected function setUp(): void
    {
        $this->groups = new InMemoryTaxGroupRepository();
        $this->groups->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function taxGroups(): TaxGroupRepository
    {
        return $this->groups;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
