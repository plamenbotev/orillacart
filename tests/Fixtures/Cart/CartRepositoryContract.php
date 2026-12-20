<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Cart;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Cart\Domain\Cart;
use OrillaCart\Cart\Domain\CartRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of carts does, MySQL's and the tests' alike (PLAN 1160): a cart is found by its token, its
 * reminder's token or its customer's latest change, taken by one customer only, and locked only in a transaction.
 * The customers are numbered from 2 000 000 000 and the carts changed before 2000, which no shop's own are, so the
 * database's side can tell its own rows.
 */
abstract class CartRepositoryContract extends TestCase
{
    protected const int CUSTOMER = 2_000_000_301;

    abstract protected function carts(): CartRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    public function testACartIsFoundByItsTokens(): void
    {
        $carts = $this->carts();
        $cart = new Cart('zzct-token-1', null, self::at('1999-01-01'));
        $cart->recoverWith('zzct-recover-1');
        $this->saved($cart);

        self::assertSame($cart->id(), $carts->find($cart->id())?->id());
        self::assertSame($cart->id(), $carts->findByToken('zzct-token-1')?->id());
        self::assertSame($cart->id(), $carts->findByRecoverToken('zzct-recover-1')?->id());
        self::assertNull($carts->findByToken('ZZCT-TOKEN-1'), 'a token is a secret: only the same one opens it');
        self::assertNull($carts->findByRecoverToken('zzct-token-1'), 'not by the other token');
        self::assertNull($carts->find(2_147_483_000), 'a cart that is not there');
        self::assertSame($cart->id(), $this->inTransaction(static fn(): ?int => $carts->findByToken('zzct-token-1', true)?->id()), 'locked in a transaction');
        self::assertNull($this->inTransaction(static fn(): ?Cart => $carts->findByRecoverToken('zzct-none', true)));
    }

    public function testALockedReadNeedsATransaction(): void
    {
        $carts = $this->carts();
        $this->saved(new Cart('zzct-token-2', null, self::at('1999-01-01')));

        $this->expectException(\Throwable::class);
        $carts->findByToken('zzct-token-2', true);
    }

    public function testTwoCartsNeverShareAToken(): void
    {
        $this->saved(new Cart('zzct-token-3', null, self::at('1999-01-01')));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved(new Cart('zzct-token-3', self::CUSTOMER, self::at('1999-01-02')));
    }

    public function testTheCustomersCartIsTheOneChangedLast(): void
    {
        $carts = $this->carts();
        $later = $this->saved(new Cart('zzct-token-4', self::CUSTOMER, self::at('1999-03-01')));
        $this->saved(new Cart('zzct-token-5', self::CUSTOMER, self::at('1999-02-01')));

        self::assertSame($later->id(), $carts->findByCustomer(self::CUSTOMER)?->id(), 'the latest change, whichever cart was made first');
        self::assertSame($later->id(), $this->inTransaction(static fn(): ?int => $carts->findByCustomer(self::CUSTOMER, true)?->id()), 'locked alike');
        $twin = $this->saved(new Cart('zzct-token-6', self::CUSTOMER, self::at('1999-03-01')));
        self::assertSame($twin->id(), $carts->findByCustomer(self::CUSTOMER)?->id(), 'of two changed at once, the newer cart');
        self::assertNull($carts->findByCustomer(self::CUSTOMER + 1), 'a customer without a cart');
    }

    public function testAVisitorsCartIsTakenByOneCustomer(): void
    {
        $carts = $this->carts();
        $cart = $this->saved(new Cart('zzct-token-7', null, self::at('1999-01-01')));
        $id = $cart->id();

        self::assertTrue($this->inTransaction(static fn(): bool => $carts->takeUnowned($id, self::CUSTOMER)));
        self::assertFalse($this->inTransaction(static fn(): bool => $carts->takeUnowned($id, self::CUSTOMER + 1)), 'it has a customer now');
        self::assertFalse($this->inTransaction(static fn(): bool => $carts->takeUnowned(2_147_483_000, self::CUSTOMER)), 'gone');
        self::assertSame(self::CUSTOMER, $carts->find($id)?->customerId());
    }

    public function testCartsGoByCustomerAndByAge(): void
    {
        $carts = $this->carts();
        $theirs = $this->saved(new Cart('zzct-token-8', self::CUSTOMER, self::at('1999-06-01')))->id();
        $old = $this->saved(new Cart('zzct-token-9', null, self::at('1998-01-01')))->id();
        $older = $this->saved(new Cart('zzct-token-10', null, self::at('1997-01-01')))->id();
        $kept = $this->saved(new Cart('zzct-token-11', null, self::at('1999-01-01')))->id();

        $this->inTransaction(static fn() => $carts->removeOfCustomer(self::CUSTOMER));
        self::assertNull($carts->find($theirs), 'the customer\'s');
        self::assertSame(2, $this->inTransaction(static fn(): int => $carts->removeUnchangedSince(self::at('1998-06-01'))), 'those not changed since');
        self::assertNull($carts->find($old));
        self::assertNull($carts->find($older));
        self::assertSame($kept, $carts->find($kept)?->id(), 'changed since');

        $cart = $carts->find($kept);
        $this->inTransaction(static fn() => $carts->remove($cart));
        self::assertNull($carts->findByToken('zzct-token-11'), 'removed');
    }

    private function saved(Cart $cart): Cart
    {
        $carts = $this->carts();
        $this->inTransaction(static fn() => $carts->save($cart));

        return $cart;
    }

    protected static function at(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day, new \DateTimeZone('UTC'));
    }
}
