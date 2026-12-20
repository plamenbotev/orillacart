<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Cart;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Application\Dto\ChangeQuantity;
use OrillaCart\Cart\Domain\CartRuleViolation;
use OrillaCart\Catalog\Application\Dto\SaveAttribute;
use OrillaCart\Catalog\Application\Dto\SaveOption;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Domain\InvalidSelection;
use OrillaCart\Inventory\Application\Dto\SaveStockroom;
use OrillaCart\Inventory\Application\Dto\SetStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevels;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

final class CartServiceTest extends TestCase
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
        $this->shop->stock->setLevels(StockItemRef::product(10), new SetStockLevels([new SetStockLevel($room, 5)]));
        $this->shop->content->add(20, 'Draft', false);
        $this->shop->products->save(20, new SaveProduct('3'));
    }

    public function testAVisitorGetsATokenAndTheSameItemsAddUp(): void
    {
        $first = $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10, [$this->gold], 2));
        self::assertNotNull($first->newToken);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $first->newToken);

        $owner = new CartOwner($first->newToken);
        $second = $this->shop->cartAdding->add($owner, new AddToCart(10, [$this->gold], 1));
        self::assertNull($second->newToken, 'the browser already has it');
        $this->shop->cartAdding->add($owner, new AddToCart(10));

        $cart = $this->shop->cartReads->cart($owner)->cart;
        self::assertSame([['Mug', 3, '12.5', '37.5'], ['Mug', 1, '10', '10']], array_map(static fn($line): array => [$line->name, $line->quantity, $line->unitPrice, $line->total], $cart->lines));
        self::assertSame([4, '47.5', true], [$cart->items, $cart->subtotal, $cart->orderable]);
        self::assertSame([['attribute' => 'Finish', 'option' => 'Gold']], $cart->lines[0]->options);
    }

    public function testTheCartHoldsNoStockButNeverTakesMoreThanThereIs(): void
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10, quantity: 5))->newToken);

        // Another shopper can still put all five in their cart: carts do not hold stock.
        $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10, quantity: 5));

        $this->expectException(CartRuleViolation::class);
        $this->expectExceptionMessage('Only 5 of Mug are in stock.');
        $this->shop->cartAdding->add($owner, new AddToCart(10));
    }

    public function testQuantitiesChangeAndZeroRemovesTheLine(): void
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10))->newToken);
        $line = $this->shop->cartReads->cart($owner)->cart->lines[0]->id;

        self::assertSame(4, $this->shop->cartLines->changeQuantity($owner, $line, new ChangeQuantity(4))->cart->items);
        self::assertSame([], $this->shop->cartLines->changeQuantity($owner, $line, new ChangeQuantity(0))->cart->lines);
    }

    public function testOnlyProductsForSaleWithValidOptionsGoIn(): void
    {
        try {
            $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(20));
            self::fail('a draft product is not for sale');
        } catch (CartRuleViolation $e) {
            self::assertSame('orillacart_not_for_sale', $e->errorCode);
        }

        $this->expectException(InvalidSelection::class);
        $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10, [99999]));
    }

    /**
     * PLAN 1021: whether a product goes in a cart only with a choice made is asked as adding it asks, so a shopper's
     * agent is told before it tries.
     */
    public function testWhetherAProductWantsAChoiceIsAskedAsAddingItAsks(): void
    {
        $this->shop->content->add(30, 'Engraved mug');
        $this->shop->products->save(30, new SaveProduct('12', attributes: [new SaveAttribute('Engraving', [new SaveOption('Initials'), new SaveOption('Name')], required: true)]));

        self::assertFalse($this->shop->productChoices->wantsChoices(10), 'an option that may be left out');
        self::assertTrue($this->shop->productChoices->wantsChoices(30), 'an option that must be chosen');
        self::assertSame([], $this->shop->cartReads->cart(new CartOwner(null))->cart->lines, 'asking changes nothing');
        $this->expectException(InvalidSelection::class);
        $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(30));
    }

    public function testALineThatCanNoLongerBeOrderedIsShownWithItsProblem(): void
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10, quantity: 4))->newToken);
        $room = $this->shop->stock->stock(StockItemRef::product(10))->levels[0]->stockroomId;
        $this->shop->stock->setLevels(StockItemRef::product(10), new SetStockLevels([new SetStockLevel($room, 2)]));

        $cart = $this->shop->cartReads->cart($owner)->cart;
        self::assertSame(['insufficient_stock', 2, false], [$cart->lines[0]->problem, $cart->lines[0]->available, $cart->orderable]);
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

    public function testEachChangeToACartIsOneTransactionOnTheCartUnderItsLock(): void
    {
        $visitor = $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10));
        $this->shop->cartAdding->add(new CartOwner(null, 7), new AddToCart(10));
        $owner = new CartOwner($visitor->newToken, 7);
        $before = $this->shop->transactions->outermost;

        // Claiming the visitor's cart, joining it with the account's and adding to it: one step.
        $added = $this->shop->cartAdding->add($owner, new AddToCart(10));

        // The second is another change, told of the first: the items discounts give are kept in step (GivenItems).
        self::assertSame(2, $this->shop->transactions->outermost - $before);
        self::assertSame(3, $added->cart->items);
        $line = $added->cart->lines[0]->id;
        $this->shop->cartLines->changeQuantity($owner, $line, new ChangeQuantity(1));
        self::assertSame(4, $this->shop->transactions->outermost - $before, 'the same for the next change');
    }

    public function testACartWrittenOutsideATransactionFailsTheTest(): void
    {
        $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10));
        $cart = array_values($this->shop->cartRecords->carts)[0];

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('outside a transaction');

        $this->shop->cartRecords->save($cart);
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

    public function testCartsNobodyTouchedForAMonthAreForgotten(): void
    {
        $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10));
        $this->shop->clock->modify('+29 days');
        $kept = $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10));
        $this->shop->clock->modify('+2 days');

        self::assertSame(1, $this->shop->cartRetention->forgetAbandoned());
        self::assertSame(1, $this->shop->cartReads->cart(new CartOwner($kept->newToken))->cart->items);
    }
}
