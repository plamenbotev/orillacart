<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Search;

use OrillaCart\Search\Domain\SearchFilterRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Search\InMemorySearchFilters;
use OrillaCart\Tests\Fixtures\Search\SearchFilterRepositoryContract;

/** The tests' search filters, to the same contract as MySQL's (DoctrineSearchFilterRepositoryTest). */
final class InMemorySearchFiltersTest extends SearchFilterRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemorySearchFilters $filters;

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
        $this->filters = new InMemorySearchFilters();
        $this->filters->transactions = $this->transactions;
    }

    protected function filters(): SearchFilterRepository
    {
        return $this->filters;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
