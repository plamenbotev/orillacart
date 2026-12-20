<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Coupons;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Coupons\Domain\CouponRedemption;
use OrillaCart\Coupons\Domain\RedemptionRepository;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of a coupon's uses does, MySQL's and the tests' alike (PLAN 1160): uses are counted by account or
 * by who the email reaches, once per order, and a count taken under a lock needs a transaction. The coupons and
 * orders are numbered from 2 000 000 000, which no shop's own reaches, so the database's side can tell its own rows.
 */
abstract class RedemptionRepositoryContract extends TestCase
{
    protected const int COUPON = 2_000_000_001;
    protected const int OTHER = 2_000_000_002;
    protected const int ORDER = 2_000_000_101;
    protected const int CUSTOMER = 2_000_000_201;

    abstract protected function redemptions(): RedemptionRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    public function testUsesAreCountedByAccountOrByWhoTheEmailReaches(): void
    {
        $uses = $this->redemptions();
        $this->used(self::COUPON, self::ORDER, self::CUSTOMER, 'Ada+shop@Example.com');
        $this->used(self::COUPON, self::ORDER + 1, null, 'ada@example.com');
        $this->used(self::OTHER, self::ORDER + 2, null, 'bob@example.com');

        self::assertSame(2, $uses->countByCustomer(self::COUPON, null, 'ADA+other@example.com'), 'by email, as it reaches the same inbox');
        self::assertSame(1, $uses->countByCustomer(self::COUPON, self::CUSTOMER, 'carol@example.com'), 'by account');
        self::assertSame(2, $uses->countByCustomer(self::COUPON, self::CUSTOMER, 'ada@example.com'), 'by either, each use once');
        self::assertSame(2, $uses->countByCustomer([self::COUPON, self::OTHER], self::CUSTOMER, 'bob@example.com'), 'any of the coupons: the account\'s use of one, the email\'s of the other');
        self::assertSame(0, $uses->countByCustomer(self::OTHER, self::CUSTOMER, 'ada@example.com'), 'another coupon');
        self::assertSame(0, $uses->countByCustomer(self::COUPON, null, ''), 'nobody: an empty email is nobody\'s');
        self::assertSame(2, $this->inTransaction(static fn(): int => $uses->countByCustomer(self::COUPON, null, 'ada@example.com', true)), 'as committed, in a transaction');

        $this->expectException(\Throwable::class);
        $uses->countByCustomer(self::COUPON, null, 'ada@example.com', true);
    }

    public function testAnOrderUsesACouponOnce(): void
    {
        $this->used(self::COUPON, self::ORDER, null, 'ada@example.com');
        $this->used(self::OTHER, self::ORDER, null, 'ada@example.com');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->used(self::COUPON, self::ORDER, null, 'ada@example.com');
    }

    public function testTheOrdersOfACouponAndTheUsesOfAnOrder(): void
    {
        $uses = $this->redemptions();
        $this->used(self::COUPON, self::ORDER, null, 'ada@example.com');
        $this->used(self::OTHER, self::ORDER, null, 'ada@example.com');
        $this->used(self::COUPON, self::ORDER + 1, null, 'bob@example.com');

        $orders = $uses->orderIds([self::COUPON, self::OTHER]);
        sort($orders);
        self::assertSame([self::ORDER, self::ORDER + 1], $orders, 'each order once');
        self::assertSame([self::ORDER], $uses->orderIds([self::OTHER]));
        self::assertSame([], $uses->orderIds([]), 'none of no coupons');
        self::assertContains(self::ORDER + 1, $uses->orderIds(), 'of any coupon');
        $ofOrder = array_map(static fn(CouponRedemption $use): int => $use->couponId(), $uses->ofOrder(self::ORDER));
        sort($ofOrder);
        self::assertSame([self::COUPON, self::OTHER], $ofOrder);
        self::assertSame([], $uses->ofOrder(self::ORDER + 9));

        $use = $uses->ofOrder(self::ORDER + 1)[0];
        $this->inTransaction(static fn() => $uses->delete($use));
        self::assertSame([], $uses->ofOrder(self::ORDER + 1), 'deleted');
    }

    public function testAForgottenCustomerIsCountedByEmailAlone(): void
    {
        $uses = $this->redemptions();
        $this->used(self::COUPON, self::ORDER, self::CUSTOMER, 'ada@example.com');

        $this->inTransaction(static fn() => $uses->forgetCustomer(self::CUSTOMER));

        self::assertSame(0, $uses->countByCustomer(self::COUPON, self::CUSTOMER, 'carol@example.com'), 'the account no longer named');
        self::assertSame(1, $uses->countByCustomer(self::COUPON, null, 'ada@example.com'), 'the email kept');
    }

    public function testAFirstOrderTurnIsTakenInATransaction(): void
    {
        $uses = $this->redemptions();

        $this->inTransaction(static function () use ($uses): void {
            $uses->takeFirstOrderTurn(self::CUSTOMER, 'Zzct.Ada@example.com');
            $uses->takeFirstOrderTurn(self::CUSTOMER, 'zzct.ada@example.com');
            $uses->takeFirstOrderTurn(null, 'zzct.bob@example.com');
            $uses->takeFirstOrderTurn(null, '');
        });

        $this->addToAssertionCount(1);
    }

    private function used(int $coupon, int $order, ?int $customer, string $email): void
    {
        $uses = $this->redemptions();
        $this->inTransaction(static fn() => $uses->save(new CouponRedemption($coupon, $order, $customer, $email, Money::of('5'), new \DateTimeImmutable('2030-01-07 10:00:00', new \DateTimeZone('UTC')))));
    }
}
