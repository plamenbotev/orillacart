<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Domain\Maker;
use OrillaCart\Catalog\Domain\MakerRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;

final class InMemoryMakerRepository implements MakerRepository
{
    /** @var array<int, Maker> */
    private array $makers = [];
    private int $nextId = 1;

    public function __construct(private readonly ?ImmediateTransactions $transactions = null) {}

    public function all(): array
    {
        $makers = array_values($this->makers);
        // By name as the column's _ci collation sorts, then the first made first.
        usort($makers, static fn(Maker $a, Maker $b): int => [MappedKeys::order($a->name(), $b->name()), $a->id()] <=> [0, $b->id()]);

        return $makers;
    }

    public function find(int $id): ?Maker
    {
        return $this->makers[$id] ?? null;
    }

    public function save(Maker $maker): void
    {
        $this->transactions?->written('A maker');
        MappedKeys::refuseTooLong($maker);
        $id = new \ReflectionProperty(Maker::class, 'id');
        if ($id->getValue($maker) === null) {
            $id->setValue($maker, $this->nextId++);
        }
        $this->makers[$maker->id()] = $maker;
    }

    public function delete(Maker $maker): void
    {
        $this->transactions?->written('A maker');
        // The table's foreign key refuses it, as MySQL's does.
        if (array_any($this->makers, static fn(Maker $other): bool => $other->responsibleId() === $maker->id())) {
            throw new \RuntimeException('Another maker names it as its responsible person.');
        }
        unset($this->makers[$maker->id()]);
    }
}
