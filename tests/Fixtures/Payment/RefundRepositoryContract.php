<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Payment\Domain\Refund;
use OrillaCart\Payment\Domain\RefundMethod;
use OrillaCart\Payment\Domain\RefundRepository;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of refunds does, MySQL's and the tests' alike (PLAN 1160): a refund is found by its id and by
 * the provider's reference within its gateway, letter case aside as the column compares; an order's refunds come
 * oldest first; the hourly check gets the accepted ones and those sent long enough ago with no answer, never
 * checked first; a provider's reference is one refund's; and a locking read needs a transaction.
 */
abstract class RefundRepositoryContract extends TestCase
{
    /** The first of the tests' orders: the fakes need none to be there. */
    private const int ORDER = 990_116_011;

    abstract protected function refunds(): RefundRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** The test's n-th order, which its rows name: the real side makes a real one, as the order's key asks. */
    protected function order(int $which = 0): int
    {
        return self::ORDER + $which;
    }

    public function testWhatIsNotThereIsNullOrNone(): void
    {
        $refunds = $this->refunds();

        self::assertNull($refunds->find(2_000_000_000));
        self::assertNull($refunds->findByProviderReference('contract', 'no-such-refund'));
        self::assertSame([], $refunds->ofOrder($this->order()));
    }

    public function testARefundIsFoundByItsProviderReferenceWithinItsGateway(): void
    {
        $refund = $this->saved($this->order(), '2001-01-01 10:00:00', static fn(Refund $refund): bool => $refund->complete('Re-1160-a', new \DateTimeImmutable('2001-01-01 10:05:00')));

        self::assertSame($refund->id(), $this->refunds()->find($refund->id())?->id());
        self::assertSame($refund->id(), $this->refunds()->findByProviderReference('contract', 'Re-1160-a')?->id());
        self::assertSame($refund->id(), $this->refunds()->findByProviderReference('contract', 'RE-1160-A')?->id(), 'letter case aside, as the column compares');
        self::assertNull($this->refunds()->findByProviderReference('other', 'Re-1160-a'), 'only within its gateway');
    }

    public function testAnOrdersRefundsComeOldestFirst(): void
    {
        $first = $this->saved($this->order(), '2001-01-01 10:00:00');
        $other = $this->saved($this->order(1), '2001-01-01 10:00:00');
        $second = $this->saved($this->order(), '2001-01-01 09:00:00');

        self::assertSame([$first->id(), $second->id()], self::ids($this->refunds()->ofOrder($this->order())), 'by when they were saved');
        self::assertSame([$other->id()], self::ids($this->refunds()->ofOrder($this->order(1))));
    }

    public function testTheUnsettledComeNeverCheckedFirstThenTheLongestAgo(): void
    {
        $checked = static fn(string $at): \Closure => static function (Refund $refund) use ($at): void {
            $refund->checked(new \DateTimeImmutable($at, new \DateTimeZone('UTC')));
        };
        $late = $this->saved($this->order(), '2001-01-01 10:00:00', $checked('2001-01-03 00:00:00'));
        $accepted = $this->saved($this->order(), '2001-01-05 10:00:00', static fn(Refund $refund): bool => $refund->accept('acc-1160'));
        $early = $this->saved($this->order(), '2001-01-01 11:00:00', $checked('2001-01-02 00:00:00'));
        $this->saved($this->order(), '2001-01-01 12:00:00', static fn(Refund $refund): bool => $refund->complete('done-1160', new \DateTimeImmutable('2001-01-01 12:30:00')));
        $this->saved($this->order(), '2001-01-01 12:00:00', static fn(Refund $refund): bool => $refund->fail('refused', new \DateTimeImmutable('2001-01-01 12:30:00')));
        $this->saved($this->order(), '2001-01-02 00:00:01'); // sent after the moment: its answer may still come
        $this->saved($this->order(), '2001-01-01 12:00:00', method: RefundMethod::Manual); // done when it is recorded
        $sentBefore = new \DateTimeImmutable('2001-01-02 00:00:00');
        $mine = fn(int $limit): array => array_values(array_filter(self::ids($this->refunds()->unsettled($sentBefore, $limit)), static fn(int $id): bool => \in_array($id, [$late->id(), $accepted->id(), $early->id()], true)));

        self::assertSame([$accepted->id(), $early->id(), $late->id()], $mine(1000), 'accepted whenever it was sent; pending only when sent by the moment, which is in it');
    }

    public function testAProviderReferenceIsOneRefundsInItsGateway(): void
    {
        $this->saved($this->order(), '2001-01-01 10:00:00', static fn(Refund $refund): bool => $refund->accept('once-1160'));
        $this->saved($this->order(), '2001-01-01 10:00:00', static fn(Refund $refund): bool => $refund->accept('ONCE-1160'), gateway: 'other');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved($this->order(1), '2001-01-01 10:00:00', static fn(Refund $refund): bool => $refund->accept('Once-1160'));
    }

    public function testALockingReadNeedsATransaction(): void
    {
        $refund = $this->saved($this->order(), '2001-01-01 10:00:00');
        $refunds = $this->refunds();

        self::assertSame($refund->id(), $this->inTransaction(static fn(): ?int => $refunds->find($refund->id(), true)?->id()));
        self::assertNull($this->inTransaction(static fn(): ?Refund => $refunds->find(2_000_000_000, true)));

        $this->expectException(\Throwable::class);
        $refunds->find($refund->id(), true);
    }

    /** A provider's notice reads them locked the first time (PLAN 1169): the same refunds, in a transaction only. */
    public function testTheFindsByOrderAndReferenceReadLockedInATransaction(): void
    {
        $refund = $this->saved($this->order(), '2001-01-01 10:00:00', static fn(Refund $refund): bool => $refund->accept('lock-1160'));
        $refunds = $this->refunds();
        $order = $this->order();

        self::assertSame($refund->id(), $this->inTransaction(static fn(): ?int => $refunds->findByProviderReference('contract', 'LOCK-1160', true)?->id()));
        self::assertSame([$refund->id()], $this->inTransaction(static fn(): array => self::ids($refunds->ofOrder($order, true))));

        $this->expectException(\Throwable::class);
        $refunds->ofOrder($order, true);
    }

    /**
     * @param list<Refund> $refunds
     *
     * @return list<int>
     */
    private static function ids(array $refunds): array
    {
        return array_map(static fn(Refund $refund): int => $refund->id(), $refunds);
    }

    /**
     * @param (\Closure(Refund): mixed)|null $then what happens to it before it is saved
     */
    private function saved(int $order, string $created, ?\Closure $then = null, string $gateway = 'contract', RefundMethod $method = RefundMethod::Provider): Refund
    {
        $refunds = $this->refunds();
        $refund = new Refund($order, null, $gateway, $method, Money::of('5.00'), 'EUR', [], false, false, 'contract', null, new \DateTimeImmutable($created, new \DateTimeZone('UTC')));
        if ($then !== null) {
            $then($refund);
        }
        $this->inTransaction(static fn() => $refunds->save($refund));

        return $refund;
    }
}
