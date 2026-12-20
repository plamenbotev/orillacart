<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Search;

use OrillaCart\Search\Domain\CategoryFilters;
use OrillaCart\Search\Domain\CategoryFiltersRepository;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/** The filters each category chose, in memory. */
final class InMemoryCategoryFilters implements CategoryFiltersRepository
{
    use WrittenInTransactions;

    /** @var array<int, CategoryFilters> */
    private array $chosen = [];

    public function ofCategories(array $categoryIds): array
    {
        return array_intersect_key($this->chosen, array_flip($categoryIds));
    }

    public function save(CategoryFilters $filters): void
    {
        MappedKeys::refuseDuplicate($filters, $this->chosen);
        $this->written('A category\'s filters');
        $this->chosen[$filters->categoryId()] = $filters;
    }

    public function remove(int $categoryId): void
    {
        $this->written('A category\'s filters');
        unset($this->chosen[$categoryId]);
    }
}
