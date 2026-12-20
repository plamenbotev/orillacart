<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Search;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Search\Domain\SearchFilter;
use OrillaCart\Search\Domain\SearchFilterRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the shop's search filters does, MySQL's and the tests' alike (PLAN 1160): the filters by
 * position, then by label as the database's collation orders it; a key is one filter's; a filter is found by its
 * id until removed, and one saved later never takes the id of one removed.
 */
abstract class SearchFilterRepositoryContract extends TestCase
{
    /** Keys no shop gives, so a test on a site with filters of its own sees only its own. */
    protected const string PREFIX = 'c1160-';

    abstract protected function filters(): SearchFilterRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testFiltersAreListedByPositionThenByLabelAsTheCollationOrdersIt(): void
    {
        $this->saved('Width', 'width', 1);
        $this->saved('colour', 'colour', 0);
        $this->saved('Brand', 'brand', 0);
        $this->saved('size', 'size', 1);
        $this->forget();

        self::assertSame(['Brand', 'colour', 'size', 'Width'], array_map(static fn(SearchFilter $filter): string => $filter->label(), $this->own()), 'by position, then by label whatever its letter case');
    }

    public function testAKeyIsOneFiltersAndAFilterIsFoundByItsIdAsLastSaved(): void
    {
        $size = $this->saved('Size', 'size');
        $this->forget();
        $filters = $this->filters();

        self::assertTrue($filters->isKeyTaken(self::PREFIX . 'size'));
        self::assertFalse($filters->isKeyTaken(self::PREFIX . 'size', $size), 'not by the filter itself');
        self::assertFalse($filters->isKeyTaken(self::PREFIX . 'colour'));

        $filter = $filters->find($size);
        self::assertNotNull($filter);
        $filter->change('Size of the shoe', self::PREFIX . 'shoe-size', ['Size', 'Shoe size'], 3);
        $this->inTransaction(static fn() => $filters->save($filter));
        $this->forget();
        $filter = $this->filters()->find($size);
        self::assertNotNull($filter);
        self::assertSame(['Size of the shoe', self::PREFIX . 'shoe-size', ['Size', 'Shoe size'], 3], [$filter->label(), $filter->key(), $filter->attributes(), $filter->position()]);
        self::assertFalse($this->filters()->isKeyTaken(self::PREFIX . 'size'), 'its old key is free again');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved('Shoe size', 'shoe-size');
    }

    public function testARemovedFilterIsGoneAndOneSavedLaterHasAnIdOfItsOwn(): void
    {
        $size = $this->saved('Size', 'size');
        $colour = $this->saved('Colour', 'colour');
        $this->forget();
        $filters = $this->filters();
        $removed = $filters->find($size);
        self::assertNotNull($removed);
        $this->inTransaction(static fn() => $filters->remove($removed));
        $this->forget();

        $brand = $this->saved('Brand', 'brand');
        $this->forget();

        self::assertNull($this->filters()->find($size));
        self::assertNotContains($brand, [$size, $colour], 'a new id, not one in use or removed');
        self::assertSame('Colour', $this->filters()->find($colour)?->label(), 'the filter kept is untouched');
        self::assertSame(['Brand', 'Colour'], array_map(static fn(SearchFilter $filter): string => $filter->label(), $this->own()));
        self::assertFalse($this->filters()->isKeyTaken(self::PREFIX . 'size'));
    }

    /** @return int the filter's id */
    private function saved(string $label, string $key, int $position = 0): int
    {
        $filters = $this->filters();
        $filter = new SearchFilter($label, self::PREFIX . $key, [$label], $position);
        $this->inTransaction(static fn() => $filters->save($filter));

        return $filter->id();
    }

    /** @return list<SearchFilter> the test's own, in the order listed */
    private function own(): array
    {
        return array_values(array_filter($this->filters()->all(), static fn(SearchFilter $filter): bool => str_starts_with($filter->key(), self::PREFIX)));
    }
}
