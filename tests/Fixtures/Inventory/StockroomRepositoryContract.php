<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Inventory;

use OrillaCart\Inventory\Domain\StockItem;
use OrillaCart\Inventory\Domain\StockItemKind;
use OrillaCart\Inventory\Domain\StockLevel;
use OrillaCart\Inventory\Domain\StockLevelRepository;
use OrillaCart\Inventory\Domain\Stockroom;
use OrillaCart\Inventory\Domain\StockroomDetails;
use OrillaCart\Inventory\Domain\StockroomRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of stockrooms does, MySQL's and the tests' alike (PLAN 1160): lists them by name as the
 * database sorts text (letter case aside), finds one or nothing, keeps a name as long as its column, and takes a
 * stockroom's levels with it.
 */
abstract class StockroomRepositoryContract extends TestCase
{
    /** The tests' stockrooms are named so, to be told from the site's. */
    protected const string NAMED = 'Contract 1160 ';

    abstract protected function stockrooms(): StockroomRepository;

    abstract protected function levels(): StockLevelRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** As a new request would: what was loaded is read again from where it is kept. */
    abstract protected function forget(): void;

    public function testTheStockroomsAreListedByNameAsTheDatabaseSortsThem(): void
    {
        $first = $this->made('B');
        $second = $this->made('a');
        $third = $this->made('A');

        $names = array_values(array_map(
            static fn(Stockroom $stockroom): string => $stockroom->details()->name,
            array_filter($this->stockrooms()->all(), static fn(Stockroom $stockroom): bool => \in_array($stockroom->id(), [$first, $second, $third], true)),
        ));

        self::assertSame([self::NAMED . 'a', self::NAMED . 'A', self::NAMED . 'B'], $names, 'letter case aside, then the one made first');
    }

    public function testAStockroomIsFoundAsSavedAndAMissingOneIsNull(): void
    {
        $name = str_repeat('é', StockroomDetails::MAX_NAME_LENGTH - mb_strlen(self::NAMED));
        $id = $this->made($name, active: false);
        $this->forget();

        $found = $this->stockrooms()->find($id);
        self::assertNotNull($found);
        self::assertSame(self::NAMED . $name, $found->details()->name, 'a name as long as its column, in characters, is kept whole');
        self::assertFalse($found->details()->active);
        self::assertNull($this->stockrooms()->find($id + 1_000_000), 'none by that id');
    }

    public function testARemovedStockroomTakesItsLevels(): void
    {
        $id = $this->made('gone');
        $kept = $this->made('kept');
        $item = new StockItem(StockItemKind::Variation, 9_160_101);
        $this->inTransaction(function () use ($id, $kept, $item): void {
            $this->levels()->add(new StockLevel($this->found($id), $item, 3));
            $this->levels()->add(new StockLevel($this->found($kept), $item, 4));
        });

        $this->inTransaction(fn() => $this->stockrooms()->remove($this->found($id)));
        $this->forget();

        self::assertNull($this->stockrooms()->find($id));
        $levels = $this->levels()->stockOf([$item])[0]->levels();
        self::assertSame([4], array_map(static fn(StockLevel $level): int => $level->quantity(), $levels), 'the other stockroom\'s level stays');
    }

    protected function made(string $name, bool $active = true): int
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
}
