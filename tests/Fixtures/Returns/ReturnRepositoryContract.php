<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Returns;

use OrillaCart\Returns\Domain\ItemReturn;
use OrillaCart\Returns\Domain\ReturnReason;
use OrillaCart\Returns\Domain\ReturnRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of returns does, MySQL's and the tests' alike (PLAN 1160): a return is found by its id; an
 * order's returns come oldest first, by when they were asked for; an order waits for a refund only while one of its
 * returns is being refunded; the orders with a return still open are those that hold items; a locking read needs a
 * transaction, and so does a save.
 */
abstract class ReturnRepositoryContract extends TestCase
{
    /** The first of the tests' orders: the fakes need none to be there. */
    private const int ORDER = 990_116_021;

    abstract protected function returns(): ReturnRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** The test's n-th order, which its rows name: the real side makes a real one, as the order's key asks. */
    protected function order(int $which = 0): int
    {
        return self::ORDER + $which;
    }

    /** A refund of the order for a return to wait for: the real side makes a real one, as the refund's key asks. */
    protected function refund(int $order): int
    {
        return $order;
    }

    public function testWhatIsNotThereIsNullOrNone(): void
    {
        $returns = $this->returns();

        self::assertNull($returns->find(2_000_000_000));
        self::assertSame([], $returns->forOrder($this->order()));
        self::assertFalse($returns->refunding($this->order()));
        self::assertNotContains($this->order(), $returns->orderIds());
    }

    public function testAReturnIsFoundByItsIdAsItWasSaved(): void
    {
        $return = $this->saved($this->order(), '2001-01-01 10:00:00');

        $found = $this->returns()->find($return->id());
        self::assertSame($return->id(), $found?->id());
        self::assertSame($this->order(), $found->orderId());
        self::assertSame([2 => 1], $found->items());
        self::assertSame(ReturnReason::Damaged, $found->reason());
    }

    public function testAnOrdersReturnsComeOldestFirst(): void
    {
        $later = $this->saved($this->order(), '2001-01-02 10:00:00');
        $other = $this->saved($this->order(1), '2001-01-01 08:00:00');
        $first = $this->saved($this->order(), '2001-01-01 10:00:00');
        $sameTime = $this->saved($this->order(), '2001-01-01 10:00:00');

        self::assertSame([$first->id(), $sameTime->id(), $later->id()], self::ids($this->returns()->forOrder($this->order())), 'by when they were asked for, then as they were saved');
        self::assertSame([$other->id()], self::ids($this->returns()->forOrder($this->order(1))));
    }

    public function testAnOrderWaitsForARefundOnlyWhileAReturnIsBeingRefunded(): void
    {
        $refund = $this->refund($this->order());
        $this->saved($this->order(), '2001-01-01 10:00:00', static fn(ItemReturn $return) => $return->receive(new \DateTimeImmutable('2001-01-02 10:00:00')));
        $this->saved($this->order(1), '2001-01-01 10:00:00');
        self::assertFalse($this->returns()->refunding($this->order()), 'its items came back, no refund yet');

        $this->saved($this->order(), '2001-01-01 11:00:00', static function (ItemReturn $return) use ($refund): void {
            $return->receive(new \DateTimeImmutable('2001-01-02 10:00:00'));
            $return->refunding($refund);
        });

        self::assertTrue($this->returns()->refunding($this->order()));
        self::assertFalse($this->returns()->refunding($this->order(1)), 'another order\'s return is not its');
    }

    public function testTheOrdersWithAReturnStillOpenAreThoseThatHoldItems(): void
    {
        $at = new \DateTimeImmutable('2001-01-02 10:00:00');
        $this->saved($this->order(), '2001-01-01 10:00:00');
        $this->saved($this->order(), '2001-01-01 11:00:00', static fn(ItemReturn $return) => $return->approve('Send it.', $at));
        $this->saved($this->order(1), '2001-01-01 10:00:00', static fn(ItemReturn $return) => $return->refuse('Too late.', $at));
        $this->saved($this->order(2), '2001-01-01 10:00:00', static function (ItemReturn $return) use ($at): void {
            $return->receive($at);
            $return->refunded($at);
        });
        $this->saved($this->order(3), '2001-01-01 10:00:00', static fn(ItemReturn $return) => $return->receive($at));
        $mine = [$this->order(), $this->order(1), $this->order(2), $this->order(3)];

        $open = array_values(array_intersect($this->returns()->orderIds(), $mine));
        sort($open);

        self::assertSame([$this->order(), $this->order(3)], $open, 'each once; a refused or refunded return is done with');
    }

    public function testALockingReadNeedsATransaction(): void
    {
        $return = $this->saved($this->order(), '2001-01-01 10:00:00');
        $returns = $this->returns();
        $order = $this->order();

        self::assertSame($return->id(), $this->inTransaction(static fn(): ?int => $returns->find($return->id(), true)?->id()));
        self::assertNull($this->inTransaction(static fn(): ?ItemReturn => $returns->find(2_000_000_000, true)));
        self::assertSame([$return->id()], $this->inTransaction(static fn(): array => self::ids($returns->forOrder($order, true))));

        foreach ([static fn() => $returns->find($return->id(), true), static fn() => $returns->forOrder($order, true)] as $read) {
            try {
                $read();
                self::fail('A locking read outside a transaction is refused.');
            } catch (\Throwable $refused) {
                self::assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $refused);
            }
        }
    }

    public function testASaveNeedsATransaction(): void
    {
        $returns = $this->returns();
        $return = new ItemReturn($this->order(), [1 => 1], ReturnReason::Other, '', new \DateTimeImmutable('2001-01-01 10:00:00', new \DateTimeZone('UTC')));

        try {
            $returns->save($return);
            self::fail('A save outside a transaction is refused.');
        } catch (\LogicException) {
        }

        self::assertSame([], $returns->forOrder($this->order()), 'the refused save kept nothing');
    }

    /**
     * @param list<ItemReturn> $returns
     *
     * @return list<int>
     */
    private static function ids(array $returns): array
    {
        return array_map(static fn(ItemReturn $return): int => $return->id(), $returns);
    }

    /**
     * @param (\Closure(ItemReturn): mixed)|null $then what happens to it before it is saved
     */
    private function saved(int $order, string $requested, ?\Closure $then = null): ItemReturn
    {
        $returns = $this->returns();
        $return = new ItemReturn($order, [2 => 1], ReturnReason::Damaged, 'contract', new \DateTimeImmutable($requested, new \DateTimeZone('UTC')));
        $this->inTransaction(static fn() => $returns->save($return));
        if ($then !== null) {
            $then($return);
            $this->inTransaction(static fn() => $returns->save($return));
        }

        return $return;
    }
}
