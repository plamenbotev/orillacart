<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Cart;

use OrillaCart\Cart\Domain\AbandonedCart;
use OrillaCart\Cart\Domain\AbandonedCartRepository;
use OrillaCart\Cart\Domain\Cart;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Tests\Fixtures\WritesNeedATransaction;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of carts left at checkout does, MySQL's and the tests' alike (PLAN 1160): which carts count as
 * left, a reminder claimed once, the figures of a time, and emails found and forgotten as the database compares
 * them. The carts were changed and left before 2000 and the records are in XTS (the code kept for tests), which
 * no shop's own are, so the database's side can tell its own rows.
 */
abstract class AbandonedCartRepositoryContract extends TestCase
{
    use WritesNeedATransaction;

    protected const int CUSTOMER = 2_000_000_401;
    protected const string CURRENCY = 'XTS';

    abstract protected function abandoned(): AbandonedCartRepository;

    abstract protected function carts(): CartRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    public function testCartsLeftAtCheckoutWithSomethingInThemOldestFirst(): void
    {
        $later = $this->cart('zzct-left-1', null, '1990-01-05', true);
        $earlier = $this->cart('zzct-left-2', self::CUSTOMER, '1990-01-03', true);
        $this->cart('zzct-left-3', null, '1990-01-04', false);
        $this->cart('zzct-left-4', self::CUSTOMER + 1, '1990-01-02', true);
        $this->cart('zzct-left-5', null, '1990-02-01', true);
        $counted = $this->cart('zzct-left-6', null, '1990-01-01', true);
        $counted->abandon(1);
        $this->save($counted);
        $before = self::at('1990-01-10');

        self::assertSame([$earlier->id(), $later->id()], self::ids($this->abandoned()->leftSince($before, 10, [self::CUSTOMER + 1])), 'at checkout before then, not empty, not counted yet, a tester\'s left out');
        self::assertSame([$earlier->id()], self::ids($this->abandoned()->leftSince($before, 1, [self::CUSTOMER + 1])), 'as many as asked');
        self::assertCount(3, $this->abandoned()->leftSince($before, 10), 'nobody left out');
    }

    public function testAReminderIsClaimedOnce(): void
    {
        $abandoned = $this->abandoned();
        $id = $this->left(null, null, '1990-01-01')->id();

        self::assertTrue($this->inTransaction(static fn(): bool => $abandoned->claimReminder($id, self::at('1990-01-02'))));
        self::assertFalse($this->inTransaction(static fn(): bool => $abandoned->claimReminder($id, self::at('1990-01-03'))), 'claimed already');
        self::assertEquals(self::at('1990-01-02'), $abandoned->find($id)?->remindedAt(), 'when the first claimed it');
        $this->inTransaction(static fn() => $abandoned->releaseReminder($id));
        self::assertNull($abandoned->find($id)?->remindedAt(), 'given back');
        self::assertTrue($this->inTransaction(static fn(): bool => $abandoned->claimReminder($id, self::at('1990-01-04'))), 'tried again');
        self::assertFalse($this->inTransaction(static fn(): bool => $abandoned->claimReminder(2_147_483_000, self::at('1990-01-04'))), 'not there');
        self::assertNull($abandoned->find(2_147_483_000));
    }

    public function testTheFiguresOfATimeInACurrency(): void
    {
        $abandoned = $this->abandoned();
        $first = $this->left(null, null, '1990-01-01', '10.5');
        $reminded = $this->left(null, null, '1990-01-02', '4');
        $reminded->reminded(self::at('1990-01-03'));
        $reminded->ordered(2_000_000_501, '20');
        $reminded->recovered(self::at('1990-01-04'));
        $this->inTransaction(static fn() => $abandoned->save($reminded));
        $this->left(null, null, '1990-02-01', '100');

        self::assertSame(
            ['abandoned' => 2, 'value' => '14.5', 'reminded' => 1, 'recovered' => 1, 'recovered_value' => '20', 'recovered_after_reminder' => 1],
            $abandoned->totals(self::at('1990-01-01'), self::at('1990-02-01'), self::CURRENCY),
            'from the first moment, until the last',
        );
        self::assertSame(
            ['abandoned' => 0, 'value' => '0', 'reminded' => 0, 'recovered' => 0, 'recovered_value' => '0', 'recovered_after_reminder' => 0],
            $abandoned->totals(self::at('1990-01-01'), self::at('1990-02-01'), 'XXX'),
            'another currency',
        );
        self::assertSame([$reminded->id(), $first->id()], self::ids($abandoned->latest(self::at('1990-01-01'), self::at('1990-02-01'), self::CURRENCY, 10)), 'the latest first');
        self::assertSame($reminded->id(), $abandoned->ofOrder(2_000_000_501)?->id());
        self::assertNull($abandoned->ofOrder(2_000_000_502));
    }

