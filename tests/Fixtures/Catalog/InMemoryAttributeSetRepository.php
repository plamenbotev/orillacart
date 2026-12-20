<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Domain\AttributeSet;
use OrillaCart\Catalog\Domain\AttributeSetRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;

final class InMemoryAttributeSetRepository implements AttributeSetRepository
{
    /** @var array<int, AttributeSet> */
    private array $sets = [];
    /** Set, a save or removal outside a transaction fails the test, as Doctrine's FlushInTransaction does (PLAN 1160). */
    public ?ImmediateTransactions $transactions = null;
    /** Set, a removed set leaves the products that used it, as the database's ON DELETE CASCADE takes its rows (PLAN 1160). */
    public ?InMemoryProductRepository $products = null;

    public function __construct(private readonly CatalogIds $ids = new CatalogIds()) {}

    public function all(): array
    {
        $sets = array_values($this->sets);
        // As ORDER BY name, id under the _ci collation: letter case and accents aside.
        usort($sets, static function (AttributeSet $a, AttributeSet $b): int {
            $byName = MappedKeys::order($a->name(), $b->name());

            return $byName !== 0 ? $byName : $a->id() <=> $b->id();
        });

        return $sets;
    }

    public function slice(int $offset, int $limit): array
    {
        return \array_slice($this->all(), max(0, $offset), max(1, $limit));
    }

    public function find(int $id): ?AttributeSet
    {
        return $this->sets[$id] ?? null;
    }

    public function save(AttributeSet $set): void
    {
        $this->transactions?->written('An attribute set');
        MappedKeys::refuseTooLong($set);
        $this->ids->set($set);
        $this->sets[$set->id()] = $set;
    }

    public function remove(AttributeSet $set): void
    {
        $this->transactions?->written('An attribute set');
        unset($this->sets[$set->id()]);
        $this->products?->setRemoved($set);
    }
}
