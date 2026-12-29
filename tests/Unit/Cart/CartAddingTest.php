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
use OrillaCart\Catalog\Domain\ProductNotFound;
use OrillaCart\Inventory\Application\Dto\SaveStockroom;
use OrillaCart\Inventory\Application\Dto\SetStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevels;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Inventory\TestStock;
use PHPUnit\Framework\TestCase;

/**
 * Putting items in a cart and changing them: what goes in, how much, and each change one transaction.
 */
final class CartAddingTest extends TestCase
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
            self::fail('a draft product is none to a shopper');
        } catch (ProductNotFound $e) {
            self::assertSame('There is no product 20.', $e->getMessage(), 'its name is not told');
        }
        // Nor by its options: which it offers is as little a shopper's to learn.
        try {
            $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(20, [99999]));
            self::fail('a draft product is none to a shopper');
        } catch (ProductNotFound) {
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
        TestStock::set($this->shop->stock, StockItemRef::product(10), new SetStockLevels([new SetStockLevel($room, 2)]));

        $cart = $this->shop->cartReads->cart($owner)->cart;
        self::assertSame(['insufficient_stock', 2, false], [$cart->lines[0]->problem, $cart->lines[0]->available, $cart->orderable]);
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
}
