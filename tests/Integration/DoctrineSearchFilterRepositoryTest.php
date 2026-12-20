<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Search\Domain\SearchFilterRepository;
use OrillaCart\Search\Infrastructure\Doctrine\DoctrineSearchFilterRepository;
use OrillaCart\Tests\Fixtures\Search\SearchFilterRepositoryContract;

/** The search filters in MySQL, to the same contract as the tests' (InMemorySearchFiltersTest). */
final class DoctrineSearchFilterRepositoryTest extends SearchFilterRepositoryContract
{
    use ContractInMySql;

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function filters(): SearchFilterRepository
    {
        return new DoctrineSearchFilterRepository($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('search_filters', 'filter_key LIKE %s', self::PREFIX . '%');
    }
}
