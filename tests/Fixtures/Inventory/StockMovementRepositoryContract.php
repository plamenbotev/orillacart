<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Inventory;

use OrillaCart\Inventory\Domain\MovementSearch;
use OrillaCart\Inventory\Domain\StockItem;
use OrillaCart\Inventory\Domain\StockItemKind;
use OrillaCart\Inventory\Domain\StockMovement;
use OrillaCart\Inventory\Domain\StockMovementRepository;
use OrillaCart\Inventory\Domain\StockReason;
use OrillaCart\Tests\Fixtures\WritesNeedATransaction;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of stock movements does, MySQL's and the tests' alike (PLAN 1160): a page of what matches,
 * newest first by when it moved, with how many match; totals by reason and stockroom, a stockroom by its id
 * whatever it was called; and the history forgotten before a moment.
 *
 * The site's database holds other movements: the tests' own are of their items, and long before any real one.
 */
abstract class StockMovementRepositoryContract extends TestCase
{
    use WritesNeedATransaction;

    /** The tests' items are numbered from here, to be told from the site's. */
    protected const int FIRST_ITEM = 9_160_500;

    abstract protected function movements(): StockMovementRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    public function testAPageIsNewestFirstByWhenItMoved(): void
    {
        $this->moved([
            [1, 1, 'North', 5, StockReason::Count, null, '1990-01-02 10:00'],
            [1, 1, 'North', -1, StockReason::Sale, 77, '1990-01-01 10:00'],
            [1, 1, 'North', -2, StockReason::Sale, 78, '1990-01-02 10:00'],
            [2, 2, 'South', 3, StockReason::Count, null, '1990-01-03 10:00'],
        ]);
        $ours = [self::item(1), self::item(2)];

        [$page, $total] = $this->movements()->search(new MovementSearch($ours), 0, 3);
        self::assertSame(4, $total);
        self::assertSame([3, -2, 5], self::deltas($page), 'by the moment, then the one made last');
        [$page] = $this->movements()->search(new MovementSearch($ours), 3, 3);
        self::assertSame([-1], self::deltas($page), 'the next page');

        self::assertSame([-2, 5, -1], self::deltas($this->movements()->search(new MovementSearch([self::item(1)]), 0, 10)[0]), 'of one item');
        self::assertSame([3], self::deltas($this->movements()->search(new MovementSearch($ours, stockroomId: 9_160_502), 0, 10)[0]), 'of one stockroom');
        self::assertSame([-2, -1], self::deltas($this->movements()->search(new MovementSearch($ours, reason: StockReason::Sale), 0, 10)[0]), 'for one reason');
        self::assertSame([-1], self::deltas($this->movements()->search(new MovementSearch($ours, orderId: 77), 0, 10)[0]), 'for one order');
        self::assertSame(
            [-2, 5],
            self::deltas($this->movements()->search(new MovementSearch($ours, from: self::at('1990-01-02 10:00'), before: self::at('1990-01-03 10:00')), 0, 10)[0]),
            'from a moment on, before another',
        );
    }

    public function testTotalsAreByReasonAndStockroomWhateverItWasCalled(): void
    {
        $this->moved([
            [1, 1, 'North', 5, StockReason::Count, null, '1990-01-01 10:00'],
            [1, 1, 'North', -1, StockReason::Sale, 77, '1990-01-01 11:00'],
            [1, 1, 'Main', -2, StockReason::Sale, 78, '1990-01-02 10:00'],
            [1, 2, 'Annex', 4, StockReason::Count, null, '1990-01-03 10:00'],
            [1, 2, 'Annex', -4, StockReason::Count, null, '1990-01-03 11:00'],
        ]);

        $totals = array_map(
            static fn(array $total): array => [$total['reason']->value, $total['stockroomId'] - self::FIRST_ITEM, $total['stockroom'], $total['in'], $total['out']],
            $this->movements()->totals(new MovementSearch([self::item(1)])),
        );

        self::assertSame([
            ['count', 2, 'Annex', 4, 4],
            ['count', 1, 'North', 5, 0],
            ['sale', 1, 'North', 0, 3],
        ], $totals, 'a stockroom renamed meanwhile is one, under the greatest of its names, as the database groups it; by the name, then the reason');
    }

    public function testTheHistoryBeforeAMomentIsForgotten(): void
    {
        $this->moved([
            [1, 1, 'North', 5, StockReason::Count, null, '1990-01-01 10:00'],
            [1, 1, 'North', -1, StockReason::Sale, 77, '1990-01-02 09:59'],
            [1, 1, 'North', -2, StockReason::Sale, 78, '1990-01-02 10:00'],
        ]);

        self::assertSame(2, $this->inTransaction(fn(): int => $this->movements()->forgetBefore(self::at('1990-01-02 10:00'))));
        self::assertSame([-2], self::deltas($this->movements()->search(new MovementSearch([self::item(1)]), 0, 10)[0]));
    }

    /** PLAN 1194: the stock history is written in one of the shop's transactions only, with the levels it follows. */
    public function testAWriteNeedsATransaction(): void
    {
        $movements = $this->movements();
        $this->moved([[1, 1, 'North', 5, StockReason::Count, null, '1990-01-01 10:00']]);

        self::assertRefusedOutsideATransaction([
            'add' => static fn() => $movements->add([new StockMovement(self::item(1), self::FIRST_ITEM + 1, 'North', -1, 0, StockReason::Sale, 79, null, self::at('1990-01-01 11:00'))]),
            'forget the old' => static fn(): int => $movements->forgetBefore(self::at('1991-01-01 10:00')),
        ]);
        self::assertSame([5], self::deltas($movements->search(new MovementSearch([self::item(1)]), 0, 10)[0]), 'nothing changed');
    }

    /**
     * @param list<array{int, int, string, int, StockReason, ?int, string}> $movements item, stockroom, its name, how many, why, the order, when
     */
    private function moved(array $movements): void
    {
        $this->inTransaction(fn() => $this->movements()->add(array_map(
            static fn(array $movement): StockMovement => new StockMovement(self::item($movement[0]), self::FIRST_ITEM + $movement[1], $movement[2], $movement[3], 0, $movement[4], $movement[5], null, self::at($movement[6])),
            $movements,
        )));
    }

    protected static function item(int $number): StockItem
    {
        return new StockItem(StockItemKind::Product, self::FIRST_ITEM + $number);
    }

    private static function at(string $moment): \DateTimeImmutable
    {
        return new \DateTimeImmutable($moment, new \DateTimeZone('UTC'));
    }

    /**
     * @param list<StockMovement> $movements
     *
     * @return list<int>
     */
    private static function deltas(array $movements): array
    {
        return array_map(static fn(StockMovement $movement): int => $movement->delta(), $movements);
    }
}
