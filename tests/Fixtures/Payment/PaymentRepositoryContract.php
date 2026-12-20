<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Payment\Domain\PaymentRepository;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of payments does, MySQL's and the tests' alike (PLAN 1160): a payment is found by its id, by
 * the provider's reference or transaction within its gateway, letter case aside as the columns' collation compares
 * them; an order's payments come oldest first; the hourly check gets the open ones of a time, never checked first;
 * a reference is one payment's; and a locking read needs a transaction.
 */
abstract class PaymentRepositoryContract extends TestCase
{
    /** The first of the tests' orders: the fakes need none to be there. */
    private const int ORDER = 990_116_001;

    abstract protected function payments(): PaymentRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** The test's n-th order, which its rows name: the real side makes a real one, as the order's key asks. */
    protected function order(int $which = 0): int
    {
        return self::ORDER + $which;
    }

    public function testWhatIsNotThereIsNullOrNone(): void
    {
        $payments = $this->payments();

        self::assertNull($payments->find(2_000_000_000));
        self::assertNull($payments->findByReference('contract', 'no-such-reference'));
        self::assertNull($payments->findByTransaction('contract', 'no-such-transaction'));
        self::assertSame([], $payments->ofOrder($this->order()));
    }

    public function testAPaymentIsFoundByItsReferenceAndTransactionWithinItsGateway(): void
    {
        $payments = $this->payments();
        $payment = $this->saved($this->order(), '2001-01-01 10:00:00', 'Ref-1160-a');
        $this->inTransaction(static function () use ($payments, $payment): void {
            $payment->complete('Txn-1160-a', new \DateTimeImmutable('2001-01-01 10:05:00'));
            $payments->save($payment);
        });

        self::assertSame($payment->id(), $payments->find($payment->id())?->id());
        self::assertSame($payment->id(), $payments->findByReference('contract', 'Ref-1160-a')?->id());
        self::assertSame($payment->id(), $payments->findByReference('contract', 'REF-1160-A')?->id(), 'letter case aside, as the column compares');
        self::assertSame($payment->id(), $payments->findByTransaction('contract', 'txn-1160-A')?->id(), 'letter case aside, as the column compares');
        self::assertNull($payments->findByReference('other', 'Ref-1160-a'), 'only within its gateway');
        self::assertNull($payments->findByTransaction('other', 'Txn-1160-a'), 'only within its gateway');
    }

    public function testAnOrdersPaymentsComeOldestFirst(): void
    {
        $first = $this->saved($this->order(), '2001-01-01 10:00:00');
        $other = $this->saved($this->order(1), '2001-01-01 10:00:00');
        $second = $this->saved($this->order(), '2001-01-01 09:00:00');

        self::assertSame([$first->id(), $second->id()], self::ids($this->payments()->ofOrder($this->order())), 'by when they were saved, not by when they began');
        self::assertSame([$other->id()], self::ids($this->payments()->ofOrder($this->order(1))));
    }

    public function testTheOpenPaymentsOfATimeComeNeverCheckedFirstThenTheLongestAgo(): void
    {
        $payments = $this->payments();
        $late = $this->saved($this->order(), '2001-01-01 10:00:00', 'open-1160-late', '2001-01-03 00:00:00');
        $early = $this->saved($this->order(), '2001-01-01 11:00:00', 'open-1160-early', '2001-01-02 00:00:00');
        $never = $this->saved($this->order(), '2001-01-01 12:00:00', 'open-1160-never');
        $this->saved($this->order(), '2001-01-01 12:00:00'); // no reference: nothing to ask the provider about
        $this->saved($this->order(), '2000-12-31 23:59:59', 'open-1160-before');
        $this->saved($this->order(), '2001-01-02 00:00:01', 'open-1160-after');
        $done = $this->saved($this->order(), '2001-01-01 12:00:00', 'open-1160-done');
        $this->inTransaction(static function () use ($payments, $done): void {
            $done->complete(null, new \DateTimeImmutable('2001-01-01 12:30:00'));
            $payments->save($done);
        });

        $from = new \DateTimeImmutable('2001-01-01 00:00:00');
        $until = new \DateTimeImmutable('2001-01-02 00:00:00');
        self::assertSame([$never->id(), $early->id(), $late->id()], self::ids($payments->openBetween($from, $until, 10)), 'the moments given are in it');
        self::assertSame([$never->id(), $early->id()], self::ids($payments->openBetween($from, $until, 2)));
    }

    public function testAReferenceIsOnePaymentsInItsGateway(): void
    {
        $this->saved($this->order(), '2001-01-01 10:00:00', 'once-1160');
        $this->saved($this->order(), '2001-01-01 10:00:00', 'ONCE-1160', gateway: 'other');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved($this->order(1), '2001-01-01 10:00:00', 'Once-1160');
    }

    public function testALockingReadNeedsATransaction(): void
    {
        $payment = $this->saved($this->order(), '2001-01-01 10:00:00');
        $payments = $this->payments();

        self::assertSame($payment->id(), $this->inTransaction(static fn(): ?int => $payments->find($payment->id(), true)?->id()));
        self::assertNull($this->inTransaction(static fn(): ?Payment => $payments->find(2_000_000_000, true)));

        $this->expectException(\Throwable::class);
        $payments->find($payment->id(), true);
    }

    /**
     * @param list<Payment> $payments
     *
     * @return list<int>
     */
    private static function ids(array $payments): array
    {
        return array_map(static fn(Payment $payment): int => $payment->id(), $payments);
    }

    private function saved(int $order, string $created, ?string $reference = null, ?string $checked = null, string $gateway = 'contract'): Payment
    {
        $payments = $this->payments();
        $payment = new Payment($order, $gateway, Money::of('12.50'), 'EUR', new \DateTimeImmutable($created, new \DateTimeZone('UTC')));
        if ($reference !== null) {
            $payment->refer($reference);
        }
        if ($checked !== null) {
            $payment->checked(new \DateTimeImmutable($checked, new \DateTimeZone('UTC')));
        }
        $this->inTransaction(static fn() => $payments->save($payment));

        return $payment;
    }
}
