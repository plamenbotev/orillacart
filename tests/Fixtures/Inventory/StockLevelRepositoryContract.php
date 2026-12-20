<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Inventory;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Inventory\Domain\StockItem;
use OrillaCart\Inventory\Domain\StockItemKind;
use OrillaCart\Inventory\Domain\StockLevel;
use OrillaCart\Inventory\Domain\StockLevelRepository;
use OrillaCart\Inventory\Domain\Stockroom;
use OrillaCart\Inventory\Domain\StockroomDetails;
use OrillaCart\Inventory\Domain\StockroomRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of stock levels does, MySQL's and the tests' alike (PLAN 1160): an item's stock is all its
 * levels, none for an item never counted; what is changed under the lock is kept; totals, what is owed and what
 * runs low count the active stockrooms, or the one asked for; an item has one level in a stockroom.
 *
 * The site's database holds other stock: each answer is read for the tests' own items alone.
 */
abstract class StockLevelRepositoryContract extends TestCase
{
    /** The tests' stockrooms are named so, and their items numbered from here, to be told from the site's. */
    protected const string NAMED = 'Contract 1160 ';
    protected const int FIRST_ITEM = 9_160_000;

    abstract protected function levels(): StockLevelRepository;

    abstract protected function stockrooms(): StockroomRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** As a new request would: what was loaded is read again from where it is kept. */
    abstract protected function forget(): void;

    private int $a;
    private int $b;
    private int $c;

    /** A and B active, C not: A holds 5 of item 1 and none of item 2, B owes 2 of item 1, C owes 5 of item 2 and holds 7 of item 4. */
    private function stocked(): void
    {
        $this->a = $this->made('A', true);
        $this->b = $this->made('B', true);
        $this->c = $this->made('C', false);
        $this->inTransaction(function (): void {
            foreach ([[$this->a, 1, 5], [$this->b, 1, -2], [$this->a, 2, 0], [$this->c, 2, -5], [$this->c, 4, 7]] as [$stockroom, $item, $quantity]) {
                // Owed by taking more than is held, as an order with backorders does.
                $level = new StockLevel($this->found($stockroom), self::item($item), max(0, $quantity));
                $level->owe(max(0, -$quantity));
                $this->levels()->add($level);
            }
        });
        $this->forget();
    }

    public function testAnItemsStockIsAllItsLevelsInTheOrderAsked(): void
    {
        $this->stocked();

        $stock = $this->levels()->stockOf([self::item(2), self::item(3), self::item(1)]);

        self::assertSame([(string) self::item(2), (string) self::item(3), (string) self::item(1)], array_map(static fn($each): string => (string) $each->item, $stock));
        self::assertSame([-5, 0], self::quantities($stock[0]->levels()), 'every stockroom\'s, active or not');
        self::assertSame([], $stock[1]->levels(), 'an item never counted has no levels');
        self::assertSame([-2, 5], self::quantities($stock[2]->levels()));
        self::assertSame([], $this->levels()->stockOf([]), 'no items, no stock');
    }

    public function testWhatChangesUnderTheLockIsKept(): void
    {
        $this->stocked();

        $answer = $this->levels()->lockedStockOf([self::item(1)], function (array $stock): string {
            foreach ($stock[0]->levels() as $level) {
                if ($level->stockroom()->id() === $this->a) {
                    $level->set(9);
                }
            }

            return 'done';
        });
        $this->forget();

        self::assertSame('done', $answer, 'the work\'s answer');
        self::assertSame([-2, 9], self::quantities($this->levels()->stockOf([self::item(1)])[0]->levels()));
    }

    public function testTotalsOwedAndLowCountTheActiveStockroomsOrTheOneAsked(): void
    {
        $this->stocked();
        $levels = $this->levels();

        self::assertSame([(string) self::item(1) => 3, (string) self::item(2) => 0], self::ours($levels->totals()));
        self::assertSame([(string) self::item(2) => -5, (string) self::item(4) => 7], self::ours($levels->totals($this->c)), 'the one asked for, inactive as it is');
        self::assertSame([(string) self::item(1)], self::oursOf($levels->itemsOwed()));
        self::assertSame([(string) self::item(2)], self::oursOf($levels->itemsOwed($this->c)));
        self::assertSame([], self::oursOf($levels->itemsOwed($this->a)));
        self::assertSame(
            [[$this->b, -2], [$this->a, 0]],
            array_values(array_map(
                static fn(StockLevel $level): array => [$level->stockroom()->id(), $level->quantity()],
                array_filter($levels->atMost(0), static fn(StockLevel $level): bool => $level->item()->id > self::FIRST_ITEM && $level->item()->id < self::FIRST_ITEM + 1000),
            )),
            'the active stockrooms\' levels at or below it, in the order they were made',
        );
        self::assertSame([(string) self::item(1) => true, (string) self::item(2) => true, (string) self::item(4) => true], self::ours($levels->countedItems()), 'every stockroom\'s, active or not');
        self::assertSame(1, $levels->itemsOnlyIn($this->c), 'item 4');
        self::assertSame(0, $levels->itemsOnlyIn($this->a));
    }

    public function testLevelsAreRemovedOneOrByTheirItems(): void
    {
        $this->stocked();

        $this->inTransaction(fn() => $this->levels()->removeItems([self::item(1), self::item(3)]));
        $this->forget();
        self::assertSame([], $this->levels()->stockOf([self::item(1)])[0]->levels(), 'in every stockroom');

        $this->inTransaction(function (): void {
            foreach ($this->levels()->stockOf([self::item(2)])[0]->levels() as $level) {
                if ($level->stockroom()->id() === $this->c) {
                    $this->levels()->remove($level);
                }
            }
        });
        $this->forget();
        self::assertSame([0], self::quantities($this->levels()->stockOf([self::item(2)])[0]->levels()));
    }

    public function testAnItemHasOneLevelInAStockroom(): void
    {
        $this->stocked();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->inTransaction(fn() => $this->levels()->add(new StockLevel($this->found($this->a), self::item(1), 1)));
    }

    protected static function item(int $number): StockItem
    {
        return new StockItem(StockItemKind::Variation, self::FIRST_ITEM + $number);
    }

    private function made(string $name, bool $active): int
    {
        $stockroom = new Stockroom(new StockroomDetails(self::NAMED . $name, active: $active));
        $this->inTransaction(fn() => $this->stockrooms()->save($stockroom));

        return $stockroom->id();
    }

    private function found(int $id): Stockroom
    {
        $stockroom = $this->stockrooms()->find($id);
        self::assertNotNull($stockroom);

        return $stockroom;
    }

    /**
     * @param list<StockLevel> $levels
     *
     * @return list<int>
     */
    private static function quantities(array $levels): array
    {
        $quantities = array_map(static fn(StockLevel $level): int => $level->quantity(), $levels);
        sort($quantities);

        return $quantities;
    }

    /**
     * @template T
     *
     * @param array<string, T> $byItem
     *
     * @return array<string, T> the tests' own items, sorted
     */
    private static function ours(array $byItem): array
    {
        $ours = array_filter($byItem, static fn(string $item): bool => \in_array($item, array_map(static fn(int $n): string => (string) self::item($n), [1, 2, 3, 4]), true), \ARRAY_FILTER_USE_KEY);
        ksort($ours);

        return $ours;
    }

    /**
     * @param list<StockItem> $items
     *
     * @return list<string>
     */
    private static function oursOf(array $items): array
    {
        return array_keys(self::ours(array_fill_keys(array_map(static fn(StockItem $item): string => (string) $item, $items), true)));
    }
}
