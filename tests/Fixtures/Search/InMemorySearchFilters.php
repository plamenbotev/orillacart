<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Search;

use OrillaCart\Search\Domain\SearchFilter;
use OrillaCart\Search\Domain\SearchFilterRepository;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/** The shop's search filters in memory, one to a key as the table has them. */
final class InMemorySearchFilters implements SearchFilterRepository
{
    use WrittenInTransactions;

    /** @var array<int, SearchFilter> */
    private array $filters = [];
    /** The last id given: as AUTO_INCREMENT, never one given before, even of a filter removed. */
    private int $lastId = 0;

    public function all(): array
    {
        $all = array_values($this->filters);
        // By label as the table's _ci collation orders it: "colour" before "Width".
        usort($all, static fn(SearchFilter $a, SearchFilter $b): int => $a->position() !== $b->position() ? $a->position() <=> $b->position() : MappedKeys::order($a->label(), $b->label()));

        return $all;
    }

    public function find(int $id): ?SearchFilter
    {
        return $this->filters[$id] ?? null;
    }

    public function isKeyTaken(string $key, ?int $exceptId = null): bool
    {
        foreach ($this->filters as $id => $filter) {
            if ($filter->key() === $key && $id !== $exceptId) {
                return true;
            }
        }

        return false;
    }

    public function save(SearchFilter $filter): void
    {
        $this->written('A search filter');
        MappedKeys::refuseDuplicate($filter, $this->filters);
        $id = new \ReflectionProperty(SearchFilter::class, 'id');
        if ($id->getValue($filter) === null) {
            $id->setValue($filter, ++$this->lastId);
        }
        $this->filters[$filter->id()] = $filter;
    }

    public function remove(SearchFilter $filter): void
    {
        $this->written('A search filter');
        unset($this->filters[$filter->id()]);
    }
}
