<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Inventory;

use OrillaCart\Inventory\Domain\Stockroom;
use OrillaCart\Inventory\Domain\StockroomRepository;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

final class InMemoryStockroomRepository implements StockroomRepository
{
    use WrittenInTransactions;

    /** @var array<int, Stockroom> */
    private array $stockrooms = [];
    private int $nextId = 1;

    /**
     * @param \Closure(Stockroom): void $onRemove what the database's ON DELETE CASCADE would do
     */
    public function __construct(private readonly ?\Closure $onRemove = null) {}

    public function all(): array
    {
        $stockrooms = array_values($this->stockrooms);
        // By name as MySQL's _ci collation sorts it, letter case aside, then by id (PLAN 1160).
        usort($stockrooms, static fn(Stockroom $a, Stockroom $b): int => [MappedKeys::order($a->details()->name, $b->details()->name), $a->id()] <=> [0, $b->id()]);

        return $stockrooms;
    }

    public function find(int $id): ?Stockroom
    {
        return $this->stockrooms[$id] ?? null;
    }

    public function save(Stockroom $stockroom): void
    {
        MappedKeys::refuseTooLong($stockroom);
        $this->written('A stockroom');
        $id = new \ReflectionProperty(Stockroom::class, 'id');
        if ($id->getValue($stockroom) === null) {
            $id->setValue($stockroom, $this->nextId++);
        }
        $this->stockrooms[$stockroom->id()] = $stockroom;
    }

    public function remove(Stockroom $stockroom): void
    {
        $this->written('A stockroom');
        unset($this->stockrooms[$stockroom->id()]);
        if ($this->onRemove !== null) {
            ($this->onRemove)($stockroom);
        }
    }
}