    public function testEmailsAreFoundAndForgottenAsTheDatabaseComparesThem(): void
    {
        $abandoned = $this->abandoned();
        $later = $this->left(null, 'Zzct.Ada@Example.com', '1990-01-03');
        $earlier = $this->left(null, 'zzct.ada@example.com', '1990-01-02');
        $this->left(null, 'zzct.bob@example.com', '1990-01-01');
        $cart = new Cart('zzct-left-7', null, self::at('1990-01-01'));
        $cart->atCheckout('ZZCT.ADA@example.com', true, null, self::at('1990-01-01'));
        $this->save($cart);

        self::assertSame([$earlier->id(), $later->id()], self::ids($abandoned->ofPerson('zzct.ada@example.com', null)), 'letter case aside, the earliest first');
        self::assertSame(3, $this->inTransaction(static fn(): int => $abandoned->forgetEmail('zzct.ada@EXAMPLE.com')), 'two left, and a cart that kept it');
        self::assertSame([], $abandoned->ofPerson('zzct.ada@example.com', null));
        $cart = $this->carts()->findByToken('zzct-left-7');
        self::assertNull($cart?->contactEmail());
        self::assertFalse((bool) $cart?->remind(), 'nobody to remind');
    }

    public function testRecordsAndEmailsGoWithAge(): void
    {
        $abandoned = $this->abandoned();
        $old = $this->left(null, 'zzct.old@example.com', '1990-01-01')->id();
        $kept = $this->left(self::CUSTOMER, 'zzct.new@example.com', '1990-03-01')->id();

        self::assertSame(1, $this->inTransaction(static fn(): int => $abandoned->forgetEmailsBefore(self::at('1990-02-01'))));
        self::assertNull($abandoned->find($old)?->email(), 'the old one\'s');
        self::assertSame('zzct.new@example.com', $abandoned->find($kept)?->email());
        self::assertSame(0, $this->inTransaction(static fn(): int => $abandoned->forgetEmailsBefore(self::at('1990-02-01'))), 'none left to forget');
        $this->inTransaction(static fn() => $abandoned->forgetCustomer(self::CUSTOMER));
        self::assertNull($abandoned->find($kept)->customerId(), 'the account no longer named');
        self::assertSame(1, $this->inTransaction(static fn(): int => $abandoned->forgetBefore(self::at('1990-02-01'))));
        self::assertNull($abandoned->find($old), 'gone');
        self::assertSame($kept, $abandoned->find($kept)->id());
    }

    /** PLAN 1194: every change of the carts left at checkout is made in one of the shop's transactions. */
    public function testAWriteNeedsATransaction(): void
    {
        $abandoned = $this->abandoned();
        $left = $this->left(null, 'outside@example.com', '2030-01-01 10:00');

        self::assertRefusedOutsideATransaction([
            'save' => static fn() => $abandoned->save(new AbandonedCart(2_000_000_702, null, null, 1, '1', self::CURRENCY, self::at('2030-01-01 10:00'))),
            'claim a reminder' => static fn(): bool => $abandoned->claimReminder($left->id(), self::at('2030-01-02 10:00')),
            'release a reminder' => static fn() => $abandoned->releaseReminder($left->id()),
            'forget an email' => static fn(): int => $abandoned->forgetEmail('outside@example.com'),
            'forget the old' => static fn(): int => $abandoned->forgetBefore(self::at('2031-01-01 10:00')),
            'forget old emails' => static fn(): int => $abandoned->forgetEmailsBefore(self::at('2031-01-01 10:00')),
            'forget a customer' => static fn() => $abandoned->forgetCustomer(999_999_194),
        ]);
        self::assertNull($abandoned->find($left->id())?->remindedAt(), 'nothing changed');
    }

    private function cart(string $token, ?int $customer, string $atCheckout, bool $filled): Cart
    {
        $cart = new Cart($token, $customer, self::at($atCheckout));
        if ($filled) {
            $cart->add(2_000_000_601, [], 1, self::at($atCheckout));
        }
        $cart->atCheckout(null, false, null, self::at($atCheckout));

        return $this->save($cart);
    }

    private function save(Cart $cart): Cart
    {
        $carts = $this->carts();
        $this->inTransaction(static fn() => $carts->save($cart));

        return $cart;
    }

    private function left(?int $customer, ?string $email, string $at, string $subtotal = '1'): AbandonedCart
    {
        $abandoned = $this->abandoned();
        $left = new AbandonedCart(2_000_000_701, $customer, $email, 1, $subtotal, self::CURRENCY, self::at($at));
        $this->inTransaction(static fn() => $abandoned->save($left));

        return $left;
    }

    private static function at(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day, new \DateTimeZone('UTC'));
    }

    /**
     * @param list<Cart>|list<AbandonedCart> $records
     *
     * @return list<int>
     */
    private static function ids(array $records): array
    {
        return array_map(static fn(Cart|AbandonedCart $record): int => $record->id(), $records);
    }
}
