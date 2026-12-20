<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Inventory;

use OrillaCart\Inventory\Domain\MovementSearch;
use OrillaCart\Inventory\Domain\StockItem;
use OrillaCart\Inventory\Domain\StockMovement;
use OrillaCart\Inventory\Domain\StockMovementRepository;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

final class InMemoryStockMovements implements StockMovementRepository
{
    use WrittenInTransactions;

    /** @var list<StockMovement> oldest first */
    public array $movements = [];
    private int $nextId = 1;

    public function add(array $movements): void
    {
        $this->written('A stock movement');
        $id = new \ReflectionProperty(StockMovement::class, 'id');
        foreach ($movements as $movement) {
            $id->setValue($movement, $this->nextId++);
            $this->movements[] = $movement;
        }
    }

    public function forgetBefore(\DateTimeImmutable $before): int
    {
        $this->written('A stock movement');
        $kept = array_values(array_filter($this->movements, static fn(StockMovement $movement): bool => $movement->at() >= $before));
        $gone = \count($this->movements) - \count($kept);
        $this->movements = $kept;

        return $gone;
    }

    public function search(MovementSearch $search, int $offset, int $limit): array
    {
        // Newest first by when they moved, then the one made last, as the database pages them (PLAN 1160).
        $found = $this->matching($search);
        usort($found, static fn(StockMovement $a, StockMovement $b): int => [$b->at(), $b->id()] <=> [$a->at(), $a->id()]);

        return [\array_slice($found, $offset, $limit), \count($found)];
    }

    public function totals(MovementSearch $search): array
    {
        // By stockroom id and reason, under the greatest name the stockroom had, sorted by that name and the
        // reason, as the database groups and sorts them (PLAN 1160): a stockroom renamed meanwhile is still one.
        $totals = [];
        foreach ($this->matching($search) as $movement) {
            $key = $movement->stockroomId() . '|' . $movement->reason()->value;
            $totals[$key] ??= ['reason' => $movement->reason(), 'stockroomId' => $movement->stockroomId(), 'stockroom' => $movement->stockroom(), 'in' => 0, 'out' => 0];
            if (MappedKeys::order($movement->stockroom(), $totals[$key]['stockroom']) > 0) {
                $totals[$key]['stockroom'] = $movement->stockroom();
            }
            $totals[$key][$movement->delta() > 0 ? 'in' : 'out'] += abs($movement->delta());
        }
        $totals = array_values($totals);
        usort($totals, static fn(array $a, array $b): int => [MappedKeys::order($a['stockroom'], $b['stockroom']), $a['reason']->value] <=> [0, $b['reason']->value]);

        return $totals;
    }

    /** @return list<StockMovement> */
    private function matching(MovementSearch $search): array
    {
        return array_values(array_filter($this->movements, static fn(StockMovement $movement): bool => ($search->items === [] || array_filter($search->items, static fn(StockItem $item): bool => $item->equals($movement->item())) !== [])
            && ($search->stockroomId === null || $search->stockroomId === $movement->stockroomId())
            && ($search->reason === null || $search->reason === $movement->reason())
            && ($search->orderId === null || $search->orderId === $movement->orderId())
            && ($search->from === null || $movement->at() >= $search->from)
            && ($search->before === null || $movement->at() < $search->before)));
    }
}
