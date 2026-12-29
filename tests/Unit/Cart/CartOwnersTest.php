<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Cart;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveAttribute;
use OrillaCart\Catalog\Application\Dto\SaveOption;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Inventory\Application\Dto\SaveStockroom;
use OrillaCart\Inventory\Application\Dto\SetStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevels;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Inventory\TestStock;
use PHPUnit\Framework\TestCase;

/**
 * Whose cart a request reads and changes: a visitor's by its cookie, a customer's by their account, and a visitor's
 * cart claimed when they log in.
 */
final class CartOwnersTest extends TestCase
{
    private TestShop $shop;
    private int $gold;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(10, 'Mug');
        $mug = $this->shop->products->save(10, new SaveProduct('10', attributes: [new SaveAttribute('Finish', [new SaveOption('Plain'), new SaveOption('Gold', '2.5')])]));
        $this->gold = $mug->attributes[0]->options[1]->id;
        $room = $this->shop->stockrooms->create(new SaveStockroom('Sofia'))->id;
        TestStock::set($this->shop->stock, StockItemRef::product(10), new SetStockLevels([new SetStockLevel($room, 5)]));
        $this->shop->content->add(20, 'Draft', false);
        $this->shop->products->save(20, new SaveProduct('3'));
    }

    public function testACustomerFindsTheirCartOnAnotherDevice(): void
    {
        $phone = $this->shop->cartAdding->add(new CartOwner(null, 7), new AddToCart(10));

        $laptop = $this->shop->cartReads->cart(new CartOwner(null, 7));
        self::assertNull($laptop->newToken, 'found by the account: reading it rekeys nothing');
        self::assertSame(1, $laptop->cart->items);
        self::assertSame(1, $this->shop->cartReads->cart(new CartOwner($phone->newToken, 7))->cart->items, 'the phone keeps its cookie');
        self::assertSame(0, $this->shop->cartReads->cart(new CartOwner($phone->newToken))->cart->items, 'logged out, the cookie opens nothing');

        // A visitor who logs in keeps the cart they filled.
        $visitor = $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10, quantity: 2));
        self::assertNotNull($this->shop->cartChanges->claim(new CartOwner($visitor->newToken, 8)));
        self::assertSame(2, $this->shop->cartReads->cart(new CartOwner(null, 8))->cart->items);
    }

    public function testReadingACartChangesNothing(): void
    {
        $this->shop->cartAdding->add(new CartOwner(null, 7), new AddToCart(10, [$this->gold], 1));
        $visitor = $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10, quantity: 2));
        $owner = new CartOwner($visitor->newToken, 7);

        $seen = $this->shop->cartReads->cart($owner);
        self::assertNull($seen->newToken);
        self::assertSame(2, $seen->cart->items, 'the browser\'s cart, as it is');
        self::assertNotNull($this->shop->cartReads->contents($owner));
        self::assertCount(2, $this->shop->cartRecords->carts, 'nothing joined');
        self::assertSame(2, $this->shop->cartReads->cart(new CartOwner($visitor->newToken))->cart->items, 'nor rekeyed');
        self::assertNull($this->shop->cartChanges->claim(new CartOwner($visitor->newToken)), 'a visitor has nothing to claim');
    }

    public function testAnEmptyVisitorsCartDoesNotHideTheAccounts(): void
    {
        $this->shop->cartAdding->add(new CartOwner(null, 7), new AddToCart(10, quantity: 2));
        // The cart a guest's order emptied: its row stays, and so does the browser's cookie.
        $visitor = $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10));
        $this->shop->cartClearing->clear((int) $this->shop->cartReads->contents(new CartOwner($visitor->newToken))?->cartId);

        $owner = new CartOwner($visitor->newToken, 7);
        self::assertSame(2, $this->shop->cartReads->cart($owner)->cart->items, 'the account\'s cart is read');
        self::assertNotNull($this->shop->cartReads->contents($owner));
        self::assertFalse($this->shop->cartChanges->claimJoins($owner));
        self::assertNull($this->shop->cartChanges->claim($owner), 'and there is nothing to claim');
    }

    public function testACartIsClaimedOnceWhenTwoRequestsAskTogether(): void
    {
        $this->shop->cartAdding->add(new CartOwner(null, 7), new AddToCart(10, quantity: 1));
        $visitor = $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10, quantity: 2));
        $cartId = (int) $this->shop->cartReads->contents(new CartOwner($visitor->newToken))?->cartId;
        self::assertTrue($this->shop->cartChanges->claimJoins(new CartOwner($visitor->newToken, 7)));

        // The other request took the cart between this one's read and its claim.
        self::assertTrue($this->shop->transactions->run(fn(): bool => $this->shop->cartRecords->takeUnowned($cartId, 7)));
        self::assertFalse($this->shop->transactions->run(fn(): bool => $this->shop->cartRecords->takeUnowned($cartId, 7)), 'only one is told yes');
    }

    public function testAnotherCustomersCartIsNotServedByItsCookie(): void
    {
        // Ada fills a cart, logs out; the cookie stays in the shared browser.
        $ada = $this->shop->cartAdding->add(new CartOwner(null, 7), new AddToCart(10, quantity: 2));
        self::assertNotNull($ada->newToken);

        self::assertSame(0, $this->shop->cartReads->cart(new CartOwner($ada->newToken))->cart->items, 'a visitor does not see it');
        self::assertSame(0, $this->shop->cartReads->cart(new CartOwner($ada->newToken, 8))->cart->items, 'nor does Ben once he logs in');
        self::assertNull($this->shop->cartReads->contents(new CartOwner($ada->newToken, 8)), 'and he cannot order from it');
        self::assertSame(2, $this->shop->cartReads->cart(new CartOwner(null, 7))->cart->items, 'Ada still has hers');
    }

    public function testLoggingInJoinsTheVisitorsCartToTheAccountsUnderANewToken(): void
    {
        $this->shop->cartAdding->add(new CartOwner(null, 7), new AddToCart(10, [$this->gold], 1));
        $visitor = $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10, [$this->gold], 2));
        self::assertNotNull($visitor->newToken);
        $this->shop->cartAdding->add(new CartOwner($visitor->newToken), new AddToCart(10));

        $token = $this->shop->cartChanges->claim(new CartOwner($visitor->newToken, 7));

        self::assertNotNull($token, 'the browser gets a new token');
        self::assertNotSame($visitor->newToken, $token);
        $joined = $this->shop->cartReads->cart(new CartOwner($token, 7));
        self::assertSame([3, 1], array_map(static fn($line): int => $line->quantity, $joined->cart->lines), 'the same item adds up');
        self::assertNull($this->shop->cartChanges->claim(new CartOwner($token, 7)), 'claimed once');
        self::assertCount(1, $this->shop->cartRecords->carts, 'the visitor\'s cart is gone');
        self::assertSame(0, $this->shop->cartReads->cart(new CartOwner($visitor->newToken))->cart->items, 'the visitor\'s token opens nothing');
    }
}
