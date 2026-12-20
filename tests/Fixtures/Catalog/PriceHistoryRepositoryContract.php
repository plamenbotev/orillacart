<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Domain\PriceHistoryRepository;
use OrillaCart\Catalog\Domain\PricePoint;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of prices shown before does, MySQL's and the tests' alike (PLAN 1160): an item's latest price
 * is its most recent point, whatever order the points came in; the 30 days' history is the points since a moment
 * and the one in effect at its start, by item then by time; the old points go except each item's latest, and a
 * deleted item's go whole; and points are added in a transaction only. The items are numbered from 9 160 000 and
 * the points dated in the 1990s, which no shop's are.
 */
abstract class PriceHistoryRepositoryContract extends TestCase
{
    abstract protected function history(): PriceHistoryRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testNothingAskedForIsNothing(): void
    {
        self::assertSame([], $this->history()->latest([]));
        self::assertSame([], $this->history()->since([], self::at('1990-01-01')));
        self::assertSame([], $this->history()->latest(['product:9160999']), 'no points of the item');
    }

    public function testTheLatestIsTheMostRecentPointWhateverOrderTheyCameIn(): void
    {
        $this->added(['product:9160001', '12.00', '1995-03-01'], ['product:9160001', '10.00', '1995-01-01'], ['variation:9160002', '7.00', '1995-02-01']);
        $this->forget();

        $latest = array_map(static fn(PricePoint $point): string => $point->price()->toFixed(), $this->history()->latest(['product:9160001', 'variation:9160002', 'product:9160003']));
        ksort($latest);
        self::assertSame(['product:9160001' => '12.0000', 'variation:9160002' => '7.0000'], $latest, 'by item, in no order');
    }

    public function testTheHistoryIsThePointsSinceAndTheOneInEffectAtTheStart(): void
    {
        $this->added(
            ['product:9160001', '10.00', '1995-01-01'],
            ['product:9160001', '11.00', '1995-02-01'],
            ['product:9160001', '9.00', '1995-03-10'],
            ['product:9160002', '5.00', '1995-03-20'],
            ['product:9160002', '6.00', '1995-03-05'],
            ['product:9160003', '1.00', '1995-03-05'],
        );
        $this->forget();

        $points = $this->history()->since(['product:9160001', 'product:9160002'], self::at('1995-03-01'));
        self::assertSame(
            ['product:9160001 1995-02-01 11.0000', 'product:9160001 1995-03-10 9.0000', 'product:9160002 1995-03-05 6.0000', 'product:9160002 1995-03-20 5.0000'],
            array_map(static fn(PricePoint $point): string => $point->item() . ' ' . $point->recordedAt()->format('Y-m-d') . ' ' . $point->price()->toFixed(), $points),
            'by item, then oldest first; of those before, the one in effect',
        );
    }

    public function testOldPointsGoButEachItemsLatestStays(): void
    {
        $history = $this->history();
        $this->added(['product:9160001', '10.00', '1990-01-01'], ['product:9160001', '11.00', '1990-02-01'], ['product:9160002', '3.00', '1990-01-15'], ['product:9160001', '12.00', '2030-01-01']);

        self::assertSame(2, $this->inTransaction(static fn(): int => $history->forgetBefore(self::at('2000-01-01'))), 'all but each item\'s latest');
        $latest = array_map(static fn(PricePoint $point): string => $point->price()->toFixed(), $history->latest(['product:9160001', 'product:9160002']));
        ksort($latest);
        self::assertSame(['product:9160001' => '12.0000', 'product:9160002' => '3.0000'], $latest);
        self::assertCount(1, $history->since(['product:9160001'], self::at('1980-01-01')), 'the latest alone is left of the item');
        $this->inTransaction(static fn() => $history->forget(['product:9160001']));
        self::assertSame(['product:9160002'], array_keys($history->latest(['product:9160001', 'product:9160002'])), 'a deleted item\'s points go whole');
    }

    public function testPointsAreAddedInATransaction(): void
    {
        $this->expectException(\LogicException::class);
        $this->history()->add([new PricePoint('product:9160001', Money::of('1.00'), self::at('1995-01-01'))]);
    }

    /**
     * @param array{string, string, string} ...$points item, price and day
     */
    private function added(array ...$points): void
    {
        $history = $this->history();
        $made = array_map(static fn(array $point): PricePoint => new PricePoint($point[0], Money::of($point[1]), self::at($point[2])), array_values($points));
        $this->inTransaction(static fn() => $history->add($made));
    }

    private static function at(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day . ' 10:00:00', new \DateTimeZone('UTC'));
    }
}
