<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Search\Domain\CategoryFiltersRepository;
use OrillaCart\Search\Infrastructure\Doctrine\DoctrineCategoryFiltersRepository;
use OrillaCart\Tests\Fixtures\Search\CategoryFiltersRepositoryContract;

/** The choices of filters by category in MySQL, to the same contract as the tests' (InMemoryCategoryFiltersTest). */
final class DoctrineCategoryFiltersRepositoryTest extends CategoryFiltersRepositoryContract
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

    protected function categoryFilters(): CategoryFiltersRepository
    {
        return new DoctrineCategoryFiltersRepository($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('search_category_filters', 'category_id BETWEEN %d AND %d', self::CATEGORY, self::CATEGORY + 9);
    }
}
