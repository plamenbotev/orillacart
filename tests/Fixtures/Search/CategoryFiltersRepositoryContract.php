<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Search;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Search\Domain\CategoryFilters;
use OrillaCart\Search\Domain\CategoryFiltersRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the filters each category chose does, MySQL's and the tests' alike (PLAN 1160): those of
 * the categories asked for that chose their own, by category, the filters in their order; a choice replaced when
 * saved again, gone when removed; one choice to a category.
 */
abstract class CategoryFiltersRepositoryContract extends TestCase
{
    /** Categories no shop has. */
    protected const int CATEGORY = 999_999_160;

    abstract protected function categoryFilters(): CategoryFiltersRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testTheChoicesOfTheCategoriesAskedForThatChoseTheirOwn(): void
    {
        $this->saved(new CategoryFilters(self::CATEGORY + 2, [7, 3, 5]));
        $this->saved(new CategoryFilters(self::CATEGORY, []));
        $this->saved(new CategoryFilters(self::CATEGORY + 3, [1]));
        $this->forget();

        $found = $this->categoryFilters()->ofCategories([self::CATEGORY, self::CATEGORY + 1, self::CATEGORY + 2]);
        ksort($found);
        self::assertSame([self::CATEGORY, self::CATEGORY + 2], array_keys($found), 'by category; one that chose none is left out, one not asked for too');
        self::assertSame([[], [7, 3, 5]], [$found[self::CATEGORY]->filterIds(), $found[self::CATEGORY + 2]->filterIds()], 'no filters is a choice; the filters in their order');
        self::assertSame([], $this->categoryFilters()->ofCategories([]));
    }

    public function testAChoiceIsReplacedWhenSavedAgainAndGoneWhenRemoved(): void
    {
        $this->saved(new CategoryFilters(self::CATEGORY, [1, 2]));
        $this->forget();
        $filters = $this->categoryFilters();
        $chosen = $filters->ofCategories([self::CATEGORY])[self::CATEGORY] ?? null;
        self::assertNotNull($chosen);
        $chosen->choose([2, 9]);
        $this->inTransaction(static fn() => $filters->save($chosen));
        $this->forget();
        self::assertSame([2, 9], ($this->categoryFilters()->ofCategories([self::CATEGORY])[self::CATEGORY] ?? null)?->filterIds());

        $filters = $this->categoryFilters();
        $this->inTransaction(static fn() => $filters->remove(self::CATEGORY));
        $this->inTransaction(static fn() => $filters->remove(self::CATEGORY + 1));
        $this->forget();
        self::assertSame([], $this->categoryFilters()->ofCategories([self::CATEGORY, self::CATEGORY + 1]), 'it offers what the one above it does again; removing none is nothing');
    }

    public function testACategoryHasOneChoice(): void
    {
        $this->saved(new CategoryFilters(self::CATEGORY, [1]));
        $this->forget();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved(new CategoryFilters(self::CATEGORY, [2]));
    }

    private function saved(CategoryFilters $chosen): void
    {
        $filters = $this->categoryFilters();
        $this->inTransaction(static fn() => $filters->save($chosen));
    }
}
