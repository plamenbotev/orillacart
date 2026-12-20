<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Search;

use OrillaCart\Search\Domain\CategoryFiltersRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Search\CategoryFiltersRepositoryContract;
use OrillaCart\Tests\Fixtures\Search\InMemoryCategoryFilters;

/** The tests' choices of filters by category, to the same contract as MySQL's (DoctrineCategoryFiltersRepositoryTest). */
final class InMemoryCategoryFiltersTest extends CategoryFiltersRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryCategoryFilters $filters;

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
        $this->filters = new InMemoryCategoryFilters();
        $this->filters->transactions = $this->transactions;
    }

    protected function categoryFilters(): CategoryFiltersRepository
    {
        return $this->filters;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
